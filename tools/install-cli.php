<?php
/**
 * Установка из консоли (без браузера). Создаёт config/config.php, таблицы и администратора.
 *
 * Пример:
 *   php8.3 tools/install-cli.php --db=mahmadgv_oz --user=mahmadgv_oz --pass=ПАРОЛЬ \
 *       --url=https://oz.linkoz.ru --email=admin@example.com --password='надёжный пароль' \
 *       --name='Лента заказов Ozon'
 *
 * Ключи: db, user, pass, host, port, url, email, password, name, force.
 * Повторный запуск без force отказывается перезаписывать config.php; таблицы при этом не удаляются.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require dirname(__DIR__) . '/src/bootstrap.php';

use App\Core\Config;
use App\Core\Crypto;
use App\Core\DB;
use App\Core\Migrator;

$args = [];
foreach (array_slice($argv, 1) as $a) {
    if (preg_match('/^--([a-z_]+)=(.*)$/s', $a, $m)) {
        $args[$m[1]] = $m[2];
    } elseif ($a === '--force') {
        $args['force'] = '1';
    }
}
$need = ['db', 'user', 'url', 'email', 'password'];
foreach ($need as $k) {
    if (empty($args[$k])) {
        fwrite(STDERR, "Не хватает параметра --$k. Пример запуска — в шапке файла.\n");
        exit(1);
    }
}
if (Config::installed() && empty($args['force'])) {
    fwrite(STDERR, "config/config.php уже есть. Добавьте --force, чтобы перезаписать настройки (данные не удаляются).\n");
    exit(1);
}
if (!filter_var($args['url'], FILTER_VALIDATE_URL) || !filter_var($args['email'], FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Проверьте --url и --email.\n");
    exit(1);
}
if (mb_strlen((string) $args['password']) < 8) {
    fwrite(STDERR, "Пароль администратора — не короче 8 символов.\n");
    exit(1);
}

$config = require BASE_PATH . '/config/config.example.php';
$config['db'] = [
    'host' => $args['host'] ?? 'localhost',
    'port' => (int) ($args['port'] ?? 3306),
    'name' => $args['db'],
    'user' => $args['user'],
    'pass' => (string) ($args['pass'] ?? ''),
    'charset' => 'utf8mb4',
];
$config['app']['url'] = rtrim((string) $args['url'], '/');
$config['app']['key'] = Crypto::generateKey();
$config['app']['name'] = $args['name'] ?? 'Лента заказов Ozon';
$host = parse_url($config['app']['url'], PHP_URL_HOST) ?: 'localhost';
$config['mail']['from'] = 'noreply@' . implode('.', array_slice(explode('.', (string) $host), -2));
$config['mail']['from_name'] = $config['app']['name'];
$config['cron']['secret'] = bin2hex(random_bytes(16));

try {
    Config::write($config);
    $pdo = DB::pdo();
    Migrator::applySchema($pdo);
    DB::setSetting('schema_version', (string) Migrator::VERSION);
    $exists = (int) DB::value('SELECT id FROM users WHERE email = ?', [mb_strtolower($args['email'])]);
    if ($exists) {
        DB::exec("UPDATE users SET role = 'admin', password_hash = ? WHERE id = ?", [password_hash((string) $args['password'], PASSWORD_DEFAULT), $exists]);
    } else {
        $first = (int) DB::value('SELECT COUNT(*) FROM users') === 0;
        DB::exec("INSERT INTO users (email, password_hash, name, role, is_super, plan_code, plan_expires_at, created_at)
            VALUES (?, ?, ?, 'admin', ?, 'business', ?, ?)", [
            mb_strtolower((string) $args['email']), password_hash((string) $args['password'], PASSWORD_DEFAULT), 'Администратор',
            $first ? 1 : 0, date('Y-m-d H:i:s', strtotime('+10 years')), now(),
        ]);
    }
    DB::exec("UPDATE users SET is_super = 1 WHERE id = 1 AND role = 'admin'");
    @mkdir(BASE_PATH . '/storage/cache', 0775, true);
    echo "Готово.\n";
    echo 'Сайт: ' . $config['app']['url'] . "\n";
    echo 'Админ: ' . $args['email'] . " (вход по паролю, который указали)\n";
    echo "Cron (каждую минуту):\n  /usr/local/bin/php8.3 " . BASE_PATH . "/cron/sync.php\n";
    echo 'Или URL: ' . $config['app']['url'] . '/cron-run?key=' . $config['cron']['secret'] . "\n";
} catch (\Throwable $e) {
    fwrite(STDERR, 'Ошибка: ' . $e->getMessage() . "\n");
    exit(1);
}
