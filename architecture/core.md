# Core Package

Owner package: `packages/core`
Root namespace: `NyonCode\WireCore`

## What It Owns

`wire-core` is the shared base for the rest of the repo (`wire-sortable -> wire-table -> wire-forms -> wire-core`). Everything downstream builds on it. It owns:

- **Foundation** — lowest-level reusable traits, contracts, icon/color systems, Blade view components, closure evaluation helpers
- **Actions** — row/bulk/header actions, action groups, modal-backed actions, lifecycle hooks
- **Modals** — modal, confirmation dialog, slide-over, and wizard value objects + views
- **Notifications** — notification value objects + pluggable delivery drivers
- **Widgets** — stats, charts, table widgets, custom dashboard widgets
- **Audit** — model audit trail logging via event subscriber
- **Core/** (the Unified Engine) — metadata, capabilities, relation AST, query planning/execution, state, hydration, validation, action pipeline, events, plugins

> The `Core/` namespace is large enough to have its own deep doc. For metadata, query planning/execution, state, hydration, validation, the action pipeline, capabilities, the relation AST, and events, read **[`architecture/core/unified-engine.md`](core/unified-engine.md)** and **[ADR 0013](decisions/0013-unified-data-ui-engine.md)**. This file documents the *outer* package surface (Foundation, Actions, Modals, Notifications, Widgets, Audit, provider wiring) and routes into the engine doc where needed.

## First Files To Read

- `packages/core/src/WireCoreServiceProvider.php` — all runtime wiring
- `packages/core/config/wire-core.php` — config surface
- `packages/core/src/Foundation/` — base traits, contracts, view components
- `packages/core/src/Actions/BaseAction.php` — action base + concern composition
- `packages/core/src/Modals/` — modal value objects
- `packages/core/src/Notifications/` — notifications + drivers
- `packages/core/src/Widgets/` — widgets
- `packages/core/src/Core/` — the Unified Engine (see engine doc)

If the task is about package extension points:

- `packages/core/src/Core/Plugin/PluginManager.php` (see [plugins doc](core/plugins.md) if present)

---

## Provider Responsibilities

`WireCoreServiceProvider` extends `PackageServiceProvider` (from `nyon-code/laravel-package-toolkit`). It splits work into `register()` and `boot()`:

```text
register()                         boot()
├─ registerFoundation()            ├─ bootFoundation()   → Blade namespace "wire"
│   └─ IconManager (singleton)     ├─ bootActions()      → Blade namespace "wire-actions" + aliases
├─ registerCore()                  ├─ bootNotifications()→ Blade namespace "wire-notifications"
│   ├─ ValidationPipeline (singleton)   ├─ bootModals()  → Blade namespace "wire-modals" + aliases
│   ├─ ActionRegistry    (singleton)    └─ bootPlugins() → PluginManager::boot()
│   ├─ MetadataRegistry  (singleton)
│   └─ ActionPipeline    (bind / transient)
├─ registerNotifications()
│   ├─ NotificationDriver (singleton, resolved from config)
│   └─ NotificationManager (singleton)
└─ registerPlugins()
    └─ PluginManager (singleton, populated afterResolving from wire-core.plugins)
```

What the toolkit can own is declared on the packager rather than done by hand in
either half: config, views, migrations, translations, the asset directory, the
`PruneAuditEntriesCommand`, and `hasSubscriber(AuditEventSubscriber::class)` —
which the toolkit subscribes in the same boot pass a manual `Event::subscribe()`
would have. The Blade component namespaces and aliases stay manual on purpose:
declaring them through `hasComponentNamespaces()` would also register a
`wire-core::view-component-namespaces` publish tag that copies this package's
component *classes* into `app/View/Components/`, where their namespace does not
resolve and the copy is dead code.

### Container bindings — singleton vs transient

| Binding | Lifetime | Why |
|---------|----------|-----|
| `IconManager` | singleton | icon registry is process-global |
| `ValidationPipeline` | singleton | stateless, reused everywhere |
| `ActionRegistry` | singleton | shared action lookup |
| `MetadataRegistry` | singleton | caches model introspection across requests |
| `ActionPipeline` | **transient** (`bind`) | each action execution gets a fresh pipeline |
| `NotificationDriver` | singleton | resolved once from `wire-core.notifications.default` |
| `NotificationManager` | singleton | facade-style entry point |
| `PluginManager` | singleton | one plugin graph per app |

### Blade component namespaces registered

| Namespace | Source namespace | Example tag |
|-----------|------------------|-------------|
| `wire` | `Foundation\View` | `<x-wire::icon />`, `<x-wire::badge />`, `<x-wire::button />` |
| `wire-actions` | `Actions\View` | `<x-wire-actions::button />`, `<x-wire-actions::group />`, `<x-wire-actions::bulk-button />` |
| `wire-modals` | `Modals\View` | `<x-wire-modals::modal />`, `<x-wire-modals::confirmation />`, `<x-wire-modals::slide-over />` |
| `wire-notifications` | `Notifications\View` | `<x-wire-notifications::toast-container />` |

Plus explicit aliases for cleaner names: `wire-actions::button/group/bulk-button`, `wire-modals::modal/confirmation/slide-over`, and the universal `wire::modal`.

### Plugin boot order

Plugins are registered lazily via `afterResolving(PluginManager::class, ...)`: each class in `wire-core.plugins` is validated as a `Plugin` subclass, made through the container, and `register()`-ed. `bootPlugins()` then calls `PluginManager::boot()` during the provider boot phase.

If the task changes shared rendering, container wiring, or registration behavior, **start here**.

---

## Config Surface (`config/wire-core.php`)

| Key | Default | Purpose |
|-----|---------|---------|
| `notifications.default` | `env('WIRE_NOTIFICATIONS_DRIVER', 'session')` | driver: `session` / `livewire` / `flasher` / `null` |
| `icons.default_set` | `'default'` | active icon set name |
| `icons.sets` | `['default' => DefaultIconSet::class]` | base set unprefixed; other sets keyed by required prefix (`prefix:name`) |
| `icons.paths` | `[]` | SVG folders to auto-register; string key = name prefix |
| `icons.warn_missing` | `false` | log a warning when an unknown icon is rendered |
| `colors.palette` | `[]` | custom color extensions |
| `actions.queue.timeout` | `env('WIRE_ACTIONS_QUEUE_TIMEOUT', 900)` | seconds a queued action may run (`RunActionJob::$timeout`) |
| `actions.queue.chunk` | `env('WIRE_ACTIONS_QUEUE_CHUNK', 500)` | keys read per query when a queued bulk action reads its records |
| `actions.queue.max_keys` | `env('WIRE_ACTIONS_QUEUE_MAX_KEYS', 10000)` | most keys a queued bulk selection carries; larger is refused before listing |
| `plugins` | `[]` | plugin class list booted at startup |
| `modals.default_width` | `'md'` | default modal width |
| `modals.slide_over_width` | `'md'` | default slide-over width |
| `modals.close_on_click_away` | `true` | global modal dismiss behavior |
| `modals.close_on_escape` | `true` | global modal escape behavior |
| `audit.enabled` | `env('WIRE_AUDIT_ENABLED', true)` | toggle the audit subsystem |
| `audit.model` | `AuditEntry::class` | audit log Eloquent model |
| `audit.user_model` | `env('WIRE_AUDIT_USER_MODEL', 'App\Models\User')` | actor model |
| `audit.events` | `null` | which events to record (null = all) |
| `audit.exclude_columns` | `[...]` | columns never logged (e.g. timestamps) |
| `audit.retention_days` | `null` | prune horizon (null = keep forever) |

---

## Internal Layout

### `Foundation/`

Lowest-level reusable code; everything else depends on it. **Keep it dependency-light.**

- **`Concerns/`** — composable traits mixed into components/fields/columns. The shared vocabulary:
  `HasName`, `HasLabel`, `HasId`, `HasColor`, `HasIcon`, `HasSize`, `HasState`, `HasDefault`,
  `HasPlaceholder`, `HasHelperText`, `HasHint`, `HasTooltip`, `HasPrefixAndSuffix`,
  `HasColumnSpan`, `HasExtraAttributes`, `HasVisibility`, `HasAuthorization`, `HasDebounce`,
  `HasLivewire`, `CanBeLive`, `CanBeReadOnly`, `BelongsToComponent`.
  These are the trait building blocks reused by both wire-forms fields and wire-table columns.
- **`Contracts/`** — `HasIcon`, `HasLabel`, `HasVisibility` interfaces, plus `ResolvesRecordUrls` ("where can this record be read", answered by `Core\Resources\ResourceRecordUrls` — the inversion that keeps L0 from naming the resource registry).
- **`Icons/`** — `IconManager` (singleton registry), `Icon`, `IconSet` (interface), `ProvidesIconMetadata` (optional capability), `ResolvedIcon` (value object), `DefaultIconSet`. `DefaultIconSet` ships the complete Heroicons 2.2.0 solid set (324 icons, 20x20) plus Wire-friendly aliases; paths come from the generated `resources/icons/heroicons-solid.php`, loaded lazily. The `Icon` enum maps friendly names/aliases to canonical Heroicons names. Multiple sets can be registered and used at once: the bundled Heroicons set is the **unprefixed base** (`pencil`, `user`), and every additional set is registered under a **required prefix** and addressed as `prefix:name` (`lucide:home`) — registering a non-default set without a prefix throws, so resolution is deterministic and sets never collide. Sets implementing `ProvidesIconMetadata` carry their own viewBox + fill/stroke attributes (via `ResolvedIcon`), so stroke-based or non-20x20 sets (Lucide, Feather, Heroicons outline) render correctly next to the default solid set. Custom icons (`registerIcons`/`registerIconsFromDirectory`) are flat bare names that take priority over the default set. `IconManager::render()` accepts a `label` for accessibility (`role="img"`), else emits `aria-hidden`. Sets implementing only `IconSet` still work — their `getPath()` is wrapped in the default 20x20 fill format. `setDefaultIconSet()` swaps the unprefixed base.
- **`Colors/`** — `Color` enum.
- **`View/`** — Blade view-class components: `Badge`, `Button`, `Dropdown`, `Icon` (the `wire` namespace).
- **`Components/`** — base classes `Component`, `LayoutComponent`, `ViewComponent`.
- **`Support/`** — `ArrayDotHelper`, `EvaluatesClosures`, `MorphedModels` (the model class behind a stored polymorphic type — class name or morph alias, one owner for every reader of such a column).
- **`Mentions/`** — the read side of a rich-text mention. `MentionRenderer` turns the identities a document stores (`data-mention-type` + `data-id`) into the text a reader sees, resolving one query per stored *type*; `Mentionable` is how a model says its own fresh label and URL, `MentionRegistry` the escape hatch for models the application does not own (and where viewer-scoped visibility belongs). Read by `<x-wire::rich-content>`, `Infolists\Components\HtmlEntry` and `WireTable\Columns\TextColumn::richContent()`. The write side is `WireForms\Components\TiptapEditor::mentions()`.

#### Icon system

```php
use NyonCode\WireCore\Foundation\Icons\IconManager;

$icons = app(IconManager::class);
$icons->registerIconSet($customSet);            // add a full IconSet
$icons->registerIcons(['star' => '<svg…>']);    // add ad-hoc icons (full <svg> normalized)
$icons->registerIconsFromDirectory($dir, 'brand'); // load *.svg from a folder ("brand-<file>")
$icons->has('star');                            // bool
$icons->getPath('star');                        // resolve registered svg/path
$icons->render('star', size: 'w-5 h-5', class: 'text-primary'); // inline svg string
```

Config wiring (`WireCoreServiceProvider::registerFoundation`): `IconManager` is a
singleton seeded with `DefaultIconSet`, then it registers every set under
`icons.sets` (except `default`, the base) and auto-loads SVG files from each
directory in `icons.paths`. `registerIcons()` accepts a full `<svg>` or a bare
path fragment (outer `<svg>` stripped via `normalizeSvg`). Icons are wrapped in a
fixed `0 0 20 20` viewBox by `render()`.

To refresh the bundled Heroicons, regenerate `resources/icons/heroicons-solid.php`
from the official `heroicons` npm package (`20/solid` SVGs, keyed by file name) —
do not edit icon paths by hand.

#### Color enum

```php
use NyonCode\WireCore\Foundation\Colors\Color;

Color::Primary  // 'primary'
Color::Success  // 'success'
Color::Danger   // 'danger'
Color::Warning  // 'warning'
Color::Info     // 'info'
Color::Gray     // 'gray'
Color::Purple   // 'purple'
Color::Pink     // 'pink'
```

Methods that accept color almost always accept `string|Color|null` (and often `Closure`), so callers can pass either the enum or a raw palette key. Extend via `colors.palette`.

#### Closure evaluation (`EvaluatesClosures`)

```php
protected function evaluate(mixed $value, array $namedArgs = []): mixed
```

The mechanism behind "dynamic properties": any setter that accepts `string|Closure` stores the closure and resolves it at render with contextual named arguments (e.g. `$record`, `$state`). This is what powers `HasDynamicProperties` on actions.

---

### `Actions/`

Action objects, concerns, and Blade components.

**Class hierarchy**

- `BaseAction` — root; composes the concern stack below
- `Action` — standard row action; `DeleteAction`, `EditAction`, `ViewAction` extend it
- `BulkAction` extends `BaseAction` — operates on a collection; `DeleteBulkAction`, `ForceDeleteBulkAction`, `RestoreBulkAction`
- `HeaderAction` extends `BaseAction` — table-header level
- `ActionGroup` (implements `Htmlable`) — `ActionGroup::make([...])` groups actions into a dropdown
- `ModalFooterAction`, `ModalStep` — modal/wizard footer + step actions
- `ActionHalt` — sentinel returned by `halt()` to stop a pipeline

Concrete actions expose `static make(string $name = 'delete'|'edit'|'view')`.

**Concern stack on `BaseAction`** (`Actions/Concerns/`):

| Concern | Key API |
|---------|---------|
| `HasDynamicProperties` | `label()`, `color()`, `tooltip()`, `icon($icon, $position)`, `size()`, `extraAttributes()` — all `string\|Closure`, resolved with context |
| `HasVisibility` | `visible()`, `hidden()`, `disabled()` (`bool\|Closure`), `isHidden()`, `isDisabled()`, `canExecute()` |
| `HasLifecycle` | `before()`, `after()`, `successNotification()`, `failureNotification()`, `successRedirect()`, `halt()`, `send*Notification()` |
| `HasModal` | `requiresConfirmation()`, `modalHeading/Description/Icon/Width()`, `form()`, `formValidation()`, `slideOver()`, `fillFormUsing()` — see below |
| `HasLoadingState` | `loadingIndicator()`, `debounce(ms)`, `timeout(s)`, `getWireClickModifiers()`, `getLoadingStateData()` |
| `HasKeyboardShortcut` | `keyboardShortcut('mod+s')`, `getAlpineKeydownExpression()`, `shortcutUsesMod()` |
| `HasColor`, `HasIcons` | color resolution + svg rendering helpers |

**Action lifecycle.** An action's `before()`/`after()` hooks, notifications, and redirect feed the engine's **Action Pipeline** (`Core/Actions/`). The action callback runs at the pipeline terminal, wrapped by stages `BeforeCallbacksStage` (pre + halt), then `AfterCallbacksStage → NotificationStage → RedirectStage` post-processing the result. Returning `halt()` (an `ActionHalt`) from `before()` stops execution before the action; an `after()` hook can halt after it. See the [Action Pipeline section of the engine doc](core/unified-engine.md#action-pipeline) for `ActionContext`/`ActionResult`/`ActionPipeline`.

**Modal-backed actions** (`HasModal`). An action becomes modal-driven when it calls `requiresConfirmation()`, `form()`, or `slideOver()`:

```php
EditAction::make()
    ->modalHeading('Edit user')
    ->modalDescription('Update the user profile')
    ->modalIcon('pencil', Color::Primary)
    ->form([...])                       // array | Form | Closure
    ->formValidation(['name' => 'required'])
    ->validationMessages([...])
    ->fillFormUsing(fn ($record) => $record->only(['name', 'email']))
    ->modalWidth('lg')
    ->slideOver()                       // render as slide-over instead of centered modal
    ->closeModalOnClickAway(false)
    ->before(fn ($record) => /* … */)
    ->after(fn ($record) => /* … */)
    ->successNotification('Saved');
