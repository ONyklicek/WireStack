<?php

declare(strict_types=1);

use NyonCode\WireCore\WireCoreServiceProvider;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

test('the dropdown bundle is shipped inside the package', function () {
    $bundle = WireCoreServiceProvider::ASSETS_PATH.'/wire-core-dropdown.js';

    expect(is_file($bundle))->toBeTrue()
        ->and(file_get_contents($bundle))->toContain('wireDropdown');
});

test('the package serves the dropdown bundle without publishing or a build step', function () {
    $response = $this->get('/wire-core/assets/dropdown.js');

    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toContain('javascript');
    expect($response->baseResponse)->toBeInstanceOf(BinaryFileResponse::class)
        ->and(file_get_contents($response->baseResponse->getFile()->getPathname()))->toContain('wireDropdown');
});

test('the shipped bundle keeps the panel pinned across Livewire morphs', function () {
    $bundle = WireCoreServiceProvider::ASSETS_PATH.'/wire-core-dropdown.js';

    // A Livewire morph can detach the trigger or strip Floating UI's inline
    // left/top styles, dropping the teleported panel into the top-left corner.
    // The compiled bundle must skip positioning against a disconnected node and
    // re-pin via a MutationObserver. This also fails if the dist drifts from the
    // source because the asset was not recompiled.
    expect(file_get_contents($bundle))
        ->toContain('isConnected')
        ->toContain('MutationObserver');
});

test('the source re-pins a panel whose coordinates a morph stripped, even when only the style changed', function () {
    $source = file_get_contents(dirname(WireCoreServiceProvider::ASSETS_PATH).'/resources/js/dropdown.js');

    // A poll tick re-rendering an open modal changes nothing on the panel but its
    // style attribute, so "every mutation was a style write" cannot mean "it was
    // ours" — the panel then stayed in the top-left corner for good. Ours means
    // the coordinates written are still on the element.
    expect($source)
        ->toContain('floating.style.left === pinned.left')
        ->toContain('floating.style.top === pinned.top');
});

test('the shipped bundle caps floating panels to the available viewport height', function () {
    $bundle = WireCoreServiceProvider::ASSETS_PATH.'/wire-core-dropdown.js';

    // The shared $float primitive must size panels to the room left after
    // flip/shift (availableHeight) with internal scroll, so a tall panel — a
    // calendar, a long option list — never spills off a short viewport. Fails if
    // the dist drifts from source because the asset was not recompiled.
    expect(file_get_contents($bundle))
        ->toContain('availableHeight')
        ->toContain('maxHeight')
        ->toContain('overflowY');
});

test('the shipped bundle supports the sheet-on-mobile mode', function () {
    $bundle = WireCoreServiceProvider::ASSETS_PATH.'/wire-core-dropdown.js';

    // Panels that opt into sheetOnMobile skip Floating UI below the breakpoint
    // (matchMedia) so their max-sm: bottom-sheet classes take over. Fails if the
    // dist drifts from source because the asset was not recompiled.
    expect(file_get_contents($bundle))
        ->toContain('matchMedia')
        ->toContain('sheetOnMobile');
});

test('the shipped bundle registers the sheet drag-to-dismiss directive', function () {
    $bundle = WireCoreServiceProvider::ASSETS_PATH.'/wire-core-dropdown.js';

    // The grabber's x-sheet-dismiss directive lets a mobile sheet be swiped down
    // to close. Fails if the dist drifts from source (asset not recompiled).
    expect(file_get_contents($bundle))
        ->toContain('sheet-dismiss')
        ->toContain('touchmove');
});

test('the named asset route resolves', function () {
    expect(route('wire-core.asset', ['asset' => 'dropdown'], false))
        ->toBe('/wire-core/assets/dropdown.js');
});

test('unknown assets return 404', function () {
    $this->get('/wire-core/assets/does-not-exist.js')->assertNotFound();
});

test('the shipped bundle registers the sheet focus-trap directive', function () {
    $bundle = WireCoreServiceProvider::ASSETS_PATH.'/wire-core-dropdown.js';

    // Mobile sheets trap focus like a dialog (aria-modal, Tab cycle, restore).
    // Fails if the dist drifts from source (asset not recompiled).
    expect(file_get_contents($bundle))
        ->toContain('focus-trap')
        ->toContain('aria-modal');
});

test('the shipped bundle registers the tabs and wizard Alpine data', function () {
    $bundle = WireCoreServiceProvider::ASSETS_PATH.'/wire-core-dropdown.js';

    // Standalone <x-wire::tabs>/<x-wire::wizard> tags depend on these Alpine
    // data factories; fails if the dist drifts from source.
    expect(file_get_contents($bundle))
        ->toContain('wireTabs')
        ->toContain('wireWizard')
        ->toContain('registerStep');
});

test('the shipped bundle registers the editable-cell Alpine data', function () {
    $bundle = WireCoreServiceProvider::ASSETS_PATH.'/wire-core-dropdown.js';

    // Inline-editable table cells (TextInput/Select/Toggle columns) depend on the
    // shared wireEditableCell factory; fails if the dist drifts from source.
    expect(file_get_contents($bundle))
        ->toContain('wireEditableCell')
        ->toContain('updateTableCell')
        // Sibling cells of one record sync their optimistic-lock version after a
        // commit so editing several fields of the same record (a panel, or two
        // cells of one table row) does not falsely conflict. Fails if the dist
        // drifts from source.
        ->toContain('wire-editable-committed');
});

