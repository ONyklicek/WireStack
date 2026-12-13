## wire-modules

Seven ready-made areas, each its own composer package. A module is **not a new kind of thing** — it is a
plugin that names resources, dashboards and one menu heading, and everything downstream reads it through
the catalogue. `composer require` is the whole installation: the package's provider registers the module
with `PluginManager`, `WireCoreServiceProvider` spreads what it declares into the resource registry, the
dashboard registry and the navigation groups, and `Route::wireResources()`, the sidebar and the search
palette find the area without being told.

| Module | Package | What arrives | Needs |
| --- | --- | --- | --- |
| Users | `wire-module-users` | The user resource, its pages, a profile screen, roles where the app has them | A user model; `nyoncode/laravel-permission-extended` for the role surfaces |
| Auth | `wire-module-auth` | Sign-in, password reset, e-mail verification, the 2FA challenge, **Sign out**, one-time codes | `laravel/fortify` |
| Settings | `wire-module-settings` | A typed settings table, its cache, and the screen over it | A database connection |
| Notifications | `wire-module-notifications` | The history behind the notification bell, as a table | Laravel's `notifications` table |
| Audit | `wire-module-audit` | A screen for the trail `wire-core` already records | `HasAuditable` on the followed models |
| Media | `wire-module-media` | Uploads, folders, previews, and a picker for forms | A filesystem disk |
| Companies | `wire-module-tenants` | Registering a company, its profile, inviting and managing members | A tenant zone; `HasTenants` on the user model |

- **No module requires another**, and none of them requires the admin shell. Write code that works when
  only one of them is installed — `describe-module` reports which are actually registered here.
- **Every module is removable two ways**: `composer remove` takes the area out, and the module's own config
  drops or replaces what it contributed while the package stays. Where a module ships a screen over
  something the application already owns — a settings tab, a user resource — **the application's own
  declaration wins** over the contributed one. Never patch a module's classes in place to change a screen.
- **Permissions always go through `nyoncode/laravel-permission-extended`**, never bare
  `spatie/laravel-permission`. The wildcard matching, the super-admin gate and the permission-change events
  these screens assume live only in the extended package, so a user model carrying Spatie's `HasRoles`
  directly is deliberately not detected and the role and team surfaces stay off.
- **A module's screens are a route group the application places, never routed by its provider**:
  `Route::wire('auth-codes')` for the code flows, `Route::wire('tenants')` for company registration and
  invitations, beside `Route::wire('panel')` — in `routes/web.php` inside the application's own group, or as an
  entry of `wire-core.routes.groups`. Middleware, `can:`, prefix and domain come from that group or entry — except the
  `auth` a guarded group (`tenants`, `media`) requires, which `Route::wire()` adds itself and only `without_middleware` drops; the
  call returns its routes keyed for one screen alone (`Route::wire('tenants')['register']->middleware('can:tenants.create')`,
  or `'routes' => ['register' => ['can' => …]]` in config). Never put these in a `Route::name()` group — mails
  link to their names and it throws. A screen that 404s: check that something places its group. A module
  writing its own: implement `ProvidesRoutes`, register it with `RouteGroups::instance()->register(...)`.
