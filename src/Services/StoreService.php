<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Crypto;
use App\Core\DB;
use App\Ozon\OzonClient;
use App\Ozon\OzonException;

/** Подключение кабинетов Ozon, проверка ключей и ролей, выбор магазина. */
final class StoreService
{
    /** Что проверяем при подключении: секция → понятное название. */
    public const SCOPE_LABELS = [
        'postings' => 'Отправления — заказы FBS/FBO и статусы',
        'products' => 'Товары — SKU, названия, фото, категории',
        'prices'   => 'Цены и тарифы — комиссии Ozon, цены, индекс цен',
        'stocks'   => 'Остатки — FBO/FBS/rFBS',
        'returns'  => 'Возвраты — FBO/FBS',
        'finance'  => 'Финансы — отчёт о реализации, начисления Ozon',
    ];

    private static function make(string $clientId, string $apiKey): OzonClient
    {
        return new OzonClient($clientId, $apiKey);
    }

    /**
     * Проверяет пару Client-Id + Api-Key и определяет доступные разделы.
     * @return array{client_id: string, company: array, roles: array, scopes: array, expires_at: ?string, premium: bool}
     */
    public static function inspectKeys(string $clientId, string $apiKey): array
    {
        $clientId = trim($clientId);
        $apiKey = trim($apiKey);
        if (!preg_match('/^\d{4,20}$/', $clientId)) {
            throw new \InvalidArgumentException('Client-Id — это число из кабинета Ozon (Настройки → Seller API). Скопируйте его полностью.');
        }
        if (strlen($apiKey) < 20) {
            throw new \InvalidArgumentException('Похоже, это не Api-Key. Скопируйте ключ целиком из раздела Seller API.');
        }
        $oz = self::make($clientId, $apiKey);
        try {
            $info = $oz->sellerInfo();
        } catch (OzonException $e) {
            if ($e->isAuthError()) {
                throw new \InvalidArgumentException('Ozon отклонил ключ (' . $e->status . '). Проверьте Client-Id и Api-Key: ключ показывается только один раз при создании.');
            }
            throw new \InvalidArgumentException('Не удалось проверить ключи: ' . $e->humanMessage());
        }
        $company = is_array($info['company'] ?? null) ? $info['company'] : [];
        $roles = [];
        $expires = null;
        try {
            $r = $oz->roles();
            $expires = !empty($r['expires_at']) ? oz_time((string) $r['expires_at']) : null;
            foreach ((array) ($r['roles'] ?? []) as $role) {
                if (is_array($role) && !empty($role['name'])) {
                    $roles[] = ['name' => (string) $role['name'], 'methods' => count((array) ($role['methods'] ?? []))];
                }
            }
        } catch (OzonException) {
            // /v1/roles недоступен — не мешает работать, роли проверим запросами ниже
        }

        $scopes = [];
        $checks = [
            'postings' => static fn(OzonClient $c) => $c->postingFbsList(['since' => gmdate('Y-m-d\TH:i:s\Z', time() - 172800), 'to' => gmdate('Y-m-d\TH:i:s\Z')], '', 1),
            'products' => static fn(OzonClient $c) => $c->productList([], '', 1),
            'prices'   => static fn(OzonClient $c) => $c->productPrices([], '', 1),
            'stocks'   => static fn(OzonClient $c) => $c->productStocks([], '', 1),
            'returns'  => static fn(OzonClient $c) => $c->returnsList(['logistic_return_date' => ['time_from' => gmdate('Y-m-d\TH:i:s\Z', time() - 7 * 86400), 'time_to' => gmdate('Y-m-d\TH:i:s\Z')]], 1),
            'finance'  => static fn(OzonClient $c) => $c->accrualTypes(),
        ];
        foreach ($checks as $name => $fn) {
            try {
                $fn($oz);
                $scopes[$name] = true;
            } catch (OzonException $e) {
                $scopes[$name] = false;
                if ($e->isRateLimit()) {
                    $scopes[$name] = true; // лимит — не отказ в доступе
                }
            } catch (\Throwable) {
                $scopes[$name] = false;
            }
        }
        // FBO-продавцу метод FBS может быть недоступен, а отправления — быть. Проверяем FBO отдельно.
        if (!$scopes['postings']) {
            try {
                $oz->postingFboList(['since' => gmdate('Y-m-d\TH:i:s\Z', time() - 172800), 'to' => gmdate('Y-m-d\TH:i:s\Z')], '', 1);
                $scopes['postings'] = true;
            } catch (OzonException $e) {
                if ($e->isRateLimit()) {
                    $scopes['postings'] = true;
                }
            }
        }
        if (empty($scopes['postings']) && empty($scopes['products'])) {
            throw new \InvalidArgumentException('Ключу не хватает прав: не удалось получить ни отправления, ни товары. '
                . 'В кабинете Ozon → Настройки → Seller API создайте ключ с ролями «Заказы FBS/FBO», «Товары», «Цены и остатки», «Финансы» (или Admin).');
        }

        return [
            'client_id' => $clientId,
            'company'   => $company,
            'roles'     => $roles,
            'scopes'    => $scopes,
            'expires_at' => $expires,
            'premium'   => self::isPremium($info),
        ];
    }

