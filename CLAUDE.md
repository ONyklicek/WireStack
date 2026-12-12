# CLAUDE.md

Token-efficient routing file for Claude/Codex in this repository.

## Read Order

Use the smallest useful context first.

1. Read this file.
2. Read `AI_CODING_STANDARD.md` before writing or changing any code. It is
   binding: composition over inheritance, interfaces before implementations,
   no business logic in traits, `InteractsWith*` / `CanBe*` trait naming, and
   the `Contracts/ Concerns/ Actions/ Services/ Managers/ Support/` layout.
3. Read `AI_DOCS_STANDARD.md` before writing or changing anything under
   `docs/`. It is binding: mechanism before signatures, a complete and typed
   fluent API section, extended in-context examples, Torchlight `[tl! focus]`
   spotlights on long examples, and an EN/CS pair that stays structurally
   identical.
4. Read `AI_BLUEPRINT.md` for the repo contract and package ownership rules.
5. Read one package doc only if the task is local:
   - `architecture/core.md`
   - `architecture/forms.md`
   - `architecture/table.md`
   - `architecture/sortable.md`
6. Read `architecture/integrations.md` only for cross-package behavior.
7. Read `architecture/audit.md` only for full analysis, inconsistency hunting, or code review.
8. Read `architecture/decisions/` only when the current behavior is unclear or a design tradeoff matters.
9. Read generated output only if the task explicitly targets generated assets.

## Repo Graph

```text
wire-suite ------> everything below (a meta-package, plus `php artisan wire:install`)
wire-admin        -> wire-panels -> wire-table -> wire-forms -> wire-core
wire-module-*     -> the stack, as much of it as they use   (users, settings, audit, notifications, media)
wire-module-auth  -> wire-core + wire-forms + laravel/fortify   (screens, not a DomainModule)
wire-sortable     -> wire-table
```

Edges point **down inside the stack** (`core → forms → table → sortable → panels
→ admin`) and nowhere else. Above it, `wire-admin` and the modules are consumers
like an application: they may require and use anything in the stack, with two
limits that are about optionality rather than layering — the shell is `suggest`,
never `require`, and no module requires another. ADR 0029 §5;
`tests/Integration/PackageGraphTest.php` enforces it.

`wire-admin` is the optional shell (layout + sidebar) and `wire-panels` the owner
layer (resources, pages, routing). Nothing requires either — installing is the
opt-in, and naming the layout is a second one.

Monorepo packages are loaded from root `composer.json` as local path repositories with symlinks.

## Architectural Invariants

Prefer one canonical owner for every reusable behavior.

**Permissions always go through `nyoncode/laravel-permission-extended`**, never
bare `spatie/laravel-permission`. The extended package requires and extends
Spatie; what this framework's screens assume — wildcard matching, the super-admin
gate, the permission-change events — lives only in the extended one. So a user
model carrying Spatie's `HasRoles` instead of its own is deliberately **not**
detected, and the role and team surfaces stay off
(`packages/module-users/src/Support/{Roles,Teams}.php`). Spatie is named in code
only as the mechanism underneath — the role/permission models, and the
`PermissionRegistrar` a team id is set on — never as an install target.