```

**View components** (`Actions/View/`): `ButtonComponent`, `BulkButtonComponent`, `GroupComponent` — the `wire-actions` Blade namespace.

---

### `Modals/`

Modal value objects describe a modal's chrome; views render it. All expose a fluent builder and `toArray()` for serialization into Livewire state.

| Class | Builder highlights |
|-------|--------------------|
| `Modal` | `icon($icon, $color)`, `color()`, `fullScreenOnMobile()`, `mobileWidth()` |
| `ConfirmationDialog` | `icon()`, `danger()`, `informative()`, `getSubmitLabel()`, `getCancelLabel()` |
| `SlideOver` | `icon()`, `color()`, `position('right'\|'left')`, `mobileOnly()` |
| `Wizard` | `steps([...])`, `skippable()`, `getTotalSteps()`, `getStepsConfig($context)` |

Shared concerns: `Foundation/Concerns/HasModalProperties.php` (Foundation, because
`Actions\ActionHalt` is a modal too and two L2 modules may not import each other),
`Modals/Concerns/HasFooterActions.php`.

Views live under `packages/core/resources/views/modals/`. View-class components (`Modals/View/`): `ModalComponent`, `ConfirmationComponent`, `SlideOverComponent` (the `wire-modals` namespace, plus the universal `wire::modal` alias).

Global defaults (`default_width`, `slide_over_width`, `close_on_click_away`, `close_on_escape`) come from `wire-core.modals`.

---

### `Notifications/`

Notification value objects and pluggable delivery. **Full content doc: [`architecture/core/notifications.md`](core/notifications.md).** Summary:

- **`Notification`** — immutable value object; factories `make/success/error/warning/info`, fluent `title/duration/icon/position/extra/url/to/persistent/action/actions`, `toArray()` (strips nulls). `->url()` is where it points and rides in the payload; `->to()` is who it is for and deliberately does **not** — that is a column, not content. Every modifier goes through one private `copy()` rather than re-listing ten constructor arguments. Canonical types: `success`, `error`, `warning`, `info` (note `error`, not `danger`). `persistent()` = sticky (`duration 0`); `action('Undo', 'event')` / `action(NotificationAction::make(...))` append toast buttons that dispatch a Livewire event on click.
- **`NotificationAction`** — immutable VO for a button (`make(label, event)`, `link(label, url)`, `payload/url/color/keepOpen`, `toArray`/`fromArray`). An event → `Livewire.dispatch(event, payload)` with the host listening via `#[On]`; a **link** is what a *stored* notification needs, because the component that would have listened is long gone by the time the bell is opened.
- **`NotificationManager`** — all-static facade; `success/error/warning/info/send` plus `setDefaultDriver/getDefaultDriver/resolve/reset`. Driver resolution priority: **explicit > global default > built-in `CurrentComponentDriver(SessionDriver)`**.
- **`InteractsWithNotifications`** trait — for Livewire components: `notify()`, `notifySuccess/Error/Warning/Info()`, `setNotificationDriver()`. Call-sites do **not** pass `$this` — the default driver resolves the active component.
- **Drivers** (`Notifications/Drivers/`), selected by `wire-core.notifications.default`:

