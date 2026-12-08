<?php

declare(strict_types=1);

use NyonCode\WireCore\Actions\Concerns\HasColor;
use NyonCode\WireCore\Foundation\Colors\Color;

class TestColorClass
{
    use HasColor;

    // Expose the protected per-surface button resolvers so the full palette can
    // be exercised directly (they are only called during rendering otherwise).
    public function solid(string $color): string
    {
        return $this->getSolidColorClasses($color);
    }

    public function outlined(string $color): string
    {
        return $this->getOutlinedColorClasses($color);
    }

    public function ghost(string $color): string
    {
        return $this->getGhostColorClasses($color);
    }

    public function iconButton(string $color): string
    {
        return $this->getIconButtonColorClasses($color);
    }

    public function quietButton(string $color): string
    {
        return $this->getQuietButtonColorClasses($color);
    }
}

/**
 * Every surface HasColor owns, keyed by name, each reduced to
 * `fn (string $color): string` so one loop can hold them all to the same rule.
 *
 * Enumerated by hand rather than reflected: reflection would silently stop
 * checking a resolver whose name stopped matching the pattern, which is the one
 * failure this list exists to prevent.
 *
 * @return array<string, callable(string): string>
 */
function colorSurfaces(): array
{
    $obj = new TestColorClass;

    return [
        'solid' => fn (string $c): string => $obj->solid($c),
        'outlined' => fn (string $c): string => $obj->outlined($c),
        'ghost' => fn (string $c): string => $obj->ghost($c),
        'iconButton' => fn (string $c): string => $obj->iconButton($c),
        'quiet' => fn (string $c): string => $obj->quietButton($c),
        'badge' => fn (string $c): string => TestColorClass::getBadgeColorClasses($c),
        // The only resolver returning an array; flattened so it can be compared
        // like the rest.
        'choice' => fn (string $c): string => implode(' ', TestColorClass::getChoiceColorClasses($c)),
        'text' => fn (string $c): string => TestColorClass::getTextColorClasses($c),
        'link' => fn (string $c): string => TestColorClass::getLinkColorClasses($c),
        'solidBg' => fn (string $c): string => TestColorClass::getSolidBgClass($c),
        'softBg' => fn (string $c): string => TestColorClass::getSoftBgClass($c),
        'rowTint' => fn (string $c): string => TestColorClass::getRowTintClasses($c),
        'gradientFill' => fn (string $c): string => TestColorClass::getGradientFillClasses($c),
        'fillText' => fn (string $c): string => TestColorClass::getFillTextClasses($c),
        'modalSubmit' => fn (string $c): string => TestColorClass::getModalSubmitButtonClasses($c),
        'alert' => fn (string $c): string => TestColorClass::getAlertColorClasses($c),
        'modalIconBg' => fn (string $c): string => TestColorClass::getModalIconBgClass($c),
        'modalIconText' => fn (string $c): string => TestColorClass::getModalIconTextClass($c),
    ];
}

/**
 * The raw Tailwind hues, which must render as themselves.
 *
 * @return array<int, string>
 */
function rawHues(): array
{
    return [
        'blue', 'green', 'yellow', 'red', 'cyan',
        'orange', 'lime', 'teal', 'sky', 'indigo', 'violet', 'purple', 'fuchsia',
        'pink', 'rose', 'slate', 'zinc', 'neutral', 'stone',
    ];
}

/**
 * The extended (non-semantic) palette that every owner-facing surface now
 * accepts, so `->color('purple')` looks the same on a solid button, an outlined
 * button, a link, a modal submit button and a choice card — not just a badge.
 */
$extendedPalette = [
    'blue', 'green', 'yellow',
    'orange', 'lime', 'teal', 'sky', 'indigo', 'violet', 'purple', 'fuchsia',
    'pink', 'rose', 'slate', 'zinc', 'neutral', 'stone',
];

