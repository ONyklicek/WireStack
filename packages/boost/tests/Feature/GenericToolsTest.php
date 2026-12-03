<?php

declare(strict_types=1);

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use NyonCode\WireBoost\Mcp\Tools\BrowserLogs;
use NyonCode\WireBoost\Mcp\Tools\DatabaseConnections;
use NyonCode\WireBoost\Mcp\Tools\DatabaseQuery;
use NyonCode\WireBoost\Mcp\Tools\DatabaseSchema;
use NyonCode\WireBoost\Mcp\Tools\GetAbsoluteUrl;
use NyonCode\WireBoost\Mcp\Tools\LastError;
use NyonCode\WireBoost\Mcp\Tools\ListArtisanCommands;
use NyonCode\WireBoost\Mcp\Tools\ListRoutes;
use NyonCode\WireBoost\Mcp\Tools\ReadLogEntries;
use NyonCode\WireBoost\Mcp\Tools\Tinker;
use NyonCode\WireBoost\Mcp\WireBoostServer;

it('lists database connections', function () {
    WireBoostServer::tool(DatabaseConnections::class)
        ->assertOk()
        ->assertSee('sqlite')
        ->assertSee('testing');
});

it('reads the database schema', function () {
    Schema::create('widgets', function ($table) {
        $table->id();
        $table->string('label')->nullable();
    });

    WireBoostServer::tool(DatabaseSchema::class)
        ->assertOk()
        ->assertSee('widgets')
        ->assertSee('label');

    WireBoostServer::tool(DatabaseSchema::class, ['table' => 'widgets'])
        ->assertOk()
        ->assertSee('widgets');

    WireBoostServer::tool(DatabaseSchema::class, ['connection' => 'testing'])
        ->assertOk()
        ->assertSee('widgets');

    // A connection that does not exist is a failure, and must report as one:
    // an error smuggled into a success payload leaves the agent unable to tell
    // "no tables" from "could not look".
    WireBoostServer::tool(DatabaseSchema::class, ['connection' => 'bogus'])
        ->assertHasErrors();
});

it('guards the database-query tool behind a config flag', function () {
    config()->set('wire-boost.tools.database_query', false);

    WireBoostServer::tool(DatabaseQuery::class, ['query' => 'select 1'])
        ->assertHasErrors()
        ->assertSee('disabled');
});

it('runs read-only queries when enabled', function () {
    config()->set('wire-boost.tools.database_query', true);

    WireBoostServer::tool(DatabaseQuery::class, ['query' => 'select 1 as n'])
        ->assertOk()
        ->assertSee('"n"');

    WireBoostServer::tool(DatabaseQuery::class, ['query' => 'with x as (select 1 as n) select * from x'])
        ->assertOk();
});

it('blocks write queries', function () {
    config()->set('wire-boost.tools.database_query', true);

    WireBoostServer::tool(DatabaseQuery::class, ['query' => 'delete from widgets'])
        ->assertHasErrors()
        ->assertSee('read-only');

    WireBoostServer::tool(DatabaseQuery::class, ['query' => 'with t as (select 1) delete from widgets'])
        ->assertHasErrors()
        ->assertSee('read-only');

    // A query against a table that is not there failed; saying so is the answer.
    WireBoostServer::tool(DatabaseQuery::class, ['query' => 'select * from nope_missing'])
        ->assertHasErrors();
});

it('runs the query where the database itself refuses to write', function () {
    // The keyword list is a first line, not the guarantee: a function called
    // from a SELECT can write, and on other drivers so can `INTO OUTFILE`,
    // `setval()` and their kind. Here a function the query calls tries to
    // insert, and the connection — not the list — refuses it.
    config()->set('wire-boost.tools.database_query', true);

    Schema::create('widgets', function ($table) {
        $table->id();
        $table->string('label')->nullable();
    });

    $pdo = DB::connection()->getPdo();
    $pdo->sqliteCreateFunction('wire_sneak', static function () use ($pdo): int {
        $pdo->exec("insert into widgets (label) values ('sneaked')");

        return 1;
    });

    WireBoostServer::tool(DatabaseQuery::class, ['query' => 'select wire_sneak() as n'])
        ->assertHasErrors();

    expect(DB::table('widgets')->count())->toBe(0)
        // And the connection is the application's again afterwards.
        ->and(DB::table('widgets')->insert(['label' => 'mine']))->toBeTrue()
        ->and(DB::transactionLevel())->toBe(0);
});

it('wraps the query in a read-only transaction it always rolls back', function (string $driver, array $before) {
    config()->set('wire-boost.tools.database_query', true);

    $said = [];
    $connection = Mockery::mock(Connection::class);
    $connection->shouldReceive('getDriverName')->andReturn($driver);
    $connection->shouldReceive('statement')->andReturnUsing(function (string $sql) use (&$said): bool {
        $said[] = $sql;

        return true;
    });
    $connection->shouldReceive('beginTransaction')->once()->andReturnUsing(function () use (&$said): void {
        $said[] = 'BEGIN';
    });
    $connection->shouldReceive('select')->once()->andReturn([(object) ['n' => 1]]);
    $connection->shouldReceive('rollBack')->once()->andReturnUsing(function () use (&$said): void {
        $said[] = 'ROLLBACK';
    });

    DB::shouldReceive('connection')->andReturn($connection);

    WireBoostServer::tool(DatabaseQuery::class, ['query' => 'select 1 as n'])->assertOk();

    expect($said)->toBe([...$before, 'ROLLBACK']);
})->with([
    'postgres' => ['pgsql', ['BEGIN', 'SET TRANSACTION READ ONLY']],
    'mysql' => ['mysql', ['SET TRANSACTION READ ONLY', 'BEGIN']],
    'mariadb' => ['mariadb', ['SET TRANSACTION READ ONLY', 'BEGIN']],
    'anything else' => ['sqlsrv', ['BEGIN']],
]);

