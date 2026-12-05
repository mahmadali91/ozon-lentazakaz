<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\DB;
use App\Services\Ads;
use App\Services\Plans;
use App\Services\StoreClients;
use App\Services\StoreService;

final class StoreController
{
    public function index(): string
    {
        $user = Auth::requireOwner();
        $plan = Plans::forUser($user);
        $stores = StoreService::forUser((int) $user['id']);
        $counts = [];
        foreach (DB::all('SELECT store_id, COUNT(*) c FROM postings WHERE store_id IN (SELECT id FROM stores WHERE user_id = ?) GROUP BY store_id', [$user['id']]) as $r) {
            $counts[$r['store_id']] = (int) $r['c'];
        }
        return view('app/stores', [
            'title'      => 'Магазины Ozon',
            'user'       => $user,
            'plan'       => $plan,
            'stores'     => $stores,
            'counts'     => $counts,
            'activeIds'  => StoreService::activeIds((int) $user['id'], $plan),
            'clients'    => StoreClients::forOwner((int) $user['id']),
            'canClients' => (int) ($plan['team'] ?? 0) > 0,
            'adsEnabled' => array_map(static fn($s) => Ads::enabled($s), $stores),
            'nav'        => 'stores',
        ], 'app');
    }

    public function create(): never
    {
        $user = Auth::requireOwner();
        $plan = Plans::forUser($user);
        $count = (int) DB::value('SELECT COUNT(*) FROM stores WHERE user_id = ?', [$user['id']]);
        if ($count >= (int) $plan['stores']) {
            $canBuy = !empty($plan['store_price']) && $plan['expires_at'] && $plan['extra_stores'] < Plans::maxExtra($plan);
            flash('error', 'На тарифе «' . $plan['name'] . '» можно подключить ' . $plan['stores'] . ' ' . plural((int) $plan['stores'], 'магазин', 'магазина', 'магазинов') . '. '
                . ($canBuy ? 'Добавьте магазин к тарифу — ' . rub($plan['store_price']) . ' в месяц.' : 'Перейдите на тариф выше.'));
            redirect('/app/billing' . ($canBuy ? '#add-store' : ''));
        }
        try {
            StoreService::create(
                (int) $user['id'],
                (string) input('name', ''),
                (string) input('client_id', ''),
                (string) ($_POST['api_key'] ?? ''),
                StoreService::financeInput($_POST)
            );
            flash('success', 'Магазин подключён! Первые отправления появятся в ленте в течение 5 минут.');
            redirect('/app');
        } catch (\InvalidArgumentException $e) {
            remember_input($_POST);
            flash('error', $e->getMessage());
            redirect('/app/stores');
        }
    }

    private function own(string $id): array
    {
        $store = StoreService::findForUser(Auth::id(), (int) $id);
        if (!$store) {
            http_response_code(404);
            exit('Магазин не найден');
        }
        return $store;
    }

    public function updateToken(string $id): never
    {
        Auth::requireOwner();
        $store = $this->own($id);
        try {
            StoreService::updateKeys($store, (string) input('client_id', (string) $store['client_id']), (string) ($_POST['api_key'] ?? ''));
            flash('success', 'Ключи обновлены и проверены. Синхронизация начнётся в ближайшую минуту.');
        } catch (\InvalidArgumentException $e) {
            flash('error', $e->getMessage());
        }
        redirect('/app/stores');
    }

    public function rename(string $id): never
    {
        Auth::requireOwner();
        $store = $this->own($id);
        $name = mb_substr((string) input('name', ''), 0, 120);
        if ($name !== '') {
            DB::exec('UPDATE stores SET name = ? WHERE id = ?', [$name, $store['id']]);
            flash('success', 'Название сохранено.');
        }
        redirect('/app/stores');
    }

