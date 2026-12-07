---
order: 40
summary: "The same action as a full button, an icon, a link or a barely-there row affordance — what changes is the drawing, never the behaviour."
---

# Buttons And Appearance

One action, several shapes: a full button in a header, an icon in a dense row, a
plain link to somewhere else, a keyboard shortcut with no button at all. What
changes here is how an action is drawn, never what it does — and the colour,
size and icon vocabulary is the canonical one every other surface in the
framework resolves through.

## Icon Button

```php
Action::make('edit')
    ->icon('pencil')
    ->iconButton()          // the icon-button shape: no fill, the colour on the glyph
    ->hideLabel()
    ->tooltip('Edit record');

// Or hide just the label
Action::make('edit')
    ->icon('pencil')
    ->hideLabel();          // onlyIcon() is the same call under a name that reads better here
```

<!-- preview: core-action-icon-button -->

`iconButton()` and `hideLabel()` are not the same thing: the first gives the
button the icon-button shape and its own colour resolver — no fill, the colour on
the glyph — the second only takes the words away and keeps the solid button.
`iconButton()` does **not** remove the label by itself; on its own it draws the
glyph and the label in the action's colour, so pair it with `hideLabel()` for a
bare icon. The tooltip is the button's `title`, shown on hover. `onlyIcon()` is
an alias of `hideLabel(true)`, kept because that is what the call means at a
row-action call site.

## URL Actions

```php
Action::make('view')
    ->url(fn ($record) => route('users.show', $record), openInNewTab: true);

// String URL
Action::make('docs')
    ->url('/docs', openInNewTab: true);
```

A URL action to a page of this application is followed with `wire:navigate`
when `wire-core.navigate` is on, which it is by default; a new tab or another
site is a plain link. `->navigate(false)` keeps one action a full page load —
a download, say — and `->navigate()` makes it navigate when the switch is off.
The order is in [Configuration → Navigation](../../start/configuration.md#navigation).

```php
->url(Closure|string $url, bool $openInNewTab = false)  // fn ($record) => string, or one URL for every row
->navigate(?bool $condition = true)                      // true / false overrule wire-core.navigate; null follows it

Action::make('export')
    ->url(fn ($record) => route('orders.export', $record))
    ->navigate(false); // [tl! focus]
```

## Keyboard Shortcuts

```php
Action::make('save')->keyboardShortcut('mod+s');
Action::make('delete')->keyboardShortcut('Delete');
```

Uses Alpine.js `@keydown` under the hood.

## Outlined & Sizing

```php
Action::make('cancel')
    ->outlined()                    // outline variant, instead of the default solid fill
    ->color('gray')
    ->size('sm');

Action::make('save')->icon('check')->color('primary')->size('xs');
Action::make('save')->icon('check')->color('primary')->size('sm');
Action::make('save')->icon('check')->color('primary')->size('md');   // the default
Action::make('save')->icon('check')->color('primary')->size('lg');
```

<!-- preview: core-action-sizes -->

The size is `xs`, `sm`, `md` (the default) or `lg` — the canonical `Size`
vocabulary every button in the framework reads.

## Quiet Row Actions

By default a table's row actions render as solid, always-colored buttons. Set the
table's action style to `quiet` for a calmer, more professional look — actions
rest as neutral text and reveal their color only on hover or keyboard focus, so a
row full of actions stops competing with the data.

```php
$table->actionsStyle('quiet'); // default is 'solid'
```

Behaviour of the quiet style:

- Non-destructive actions rest neutral gray and gain their `->color()` on hover/focus.
- **Destructive actions stay legible at rest** (red text), because touch devices have
  no hover — a `DeleteAction` still reads as dangerous without interaction.
- Every action keeps a visible keyboard focus ring.

Keep a single action prominent by opting it back into the solid fill with `->solid()`:

```php
$table
    ->actions([
        Action::make('view')->icon('outline:eye'),
        Action::make('edit')->icon('pencil')->color('primary'),
        Action::make('approve')->icon('check')->color('success')->solid(), // stays a filled button
        DeleteAction::make(),                                              // legible red at rest
    ])
    ->actionsStyle('quiet');
```

<!-- preview: table-actions-quiet -->

The quiet style is opt-in; existing tables are unaffected. `->solid()` and
`->outlined()` remain available as per-action overrides.

## Extra Attributes

```php
Action::make('custom')
    ->extraAttributes([
        'data-testid' => 'custom-action',
        'x-on:click' => 'console.log("clicked")',
    ]);
```

## Related

- [Actions](index.md) — the classes being drawn
- [Foundation: Colors](../foundation/colors.md) and [Icons](../foundation/icons.md) — the vocabulary these settings speak
- [Quiet row actions](#quiet-row-actions) — the dense-table variant, above
- [The Gesture Layer](../../table/gestures.md) — keyboard reach over a whole table
