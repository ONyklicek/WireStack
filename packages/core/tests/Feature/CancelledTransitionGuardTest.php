<?php

declare(strict_types=1);

use NyonCode\WireCore\WireCoreServiceProvider;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/*
 * A transition cut short is not an error (resources/js/support/cancelled-transition.js).
 *
 * Alpine rejects a cancelled leave transition with { isFromCancelledTransition:
 * true } and catches it a tick later; reopened inside that tick, the browser
 * reports it as an unhandled rejection. The guard marks exactly that reason as
 * handled and leaves every other rejection alone.
 */

/**
 * @return array<string, mixed>
 */
function runCancelledTransitionGuard(): array
{
    $node = (new ExecutableFinder)->find('node');

    if ($node === null) {
        test()->markTestSkipped('Node is not installed.');
    }

    $module = 'file://'.realpath(dirname(WireCoreServiceProvider::ASSETS_PATH).'/resources/js/support/cancelled-transition.js');
    $script = <<<'JS'
        import(process.argv[1]).then(({ registerCancelledTransitionGuard }) => {
            const listeners = []
            const target = { addEventListener: (type, listener) => listeners.push({ type, listener }) }
            registerCancelledTransitionGuard(target)
            registerCancelledTransitionGuard(target)
            const fire = (reason) => {
                let prevented = false
                listeners.forEach(({ listener }) => listener({ reason, preventDefault: () => { prevented = true } }))
                return prevented
            }
            process.stdout.write(JSON.stringify({
                listeners: listeners.length,
                type: listeners[0]?.type ?? null,
                cancelled: fire({ isFromCancelledTransition: true }),
                error: fire(new Error('boom')),
                empty: fire(undefined),
                lookalike: fire({ isFromCancelledTransition: 'yes' }),
            }))
        })
        JS;

    $process = new Process([$node, '--input-type=module', '-e', $script, $module]);
    $process->mustRun();

    return json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
}

test('it listens for unhandled rejections once, however often the bundle registers it', function () {
    expect(runCancelledTransitionGuard())->toMatchArray(['listeners' => 1, 'type' => 'unhandledrejection']);
});

test("Alpine's cancelled-transition rejection is marked as handled", function () {
    expect(runCancelledTransitionGuard()['cancelled'])->toBeTrue();
});

test('every other unhandled rejection is left to the browser', function () {
    expect(runCancelledTransitionGuard())->toMatchArray(['error' => false, 'empty' => false, 'lookalike' => false]);
});

test('the core bundle registers it', function () {
    $bundle = file_get_contents(dirname(WireCoreServiceProvider::ASSETS_PATH).'/dist/wire-core-dropdown.js');

    expect($bundle)->toContain('isFromCancelledTransition')->toContain('unhandledrejection');
})->skip(fn () => ! is_file(dirname(WireCoreServiceProvider::ASSETS_PATH).'/dist/wire-core-dropdown.js'), 'bundle not built');
