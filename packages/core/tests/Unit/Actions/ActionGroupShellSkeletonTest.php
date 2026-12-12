<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\View;
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Actions\ActionGroup;
use NyonCode\WireCore\Actions\BaseAction;
use NyonCode\WireCore\Actions\Contracts\ResolvesActionClick;

/**
 * Byte-identity guard for the action group's shell (ActionGroup::render()).
 *
 * A group in a table's action column is a trigger and a teleported panel around
 * the menu items, and the shell was the group view rendered once per row (with
 * the sheet grabber it includes, two views a row). It is now compiled once per
 * shape with the items as a slot. The reference is the view rendered directly;
 * the floating-ui scaffolding the view emits once per request is reset before
 * each side, so both carry it on their first render and only there.
 *
 * If this fails, the skeleton is wrong — not the test.
 */
function gsRecord(int|string $id = 1): Model
{
    $record = new class extends Model
    {
        protected $guarded = [];

        protected $table = 'gs_records';
    };
    $record->forceFill(['id' => $id, 'name' => 'Row '.$id]);

    return $record;
}

function gsClick(): ResolvesActionClick
{
    return new class implements ResolvesActionClick
    {
        public function clickHandler(BaseAction $action, ?Model $record): string
        {
            return sprintf("run('%s','%s')", $record?->getKey() ?? '', $action->getName());
        }
    };
}

/**
 * A fresh page: forget that the scaffolding went out, and hold a render open
 * around what follows. Blade forgets `@once` whenever the outermost render
 * ends, and a table renders its groups inside its own view — a group rendered
 * on its own would carry the scaffolding every time, on either path.
 */
function gsFreshRequest(): void
{
    while (! View::doneRendering()) {
        View::decrementRender();
    }
    View::flushState();
    View::incrementRender();
}

function gsClassic(ActionGroup $group, ?Model $record): string
{
    return view('wire-core::actions.group', ['group' => $group, 'record' => $record, 'click' => gsClick()])->render();
}

/** @return array<string, Closure(): ActionGroup> */
function gsShapes(): array
{
    $items = fn () => [
        Action::make('open')->label('Open')->url(fn ($r) => '/r/'.$r->getKey()),
        Action::make('edit')->label('Edit')->icon('outline:pencil'),
        Action::make('del')->label('Delete')->color('danger')->disabled(fn ($r) => $r->getKey() === 2),
    ];

    return [
        'plain' => fn () => ActionGroup::make($items()),
        'labelled' => fn () => ActionGroup::make($items())->label('More')->icon('outline:ellipsis-horizontal'),
        'closure label' => fn () => ActionGroup::make($items())->label(fn ($record) => 'Row '.$record->getKey()),
        'tooltip' => fn () => ActionGroup::make($items())->tooltip('Actions'),
        'coloured' => fn () => ActionGroup::make($items())->color('danger'),
        'no sheet' => fn () => ActionGroup::make($items())->sheetOnMobile(false),
        'one visible on a row' => fn () => ActionGroup::make([
            Action::make('a')->label('A'),
            Action::make('b')->label('B')->visible(fn ($r) => $r->getKey() !== 2),
        ]),
        'lazy' => fn () => ActionGroup::make($items())->lazyMenu(),
    ];
}

it('renders byte-identically to the view it replaces, scaffolding once', function (Closure $make) {
    $keys = [1, 2, 3, "a'b", 'a&b', 'a<x>b'];

    gsFreshRequest();
    $group = $make();
    $compiled = array_map(fn ($key) => $group->render(gsRecord($key), gsClick()), $keys);

    gsFreshRequest();
    $classic = array_map(fn ($key) => gsClassic($make(), gsRecord($key)), $keys);

    // The compiled shell is trimmed, as every skeleton is; the scaffolding the
    // first group carries comes before it. Whitespace between tags aside, the
    // markup is the view's.
    $squash = fn (string $html) => preg_replace('/>\s+</', '><', trim($html));

    foreach ($keys as $i => $key) {
        expect($squash($compiled[$i]))->toBe($squash($classic[$i]), 'key '.var_export($key, true));
    }

    expect($compiled[1])->not->toContain('WIRE_SLOT');
})->with(gsShapes());

it('renders the shell once per shape, not once per row', function () {
    gsFreshRequest();
    $group = ActionGroup::make([
        Action::make('open')->label('Open')->url(fn ($r) => '/r/'.$r->getKey()),
        Action::make('edit')->label('Edit'),
    ]);
    $group->render(gsRecord(0), gsClick());

    $count = 0;
    $names = [];
    View::composer('*', function ($view) use (&$count, &$names): void {
        $count++;
        $names[] = $view->name();
    });

    foreach (range(1, 20) as $id) {
        $html = $group->render(gsRecord($id), gsClick());
        expect($html)->toContain('href="/r/'.$id.'"')->toContain("run(&#039;{$id}&#039;,&#039;edit&#039;)");
    }

    expect($count)->toBe(0, implode(',', array_unique($names)));
});

afterEach(function () {
    while (! View::doneRendering()) {
        View::decrementRender();
    }
    View::flushState();
});

it('renders the scaffolding for the first group of a page and no other', function () {
    $group = ActionGroup::make([Action::make('a')->label('A'), Action::make('b')->label('B')]);

    $rendered = 0;
    View::composer('wire-core::partials.floating-assets', function () use (&$rendered): void {
        $rendered++;
    });

    gsFreshRequest();
    foreach (range(1, 5) as $id) {
        $group->render(gsRecord($id), gsClick());
    }

    // And the view, rendered for a row of its own after the compiled path, sees
    // the same once-key and leaves it out too.
    gsClassic($group, gsRecord(6));

    expect($rendered)->toBe(1);
});
