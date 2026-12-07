---
order: 30
summary: "The one resolver every coloured surface goes through — the vocabulary, the fallbacks, and why a badge and a button agree."
---

# Colors

A colour in this framework is a **semantic name** — `success`, `danger`, a
Tailwind palette name — resolved to utility classes by one owner. A badge, a
button, a toast and a chart item all ask it, which is why they cannot drift, and
why a new surface gets the whole palette for free.

## Colors

`->color()` accepts the **complete Tailwind palette** on every surface. Two vocabularies
resolve through the same canonical map:

<div class="wire-swatches"><p class="wire-swatch-group">Semantic roles</p><div class="wire-swatch-grid"><div class="wire-swatch"><span class="wire-swatch__chip" style="--swatch: var(--primary)"></span><span class="wire-swatch__name">primary</span><span class="wire-swatch__alias">your accent</span></div><div class="wire-swatch"><span class="wire-swatch__chip" style="--swatch: #6b7280"></span><span class="wire-swatch__name">gray</span><span class="wire-swatch__alias">secondary</span></div><div class="wire-swatch"><span class="wire-swatch__chip" style="--swatch: #10b981"></span><span class="wire-swatch__name">success</span><span class="wire-swatch__alias">emerald</span></div><div class="wire-swatch"><span class="wire-swatch__chip" style="--swatch: #ef4444"></span><span class="wire-swatch__name">danger</span></div><div class="wire-swatch"><span class="wire-swatch__chip" style="--swatch: #f59e0b"></span><span class="wire-swatch__name">warning</span><span class="wire-swatch__alias">amber</span></div><div class="wire-swatch"><span class="wire-swatch__chip" style="--swatch: #06b6d4"></span><span class="wire-swatch__name">info</span></div></div><p class="wire-swatch-group">Raw hue families</p><div class="wire-swatch-grid"><div class="wire-swatch"><span class="wire-swatch__chip" style="--swatch: #3b82f6"></span><span class="wire-swatch__name">blue</span></div><div class="wire-swatch"><span class="wire-swatch__chip" style="--swatch: #22c55e"></span><span class="wire-swatch__name">green</span></div><div class="wire-swatch"><span class="wire-swatch__chip" style="--swatch: #ef4444"></span><span class="wire-swatch__name">red</span></div><div class="wire-swatch"><span class="wire-swatch__chip" style="--swatch: #eab308"></span><span class="wire-swatch__name">yellow</span></div><div class="wire-swatch"><span class="wire-swatch__chip" style="--swatch: #06b6d4"></span><span class="wire-swatch__name">cyan</span></div><div class="wire-swatch"><span class="wire-swatch__chip" style="--swatch: #64748b"></span><span class="wire-swatch__name">slate</span></div><div class="wire-swatch"><span class="wire-swatch__chip" style="--swatch: #71717a"></span><span class="wire-swatch__name">zinc</span></div><div class="wire-swatch"><span class="wire-swatch__chip" style="--swatch: #737373"></span><span class="wire-swatch__name">neutral</span></div><div class="wire-swatch"><span class="wire-swatch__chip" style="--swatch: #78716c"></span><span class="wire-swatch__name">stone</span></div><div class="wire-swatch"><span class="wire-swatch__chip" style="--swatch: #f97316"></span><span class="wire-swatch__name">orange</span></div><div class="wire-swatch"><span class="wire-swatch__chip" style="--swatch: #84cc16"></span><span class="wire-swatch__name">lime</span></div><div class="wire-swatch"><span class="wire-swatch__chip" style="--swatch: #14b8a6"></span><span class="wire-swatch__name">teal</span></div><div class="wire-swatch"><span class="wire-swatch__chip" style="--swatch: #0ea5e9"></span><span class="wire-swatch__name">sky</span></div><div class="wire-swatch"><span class="wire-swatch__chip" style="--swatch: #6366f1"></span><span class="wire-swatch__name">indigo</span></div><div class="wire-swatch"><span class="wire-swatch__chip" style="--swatch: #8b5cf6"></span><span class="wire-swatch__name">violet</span></div><div class="wire-swatch"><span class="wire-swatch__chip" style="--swatch: #a855f7"></span><span class="wire-swatch__name">purple</span></div><div class="wire-swatch"><span class="wire-swatch__chip" style="--swatch: #d946ef"></span><span class="wire-swatch__name">fuchsia</span></div><div class="wire-swatch"><span class="wire-swatch__chip" style="--swatch: #ec4899"></span><span class="wire-swatch__name">pink</span></div><div class="wire-swatch"><span class="wire-swatch__chip" style="--swatch: #f43f5e"></span><span class="wire-swatch__name">rose</span></div></div><p class="wire-swatch-group">Achromatic (adaptive)</p><div class="wire-swatch-grid"><div class="wire-swatch"><span class="wire-swatch__chip" style="--swatch: #ffffff; box-shadow: inset 0 0 0 1px #d1d5db"></span><span class="wire-swatch__name">white</span></div><div class="wire-swatch"><span class="wire-swatch__chip" style="--swatch: #000000"></span><span class="wire-swatch__name">black</span></div></div></div>