| Config value | Driver | Delivery |
|--------------|--------|----------|
| *(built-in default)* | `CurrentComponentDriver` | decorator: resolves `Livewire::current()`, delegates to a wrapped driver (`SessionDriver`) |
| `session` | `SessionDriver` | session flash **+** Livewire event with the full `toArray()` payload |
| `livewire` | `LivewireEventDriver` | Livewire browser event with full `toArray()` payload |
| `flasher` | `FlasherDriver` | integrates `php-flasher` (graceful session fallback) |
| `database` | `DatabaseDriver` | writes a `wire_notifications` row against the resolved recipient |
| `broadcast` | `BroadcastDriver` | `NotificationReceived` on the recipient's private channel — a nudge, no payload |
| `null` | `NullDriver` | no-op (tests / disabling) |

`Channels\WireChannel` bridges Laravel's own system in: `via() => ['wire']` plus `toWire($notifiable): Notification` delivers through the configured driver, with the recipient coming from Laravel rather than the session. Registered through `$app->resolving(ChannelManager::class)` and guarded on `class_exists` — `illuminate/notifications` stays out of this package's requires.

`Console\PruneNotificationsCommand` (`wire-core:notifications-prune`) applies `notifications.database.retention_days` and `read_retention_days`; both null means keep, and with neither the command refuses rather than guessing.