- If a capability is shared across packages or component types, extend the existing canonical abstraction instead of creating a local variant.
- Canonical shared abstractions should usually live in the lowest dependency layer that can own them, most often `packages/core/src/Foundation/`.
- Prefer extending existing `Foundation/Concerns/*`, `Foundation/Contracts/*`, enums, value objects, or shared support classes before adding package-local helpers.
- Downstream packages (`forms`, `table`, `sortable`) should consume or delegate to shared foundations. Avoid duplicating `match` maps, resolver methods, or parallel mini-APIs for the same concept.
- When behavior already exists as a concern such as `HasColor`, `HasIcon`, `HasSize`, `HasVisibility`, or similar shared trait vocabulary, treat that concern as the first extension point unless package docs explicitly say otherwise.
- Treat shared Foundation concerns as binding architectural extension points, not optional helpers. If a concern can be modeled universally, it should have one canonical owner in shared Foundation-level code.
- Apply this rule broadly, not just to `HasColor`: colors, icons, size, visibility, labels, state, defaults, shared options, reusable resolvers, value objects, enums, and owner-facing render helpers should all centralize once when they are truly cross-cutting.
- Reference example: `packages/core/src/Foundation/Concerns/HasColor.php` is the canonical shared color resolver. Follow the same pattern for any other concern that can be owned universally instead of treating `HasColor` as a one-off exception.
- Domain ownership examples: `HasColor` owns color semantics, `HasIcon` / `HasIcons` own icon semantics, and equivalent shared concerns should own their domain the same way. Downstream code should delegate rather than re-encode the same rules locally.
- When changing canonical color resolvers or Tailwind-facing utility vocabularies, preserve compatibility with the lowest supported consumer Tailwind version defined by `architecture/decisions/0005-tailwind-4-support.md`. Do not add Tailwind-version-specific color names or utility assumptions to shared resolvers unless the support policy is explicitly changed first.
- If a new cross-cutting capability does not fit an existing abstraction, add a new canonical abstraction first, then wire downstream callers to it.
- During refactors, prefer consolidation over compatibility layers unless backwards compatibility is explicitly required.

### Nova/Filament-Like Design Bias

Prefer APIs that feel closer to Laravel Nova / Filament:

- Public component APIs should be fluent, declarative, owner-centric, and easy to compose from actions, fields, columns, filters, and view components.
- Reusable UI behavior should not live as ad-hoc Blade conditionals or package-local `match` maps when it can be expressed as a shared owner or resolver.
- Shared semantics should be centralized once, while surface-specific rendering stays modular. For design-system work, prefer:
  - semantic registries / canonical vocabularies,
  - reusable per-surface resolvers or value objects,
  - owner-facing render helpers for Blade/views.
- Do not collapse distinct UI surfaces into one universal helper. A `button`, `link`, `badge`, `toggle`, `dropdown item`, `banner`, or similar surface may share semantics while still needing separate reusable rendering rules.
- Anything added for one package should be evaluated for reuse by other packages. Favor abstractions that can be consumed from `core`, `forms`, `table`, `sortable`, and future packages without copy-paste.
- New abstractions must stay modular and portable: minimal package assumptions, stable contracts, testable in isolation, and usable from other contexts besides the original caller.
- Copy Nova/Filament ergonomics, not their internals verbatim. The target is the same quality of composition and reuse, adapted to this repository's package graph.

### Routes Are The Application's

**No service provider registers a route.** Every package's routes are a route
group — a `Foundation\Routing\Contracts\ProvidesRoutes` registered in
`RouteGroups` (`panel`, `zones`, `tenant-entry`, `auth-codes`, `tenants`) — and
the application places it one of two ways, through the same `WireRoutes`:
`Route::wire('key', …options)` inside any Laravel group in `routes/web.php`, or
an entry of `wire-core.routes.groups` that core's one route file
(`packages/core/routes/web.php`) registers. Every Laravel group attribute is
supported, the routes come back keyed for single-route changes, a group whose
names are linked to refuses a named group (`FixedRouteNames`), the same route at
two addresses throws, and a `RequiresTenant` page is not routed outside a tenant
zone. Installers write the call through `Foundation\Setup\RoutesFile`. ADR 0041.

### Module Layers Inside `wire-core`

`wire-core`'s eleven modules are layered, and the layering is enforced by
`packages/core/tests/Unit/Architecture/ModuleLayersTest.php` — not by review:

- **L0** `Foundation/`, `Exceptions/` — the base; imports nothing above it.
- **L1** `Core/` — the headless engine; may see L0.
- **L2** `Actions/`, `Modals/`, `Notifications/`, `Widgets/`, `Infolists/`,
  `Panels/`, `Audit/` — surfaces; may see L0 and L1, never each other.

