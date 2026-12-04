<?php

declare(strict_types=1);

use NyonCode\WireCore\Foundation\Icons\Icon;
use NyonCode\WireTable\Table;
use NyonCode\WireTable\Widgets\TableWidget;

it('sets the table empty state at once or piece by piece, each part a value or a Closure', function () {
    $table = Table::make()->emptyState('No orders', 'Create the first one', Icon::inbox);

    expect($table->getEmptyStateHeading())->toBe('No orders')
        ->and($table->getEmptyStateDescription())->toBe('Create the first one')
        ->and($table->getEmptyStateIcon())->toBe(Icon::inbox->value());

    $table = Table::make()
        ->emptyStateHeading(fn () => 'Nothing yet')
        ->emptyStateDescription(fn () => 'Really nothing')
        ->emptyStateIcon(fn () => Icon::inbox);

    expect($table->getEmptyStateHeading())->toBe('Nothing yet')
        ->and($table->getEmptyStateDescription())->toBe('Really nothing')
        ->and($table->getEmptyStateIcon())->toBe(Icon::inbox->value());
});

it('falls back to the translated table defaults', function () {
    $table = Table::make();

    expect($table->getEmptyStateHeading())->toBe(__('wire-table::messages.empty_heading'))
        ->and($table->getEmptyStateDescription())->toBe(__('wire-table::messages.empty_description'))
        ->and($table->getEmptyStateIcon())->toBeNull();
});

it('gives a widget the same emptyStateHeading() name for its message', function () {
    $widget = new class extends TableWidget {};

    expect($widget->getEmptyState())->toBe(__('wire-core::messages.widget_empty'))
        ->and($widget->emptyState(fn () => 'Quiet day')->getEmptyStateHeading())->toBe('Quiet day')
        ->and($widget->emptyStateHeading('Still quiet')->getEmptyState())->toBe('Still quiet');
});