- **Media files on a private disk go through the `media` group**: `Route::wire('media')` inside a group carrying
  `wire-module-media.route.middleware` and `.prefix` (the installer's *Media routes* step writes it), or a `media`
  entry of `wire-core.routes.groups`. `wire-module-media.route.automatic` (`WIRE_MEDIA_ROUTE_AUTOMATIC`, default
  true) places it for an app that has not; placing it yourself turns that off. Route names `wire-media.show` /
  `wire-media.download` are fixed.
- **The media library refuses script-capable files**: `wire-module-media.refuses` (html, svg, xml, js, php and their
  MIME types) is checked against the name, the claimed type and the sniffed bytes, whatever `accepts` says, with the
  `refused_type` message. Never empty it unless the files are served from another origin. Dedup only reuses a row
  the uploader may `view`; the detail panel, rename and picker ask `view` per file.
- **Media is tenant-owned under tenancy**: `Media` and `MediaFolder` use core's `BelongsToTenant`, switched by
  `wire-module-media.tenancy` (`WIRE_MEDIA_TENANCY`: `auto` = once the migrated `tenant_id` exists, `true`, `false` =
  shared library), read only while `wire-core.tenancy.enabled`. The file route stays outside the zone and serves a
  file only to a `HasTenants` member of its tenant (else 404); `HasMedia` skips keys the tenant cannot see; the
  `thumbnails`/`usage` commands run per tenant (`--tenant=`). Never query media with `withoutGlobalScopes()` to
  "fix" an empty library — enter the tenant (`Tenancy::runAs()`), or give rows without one a tenant with
  `wire-module-media:assign-tenant` (by the records using each file, then `--tenant=`; a file used across tenants
  is reported, never assigned; `--dry-run` prints the plan). Outside every tenant zone a scoped library renders a
  "belongs to a tenant" notice (`media-no-tenant`, `media-field-no-tenant`) and refuses uploads with a validation
  error before storing anything — place it in a tenant zone or set `WIRE_MEDIA_TENANCY=false`.
- **Media copies work on any disk, S3 included**: originals are read through the disk's stream, resized in a temp file
  and written back with `image/webp` and the original's visibility (`thumbnails.visibility` overrides). Never call
  `Storage::path()` on a media disk. Width srcsets are opt-in: `thumbnails.responsive.widths` (`WIRE_MEDIA_WIDTHS`) /
  `.conversions` (per size), capped to the original — never upscaled — then `php artisan migrate` and
  `wire-module-media:thumbnails --widths`. Render `$media->widthSrcset(?size)` with a `sizes` (`->srcset()` /
  `->sizes()` on `ImageEntry`/`ImageColumn`, `sizes=` on @verbatim`<x-wire::file-thumb>`@endverbatim, default `wire-core.images.sizes`);
  `srcset($size)` stays `1x`/`2x`. `wire-module-media.urls.temporary` signs disk URLs only for the current tenant's
  file past the policy, else the route. The backfill is retry-safe (`--force` regenerates, `--queue` dispatches).
- **Media: draw a file with `$media->picture(?size)`** (`->sizes()`, `->class()`, `->alt()`, `->eager()`): an AVIF
  `<source>` where AVIF twins exist, then the WebP `<img>` with dimensions, placeholder and the focal point as
  `object-position`. AVIF is opt-in (`wire-module-media.thumbnails.avif`, `WIRE_MEDIA_AVIF`, default false: slow to
  encode); an encoder without it (GD lacking libavif, a thumbnailer not implementing `EncodesAvif`) skips it and logs
  one warning per process. A size may be a box (`'card' => ['width' => 800, 'height' => 450]`), cut around the focal
  point (`focal_x`/`focal_y`, 0–1, `$media->setFocalPoint(new FocalPoint($x, $y))` remakes only the boxes). Both need
  `php artisan migrate` (`update_wire_media_table_add_focal_point_and_avif`), then `wire-module-media:thumbnails`.
- **`HasMedia` on a ULID/UUID-keyed model needs the opt-in migration**: `wire_mediables.mediable_id` is a big
  integer until `php artisan vendor:publish --tag="wire-module-media::string-morph-keys"` and `migrate` widen it to
  `string(36)` (indexes and existing integer links kept). Never change the column by hand or swap `allMedia()` for a
  plain `morphToMany()` — `allMedia()` binds keys as strings and casts the owner key in `whereHas()`, which
  PostgreSQL needs against the string column.
- **Fortify owns the security, `wire-module-auth` owns the screens.** Anything Fortify has an answer for
  stays Fortify's. One-time codes are the only authentication this stack owns: four switches under
  `wire-module-auth.codes`, all off by default, each routed by the `auth-codes` group only while on.
- **An auth screen changes through its seams, never by forking the module or working around it.**
  Fields: `AuthForms::extend(AuthForm::Login, fn (array $fields) => …)` in the application's provider
  (it boots last and wins). The identity field is named after `fortify.username`, so an application
  that signs in by username or staff number extends the screens that post to Fortify's `email` —
  `ForgotPassword`, `ResetPassword`, `Register` — and tells `Fortify::createUsersUsing()` about every
  field it adds. The frame is `wire-module-auth.layout`. A Fortify response is rebound through its
  contract (e.g. `EmailVerificationNotificationSentResponse`; the frame prints `session('status')` as
  text). One screen's markup: `Fortify::loginView(…)` inside @verbatim`<x-wire-module-auth::screen>`@endverbatim; all of
  them back with `'views' => false`. `search-wire-docs` "Customizing The Screens" has the details —
  read it before calling any of this a package bug.
- **Two-factor and teams in the users module are `auto` switches that look for the thing itself** — Fortify
  for 2FA, the permission package for teams — and stay off when it is absent. Do not force them on with a
  config flag the feature cannot honour.
- These are the packages whose views are **published for a consumer to open and edit**, so they use the
  `<x-wire::*>` Blade tags on purpose; they render once per page, not per row. That is the opposite of the
  rule for the render engine (`wire-core`/`forms`/`table`/`panels`/`sortable`), which must not depend on
  Blade components.
- **Writing your own module?** `packages/module-users` is the reference. Declare it like any other module;
  a package ships one by registering it from its provider instead of from the application's config.
- **`php artisan wire:user` makes an account; the installer's step makes only the first; `wire:assign-role
  <email> --role=… [--team=…]` gives roles to one that exists.** All three go
  through `WireModuleUsers\Support\Accounts` — the model (`wire-module-users.model`), the column
  names (`.fields`) and the roles are the *application's*, so never hard-code `users`, `name` or
  `email` in new code. `Accounts::superAdminRole()` is the name the permission gate checks; inventing
  one makes an administrator the gate does not recognise. An address or password taken from a person or
  an option goes through `Accounts::emailProblem()` / `passwordProblem()` first — the rules the user
  screens hold them to.
- **A setup step that publishes migrations publishes them through `Foundation\Setup\RedundantMigrations::around()`**,
  and one that writes an answer into a file asks it through `Foundation\Setup\Answers`. A published
  migration whose tables already exist, or a quote written into PHP source, is an application that
  no longer migrates or no longer boots.
- **With tenancy, a team is a project of one company**: make the team model `BelongsToTenant`, and
  the switcher lists the current company's projects only, the current team is kept per company
  (`wire.team.{tenant}`), and `Teams::followTenant()` re-points the permission registrar on `TenantEntered` —
  `SetCurrentTeam` runs before a tenant zone enters the company. Never keep a second "current team" beside it.
- **The super-admin is never a role among others.** It can do everything, in every team, so it is given
  only through `Accounts::makeSuperAdmin()` — a *global* assignment (`assignGlobalRole()`), which is all
  the permission gate honours with teams on — from `--super-admin` or the installer's confirmation.
  `Accounts::assign()` refuses it, `Roles::options()` never lists it, and a user form save keeps it
  rather than stripping it. Ask `$user->hasGlobalRole(Roles::superAdmin())`, never `hasRole()`.
- **With teams, a screen over people is scoped to the current team** through `Teams::scopeMembers()` —
  on the query (`modifyQueryUsing`), never a filter, so row actions resolve records through the same
  scope — and a record page finds its record the same way (`WirePanels\Resources\Concerns\ResolvesScopedRecord`,
  404 outside). That trait lives in `wire-panels`, not in this module: a scoped list without a scoped
  page is a URL that reaches past it, which is every resource's question and not only this one's.
  Whether somebody works across every team is `Teams::seesEveryTeam($ability)`: a super-admin, or the
  ability held through a *global* role (`hasGlobalPermission()`), never the same ability from a team role.
  Roles follow the same line through `Teams::scopeRoles()` (global roles + the current team's), a new
  role gets its team from `Teams::placeNewRole()`, and whether a role may be edited or deleted is
  `Roles::mayChange()` — never the super-admin role, the admin role (`wire-module-users.admin_role`)
  only for a super-admin.
- **Administrators are roles, not flags.** `team-admin` (given inside a team) and `admin` (given with
  `wire:assign-role --role=admin --global`) are made on first assignment with `Permissions::abilities()`
  — exact ability names, never `users.*`, which the permission layer reads as a name when granted.
  Resolve a role by name through `Accounts` (global or the team's own), never a bare `firstOrCreate`.
- **Whose account may be touched: `Support\AccountGuard`.** `mayEdit()` (never a super-admin's, unless
  you are one), `mayDelete()` (never the last super-admin; not a team's manager), `mayRemoveFromTeam()`,
  `mayChangeCredentials()` (your own always; not a team's manager for anyone else; nobody's while
  impersonating). A new action on an account asks it; taking a role away is `wire:revoke-role`,
  which refuses the last super-admin without `--force`.
- **Signing in as somebody else: `Support\Impersonation`** (`wire-module-users.impersonation`, off by
  default, ability `users.impersonate`). `mayImpersonate()` refuses yourself, a super-admin unless you are
  one, a member outside a team manager's team, an account holding a permission the impersonator lacks (asked of
  the gate, so wildcards count), and any chain; a user model's `canBeImpersonated($actor): bool` has the last word
  (service accounts, consent). `start()` re-checks and answers 403;
  `stop()` returns. Events `ImpersonationStarted` / `ImpersonationStopped`. The way back is a topbar view
  (`PageChrome::TOPBAR`), registered only when on.
- **Notifications `scope => 'all'`** needs `wire-module-notifications.permission`; without it, or for a
  viewer who lacks it, `NotificationResource::seesEveryone()` is false and the screen is their own inbox.
- **Nobody hands out more than they hold: `Support\RoleGrants`.** Any screen or action that writes a
  role's permissions or an account's roles offers `RoleGrants::mayGrantPermission()` /
  `mayGrantRole()` and writes `clampPermissions()` / `clampRoles()`, so what the actor may not change stays
  as it was. A pick the form never offered fails validation (the choice fields check every item), so a forged
  request writes nothing. Never a local "is this allowed" beside it.
- **State the server decided is `#[Locked]`** on module screens — the settings `$group`, the notifications
  `$perPage`, the team switcher's `$current`, the media detail/rename keys. A screen of your own over the same
  data keeps a key the browser carries locked too, and moves it only from a method that asked first.
