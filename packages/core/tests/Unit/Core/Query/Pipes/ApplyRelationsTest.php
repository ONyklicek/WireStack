<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use NyonCode\WireCore\Core\Query\JoinClause;
use NyonCode\WireCore\Core\Query\Pipes\ApplyRelations;
use NyonCode\WireCore\Core\Query\QueryPlan;

beforeEach(function () {
    Schema::create('test_users', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->foreignId('company_id')->nullable();
        $table->timestamps();
    });

    Schema::create('test_companies', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->timestamps();
    });
});

afterEach(function () {
    Schema::dropIfExists('test_users');
    Schema::dropIfExists('test_companies');
});

it('applies join clauses to builder', function () {
    $model = new class extends Model
    {
        protected $table = 'test_users';
    };

    $plan = new QueryPlan(
        joins: [
            new JoinClause(
                table: 'test_companies',
                alias: 'test_users_company',
                firstColumn: 'test_users.company_id',
                operator: '=',
                secondColumn: 'test_users_company.id',
                type: 'left',
            ),
        ],
    );

    $builder = $model->newQuery();
    $pipe = new ApplyRelations;
    $result = $pipe->handle($builder, $plan, fn (Builder $b, QueryPlan $p) => $b);

    $sql = $result->toRawSql();

    expect($sql)->toContain('left join')
        ->and($sql)->toContain('test_companies')
        ->and($sql)->toContain('test_users_company');
});

it('skips when no joins in plan', function () {
    $model = new class extends Model
    {
        protected $table = 'test_users';
    };

    $plan = new QueryPlan;
    $builder = $model->newQuery();
    $pipe = new ApplyRelations;
    $result = $pipe->handle($builder, $plan, fn (Builder $b, QueryPlan $p) => $b);

    $sql = $result->toRawSql();

    expect($sql)->not->toContain('join');
});

it('applies multiple joins', function () {
    $model = new class extends Model
    {
        protected $table = 'test_users';
    };

    $plan = new QueryPlan(
        joins: [
            new JoinClause(
                table: 'test_companies',
                alias: 'test_users_company',
                firstColumn: 'test_users.company_id',
                operator: '=',
                secondColumn: 'test_users_company.id',
                type: 'left',
            ),
            new JoinClause(
                table: 'test_companies',
                alias: 'test_users_parent',
                firstColumn: 'test_users.company_id',
                operator: '=',
                secondColumn: 'test_users_parent.id',
                type: 'inner',
            ),
        ],
    );

    $builder = $model->newQuery();
    $pipe = new ApplyRelations;
    $result = $pipe->handle($builder, $plan, fn (Builder $b, QueryPlan $p) => $b);

    $sql = $result->toRawSql();

    expect($sql)->toContain('left join')
        ->and($sql)->toContain('inner join');
});

function arJoinPlan(): QueryPlan
{
    return new QueryPlan(joins: [new JoinClause(
        table: 'test_companies',
        alias: 'test_users_company',
        firstColumn: 'test_users.company_id',
        operator: '=',
        secondColumn: 'test_users_company.id',
        type: 'left',
    )]);
}

it('keeps the developer\'s own select and aggregate columns when a join is added', function () {
    // The table's query() may select columns and add counts of its own; the
    // join used to replace all of it with `test_users.*`, so `orders_count`
    // and the rest vanished the moment a column sorted through a relation.
    $model = new class extends Model
    {
        protected $table = 'test_users';
    };
    $model->newQuery()->insert(['name' => 'Ada', 'company_id' => null]);

    $builder = $model->newQuery()
        ->select('id', 'name as label', 'test_users.company_id')
        ->selectRaw('42 as answer');

    $result = (new ApplyRelations)->handle($builder, arJoinPlan(), fn (Builder $b) => $b);
    $sql = $result->toSql();
    $row = $result->first();

    expect($sql)->toContain('"test_users"."id"')
        ->and($sql)->toContain('"test_users"."name" as "label"')
        ->and($sql)->not->toContain('"test_users".*')
        ->and($row?->getAttributes())->toMatchArray(['label' => 'Ada', 'answer' => 42]);
});

it('qualifies a bare star the developer selected', function () {
    $model = new class extends Model
    {
        protected $table = 'test_users';
    };

    $builder = $model->newQuery()->select('*')->selectRaw('1 as one');
    $sql = (new ApplyRelations)->handle($builder, arJoinPlan(), fn (Builder $b) => $b)->toSql();

    expect($sql)->toContain('"test_users".*')
        ->and($sql)->toContain('1 as one');
});
