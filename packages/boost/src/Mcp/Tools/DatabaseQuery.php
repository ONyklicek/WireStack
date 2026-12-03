<?php

declare(strict_types=1);

namespace NyonCode\WireBoost\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Throwable;

#[Name('database-query')]
#[Description('Execute a read-only (SELECT) SQL query against the database and return the rows. Disabled by default; enable with WIRE_BOOST_DATABASE_QUERY=true.')]
class DatabaseQuery extends BoostTool
{
    protected function run(Request $request): Response
    {
        if (! config('wire-boost.tools.database_query', false)) {
            return Response::error('The database-query tool is disabled. Set WIRE_BOOST_DATABASE_QUERY=true to enable it.');
        }

        $query = trim((string) $request->get('query'));

        if (! $this->isReadOnly($query)) {
            return Response::error('Only read-only SELECT queries are allowed.');
        }

        try {
            $connection = trim((string) $request->get('connection'));
            $rows = $this->selectReadOnly(DB::connection($connection !== '' ? $connection : null), $query);

            return $this->json([
                'count' => count($rows),
                'rows' => array_map(static fn (object $row): array => (array) $row, $rows),
            ]);
        } catch (Throwable $e) {
            return Response::error($e->getMessage());
        }
    }

    /**
     * Run the query where the database itself refuses to write.
     *
     * The keyword list below is a first line and nothing more: a function a
     * SELECT calls can write, and so can `INTO OUTFILE`, `setval()` and their
     * kind. So the query runs in a read-only transaction that is always rolled
     * back — Postgres and MySQL say so of the transaction, SQLite of the
     * connection (`query_only`, put back as it was) — and any other driver
     * still gets the rollback.
     *
     * @return array<int, object>
     */
    private function selectReadOnly(Connection $connection, string $query): array
    {
        $driver = $connection->getDriverName();

        if ($driver === 'sqlite') {
            $previous = (int) ($connection->selectOne('PRAGMA query_only')->query_only ?? 0);
            $connection->statement('PRAGMA query_only = ON');

            try {
                return $connection->select($query);
            } finally {
                $connection->statement('PRAGMA query_only = '.($previous === 1 ? 'ON' : 'OFF'));
            }
        }

        // MySQL's applies to the next transaction, so it is said before one
        // starts; Postgres's to the one it is said in.
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $connection->statement('SET TRANSACTION READ ONLY');
        }

        $connection->beginTransaction();

        try {
            if ($driver === 'pgsql') {
                $connection->statement('SET TRANSACTION READ ONLY');
            }

            return $connection->select($query);
        } finally {
            $connection->rollBack();
        }
    }

    private function isReadOnly(string $query): bool
    {
        $normalized = ltrim(strtolower($query));

        if (! str_starts_with($normalized, 'select') && ! str_starts_with($normalized, 'with')) {
            return false;
        }

        foreach (['insert', 'update', 'delete', 'drop', 'alter', 'truncate', 'create', 'replace', 'grant'] as $keyword) {
            if (preg_match('/\b'.$keyword.'\b/', $normalized) === 1) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->description('A SELECT statement to execute.')->required(),
            'connection' => $schema->string()->description('Optional database connection name.'),
        ];
    }
}
