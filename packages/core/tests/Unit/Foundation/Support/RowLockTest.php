<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use NyonCode\WireCore\Foundation\Support\RowLock;

/*
 * PostgreSQL refuses FOR UPDATE over the nullable side of an outer join, which
 * is what a table sorted or filtered by a relation reads through. Compiled, not
 * run: the connection below is never opened, so this holds without a server.
 */

class RowLockPgRow extends Model
{
    protected $connection = 'rowlock_pgsql';

    protected $table = 'rows';
}

class RowLockSqliteRow extends Model
{
    protected $table = 'rows';
}

beforeEach(function () {
    config(['database.connections.rowlock_pgsql' => [
        'driver' => 'pgsql',
        'host' => '127.0.0.1',
        'database' => 'never_opened',
        'username' => 'nobody',
        'password' => '',
        'prefix' => '',
    ]]);
});

it('locks only the model\'s own table over a join on PostgreSQL', function () {
    $sql = RowLock::forUpdate(RowLockPgRow::query()->leftJoin('tags', 'tags.id', '=', 'rows.tag_id'))->toSql();

    expect($sql)->toEndWith('for update of "rows"');
});

it('locks by the alias when the table has one', function () {
    $sql = RowLock::forUpdate(RowLockPgRow::query()->from('rows as r')->leftJoin('tags', 'tags.id', '=', 'r.tag_id'))->toSql();

    expect($sql)->toEndWith('for update of "r"');
});

it('takes a plain lock where nothing is joined, or the database locks through a join', function () {
    expect(RowLock::forUpdate(RowLockPgRow::query())->toSql())->toEndWith('for update')
        ->and(RowLock::forUpdate(RowLockSqliteRow::query()->leftJoin('tags', 'tags.id', '=', 'rows.tag_id'))->getQuery()->lock)->toBeTrue();
});
