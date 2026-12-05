<?php
/**
 * HTTP-проба страниц: логинится под администратором и обходит все разделы, проверяя код ответа и ошибки PHP.
 *
 * Запуск (сервер уже поднят, например php -S 127.0.0.1:8091 -t public public/index.php):
 *   php tools/smoke.php --url=http://127.0.0.1:8091 --email=admin@linkoz.ru --password='…'
 *
 * Ненулевой код возврата — есть упавшие страницы.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

$args = [];
foreach (array_slice($argv, 1) as $a) {
    if (preg_match('/^--([a-z_]+)=(.*)$/s', $a, $m)) {
        $args[$m[1]] = $m[2];
    }
}
$base = rtrim((string) ($args['url'] ?? 'http://127.0.0.1:8091'), '/');
$email = (string) ($args['email'] ?? '');
$password = (string) ($args['password'] ?? '');
if ($email === '' || $password === '') {
    fwrite(STDERR, "Укажите --email и --password администратора.\n");
    exit(2);
}
$jar = tempnam(sys_get_temp_dir(), 'ozsmoke');

$curl = static function (string $path, ?array $post = null) use ($base, $jar): array {
    $ch = curl_init($base . $path);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_COOKIEJAR => $jar,
        CURLOPT_COOKIEFILE => $jar,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTPHEADER => ['Accept: text/html,application/json'],
    ]);
    if ($post !== null) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
    }
    $body = (string) curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $location = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
    curl_close($ch);
    return ['status' => $status, 'body' => $body, 'location' => $location];
};

$fail = 0;
$ok = 0;
$check = static function (string $name, bool $pass, string $detail = '') use (&$fail, &$ok): void {
    if ($pass) {
        $ok++;
        echo "\033[32m✓\033[0m $name" . ($detail !== '' ? " — $detail" : '') . PHP_EOL;
    } else {
        $fail++;
        echo "\033[31m✗\033[0m $name" . ($detail !== '' ? " — $detail" : '') . PHP_EOL;
    }
};
$errorIn = static function (string $html): string {
    foreach (['Fatal error', 'Parse error', 'Uncaught', 'Warning:', 'Notice:', 'Deprecated:'] as $needle) {
        if (str_contains($html, $needle)) {
            return $needle;
        }
    }
    return '';
};

// Публичные страницы
foreach (['/' => 'лендинг', '/help' => 'инструкция', '/oferta' => 'оферта', '/privacy' => 'политика', '/login' => 'вход', '/register' => 'регистрация'] as $path => $name) {
    $r = $curl($path);
    $err = $errorIn($r['body']);
    $check($name, $r['status'] === 200 && $err === '', $r['status'] . ($err !== '' ? " $err" : ''));
}

// Логин
$loginPage = $curl('/login');
preg_match('/name="_csrf" value="([^"]+)"/', $loginPage['body'], $m);
$token = $m[1] ?? '';
$check('CSRF-токен формы входа', $token !== '');
$login = $curl('/login', ['_csrf' => $token, 'email' => $email, 'password' => $password]);
$check('вход администратора', in_array($login['status'], [302, 303], true), $login['status'] . ' → ' . $login['location']);

// Разделы кабинета
$pages = [
    '/app' => 'лента заказов',
    '/app/products' => 'товары и цены',
    '/app/prices' => 'цены под маржу',
    '/app/finance' => 'финансы',
    '/app/finance/opiu' => 'ОПИУ',
    '/app/finance/sku' => 'прибыль по SKU',
    '/app/finance/abc' => 'ABC-анализ',
    '/app/finance/orders' => 'детализация',
    '/app/finance/accruals' => 'начисления',
    '/app/finance/reports' => 'отчёты Ozon',
    '/app/finance/ads' => 'реклама',
    '/app/finance/expenses' => 'расходы',
    '/app/stores' => 'магазины',
    '/app/settings' => 'настройки',
    '/app/settings/api' => 'API и Claude',
    '/app/billing' => 'тариф и оплата',
    '/app/profile' => 'профиль',
    '/admin' => 'админ-панель',
    '/admin/users' => 'клиенты',
    '/admin/settings' => 'настройки сервиса',
    '/admin/help' => 'подсказки админки',
];
foreach ($pages as $path => $name) {
    $r = $curl($path);
    $err = $errorIn($r['body']);
    // Супер-админ не видит «Тариф и оплату» — его перекидывает на /admin/billing
    $expected = $path === '/app/billing' && $r['status'] === 302 && str_contains($r['location'], '/admin/billing');
    $check($name, ($r['status'] === 200 && $err === '') || $expected, $r['status'] . ($err !== '' ? " $err" : ''));
}

// JSON ленты
$r = $curl('/api/feed?period=30d');
$json = json_decode($r['body'], true);
$check('JSON ленты', $r['status'] === 200 && is_array($json) && isset($json['orders'], $json['kpi']),
    $r['status'] . (is_array($json) ? ' · отправлений ' . count($json['orders'] ?? []) : ''));

// Внешнее API требует ключ
$r = $curl('/api/v1');
$check('API без ключа отвечает 401', $r['status'] === 401, (string) $r['status']);

@unlink($jar);
echo PHP_EOL . ($fail === 0 ? "\033[32mВсе страницы в порядке: $ok\033[0m" : "\033[31mОшибок: $fail из " . ($ok + $fail) . "\033[0m") . PHP_EOL;
exit($fail === 0 ? 0 : 1);