it('resolves the full extended palette for every button surface', function () use ($extendedPalette) {
    $obj = new TestColorClass;

    foreach ($extendedPalette as $color) {
        expect($obj->solid($color))->toContain("bg-$color-")
            ->and($obj->outlined($color))->toContain("border-$color-")
            ->and($obj->ghost($color))->toContain("text-$color-")
            ->and($obj->iconButton($color))->toContain("text-$color-")
            ->and(TestColorClass::getLinkColorClasses($color))->toContain("text-$color-")
            ->and(TestColorClass::getModalSubmitButtonClasses($color))->toContain("bg-$color-")
            ->and(TestColorClass::getModalIconBgClass($color))->toContain("bg-$color-")
            ->and(TestColorClass::getModalIconTextClass($color))->toContain("text-$color-")
            ->and(TestColorClass::getSolidBgClass($color))->toContain("bg-$color-")
            ->and(TestColorClass::getSoftBgClass($color))->toContain("bg-$color-")
            ->and(TestColorClass::getRowTintClasses($color))->toContain("bg-$color-50")
            ->and(TestColorClass::getRowTintClasses($color))->toContain("hover:bg-$color-100")
            ->and(TestColorClass::getChoiceColorClasses($color)['solid'])->toContain("bg-$color-");
    }
});

it('keeps semantic aliases mapping to the same hue across button surfaces', function () {
    $obj = new TestColorClass;

    expect($obj->solid('emerald'))->toBe($obj->solid('success'))
        ->and($obj->solid('amber'))->toBe($obj->solid('warning'))
        ->and($obj->outlined('emerald'))->toBe($obj->outlined('success'))
        ->and($obj->outlined('amber'))->toBe($obj->outlined('warning'))
        ->and($obj->ghost('amber'))->toBe($obj->ghost('warning'))
        ->and($obj->ghost('emerald'))->toBe($obj->ghost('success'))
        ->and($obj->iconButton('emerald'))->toBe($obj->iconButton('success'))
        ->and(TestColorClass::getModalIconBgClass('emerald'))->toBe(TestColorClass::getModalIconBgClass('success'))
        ->and(TestColorClass::getModalIconTextClass('amber'))->toBe(TestColorClass::getModalIconTextClass('warning'));
});

it('resolves info/cyan on the button surfaces that previously fell back to gray', function () {
    $obj = new TestColorClass;

    expect($obj->ghost('info'))->toContain('cyan')
        ->and($obj->iconButton('info'))->toContain('cyan')
        ->and(TestColorClass::getModalSubmitButtonClasses('info'))->toContain('cyan')
        ->and(TestColorClass::getModalIconBgClass('cyan'))->toContain('cyan');
});

it('renders the quiet surface neutral at rest, with color only on intent', function () {
    $obj = new TestColorClass;

    // A non-destructive hue rests neutral gray (no solid fill) and reveals its
    // color only on hover/focus.
    expect($obj->quietButton('primary'))
        ->toContain('text-gray-600')
        ->toContain('dark:text-gray-300')
        ->toContain('hover:text-primary-600')
        ->toContain('hover:bg-primary-50')
        ->not->toContain('bg-primary-600'); // never a solid fill at rest
});

it('keeps the destructive hue legible at rest on the quiet surface', function () {
    $obj = new TestColorClass;

    // Touch has no hover, so danger must read as danger without interaction.
    expect($obj->quietButton('danger'))
        ->toContain('text-red-700')
        ->and($obj->quietButton('danger'))->toBe($obj->quietButton('red'));
});

it('sets an explicit focus ring on every quiet arm (WCAG 2.4.7)', function () {
    $obj = new TestColorClass;

    // The shared button base always applies focus:ring-2; without a ring color
    // the keyboard focus indicator is invisible.
    foreach (Color::values() as $color) {
        $this->assertStringContainsString('focus:ring-', $obj->quietButton($color), "[quiet] [{$color}] has no focus ring color.");
    }
});

