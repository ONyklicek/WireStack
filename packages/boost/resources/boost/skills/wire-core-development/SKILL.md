---
name: wire-core-development
description: Build wire-core features — actions, modals, notifications, infolists, widgets, guided tours, icons and colors — using the shared Foundation concerns.
---

# wire-core Development

## When to use this skill

Use when adding actions, modals, notifications, infolists, widgets or guided tours, or when working with
the shared color/icon/size/visibility vocabulary.

## Workflow

1. Identify the canonical owner of the behaviour. Shared semantics live once in `wire-core` Foundation
   concerns (`HasColor`, `HasIcon`, `HasSize`, `HasVisibility`, `HasName`, `HasLabel`).
2. Use `describe-component-api` to see an action/entry/widget fluent surface and `list-icons` for names.
3. Compose objects fluently; render reusable markup from PHP via `Htmlable` helpers.
4. A chain repeated on a second surface becomes a class, generated rather than hand-written:
   `php artisan make:wire-action Archive [--bulk]` (`app/Wire/Actions/ArchiveAction.php`, defaults in the
   constructor, `make(string $name = 'archive')`); a value no entry draws is `php artisan make:wire-entry Money`
   (`app/Infolists/Components/MoneyEntry.php` + `resources/views/infolists/entries/money.blade.php`).

## Patterns

```php
// Action with confirmation + modal
EditAction::make()
    ->icon('pencil')
    ->color('primary')
    ->modal(Modal::make()->heading('Edit'));

// Infolist
Infolist::make()->schema([
    TextEntry::make('name'),
    ColorEntry::make('brand_color'),
    RepeatableEntry::make('items')->schema([TextEntry::make('label')]),
]);

// Stats widget
StatsOverviewWidget::make()->stats([
    Stat::make('Users', (string) User::count())->icon('users')->color('success'),
]);

// Guided tour, registered in a provider's boot(); runs once per person on the sales dashboard
app(Tours::class)->register(
    Tour::make('sales-intro')->zones('sales')->resource('overview')->steps([
        TourStep::make('admin-nav-item')->where('resource', 'overview')->heading('Your overview'),
        TourStep::make('widget-layout-edit')->text('Rearrange the cards.'),
        TourStep::make('table-search')->on('orders')->heading('Every list works like this'),
    ]),
);
```

## Rules

- Extend existing Foundation concerns instead of duplicating `match` maps or resolvers.
- Attach modals/confirmations to actions rather than hand-rolling modal state.
- Canonical names (the old ones are deprecated until 3.0): `->hiddenLabel()` on an action (not `hideLabel()`/`onlyIcon()`), `isConfirmationRequired()`, `poll()` / `pollOnlyVisible()` and `emptyStateHeading()` on widgets, `dehydrateState()` on an `EditableEntry` (override `castStateForSave()` for a control's cast).
- A public component method that only PHP should call gets `#[ServerOnly]`
  (`NyonCode\WireCore\Foundation\Attributes\ServerOnly`); a server-decided public property gets `#[Locked]`.
- Guard an action with `authorize()` / `permission()` / `authorizeUsing()`, not by hiding it: the host re-checks
  the same rules when a call names the action, on every surface including modal footer actions.
- Queued actions run as the user who started them; write their callbacks against `auth()` as in a request.
- `visibleWhen()` / `requiredIf()` conditions match a value across its browser shapes (`5` and `"5"`, an enum and
  its backing value) but stay strict otherwise (`0` is not `false`).
- Search terms are capped at `wire-core.search.max_terms` words (default 16); `SearchConfig::maxTerms()` per box.
- Keep distinct UI surfaces (button, badge, banner) as separate reusable resolvers that share semantics.
- Before adding a hook listener, run `describe-hooks` to see who already changes that payload and in what
  order. A typed listener returns its payload (or nothing); any other return throws `HookContractException`
  under `wire-core.hooks.strict` (default `app.debug`). To switch a plugin's listeners off at runtime keep the
  `HookRegistration` `hook()` returns and `->remove()` it, or call `forgetHooksOf($pluginId)` — never a flag
  checked inside every listener.
- A hook that only decorates (a render position, a badge) can isolate its listeners —
  `PluginManager::isolate('name')` where it is dispatched, or `wire-core.hooks.isolate` — so a listener that
  throws is reported and skipped instead of failing the page (not while `wire-core.hooks.strict` is on). Never
  isolate one that scopes, saves or authorizes. `wire-core.hooks.slow_listener_ms` logs slow listeners.
- A tour step names an element hook (`data-wire`), never a CSS selector; a step whose element is hidden,
  or whose `on()` page this person may not open, is skipped. Change `->since()` to show a tour again,
  never the id. Phones get a docked panel; a tour left halfway reopens at the step reached.
- A customisable dashboard is shaped on the `Dashboard`: `defaultLayout()` (what a newcomer sees, may depend
  on the user; the rest waits in the tray), `autosave()`, `maxWidgets()`, named sizes
  (`->sizes(['S' => [1, 1], 'L' => [4, 1]])`) and `filters()` — one `DashboardFilter` selection in the address
  that `widgets()` reads through `$this->filter()`. Never repeat a per-widget `filter()` to fake a
  dashboard-wide one; mark a widget that cannot be narrowed with `->ignoresDashboardFilters()`.
- Register resources and dashboards from `config('wire-core.discover')` (namespace => directory) instead of
  listing each one; `Foundation\Registration\ClassDiscovery` is the one scanner. `ComponentRenderer::render()`
  also takes a component whose `render()` names its view (`ModalHostComponent`), so draw it as an object rather
  than through `<x-*>` in framework views.
