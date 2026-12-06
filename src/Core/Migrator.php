<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Схема БД. Для уже установленного сервиса схема доводится до актуальной при первом запросе и в cron:
 * database/schema.sql состоит из CREATE TABLE IF NOT EXISTS, поэтому его можно применять повторно.
 * Версия кэшируется в storage/cache, чтобы не читать файл на каждый запрос.
 */
final class Migrator
{
    /** Меняйте при изменении database/schema.sql — схема будет применена заново (идемпотентно). */
    public const VERSION = 3;

    public static function ensure(): void
    {
        $cache = BASE_PATH . '/storage/cache/schema_version';
        if (is_file($cache) && (int) file_get_contents($cache) >= self::VERSION) {
            return;
        }
        $lock = @fopen(BASE_PATH . '/storage/migrate.lock', 'c');
        if ($lock) {
            flock($lock, LOCK_EX);
        }
        try {
            $version = (int) DB::setting('schema_version', '0');
            if ($version < 2) {
                // v2: роли ключа Ozon не влезали в VARCHAR(1000) — храним TEXT; валюта финансов отдельно от цен (KGS/RUB)
                self::run('ALTER TABLE stores MODIFY roles TEXT NULL');
                self::addColumn('stores', 'fin_currency', 'VARCHAR(8) NULL AFTER currency');
            }
            if ($version < 3) {
                // v3: количество в начислениях — чтобы считать себестоимость и прибыль по месяцам без отчёта о реализации
                self::addColumn('fin_accruals', 'qty', 'INT NOT NULL DEFAULT 0 AFTER delivery');
            }
            if ($version < self::VERSION) {
                self::applySchema();
                DB::setSetting('schema_version', (string) self::VERSION);
            }
            @file_put_contents($cache, (string) self::VERSION);
        } finally {
            if ($lock) {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        }
    }

    /** Выполняет DDL, игнорируя «уже существует» (повторный запуск, параллельные запросы). */
    private static function run(string $sql): void
    {
        try {
            DB::pdo()->exec($sql);
        } catch (\PDOException $e) {
            $code = (int) ($e->errorInfo[1] ?? 0);
            if (!in_array($code, [1050, 1060, 1061, 1826, 121], true)) {
                throw $e;
            }
        }
    }

    private static function addColumn(string $table, string $column, string $definition): void
    {
        $exists = DB::value(
            'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$table, $column]
        );
        if (!(int) $exists) {
            self::run("ALTER TABLE $table ADD COLUMN $column $definition");
        }
    }

    /** Применяет database/schema.sql: по одному запросу, игнорируя «уже существует». */
    public static function applySchema(?\PDO $pdo = null): void
    {
        $pdo ??= DB::pdo();
        $sql = (string) file_get_contents(BASE_PATH . '/database/schema.sql');
        $sql = preg_replace('/^\s*--.*$/m', '', $sql);
        foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
            try {
                $pdo->exec($statement);
            } catch (\PDOException $e) {
                $code = (int) ($e->errorInfo[1] ?? 0);
                // 1050 — таблица уже есть, 1061 — индекс, 1826/121 — внешний ключ
                if (!in_array($code, [1050, 1060, 1061, 1826, 121], true)) {
                    throw $e;
                }
            }
        }
    }
}