it('returns correct badge color classes for primary', function () {
    expect(TestColorClass::getBadgeColorClasses('primary'))->toContain('bg-primary-100');
});

it('returns correct badge color classes for success', function () {
    expect(TestColorClass::getBadgeColorClasses('success'))->toContain('bg-emerald-100');
});

it('returns correct badge color classes for danger', function () {
    expect(TestColorClass::getBadgeColorClasses('danger'))->toContain('bg-red-100');
});

it('returns correct badge color classes for warning', function () {
    expect(TestColorClass::getBadgeColorClasses('warning'))->toContain('bg-amber-100');
});

it('returns correct badge color classes for info', function () {
    expect(TestColorClass::getBadgeColorClasses('info'))->toContain('bg-cyan-100');
});

it('returns correct badge color classes for gray', function () {
    expect(TestColorClass::getBadgeColorClasses('gray'))->toContain('bg-gray-100');
});

it('returns gray badge classes for unknown color', function () {
    expect(TestColorClass::getBadgeColorClasses('nonexistent'))->toContain('bg-gray-100');
});

it('keeps true badge aliases mapping to the same hue', function () {
    expect(TestColorClass::getBadgeColorClasses('emerald'))->toBe(TestColorClass::getBadgeColorClasses('success'))
        ->and(TestColorClass::getBadgeColorClasses('amber'))->toBe(TestColorClass::getBadgeColorClasses('warning'))
        ->and(TestColorClass::getBadgeColorClasses('secondary'))->toBe(TestColorClass::getBadgeColorClasses('gray'));
});

it('renders literal badge hues distinct from the semantic role', function () {
    expect(TestColorClass::getBadgeColorClasses('blue'))->toContain('bg-blue-100')
        ->and(TestColorClass::getBadgeColorClasses('blue'))->not->toBe(TestColorClass::getBadgeColorClasses('primary'))
        ->and(TestColorClass::getBadgeColorClasses('green'))->toContain('bg-green-100')
        ->and(TestColorClass::getBadgeColorClasses('green'))->not->toBe(TestColorClass::getBadgeColorClasses('success'))
        ->and(TestColorClass::getBadgeColorClasses('yellow'))->toContain('bg-yellow-100')
        ->and(TestColorClass::getBadgeColorClasses('yellow'))->not->toBe(TestColorClass::getBadgeColorClasses('warning'));
});

it('returns correct soft background classes for the toggle off track', function () {
    expect(TestColorClass::getSoftBgClass('primary'))->toContain('bg-primary-200')
        ->and(TestColorClass::getSoftBgClass('success'))->toContain('bg-emerald-200')
        ->and(TestColorClass::getSoftBgClass('danger'))->toContain('bg-red-200')
        ->and(TestColorClass::getSoftBgClass('warning'))->toContain('bg-amber-200')
        ->and(TestColorClass::getSoftBgClass('info'))->toContain('bg-cyan-200')
        ->and(TestColorClass::getSoftBgClass('purple'))->toContain('bg-purple-200')
        ->and(TestColorClass::getSoftBgClass('pink'))->toContain('bg-pink-200')
        ->and(TestColorClass::getSoftBgClass('gray'))->toContain('bg-gray-200')
        ->and(TestColorClass::getSoftBgClass('nonexistent'))->toContain('bg-gray-200');
});

it('maps true soft background aliases to the same hue', function () {
    expect(TestColorClass::getSoftBgClass('emerald'))->toBe(TestColorClass::getSoftBgClass('success'))
        ->and(TestColorClass::getSoftBgClass('amber'))->toBe(TestColorClass::getSoftBgClass('warning'))
        ->and(TestColorClass::getSoftBgClass('red'))->toBe(TestColorClass::getSoftBgClass('danger'))
        ->and(TestColorClass::getSoftBgClass('cyan'))->toBe(TestColorClass::getSoftBgClass('info'))
        ->and(TestColorClass::getSoftBgClass('secondary'))->toBe(TestColorClass::getSoftBgClass('gray'));
});

