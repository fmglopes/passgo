<?php
namespace PassGo;

use PDO;

/**
 * Applies database/migrations/*.sql in file-name order.
 * Every migration must be idempotent (safe to run again), because there is no "already applied" table:
 * the live database keeps real bookings, so migrations only ever ADD things.
 */
class Migrator
{
    /** @return string[] names of the migration files that were run */
    public static function run(PDO $pdo): array
    {
        $files = glob(PASSGO_ROOT . '/database/migrations/*.sql') ?: [];
        sort($files);
        $ran = [];
        foreach ($files as $file) {
            $pdo->exec((string) file_get_contents($file));
            $ran[] = basename($file);
        }
        return $ran;
    }
}