    /** Premium-подписка влияет на доступность части аналитики и ежедневных отчётов реализации. */
    public static function isPremium(array $sellerInfo): bool
    {
        foreach ((array) ($sellerInfo['ratings'] ?? []) as $r) {
            $name = mb_strtolower((string) ($r['name'] ?? ''));
            if (str_contains($name, 'premium')) {
                $status = (string) ($r['current_value']['status'] ?? '');
                return $status === 'OK' || (float) ($r['current_value']['value'] ?? 0) > 0;
            }
        }
        return false;
    }

    /** Налог, НДС и фиксированные расходы в неделю из формы магазина. */
    public static function financeInput(array $in): array
    {
        $num = static function ($v, float $max): ?float {
            $v = str_replace([',', ' ', "\u{A0}"], ['.', '', ''], trim((string) $v));
            return $v === '' || !is_numeric($v) ? null : round(max(0.0, min($max, (float) $v)), 2);
        };
        return ['tax_rate' => $num($in['tax_rate'] ?? '', 100) ?? 6.0, 'vat_rate' => $num($in['vat_rate'] ?? '', 100) ?? 0.0,
            'weekly_expense' => $num($in['weekly_expense'] ?? '', 100000000)];
    }

    /** Один кабинет Ozon подключается в сервис только один раз. */
    private static function ensureUnique(int $userId, string $clientId, ?int $exceptStoreId = null): void
    {
        $dup = DB::one('SELECT s.id, s.name, s.user_id, u.tg_chat_id FROM stores s JOIN users u ON u.id = s.user_id WHERE s.client_id = ? AND s.id <> ? LIMIT 1',
            [$clientId, (int) $exceptStoreId]);
        if (!$dup) {
            return;
        }
        if ((int) $dup['user_id'] === $userId) {
            if ($exceptStoreId !== null) {
                return;
            }
            throw new \InvalidArgumentException('Этот кабинет Ozon уже подключён в вашем кабинете — магазин «' . $dup['name'] . '».');
        }
        log_message('stores', 'повторное подключение кабинета Ozon ' . $clientId . ': клиент ' . client_code($userId)
            . ', уже подключён у клиента ' . client_code((int) $dup['user_id']) . ', магазин ' . $dup['id']);
        if ($dup['tg_chat_id'] && Telegram::enabled()) {
            Telegram::send($dup['tg_chat_id'], '⚠️ Кто-то попытался подключить ваш кабинет Ozon в другой аккаунт сервиса (ID клиента '
                . client_code($userId) . '). Подключение отклонено. Если это не вы — перевыпустите Api-Key в кабинете Ozon.');
        }
        throw new \InvalidArgumentException('Этот кабинет Ozon уже подключён в сервисе к кабинету клиента ID ' . client_code((int) $dup['user_id'])
            . '. Один кабинет Ozon можно подключить только один раз. Если это ваш кабинет — напишите в поддержку.');
    }