A **list** (`['session', 'database', 'broadcast']`) wraps them in `StackDriver`. `database` and `broadcast` take the container-bound `ResolvesNotifiable`, so the row and the channel name the same recipient; `Support\NotificationChannel` owns the name and its authorization, registered from `bootNotifications()` only when `broadcast` is configured — `Broadcast::channel()` resolves the default broadcaster, which an app that broadcasts nothing must not be made to construct.

All implement `Contracts\NotificationDriver::send(Notification $notification, mixed $livewireComponent = null): void`. Write a custom driver by implementing that interface and registering it via `setDefaultDriver()` or the provider.

**The bell.** `NotificationBell` (Livewire, `wire-notification-bell`) draws the unread count and a **slide-over panel** — `Modals\Html\SlideOver` entangled with `$panelOpen`, tabs `all`/`unread`, and the inbox verbs: `markAsRead`/`markAsUnread`/`delete` per row, `markAllAsRead`/`clearRead` in the footer, and `open()` which marks read and redirects in one round trip rather than letting a `wire:click` race a navigation. Every verb goes through `NotificationCenter::find()`, the single recipient-scoped lookup — an id from a Livewire call is user input. It reads `NotificationCenter` and holds no query. Row payloads are resolved in PHP (`Support\NotificationStyle` for the type's icon/tint), and links come from `Foundation\Routing\Contracts\ResolvesPageUrls` asked for the `notifications` key — null where nothing routes it, which is how the panel works with or without `wire-module-notifications`. With `broadcast` configured it includes `notifications.partials.live-assets` and carries `x-data="wireNotificationLive({...})"`; the bridge coalesces a burst and calls `$wire.$refresh()`.

**Frontend.** Toasts render via `<x-wire-notifications::toast-container />` (`Notifications/View/ToastContainer.php`), which listens for the driver's Livewire event (default `table-notification`). Container props: `position`, `duration`, `event-name`, `session-key`, `progress` (countdown bar, hover-pauses), `stack` (collapsible pile, fans out on hover), `max` (visible cap + "+N more"). Honors `prefers-reduced-motion` and exposes an `aria-live` region.

**The toast that leaves with the page.** An event is dispatched into a document a redirect is about to replace, so `successRedirect()`, a create page landing on its new record, and any redirect-after-write showed nothing at all. `ToastContainer::flashed()` is the other road: `SessionDriver` already flashed the same payload, and the container renders it on arrival, once per render (the id guards Livewire's cached back-button copy). It cannot arrive twice, and that is Livewire's doing rather than a flag here — `SupportRedirects` forgets a non-redirecting update's flashed keys, so only the notification that could not be delivered survives. Browser gate: `workbench/scripts/verify-toast-redirect.mjs`.

> ⚠️ Gotcha: the static `NotificationManager` default is **independent of config** — it defaults to `CurrentComponentDriver(SessionDriver)` unless bridged from the container binding. All event-dispatching drivers forward the full payload; `window.wireToast` binds to the **first** mounted container (dispatch explicit `CustomEvent`s for secondary containers).

> `TableNotification` and `TableNotificationManager` are **deprecated `class_alias`es** for `Notification` / `NotificationManager` (removal in v2.0), not separate table-scoped classes.

---

### `Widgets/`

Dashboard-style pieces. `Widget` is the base (`heading()`, `description()`,
`key()`, `lazy()`, `filter()`, `render(): View`, `toHtml()`).

| Widget | Purpose | Key API |
|--------|---------|---------|
| `StatsOverviewWidget` | grid of stat cards | `stats([Stat, …])`, `columns(int)` |
| `Stat` | single metric card | `Stat::make($label, $value)`, `description()`, `descriptionIcon()`, `color()`, `icon()`, `chart([…])` (sparkline) |
| `ChartWidget` | full chart (JS / Chart.js) | `type()` (line\|bar\|pie\|doughnut), `datasets()` / `labels()` (`array\|Closure`), `filter($options, $default)`, `activeFilter()` |
| `BarChartWidget` | pure-CSS bar chart (no JS) | `type()` (vertical\|horizontal), `variant()` (finance\|system\|default), `items([ChartItem, …])`, `showGrid()`, `showMenu()`, `maxValue()`, `height()`, `rounded()` |
| `ChartItem` | one bar in `BarChartWidget` | `ChartItem::make($label)`, `value()`, `formattedValue()`, `color()`, `percentage(0–100)`, `icon()` |
| `ProgressWidget` | pure-CSS progress rows (no JS) | `items([ProgressItem, …]\|Closure)`, `showValues()`, `emptyState()` |
| `ProgressItem` | one row in `ProgressWidget` | `ProgressItem::make($label)`, `value()`, `target()`, `formattedValue()`, `description()`, `icon()`, `color()`; `getPercentage()` clamps 0–100 and reads `target <= 0` as 0 |
| `ListWidget` | pure-CSS feed of records/events | `items([ListItem, …]\|Closure)`, `dividers()`, `emptyState()` |
| `ListItem` | one entry in `ListWidget` | `ListItem::make($title)`, `description()`, `meta()`, `icon()`, `color()` (tints the icon disc), `url()`, `newTab()` |
| `TableWidget` | embed a wire-table | wraps a table component |
| `CustomWidget` | arbitrary view | render any Blade view as a widget |

Concerns: `Widgets/Concerns/HasPolling.php` (live refresh),
`Widgets/Concerns/CanBeLazy.php` (deferred first render),
`Widgets/Concerns/HasWidgetFilter.php` (the canonical filter vocabulary, on the
base — a chart's filter was the only one before 2.0, and it resolved in the
browser, which meant it resolved nothing),
`Widgets/Concerns/HasWidgetItems.php` (one owner for "a series, or a closure
resolving one" — bar chart, progress and list all delegate to it, and it throws
`Exceptions/InvalidWidgetDataException`),
`Widgets/Concerns/WithWidgets.php` (host trait). Contract:
`Widgets/Contracts/HasWidgets.php`. Generators:
`Widgets/Console/MakeDashboardCommand.php`, `Widgets/Console/MakeWidgetCommand.php`
(class + Blade view, both from publishable stubs). Where a published stub is
looked for is `Foundation/Console/Support/PublishedStubs.php` — one rule for the
generators of every package (wire-panels' included); the custom-component
generators (`make:wire-column|filter|field|entry|action`, each in the package
owning its base class) are a `ComponentBlueprint` handed to
`Foundation/Console/Actions/ScaffoldComponent.php`.

**Four triggers, one region.** A poll tick (`refreshWidget`), a filter change
(`filterWidget`), a deferred first render (`loadWidget`) and a header action
(`callWidgetAction`) each answer with one widget's `wire:partial` region, queued
by the same private owner in `WithWidgets`. The state they need — which filter each widget is showing, which
deferred widgets have been fetched — lives on the *host* as public properties and
is pushed back into the widgets in `getVisibleWidgets()`, after keys are stamped
and before visibility is asked. A widget is rebuilt from the declaration every
request and can hold nothing itself. `Widget::usesPartialAnchor()` is what the
grid asks before emitting an anchor.

**Header actions cross a boundary they may not import over.** A widget carries
actions through the canonical `Foundation\Concerns\HasActions` — the same owner
an infolist entry and a schema section header use — so `Widget` is a
`HasFieldActions` and answers with `Foundation\Contracts\ActionContract`.
Running one is the Actions module's job, reached through
`Foundation\Contracts\RunsComponentActions` (bound in the provider to
`Actions\Support\ComponentActionRunner`, which invokes the callback through the
extracted `Actions\Support\ActionCallbackInvoker` that `InteractsWithActions`
now delegates to). No `Widgets → Actions` edge exists, which is the route ADR
0025 prescribes: *write a contract in `Foundation/Contracts/`*.

The callback only — no modal, no confirmation, no form, exactly as
`callInfolistAction` runs an infolist entry's actions. `callWidgetAction` also
**rebuilds the declaration** before re-rendering: the widget it ran the action on
was built before the action, so re-rendering that object shows the state from
before the click. Found by `verify-widget-interaction`, with a correct response
and an empty console.

Islands cannot serve any of the four: an `@island` name is re-evaluated inside
its own compiled view file, which never sees the enclosing loop's variable
(`IslandSemanticsTest`). That is why `Widget::lazy()` was deleted in 2.0 as an
unimplementable promise and why it is back now — the partials route the plan
named (`architecture/plans/forms-and-surfaces-performance.md` step 4) is the one
that works.

```php
StatsOverviewWidget::make()
    ->columns(3)
    ->stats([
        Stat::make('Users', '1,024')->description('+12%')->descriptionIcon('arrow-up')->color(Color::Success)->chart([1,3,2,5,4]),
        Stat::make('Revenue', '$8.4k')->color(Color::Primary),
    ]);
```

#### `BarChartWidget` (CSS bar chart)

A dependency-free bar chart rendered with Tailwind utilities only — distinct from
the JS `ChartWidget`. Three visual modes are selected from `type` + `variant`:

| `type` | `variant` | Partial | Look |
|--------|-----------|---------|------|
| `vertical` | `finance` | `vertical-finance` | value above, light max-height track, `MM / YYYY` caption below |
| `vertical` | `system` / `default` | `vertical-system` | icon + label + % above a 0–100% track, optional grid lines |
| `horizontal` | `system` / `default` | `horizontal-system` | label left, value right, progress track |

`type()` and `variant()` validate against `BarChartWidget::TYPES` / `::VARIANTS`
(invalid values throw `InvalidArgumentException`). Each bar's fill percentage is
resolved by `percentageFor(ChartItem)`: an explicit `percentage()` wins, else the
value is scaled against `maxValue()`, else auto-scaled against the largest item.
Colors are mapped through the canonical `HasColor::getGradientFillClasses()`
allow-list (literal chart hues: `blue` → `blue-500/600`, `green` →
`green-500/600`, `gray` → `slate-400/500`), with the matching accent text from
`HasColor::getFillTextClasses()` — owner-supplied color names can never inject
arbitrary classes. The
dynamic fill size is the only inline style, passed as a CSS variable
(`style="--value: 72%"`) consumed by Tailwind arbitrary values
(`h-[var(--value)]` / `w-[var(--value)]`).

```php
// Finance — vertical revenue bars
BarChartWidget::make()
    ->heading('Přehled tržeb')
    ->type('vertical')->variant('finance')
    ->items([
        ChartItem::make('01 / 2024')->value(125000)->formattedValue('125 000 Kč')->color('blue')->percentage(70),
        ChartItem::make('02 / 2024')->value(98500)->formattedValue('98 500 Kč')->color('green')->percentage(55),
    ]);

// System — vertical metrics with grid lines
BarChartWidget::make()
    ->heading('Přehled systému')
    ->type('vertical')->variant('system')->showGrid()->maxValue(100)
    ->items([
        ChartItem::make('CPU')->value(72)->formattedValue('72 %')->icon('cpu-chip')->color('blue'),
        ChartItem::make('RAM')->value(54)->formattedValue('54 %')->icon('circle-stack')->color('green'),
        ChartItem::make('Disk')->value(81)->formattedValue('81 %')->icon('server')->color('orange'),
        ChartItem::make('GPU')->value(36)->formattedValue('36 %')->icon('bolt')->color('purple'),
    ]);

// System — horizontal progress bars (same items, type 'horizontal')
BarChartWidget::make()->type('horizontal')->variant('system')->maxValue(100)->items([/* … */]);
```

Safe color keys: `blue`, `green`, `orange`, `purple`, `gray` (plus the shared
palette vocabulary). Views: `wire-core::widgets.bar-chart` dispatches to the three
partials under `widgets/bar-chart/`.

---

### `Infolists/`

Read-only, declarative display of a single record — the display counterpart of a
wire-forms `Form`. Lives in core (next to `Widgets/`) because it is a display
assembly that depends only on shared Foundation pieces, not on forms or table.

`Infolist` is the public API (`make()`, `record()`/`state()`, `schema()`,
`columns()`, `Htmlable`). It reuses the **canonical schema layout** in
`Foundation/Schema/` (`Section`, `Grid`, `Fieldset`) — the same classes wire-forms
layouts now subclass for backward compatibility (forms keeps its own Blade chrome;
the shared config — heading, columns, collapsible, aside — lives once in core).

| Entry | Purpose | Key API |
|-------|---------|---------|
| `Entry` | base (extends `ViewComponent`) | `record()`, `state(Closure)`, `formatStateUsing()`, `color()`, `getState()` (resolves from record by name via `data_get`, dot-paths supported) |
| `TextEntry` | text/number/money/date | `money()/numeric()/date()/dateTime()/since()` (via shared `FormatsState`), `badge()`, `copyable()`, `limit()`, `weight()`, `prose()`, `listWithLineBreaks()`, `bulleted()` |
| `IconEntry` | state → icon | `boolean()`, `icons([state => name])`, `colors([...])`, `trueIcon/falseIcon/trueColor/falseColor()` |
| `ImageEntry` | image/avatar | `disk()`, `imageSize()`, `circular()`, `stacked()`, `defaultImageUrl()` |
| `ColorEntry` | color swatch | `copyable()` |
| `KeyValueEntry` | array → key/value table | `keyLabel()`, `valueLabel()` |
| `RepeatableEntry` | nested schema per item | `schema([...])`, `columns()`, `contained()` |

Numeric/money/date formatting is owned by the canonical
`Foundation/Concerns/FormatsState` concern and **shared with table columns**
(`TextColumn` uses the same trait), so a value formats identically wherever it is
displayed. Host trait: `Infolists/Concerns/WithInfolists`. Views:
`wire-core::infolists.infolist` + `infolists/entries/*`; layout views under
`wire-core::schema.*`.

**Action integration.** `HasModal` exposes `infolist(array|Infolist|Closure)`
alongside `form()`. An action with an infolist opens a read-only modal bound to
the record — `doesRequireConfirmation()` is false and the modal renders only a
close button (no submit). Mirrors `form()`: `getInfolistInstance($context)`
resolves the closure/array and binds the record, `getModalConfig()` reports
`hasInfolist`. The table runtime resolves it lazily via
`WithTable::getActionModalInfolistInstance()` (stateless, so no eager caching like
forms), and the action-modal partial renders it in slide-over and centered
variants.

`modalContent(Htmlable|Closure|null)` is the third body: markup of the action's own (a
`view()`, an `HtmlString`), the Closure handed the record. `getModalContent()` returns it
pre-rendered as an `HtmlString` — a `View` is `Renderable`, and Laravel renders Renderables in
view data to plain strings, which the shell's partials would then escape. Content alone makes the
modal read-only (`isReadOnlyModal()`, config `isReadOnly`): not a confirmation, no submit; a form
beside it keeps its submit. Hosts resolve it per render via `getActionModalContent()`. A modal
with only a heading is still a confirmation — the shape `AuditTrailAction` shipped in.

```php
ViewAction::make()->slideOver()->infolist([
    TextEntry::make('name')->weight('bold'),
    TextEntry::make('email')->copyable(),
]);
```

```php
Infolist::make()
    ->record($user)
    ->schema([
        Section::make('Profil')->icon('user')->columns(2)->schema([
            TextEntry::make('name')->weight('bold'),
            TextEntry::make('email')->icon('envelope')->copyable(),
            TextEntry::make('created_at')->dateTime()->since(),
            TextEntry::make('status')->badge()
                ->color(fn ($state) => $state === 'active' ? Color::Success : Color::Gray),
            IconEntry::make('is_verified')->boolean(),
        ]),
    ]);
```

---

### `Audit/`

Model audit trail (gated by `wire-core.audit.enabled`).

- `AuditLogger` — writes entries to `audit.model` (`AuditEntry`)
- `AuditEventSubscriber` — listens for auditable events and logs them
- `Events/` — `RecordCreated`, `RecordUpdated`, `RecordDeleted`, `BulkActionExecuted`, `InlineCellUpdated`
- `Concerns/HasAuditable.php` — trait for models to opt into auditing
- `Contracts/AuditableEvent.php` — marker for loggable events
- `Actions/AuditTrailAction.php` — surface the trail in the UI: a read-only slide-over whose body is
  `HasModal::modalContent()` rendering `wire-core::audit.trail` over the record's entries
- `AuditActor` — who made an entry (System / unknown user #key / a name); the trail view and
  `wire-module-audit`'s `Support\Actors` both delegate to it, and it only touches the `user` relation
  when `audit.user_model` is a real model class

`exclude_columns` and `retention_days` tune what is stored and for how long. For full behavior see `architecture/audit.md`.

---

### `Core/` (Unified Engine)

Internal runtime shared by wire-table and wire-forms. **Read only the submodule you need**, and prefer the dedicated engine doc over reading source first:

| Submodule | Owns | Engine-doc anchor |
|-----------|------|-------------------|
| `Metadata/` | model introspection + cache | [Metadata System](core/unified-engine.md#metadata-system) |
| `Capabilities/` | what a component can do | [Capability System](core/unified-engine.md#capability-system) |
| `Relations/` | dot-path AST + relation graph | [Relation AST](core/unified-engine.md#relation-ast) |
| `Query/` | planner, executor, pipes, strategies | [Query Planning](core/unified-engine.md#query-planning) / [Execution](core/unified-engine.md#query-execution) |
| `State/` | StateContainer + dirty tracking | [State Engine](core/unified-engine.md#state-engine) |
| `Hydration/` | model ⇄ state arrays | [Hydration System](core/unified-engine.md#hydration-system) |
| `Validation/` | reusable validation pipeline | [Validation System](core/unified-engine.md#validation-system) |
| `Actions/` | action pipeline + stages + registry | [Action Pipeline](core/unified-engine.md#action-pipeline) |
| `Events/` | lifecycle events | [Events](core/unified-engine.md#events) |
| `Components/` | `DataComponent` base | [DataComponent](core/unified-engine.md#datacomponent) |
| `Plugin/` | plugin manager + hooks | [plugins doc](core/plugins.md) |
| `Support/` | `DriverDetector`, `SqlSafety`, `Deprecation` | [Support Utilities](core/unified-engine.md#support-utilities) |

For the full engine rationale, read **[`architecture/core/unified-engine.md`](core/unified-engine.md)**.

---

## Module Rules

- `Foundation` stays dependency-light — it is the bottom of the graph.
- `Actions`, `Modals`, and `Notifications` should not grow hard dependencies on each other; coordinate through the container or explicit runtime abstractions, not ad-hoc imports.
- New shared trait vocabulary belongs in `Foundation/Concerns/`, not duplicated per package.
- Anything touching SQL identifiers must go through `Core/Support/SqlSafety` — never interpolate column/operator/direction strings directly. It owns the keyword allow-lists (`normalizeDirection`/`normalizeNullsPosition`, `assertValidOperator`, `assertValidQualifiedColumn`) and is wired into the raw-SQL paths: `SortClause` (direction/NULLS), `ApplyFilters` (operator before `whereRaw`), and `ApplySorting` (column before a `NULLS orderByRaw`).
- A query plan names a column through `Core/Query/ColumnReference::qualify()` — a raw expression wins, an alias qualifies, a bare column stands for itself. `SortClause`, `FilterClause` and `SearchClause` each held their own copy of that; they delegate now.
- A search strategy owns its engine's operator and whether the operand needs a cast, nothing else. The predicate itself — raw expression spliced, column wrapped by the grammar, escape character declared — is `Core/Query/Search/LikePredicate`. Splicing a column raw is an injection point; wrapping an expression asks for a column literally named `CONCAT(...)`.
- Dynamic (`string|Closure`) properties resolve through `EvaluatesClosures::evaluate()`; follow that pattern instead of inventing a second closure mechanism.

---

## Typical Changes

| Goal | Touch |
|------|-------|
| action label/icon/color/modal behavior | `Actions/Concerns/` + `Actions/View/` + `resources/views/` |
| new built-in action | new class in `Actions/` extending `Action`/`BulkAction`/`HeaderAction` |
| shared icon/color behavior | `Foundation/Icons/`, `Foundation/Colors/`, related concerns |
| modal rendering / chrome | `Modals/` + `resources/views/modals/` |
| notification delivery | `Notifications/Drivers/` + `NotificationManager` |
| new widget type | `Widgets/` + `Widgets/View/` |
| audit behavior | `Audit/` + `wire-core.audit.*` config |
| plugin boot/wiring | `Core/Plugin/` + `WireCoreServiceProvider::registerPlugins()` |
| query/state/validation engine | `Core/<submodule>/` — read the engine doc first |
| container wiring / Blade namespaces | `WireCoreServiceProvider` |

---

## Tests To Run

Start narrow:

```bash
composer test:core
```

Then add downstream tests when the change is consumed outside core:

| If the change affects… | Run |
|------------------------|-----|
| actions / forms integration | `composer test:forms` |
| shared runtime used by tables | `composer test:table` |
| plugin/runtime surface | `composer test:sortable` |
| state, rendering, macros, plugins, runtime wiring | `vendor/bin/pest --configuration phpunit.xml --testsuite "Integration"` |

Lint/static analysis before handing off:

```bash
composer lint
composer analyse
```