test('the shared bundle keeps the reader half of the fill-drag guard', function () {
    $bundle = WireCoreServiceProvider::ASSETS_PATH.'/wire-core-dropdown.js';

    // The fill handle itself moved to wire-table's own bundle (ADR 0025 § step 10),
    // but the partial-morph guard did not: a targeted row write must not run over a
    // drag. Separate IIFEs cannot import from each other, so this half reads the
    // `wire-filling` body class the controller publishes. The writer half is
    // asserted in wire-table's FillHandleAssetTest, which owns both ends.
    expect(file_get_contents($bundle))
        ->toContain('classList.contains("wire-filling")')
        ->not->toContain('wireFillHandle');
});

test('the shipped bundle lifts a teleported panel above the surface that owns it', function () {
    $bundle = WireCoreServiceProvider::ASSETS_PATH.'/wire-core-dropdown.js';

    // Teleporting to <body> is what lets a panel escape an ancestor's overflow,
    // but it also drops the panel into the ROOT stacking context, where its
    // `z-50` class loses to a stacked action modal's ModalStack z-index (60 at
    // depth 1) — the panel then renders behind the modal it belongs to while
    // still reporting as visible to any DOM assertion. The bundle must resolve
    // the trigger's own layer and pin the panel above it. Fails if the dist
    // drifts from source (needs `npm run build:core-assets`).
    expect(file_get_contents($bundle))
        ->toContain('zIndex')
        ->toContain('getComputedStyle');
});

test('the source registers unconditionally so the bundle survives a wire:navigate', function () {
    $source = file_get_contents(
        dirname(WireCoreServiceProvider::ASSETS_PATH).'/resources/js/dropdown.js'
    );

    // `alpine:init` fires exactly once per document. A bundle that arrives after
    // a `wire:navigate` — the first page with a dropdown on it — would subscribe
    // to an event that already fired and register nothing, leaving every
    // `x-data="wireDropdown(...)"` on the new page evaluating against an empty
    // registry. So the listener may only be the cold-load fallback for a named,
    // idempotent registrar that also runs straight away when Alpine is up.
    expect($source)
        ->not->toMatch("/addEventListener\('alpine:init',\s*\(\s*\)\s*=>/")
        ->toMatch("/if \(window\.Alpine\) \{\s*(?:\/\/[^\n]*\n\s*)*registerWireCoreDropdown\(\)/")
        ->toMatch("/document\.addEventListener\('alpine:init', registerWireCoreDropdown\)/");

    // Data, magics AND directives share the one-shot problem, so all of them
    // must sit inside the registrar — not one of them may be left in a listener.
    preg_match('/const registerWireCoreDropdown = \(\) => \{(.*?)\n\}/s', $source, $matches);

    expect($matches[1] ?? '')
        ->toContain('if (registered || ! window.Alpine) return')
        ->toContain("magic('float'")
        ->toContain("magic('clickedInside'")
        ->toContain("data('wireDropdown'")
        ->toContain("data('wireContextMenu'")
        ->toContain("data('wireTabs'")
        ->toContain("data('wireWizard'")
        ->toContain("data('wireEditableCell'")
        ->toContain('registerSheetGesture(window.Alpine)')
        ->toContain('registerFocusTrap(window.Alpine)');
});

test('the shipped bundle carries the SPA-proof registration', function () {
    $bundle = WireCoreServiceProvider::ASSETS_PATH.'/wire-core-dropdown.js';

    // Minified shape of the idiom above:
    //   window.Alpine?r():document.addEventListener("alpine:init",r)
    //   r=()=>{g||!window.Alpine||(g=!0, …)}
    // Fails if the dist drifts from source (needs `npm run build:core-assets`).
    expect(file_get_contents($bundle))
        ->toMatch('/window\.Alpine\?\w+\(\):document\.addEventListener\("alpine:init",\w+\)/')
        ->toMatch('/\w+\|\|!window\.Alpine\|\|\(\w+=!0,/');
});

test('the shipped bundle registers the row context-menu Alpine data', function () {
    $bundle = WireCoreServiceProvider::ASSETS_PATH.'/wire-core-dropdown.js';

    // Table::rowContextMenu() renders x-data="wireContextMenu()"; fails if the
    // dist drifts from source (needs a rebuild via `npm run build:core-assets`).
    expect(file_get_contents($bundle))->toContain('wireContextMenu');
});

test('the partial patcher hooks Livewire even when the bundle arrives after it started', function () {
    $source = file_get_contents(
        dirname(WireCoreServiceProvider::ASSETS_PATH).'/resources/js/support/partials.js'
    );

    // `livewire:init` fires once per document. A bundle loaded after it — the
    // first page with a table, reached by `wire:navigate` — would wait for an
    // event that already fired, and every row patch after it would be lost.
    expect($source)
        ->not->toMatch("/addEventListener\('livewire:init',\s*\(\s*\)\s*=>/")
        ->toMatch("/if \(window\.Livewire\) registerWirePartials\(\)/")
        ->toMatch("/document\.addEventListener\('livewire:init', registerWirePartials\)/")
        // Idempotent, so a second copy of the bundle does not patch twice.
        ->toContain('window.__wirePartialsRegistered');

    expect(file_get_contents(WireCoreServiceProvider::ASSETS_PATH.'/wire-core-dropdown.js'))
        ->toContain('__wirePartialsRegistered');
});
