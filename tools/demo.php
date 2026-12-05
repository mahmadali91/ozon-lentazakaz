<?php
/**
 * Демо-данные для локальной разработки и скриншотов: подключает магазин на мок Ozon API,
 * прогоняет синхронизацию и заполняет себестоимость (35% цены).
 *
 *   php -S 127.0.0.1:8090 tools/mock-ozon.php &
 *   php tools/demo.php --email=admin@linkoz.ru
 *
 * Требует, чтобы ozon.hosts в config/config.php указывали на мок.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}
require dirname(__DIR__) . '/src/bootstrap.php';

use App\Core\Config;
use App\Core\DB;
use App\Services\Plans;
use App\Services\StoreService;
use App\Services\SyncService;

$args = [];
foreach (array_slice($argv, 1) as $a) {
    if (preg_match('/^--([a-z_]+)=(.*)$/s', $a, $m)) {
        $args[$m[1]] = $m[2];
    }
}
$email = (string) ($args['email'] ?? 'admin@linkoz.ru');
$name = (string) ($args['name'] ?? 'МагнитПро');
$host = (string) Config::get('ozon.hosts.seller', '');
if (!str_contains($host, '127.0.0.1') && !str_contains($host, 'localhost')) {
    fwrite(STDERR, "Адрес Ozon API ($host) не мок. Укажите http://127.0.0.1:8090 в config/config.php.\n");
    exit(2);
}
$user = DB::one('SELECT * FROM users WHERE email = ?', [$email]);
if (!$user) {
    fwrite(STDERR, "Пользователь $email не найден.\n");
    exit(2);
}
$store = DB::one('SELECT * FROM stores WHERE user_id = ? ORDER BY id LIMIT 1', [$user['id']]);
if (!$store) {
    $id = StoreService::create((int) $user['id'], $name, '123456', 'test-api-key-0123456789abcdef', ['tax_rate' => 6, 'vat_rate' => 0, 'weekly_expense' => 0]);
    $store = DB::one('SELECT * FROM stores WHERE id = ?', [$id]);
}
DB::exec('UPDATE stores SET accr_state = ?, fbs_next_at = NULL, fbo_next_at = NULL, returns_next_at = NULL, cards_next_at = NULL,
    prices_next_at = NULL, stocks_next_at = NULL, fin_next_at = NULL, accr_next_at = NULL, real_state = NULL, initial_done = 0 WHERE id = ?',
    [json_encode(['day' => date('Y-m-d', strtotime('-45 days')), 'last_id' => '']), $store['id']]);
for ($i = 0; $i < 40; $i++) {
    $plan = Plans::forUser(DB::one('SELECT * FROM users WHERE id = ?', [$user['id']]));
    $store = DB::one('SELECT * FROM stores WHERE id = ?', [$store['id']]);
    (new SyncService($store, $plan))->run();
    DB::exec('UPDATE stores SET fbs_next_at = NULL, fbo_next_at = NULL, fin_next_at = NULL, accr_next_at = NULL WHERE id = ?', [$store['id']]);
    $days = (int) DB::value('SELECT COUNT(DISTINCT day) FROM fin_accruals WHERE store_id = ?', [$store['id']]);
    if ($days > 40) {
        break;
    }
}
DB::exec('UPDATE products SET cost_price = ROUND(price * 0.35) WHERE store_id = ? AND price IS NOT NULL AND cost_price IS NULL', [$store['id']]);
echo 'Магазин #' . $store['id'] . ' «' . $store['name'] . '»: отправлений ' . DB::value('SELECT COUNT(*) FROM postings WHERE store_id = ?', [$store['id']])
    . ', SKU ' . DB::value('SELECT COUNT(*) FROM products WHERE store_id = ?', [$store['id']])
    . ', дней начислений ' . DB::value('SELECT COUNT(DISTINCT day) FROM fin_accruals WHERE store_id = ?', [$store['id']]) . PHP_EOL;
