<?php

declare(strict_types=1);

namespace Xem\Tests\Support;

use mysqli;
use mysqli_result;
use RuntimeException;

/**
 * Root access to the test database. Rebuilds it from the same SQL files as the dev database and
 * lets tests check what their requests changed.
 */
final class Database
{
    private const SQL_FILES = [
        '/sql/01-schema.sql',
        '/sql/init/02-test-users.sql',
        '/sql/init/03-fixtures.sql',
    ];

    private static ?mysqli $connection = null;
    private static bool $dirty = true;

    public static function name(): string
    {
        $name = self::env('XEM_TEST_DB');
        // The suite drops and recreates this database, so never let it point at a dev database.
        if (!str_ends_with($name, '_test')) {
            throw new RuntimeException("XEM_TEST_DB must end in _test, got '$name'");
        }

        return $name;
    }

    public static function reset(): void
    {
        $db = self::connection();
        $name = self::name();
        $db->query("DROP DATABASE IF EXISTS `$name`");
        $db->query("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $db->query("GRANT ALL PRIVILEGES ON `$name`.* TO 'xem'@'%'");
        $db->select_db($name);
        foreach (self::SQL_FILES as $file) {
            self::runScript($file);
        }
        // The SQL files change sql_mode for their session; go back to the server's.
        $db->query('SET SESSION sql_mode = @@GLOBAL.sql_mode');
        self::clearCaches();
        self::$dirty = false;
    }

    /** Call from tests that write, so the next read-only test class starts from clean data. */
    public static function markDirty(): void
    {
        self::$dirty = true;
    }

    public static function ensureClean(): void
    {
        if (self::$dirty) {
            self::reset();
        }
    }

    /** Empties both of the app's caches: the `cache` table and CodeIgniter's page cache files. */
    public static function clearCaches(): void
    {
        self::connection()->query('TRUNCATE TABLE `cache`');
        foreach (self::pageCacheFiles() as $file) {
            unlink($file);
        }
    }

    /** @return list<string> */
    public static function pageCacheFiles(): array
    {
        $dir = self::env('XEM_PAGE_CACHE_DIR');

        return array_values(array_filter(glob($dir . '/*') ?: [], 'is_file'));
    }

    /**
     * @param list<scalar|null> $params
     * @return list<array<string, mixed>>
     */
    public static function rows(string $sql, array $params = []): array
    {
        $result = self::connection()->execute_query($sql, $params);
        if (!$result instanceof mysqli_result) {
            throw new RuntimeException("Not a SELECT: $sql");
        }

        return $result->fetch_all(MYSQLI_ASSOC);
    }

    /**
     * @param list<scalar|null> $params
     * @return array<string, mixed>|null
     */
    public static function row(string $sql, array $params = []): ?array
    {
        return self::rows($sql, $params)[0] ?? null;
    }

    /**
     * Prepared statements return native types: INT columns come back as int.
     *
     * @param list<scalar|null> $params
     */
    public static function value(string $sql, array $params = []): mixed
    {
        $row = self::row($sql, $params);

        return $row === null ? null : array_values($row)[0];
    }

    /** @param list<scalar|null> $params */
    public static function execute(string $sql, array $params = []): void
    {
        self::markDirty();
        self::connection()->execute_query($sql, $params);
    }

    private static function connection(): mysqli
    {
        if (self::$connection === null) {
            self::$connection = new mysqli(self::env('XEM_DB_HOST'), 'root', self::env('XEM_DB_ROOT_PASSWORD'));
            self::$connection->set_charset('utf8mb4');
            self::$connection->query('CREATE DATABASE IF NOT EXISTS `' . self::name() . '`');
            self::$connection->select_db(self::name());
        }

        return self::$connection;
    }

    private static function runScript(string $file): void
    {
        $sql = file_get_contents($file);
        if ($sql === false) {
            throw new RuntimeException("Cannot read $file");
        }
        $db = self::connection();
        // With mysqli's default strict reporting, a failing statement throws from next_result().
        $db->multi_query($sql);
        do {
            $result = $db->store_result();
            if ($result instanceof mysqli_result) {
                $result->free();
            }
        } while ($db->more_results() && $db->next_result());
    }

    private static function env(string $name): string
    {
        $value = getenv($name);
        if ($value === false || $value === '') {
            throw new RuntimeException("Environment variable $name is not set (run the suite via docker compose)");
        }

        return $value;
    }
}