**Semantic roles** — names that carry meaning, each resolved in exactly one place:

| Name | Resolves to | Changed in |
|------|-------------|------------|
| `primary` | Your accent | Tailwind: `--color-primary-*` in `@theme` (4) or `colors.primary` (3) |
| `success` | Emerald | `wire-core.colors.success` |
| `danger` | Red | `wire-core.colors.danger` |
| `warning` | Amber | `wire-core.colors.warning` |
| `info` | Cyan | `wire-core.colors.info` |
| `gray` (alias `secondary`) | Neutral gray | Tailwind: the `gray` scale |

`emerald` and `amber` are spelled the same as the shipped `success` and `warning`
hues and render identically by default, but they are literal hues: re-point
`success` and `emerald` stays emerald.

**Raw hue families** — every Tailwind color, for finer control:

`blue`, `green`, `red`, `yellow`, `cyan`, `slate`, `zinc`, `neutral`, `stone`,
`orange`, `lime`, `teal`, `sky`, `indigo`, `violet`, `purple`, `fuchsia`, `pink`,
`rose`.

> **Literal hues are not aliases.** `blue`, `green` and `yellow` are their own
> literal Tailwind hues — `blue` is distinct from the re-themeable brand `primary`,
> `green` from `success`/`emerald`, and `yellow` from `warning`/`amber`. `red` and
> `cyan` render the same hue as `danger`/`info` until you re-point the role, and
> stay what they say after you do.

**Achromatic endpoints** — `white` and `black`. Tailwind has no numeric
`white`/`black` scale, so these resolve **adaptively**: `black` is a dark ink/fill in
light mode and flips to white in dark mode, `white` is the inverse — so they stay
readable on both themes.

```php
Action::make('delete')->color('danger');   // semantic role
Action::make('archive')->color('teal');     // raw hue
BadgeColumn::make('status')->colors([
    'active' => 'success',
    'pending' => 'warning',
    'inactive' => 'danger',
]);
```

The type-safe `Foundation\Colors\Color` enum has a case for every one of these
(`Color::Danger`, `Color::Teal`, …). Each color resolves to Tailwind utility classes
for bg, text, border, ring, and hover variants — the same value renders identically
on a badge, a solid/outlined/link button, a modal, a choice card, and a chart bar.

Every row of the gallery below asks the same name of five resolvers, one per surface:

```blade
@foreach (['primary', 'slate', 'gray', 'zinc', 'neutral', 'stone', 'red', 'orange', 'amber', 'lime',
           'emerald', 'teal', 'cyan', 'sky', 'indigo', 'violet', 'purple', 'fuchsia', 'pink', 'rose'] as $hue)
    <span class="h-6 w-10 rounded {{ Action::getSolidBgClass($hue) }}"></span>             {{-- solid --}}
    <span class="h-6 w-10 rounded {{ Action::getSoftBgClass($hue) }}"></span>              {{-- soft --}}
    <span class="rounded-full px-2.5 {{ Action::getBadgeColorClasses($hue) }}">{{ $hue }}</span>
    <button class="rounded-lg px-3 {{ Action::getModalSubmitButtonClasses($hue) }}">Action</button>
    <span class="font-medium {{ Action::getTextColorClasses($hue) }}">Sample</span>
@endforeach
```

<!-- preview: palette -->

### How a colour becomes classes

Four steps, and each has one owner:

1. **The name.** `->color('info')`, a `Color` enum case, or a closure returning
   either. A component that is given nothing answers its own default — an
   `Action` is `primary`, a `ModalFooterAction` and a `ViewAction` are `gray`, a
   `Callout` is `info`.
2. **The hue.** `SemanticPalette` turns a role into the hue
   `config('wire-core.colors')` names; anything that is not a role passes
   through untouched. `primary` and `gray` are not resolved here: they are
   Tailwind colour scales of their own, so they are changed in your Tailwind
   theme, not in PHP.
3. **The classes.** The palette that owns the surface — a button, a badge, an
   alert — matches the hue to a **literal** class string. Every hue a role can
   be pointed at has an arm on every surface, so re-pointing a role never
   lands in a fallback.