it('converts a relative path to an absolute url', function () {
    WireBoostServer::tool(GetAbsoluteUrl::class, ['path' => '/users'])
        ->assertOk()
        ->assertSee('/users');
});

it('reads log entries and the last error', function () {
    $log = sys_get_temp_dir().'/wire-boost-'.uniqid().'.log';
    file_put_contents($log, "[2026-06-27] testing.INFO: hello\n[2026-06-27] testing.ERROR: kaboom\n");
    config()->set('logging.channels.single.path', $log);

    WireBoostServer::tool(ReadLogEntries::class, ['entries' => 5])
        ->assertOk()
        ->assertSee('kaboom');

    WireBoostServer::tool(LastError::class)
        ->assertOk()
        ->assertSee('kaboom');

    unlink($log);
});

it('reports when there is no error and no log file', function () {
    $log = sys_get_temp_dir().'/wire-boost-'.uniqid().'.log';
    file_put_contents($log, "[2026-06-27] testing.INFO: all good\n");
    config()->set('logging.channels.single.path', $log);

    WireBoostServer::tool(LastError::class)
        ->assertOk()
        ->assertSee('No error entries');

    unlink($log);

    config()->set('logging.channels.single.path', $log);
    WireBoostServer::tool(ReadLogEntries::class)
        ->assertOk()
        ->assertSee('"count":0');
});

it('lists artisan commands with a filter', function () {
    WireBoostServer::tool(ListArtisanCommands::class)
        ->assertOk()
        ->assertSee('wire-boost:mcp');

    WireBoostServer::tool(ListArtisanCommands::class, ['filter' => 'wire-boost'])
        ->assertOk()
        ->assertSee('wire-boost:install');
});

it('lists routes with a filter', function () {
    app('router')->get('boost-test-route', fn () => 'ok')->name('boost.test');

    WireBoostServer::tool(ListRoutes::class)
        ->assertOk()
        ->assertSee('boost-test-route');

    WireBoostServer::tool(ListRoutes::class, ['filter' => 'boost-test-route'])
        ->assertOk()
        ->assertSee('boost.test');
});

it('guards the tinker tool behind a config flag', function () {
    config()->set('wire-boost.tools.tinker', false);

    WireBoostServer::tool(Tinker::class, ['code' => '1 + 1'])
        ->assertHasErrors()
        ->assertSee('disabled');
});

it('evaluates code when tinker is enabled', function () {
    config()->set('wire-boost.tools.tinker', true);
    app()->detectEnvironment(fn (): string => 'local');

    WireBoostServer::tool(Tinker::class, ['code' => '1 + 1'])
        ->assertOk()
        ->assertSee('2');

    WireBoostServer::tool(Tinker::class, ['code' => '"hello"'])
        ->assertOk()
        ->assertSee('hello');

    WireBoostServer::tool(Tinker::class, ['code' => '[1, 2, 3]'])
        ->assertOk()
        ->assertSee('[1,2,3]');

    WireBoostServer::tool(Tinker::class, ['code' => 'null'])
        ->assertOk()
        ->assertSee('NULL');

    WireBoostServer::tool(Tinker::class, ['code' => 'print "out"'])
        ->assertOk()
        ->assertSee('out');
});

it('rejects empty or invalid tinker code', function () {
    config()->set('wire-boost.tools.tinker', true);
    app()->detectEnvironment(fn (): string => 'local');

    WireBoostServer::tool(Tinker::class, ['code' => '  '])
        ->assertHasErrors()
        ->assertSee('No code');

    WireBoostServer::tool(Tinker::class, ['code' => 'this is not valid php $$'])
        ->assertHasErrors();
});

it('evaluates code only on a local application, unless told otherwise', function () {
    // Enabling the tool in a shared .env would otherwise hand a staging or
    // production box to whatever is on the other end of the MCP connection.
    config()->set('wire-boost.tools.tinker', true);

    WireBoostServer::tool(Tinker::class, ['code' => '1 + 1'])
        ->assertHasErrors()
        ->assertSee('local');

    config()->set('wire-boost.tools.tinker_outside_local', true);

    WireBoostServer::tool(Tinker::class, ['code' => '1 + 1'])
        ->assertOk()
        ->assertSee('2');
});

it('reads browser logs', function () {
    config()->set('wire-boost.tools.browser_logs', false);
    WireBoostServer::tool(BrowserLogs::class)
        ->assertHasErrors()
        ->assertSee('disabled');

    config()->set('wire-boost.tools.browser_logs', true);
    $path = sys_get_temp_dir().'/wire-boost-browser-'.uniqid().'.log';
    config()->set('wire-boost.browser_logs.path', $path);

    WireBoostServer::tool(BrowserLogs::class)
        ->assertOk()
        ->assertSee('No browser log');

    file_put_contents($path, "console.error: oops\nconsole.warn: careful\n");

    WireBoostServer::tool(BrowserLogs::class, ['entries' => 5])
        ->assertOk()
        ->assertSee('oops');

    unlink($path);
});
