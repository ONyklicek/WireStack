<?php

declare(strict_types=1);

namespace NyonCode\WireModuleMedia\Support;

use Illuminate\Database\Connection;

/**
 * What `wire_mediables.mediable_id` holds: integer keys, or strings.
 *
 * Integers until an application publishes and runs the string-keys migration
 * (docs/modules/media.md § Records keyed by a ULID or a UUID), after which it
 * holds any key — a ULID, a UUID, and the integer keys already written.
 *
 * Asked only where the answer changes the SQL: comparing the column with an
 * owner table's key, which PostgreSQL refuses between a string and a number.
 * Everywhere else a key is bound as a string, which every database compares
 * correctly against either column. Asked once per connection and process.
 */
final class MediableKeys
{
    /** @var array<string, bool> */
    private array $strings = [];

    /** Whether the column on this connection holds strings. */
    public function areStrings(Connection $connection): bool
    {
        return $this->strings[(string) $connection->getName()] ??= self::holdsStrings(
            $connection->getSchemaBuilder()->getColumnType('wire_mediables', 'mediable_id'),
        );
    }

    /** Whether a column type, as the schema builder names it, is a string one. */
    public static function holdsStrings(string $type): bool
    {
        $type = strtolower($type);

        return str_contains($type, 'char') || str_contains($type, 'text');
    }

    /**
     * A record's key as it is written into and compared with the column.
     *
     * A string whatever the model's key type: compared with a string column, an
     * integer makes MySQL convert every row before it compares (and use no
     * index), and an integer inlined into SQL is a type error on PostgreSQL.
     * Against the integer column a string key is converted once, as a constant.
     */
    public static function key(mixed $key): ?string
    {
        return $key === null ? null : (string) $key;
    }

    /**
     * An owner table's key column, as SQL that compares with a string column.
     *
     * Each database spells the cast its own way; SQLite and PostgreSQL share one.
     */
    public static function castToString(Connection $connection, string $wrappedColumn): string
    {
        return match ($connection->getDriverName()) {
            'mysql', 'mariadb' => 'CAST('.$wrappedColumn.' AS CHAR)',
            'sqlsrv' => 'CAST('.$wrappedColumn.' AS NVARCHAR(36))',
            default => 'CAST('.$wrappedColumn.' AS VARCHAR)',
        };
    }
}
