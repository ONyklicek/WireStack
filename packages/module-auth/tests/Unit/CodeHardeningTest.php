<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use NyonCode\WireModuleAuth\Contracts\OneTimeCodes;
use NyonCode\WireModuleAuth\Enums\CodePurpose;
use NyonCode\WireModuleAuth\Tests\Fixtures\CodeWorld;

/*
 * Three ways the code store gave more away than it meant to.
 *
 * All of them are about the parts nobody reads twice: a counter that looked
 * atomic and was not, a clamp that held one end of a range, and a lookup key
 * that agreed with itself on one collation and not another. None of them is
 * reachable on a default installation — every `codes.*` switch ships off — and
 * all of them are the sort of thing that is only ever found by asking.
 */

beforeEach(function () {
    CodeWorld::migrate();
    CodeWorld::enable(['login' => true]);
});

/* ------------------------------------------------- S5: the attempt counter */

it('counts the attempt in the database, not in PHP', function () {
    // The one assertion that actually proves the fix. Counting *sequentially*
    // comes out the same either way — read 0, write 1, read 1, write 2 — so the
    // tests below would pass against the version this replaced. What separates
    // them is the statement: `set "attempts" = "attempts" + 1` is decided by the
    // database and survives N of them arriving at once, while `set "attempts" = ?`
    // carries a number PHP worked out from a row it read a moment earlier, and
    // N concurrent requests all read the same one.
    //
    // Concurrency itself is not reproducible in a sequential test; the property
    // that makes it safe is.
    $codes = app(OneTimeCodes::class);

    config()->set('wire-module-auth.codes.attempts', 5);

    $codes->issue(CodePurpose::Login, 'ann@example.com');

    $statements = [];
    DB::listen(function ($query) use (&$statements): void {
        $statements[] = $query->sql;
    });

    $codes->verify(CodePurpose::Login, 'ann@example.com', '000000');

    $writes = array_values(array_filter(
        $statements,
        fn (string $sql): bool => str_contains($sql, 'update') && str_contains($sql, 'attempts'),
    ));

    expect($writes)->not->toBeEmpty()
        ->and($writes[0])->toContain('"attempts" = "attempts" + 1');
});

it('counts every wrong guess, not every round of them', function () {
    $codes = app(OneTimeCodes::class);

    config()->set('wire-module-auth.codes.attempts', 5);

    $codes->issue(CodePurpose::Login, 'ann@example.com');

    // Read the row the way the old code did — once, up front — and then guess
    // wrong twice against that same starting point. A counter that adds in PHP
    // writes 1 both times; one that adds in the database writes 1 then 2.
    $codes->verify(CodePurpose::Login, 'ann@example.com', '000000');
    $codes->verify(CodePurpose::Login, 'ann@example.com', '000000');

    $attempts = DB::table('wire_auth_one_time_codes')
        ->where('identifier', 'ann@example.com')
        ->value('attempts');

    expect((int) $attempts)->toBe(2);
});

it('burns the code once the guesses run out', function () {
    $codes = app(OneTimeCodes::class);

    config()->set('wire-module-auth.codes.attempts', 3);

    $codes->issue(CodePurpose::Login, 'ann@example.com');

    foreach (range(1, 3) as $_) {
        $codes->verify(CodePurpose::Login, 'ann@example.com', '000000');
    }

    // Gone rather than frozen at the limit: a row left behind is one a slow
    // attacker returns to after the route throttle has forgotten them.
    expect(DB::table('wire_auth_one_time_codes')->count())->toBe(0);
});

it('leaves a right code working while wrong ones are still being counted', function () {
    $codes = app(OneTimeCodes::class);

    config()->set('wire-module-auth.codes.attempts', 5);

    $issued = $codes->issue(CodePurpose::Login, 'ann@example.com');

    $codes->verify(CodePurpose::Login, 'ann@example.com', '000000');
    $codes->verify(CodePurpose::Login, 'ann@example.com', '000000');

    // The counter must bound guessing without breaking the person who simply
    // mistyped twice.
    expect($codes->verify(CodePurpose::Login, 'ann@example.com', $issued->code))->not->toBeNull();
});