4. **The CSS.** Tailwind compiles those classes because it scans the package
   source — `src/` as well as `resources/views`, since the class strings live in
   `src/Foundation/Colors`. Leave `src/` out of `content` or `@source` and a
   re-pointed role renders unstyled, with no error.

**Each surface has one fallback, and it is written down.** A button, badge or
text given a name it does not know renders gray. A **modal submit** given `gray`
renders `primary`: a gray "Export" is quiet in the toolbar, but the button that
confirms the export is the one thing its dialog asks for. A **modal footer
action** is the second call to action beside that submit, so a neutral one stays
neutral, filled or outlined. An **alert** given a hue it does not own — `purple`,
`primary`, a typo — renders as the `info` role, whatever `wire-core.colors.info`
says.

```php
use NyonCode\WireCore\Actions\ModalFooterAction;

Action::make('export')
    ->color('gray')                         // quiet in the toolbar
    ->modalFooterActions([
        ModalFooterAction::make('preview'), // [tl! focus] gray by default: the neutral footer button
    ]);                                     // the modal's own submit is still primary
```

### Canonical color resolvers (`HasColor`)

`Foundation\Concerns\HasColor` is the **door** every surface asks through. Ask it
rather than re-encoding a `match` map, and a colour resolves the same way
everywhere. A component that has a colour uses the trait; anything else — a Blade
view, a support class — asks `Foundation\View\Palette`, which carries the same
static resolvers. Never call `HasColor::getX()` on the trait itself: PHP 8.1
deprecated calling a static method on a trait, so every such call is a notice on
every render.

The rules themselves live in six classes under `Foundation\Colors`, one per
surface — `ButtonPalette`, `TintPalette`, `TextPalette`, `NoticePalette`,
`ChartPalette` and `StatusPalette` — because a decision about an alert is a
different decision from one about a chart. **Keep calling `HasColor`**: the palettes are where a rule is
found and changed, not a second set of names to call.

