<?php

declare(strict_types=1);

use NyonCode\WireCore\Foundation\Colors\Color;
use NyonCode\WireCore\Foundation\Icons\Icon;
use NyonCode\WireCore\Foundation\Schema\Callout;
use NyonCode\WireForms\Components\Display\Alert;
use NyonCode\WireForms\Components\Rating;
use NyonCode\WireForms\Components\Slider;

it('renders an alert exactly as before, now through the shared callout setters', function () {
    $alert = Alert::make('notice')->title('Heads up')->warning()->icon('info')->dismissible()->content('Body');

    expect($alert->getTitle())->toBe('Heads up')
        ->and($alert->getHeading())->toBe('Heads up')
        ->and($alert->getColor())->toBe('warning')
        ->and($alert->getColorClasses())->toBe(Callout::make()->warning()->getColorClasses())
        ->and($alert->getIcon())->toBe('info')
        ->and($alert->isDismissible())->toBeTrue()
        ->and(Alert::make('plain')->getColor())->toBe('info');

    $html = $alert->toHtml();

    expect($html)->toContain('Heads up')->toContain('Body');
});

it('takes Closures and enums on the alert', function () {
    $alert = Alert::make('notice')->color(fn () => Color::Danger)->icon(fn () => Icon::trash)->heading(fn () => 'Gone');

    expect($alert->getColor())->toBe('danger')
        ->and($alert->getIcon())->toBe(Icon::trash->value())
        ->and($alert->getTitle())->toBe('Gone');
});

it('takes a colour Closure or enum on a rating', function () {
    expect(Rating::make('score')->color(fn () => 'danger')->getColor())->toBe('danger')
        ->and(Rating::make('score')->color(Color::Success)->getColorClasses())->toBe(Rating::make('score')->color('success')->getColorClasses())
        ->and(Rating::make('score')->getColor())->toBe('warning');
});

it('takes a colour Closure on a slider', function () {
    expect(Slider::make('volume')->color(fn () => '#f59e0b')->getColor())->toBe('#f59e0b')
        ->and(Slider::make('volume')->getColor())->toBe('var(--color-primary-600, #2563eb)');
});