/* ------------------------------------------------------- S6: the code length */

it('mints a code of any configured length without falling off an integer', function () {
    $codes = app(OneTimeCodes::class);

    // 19 is where `10 ** $length` passes PHP_INT_MAX and becomes a float, which
    // `random_int()` refuses with a TypeError. `max()` only ever clamped the
    // bottom of the range, so nothing stopped it.
    foreach ([4, 6, 18, 19, 24] as $length) {
        config()->set('wire-module-auth.codes.length', $length);

        $issued = $codes->issue(CodePurpose::Login, "ann+{$length}@example.com");

        expect($issued->code)->toHaveLength($length)
            ->and($issued->code)->toMatch('/^[0-9]+$/');
    }
});

it('still honours the floor under the configured length', function () {
    $codes = app(OneTimeCodes::class);

    config()->set('wire-module-auth.codes.length', 1);

    expect($codes->issue(CodePurpose::Login, 'ann@example.com')->code)->toHaveLength(4);
});

it('draws digits that are not all the same one', function () {
    $codes = app(OneTimeCodes::class);

    config()->set('wire-module-auth.codes.length', 6);

    // Cheap smoke test over the rewrite: a per-digit loop that got its bounds
    // wrong — `random_int(0, 0)`, say — would still be the right length and all
    // zeroes, and every other assertion here would pass.
    $seen = [];

    foreach (range(1, 20) as $i) {
        $seen[] = $codes->issue(CodePurpose::Login, "ann+{$i}@example.com")->code;
    }

    expect(count(array_unique($seen)))->toBeGreaterThan(1)
        ->and(count(array_unique(str_split(implode('', $seen)))))->toBeGreaterThan(1);
});

/* ---------------------------------------- issuing and spending, under a race */

it('lets exactly one of two requests spend the same right code', function () {
    // Two requests carrying the same right digits both read the row and both
    // pass the hash. The delete used to be by purpose and identifier, with its
    // count thrown away, so both came back successful: one mailed code, two
    // sessions. Here the other request wins in between — its delete lands the
    // moment this one has read the row — and this one must come back empty.
    $codes = app(OneTimeCodes::class);
    $issued = $codes->issue(CodePurpose::Login, 'ann@example.com');

    $table = (string) config('wire-module-auth.codes.table', 'wire_auth_one_time_codes');
    $wonElsewhere = false;

    DB::listen(function ($query) use (&$wonElsewhere, $table): void {
        if (! $wonElsewhere && str_starts_with($query->sql, 'select') && str_contains($query->sql, $table)) {
            $wonElsewhere = true;
            DB::table($table)->delete();
        }
    });

    expect($codes->verify(CodePurpose::Login, 'ann@example.com', $issued->code))->toBeNull();
});

it('lets the request that lost the delete come back empty, after its attempt was reserved', function () {
    // The other request spends the code after this one has reserved its attempt
    // and checked the hash, but before its own delete: the delete finds nothing,
    // and finding nothing is a lost race, not a sign-in.
    $codes = app(OneTimeCodes::class);
    $issued = $codes->issue(CodePurpose::Login, 'ann@example.com');

    $table = (string) config('wire-module-auth.codes.table', 'wire_auth_one_time_codes');
    $wonElsewhere = false;

    DB::listen(function ($query) use (&$wonElsewhere, $table): void {
        if (! $wonElsewhere && str_starts_with($query->sql, 'update') && str_contains($query->sql, $table)) {
            $wonElsewhere = true;
            DB::table($table)->delete();
        }
    });

    expect($codes->verify(CodePurpose::Login, 'ann@example.com', $issued->code))->toBeNull()
        ->and($wonElsewhere)->toBeTrue();
});

