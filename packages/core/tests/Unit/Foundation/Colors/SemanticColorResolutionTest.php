<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Blade;
use NyonCode\WireCore\Actions\ModalFooterAction;
use NyonCode\WireCore\Foundation\Schema\Callout;
use NyonCode\WireCore\Foundation\View\Palette;

/*
 * The end-to-end colour path for the surfaces that used to answer a colour
 * question with something other than the colour asked for: a gray footer button
 * drawn primary, and an "informational" alert drawn a blue no setting could move.
 */

/** Render one footer button the way the modal host does. */
function renderFooterAction(ModalFooterAction $action): string
{
    return view('wire-core::actions.partials.modal-host-footer-action', [
        'footerAction' => $action->toArray(),
    ])->render();
}

it('draws a footer action with no colour as the neutral button, not a second primary', function () {
    // "Save & close" beside "Save": its getColor() defaults to gray, and the
    // filled path used to hand gray to the modal submit, whose neutral arm is
    // the primary accent.
    $html = renderFooterAction(ModalFooterAction::make('save-and-close'));

    expect($html)->toContain('bg-white')
        ->and($html)->toContain('text-gray-700')
        ->and($html)->not->toContain('bg-primary-600')
        ->and($html)->not->toContain('text-white');
});

it('draws a neutral footer action the same whether or not it is outlined', function () {
    $neutral = Palette::getModalFooterActionClasses('gray', outlined: true);

    expect(Palette::getModalFooterActionClasses('gray'))->toBe($neutral)
        ->and(Palette::getModalFooterActionClasses('secondary'))->toBe($neutral)
        ->and(Palette::getModalFooterActionClasses('not-a-colour'))->toBe($neutral)
        ->and(Palette::getModalFooterActionClasses('not-a-colour', outlined: true))->toBe($neutral);
});

it('still fills a footer action that names a hue', function () {
    expect(Palette::getModalFooterActionClasses('primary'))->toContain('bg-primary-600')
        ->and(Palette::getModalFooterActionClasses('danger'))->toContain('bg-red-600')
        ->and(Palette::getModalFooterActionClasses('danger', outlined: true))->toContain('border-red-700');
});

it('draws an outlined white footer action in ink the modal panel can show', function () {
    // The footer sits on a white panel (gray-700 in dark mode); white ink and a
    // white border there are invisible, and gray-900 on gray-700 barely reads.
    $classes = explode(' ', Palette::getModalFooterActionClasses('white', outlined: true));

    expect($classes)->toContain('bg-white', 'dark:bg-gray-700', 'border-gray-900', 'text-gray-900', 'dark:border-white', 'dark:text-white')
        ->and($classes)->not->toContain('text-white')
        ->and($classes)->not->toContain('border-white')
        ->and($classes)->not->toContain('dark:text-gray-900');
});

it('gives a neutral action a primary modal submit, on purpose', function () {
    // A gray "Export" is quiet in the toolbar; the button that confirms the
    // export is still the one thing its dialog asks for.
    $primary = Palette::getModalSubmitButtonClasses('primary');

    expect($primary)->toContain('bg-primary-600')
        ->and(Palette::getModalSubmitButtonClasses('gray'))->toBe($primary)
        ->and(Palette::getModalSubmitButtonClasses('secondary'))->toBe($primary);
});

it('draws an alert it does not own as the info role, not a hard-coded blue', function () {
    // `info` is cyan by default; the fallback used to be blue — one meaning,
    // two colours, and only one of them configurable.
    $info = Palette::getAlertColorClasses('info');

    expect($info)->toContain('bg-cyan-50')
        ->and(Palette::getAlertColorClasses('purple'))->toBe($info)
        ->and(Palette::getAlertColorClasses('primary'))->toBe($info)
        ->and(Palette::getAlertColorClasses('blue'))->toBe($info)
        ->and(Palette::getAlertColorClasses('not-a-colour'))->toBe($info)
        ->and($info)->not->toContain('blue');
});

it('moves the alert fallback with wire-core.colors.info', function () {
    config()->set('wire-core.colors.info', 'teal');

    expect(Palette::getAlertColorClasses('info'))->toContain('bg-teal-50')
        ->and(Palette::getAlertColorClasses('purple'))->toContain('bg-teal-50')
        ->and(Palette::getAlertColorClasses('not-a-colour'))->toContain('bg-teal-50');
});

it('draws a gray alert gray', function () {
    expect(Palette::getAlertColorClasses('gray'))->toContain('bg-gray-50')
        ->and(Palette::getAlertColorClasses('secondary'))->toBe(Palette::getAlertColorClasses('gray'));
});

it('renders a callout with no colour in the configured info hue', function () {
    config()->set('wire-core.colors.info', 'indigo');

    $html = Callout::make()->content('Heads up')->toHtml();

    expect($html)->toContain('bg-indigo-50')
        ->and($html)->not->toContain('bg-cyan-50');
});

it('colours a toast action named danger as danger, not as the toast type', function () {
    $html = Blade::render('<x-wire-notifications::toast-container />');

    // The map Alpine reads: `danger` must be a key, beside `error`.
    expect($html)->toContain('\u0022danger\u0022:\u0022text-red-600');
});
