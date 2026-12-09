<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use NyonCode\WireForms\Support\SearchStateFingerprint;

/*
 * A search is renderless only when it provably changed nothing. The fingerprint
 * reads state by value, and has none — counted as a change — for anything it
 * cannot read that way.
 */

enum SsfSuit: string
{
    case Hearts = 'h';
    case Spades = 's';
}

class SsfLine extends Model
{
    protected $guarded = [];
}

it('reads scalars, arrays, enums, dates and collections by value', function () {
    $state = fn (string $kind, SsfSuit $suit, string $at, array $tags): array => [
        'kind' => $kind,
        'suit' => $suit,
        'at' => Carbon::parse($at),
        'tags' => collect($tags),
        'nested' => ['a' => [1, 2, ['b' => null]]],
    ];

    $base = SearchStateFingerprint::of($state('a', SsfSuit::Hearts, '2026-01-01 10:00', ['x']));

    expect($base)->toBeString()
        ->and(SearchStateFingerprint::of($state('a', SsfSuit::Hearts, '2026-01-01 10:00', ['x'])))->toBe($base)
        ->and(SearchStateFingerprint::of($state('b', SsfSuit::Hearts, '2026-01-01 10:00', ['x'])))->not->toBe($base)
        ->and(SearchStateFingerprint::of($state('a', SsfSuit::Spades, '2026-01-01 10:00', ['x'])))->not->toBe($base)
        ->and(SearchStateFingerprint::of($state('a', SsfSuit::Hearts, '2026-01-01 10:01', ['x'])))->not->toBe($base)
        ->and(SearchStateFingerprint::of($state('a', SsfSuit::Hearts, '2026-01-01 10:00', ['y'])))->not->toBe($base);
});

it('sees a model edited in place, its key, its existence and its relations', function () {
    $line = new SsfLine(['label' => 'L1']);
    $before = SearchStateFingerprint::of(['line' => $line]);

    $line->label = 'L2';
    $edited = SearchStateFingerprint::of(['line' => $line]);

    $line->setRelation('parent', new SsfLine(['label' => 'P']));
    $related = SearchStateFingerprint::of(['line' => $line]);

    $line->exists = true;

    expect($edited)->not->toBe($before)
        ->and($related)->not->toBe($edited)
        ->and(SearchStateFingerprint::of(['line' => $line]))->not->toBe($related);
});

it('has no fingerprint for an object it cannot read by value', function () {
    expect(SearchStateFingerprint::of(['thing' => new stdClass]))->toBeNull()
        ->and(SearchStateFingerprint::of(['fn' => fn () => 1]))->toBeNull();
});

it('has no fingerprint for state nested deeper than it follows', function () {
    $deep = 'leaf';

    for ($i = 0; $i < 12; $i++) {
        $deep = [$deep];
    }

    expect(SearchStateFingerprint::of(['deep' => $deep]))->toBeNull();
});

it('reads state again after a read that found something unreadable', function () {
    expect(SearchStateFingerprint::of(['thing' => new stdClass]))->toBeNull()
        ->and(SearchStateFingerprint::of(['kind' => 'a']))->toBeString();
});

it('has no fingerprint when reading the state throws', function () {
    $line = new class extends Model
    {
        public function getRelations()
        {
            throw new LogicException('unreadable');
        }
    };

    expect(SearchStateFingerprint::of(['line' => $line]))->toBeNull();
});