Crossing a boundary means writing a contract in `Foundation/Contracts/`, or using
the soft seam `Actions\Concerns\HasLifecycle::resolveNotificationManagerClass()`
demonstrates. The test's two lists (deliberate exceptions, and remaining debt) may
shrink and may not grow silently. Rationale and the bar for ever splitting these
modules into packages: `architecture/decisions/0025-core-module-layers.md`.

Before changing shared behavior, ask:

1. What is the canonical owner of this concern?
2. Is there already a shared trait, contract, enum, or support class for it?
3. Should downstream code delegate to the shared owner instead of implementing its own logic?
4. Is this behavior really one surface, or should it be modeled as multiple reusable surface-specific resolvers?
5. Will this abstraction still make sense if another package needs the same behavior later?

## Start Here By Task

- Core actions, modals, notifications, icons, widgets:
  `architecture/core.md`
- Form field behavior, save lifecycle, validation, form runtime:
  `architecture/forms.md`
- Table UI, columns, filters, exports, state, query flow:
  `architecture/table.md`
- Sortable behavior and table extension points:
  `architecture/sortable.md`
- Row interaction — keyboard grid navigation, ranges, the drag sweep, the row
  context menu, `?` help, the fill handle (all opt-in through `Table::gestures()`):
  `architecture/table.md` § Gesture layer, then `docs/table/gestures.md`
- A record that stays listed and stops being writable — the cancelled/voided/
  archived row, its lock on inline editing (server-side) and the optional locks
  on its checkbox and its actions: `architecture/table.md` § Inactive records,
  then `docs/table/inactive-records.md`
- A panel page — header actions, a page of your own (`Pages\Page`), list tabs,
  page widgets, the unsaved-changes warning, trash (`ManagesTrashedRecords`),
  `ManagePage`, nested resources (`NestedResource`), the `make:wire-*` /
  `wire:resources` CLI, or a board (`wire-sortable` `Board` + `WithBoard`):
  `docs/panels/pages.md`, then ADR `architecture/decisions/0038-pages-as-composed-capabilities.md`
  and `architecture/plans/panels-pages-and-resources.md`
- Anything spanning package boundaries:
  `architecture/integrations.md`
- Shared design-system ownership, canonical UI semantics, color/size/icon surface work:
  `architecture/plans/canonical-ownership-consolidation.md`
- Rendering an action on a new surface, or touching how a row/header/bulk action
  becomes a button (`RendersAsButton`, `ResolvesActionClick`, the button views):
  `architecture/plans/action-render-unification.md`
- Shipping or changing a JS bundle, an Alpine controller's registration, the
  `@wireStackScripts` directive or `Foundation/Assets/Bundle`:
  `architecture/assets.md` for the current state (what ships, what the toolkit
  owns, the traps), then `architecture/plans/js-asset-registration.md` and ADR
  `architecture/decisions/0024-js-asset-delivery-and-registration.md` for why
- A ready-made area shipped as a package, or writing another one:
  `packages/module-users/` (the reference), then `packages/module-{settings,audit,notifications,media}/`
  and `docs/modules/users.md`
- Anything on the way *in* — the login screen, password reset, e-mail
  verification, the two-factor challenge, the sign-out in the user menu:
  `packages/module-auth/`, then `docs/modules/auth.md` and ADR
  `architecture/decisions/0032-authentication-surface.md`. Fortify owns the
  security; that package owns the screens. The panel's own guard is its route
  group's `requiredMiddleware()` (`auth`, `Foundation/Routing/Contracts/GuardsRoutes`):
  every route `Route::wire()` or a `wire-core.routes.groups` entry registers gets
  it, and only an explicit `without_middleware` takes it off
