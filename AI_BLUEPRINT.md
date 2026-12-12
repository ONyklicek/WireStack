# AI Blueprint

This file is the repository contract for AI assistants. It gives Claude/Codex a
stable mental model of the monorepo before changing code. Use it together with
`CLAUDE.md` and the package-specific files in `architecture/`.

## Objective

Make AI work in this repository like a maintainer who understands the Wire
ecosystem, not like a generic code generator.

The expected behavior is similar to a Filament/Nova-style blueprint:

- understand the package graph before editing
- identify the canonical owner of each behavior
- follow existing fluent, declarative APIs
- reuse shared concerns, contracts, value objects, views, and resolvers
- keep rendering surface-specific while sharing semantics centrally
- verify the smallest relevant test matrix after changes

## Blueprint Layers

Use these files as a layered AI operating system:

- `CLAUDE.md` — low-token routing and quick task navigation
- `AI_BLUEPRINT.md` — repository contract, package ownership, architecture rules
- `AI_RECIPES.md` — concrete implementation recipes for common changes
- `AI_COMPONENT_CATALOG.md` — index of existing components, concerns, views,
  tests, and runtime building blocks
- `AI_CHANGE_PROTOCOL.md` — strict before/during/after workflow for code changes

Read the recipe, catalog, and protocol files only when the task requires them.

## Repository Identity

`nyoncode/wire` is a Laravel/Livewire monorepo for enterprise-grade UI
components.

It contains eleven runtime packages, a meta-package and one companion tooling
package:

```text
wire-suite ------> core, forms, table, sortable, panels, admin (+ `wire:install`)
wire-admin        -> wire-panels -> wire-table -> wire-forms -> wire-core
wire-module-*     -> the stack, as much of it as they use   (users, settings, audit, notifications, media)
wire-module-auth  -> wire-core + wire-forms + laravel/fortify   (the screens on the way in)
wire-sortable     -> wire-table
wire-boost ------> wire-core   (companion AI tooling; suggests the rest)
```

Direction matters **inside** the stack, and stops mattering above it (ADR 0029
§5). The line `core → forms → table → sortable → panels → admin` takes edges
pointing down and no others; `wire-admin` and every `wire-module-*` sit on top of
it as consumers, exactly as an application does, and may require and use all of
it. `tests/Integration/PackageGraphTest.php` holds both halves.

- `wire-core` is the shared foundation and must not depend on downstream
  packages.
- `wire-forms` consumes `wire-core`.
- `wire-table` consumes `wire-core` and `wire-forms`.
- `wire-sortable` consumes `wire-table` and extends it with plugin/macro
  behavior.
- `wire-panels` consumes core, forms and table: it is the application owner layer
  (resources, their pages, routing), and nothing may depend on it but the shell.
- `wire-admin` consumes `wire-panels` and sits at the top: the optional shell.
  Nothing requires it, which is what makes installing it the opt-in (ADR 0028).
- `wire-module-*` are **modules**, not layers: business areas shipped as packages
  (ADR 0029), each registering itself. They take what they use — all five domain
  modules require core, forms, table and panels — and the two limits on them are
  about optionality, not layering: the shell is `suggest`, never `require`, and a
  module never requires another module. `users` is the reference implementation;
  `settings`, `audit`, `notifications` and `media` follow the same shape.
- `wire-module-auth` shares the naming and not the shape: it declares no
  resources and no navigation, so it is **not** a `DomainModule` (ADR 0032). It
  requires `wire-core`, `wire-forms` — its screens are made of fields (ADR 0036)
  — and `laravel/fortify`, and *suggests* the shell whose frame its screens
  render in.
- `wire-suite` is a meta-package: a dependency list plus `php artisan wire:install`.
  It ships no runtime code, and modules stay `suggest` rather than `require` —
  an application that wants users and nothing else should not carry a media
  library.
- `wire-boost` is companion AI tooling that requires only `wire-core` and
  *suggests* `wire-forms`/`wire-table`/`wire-sortable`; it introspects whichever
  packages are installed and never participates in the runtime UI graph.

