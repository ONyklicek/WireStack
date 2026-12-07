<?php

declare(strict_types=1);

use NyonCode\WireCore\WireCoreServiceProvider;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/*
 * A morph that reaches a tree Alpine has already torn down initialises nothing
 * (resources/js/support/dead-morph.js).
 *
 * Save and leave before the answer is back, and Livewire morphs the old page's
 * elements after Alpine destroyed them: a clone of an element that had state
 * keeps a scope stack without its own data, and its bindings throw ("display is
 * not defined", "typing is not defined"). The guard marks the clone of a
 * disconnected element to be skipped, the way Alpine's own x-defer does.
 *
 * The guard runs here in Node against a stand-in for Alpine's clone hook; the
 * browser half, with the answer held until the page is gone, is
 * workbench/scripts/verify-dead-morph.mjs.
 */

/**
 * @return array<string, bool|null>
 */
function runDeadMorphGuard(): array
{
    $node = (new ExecutableFinder)->find('node');

    if ($node === null) {
        test()->markTestSkipped('Node is not installed.');
    }

    $module = 'file://'.realpath(dirname(WireCoreServiceProvider::ASSETS_PATH).'/resources/js/support/dead-morph.js');
    $script = <<<'JS'
        import(process.argv[1]).then(({ registerDeadMorphGuard }) => {
            const hooks = []
            registerDeadMorphGuard({ interceptClone: (hook) => hooks.push(hook) })
            const clone = (from) => { const to = { nodeType: 1 }; hooks.forEach((hook) => hook(from, to)); return to._x_ignore ?? null }
            process.stdout.write(JSON.stringify({
                hooks: hooks.length === 1,
                live: clone({ nodeType: 1, isConnected: true }),
                torn: clone({ nodeType: 1, isConnected: false }),
                text: (() => { const to = { nodeType: 3 }; hooks.forEach((hook) => hook({ nodeType: 3, isConnected: false }, to)); return to._x_ignore ?? null })(),
            }))
        })
        JS;

    $process = new Process([$node, '--input-type=module', '-e', $script, $module]);
    $process->mustRun();

    return json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
}

test('the clone of an element still on the page is left alone', function () {
    expect(runDeadMorphGuard())->toMatchArray(['hooks' => true, 'live' => null, 'text' => null]);
});

test('the clone of an element that has left the document is skipped', function () {
    expect(runDeadMorphGuard()['torn'])->toBeTrue();
});

test('the core bundle every page loads registers the guard', function () {
    $source = file_get_contents(dirname(WireCoreServiceProvider::ASSETS_PATH).'/resources/js/dropdown.js');
    $bundle = file_get_contents(WireCoreServiceProvider::ASSETS_PATH.'/wire-core-dropdown.js');

    expect($source)->toContain('registerDeadMorphGuard(window.Alpine)')
        ->and($bundle)->toMatch('/interceptClone\(\((\w),(\w)\)=>\{\1\?\.nodeType!==1\|\|\2\?\.nodeType!==1\|\|\1\.isConnected\|\|\(\2\._x_ignore=!0\)/');
});