- A **one-time code** — signing in without a password, a second factor by mail,
  confirming an address or resetting a password by code: the same package's
  `Contracts/OneTimeCodes.php`, `Services/`, `Http/Controllers/` and
  `Routing/CodeRoutes.php` (the `auth-codes` route group), then `docs/modules/auth.md` § One-Time Codes and ADR
  `architecture/decisions/0037-one-time-codes.md`. Four switches under
  `wire-module-auth.codes`, all off by default; everything Fortify has an answer
  for is still Fortify's, and the codes are the only authentication this
  repository owns
- The signed-in user's own account — the profile cards, avatars, two-factor over
  Fortify, roles and teams over `nyoncode/laravel-permission-extended` (each an
  `auto` switch that looks for the thing itself):
  `packages/module-users/src/{Support,Livewire}/`, then
  `docs/modules/teams-and-two-factor.md`
- The one-command setup over a clean Laravel (`wire:install`, what it offers and
  what it refuses to do): `packages/suite/`, then `docs/start/installation.md`
- The admin shell itself — the layout, the sidebar, what a page renders inside:
  `packages/admin/`, then `docs/admin/overview.md` and ADR
  `architecture/decisions/0028-optional-panel-shell.md`
- Making the admin optional, shipping a shell, or adding ready-made parts as
  installable packages:
  `architecture/plans/v3-optional-admin-and-module-packages.md`, then ADRs
  `architecture/decisions/0028-optional-panel-shell.md`,
  `0029-modules-as-installable-packages.md` and `0030-hook-surface.md`
- Letting an application change how any of this looks **without publishing a
  Blade view** — scoping a theme to the admin through the `$head` slot, the
  token tiers, the `wire-*` hook classes, and the render hooks that do not yet
  exist: `architecture/plans/theming-and-customisation.md`
- The AI tooling this repo ships for its own consumers — the MCP server, the
  per-package guidelines and the agent skills: `packages/boost/`, then
  `docs/boost/`. Which packages exist and which of them an application actually
  has is `Support/WirePackages` and nothing else; a guideline or skill named
  after a package ships only where that package is installed. Changing a public
  surface under `packages/*/src` obliges a look at
  `packages/boost/resources/boost/{guidelines,skills}` — the local Stop hook
  nudges, it does not check. `composer boost:check-docs` verifies the bundled
  docs mirror
- Full analysis, inconsistency review, bug-hunting, or audit:
  `architecture/audit.md`
- Writing or changing any page under `docs/`:
  `AI_DOCS_STANDARD.md` (binding), then `docs-site/README.md`
- Docs, previews, workbench, screenshot refresh:
  `architecture/integrations.md`
- Implementation recipe for adding/changing fields, columns, filters, actions, plugins:
  `AI_RECIPES.md`
- Existing component/concern/view/test catalog:
  `AI_COMPONENT_CATALOG.md`
- Strict workflow for code changes, reviews, refactors, and test selection:
  `AI_CHANGE_PROTOCOL.md`

## Cross-Package Seams

Read these first when a change crosses package boundaries:

- `packages/forms/src/Integration/ActionMacros.php`
- `packages/table/src/Services/TableQueryService.php`
- `packages/table/src/Livewire/TableStateSynthesizer.php`
- `packages/core/src/Core/Plugin/PluginManager.php`
- `packages/sortable/src/WireSortableServiceProvider.php`

## Cross-Package Change Checklist

1. Identify the owning package and the first downstream consumer.
2. Read the package doc plus `architecture/integrations.md`.
3. Change the seam before changing downstream callers when the contract changes.
4. Run the narrow owning-package tests first.
5. Run downstream package tests next.
6. Run `tests/Integration/` if state, rendering, macros, plugins, or runtime wiring changed.
7. Refresh previews/docs only if views, docs assets, or preview routes changed.

## Hot Files

These are large or high-blast-radius files:

