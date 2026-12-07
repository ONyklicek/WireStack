---
summary: A single choice from a small set, rendered as buttons, cards or plain radios.
---

# Radio

Radio button group for single-choice selection.

```php
use NyonCode\WireForms\Components\Radio;
```

## Usage

```php
Radio::make('priority')
    ->options([
        'low' => 'Low',
        'medium' => 'Medium',
        'high' => 'High',
    ])
```

## Dynamic Options

```php
Radio::make('plan')
    ->options(fn () => Plan::active()->pluck('name', 'slug')->toArray())
```

## Enum Options

Pass a PHP enum class to expand its cases into `value => label` options. Labels come from
`getLabel()` when the enum implements `Foundation\Contracts\Enum\HasLabel`, otherwise the
case name is headlined. The field is also auto-constrained to the enum's values with an `in:`
rule — and options from a closure are checked too, evaluated again on submit. See
[Select › Validation](select.md#validation) for the order of the checks and `allowAnyValue()`,
the opt-out.

```php
Radio::make('status')->options(Status::class)
```

When the enum also implements `Foundation\Contracts\Enum\HasIcon` or
`Foundation\Contracts\Enum\HasColor`, each case's icon **and** accent color are picked up
automatically from `->options(Enum::class)` — no `->icons()` / `->colors()` call needed.
Explicit `->icons()` / `->colors()` entries still win over the enum-derived ones.

```php
enum Plan: string implements HasLabel, HasIcon, HasColor
{
    case Free = 'free';
    case Pro = 'pro';

    public function getLabel(): ?string { /* … */ }
    public function getIcon(): string|Icon|null
    {
        return match ($this) {
            self::Free => Icon::gift,
            self::Pro => Icon::star,
        };
    }
    public function getColor(): string|Color|null
    {
        return match ($this) {
            self::Free => Color::Gray,
            self::Pro => Color::Success,
        };
    }
}

// Icons + per-option colors both come straight from the enum:
Radio::make('plan')->options(Plan::class)->cards();
```

## Descriptions

```php
Radio::make('plan')
    ->options([
        'free' => 'Free',
        'pro'  => 'Professional',
    ])
    ->descriptions([
        'free' => 'Limited features, no support',
        'pro'  => 'All features, priority support',
    ])
```

<!-- preview: field-radio-descriptions -->

Dynamic descriptions:

```php
Radio::make('plan')
    ->options(fn () => Plan::pluck('name', 'slug')->toArray())
    ->descriptions(fn () => Plan::pluck('description', 'slug')->toArray())
```

## Inline Layout

```php
Radio::make('size')
    ->options(['s' => 'S', 'm' => 'M', 'l' => 'L'])
    ->inline()
```

<!-- preview: field-radio-inline -->

## Card Variant

`->cards()` renders each option as a selectable card (FluxUI-style). Cards stack
vertically by default; add `->inline()` for a horizontal row.

```php
Radio::make('plan')
    ->options(['free' => 'Free', 'pro' => 'Pro', 'team' => 'Team'])
    ->descriptions([
        'free' => 'For personal projects.',
        'pro'  => 'For growing teams.',
        'team' => 'Advanced controls & SSO.',
    ])
    ->cards()
```

### Cards With Icons

Provide a `value => icon` map (or let a `HasIcon` enum supply them automatically — see
[Enum Options](#enum-options)).

```php
Radio::make('plan')
    ->label('Billing plan')
    ->helperText('Switch plans at any time.')
    ->options(['free' => 'Free', 'pro' => 'Pro', 'team' => 'Team'])
    ->descriptions([
        'free' => 'For personal projects and quick trials.',
        'pro' => 'For growing teams that need more room.',
        'team' => 'Advanced controls, SSO, and audit logs.',
    ])
    ->icons(['free' => 'gift', 'pro' => 'star', 'team' => 'user-group'])   // [tl! focus]
    ->cards()
```

<!-- preview: field-radio -->

### Cards Without Indicators

Hide the radio dot on each card — selection is shown by the highlighted border only.

```php
Radio::make('plan')
    ->options(['free' => 'Free', 'pro' => 'Pro', 'team' => 'Team'])
    ->cards()
    ->hideIndicator()
```

<!-- preview: field-radio-no-indicator -->

## Segmented Variant

On narrow screens the segments stretch equally across the full track (wrapping
rows stay full-width); from the `sm` breakpoint up the control keeps its
intrinsic width.

`->segmented()` renders a compact segmented control — a pill highlight slides over a
shared track. Icons are supported here too.

```php
Radio::make('range')
    ->label('Date range')
    ->helperText('Pick the reporting window.')
    ->options(['day' => 'Day', 'week' => 'Week', 'month' => 'Month'])
    ->icons(['day' => 'sun', 'week' => 'calendar-days', 'month' => 'calendar'])
    ->segmented()
```

<!-- preview: field-radio-segmented -->

## Buttons Variant

`->buttons()` renders each option as a separate button; the selected one is filled with
the primary color. Buttons stack vertically by default — add `->inline()` for a row.

```php
Radio::make('alignment')
    ->label('Text alignment')
    ->helperText('Choose how the block is aligned.')
    ->options(['left' => 'Left', 'center' => 'Center', 'right' => 'Right'])
    ->icons(['left' => 'bars-3-bottom-left', 'center' => 'bars-3', 'right' => 'bars-3-bottom-right'])
    ->buttons()
    ->inline()   // side by side; omit for a vertical stack
```

<!-- preview: field-radio-buttons -->

> Icons work in **every** variant — the default list, `cards`, `segmented`, and `buttons` —
> whether set via `->icons([...])` or derived from a `HasIcon` enum.

## Size

The button-like variants (`segmented`, `buttons`) accept a size through the shared `HasSize`
API: `->size('xs'|'sm'|'md'|'lg')` or the `->sm()`, `->md()`, `->lg()` shortcuts (default `md`).
Padding, font size, and the option icons all scale together.

```php
Radio::make('size_sm')->label('Small')->options(['a' => 'Left', 'b' => 'Center', 'c' => 'Right'])
    ->icons(['a' => 'bars-3-bottom-left', 'b' => 'bars-3', 'c' => 'bars-3-bottom-right'])
    ->buttons()->inline()->sm(),
Radio::make('size_md')->label('Medium')->options(['a' => 'Left', 'b' => 'Center', 'c' => 'Right'])
    ->icons(['a' => 'bars-3-bottom-left', 'b' => 'bars-3', 'c' => 'bars-3-bottom-right'])
    ->buttons()->inline()->md(),
Radio::make('size_lg')->label('Large')->options(['a' => 'Left', 'b' => 'Center', 'c' => 'Right'])
    ->icons(['a' => 'bars-3-bottom-left', 'b' => 'bars-3', 'c' => 'bars-3-bottom-right'])
    ->buttons()->inline()->lg(),
```

<!-- preview: field-radio-sizes -->

## Color

Tint the selected option with `->color()` (or a `Color` enum). It applies to **every**
variant — the native radio accent, the segmented label, the buttons fill, and the card
border/ring/icon/indicator. Default is `primary`.

```php
Radio::make('priority')
    ->label('Priority')
    ->helperText('Sets the order on the support queue.')
    ->options(['low' => 'Low', 'normal' => 'Normal', 'high' => 'High'])
    ->icons(['low' => 'arrow-down', 'normal' => 'minus', 'high' => 'arrow-up'])
    ->cards()
    ->inline()
    ->color('danger')
```

<!-- preview: field-radio-color -->

The enum reads the same way:

```php
use NyonCode\WireCore\Foundation\Colors\Color;

Radio::make('align')->options([...])->buttons()->color(Color::Danger);
```

Supported colors: the full Tailwind palette — the semantic roles (`primary`, `success`, `danger`, `warning`, `info`, `gray`), every raw hue family (`blue`, `green`, `red`, `yellow`, `cyan`, `slate`, `zinc`, `neutral`, `stone`, `orange`, `lime`, `teal`, `sky`, `indigo`, `violet`, `purple`, `fuchsia`, `pink`, `rose`) and the adaptive achromatic endpoints (`white`, `black`). The literal hues are distinct from the semantic roles — `blue` ≠ `primary`, `green` ≠ `success`, `yellow` ≠ `warning`.

### Per-option colors

Give each option its own accent with `->colors([value => color])`, or let a `HasColor` enum
supply them from `->options(Enum::class)` (see [Enum Options](#enum-options)). A per-option
color wins over the group `->color()`; options without one fall back to it.

```php
Radio::make('priority')
    ->options(['low' => 'Low', 'normal' => 'Normal', 'high' => 'High'])
    ->colors(['low' => 'gray', 'normal' => 'info', 'high' => 'danger'])
    ->cards()
```

<!-- preview: field-radio-option-colors -->

## Boolean

```php
Radio::make('newsletter')
    ->boolean()      // Yes/No options (uses translation keys wire-forms::fields.yes / no)

Radio::make('consent')
    ->boolean(trueLabel: 'I agree', falseLabel: 'I do not agree')
```

<!-- preview: field-radio-boolean -->

The options are `1` and `0`, and only those pass validation. The signature —
`boolean(bool $condition = true, ?string $trueLabel = null, ?string $falseLabel = null)` —
is the same on [`Select`](select.md#boolean-select).

## Disabled Options

```php
Radio::make('plan')
    ->options(['free' => 'Free', 'pro' => 'Pro', 'legacy' => 'Legacy'])
    ->disabledOptions(['legacy'])     // shown, not selectable, refused on submit
```

Every variant renders a disabled option's input disabled. A submitted disabled
option fails validation, unless the record already holds it — an edit form keeps
a saved value the user never touched. Same method as on
[`Select`](select.md#disabled-options) and [`CheckboxList`](checkbox-list.md).

## Live Updates

```php
Radio::make('delivery_method')
    ->options([...])
    ->live()    // re-renders the form on every change
```

## Methods

| Method | Type | Description |
|--------|------|-------------|
| `options(array\|string\|Closure)` | array | Option list, or an enum class (`value => label`) |
| `descriptions(array\|Closure)` | array | Per-option description text (`value => description`) |
| `icons(array\|Closure)` | array | Per-option icons (`value => icon`); auto-derived from a `HasIcon` enum |
| `cards(bool)` | bool | Render options as selectable cards |
| `segmented(bool)` | bool | Render options as a segmented control (pill over a track) |
| `buttons(bool)` | bool | Render options as separate buttons (selected filled) |
| `size(string)` / `sm()` / `md()` / `lg()` | string | Size of the `segmented`/`buttons` variants (`xs`/`sm`/`md`/`lg`, default `md`) |
| `color(string\|Color)` | string | Group accent color of the selected option, all variants (default `primary`) |
| `colors(array\|Closure)` | array | Per-option accent colors (`value => color`); auto-derived from a `HasColor` enum |
| `indicator(bool)` | bool | Toggle the radio dot on cards (default `true`) |
| `hideIndicator()` | — | Hide the radio dot on cards |
| `inline(bool)` | bool | Display options horizontally (row of cards/buttons when combined with `cards()`/`buttons()`) |
| `boolean(bool $condition = true, ?string $trueLabel = null, ?string $falseLabel = null)` | — | Shorthand for Yes/No radio group (`1` / `0`) |
| `disabledOptions(array\|Closure)` | array | Option keys rendered disabled and refused on submit |
| `allowAnyValue(bool $condition = true)` | bool | Accept any submitted value, not only an offered one (default: `false`) |
| `default(mixed\|Closure)` | mixed | Pre-selected value |
| `disabled(bool\|Closure)` | bool | Disable all radio buttons |
| `required()` | — | Mark as required |
| `live()` | — | Trigger Livewire update on change |

See [Common Field API](index.md#common-field-api) for label, hint, tooltip, and other shared methods.
