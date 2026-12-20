<?php

declare(strict_types=1);

use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Infolists\Components\TextEntry;
use NyonCode\WireCore\Infolists\Infolist;
use NyonCode\WireCore\Widgets\BarChartWidget;
use NyonCode\WireCore\Widgets\ChartItem;
use NyonCode\WireCore\Widgets\CustomWidget;
use NyonCode\WireCore\Widgets\LineChartWidget;
use NyonCode\WireCore\Widgets\ListItem;
use NyonCode\WireCore\Widgets\ListWidget;
use NyonCode\WireCore\Widgets\ProgressItem;
use NyonCode\WireCore\Widgets\ProgressWidget;
use NyonCode\WireCore\Widgets\Stat;
use NyonCode\WireCore\Widgets\StatsOverviewWidget;

/*
 * Every surface that writes `class` itself and also echoes an author's
 * `extraAttributes()` used to put two `class` attributes on one tag, and the
 * browser keeps the first. Each tag below must carry exactly one, holding the
 * surface's own classes and the author's.
 */

/** The `class` values on the opening tag that carries `data-probe="…"`. */
function probedTagClasses(string $html, string $probe): array
{
    preg_match('/<[a-z]+\b[^<]*?data-probe="'.preg_quote($probe, '/').'"[^<]*?>/', $html, $tag);

    expect($tag)->not->toBeEmpty("a tag carrying data-probe=\"{$probe}\"");
    preg_match_all('/\sclass="([^"]*)"/', $tag[0], $classes);

    return $classes[1];
}

it('merges the class on a widget item into its own', function (Closure $render, string $own) {
    $classes = probedTagClasses($render(), 'item');

    expect($classes)->toHaveCount(1)
        ->and($classes[0])->toStartWith($own)
        ->and($classes[0])->toEndWith('probe-item');
})->with([
    'stat card' => [fn () => StatsOverviewWidget::make()
        ->stats([Stat::make('Revenue', '1')->extraAttributes(['class' => 'probe-item', 'data-probe' => 'item'])])
        ->toHtml(), 'wire-stat-card'],
    'progress row' => [fn () => ProgressWidget::make()
        ->items([ProgressItem::make('Disk')->value(10)->extraAttributes(['class' => 'probe-item', 'data-probe' => 'item'])])
        ->toHtml(), 'wire-progress-row'],
]);

it('writes a list item’s class alone, the <li> having none of its own', function () {
    $html = ListWidget::make()
        ->items([ListItem::make('One')->extraAttributes(['class' => 'probe-item', 'data-probe' => 'item'])])
        ->toHtml();

    expect(probedTagClasses($html, 'item'))->toBe(['probe-item']);
});

it('merges the class on an infolist entry into its root', function () {
    $html = Infolist::make()
        ->columns(3)
        ->record(['name' => 'Ada'])
        ->schema([TextEntry::make('name')->columnSpan(2)->extraAttributes(['class' => 'probe-entry', 'data-probe' => 'entry'])])
        ->toHtml();

    $classes = probedTagClasses($html, 'entry');

    expect($classes)->toHaveCount(1)
        ->and($classes[0])->toContain('probe-entry')
        ->and($classes[0])->not->toBe('probe-entry');
});

it('merges the class on an action button into the button’s own', function (?string $url) {
    $action = Action::make('go')->label('Go')->extraAttributes(['class' => 'probe-action', 'data-probe' => 'action']);

    if ($url !== null) {
        $action->url($url);
    }

    $classes = probedTagClasses($action->render(), 'action');

    expect($classes)->toHaveCount(1)
        ->and($classes[0])->toEndWith('probe-action')
        ->and($classes[0])->not->toBe('probe-action');
})->with(['button' => null, 'link' => '/somewhere']);

it('keeps the render array’s extra attributes an array, less the class', function () {
    $data = Action::make('go')->extraAttributes(['class' => 'probe-action', 'data-probe' => 'action'])->toButtonRenderArray();

    expect($data['extraAttributes'])->toBe(['data-probe' => 'action'])
        ->and($data['classes'])->toEndWith(' probe-action');
});

it('merges the class on an infolist action link into the link’s own', function () {
    $html = Infolist::make()
        ->record(['name' => 'Ada'])
        ->schema([
            TextEntry::make('name')->actions([
                Action::make('open')->label('Open')->url('/a')
                    ->extraAttributes(['class' => 'probe-link', 'data-probe' => 'link']),
            ]),
        ])
        ->toHtml();

    $classes = probedTagClasses($html, 'link');

    expect($classes)->toHaveCount(1)
        ->and($classes[0])->toStartWith('inline-flex')
        ->and($classes[0])->toEndWith('probe-link');
});

/*
 * `extraAttributes()` on a widget itself and on a bar-chart item was stored and
 * never drawn: no widget view echoed it. Each widget's card and each bar now
 * carry it, with the class merged like everywhere else.
 */
it('draws a widget’s own attributes on its card', function (Closure $make, string $own) {
    $widget = $make()->extraAttributes(['class' => 'probe-widget', 'data-probe' => 'widget']);

    $classes = probedTagClasses($widget->toHtml(), 'widget');

    expect($classes)->toHaveCount(1)
        ->and($classes[0])->toStartWith($own)
        ->and($classes[0])->toEndWith('probe-widget');
})->with([
    'stats overview' => [fn () => StatsOverviewWidget::make()->stats([Stat::make('Revenue', '1')]), 'wire-stats-overview'],
    'list' => [fn () => ListWidget::make()->items([ListItem::make('One')]), 'wire-list-widget'],
    'progress' => [fn () => ProgressWidget::make()->items([ProgressItem::make('Disk')->value(10)]), 'wire-progress-widget'],
    'chart' => [fn () => LineChartWidget::make(), 'wire-chart-widget'],
    'bar chart' => [fn () => BarChartWidget::make()->items([ChartItem::make('A')->value(1)]), 'wire-bar-chart-widget'],
    'custom' => [fn () => CustomWidget::make(), 'wire-custom-widget'],
]);

it('draws a chart item’s attributes on its bar, in every layout', function (string $type, string $variant) {
    $html = BarChartWidget::make()
        ->type($type)
        ->variant($variant)
        ->items([ChartItem::make('A')->value(3)->extraAttributes(['class' => 'probe-bar', 'data-probe' => 'bar'])])
        ->toHtml();

    expect(substr_count($html, 'data-probe="bar"'))->toBe(1)
        ->and(probedTagClasses($html, 'bar'))->toHaveCount(1)
        ->and(probedTagClasses($html, 'bar')[0])->toEndWith('probe-bar');
})->with([
    'horizontal' => ['horizontal', 'system'],
    'vertical system' => ['vertical', 'system'],
    'vertical finance' => ['vertical', 'finance'],
]);