Root `composer.json` loads all packages as local path repositories with symlinks.

Every sibling requirement in that graph is pinned with `self.version`. The
packages are cut from one tree and tagged together by `.github/workflows/split.yml`,
so a consumer must never end up with two of them from different releases: the
edges of the graph are internal API, not a published contract, and a range like
`^1.0` lets Composer pair a new downstream package with an old `wire-core` that
no longer has the class it imports. `self.version` resolves to the shared
dev version on any branch, and to the exact tag once split.

## Required Reading Order

For every task:

1. Read `CLAUDE.md`.
2. Read this file.
3. Read exactly one package architecture file when the task is local:
   - `architecture/core.md`
   - `architecture/forms.md`
   - `architecture/table.md`
   - `architecture/sortable.md`
4. Read `architecture/integrations.md` when behavior crosses package boundaries.
5. Read `architecture/audit.md` only for full repo review, inconsistency hunting,
   or broad code audit.
6. Read ADRs in `architecture/decisions/` only when code and package docs do not
   explain why something exists.
7. Read tests for the area before making risky or shared changes.

Do not read generated or dependency output unless the task explicitly requires it:

```text
build/phpstan/
coverage/
docs-site/dist/
node_modules/
vendor/
```

## Package Ownership

### wire-core

Path: `packages/core`

Owns shared foundation and cross-package vocabulary:

- `Foundation/` concerns, contracts, colors, icons, base components, Blade view
  components, closure evaluation helpers
- actions, action groups, modal-backed actions, action lifecycle
- modals, confirmations, slide-overs, wizards
- notifications and drivers
- widgets
- audit logging
- `Core/` unified runtime: metadata, capabilities, query planning/execution,
  state, hydration, validation, action pipeline, events, plugins

Start files:

- `packages/core/src/WireCoreServiceProvider.php`
- `packages/core/src/Foundation/`
- `packages/core/src/Actions/BaseAction.php`
- `packages/core/src/Core/Plugin/PluginManager.php`

### wire-forms

Path: `packages/forms`

Owns standalone forms built on `wire-core`:

- field classes
- layout/display components
- form configuration API
- form runtime
- validation collection
- save lifecycle
- Livewire form integration

Runtime shape:

```text
Form
  -> ConfigBuilder
  -> FormConfig
  -> FormRuntime
  -> StateManager
  -> SaveHandler
```

Start files:

- `packages/forms/src/WireFormsServiceProvider.php`
- `packages/forms/src/Forms/Form.php`
- `packages/forms/src/Forms/WithForms.php`
- `packages/forms/src/Forms/Config/ConfigBuilder.php`
- `packages/forms/src/Forms/Runtime/FormRuntime.php`
- `packages/forms/src/Forms/Runtime/SaveHandler.php`
- `packages/forms/src/Integration/ActionMacros.php`

### wire-table

Path: `packages/table`

Owns the table system built on `wire-core` and `wire-forms`:

- table config API
- Livewire table runtime
- columns
- filters
- exports
- table state synthesis
- table views and partials

Start files:

- `packages/table/src/WireTableServiceProvider.php`
- `packages/table/src/Table.php`
- `packages/table/src/Concerns/WithTable.php`
- `packages/table/src/Services/TableQueryService.php`
- `packages/table/src/Columns/Column.php`
- `packages/table/src/Filters/Filter.php`
- `packages/table/src/Livewire/TableStateSynthesizer.php`
- `packages/table/resources/views/tables/index.blade.php`

### wire-sortable

Path: `packages/sortable`

Owns sortable extensions for `wire-table`:

- row reorderability
- optional column reorderability
- plugin registration
- table macros
- persisted reordered column state

Start files:

- `packages/sortable/src/WireSortableServiceProvider.php`
- `packages/sortable/src/SortablePlugin.php`
- `packages/sortable/src/SortableTable.php`
- `packages/sortable/src/Concerns/WithSortable.php`
- `packages/sortable/src/Models/ReorderableColumnOrder.php`

### wire-panels

Path: `packages/panels`

