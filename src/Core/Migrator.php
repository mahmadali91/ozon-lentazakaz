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
    public const VERSION = 1;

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