- `packages/table/src/Concerns/WithTable.php`
- `packages/table/src/Columns/Column.php`
- `packages/table/resources/views/tables/index.blade.php`
- `packages/forms/src/Forms/Form.php`
- `packages/forms/src/Forms/Runtime/SaveHandler.php`
- `packages/core/src/WireCoreServiceProvider.php`

## Ignore By Default

Do not read these unless the task explicitly requires them:

```text
build/phpstan/
docs-site/dist/
node_modules/
vendor/
```

Usually also avoid preview PNGs and other generated screenshots unless the task is visual verification.

## Fast Commands

```bash
composer install
npm install

composer test
composer test:core
composer test:forms
composer test:table
composer test:panels
composer test:admin
composer test:module-auth
composer test:module-users
composer test:module-settings
composer test:module-audit
composer test:module-notifications
composer test:module-media
composer test:module-tenants
composer test:suite
composer test:sortable

vendor/bin/pest --configuration phpunit.xml --testsuite "Integration"

composer lint
composer analyse

# Duplicate-abstraction sweep: groups identical method bodies across every
# package's src/. Report only, not a gate. `--normalize` ignores names and
# literals. See architecture/plans/v2-progress.md § 2 for what it has found.
composer duplicates
composer duplicates -- --normalize

# Module-layer gate for wire-core (part of test:core; run it alone while
# refactoring across modules). See ADR 0025.
vendor/bin/pest --filter ModuleLayers

# Coverage gate (CI runs this on PRs and on pushes to 1.x/2.x).
# Every line you add or edit must be covered; no package may drop below its
# floor in scripts/coverage-floors.json.
composer coverage:verify
php scripts/verify-coverage.php build/clover.xml --diff=origin/1.x  # as CI checks it
composer coverage:floors                                            # raise a floor you improved

vendor/bin/testbench serve --host=127.0.0.1 --port=8085
npm run dev
npm run build

# Reset the testbench skeleton the workbench runs on, then rebuild it. Package
# installs publish views, config and migrations into it and never clean up: the
# views shadow packages/*/resources/views (a Blade edit stops taking effect) and
# the migrations collide with workbench/database/migrations (migrate-fresh dies,
# the preview database is left unseeded, every CDP driver fails). Reach for it
# when a Blade change does nothing, or the drivers go red wholesale.
composer workbench:clean
composer workbench:clean -- --keep-db    # leave the database alone
composer workbench:clean -- --no-build   # clean only, rebuild yourself

# Clean-install gate: laravel/laravel → every package from packages/* →
# wire:install --all → sign in → every sidebar entry → a browser pass. The only
# check that starts where a new user starts; the skeleton and the workbench are
# both wired by hand and cannot see an installer gap. ~1 min, needs network.
# CI: .github/workflows/clean-install.yml
composer verify:install
bash scripts/verify-clean-install.sh --keep   # leave the app behind to poke at
bash scripts/verify-clean-install.sh --tenancy   # then a tenant zone over it (CI runs this)

# Browser gate. The CDP drivers in workbench/scripts are the only check over
# Alpine/Livewire behaviour — Pest sees the markup, not what the browser does
# with it. Starts its own preview server, or reuses one already running.
npm run verify:drivers                # all of them
npm run verify:drivers -- selection   # only those matching a name
DRIVER_SHARD=2/4 npm run verify:drivers   # one of the four parts CI runs
# CI: .github/workflows/browser-drivers.yml, four shards on every PR that touches
# packages/ or workbench/, and nightly. The sweep restores the preview database
# before every driver, so a driver may write; it may not depend on another's writes.

php docs-site/build.php
npm run docs:changed -- --dry-run
npm run docs:refresh

# Hook-name gate. `@wireEl('…')` names are public API an application styles by
# (`[data-wire="…"]`), so this holds the promise the docs make about them: a
# documented name exists, every name is kebab-case, a name that shipped keeps
# shipping, and each one sits inside an opening tag — one written a line too low
# prints `data-wire="…"` into the page as text and still counts as rendered.
# Ledger in scripts/hook-names.json — it may grow, not shrink.
npm run hooks:verify
npm run hooks:verify -- --verbose
npm run hooks:names                  # record names you added

# Docs gates. docs:check is markdown/link/build integrity; docs:standard is
# AI_DOCS_STANDARD.md (focus spotlights, EN/CS parity); docs:api is docs vs the
# real public API; docs:examples is the code INSIDE the examples vs the classes
# (it boots Testbench, so it needs dev dependencies); docs:verify-ui drives the
# built site in a browser. The last two also run from .github/workflows/docs-code-check.yml,
# which triggers on packages/*/src/** too — those are the gates a code change breaks.
npm run docs:check
npm run docs:standard
npm run docs:api
npm run docs:examples
npm run docs:verify-ui
```