    public static function create(int $userId, string $name, string $clientId, string $apiKey, array $finance = []): int
    {
        $info = self::inspectKeys($clientId, $apiKey);
        self::ensureUnique($userId, $info['client_id']);
        $company = $info['company'];
        $companyName = trim((string) ($company['name'] ?? $company['legal_name'] ?? ''));
        $currency = strtoupper((string) ($company['currency'] ?? 'RUB'));
        return DB::insert('stores', [
            'user_id'         => $userId,
            'name'            => $name !== '' ? mb_substr($name, 0, 120) : mb_substr($companyName !== '' ? $companyName : 'Магазин Ozon', 0, 120),
            'client_id'       => $info['client_id'],
            'company_name'    => mb_substr($companyName, 0, 255),
            'company_inn'     => mb_substr((string) ($company['inn'] ?? ''), 0, 20),
            'company_country' => mb_substr((string) ($company['country'] ?? ''), 0, 8),
            'currency'        => $currency !== '' ? $currency : 'RUB',
            'api_key_enc'     => Crypto::encrypt(trim($apiKey)),
            'key_hint'        => '…' . substr(trim($apiKey), -6),
            'key_expires_at'  => $info['expires_at'],
            'roles'           => json_encode(['key_roles' => $info['roles'], 'scopes' => $info['scopes']], JSON_UNESCAPED_UNICODE),
            'is_premium'      => $info['premium'] ? 1 : 0,
            'created_at'      => now(),
        ] + ($finance ?: self::financeInput([])));
    }

    public static function updateKeys(array $store, string $clientId, string $apiKey): void
    {
        $info = self::inspectKeys($clientId, $apiKey);
        self::ensureUnique((int) $store['user_id'], $info['client_id'], (int) $store['id']);
        $company = $info['company'];
        DB::update('stores', [
            'client_id'      => $info['client_id'],
            'api_key_enc'    => Crypto::encrypt(trim($apiKey)),
            'key_hint'       => '…' . substr(trim($apiKey), -6),
            'key_expires_at' => $info['expires_at'],
            'roles'          => json_encode(['key_roles' => $info['roles'], 'scopes' => $info['scopes']], JSON_UNESCAPED_UNICODE),
            'is_premium'     => $info['premium'] ? 1 : 0,
            'company_name'   => mb_substr((string) ($company['name'] ?? $store['company_name']), 0, 255),
            'company_inn'    => mb_substr((string) ($company['inn'] ?? $store['company_inn']), 0, 20),
            'last_error'     => null,
            'last_error_at'  => null,
            'fbs_next_at'    => null, 'fbo_next_at' => null, 'cards_next_at' => null, 'prices_next_at' => null,
            'stocks_next_at' => null, 'returns_next_at' => null, 'fin_next_at' => null, 'real_next_at' => null,
            'accr_next_at'   => null, 'ads_next_at' => null, 'fin_state' => null, 'real_state' => null, 'accr_state' => null,
        ], 'id = :id', ['id' => $store['id']]);
    }

    /** Доступные разделы ключа из сохранённого JSON ролей. */
    public static function scopes(array $store): array
    {
        $j = json_decode((string) ($store['roles'] ?? ''), true) ?: [];
        return is_array($j['scopes'] ?? null) ? $j['scopes'] : ['postings' => true, 'products' => true, 'prices' => true, 'stocks' => true, 'returns' => true, 'finance' => true];
    }

    public static function keyRoles(array $store): array
    {
        $j = json_decode((string) ($store['roles'] ?? ''), true) ?: [];
        return is_array($j['key_roles'] ?? null) ? $j['key_roles'] : [];
    }

    /** Клиент API для магазина. */
    public static function client(array $store): OzonClient
    {
        return new OzonClient((string) $store['client_id'], Crypto::decrypt((string) $store['api_key_enc']));
    }

    public static function forUser(int $userId): array
    {
        return DB::all('SELECT * FROM stores WHERE user_id = ? ORDER BY id', [$userId]);
    }

    public static function findForUser(int $userId, int $storeId): ?array
    {
        return DB::one('SELECT * FROM stores WHERE id = ? AND user_id = ?', [$storeId, $userId]);
    }

    /**
     * Магазины, к которым у сотрудника ограничен доступ. null — все магазины кабинета.
     * @return int[]|null
     */
    public static function memberAccess(?array $user): ?array
    {
        if (!$user || empty($user['owner_id']) || $user['store_access'] === null || $user['store_access'] === '') {
            return null;
        }
        return array_values(array_map('intval', json_decode((string) $user['store_access'], true) ?: []));
    }