Owns the application owner layer:

- resource pages (`ListPage`, `CreatePage`, `EditPage`, `ViewPage`, `DashboardPage`)
- the table and relation-manager halves of a resource declaration
- routing: `Route::wireResources()`, config-driven registration, zones
- the URL answer core asks for (`ResolvesPageUrls`)

Start files:

- `packages/panels/src/WirePanelsServiceProvider.php`
- `packages/panels/src/Routing/ResourceRoutes.php`
- `packages/panels/src/Routing/PanelRoutes.php`
- `packages/panels/src/Resources/Pages/ListPage.php`
- `packages/panels/src/Resources/Concerns/BelongsToResource.php`

### wire-admin

Path: `packages/admin`

Owns the optional shell, and only markup:

- `<x-wire-admin::layout>` — the page frame, with slots for head/brand/topbar/user
- `<x-wire-admin::sidebar>` — the menu over `Workspace`, with active state and a
  mobile handle

It owns no registry, no URL scheme and no `Panel` object, and no provider sets
`livewire.component_layout` — installing it is not the same act as adopting it.

Start files:

- `packages/admin/src/WireAdminServiceProvider.php`
- `packages/admin/src/View/Layout.php`
- `packages/admin/src/View/Sidebar.php`
- `packages/admin/resources/views/layout.blade.php`
- `packages/admin/resources/views/sidebar.blade.php`

### wire-module-users

Path: `packages/module-users`

The reference module package — what ADR 0029 describes, with a consumer:

- `UsersModule` (a `Module`), registered from its own provider's register phase
- `UserResource` + its four pages, over `config('wire-module-users.model')`
- `RoleResource` + pages, present only where roles exist
- `EditProfile` and the cards below it — `Livewire\{UpdatePassword,
  TwoFactorAuthentication, DeleteAccount, TeamSwitcher}`, each a component in its
  own right so an application can mount one on a page of its own
- `Support\{Roles, Avatars, TwoFactor, Teams}` — four questions about *somebody
  else's* installation, each with an `auto` that looks for the thing itself: a
  role class and the trait, a column on the users table, Fortify with its feature
  on, `permission.teams`
- With teams, the screens are scoped to the current team — `Teams::scopeMembers()`
  and `Teams::scopeRoles()` on the table query, `Concerns\ResolvesScopedRecord`
  on the record pages (404 outside) — unless `Teams::seesEveryTeam()`: a
  super-admin, or the ability held through a *global* role
