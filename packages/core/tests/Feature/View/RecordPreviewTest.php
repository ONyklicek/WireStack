<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Blade;
use NyonCode\WireCore\Exceptions\RecordPreviewException;
use NyonCode\WireCore\Foundation\Contracts\WireException;
use NyonCode\WireCore\Foundation\Enums\PreviewDevice;
use NyonCode\WireCore\Foundation\View\RecordPreview;

/*
 * <x-wire::record-preview> — the one renderer behind the preview tag, the
 * PreviewAction slide-over and a panel page's preview section. What is worth
 * holding down is the frame's attributes (the URL exactly as given, the safe
 * sandbox, lazy, a title, the referrer policy), the switcher's markup and the
 * wiring that reloads the frame after the host's save.
 */

it('renders the frame with the URL exactly as the application built it', function () {
    $url = 'https://example.test/preview/posts/7?expires=123&signature=abc';

    $html = Blade::render('<x-wire::record-preview :url="$url" />', ['url' => $url]);

    expect($html)
        ->toContain('data-testid="record-preview-frame"')
        ->toContain('src="'.e($url).'"')
        ->toContain('data-preview-src="'.e($url).'"')
        ->toContain('loading="lazy"')
        ->toContain('referrerpolicy="no-referrer"')
        ->toContain('title="Record preview"')
        ->toContain('wire:ignore');
});

it('sandboxes the frame with scripts but never beside allow-same-origin by default', function () {
    $html = (new RecordPreview(url: '/preview/1'))->toHtml();

    expect($html)->toContain('sandbox="allow-scripts allow-popups allow-popups-to-escape-sandbox"')
        ->and($html)->not->toContain('allow-same-origin');
});

it('takes a sandbox of its own, and drops the attribute for null', function () {
    expect((new RecordPreview(url: '/p', sandbox: ''))->toHtml())->toContain('sandbox=""')
        ->and((new RecordPreview(url: '/p', sandbox: 'allow-scripts allow-same-origin'))->toHtml())
        ->toContain('sandbox="allow-scripts allow-same-origin"')
        ->and((new RecordPreview(url: '/p', sandbox: null))->toHtml())->not->toContain('sandbox=');
});

it('draws a switcher button per device, with the opening one pressed', function () {
    $html = Blade::render('<x-wire::record-preview url="/p" device="tablet" />');

    expect($html)
        ->toContain('data-testid="record-preview-device-desktop"')
        ->toContain('data-testid="record-preview-device-tablet"')
        ->toContain('data-testid="record-preview-device-mobile"')
        ->toContain('data-wire="record-preview-device"')
        ->toContain('width: 768px;');

    // The tablet button is the pressed one on the first paint, before Alpine runs.
    expect($html)->toMatch('/data-testid="record-preview-device-tablet"[^>]*aria-pressed="true"/')
        ->toMatch('/data-testid="record-preview-device-desktop"[^>]*aria-pressed="false"/');
});

it('draws no switcher for a single device', function () {
    $html = (new RecordPreview(url: '/p', devices: [PreviewDevice::Mobile]))->toHtml();

    expect($html)->not->toContain('record-preview-device-')
        ->and($html)->toContain('width: 375px;');
});

it('hands the switcher its widths and the save it reloads on', function () {
    $html = (new RecordPreview(url: '/p', devices: ['desktop', 'mobile'], refreshOn: ['save', 'publish']))->toHtml();

    // `@js` hands an array over as JSON.parse('…') with its quotes \u-escaped.
    preg_match("/x-data=\"wireRecordPreview\\(JSON\\.parse\\('(.*?)'\\)\\)\"/", $html, $match);

    $config = json_decode(json_decode('"'.($match[1] ?? '').'"'), true);

    expect($config)->toBe([
        'device' => 'desktop',
        'widths' => ['desktop' => '100%', 'mobile' => '375px'],
        'refreshOn' => ['save', 'publish'],
    ]);
});

it('reloads on save by default and on nothing when told so', function () {
    expect((new RecordPreview(url: '/p'))->refreshOn)->toBe(['save'])
        ->and((new RecordPreview(url: '/p', refreshOn: null))->refreshOn)->toBe([])
        ->and((new RecordPreview(url: '/p', refreshOn: ''))->refreshOn)->toBe([]);
});

it('links to the preview in a new tab unless told not to', function () {
    expect((new RecordPreview(url: '/p'))->toHtml())->toContain('data-testid="record-preview-open"')
        ->toContain('rel="noopener noreferrer"')
        ->and((new RecordPreview(url: '/p', newTabLink: false))->toHtml())->not->toContain('record-preview-open');
});

it('carries a title, a height and extra attributes of its own', function () {
    $html = Blade::render('<x-wire::record-preview url="/p" title="Homepage" height="40rem" class="mt-4" />');

    expect($html)->toContain('title="Homepage"')
        ->toContain('height: 40rem;')
        ->toContain('mt-4');
});

it('draws nothing without a URL', function () {
    expect((new RecordPreview)->toHtml())->toBe('')
        ->and((new RecordPreview(url: ''))->toHtml())->toBe('')
        ->and(trim(Blade::render('<x-wire::record-preview :url="null" />')))->toBe('');
});

it('refuses a device it does not know', function () {
    expect(fn () => new RecordPreview(url: '/p', devices: ['desktop', 'watch']))
        ->toThrow(RecordPreviewException::class, 'Unknown preview device [watch]');

    expect(fn () => new RecordPreview(url: '/p', device: 'watch'))
        ->toThrow(fn (RecordPreviewException $e) => expect($e)->toBeInstanceOf(WireException::class)
            ->and($e)->toBeInstanceOf(InvalidArgumentException::class));
});

it('names each device with a width, a label and an icon', function () {
    expect(PreviewDevice::Desktop->width())->toBe('100%')
        ->and(PreviewDevice::Tablet->label())->toBe('Tablet')
        ->and(PreviewDevice::Mobile->icon())->toBe('outline:device-phone-mobile')
        ->and(PreviewDevice::tryResolve(PreviewDevice::Tablet))->toBe(PreviewDevice::Tablet)
        ->and(PreviewDevice::tryResolve('nope'))->toBeNull();
});