it('renders literal soft background hues distinct from the semantic role', function () {
    expect(TestColorClass::getSoftBgClass('blue'))->toContain('bg-blue-200')
        ->and(TestColorClass::getSoftBgClass('blue'))->not->toBe(TestColorClass::getSoftBgClass('primary'))
        ->and(TestColorClass::getSoftBgClass('green'))->toContain('bg-green-200')
        ->and(TestColorClass::getSoftBgClass('yellow'))->toContain('bg-yellow-200');
});

it('returns correct modal icon bg classes', function () {
    expect(TestColorClass::getModalIconBgClass('danger'))->toContain('bg-red-100')
        ->and(TestColorClass::getModalIconBgClass('warning'))->toContain('bg-amber-100')
        ->and(TestColorClass::getModalIconBgClass('success'))->toContain('bg-emerald-100')
        ->and(TestColorClass::getModalIconBgClass('info'))->toContain('bg-cyan-100');
});

it('returns correct modal icon text classes', function () {
    expect(TestColorClass::getModalIconTextClass('danger'))->toContain('text-red-600')
        ->and(TestColorClass::getModalIconTextClass('warning'))->toContain('text-amber-700')
        ->and(TestColorClass::getModalIconTextClass('success'))->toContain('text-emerald-700')
        ->and(TestColorClass::getModalIconTextClass('info'))->toContain('text-cyan-700');
});

it('returns correct alert color classes per semantic hue', function () {
    expect(TestColorClass::getAlertColorClasses('success'))->toContain('bg-emerald-50')
        ->and(TestColorClass::getAlertColorClasses('warning'))->toContain('bg-amber-50')
        ->and(TestColorClass::getAlertColorClasses('danger'))->toContain('bg-red-50')
        ->and(TestColorClass::getAlertColorClasses('info'))->toContain('bg-cyan-50')
        // …and the neutral blue stays what an *unowned* colour falls to.
        ->and(TestColorClass::getAlertColorClasses('nonexistent'))->toBe(TestColorClass::getAlertColorClasses('info'));
});

it('maps true alert aliases to the same hue', function () {
    expect(TestColorClass::getAlertColorClasses('emerald'))->toBe(TestColorClass::getAlertColorClasses('success'))
        ->and(TestColorClass::getAlertColorClasses('red'))->toBe(TestColorClass::getAlertColorClasses('danger'))
        ->and(TestColorClass::getAlertColorClasses('amber'))->toBe(TestColorClass::getAlertColorClasses('warning'));
});

it('renders literal alert hues distinct from the semantic role', function () {
    expect(TestColorClass::getAlertColorClasses('green'))->toContain('bg-green-50')
        ->and(TestColorClass::getAlertColorClasses('green'))->not->toBe(TestColorClass::getAlertColorClasses('success'))
        ->and(TestColorClass::getAlertColorClasses('yellow'))->toContain('bg-yellow-50')
        ->and(TestColorClass::getAlertColorClasses('yellow'))->not->toBe(TestColorClass::getAlertColorClasses('warning'));
});

it('returns correct modal submit button classes per semantic hue', function () {
    expect(TestColorClass::getModalSubmitButtonClasses('primary'))->toContain('bg-primary-600')
        ->and(TestColorClass::getModalSubmitButtonClasses('danger'))->toContain('bg-red-600')
        ->and(TestColorClass::getModalSubmitButtonClasses('success'))->toContain('bg-emerald-700')
        ->and(TestColorClass::getModalSubmitButtonClasses('warning'))->toContain('bg-amber-400')
        ->and(TestColorClass::getModalSubmitButtonClasses('nonexistent'))->toContain('bg-primary-600');
});

it('includes active and focus states on modal submit button classes', function () {
    expect(TestColorClass::getModalSubmitButtonClasses('danger'))
        ->toContain('active:bg-red-800')
        ->toContain('focus:ring-red-500');
});

