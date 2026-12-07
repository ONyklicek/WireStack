<?php

declare(strict_types=1);

use NyonCode\WireCore\Foundation\Contracts\Polls;
use NyonCode\WireTable\Table;
use NyonCode\WireTable\Widgets\TableWidget;

it('speaks one polling vocabulary on a table and a widget', function () {
    $table = Table::make()->poll('10s')->pollOnlyVisible();
    $widget = (new class extends TableWidget {})->poll('10s')->pollOnlyVisible();

    expect($table)->toBeInstanceOf(Polls::class)
        ->and($widget)->toBeInstanceOf(Polls::class)
        ->and($table->getPollingInterval())->toBe($widget->getPollingInterval())
        ->and($table->isPollingOnlyVisible())->toBeTrue()
        ->and($widget->isPollingOnlyVisible())->toBeTrue()
        ->and($table->isPolling())->toBeTrue()
        ->and($widget->isPolling())->toBeTrue();
});

it('turns polling off with a null interval', function () {
    $table = Table::make()->poll('10s')->pollKeepAlive()->poll(null);
    $widget = (new class extends TableWidget {})->poll('10s')->poll(null);

    expect($table->isPolling())->toBeFalse()
        ->and($table->getPollingDirective())->toBeNull()
        ->and($table->isPollingKeepAlive())->toBeTrue()
        ->and($widget->isPolling())->toBeFalse();
});

it('keeps the widget pollingInterval() and pollingOnlyVisible() as deprecated aliases', function () {
    $widget = new class extends TableWidget {};

    expect(expectDeprecation(fn () => $widget->pollingInterval('30s'), 'Widget::pollingInterval', 'Widget::poll')->getPollingInterval())->toBe('30s')
        ->and(expectDeprecation(fn () => $widget->pollingOnlyVisible(false), 'Widget::pollingOnlyVisible', 'Widget::pollOnlyVisible')->isPollingOnlyVisible())->toBeFalse();
});
