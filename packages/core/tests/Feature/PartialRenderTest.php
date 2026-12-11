<?php

declare(strict_types=1);

use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireCore\Foundation\Concerns\InteractsWithPartials;

/**
 * Rendering a named region instead of the view.
 *
 * The mechanism islands cannot provide: an island's name is re-evaluated inside
 * its own compiled view file, which never sees a loop variable, so there is no
 * island per record. A partial is chosen by the server at write time and named
 * by an ordinary HTML attribute, so it costs nothing per row.
 *
 * Everything below is about the **coverage rule**, because that is the part that
 * decides whether a partial response is correct rather than merely small: the
 * view is skipped only when every call queued a region and no property update
 * happened. A response that covered half of what changed is exactly the stale
 * number this work exists to avoid.
 */
class PrtHost extends Component
{
    use InteractsWithPartials;

    public int $renders = 0;

    public string $name = '';

    /** Writes one record and re-renders only that record's region. */
    public function writeOne(string $value): void
    {
        $this->renderPartial('row-1', fn (): string => '<tr wire:partial="row-1"><td>'.$value.'</td></tr>');
    }

    /** Writes one record and moves something outside it — two regions, one call. */
    public function writeAndTotal(string $value): void
    {
        $this->renderPartial('row-1', fn (): string => '<tr wire:partial="row-1"><td>'.$value.'</td></tr>');
        $this->renderPartial('total', fn (): string => '<span wire:partial="total">'.$value.'</span>');
    }

    /** A write that says nothing about what it changed. */
    public function writeBlind(): void {}

    public function render(): string
    {
        $this->renders++;

        return '<div>{{ $this->renders }}</div>';
    }
}

it('renders the region a write asked for, and not the view', function () {
    $test = Livewire::test(PrtHost::class);

    $test->call('writeOne', 'edited');

    expect($test->instance()->renders)->toBe(1)                   // mounted only
        ->and($test->effects['wirePartials'] ?? null)->toBeArray()
        ->and($test->effects['wirePartials'])->toHaveKey('row-1')
        ->and($test->effects['wirePartials']['row-1'])->toContain('edited')
        // The view did not run, so there is no html to morph over the top of it.
        ->and($test->effects['html'] ?? null)->toBeNull();
});

it('carries every region one call queued', function () {
    // A write whose effect reaches past the row it wrote — a total, a subtotal —
    // says so by queueing that region too. This is the whole discipline: what is
    // not named is not sent, and what is not sent is stale.
    $test = Livewire::test(PrtHost::class)->call('writeAndTotal', 'x');

    expect(array_keys($test->effects['wirePartials']))->toBe(['row-1', 'total'])
        ->and($test->instance()->renders)->toBe(1);
});

it('renders the view for a call that named no region', function () {
    // The default, and it has to be the default: a call that says nothing about
    // what it touched gets the full render.
    $test = Livewire::test(PrtHost::class)->call('writeBlind');

    expect($test->instance()->renders)->toBe(2)
        ->and($test->effects['wirePartials'] ?? null)->toBeNull();
});

it('renders the view when one call in the request named nothing', function () {
    // Two calls in one request is ordinary — a cell edit on the way to a
    // pagination click. One of them uncovered makes the whole response
    // uncoverable, and partials are dropped rather than sent alongside a partial
    // truth.
    $test = Livewire::test(PrtHost::class);

    $test->call('writeOne', 'edited');
    expect($test->instance()->renders)->toBe(1);

    // Fresh request, both calls: covered + uncovered.
    $second = Livewire::test(PrtHost::class);
    $second->call('writeOne', 'edited');
    $second->call('writeBlind');

    expect($second->instance()->renders)->toBe(2)
        ->and($second->effects['wirePartials'] ?? null)->toBeNull();
});

it('renders the view when a property was updated', function () {
    // A property update can change anything the view shows — a filter, a page, a
    // sort — so no set of regions can be said to cover it.
    $test = Livewire::test(PrtHost::class)->set('name', 'changed');

    expect($test->instance()->renders)->toBe(2)
        ->and($test->effects['wirePartials'] ?? null)->toBeNull();
});

/**
 * A component whose regions cover some of its properties and not others.
 */
class PrtScopedHost extends Component
{
    use InteractsWithPartials;

    public int $renders = 0;

    /** @var array<int, string> */
    public array $picked = [];

    public string $search = '';

    public string $pickedAt = '';

    public function updatedPicked(): void
    {
        $this->renderPartial('total', fn (): string => '<span wire:partial="total">'.count($this->picked).'</span>');
        $this->coverUpdatesWithPartials('picked');
    }

    public function writeOne(): void
    {
        $this->renderPartial('row-1', fn (): string => '<tr wire:partial="row-1"><td>1</td></tr>');
    }