it('resolves the adaptive black endpoint (dark in light, white in dark)', function () {
    $obj = new TestColorClass;

    expect($obj->solid('black'))->toContain('bg-gray-900')->toContain('dark:bg-white')
        ->and(TestColorClass::getBadgeColorClasses('black'))->toContain('bg-gray-900')->toContain('dark:bg-white')
        ->and(TestColorClass::getTextColorClasses('black'))->toBe('text-gray-900 dark:text-white')
        ->and(TestColorClass::getSolidBgClass('black'))->toBe('bg-gray-900 dark:bg-white')
        ->and(TestColorClass::getChoiceColorClasses('black')['solid'])->toContain('peer-checked:bg-gray-900')
        ->and(TestColorClass::getFillTextClasses('black'))->toBe('text-gray-900 dark:text-white');
});

it('resolves the adaptive white endpoint (light in light, dark in dark)', function () {
    $obj = new TestColorClass;

    expect($obj->solid('white'))->toContain('bg-white')->toContain('dark:bg-gray-900')
        ->and(TestColorClass::getBadgeColorClasses('white'))->toContain('bg-white')
        ->and(TestColorClass::getTextColorClasses('white'))->toBe('text-white dark:text-gray-900')
        ->and(TestColorClass::getSolidBgClass('white'))->toBe('bg-white dark:bg-gray-900')
        ->and(TestColorClass::getChoiceColorClasses('white')['solid'])->toContain('peer-checked:bg-white')
        ->and(TestColorClass::getModalSubmitButtonClasses('white'))->toContain('!text-gray-900');
});

// ─── Whole-palette sweeps ─────────────────────────────────────
//
// Every resolver is a `match` with a `default` arm, so a hue nobody wrote an arm
// for does not fail — it silently renders as something else (gray, blue, or the
// brand primary, depending on the surface). A per-colour spot check cannot see
// that; these sweeps hold every surface to the same rule at once, and are what
// catches an arm that was missed when a colour was added to the palette.
//
// They use PHPUnit assertions rather than expect(): across 17 surfaces × 19
// hues, naming which pair broke is most of the value, and expect() has nowhere
// to put that message.

it('renders every raw hue as itself, on every surface that carries the palette', function () {
    foreach (colorSurfaces() as $surface => $resolve) {
        // `alert` is deliberately semantic-only; see its own test below.
        if ($surface === 'alert') {
            continue;
        }

        foreach (rawHues() as $hue) {
            $this->assertStringContainsString(
                "-{$hue}-",
                $resolve($hue),
                "[{$surface}] has no arm for the [{$hue}] hue, so it fell through to its default."
            );
        }
    }
});

it('resolves the achromatic endpoints on every surface, never through the default', function () {
    // black and white have no numeric Tailwind scale, so each surface renders
    // them by hand. A missing arm shows up as "black looks like an unset color".
    foreach (colorSurfaces() as $surface => $resolve) {
        $default = $resolve('not-a-color');

        $this->assertNotSame($default, $resolve('black'), "[{$surface}] has no arm for black.");
        $this->assertNotSame($default, $resolve('white'), "[{$surface}] has no arm for white.");
        $this->assertNotSame($resolve('white'), $resolve('black'), "[{$surface}] renders black and white identically.");
    }
});