- Three rules with one owner each: `Support\RoleGrants` (nobody hands out more
  than they hold; saves are narrowed, not refused), `Support\AccountGuard` (a
  super-admin's account only by a super-admin, never the last one deleted, a
  team's manager removes from the team and sends a reset link), `Roles::mayChange()`
  (never the super-admin role on a screen, the `admin` role only by a super-admin)
- `Support\Accounts` — making accounts and giving/taking roles for the installer
  and the commands: `wire:user`, `wire:assign-role` (`--team`, `--global`,
  `--super-admin`), `wire:revoke-role` (`--force` for the last super-admin). The
  super-admin is always a global assignment; `team-admin` and `admin` are made on
  first use with `Permissions::abilities()`

It owns no authorization engine (`Gate::allows()` does — the rules above decide
what a *screen* shows and writes, never whether an ability is held), no authentication (Fortify or
Breeze do), no two-factor (Fortify), no roles-and-teams engine
(`nyoncode/laravel-permission-extended`, over the Spatie it requires — bare
Spatie is deliberately not detected) and no teams table (the application). What it owns is the **screens** over those, and
password handling: the hash never reaches the form state, an empty field keeps
the current password, a typed one is hashed, and a change moves the session's
copy of the hash along so `AuthenticateSession` does not sign you out.

Start files:

- `packages/module-users/src/WireModuleUsersServiceProvider.php`
- `packages/module-users/src/UsersModule.php`
- `packages/module-users/src/Resources/UserResource.php`
- `packages/module-users/src/Support/Roles.php`
- `packages/module-users/src/Support/Teams.php`
- `packages/module-users/src/Support/RoleGrants.php`
- `packages/module-users/src/Support/AccountGuard.php`
- `packages/module-users/src/Pages/EditProfile.php`
- `architecture/plans/team-administration.md` — the agreed model and its decisions

### wire-module-auth

Path: `packages/module-auth`

The signed-out surface, and the smallest package in the repo on purpose:

- `WireModuleAuthServiceProvider` — answers Fortify's seven view callbacks in
  **booted**, so an application provider can replace any one of them and keep the
  other six
- seven Blade screens (login, register, forgot, reset, verify, confirm, the
  two-factor challenge), three more for the code flows (`login-code`,
  `code-challenge` — one view for three of them — and `reset-password-code`), and
  `user-menu.blade.php`, the sign-out row: each the chrome around a form object —
  the `<form>`, the `@csrf`, the button, the links
- `View\Screen` — the one seam between a screen and the frame it renders in
- `Support\Frame` — which layout that is: `auto` borrows the shell's, or the
  application names its own, or `AuthFrameException` says which line to write
- `Support\Screens` — the four feature questions and "is there a logout route",
  each asked of the switch that creates the route rather than of a copy
- `Forms\AuthForms` + `Forms\AuthForm` — every screen's fields, declared in PHP.
  They are `wire-forms` fields in native-submit mode (ADR 0036): the browser
  still posts to Fortify, and no view contains an input. `extend(AuthForm, …)` is
  where an application adds or replaces a field without publishing anything —
  a container singleton, registered in `registeringPackage`

- `Contracts\OneTimeCodes` + `Services\DatabaseOneTimeCodes` +
  `ValueObjects\OneTimeCode` — a six-digit code, hashed, scoped to a
  `Enums\CodePurpose` and an identifier, expiring, attempt-counted and consumed
  on use. The **only authentication this repository owns** (ADR 0037), and only
  because Fortify has no flow for it
- `Actions\RedirectIfCodeRequired` — the mailed second factor, as a *subclass of
  Fortify's own login pipe* bound to the `RedirectsIfTwoFactorAuthenticatable`
  contract Fortify resolves. An authenticator app still wins
- `Actions\MailResetCode` + `Http\Responses\RedirectToResetCodeScreen` — the
  reset mail carries a code whose row carries the broker's token; the token still
  does the resetting
- `Http\Controllers\` + `routes/codes.php` — four flows, four switches under
  `wire-module-auth.codes`, every one off by default, and a flow that is off
  registers no routes at all
- `Support\Codes` — the same shape of question as `Support\Screens`, for the
  code flows: which are on, which is on and *cannot run*, and whether this user
  is one they are mailed to (`Contracts\ReceivesLoginCodes`)

It owns **no authentication beyond the codes**: the credential check, the
throttle, the session regeneration, the reset tokens, the verification links, the
TOTP window and the recovery codes are Fortify's (ADR 0032, amended by 0037). It
ships no frame and no `Module` manifest. The panel's own guard is its route group's
`requiredMiddleware()` (`auth`): every route the group registers gets it, through
`Route::wire()` or a config entry alike, and only an explicit `without_middleware`
takes it off.

Start files:

- `packages/module-auth/src/WireModuleAuthServiceProvider.php`
- `packages/module-auth/src/Forms/AuthForms.php`
- `packages/module-auth/src/Support/Frame.php`
- `packages/module-auth/src/Contracts/OneTimeCodes.php`
- `packages/module-auth/resources/views/screen.blade.php`

### wire-suite

Path: `packages/suite`

The one-require entry point and the interactive installer:

- `Install\Catalogue` — every part of the stack, installed or not, answered by a
  marker class rather than by reading `installed.json`
- `Install\Setup` — what a part's installer would still write, read off the
  publish groups it declares. Empty means done; `null` means unknowable, and
  unknowable is never "done"
- `Install\Steps\` + every package's `Install\*Step` — the second half: not
  "is the package here" but "does the application work". The contract and the
  registry are `WireCore\Foundation\Setup`; the steps belong to the packages
  that know (the first administrator is wire-module-users', `storage:link` is
  wire-module-media'), and the suite only collects, orders and asks. Each step
  names its `package()`; a package offered and unticked in this run skips its
  steps, anything never offered keeps them
- `Install\ComponentGroup` — which question a catalogue part belongs to: the
  stack is asked first, the modules only once `wire-admin` is chosen or already
  set up, tooling is listed and never run
- `Install\WireInstallCommand` — runs each installed package's **own** installer,
  and prints a `composer require` line for what is missing

It never runs composer: the command runs inside the application it is changing,
and a part whose provider is not loaded is reported rather than fatal.

It runs only what has something left to do, because `vendor:publish` is not
idempotent where it matters — a timeless migration is stamped when the publish
mapping is built, so re-publishing writes a second copy of one the application
already has. `--force` overrides that; the exit code of each installer is the
command's own; and `--no-interaction` is passed down, because every one of those
installers prompts in production from inside a progress spinner.

### wire-boost

Path: `packages/boost`

Companion AI tooling for the whole Wire ecosystem (a `laravel/boost`-style
package). Owns:

- the MCP server (built on `laravel/mcp`) and its 20 tools — wireStack
  introspection (`ListWireComponents`, `DescribeComponentApi`, `DescribeForm`,
  `DescribeTable`, `DescribeInfolist`, `ListIcons`, `SearchDocs`, `WireConfig`, …)
  and general app tools (`ApplicationInfo`, `DatabaseSchema`, `ListRoutes`,
  `Tinker`, `ReadLogEntries`, …)
- bundled AI guidelines (`wire-core`/`wire-forms`/`wire-table`/`wire-sortable`)
- agent skills per package
- install/update wiring into the host app

It only reads the other packages' public API surface — never the reverse. Like
`wire-sortable`, it is excluded from `composer analyse`.

Start files:

- `packages/boost/src/WireBoostServiceProvider.php`
- `packages/boost/src/Console/InstallCommand.php`
- `packages/boost/src/Mcp/Tools/`
- `packages/boost/resources/boost/guidelines/`
- `packages/boost/resources/boost/skills/`

## Canonical Ownership Rules

Before implementing, answer these questions:

1. Which package owns this behavior?
2. Is this local to one package, or cross-cutting?
3. Is there already a shared concern, contract, enum, value object, resolver, or
   Blade component for it?
4. Should downstream code delegate to a shared owner instead of adding local
   logic?
5. Does rendering need separate surface-specific rules even if semantics are
   shared?

Rules:

- Shared reusable behavior belongs in the lowest dependency layer that can own it,
  usually `packages/core/src/Foundation/`.
- Prefer extending existing concerns such as `HasColor`, `HasIcon`, `HasSize`,
  `HasVisibility`, `HasLabel`, `HasState`, `HasDefault`, `HasAuthorization`,
  `HasExtraAttributes`, or equivalent local concerns.
- Do not create package-local helper APIs when a canonical foundation concept
  already exists.
- Avoid duplicate `match` maps, color/icon/size resolvers, state serialization
  logic, or parallel mini-APIs.
- If a new cross-cutting capability does not fit existing abstractions, introduce
  one canonical abstraction first, then wire downstream packages to it.
- Keep `core` dependency-light and downstream-agnostic.

## Public API Style

Public component APIs should feel close to Laravel Nova and Filament:

- fluent
- declarative
- owner-centric
- composable from actions, fields, columns, filters, widgets, and view
  components
- easy to use from Livewire classes

Copy the ergonomics, not the internals of Nova or Filament.

Good API direction:

```php
TextInput::make('name')
    ->label('Name')
    ->required()
    ->placeholder('Full name');

TextColumn::make('email')
    ->label('Email')
    ->searchable()
    ->sortable();
```

Avoid:

- ad-hoc Blade conditionals for reusable behavior
- package-local duplicated semantic logic
- config arrays where the existing package style uses fluent objects
- broad refactors unrelated to the task

## Rendering Rules

- Shared semantics can live in `core`; surface-specific rendering can stay in the
  owning package.
- Blade views should own HTML markup.
- PHP classes should own state, configuration, and resolved primitive values.
- Table columns should render through Blade partials under
  `packages/table/resources/views/tables/columns/`.
- Inline HTML returned directly from table column `renderCell()` is legacy debt,
  not the pattern to copy.
- Form field UI should update the component class and matching Blade view under
  `packages/forms/resources/views/`.
- When changing shared Blade primitives, check consumers in forms, table, and
  sortable.

## Cross-Package Seams

Read these first when a change touches more than one package:

- Forms into actions:
  `packages/forms/src/Integration/ActionMacros.php`
- Table into core query runtime:
  `packages/table/src/Services/TableQueryService.php`
- Table state into Livewire:
  `packages/table/src/Livewire/TableStateSynthesizer.php`
- Sortable into table and plugins:
  `packages/sortable/src/WireSortableServiceProvider.php`
  `packages/sortable/src/SortablePlugin.php`
  `packages/core/src/Core/Plugin/PluginManager.php`

## High-Risk Files

Treat these as high blast-radius files. Read surrounding tests before editing:

- `packages/core/src/WireCoreServiceProvider.php`
- `packages/forms/src/Forms/Form.php`
- `packages/forms/src/Forms/Runtime/SaveHandler.php`
- `packages/forms/src/Integration/ActionMacros.php`
- `packages/table/src/Concerns/WithTable.php`
- `packages/table/src/Services/TableQueryService.php`
- `packages/table/src/Columns/Column.php`
- `packages/table/src/Livewire/TableStateSynthesizer.php`
- `packages/table/resources/views/tables/index.blade.php`
- `packages/sortable/src/WireSortableServiceProvider.php`

## AI Workflow For Every Code Task

Use this workflow before editing:

1. Restate the target behavior in one or two sentences.
2. Identify the owning package.
3. Read `CLAUDE.md`, this blueprint, and the relevant package architecture file.
4. Inspect existing implementation and nearby tests.
5. Identify the existing pattern to follow.
6. List the files that need changes.
7. Make the smallest scoped change.
8. Add or update tests when behavior changes.
9. Run the narrowest relevant verification command.
10. Report changed files, behavior, tests run, and residual risk.

If unsure, do not invent structure. Search first.

## Test Matrix

Use the smallest matrix that covers the changed behavior.

Core changes:

```bash
composer test:core
composer test:forms
composer test:table
```

Forms changes:

```bash
composer test:forms
composer test:table
```

Table changes:

```bash
composer test:table
composer test:sortable
```

Sortable changes:

```bash
composer test:sortable
composer test:table
```

Cross-package runtime/state/provider/plugin changes:

```bash
vendor/bin/pest --configuration phpunit.xml --testsuite "Integration"
```

Quality checks:

```bash
composer lint
composer analyse
```

Frontend/docs checks:

```bash
npm run build
php docs-site/build.php
npm run docs:changed -- --dry-run
```

## Common Commands

```bash
composer install
npm install

composer test
composer test:core
composer test:forms
composer test:table
composer test:sortable

composer lint
composer analyse

vendor/bin/testbench serve --host=127.0.0.1 --port=8085
npm run dev
npm run build
```

## Prompt Template For Future AI Sessions

Use this when starting a new Claude/Codex session:

```text
Use `CLAUDE.md` and `AI_BLUEPRINT.md`.
For implementation work also use `AI_CHANGE_PROTOCOL.md`, `AI_RECIPES.md`, and
`AI_COMPONENT_CATALOG.md`.

Task:
[describe the exact change]

Before editing:
1. Identify the owning package.
2. Read the relevant architecture file.
3. Find existing implementations/tests for the same pattern.
4. Explain the pattern you will follow.

Implementation rules:
- Keep changes scoped.
- Prefer canonical shared abstractions.
- Do not duplicate cross-package behavior.
- Do not refactor unrelated code.
- Update tests when behavior changes.

After editing:
- Run the narrowest relevant tests.
- Report changed files, behavior changed, tests run, and remaining risks.
```