## A Red Browser Driver In CI

`browser-drivers.yml` runs every `workbench/scripts/verify-*.mjs` on Linux; most
were written on a Mac. Before changing a driver or the code, find out which of
the two is wrong.

1. **Read it.** `gh run view <run> --log-failed` gives each `FAIL` line with the
   check's name and what it measured. A failed shard keeps an artifact
   (`gh run download <run>`): the driver's whole run (`wire-driver-<name>.log`),
   the preview server's log and the screenshots. CI gives a red driver a second
   run (`DRIVER_RETRY_FAILED=1`): one that passes it does not fail the shard but
   leaves a "Flaky driver" warning on the run and its failed first run in the
   `browser-drivers-flaky-<n>` artifact. A flaky driver is still a red one to
   look into; the retry only stops it blocking unrelated PRs.
2. **Reproduce it.** `npm run verify:drivers -- <name>`. Green on the Mac means
   CI's conditions are missing locally: run Chrome through a wrapper adding
   `--blink-settings=primaryHoverType=1,availableHoverTypes=1,primaryPointerType=1,availablePointerTypes=1`
   (no mouse), or hold the page's Livewire answers back (wrap `fetch` and delay
   the response 800ms) to play a slow runner.
3. **Known causes:**
   - *hover styles absent:* the runner has no pointing device; the workflow's
     CHROME_BIN wrapper declares one. A driver run by hand on Linux needs it too;
   - *a scrollbar measures 15px:* Linux draws classic scrollbars, macOS overlays
     (0px). Compare with an unstyled element, never with a constant;
   - *the server's answer lands over the driver's next step:* the driver acted
     before Livewire was done. Wait for the message to finish
     (`Livewire.interceptMessage(({ onFinish }) => …)`), not for `fetch`, whose
     promise settles before the snapshot is merged and the page morphed;
   - *`DevTools endpoint never came up`:* Chrome did not start. `lib/cdp.mjs`
     starts it once more and puts its stderr in the error; inline drivers do not;
   - *`… is not defined` from an Alpine binding after a navigation:* a late
     answer morphed over a torn-down page; `support/dead-morph.js` owns that.
4. **Then decide.** A driver that caught a real bug stays as it is and the code
   is fixed, with the driver failing before and passing after. A driver is
   changed only when it assumed a Mac or did not wait for the server, and the
   commit says which.

## Deep Docs

- `AI_CODING_STANDARD.md`
- `AI_DOCS_STANDARD.md`
- `AI_BLUEPRINT.md`
- `AI_CHANGE_PROTOCOL.md`
- `AI_RECIPES.md`
- `AI_COMPONENT_CATALOG.md`
- `architecture/README.md`
- `architecture/assets.md`
- `architecture/core.md`
- `architecture/forms.md`
- `architecture/table.md`
- `architecture/sortable.md`
- `architecture/integrations.md`
- `architecture/audit.md`
- `docs/start/project-map.md`
- `docs/start/configuration.md`
- `docs/start/getting-started.md`