it('gives every choice hue a filled-button hover of its own', function () {
    // The `buttons` variant paints an unselected face grey on hover. A selected
    // one must answer with its own accent instead — and it only can because
    // `peer-checked:hover:` outranks the plain `hover:` it would otherwise tie
    // with. A hue whose `solid` arm forgets the pair does not merely look flat:
    // its selected button turns grey under its own white label.
    $hues = [...rawHues(), 'primary', 'success', 'danger', 'warning', 'info',
        'gray', 'secondary', 'emerald', 'amber', 'black', 'white', 'not-a-color'];

    foreach ($hues as $hue) {
        $solid = TestColorClass::getChoiceColorClasses($hue)['solid'];

        $this->assertStringContainsString('peer-checked:hover:bg-', $solid, "[{$hue}] has no hover for its filled button.");
        $this->assertStringContainsString('peer-checked:hover:border-', $solid, "[{$hue}] hovers its filled button without moving its border.");

        // The hover step has to be a different shade, or it is not a hover.
        preg_match('/peer-checked:bg-(\S+)/', $solid, $rest);
        preg_match('/peer-checked:hover:bg-(\S+)/', $solid, $over);
        $this->assertNotSame($rest[1], $over[1], "[{$hue}] hovers its filled button to the shade it already had.");
    }
});

it('maps every semantic alias to its role, on every surface', function () {
    // emerald/amber/secondary are the only true aliases left: they must be
    // indistinguishable from the role they stand for, everywhere.
    $aliases = ['emerald' => 'success', 'amber' => 'warning', 'secondary' => 'gray'];

    foreach (colorSurfaces() as $surface => $resolve) {
        foreach ($aliases as $alias => $role) {
            $this->assertSame(
                $resolve($role),
                $resolve($alias),
                "[{$surface}] renders the alias [{$alias}] differently from its role [{$role}]."
            );
        }
    }
});

it('keeps the literal hues distinct from the semantic roles, on every surface', function () {
    // The 2026-07 split: `blue` is literal blue, not the re-themeable brand
    // primary; `green` is not `success`; `yellow` is not `warning`. Collapsing
    // any of these back would be invisible without this.
    $distinct = ['blue' => 'primary', 'green' => 'success', 'yellow' => 'warning'];

    foreach (colorSurfaces() as $surface => $resolve) {
        if ($surface === 'alert') {
            continue;
        }

        foreach ($distinct as $literal => $role) {
            $this->assertNotSame(
                $resolve($role),
                $resolve($literal),
                "[{$surface}] collapsed the literal hue [{$literal}] onto the role [{$role}]."
            );
        }
    }
});

it('resolves every color in the canonical vocabulary to real classes', function () {
    foreach (colorSurfaces() as $surface => $resolve) {
        foreach (Color::values() as $color) {
            $this->assertNotSame('', trim($resolve($color)), "[{$surface}] resolves [{$color}] to nothing.");
        }
    }
});

it('keeps the alert surface deliberately semantic-only', function () {
    // Alerts carry meaning, not decoration: only the semantic roles, their
    // obvious cousins, the neutral gray and the achromatic endpoints get their
    // own look, and everything else is drawn as the `info` role. That is the
    // documented contract, pinned here so it does not read as a gap in the
    // sweeps above. The fallback used to be a hard-coded blue beside a cyan
    // `info` — one meaning in two colours, and only one of them configurable.
    $info = TestColorClass::getAlertColorClasses('info');

    expect($info)->toContain('bg-cyan-50')
        ->and(TestColorClass::getAlertColorClasses('not-a-color'))->toBe($info)
        ->and(TestColorClass::getAlertColorClasses('purple'))->toBe($info)
        // …while the roles it does own stay distinct, and gray stays gray.
        ->and(TestColorClass::getAlertColorClasses('gray'))->toContain('bg-gray-50')
        ->and(TestColorClass::getAlertColorClasses('danger'))->not->toBe($info)
        ->and(TestColorClass::getAlertColorClasses('success'))->not->toBe($info)
        ->and(TestColorClass::getAlertColorClasses('warning'))->not->toBe($info);
});

// ─── Row hover (the clickable-row tint) ──────────────────────────────

it('resolves a same-hue row hover across the palette', function () {
    // The canonical owner of the row hover vocabulary: a record-action table
    // uses it for rows that are clickable but carry no tint of their own.
    $hues = ['blue', 'green', 'yellow', 'orange', 'lime', 'teal', 'sky', 'indigo',
        'violet', 'purple', 'fuchsia', 'pink', 'rose', 'slate', 'zinc', 'neutral', 'stone'];

    foreach ($hues as $hue) {
        expect(TestColorClass::getRowHoverClasses($hue))->toBe("hover:bg-$hue-50 dark:hover:bg-$hue-900/20");
    }
});