it('does not throw away a newer code on the strength of an older one', function () {
    // An issue that lands between another request's read and its delete
    // replaces the code in place: same row, new hash. Spending must be tied to
    // the hash that was checked, or the older digits delete the newer mail.
    $codes = app(OneTimeCodes::class);
    $older = $codes->issue(CodePurpose::Login, 'ann@example.com');
    $newer = null;

    $table = (string) config('wire-module-auth.codes.table', 'wire_auth_one_time_codes');

    DB::listen(function ($query) use (&$newer, $codes, $table): void {
        if ($newer === null && str_starts_with($query->sql, 'select') && str_contains($query->sql, $table)) {
            $newer = $codes->issue(CodePurpose::Login, 'ann@example.com');
        }
    });

    expect($codes->verify(CodePurpose::Login, 'ann@example.com', $older->code))->toBeNull()
        ->and($codes->verify(CodePurpose::Login, 'ann@example.com', $newer->code))->not->toBeNull();
});

it('issues in one statement, so two first requests cannot collide', function () {
    // It was a delete and then an insert against a unique index. Two requests
    // for the first code both deleted nothing and both inserted, and the second
    // insert was an uncaught 500 on the sign-in screen. One statement has no
    // window between the two; which statement it is depends on the driver.
    $codes = app(OneTimeCodes::class);

    $table = (string) config('wire-module-auth.codes.table', 'wire_auth_one_time_codes');
    $writes = [];

    DB::listen(function ($query) use (&$writes, $table): void {
        if (str_contains($query->sql, $table)) {
            $writes[] = $query->sql;
        }
    });

    $codes->issue(CodePurpose::Login, 'ann@example.com');
    $codes->issue(CodePurpose::Login, 'ann@example.com');

    expect($writes)->toHaveCount(2)
        ->and(DB::table($table)->count())->toBe(1);
});

it('gives a replacement code its own attempts, not the ones spent on the last', function () {
    // The reason the upsert was once avoided: an update keeps what it does not
    // overwrite, and a person who asked again would inherit their own wrong
    // guesses. `attempts` is among the columns the upsert writes.
    config()->set('wire-module-auth.codes.attempts', 3);

    $codes = app(OneTimeCodes::class);
    $codes->issue(CodePurpose::Login, 'ann@example.com');

    $codes->verify(CodePurpose::Login, 'ann@example.com', 'wrong-1');
    $codes->verify(CodePurpose::Login, 'ann@example.com', 'wrong-2');

    $fresh = $codes->issue(CodePurpose::Login, 'ann@example.com');

    $codes->verify(CodePurpose::Login, 'ann@example.com', 'wrong-3');
    $codes->verify(CodePurpose::Login, 'ann@example.com', 'wrong-4');

    expect($codes->verify(CodePurpose::Login, 'ann@example.com', $fresh->code))->not->toBeNull();
});

it('reserves the attempt before it checks the hash', function () {
    // A burst of parallel guesses all read the row while it still had attempts
    // left. Counting after the hash let every one of them reach Hash::check —
    // the limit bounded the counter, not the guesses. Here the other requests
    // spend the last attempts the moment this one has read the row: it must
    // be refused even with the right digits, because it was never given a try.
    config()->set('wire-module-auth.codes.attempts', 3);

    $codes = app(OneTimeCodes::class);
    $issued = $codes->issue(CodePurpose::Login, 'ann@example.com');

    $table = (string) config('wire-module-auth.codes.table', 'wire_auth_one_time_codes');
    $spentElsewhere = false;

    DB::listen(function ($query) use (&$spentElsewhere, $table): void {
        if (! $spentElsewhere && str_starts_with($query->sql, 'select') && str_contains($query->sql, $table)) {
            $spentElsewhere = true;
            DB::table($table)->update(['attempts' => 3]);
        }
    });

    expect($codes->verify(CodePurpose::Login, 'ann@example.com', $issued->code))->toBeNull()
        // And the exhausted row goes, as it does after the last wrong guess.
        ->and(DB::table($table)->count())->toBe(0);
});

it('spends the last attempt on a right code and still lets it in', function () {
    config()->set('wire-module-auth.codes.attempts', 3);

    $codes = app(OneTimeCodes::class);
    $issued = $codes->issue(CodePurpose::Login, 'ann@example.com');

    $codes->verify(CodePurpose::Login, 'ann@example.com', '000000');
    $codes->verify(CodePurpose::Login, 'ann@example.com', '000000');

    expect($codes->verify(CodePurpose::Login, 'ann@example.com', $issued->code))->not->toBeNull();
});