**A role is not a hue.** `success`, `danger`, `warning` and `info` render as
whatever `wire-core.colors` points them at, resolved once by
`Foundation\Colors\SemanticPalette` at the top of every resolver — see
[Theming → Semantic roles](../../start/theming.md#semantic-roles). The literal
hues stay first-class: `green` is literal green, distinct from a re-pointable
`success`, and the adaptive `white`/`black` endpoints resolve to themselves.

| Resolver | Surface |
|----------|---------|
| `getSolidColorClasses()` | filled button (bg + text + hover + focus + dark) |
| `getOutlinedColorClasses()` | outlined button |
| `getGhostColorClasses()` | dropdown / menu item |
| `getIconButtonColorClasses()` | icon-only button |
| `getLinkColorClasses()` | text/link button (underline on hover) |
| `getSolidBgClass()` / `getSoftBgClass()` | bare fill only (toggle on/off track, count badge) |
| `getBadgeColorClasses()` | soft "pill" badge (bg + text) |
| `getTextColorClasses()` | foreground-only text tint |
| `getChoiceColorClasses()` | radio/segmented/card selected state bundle |
| `getModalSubmitButtonClasses()` | modal confirm/submit button (`gray` → `primary`) |
| `getModalFooterActionClasses()` | extra modal footer button, filled or outlined (neutral stays neutral) |
| `getAlertColorClasses()` | alert / callout banner (unowned hue → the `info` role) |
| `getModalIconBgClass()` / `getModalIconTextClass()` | modal icon chip |
| `getGradientFillClasses()` / `getFillTextClasses()` | bar-chart fill + accent (literal chart hues) |
| `getOutlinedClasses()` | the outlined vocabulary, callable outside a component |
| `getRowTintClasses()` / `getRowHoverClasses()` | a clickable table row, at rest and under the pointer |
| `getSoftTintClasses()` | the resting fill with no hover — a diff cell, a soft block |
| `getAccentBgClass()` | the bright `-500` accent — a live dot, a progress bar, a filled star |
| `getFieldStateClasses()` | a rejected bordered control — border, focus border and ring (`danger` by default) |
| `getFieldStateBorderClasses()` / `getFieldStateWithinClasses()` | the border alone, or with a `focus-within` ring for a composite control |
| `getFieldStateRingClasses()` / `getFieldStateTrackClasses()` | a rejected checkbox's ring, a rejected switch's track |
| `getStatusMessageClasses()` | a field's error message and a required field's asterisk |
| `getCountBadgeClasses()` | a solid count that asks to be seen — the bell's unread number |
| `getDestructiveHoverClasses()` / `getDestructiveIconClasses()` | a remove button that reddens under the pointer, or carries the colour at rest |
| `getDestructiveTintClasses()` / `getDestructiveMenuItemClasses()` | a quiet delete that takes a tint under the pointer; a delete menu item |
| `getBannerClasses()` / `getBannerActionClasses()` / `getBannerLinkClasses()` | a page banner (`warning` by default; `strong: true` for the louder one), its button and its second choice |

The five field-state methods return important utilities (`!border-red-500`,
`dark:!bg-red-900/30`). They are laid over the control's own gray border and
primary focus ring, and two utilities of one property otherwise fall to
whichever Tailwind writes later — by name, so `amber` would lose to `gray`, and
the border would vanish in dark mode. Put them on a control of your own the same
way, beside its ordinary classes.

When adding a color or surface, extend the palette that owns it once —
downstream columns, badges, actions, and toggles pick it up automatically. Keep utility
names compatible with the lowest supported Tailwind version; use only
standard hue names, never version-specific ones.

### Canonical sizing & typography resolvers

Sibling single-source resolvers, used the same way as `HasColor` — extend once,
every surface picks it up, and class strings stay literal for Tailwind's JIT
scanner.

| Resolver | Surface |
|----------|---------|
| `HasSize::getBadgeSizeClasses($size)` | soft "pill"/badge padding + font size |
| `HasSize::getButtonSizeClasses($size, $iconOnly)` | button padding scale (action buttons, action-group triggers, `ButtonColumn`); `$iconOnly` returns square padding |
| `HasFontWeight::getFontWeightClasses($weight)` | `font-*` weight utility (table columns, infolist entries); unknown weight → `font-normal` |
| `Foundation\Concerns\HasModalProperties::getMaxWidthClass($width, $responsive)` | modal `max-w-*` (centered dialogs gate at `sm:`; slide-overs pass `responsive: false`) |

### Type-safe value enums

Every fluent setter that takes a string token **also accepts a canonical enum** from
`Foundation\Enums\` — `->size('lg')` and `->size(Size::Lg)` are interchangeable, and the
string form stays fully supported. Each enum is the single owner of its vocabulary
(`values()` + `resolve()`), so a token resolves to the same utility on every surface, and
unknown tokens fall back to a sensible default instead of emitting an unscannable class.

| Enum | Tokens | Setters that accept it |
|------|--------|------------------------|
| `Colors\Color` | semantic roles + every raw hue (see [Colors](#colors)) | `->color()` everywhere |
| `Enums\Breakpoint` | `sm` `md` `lg` `xl` `2xl` | column `->visibleFrom()` / `->hiddenFrom()` / `->mobileBreakpoint()`, `Table::stackedOnMobile()`, `->mobileBreakpoint()` on sheets/modals, `Grid` per-breakpoint `columns` keys |
| `Enums\Size` | `xs` `sm` `md` `lg` `xl` | `->size()` (+ `->sm()`/`->md()`/… shortcuts) on actions, buttons, badge/icon columns |
| `Enums\FontWeight` | `thin` `extralight` `light` `normal` `medium` `semibold` `bold` `extrabold` `black` | column `->weight()`, infolist `TextEntry::weight()` |
| `Enums\Alignment` | `left` `center` `right` | column `->alignment()`, `Table::actionsAlignment()` |
| `Enums\IconPosition` | `before` `after` | `->icon($icon, $position)` on actions, buttons, fields |
| `Enums\Placement` | `bottom-start` `bottom-end` `top-start` `top-end` | `ActionGroup::dropdownPosition()` |
| `Enums\ModalWidth` | `sm` `md` `lg` `xl` `2xl` … `7xl` `full` | `->width()` / `->modalWidth()` on modals, slide-overs, action modals |

```php
use NyonCode\WireCore\Foundation\Enums\{Alignment, Breakpoint, ModalWidth, Size};

TextColumn::make('email')->visibleFrom(Breakpoint::Md)->alignment(Alignment::Right);
Action::make('edit')->size(Size::Lg)->modalWidth(ModalWidth::TwoXl);
```

The `Breakpoint`, `Alignment` and `Placement` enums additionally own the **literal** Tailwind
classes their tokens map to (`Breakpoint::Md->tableCellClass()`, `Alignment::Right->textClass()`,
`Placement::TopEnd->originClass()`), so the class map has one owner and Blade consumes a scannable
utility instead of interpolating `text-{$align}`.

## Related

- [Icons](icons.md) — the other half of a surface's vocabulary
- [Enums](enums.md) — an enum naming its own colour
- [Theming](../../start/theming.md) — changing the palette an application uses
- [BadgeColumn](../../table/columns/badge.md) — the resolution ladder in a real surface