it('maps the semantic names onto their hue for the row hover', function () {
    expect(TestColorClass::getRowHoverClasses('primary'))->toBe('hover:bg-primary-50 dark:hover:bg-primary-900/20')
        ->and(TestColorClass::getRowHoverClasses('success'))->toBe(TestColorClass::getRowHoverClasses('emerald'))
        ->and(TestColorClass::getRowHoverClasses('danger'))->toBe(TestColorClass::getRowHoverClasses('red'))
        ->and(TestColorClass::getRowHoverClasses('warning'))->toBe(TestColorClass::getRowHoverClasses('amber'))
        ->and(TestColorClass::getRowHoverClasses('info'))->toBe(TestColorClass::getRowHoverClasses('cyan'));
});

it('gives black and white a neutral row hover, and falls back to gray', function () {
    // There is no bg-black-50: the adaptive pair borrows the gray ramp, and an
    // unknown name lands on the same neutral hover as no override at all.
    expect(TestColorClass::getRowHoverClasses('black'))->toBe('hover:bg-gray-100 dark:hover:bg-gray-800/80')
        ->and(TestColorClass::getRowHoverClasses('white'))->toBe('hover:bg-gray-50 dark:hover:bg-gray-800')
        ->and(TestColorClass::getRowHoverClasses('gray'))->toBe('hover:bg-gray-50 dark:hover:bg-gray-700/30')
        ->and(TestColorClass::getRowHoverClasses('not-a-colour'))->toBe('hover:bg-gray-50 dark:hover:bg-gray-700/30');
});

// ─── The surfaces that used to have no owner ─────────────────────────

it('gives a soft tint with no hover on it', function () {
    // A diff cell wants the wash a clickable row rests at and wants nothing to
    // happen when the pointer crosses it.
    expect(TestColorClass::getSoftTintClasses('success'))->toBe('bg-emerald-50 dark:bg-emerald-900/20')
        ->and(TestColorClass::getSoftTintClasses('danger'))->not->toContain('hover:');
});

it('builds the row tint from the soft tint, so the two cannot drift', function () {
    foreach (['success', 'danger', 'warning', 'info', 'primary', 'teal'] as $color) {
        expect(TestColorClass::getRowTintClasses($color))
            ->toStartWith(TestColorClass::getSoftTintClasses($color));
    }
});

it('owns the bright accent step no other resolver had', function () {
    // A live dot, a progress bar, a filled star — three surfaces that each
    // carried their own literal because `-500` belonged to nobody.
    expect(TestColorClass::getAccentBgClass('success'))->toBe('bg-emerald-500')
        ->and(TestColorClass::getAccentBgClass('danger'))->toBe('bg-red-500')
        // …and it is a step brighter than the fill behind white text.
        ->and(TestColorClass::getAccentBgClass('success'))
        ->not->toBe(TestColorClass::getSolidBgClass('success'));
});

it('exposes the outlined vocabulary to a caller that is not a component', function () {
    // The instance resolver reads `$this`, so a Blade file could never ask it.
    expect(TestColorClass::getOutlinedClasses('warning'))->toContain('border-amber-700')
        ->and(TestColorClass::getOutlinedClasses('success'))->toContain('border-emerald-700');
});

it('follows a re-pointed role on every one of the new surfaces', function () {
    config()->set('wire-core.colors.success', 'teal');

    expect(TestColorClass::getSoftTintClasses('success'))->toBe('bg-teal-50 dark:bg-teal-900/20')
        ->and(TestColorClass::getAccentBgClass('success'))->toBe('bg-teal-500')
        ->and(TestColorClass::getOutlinedClasses('success'))->toContain('border-teal-700');
});
