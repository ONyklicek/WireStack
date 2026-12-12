<?php

declare(strict_types=1);

use Illuminate\Foundation\Auth\User;
use NyonCode\WireCore\Actions\BulkAction;
use NyonCode\WireTable\Services\BulkActionRecords;
use NyonCode\WireTable\Table;

it('asks the action alone about a row that is not a model', function () {
    $this->actingAs(new class extends User {});

    $action = BulkAction::make('tag')->authorizeUsing(fn ($user, $row) => ($row['id'] ?? null) === 1);

    [$allowed, $skipped] = app(BulkActionRecords::class)->partition(Table::make(), $action, collect([['id' => 1], ['id' => 2]]));

    expect($allowed->all())->toBe([['id' => 1]])
        ->and($skipped)->toBe(1);
});

it('hands an untouched selection back when nothing is refused', function () {
    $records = collect([['id' => 1]]);

    [$allowed, $skipped] = app(BulkActionRecords::class)->partition(Table::make(), BulkAction::make('tag'), $records);

    expect($allowed)->toBe($records)->and($skipped)->toBe(0);
});
