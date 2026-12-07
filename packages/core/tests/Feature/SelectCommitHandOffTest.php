<?php

declare(strict_types=1);

use NyonCode\WireCore\WireCoreServiceProvider;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/*
 * Who a combobox hands its selection to.
 *
 * `commit` is the hand-off an editable table cell gives the shared combobox: the
 * cell owns the value and decides whether a pick stands. Every other combobox —
 * a form Select bound to a Livewire property, a table filter, a column filter, a
 * query-builder rule — owns its value through `selected` and is given no
 * `commit` at all (or `commit: null`, when an Alpine parent holds the state).
 *
 * From 2.10.0 the controller called `config.commit()` on every single pick and
 * every clear regardless, so each of those threw "commit is not a function".
 * The value still landed, which is why nothing server-side noticed.
 *
 * The controller itself runs here, in Node (tests/Fixtures/js/select-controller.mjs);
 * the browser half is workbench/scripts/verify-select-entangled-pick.mjs. The
 * bundle check fails when the source change ships without
 * `npm run build:core-assets`.
 */

/**
 * @return array<string, array{steps: list<array{step: string, error: string|null, selected: mixed}>, handed: list<mixed>}>
 */
function runSelectController(): array
{
    // One run answers every scenario; the tests below read their own.
    static $report = null;

    if ($report !== null) {
        return $report;
    }

    $node = (new ExecutableFinder)->find('node');

    if ($node === null) {
        test()->markTestSkipped('Node is not installed.');
    }

    $process = new Process([
        $node,
        __DIR__.'/../Fixtures/js/select-controller.mjs',
        dirname(WireCoreServiceProvider::ASSETS_PATH).'/resources/js/select/controller.js',
    ]);
    $process->mustRun();

    return $report = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
}

test('a combobox that owns its value picks and clears without a hand-off', function (string $scenario, mixed $picked, mixed $cleared) {
    $report = runSelectController()[$scenario];

    expect($report['steps'])->toBe([
        ['step' => 'pick', 'error' => null, 'selected' => $picked],
        ['step' => 'clear', 'error' => null, 'selected' => $cleared],
    ])->and($report['handed'])->toBe([]);
})->with([
    'a select bound to a Livewire property' => ['entangled', 'a', null],
    'an Alpine parent that gives no commit' => ['parent without commit', 'a', null],
    'a multiple select' => ['entangled multiple', ['a'], []],
]);

test('an editable cell is handed every pick and every clear', function () {
    $report = runSelectController()['cell'];

    expect($report['handed'])->toBe(['a', null])
        ->and(array_column($report['steps'], 'error'))->toBe([null, null])
        ->and(array_column($report['steps'], 'selected'))->toBe(['a', null]);
});

test('a cell that refuses the change keeps the value it holds', function () {
    $report = runSelectController()['refusing cell'];

    expect($report['handed'])->toBe(['a', null])
        ->and(array_column($report['steps'], 'selected'))->toBe(['b', 'b']);
});

test('the shipped bundle carries the check', function () {
    $bundle = file_get_contents(WireCoreServiceProvider::ASSETS_PATH.'/wire-core-dropdown.js');

    expect($bundle)->toMatch('/commitSelection\((\w+)\)\{if\(typeof (\w+)\.commit!="function"\)return;\2\.commit\(\1\)/');
});