    /** Налог, НДС и фиксированные расходы магазина: владелец или его клиент с уровнем «Клиент». */
    public function finance(string $id): never
    {
        Auth::requireEditor();
        if (!Auth::isMember()) {
            $store = $this->own($id);
        } else {
            $account = Auth::account();
            if (!in_array((int) $id, StoreService::visibleIds((int) $account['id'], Plans::forUser($account)), true)) {
                redirect('/app/finance');
            }
            $store = ['id' => (int) $id];
        }
        DB::update('stores', StoreService::financeInput($_POST), 'id = :id', ['id' => $store['id']]);
        flash('success', 'Налог и расходы магазина сохранены — прибыль пересчитана.');
        $back = (string) input('back', '');
        redirect(preg_match('#^/app/[a-z/]*(\?[\w=&%.\-]*)?$#', $back) ? $back : '/app/stores');
    }

    /** Ключи Ozon Performance API (реклама по SKU). */
    public function adsConnect(string $id): never
    {
        Auth::requireOwner();
        $store = $this->own($id);
        try {
            Ads::connect($store, (string) input('perf_client_id', ''), (string) ($_POST['perf_secret'] ?? ''));
            flash('success', 'Performance API подключён — реклама по SKU появится в финансах в течение часа.');
        } catch (\InvalidArgumentException $e) {
            flash('error', $e->getMessage());
        }
        redirect('/app/stores#store-' . (int) $store['id']);
    }

    public function adsDisconnect(string $id): never
    {
        Auth::requireOwner();
        $store = $this->own($id);
        Ads::disconnect((int) $store['id']);
        flash('success', 'Ключи Performance API удалены, данные рекламы стёрты.');
        redirect('/app/stores#store-' . (int) $store['id']);
    }

    public function clientAdd(string $id): never
    {
        $owner = Auth::requireOwner();
        $store = $this->own($id);
        if ((int) (Plans::forUser($owner)['team'] ?? 0) <= 0) {
            flash('error', 'Доступ клиентам к магазинам — на тарифе ' . Plans::namesWith('team') . '.');
            redirect('/app/stores');
        }
        try {
            flash('success', StoreClients::invite($owner, $store, (string) input('email', '')));
        } catch (\InvalidArgumentException $e) {
            flash('error', $e->getMessage());
        }
        redirect('/app/stores#store-' . (int) $store['id']);
    }

    public function clientDelete(string $id, string $userId): never
    {
        Auth::requireOwner();
        $store = $this->own($id);
        DB::exec('DELETE FROM store_clients WHERE store_id = ? AND user_id = ?', [$store['id'], (int) $userId]);
        flash('success', 'Доступ клиента к магазину «' . $store['name'] . '» закрыт.');
        redirect('/app/stores#store-' . (int) $store['id']);
    }

    public function toggle(string $id): never
    {
        Auth::requireOwner();
        $store = $this->own($id);
        DB::exec('UPDATE stores SET is_active = 1 - is_active WHERE id = ?', [$store['id']]);
        flash('success', (int) $store['is_active'] ? 'Синхронизация магазина приостановлена.' : 'Синхронизация магазина возобновлена.');
        redirect('/app/stores');
    }

    public function resync(string $id): never
    {
        Auth::requireOwner();
        $store = $this->own($id);
        DB::exec('UPDATE stores SET fbs_next_at = NULL, fbo_next_at = NULL, returns_next_at = NULL, cards_next_at = NULL,
            prices_next_at = NULL, stocks_next_at = NULL, fin_next_at = NULL, accr_next_at = NULL, ads_next_at = NULL,
            fbs_state = NULL, fbo_state = NULL, fin_state = NULL, real_state = NULL, accr_state = NULL,
            last_error = NULL, initial_done = 0 WHERE id = ?', [$store['id']]);
        flash('success', 'Полная перезагрузка запущена: отправления, товары, цены и финансы обновятся за несколько минут.');
        redirect('/app/stores');
    }

    public function delete(string $id): never
    {
        Auth::requireOwner();
        $store = $this->own($id);
        DB::exec('DELETE FROM stores WHERE id = ?', [$store['id']]);
        flash('success', 'Магазин, отправления и финансовые данные удалены. Ключи стёрты из базы.');
        redirect('/app/stores');
    }
}