    /** Магазины кабинета, которые видит текущий пользователь: по тарифу и, для сотрудника, по выданному доступу. */
    public static function visibleIds(int $accountId, array $plan, ?array $user = null): array
    {
        $ids = self::activeIds($accountId, $plan);
        if (PHP_SAPI !== 'cli' && Auth::acting() === $accountId && ($client = Auth::clientStoreIds()) !== null) {
            return array_values(array_intersect($ids, $client));
        }
        $access = self::memberAccess($user ?? (PHP_SAPI === 'cli' ? null : Auth::user()));
        return $access === null ? $ids : array_values(array_intersect($ids, $access));
    }

    /** Магазины, доступные пользователю по тарифу (лишние — на паузе). */
    public static function activeIds(int $userId, array $plan): array
    {
        $ids = DB::all('SELECT id FROM stores WHERE user_id = ? AND is_active = 1 ORDER BY id LIMIT ' . (int) $plan['stores'], [$userId]);
        return array_map(static fn($r) => (int) $r['id'], $ids);
    }

    /** Текущий магазин (?store=ID в запросе переключает выбор; 0 — все магазины вместе). */
    public static function pick(array $visible): array
    {
        if (PHP_SAPI === 'cli') {
            return $visible;
        }
        $in = $_GET['store'] ?? null;
        if ($in !== null && $in !== '' && is_scalar($in)) {
            $id = (int) $in;
            $_SESSION['store'] = $id && in_array($id, $visible, true) ? $id : 'all';
        }
        return self::current($visible);
    }

    public static function current(array $visible): array
    {
        $sel = $_SESSION['store'] ?? null;
        if (count($visible) <= 1 || $sel === 'all') {
            return $visible;
        }
        return in_array((int) $sel, $visible, true) ? [(int) $sel] : array_slice($visible, 0, 1);
    }

    /**
     * Переключатель кабинетов: свои магазины и магазины кабинетов, к которым есть доступ (агентство, клиент).
     * @return array{groups: array, value: string, count: int}
     */
    public static function switcher(): array
    {
        $user = Auth::user();
        $account = Auth::account();
        if (!$user || !$account) {
            return ['groups' => [], 'value' => '', 'count' => 0];
        }
        $acting = Auth::acting() ?? 0;
        $groups = [];
        $names = static fn(array $ids) => $ids ? DB::all('SELECT id, name FROM stores WHERE id IN (' . implode(',', $ids) . ') ORDER BY id') : [];
        $homeId = !empty($user['owner_id']) ? (int) $user['owner_id'] : (int) $user['id'];
        $home = $acting ? DB::one('SELECT * FROM users WHERE id = ?', [$homeId]) : $account;
        if ($home) {
            $homeIds = $acting ? self::activeIds($homeId, Plans::forUser($home)) : self::visibleIds((int) $account['id'], Plans::forUser($account));
            $groups[] = ['owner' => 0, 'label' => !empty($user['owner_id']) ? ($home['name'] ?: $home['email']) : 'Мои магазины', 'stores' => $names($homeIds)];
        }
        foreach (Auth::grants() as $g) {
            $oid = (int) $g['owner_id'];
            if ($oid === $acting) {
                $owner = $account;
                $ids = self::visibleIds($oid, Plans::forUser($account));
            } else {
                $owner = DB::one('SELECT * FROM users WHERE id = ?', [$oid]);
                $ids = $owner ? self::activeIds($oid, Plans::forUser($owner)) : [];
                if ($g['kind'] === 'client') {
                    $ids = array_values(array_intersect($ids, $g['store_ids']));
                }
            }
            $label = $g['kind'] === 'client'
                ? (Contacts::of($owner)['name'] ?? ($g['name'] ?: $g['email']))
                : ($g['name'] ?: $g['email']) . ' · ID ' . client_code($oid);
            $groups[] = ['owner' => $oid, 'label' => $label, 'stores' => $names($ids)];
        }
        $clientOnly = Auth::clientOnly();
        $groups = array_values(array_filter($groups, static fn($gr) => $gr['owner'] === 0 ? !$clientOnly : (bool) $gr['stores']));
        $current = self::current(self::visibleIds((int) $account['id'], Plans::forUser($account)));
        $count = array_sum(array_map(static fn($gr) => count($gr['stores']), $groups));
        return ['groups' => $groups, 'value' => $acting . ':' . (count($current) === 1 ? $current[0] : 0), 'count' => $count];
    }
}
