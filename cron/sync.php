<?php
/**
 * Фоновая синхронизация с Ozon. Запускайте каждую минуту.
 *
 * Beget → «Задания CRON» → Добавить задание:
 *   Периодичность: каждую минуту (* * * * *)
 *   Команда: /usr/local/bin/php8.3 /home/ЛОГИН/oz.linkoz.ru/public_html/cron/sync.php
 * (путь к PHP: /usr/local/bin/php8.1, php8.2, php8.3 — по выбранной версии)
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require dirname(__DIR__) . '/src/bootstrap.php';

if (!App\Core\Config::installed()) {
    fwrite(STDERR, "Сервис не установлен: откройте сайт и пройдите /install\n");
    exit(1);
}

// Отчёты о реализации и начисления Ozon — крупные ответы API; даём фоновой задаче больше памяти
if (ini_bytes((string) ini_get('memory_limit')) < 512 * 1024 * 1024) {
    @ini_set('memory_limit', '512M');
}
App\Core\Migrator::ensure();
App\Core\Config::overlayFromDb();
set_time_limit(58);
$report = App\Services\Cron::run(50);
// Курсы ЦБ на сегодня — заранее, для пересчёта в рубли (раз в день, у кабинетов с магазинами не в рублях)
if (App\Core\DB::setting('fx_warm') !== date('Y-m-d')) {
    try {
        foreach (App\Core\DB::all("SELECT DISTINCT UPPER(currency) c FROM stores WHERE currency IS NOT NULL AND currency NOT IN ('', 'RUB')") as $row) {
            App\Services\Fx::rate((string) $row['c']);
        }
        App\Core\DB::setSetting('fx_warm', date('Y-m-d'));
    } catch (\Throwable) {
    }
}
if (in_array('-v', $argv, true)) {
    $diagnostics = array_map(static function (array $s): array {
        $scopes = App\Services\StoreService::scopes($s);
        return [
            'store'     => $s['id'] . ' · ' . $s['name'] . ' · Client-Id ' . $s['client_id'],
            'active'    => (bool) $s['is_active'],
            'scopes'    => $scopes,
            'next'      => ['fbs' => $s['fbs_next_at'], 'fbo' => $s['fbo_next_at'], 'returns' => $s['returns_next_at'],
                'cards' => $s['cards_next_at'], 'prices' => $s['prices_next_at'], 'stocks' => $s['stocks_next_at'],
                'fin' => $s['fin_next_at'], 'accr' => $s['accr_next_at'], 'ads' => $s['ads_next_at']],
            'last_ok'   => ['fbs' => $s['fbs_ok_at'], 'fbo' => $s['fbo_ok_at'], 'returns' => $s['returns_ok_at'],
                'cards' => $s['cards_ok_at'], 'prices' => $s['prices_ok_at'], 'stocks' => $s['stocks_ok_at'],
                'fin' => $s['fin_ok_at'], 'accr' => $s['accr_ok_at'], 'ads' => $s['ads_ok_at']],
            'finance'   => App\Core\DB::one('SELECT COUNT(*) realization_rows, COALESCE(SUM(sales_total),0) revenue FROM fin_realization WHERE store_id = ?', [$s['id']])
                + ['accruals' => (int) App\Core\DB::value('SELECT COUNT(*) FROM fin_accruals WHERE store_id = ?', [$s['id']]),
                   'accrual_from' => App\Core\DB::value('SELECT MIN(day) FROM fin_accruals WHERE store_id = ?', [$s['id']])],
            'last_error' => $s['last_error'] ? $s['last_error'] . ' (' . $s['last_error_at'] . ')' : null,
            'postings'   => (int) App\Core\DB::value('SELECT COUNT(*) FROM postings WHERE store_id = ?', [$s['id']]),
            'recent_log' => array_map(
                static fn($l) => $l['created_at'] . ' ' . $l['source'] . ' ' . ($l['ok'] ? 'OK ' . $l['rows_count'] : 'ERR ' . $l['message']),
                App\Core\DB::all('SELECT * FROM sync_log WHERE store_id = ? ORDER BY id DESC LIMIT 8', [$s['id']])
            ),
        ];
    }, App\Core\DB::all('SELECT * FROM stores ORDER BY id'));
    $report['diagnostics'] = $diagnostics;
    echo json_encode($report, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), PHP_EOL;
}
