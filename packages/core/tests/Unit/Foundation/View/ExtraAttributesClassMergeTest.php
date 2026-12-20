<?php

declare(strict_types=1);

use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Infolists\Components\TextEntry;
use NyonCode\WireCore\Infolists\Infolist;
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