    public function writeBlind(): void {}

    public function writeAndCoverAll(): void
    {
        $this->renderPartial('row-1', fn (): string => '<tr wire:partial="row-1"><td>1</td></tr>');
        $this->coverUpdatesWithPartials();
    }

    public function render(): string
    {
        $this->renders++;

        return '<div>{{ $this->renders }}</div>';
    }
}

/**
 * One request, its updates and its calls together — the way the browser sends
 * a commit, which Livewire::test() splits into separate requests.
 *
 * @param  class-string<Component>  $component
 * @param  array<string, mixed>  $updates
 * @param  list<string|array{0: string, 1: array<int, mixed>}>  $calls
 * @return array<string, mixed>
 */
function prtRequest(string $component, array $updates, array $calls): array
{
    config()->set('app.key', 'base64:'.base64_encode(random_bytes(32)));

    $snapshot = Livewire::test($component)->snapshot;

    $response = test()->withHeader('X-Livewire', 'true')->postJson(app('livewire')->getUpdateUri(), [
        'components' => [[
            'snapshot' => json_encode($snapshot),
            'updates' => $updates,
            'calls' => array_map(fn (string|array $call): array => [
                'method' => is_array($call) ? $call[0] : $call,
                'params' => is_array($call) ? $call[1] : [],
                'path' => '',
                'id' => (string) random_int(1, 99999),
                'metadata' => [],
            ], $calls),
        ]],
    ]);

    $response->assertOk();

    return $response->json('components.0.effects') ?? [];
}

it('covers an update under the paths the component named', function () {
    // `wire:model.live` and an entangle send the update with Livewire's own
    // `$commit`, which queues nothing and asks for nothing.
    $effects = prtRequest(PrtScopedHost::class, ['picked' => ['a', 'b']], ['$commit']);

    expect($effects['wirePartials'] ?? null)->toBe(['total' => '<span wire:partial="total">2</span>'])
        ->and($effects['html'] ?? null)->toBeNull();
});

it('covers a write below a named path', function () {
    $effects = prtRequest(PrtScopedHost::class, ['picked.0' => 'a'], ['$commit']);

    expect(array_keys($effects['wirePartials'] ?? []))->toBe(['total'])
        ->and($effects['html'] ?? null)->toBeNull();
});

it('renders the view when an update falls outside the named paths', function () {
    // The regions say what the pick moved; they say nothing about the search.
    $effects = prtRequest(PrtScopedHost::class, ['picked' => ['a'], 'search' => 'x'], ['$commit']);

    expect($effects['html'] ?? null)->toBeString()
        ->and($effects['wirePartials'] ?? null)->toBeNull();
});

it('does not mistake a sibling property for one below a named path', function () {
    $effects = prtRequest(PrtScopedHost::class, ['picked' => ['a'], 'pickedAt' => 'x'], ['$commit']);

    expect($effects['html'] ?? null)->toBeString()
        ->and($effects['wirePartials'] ?? null)->toBeNull();
});

it('renders the view when a covered call is followed by one that named nothing', function () {
    // The first call earned a skip; the second needs the view. Left standing,
    // the skip answered the request with neither.
    $effects = prtRequest(PrtHost::class, [], [['writeOne', ['edited']], 'writeBlind']);

    expect($effects['html'] ?? null)->toBeString()
        ->and($effects['wirePartials'] ?? null)->toBeNull();
});

it('keeps a skip it did not ask for', function () {
    // A component that skipped its own render for its own reasons keeps that
    // skip, whatever this hook decides about partials.
    $effects = prtRequest(PrtSelfSkippingHost::class, [], ['skipAndQueue', 'skipOnly']);

    expect($effects['html'] ?? null)->toBeNull();
});

class PrtSelfSkippingHost extends Component
{
    use InteractsWithPartials;

    public function skipAndQueue(): void
    {
        $this->skipRender();
        $this->renderPartial('row-1', fn (): string => '<tr wire:partial="row-1"><td>1</td></tr>');
    }

    public function skipOnly(): void
    {
        $this->skipRender();
    }

    public function render(): string
    {
        return '<div>x</div>';
    }
}

it('covers every update when the component names no path', function () {
    $effects = prtRequest(PrtScopedHost::class, ['search' => 'x'], ['writeAndCoverAll']);

    expect($effects)->not->toHaveKey('html')
        ->and(array_keys($effects['wirePartials'] ?? []))->toBe(['row-1']);
});

it('renders the view when an update came with a partial and no path was named', function () {
    $effects = prtRequest(PrtScopedHost::class, ['search' => 'x'], ['writeOne']);

    expect($effects)->toHaveKey('html');
});
