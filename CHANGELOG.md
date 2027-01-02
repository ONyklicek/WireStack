# Changelog

All notable changes to the Wire ecosystem will be documented in this file.

## [Unreleased]

## [2.13.7]

### Security

- **A record key can no longer run as a script.** A row's key was written into its click and poll handlers between
  quotes, escaped for HTML only, which the browser undoes before the expression runs. With keys that are somebody else's
  text, such as file names in an array or collection source, a crafted key ran in the browser of whoever pressed the
  button. Row and sub-row actions, sub-row toggles, `ButtonColumn` and row-level `PollColumn` encode it now, as the
  row selection already did, and a lazy row menu reads the encoded key back. Tables keyed by integers, UUIDs or ULIDs were not affected.

## [2.13.6]

### Fixed

- **A tall dialog could not be scrolled on a phone.** The panel carried `inline-block` and the bottom sheet's `flex` at
  once, and Tailwind 4 puts `inline-block` later in the stylesheet. The body never became the scrolling part, so a form
  taller than the screen was cut off at the footer and its last fields were out of reach. The panel has one display now.
- **A long confirmation is scrollable on a phone too**, with its buttons in sight. Before, nothing in it scrolled and
  the buttons could end up below the screen.

## [2.13.5]

### Fixed

- **A row of tabs scrolled down by one pixel, and drew a scrollbar for it.** Every tab hung 1 px below its row
  (`-mb-px`), and a row that scrolls sideways scrolls both ways: where scrollbars are not an overlay (Windows, Linux,
  a Mac with a mouse), a record's pages, a list's tabs, a cluster's navigation and a schema's `Tabs` had a bar down
  the side even when every tab fit. Nothing hangs below the row now. A row with more tabs than fit shows the same thin
  scrollbar as a wide table (`wire-scroller`) instead of the browser's own.

## [2.13.4]

### Fixed

- **A `class` in `extraAttributes()` or `extraInputAttributes()` was lost, or took the element's styling with it.**
  It was written as a second `class` attribute beside the element's own, and a browser keeps only the first. On a
  form field's input that was the author's, so `TextInput::make('sku')->extraInputAttributes(['class' => 'font-mono'])`
  drew an input with no border, padding, focus ring or error state. Everywhere else (the field wrapper, infolist
  entries, `Alert`, stat cards, progress rows, action buttons and links, table cells and headers, `ButtonColumn`)
  the author's class was dropped. The class is now merged into the element's own on every one of them, as a string
  or as a list in `@class` form (`['ring-2', 'ring-amber-400' => $flagged]`). Custom views get the same through
  `@wireExtraAttributes($component, 'own classes')` and `$field->getExtraInputAttributesHtml('own classes')`.
  A table column's raw string `extraAttributes('…')` is still written as it stands.
- **`extraAttributes()` on a widget, and on a bar chart's `ChartItem`, did nothing.** No widget view drew either.
  They now land on the widget's card (stats overview, list, progress, chart, bar chart, custom and table widgets)
  and on each bar of a bar chart, in all three layouts.
- **Extra attributes are written the same way on every surface.** `true` writes the attribute bare (`download`),
  `false` and `null` leave it out, an array value is written as JSON, and a name that is not a plain attribute name
  is dropped. Before, `extraAttributes()` wrote `true` as `="1"` and `false` as an empty value, and the widget items
  and action buttons each had their own loop. Alpine's `@click` shorthand is now accepted as a name.

### Documentation

- `extraInputAttributes()` is documented: which element each of the two setters reaches, which fields offer the
  input one, how values and classes are written, and how a custom field supports it.

## [2.13.3]

### Fixed

- **`hiddenLabel()` left the heading on fields that draw their own.** Repeater (cards and `table()`), Builder,
  Checkbox, Placeholder and ViewField asked only whether a label existed, and every field has one, humanised
  from its name when none is given: `Repeater::make('domains')->hiddenLabel()` still printed "Domains". They now
  follow the same rule as every other field. A hidden label still names the control for a screen reader: the
  repeater and builder become a named group and the checkbox carries an `aria-label`. The panel's editable
  `CheckboxEntry` had the same fault and is fixed too.

## [2.13.2]

### Added

- **`Block::addable(false)`** keeps a block out of a Builder's add picker. Its stored items still render,
  validate and stay editable; the server refuses `addBuilderItem()` for it too, so a request that names it adds
  nothing. For content that arrives some other way, such as a block the application locks. A builder whose
  blocks are all unaddable shows no add button; `Builder::getAddableBlocks()` lists the ones offered.
  Duplicating an existing item is still the builder's `cloneable()`.

### Fixed

- **Compact density drew outline icons blurred in Chrome.** The density rule floored every icon at 16px but let
  `--spacing` shrink the ones meant to be larger: the sidebar's 20px icons came out 16px, where a 1.5 stroke on
  a 24-unit icon is one pixel and Chrome at DPR 1 paints it broken and faded. An icon now keeps its own size
  under compact; the 16px floor stays for smaller ones.
- **`migrate:refresh` failed on SQLite rolling back `update_wire_media_table_add_derived_from`.** Its `down()`
  dropped the foreign key and the column and left the index beside them, and SQLite refused to rebuild the table
  ("error in index wire_media_derived_from_id_index after drop column"). It now drops the key, then the index,
  then the column, an order MySQL accepts too. Every media migration now rolls back and re-applies in the
  test suite.

## [2.13.1]

### Fixed

- **A field inside a Builder's block is reachable from the server again.** Every endpoint that walks into a row
  asked the repeater for "the schema of row N", and a Builder has no such thing without the row's block: it
  answered with nothing. So a searchable `Select` inside a block searched nothing, a field action, a
  `MediaField`, `live()` / `afterStateUpdated` and create/edit option in a block did nothing, and a Builder
  nested in a block rendered its add, duplicate, move and remove buttons and none of them worked. The lookup
  now reads the row's stored `type` and edits the row with that block; a missing or undeclared type reaches no
  field, the way validation treats it. One method answers the question for every caller:
  `Repeater::getItemSchemaFor(int|string $key, mixed $item)`, which `Builder` overrides.
- **A block added to a Builder starts from that block's `->default()`s,** as a repeater row already did. It
  started empty, so a block with a required field that had a default arrived without it.
  `Form::newRepeaterItemState()` takes the block as an optional second argument.

## [2.13.0]

### Added

- **The browser editor learns an application's own TipTap nodes.** `RichContentExtensions::allowNode()` and
  `schemaUsing()` extend the server schema only; a node the server keeps but the editor in the browser does not
  know was dropped by ProseMirror while parsing, and the next save stored the document without it. The editor
  bundle now installs `window.WireTiptapExtensions`: register a factory per name —
  `(window.WireTiptapExtensions ??= []).push(['nexusLink', ({ Node, Mark, Extension, mergeAttributes, config }) => Node.create({…}), { command, isActive }])`,
  safe before or after the bundle, or `register(name, factory, options)` once it is there. The factory gets the
  editor's own `@tiptap/core`, so no second core is bundled.
  - **`TiptapEditor::extensions(array $names, string|array $scripts = [])`** declares the names the editor waits
    for, and optional ES module scripts delivered through `@assets` (modals and `wire:navigate` included). Script
    order does not matter: the editor waits for every declared name before it parses the content.
  - **`extensionButton(string $name, string $title, ?string $icon = null, ?string $label = null)`** adds a toolbar
    button running the extension's registered `command`; **`extensionTimeout(int $milliseconds)`** sets the wait
    (5000).
  - **No silent loss.** A declared name that never registers, a factory that throws, or — under `outputJson()` — a
    stored node or mark type the editor's schema lacks locks the editor: read-only, a notice
    (`data-testid="form-editor-{statePath}-locked"`) naming what is missing, and the field's state is never
    written, so a save keeps the stored value byte for byte.

- **Autosave.** `InteractsWithAutosave` (`NyonCode\WireForms\Concerns`) gives a Livewire host an `autosave()`
  action around its own abstract `performAutosave()`, and `wire-forms::partials.autosave` the controller that calls
  it a moment after typing stops — only when the form's state differs from the last saved one, the comparison
  `wireUnsavedChanges` makes. Validation and the transaction stay the save's own.
  - The answer is a status, never an exception in the page: `['status' => 'saved' | 'invalid' | 'conflict']`
    (`Support\Autosave\AutosaveStatus`). A conflict is the form's `optimisticLock()` meeting a newer version — the
    form's conflict error goes on the form, `autosaveConflicted(StaleModelException $e)` is called, and autosave
    stops. Without the lock an autosave writes last-wins, as the button would.
  - The indicator is `data-testid="form-autosave"` with `data-status` (`idle`, `pending`, `saving`, `saved`,
    `invalid`, `conflict`, `error`); outcomes are dispatched as `wire-autosave:{saved,invalid,conflict,error}`. A
    successful autosave moves an enclosing `wireUnsavedChanges` baseline. An autosave sends no "saved"
    notification.

- **Reset fields on a duplicated row.** `Repeater` and `Builder` take **`cloneResets(array $fields)`** — the listed
  fields go back to their `default()` or null on the copy (dot paths; a Builder's `data` keys) — and
  **`cloneUsing(fn (array $item, int|string $index, ?string $type) => array)`**. A repeater or builder nested in
  the copied item applies its own rules to each of its rows. A hidden `_id` no longer follows a duplicate.
  - **`stableItemKey(?string $field = '_key')`** (opt-in) gives every row a UUID that survives reorders, is
    replaced on a duplicate and keys the rendered row (`wire:key`). It is stored only when a field of the row
    declares it, so stored JSON keeps its shape; errors and state paths stay index-addressed.

- **Record preview.** `<x-wire::record-preview>` (`Foundation\View\RecordPreview`) renders the application's own
  preview URL in a sandboxed iframe — scripts allowed, never `allow-same-origin` by default, `no-referrer`, lazy,
  titled — with a desktop / tablet / mobile width switcher (`Foundation\Enums\PreviewDevice`), a reload button and
  an open-in-new-tab link. It reloads after the host's `save` succeeds (`refreshOn`), not on a failed validation
  and not while typing.
  - **`PreviewAction::make()->previewUrl(fn ($record) => …)`** (core, also a row action) opens it in a read-only
    slide-over and hides itself where the URL is null.
  - **`EditPage` and `ViewPage`** draw a preview section under their content when the page overrides
    `previewUrl(mixed $record)`; `recordPreview()` configures it. New hook names `record-preview*`,
    `panels-record-preview`.

- **Media: AVIF copies (opt-in).** `wire-module-media.thumbnails.avif` (`WIRE_MEDIA_AVIF`, default `false` — AVIF
  encodes several times slower than WebP) gives every copy an AVIF twin, listed in `avif_variants`. Where the
  encoder cannot write AVIF (GD without libavif, a thumbnailer not implementing `Contracts\EncodesAvif`), the WebP
  copies are made as before and one warning is logged per process. The route serves `?variant=tile.avif`.

- **Media: focal point and box sizes.** A thumbnail size may be a box, `'card' => ['width' => 800, 'height' => 450]`:
  the largest rectangle of that ratio, centred on the file's focal point, clamped to the picture, never enlarged.
  The point (`ValueObjects\FocalPoint`, two fractions 0–1) is set in the library's details panel and in the picker
  (a click, the arrow keys or two numbers), or with `$media->setFocalPoint()`, which remakes only the boxes;
  `objectPosition()` gives it as CSS and picked files carry `focal` and `objectPosition`. Custom thumbnailers may
  implement `Contracts\CropsThumbnails`.
  - **`$media->picture(?string $size)`** renders a `<picture>`: an AVIF `<source>` where AVIF copies exist, then the
    WebP `<img>` with width, height, placeholder colour and the focal point as `object-position`
    (`Support\MediaPicture`, view `wire-module-media::picture`). New hook names `media-picture`, `media-focal-*`.
  - **Migration**: `update_wire_media_table_add_focal_point_and_avif` adds nullable `focal_x`, `focal_y` and
    `avif_variants`. Run `php artisan migrate`; then `wire-module-media:thumbnails` fills in AVIF, and
    `--size=<name>` a new box size.

## [2.12.0]

### Added

- **The media library is tenant-owned under tenancy.** With `wire-core.tenancy` on, one company could list,
  open, rename, move, delete, pick, attach and download another company's files — the library, the picker,
  `MediaField`, `HasMedia`, the upload de-duplication (which handed back the other company's row for the same
  bytes) and the `/wire-media/{id}` route all read `wire_media` unscoped, and two companies could not both have a
  folder of the same name. `Media` and `MediaFolder` now use core's `BelongsToTenant`: every query answers for the
  current tenant and a new file or folder is attributed to it. The file route stays where it was, outside the
  tenant zone: it finds the file in its own company and streams it (original, download or thumbnail) only to a
  member of that company (`HasTenants::canAccessTenant()`), and answers 404 to anybody else. `attachMedia()` and
  `syncMedia()` skip a key the current tenant cannot see. A queued thumbnail runs in the upload's company, and
  `wire-module-media:thumbnails` / `:usage` run once per company, or for those named with `--tenant=`; `:usage`
  scans only the company's own records (through `BelongsToTenant`, else the model's tenant column) and refuses a
  model with neither.
  - **Migration**: `update_wire_media_tables_add_tenant` adds a nullable, indexed tenant column (named by
    `wire-core.tenancy.column`, typed after the tenant model's key) to `wire_media` and `wire_media_folders`, and
    makes a folder path unique per tenant. Publish it (`vendor:publish --tag=wire-module-media-migrations`) and
    migrate; files already in the library have no tenant
    and stay hidden from every company until assigned one: run `php artisan wire-module-media:assign-tenant`
    (`--dry-run` first to see the plan).
  - **`wire-module-media:assign-tenant`** gives those rows a tenant. A file goes to the tenant of the records it is
    attached to (`wire_mediables`, each owner's tenant column) when they all belong to one; `--tenant=<key>` takes
    the rest, or every row in a library nothing is attached in. A file used by records of several tenants is never
    assigned: it is listed with the tenants using it and what to do (a copy per tenant, or decide by hand). A folder
    gets the tenant every file in its subtree has; an empty one follows its parent. Folders spanning tenants, under
    another tenant's folder, or at a path the tenant already has (the per-tenant unique index) are reported, not
    written. Idempotent, chunked, one transaction per chunk, leaves `updated_at` alone; refuses to run while tenancy
    is off or the library is shared.
  - **Outside a tenant zone** a scoped library said nothing and uploads failed with a 500 (`TenancyException` from
    the attribution). The library screen, the picker and `MediaField` now show a translated notice — the library
    belongs to a tenant, there is none on this page; open it in a tenant zone or set `WIRE_MEDIA_TENANCY=false` —
    and an upload there (drop zone, picker, create page) is refused as a validation error
    (`messages.no_tenant_upload`, under `file`, or the create page's field) before anything is stored. New hook names `media-no-tenant`,
    `media-field-no-tenant`; `MediaField::isMissingTenant()`. The file route is unchanged (404).
  - **Switch**: `wire-module-media.tenancy` (`WIRE_MEDIA_TENANCY`) — `auto` (default) scopes once the column is
    migrated, `true` always, `false` keeps one library shared by every tenant. Read only while tenancy is on: an
    application without tenancy reads no column, asks the schema nothing and behaves exactly as before.

- **Media thumbnails on S3 and every other disk.** Scaled copies used to be made only on a local disk:
  `MakeThumbnail` asked `Storage::path()` for the original and gave up when there was no file behind it, so a
  library on S3 had no thumbnails, no checksum and no stored dimensions at all. The original is now read through
  the disk's stream into a temporary file, resized there, and every copy is written back through the disk with
  `image/webp` as its content type and the original's visibility (`wire-module-media.thumbnails.visibility`,
  `WIRE_MEDIA_THUMBNAIL_VISIBILITY`, overrides). An upload is hashed and measured from its own temporary file, so
  duplicate detection and the stored dimensions work on S3 too; a file the create page stored is read back
  through the stream once. A local disk is still read in place.
  - **Failure stays a convenience, and becomes retryable.** A disk that fails while the copies are written is
    reported and the upload goes through as before. `MakeThumbnail::orFail()` throws instead; the
    `GenerateThumbnail` job uses it and releases itself on a worker (3 attempts, 30 s apart) before giving up.
  - **`wire-module-media:thumbnails` is safe to re-run**: copies are written first and the row last, a file that
    has everything is not read at all, files whose disk failed are counted and the command exits non-zero so the
    next run finishes them. New `--widths` fills in only the widths; new `--queue` dispatches one job per file, in
    its own tenant.

- **Width srcsets for media** (opt-in). `wire-module-media.thumbnails.responsive.widths` (`WIRE_MEDIA_WIDTHS`,
  comma-separated) makes a copy of every image at each width, and `.conversions` gives one named size its own
  list. A width wider than the original is capped to the original's — nothing is enlarged — and portrait pictures
  are scaled by their width, so a `640w` descriptor is a 640-pixel copy. `$media->widthSrcset(?string $size)`
  answers `… 320w, … 640w, …` (null until widths exist); `srcset($size)` stays the `1x`/`2x` one. The file's
  page offers its preview's widths at `sizes="240px"`. The route serves one width as `?variant=640w`.
  - **Migration**: `update_wire_media_table_add_responsive_variants` adds the nullable `responsive_variants` JSON
    column. Run `php artisan migrate` before configuring widths, then `wire-module-media:thumbnails --widths`.
    Nothing is written to the column while no width is configured.

- **`srcset` and `sizes` on every image surface.** `ImageEntry` and `ImageColumn` take `->srcset(string|Closure)`
  — a closure is asked per image with its `$state` and `$record` — and `->sizes(string|Closure)`;
  `<x-wire::file-thumb>` takes `sizes=`. `sizes` is rendered only beside width candidates, and defaults to the
  new `wire-core.images.sizes` (`WIRE_IMAGE_SIZES`, `100vw`). One owner decides it:
  `Foundation\Support\Srcset`. Without a srcset every surface renders exactly as before. `ImageEntry::getImageSources()`
  returns each image's `url`, `srcset` and `sizes`; the image column's view also receives `images`, and `urls`
  stays for a published copy of it.

- **Signed addresses for private media** (opt-in). With `wire-module-media.urls.temporary`
  (`WIRE_MEDIA_TEMPORARY_URLS`) on, `url()`, `previewUrl()` and `widthSrcset()` answer a disk that can sign one
  (S3, a serving local disk) with a temporary URL instead of the streaming route — only for a file of the current
  tenant that the Media policy lets the user `view`; anything else still gets the route. The expiry is rounded to
  a window of `urls.expiry` minutes (default 60), so an address stays the same long enough to be cached; on S3 it
  carries `ResponseCacheControl`. `MediaTenancy::owns()` answers whether a file is the current tenant's.

- **A package's model can switch its tenant scope off** (`Core\Tenancy\Contracts\TogglesTenantScope`).
  `BelongsToTenant` asks `Tenancy::scopes($model)`, which is tenancy on and the model not answering
  `isTenantScoped() === false`; the read scope and the attribution on create follow it together.

- **`Foundation\Support\AutoSwitch`** — the `true` / `false` / `'auto'` reading the users module had, moved to
  wire-core so the media switch reads `1`, `on` and `yes` the same way. `WireModuleUsers\Support\AutoSwitch`
  delegates to it.

- **Media on records keyed by a ULID or a UUID, opt-in.** `wire_mediables.mediable_id` is a big integer, so a
  model using `HasUlids` or `HasUuids` could not attach a file. `vendor:publish --tag="wire-module-media::string-morph-keys"`
  and `migrate` widen it to `string(36)`, keeping its indexes and every link already written; nothing changes
  for an application that does not run it, and rolling back refuses while a non-numeric key is linked.
  `HasMedia::allMedia()` now binds the record's key as a string and, once the column holds strings, casts the
  owner's key in the `whereHas()` join, so integer-keyed models keep working on both columns on MySQL, MariaDB,
  PostgreSQL and SQLite.

- **`->transaction()` on every action.** The before hooks, the callback and the after hooks run in one database
  transaction, on the connection given, else the acted-on record's, else the default one — the synchronous
  path and a queued action on its worker alike (`Core\Actions\Stages\TransactionStage`, outermost of the
  pipeline's default stages). Off by default: a transaction cannot take back a captured payment or a sent mail,
  and a long bulk set held in one transaction holds its row locks for as long as it runs.

- **`ActionFailed` event**, carrying the exception, when an action's callback or a hook around it throws.

- **`wire-core.actions.queue.timeout` / `.chunk` / `.max_keys`** (900 s / 500 / 10 000): how long a queued
  action may run on the worker, how many keys it reads per query, and how many keys a queued bulk selection may
  carry — a larger one is refused with the count and the limit before its keys are listed, so neither the
  request nor the queue payload grows with the selection (10 000 keys stay well under SQS's 256 kB).

- **`Table::exportable(bool|Closure)`**: lets a table without an `ExportAction` answer `exportTable()` — for
  export buttons of your own.

- **The `exports` route group** (`ExportRoutes`): a one-use, user-bound link a browser downloads an export from,
  streamed. Placed automatically while `wire-table.export.route.automatic` is on (prefix `wire-exports`);
  `Route::wire('exports')` places it yourself.

- **`wire-table.export.max_rows`** (10 000, `WIRE_TABLE_EXPORT_MAX_ROWS`; `null` lifts it): the most rows one
  download writes.

- **`AttributeRule`, `RichContentExtensions` and `TiptapEditor::schemaUsing()`** — the extension point for
  custom rich-text nodes and marks described above. `HtmlPolicy::allowElement()` accepts a rule per
  attribute (`['data-document-id' => '/^[0-9A-Z]{26}$/']`) next to a bare name, and `allowElements()` takes
  several elements at once; `TiptapSchema` gains `allowNode()`, `allowMark()`, `withoutNodes()` and
  `withoutMarks()`. A rule that cannot work throws `HtmlPolicyException` where it is declared.

### Changed

- **PHP 8.3 is the minimum.** Every package now requires `php ^8.3`; PHP 8.2 leaves security support on
  31 December 2026, and Laravel 13 and Pint already require 8.3. An application on 8.2 stays on the last 2.11
  release until it moves to 8.3. CI tests PHP 8.3 to 8.5. See the upgrade guide, "PHP 8.3 is the floor".

- **A row action's link and an action group compile once per table, not once per row.** An action whose
  `url()` names the record (`/orders/{id}`) made every row a shape of its own, so its button — or its menu
  item — was rendered from Blade once per row; an action group rendered its trigger and panel once per row
  too. The url is now spliced into the compiled markup like the click, and the group's shell is compiled
  once with its items spliced in. The page is byte for byte what it was. On a 500-row page with a link
  button, a menu link and a group per row, a render went from 4,371 Blade views to 1,377 and from 2.7 s to
  2.3 s on the server.

- **With `rowPartials()` on, ticking a row on a table with totals answers with the footer.** On a table with
  summaries the browser sends each selection change to the server, because the footer's scope toggle grows a
  "selection" option and the selection's totals move. The server answered with the whole table: on a
  500-row page of a 60,000-record table with five summed columns that was 2.4 s and 21 MB per tick, and the
  page froze for up to 3.7 s while the browser morphed it. The answer is now the footer alone — both footers
  on a `stackedOnMobile()` table — in 136 ms and 13 kB. A tick, a page select, "every matching row", back to
  the page and deselect all answer this way; a tick that rides in one request with a search, a filter, a
  sort or a page change still renders the table.

- **With `rowPartials()` on, the server answers a cell save with the row, whatever the cell aimed at.** An
  editable cell sits inside the table's data region and aims its writes there, and Livewire renders the
  region a call is aimed at whatever the call decided — so the row-only answer depended on the cell's own
  script taking the region off the call first. The server now declines the region itself once the row is
  queued, and the cell keeps aiming at it: where the row cannot answer (the write took the record off the
  page, or regrouped it) the region is the answer, as on a table without the flag, instead of the whole
  component. On an editable grid with 20 editable cells a row, a text, select, toggle or checkbox save
  answers in 41 kB and 42 ms at 100 rows and 60 ms at 500, against 3.7 MB / 0.25 s and 18 MB / 1.1 s for the
  data region a table without the flag still sends. What a save shows with the flag on is now set out case
  by case in the table docs (Row Partials, "What you trade").

- **With `rowPartials()` on, a row action, a row's modal and a bulk action answer with the rows they acted
  on.** Each answered with the whole table, to move a row or two. Now the answer is those rows, their cards,
  their groups' subtotals and the totals — and the modal, when the action closed one: on a 500-row page of a
  60,000-record table a row's modal submit went from 2.1 s and 21 MB to 251 ms and 52 kB. The
  page is read before the action and after it, and anything else moving — a row created, deleted,
  re-sorted or regrouped, a changed total or page, a filter, the search or a page property the action
  set — keeps the full render, as does a header action, a halt and a table whose filters count their
  options. What each case shows is in the table docs (Row Partials, "With actions").

- **A paginated table with totals reads its row count and its totals in one query.** The paginator's
  `COUNT(*)` and the footer's `SUM`/`AVG`/… batch are passes over the same filtered rows, and ran as two
  statements on every render — three when "every matching row" was selected. They now run as one, and the
  selection takes its count from it: one query less per render, two less for an all-matching selection. A
  filter, a search or a write is never answered from a count or a total read before it, and a query with
  `GROUP BY`, `HAVING`, `DISTINCT` or a `UNION` counts on its own as before. `PagingRequest::withTotal()`
  lets a caller hand a data source a count it already holds.

- **A table without an `ExportAction` refuses `exportTable()` (403).** Every table answered
  `$wire.exportTable('csv')` from the browser console, whether it offered an export or not, at any size. A
  table with hand-wired export buttons adds `->exportable()` — with its condition in the closure — or declares
  an `ExportAction`.

- **`exportTable()` returns `?StreamedResponse`.** With the `exports` route placed it redirects to the
  streamed download and returns `null`; without it the file comes back inside the Livewire answer as before.

- **`RunActionJob` and `RunExportJob` are encrypted in the queue** (`ShouldBeEncrypted`). After rotating
  `APP_KEY`, keep the old key in `APP_PREVIOUS_KEYS` until the queue has drained.

- **The media file route is cacheable by version.** A request carrying the row's current `?v=` is answered
  `private, max-age=31536000, immutable`; anything else keeps `private, max-age=3600`. Every answer has an `ETag`
  and a `Last-Modified`, and a matching `If-None-Match` / `If-Modified-Since` gets a `304` without reading the disk.

- **`MakeThumbnail` answers false for a thumbnailer that reports success and writes nothing.** It used to record a
  copy that did not exist.

### Deprecated

- **`NyonCode\Wire\Install\CommandConsole`** (wire-suite) forwards to `CommandSetupConsole` and keeps its
  constructor; it goes in 3.0.

- **A typed hook listener that returns the wrong thing is reported.** A listener of a typed hook passes its
  payload on by returning it, or leaves it alone by returning nothing; anything else — the query an arrow
  function just narrowed, an array — used to be dropped without a trace. It now throws a
  `HookContractException` naming the listener (`Closure@file:line` or `Class::method`), the hook and the type
  it returned while `wire-core.hooks.strict` is on, and logs a warning with the same description otherwise.
  The payload passes on unchanged either way. The switch defaults to `null`, which follows `app.debug`;
  `WIRE_HOOKS_STRICT=false` keeps a debug environment logging. Returning nothing stays allowed.

- **Hooks can be listed, owned and removed.** `PluginManager::hook()` returns a `HookRegistration` (it
  returned nothing before) whose `remove()` takes the callback out again, and takes an optional `owner:` that
  defaults to the plugin whose `register()` or `boot()` is running. `forgetHooksOf($owner)` removes every
  callback of one owner, which is how a plugin switched off inside an Octane or queue worker stops being
  called. `listeners($hook)` describes a hook's callbacks in dispatch order — priority, scope, owner, request
  scope, dispatcher and the callback's name — and `hookNames()` lists every hook with one.
  `RenderHook::add()` takes `owner:` and returns the registration too.

- **`describe-hooks` in Wire Boost.** The same listing for an agent: every hook something listens to, or one
  hook's listeners, in the order they run — and each hook's error policy.

- **A hook can isolate its listeners.** By default a listener that throws still fails the dispatch, as before.
  A hook declared isolated — `PluginManager::isolate($name)` from the code that dispatches it, or
  `wire-core.hooks.isolate` from the application — reports the exception as a `HookListenerException` naming
  the hook, the listener and its owner (the original as `previous`), drops that listener's result and carries
  on, so one broken badge no longer takes a page down. Render hooks count a view that fails while rendering as
  the listener's failure. Validation, authorization and `abort()` exceptions are answers, not failures, and
  always reach the caller. While `wire-core.hooks.strict` is on (null follows `app.debug`) the original
  exception is rethrown, so a developer still sees it. `PluginManager::errorPolicy($name)` says which policy a
  hook has; every shipped hook propagates.

- **Slow hook listeners are logged.** Set `wire-core.hooks.slow_listener_ms` (`WIRE_HOOKS_SLOW_LISTENER_MS`)
  and every listener slower than that logs a warning with the hook, the listener, its owner and the time it
  took. Left `null`, nothing is measured.
  hook's listeners, in the order they run.

### Fixed

- **A request that a partial covered and another call did not now renders.** When one request carried a
  call answered with partials and a second call that wrote state of its own, the skip the first call asked
  for stood, and the response held neither the page nor the second call's changes. The skip is taken back
  as soon as a call it does not cover runs.

- **Several cell saves in one request each come back with their own value.** With `rowPartials()` on, a
  request carrying more than one save — five rows committed back to back are sent together — answered
  every row after the first with the value it had before its own write: the page read for the first row was
  reused for the others, so those cells were told the server still held the old value. Each row is now read
  after its own write.

- **A row a save would move under the sort is drawn for the place it stays at.** With `rowPartials()` on, the
  row was drawn for the position the new value sorts it to while it was morphed into the place it stood: on
  a striped table it took another row's stripe, and on a keyboard grid the first row could lose the grid's
  only tab stop until the next full render. The cell now sends the position its row is drawn at, and the
  row is drawn there.

- **Sorting by a `hasOne` that is one of many no longer lists a row twice.** A relation sort LEFT JOINed the
  related table on the foreign key alone, so an order whose `latestPayment()` (`latestOfMany()`) had two
  payments — or any `hasOne` with several rows behind it — came back once per related row, and the
  paginator's total, the footer's sums and an "all matching" selection counted it that many times. A relation
  sort now reads one value per row with a correlated subquery built from the relation (its `where()`s, the
  related model's global scopes, the one-of-many choice).

- **A relation sort no longer joins into the count and the totals.** The sort's join rode into every
  `COUNT` and aggregate over the same query; for a `belongsTo` that was correct but slower. With the sort a
  subquery, `COUNT` and the footer's aggregates run on the base table alone.

- **`defaultSort()` is kept when it names no sortable column.** It was dropped without a word unless it named a
  declared, `sortable()` column, so `defaultSort('created_at', 'desc')` on a list that shows no date column
  listed the rows in the database's order. The developer's default now orders by a declared column that is not
  sortable and by an attribute (or relation path) the table shows no column for; a name that is no attribute
  fails in SQL instead of being ignored. The user's sort is still held to the header.

- **A date filter can use an index.** `DateFilter` compared through `whereDate` / `whereYear` + `whereMonth`,
  which wrap the column in a function, so every filtered listing read the whole table. A day is now
  `column >= day AND column < next day` (a month: its first day to the next month's) — the same rows on a date,
  a datetime and an ISO-string column, the timezone handling unchanged, a value that is not a calendar day still
  left to `whereDate`.

- **Clicking into a numeric inline cell no longer edits it.** A `TextInputColumn::numeric()` / `decimal()` cell
  is a few dozen pixels wide in a grid, and the browser's stepper covered most of it: the click that only meant
  to focus the cell stepped the value (7 → 6, 1200 → 1199.99) and the blur saved it — one needless
  `updateTableCell` and a changed record per numeric cell clicked. Number cells are drawn without the stepper
  (`wt-input-number`), and a focused one lets go of the focus under the mouse wheel instead of stepping.

- **An export no longer travels inside the Livewire answer with the table rendered again.** A file came back
  base64-encoded beside a full re-render — 35–52 MB and ~20 s for one export of a large table. The call now
  renders nothing, streams from the `exports` route, and past `wire-table.export.max_rows` is queued (the user
  is told) or, from a host a worker cannot rebuild, refused with the count and the limit — a 100 000-row
  download used to be cut off mid-row after a `200` once PHP's time limit hit.

- **A queued export is tried once, bounded, and says when it fails.** `RunExportJob` had no `$tries`, timeout or
  `failed()`, so a failing export retried silently and the user waited for a file that never came. It now asks
  again on the worker whether the user may export, and its notices are stored for the bell when the configured
  driver would hand them to no page.

- **Queued bulk and header actions run.** The worker looked the name up among the row actions only, so a
  `->queue()` bulk or header action told the user it was running and then failed on the worker as "no longer
  declared". The job now carries the action's kind (`RunActionJob::$actionType`;
  `resolveActionByName($name, $kind)`). Around it:
  - a queued bulk selection travels as keys listed in one query (`freezeSelectedRecordKeys()`), frozen when the
    user confirmed, without loading a model in the request and without the in-request `bulkMaxRecords()` cap;
    a row that joins an "all matching" filter afterwards is not acted on;
  - the worker reads the keys back a chunk at a time through the table's query (`lazyRecordsByKey()`), handing
    the callback a `LazyCollection` unless its `$records` is typed for a collection; a bulk action of one
    record gets `$records`, not `$record`;
  - the action is asked again on the worker, as the initiator — a row action against the record as it is now
    (row lock, `disabled()`, `visible()`, `authorize()`), a bulk or header action against its own rules — and a
    refused run is reported instead of acted through;
  - the host is rebuilt with an allowlist of its public properties — those named like a `mount()` parameter
    and those marked `#[QueuedState]` (`QueuedHostState`: scalars, enums, models as identifiers) — so a table
    whose query depends on `mount()` acts on the same rows, and nothing else (a token, a draft form) reaches
    the queue; `RunActionJob` is `ShouldBeEncrypted` (rotate `APP_KEY` with `APP_PREVIOUS_KEYS`);
  - the job is tried once, has a `$timeout`, and `failed()` tells the user who started it;
  - notices sent from the worker are stored for the bell (`NotificationManager::sendFromQueue()`) when the
    notifications table exists and the configured driver would hand them to a page nobody is rendering.

- **`bulkMaxRecords(null)` no longer loads the selection for a callback that walks it itself.** A bulk action
  whose callback and hooks do not name `$records` is handed a `LazyCollection` over the selection's keys.

- **An action that throws no longer reaches the user as an error page.** Nothing caught it: a bulk callback
  that died at record 2 of 3 gave Livewire's error modal, never fired `ActionExecuted`, and never showed the
  configured `failureNotification()`. The host now reports the exception to the application's handler, sends
  the failure notification (or a generic one naming the action), refreshes the table, and fires `ActionFailed`
  and then `ActionExecuted` with `success: false`. A `ValidationException`, an `AuthorizationException`, an
  `abort()` and an `HttpResponseException` still go through untouched; a host overrides
  `shouldRethrowActionException()` to let every exception through.

- **Trees in wire-sortable: menus and page trees, rearranged by drag or keyboard.** `Tree` declares the records,
  the parent column (`parent_id`) and the order column; `WithTree`, composed into a `Page` or any Livewire
  component, draws them (`wire-sortable::tree.content` / `tree.tree`) and answers a move. A node is dragged up
  and down among its siblings and sideways into or out of a level; the tree is one tab stop with the ARIA tree
  keys (arrows move the focus, Left/Right close and open) and Shift+arrows move the focused node. Every move is
  checked on the server in one transaction with the tree row-locked — the node and parent must be in the tree's
  `query()`, a move over a parent the browser no longer shows is refused as stale, a move into the node's own
  branch is refused, and `maxDepth()` counts the branch the node carries — then both sibling lists are numbered
  `1..n` again. A refused move writes nothing and says why in the tree's status line. Gate it with
  `reorderable(bool|Closure)` and `canMoveTreeNode()`, react in `treeNodeMoved()`. Closed nodes' children are not
  rendered (`expandedDepth()`), which keeps a large tree cheap. The write is an adjacency list by default and a
  `MovesTreeNodes` contract (`moveUsing()`), so a nested set such as kalnoy/nestedset can take it over.

- **`OrderWriter::writeSiblings()`**: a moved record's siblings in one statement, or one `save()` apiece when the
  model is observed — the rule a board already followed, now shared by the board and the tree.

- **`WireCore\Foundation\Setup\CommandSetupConsole` — the setup console over an Artisan command, in
  `wire-core`.** `SetupConsole` lived in core, but its only implementation was `wire-suite`'s
  `CommandConsole`, so a package or application that runs setup steps from its own command without
  requiring `wire-suite` had to write its own adapter — and miss what this one knows: unattended, every
  question returns its default without drawing anything, and before each question Laravel Prompts is
  pointed back at this command's output and at a person, which an earlier `Artisan::call()` leaves pointing
  elsewhere. `new CommandSetupConsole($this, $this->input->isInteractive())`; `wire:install` uses it now.

- **`wire-boost:install --path=` and `wire-boost:update --path=`, and the right directory in a package.**
  Both commands wrote to `base_path()`, which under Testbench is the skeleton in
  `vendor/orchestra/testbench-core/laravel`: a package's `CLAUDE.md`, skills and `.mcp.json` landed in
  `vendor/`, out of every agent's sight and deleted by the next `composer update`. The root is now decided
  in one place (`Install\ProjectRootResolver`): `--path` (relative to the working directory, refused when it
  is not a directory), then the working directory when it holds a `testbench.yaml` (or `.dist`) and is not
  the base path, then the base path — an application is unchanged. The command prints where it writes. In a
  package the MCP entry starts the server with `php vendor/bin/testbench wire-boost:mcp`, and `.ai/guidelines`
  and `.ai/skills` are read from the package.

- **A relationship repeater no longer brings back rows someone else deleted, nor drops rows someone else
  added.** The save matched the submitted rows against the relation as it was at save time: a submitted key
  that no longer existed was created again under a new id, and every row the submission did not list was
  deleted — including rows another user added after the form opened. A form filled from its record now
  remembers each repeater's row keys (`_relationshipBaseline` in the form state). A submitted key the
  relation no longer has aborts the save with `StaleModelException` (new `relation` property; a forged or
  foreign key is refused the same way instead of being turned into a new row), and only rows the form was
  filled with are removed — for a `BelongsToMany` too. With `optimisticLock()` each row's version is kept as
  well, and a row edited elsewhere since is refused rather than overwritten. The rows are read once, under
  `lockForUpdate()`, instead of once per row. After a save the form holds the keys of the rows it created,
  so saving again on an edit page no longer re-creates them. A form filled before `->model()` keeps the old
  behaviour (the submitted list is the whole relation).

- **A locked form saves twice from the same page.** `optimisticLock()` captured its baseline once, at fill,
  and never moved it: a panel edit page stays on its record after saving, so the second save compared with
  the version from before the first and reported the user's own save as a conflict. The lock column is read
  back after every successful save.

- **An optimistic-lock conflict is a form error, not a server error.** `StaleModelException` was never
  caught, so a conflict ended in Livewire's error modal behind the conflict notification. A component using
  `WithForms` now turns it into a validation error on the form's state path (`data` on a panel page) and
  keeps what the user typed; a host that catches the exception itself is unaffected. New
  `Form::getStatePath()`.

- **An inline relation cell no longer overwrites a related row edited elsewhere.** A cell such as
  `customer.name` on an orders table writes the customer, but only the order's version was checked and the
  customer row was neither locked nor versioned, so a rename made on the customer's page or from another
  order's row was overwritten silently. The cell now carries the related row's version beside the record's
  (`{record}~{relation}={related}`, new `Support\CellVersion`), and the commit locks the related row
  `FOR UPDATE` and refuses a stale edit as a conflict. `CellValueWriter::relatedRow()` names the row a column
  writes.

- **A field in a repeater row is validated against its own row.** A repeater's child rules were taken once
  from the field template and mounted at `items.*.child`, so a closure reading a sibling —
  `options(fn ($get) …)` on a `Select`, `required(fn ($get) …)`, `visible(fn ($get) …)` — ran against no row:
  a valid option failed, or one row was checked against another's list, and a field hidden in a row was still
  required there. Each row now gets its own rules at its own path, built on the row's copy of the field
  (`Repeater::getRowValidationRules()`, `Validation\RepeaterRowRules`). A form without a Livewire component,
  and a `Builder`, keep the wildcard rules (`Repeater::getTemplateValidationRules()`). Rows under a key that is
  not a plain path segment (`a.b`, `*`) are refused with an error on the repeater.

- **A repeater row no longer writes what the user could not edit in it.** The save dropped a hidden or
  disabled field of the form, but took every child of every row from the browser — a child hidden in its row,
  a nested repeater hidden in its row, a disabled child of a relationship row. Each row is now cleaned by the
  same rule, decided by that row's siblings (`StateDehydrator::withoutUnwritableRows()`): a hidden child, and one
  marked `dehydrated(false)`, is not written (in a JSON repeater it is left out of the row; in a `Builder` row,
  out of its `data`, decided on the row's block — `Builder::getBlockRowSchema()` — which also keeps only the
  keys that block declares, and no data at all for a row whose type names no block), and a disabled or read-only child of a relationship row
  keeps the child record's column, or gets its `->default()` on a new row. Whether a relationship row is new
  is read by one helper everywhere (`RelationshipBaseline::rowKey()`): an int or non-blank string is a key,
  `null` / `''` a new row, and any other value (`false`, an array, `' '`) is refused.

- **One write policy for form data: the declared fields are the allow-list.** A form save writes each
  validated field with `setAttribute()` and never consults `$fillable` / `$guarded`, while `BulkEditAction`
  and the panel `ManagePage` modals went through `fill()` / `create()` / `update()` — so the same declared
  field was written on an edit page, silently dropped by a bulk edit when guarded, and on a model without
  `$fillable` threw `MassAssignmentException` from `ManagePage`. `ManagePage` now writes exactly the form's
  writable fields (`forceCreate()` / `forceFill()` over `writableData()`), as a form page does. `BulkEditAction`
  writes a listed field only where a form save would (`StateDehydrator::writesBrowserValue()`): a hidden,
  disabled, read-only or `dehydrated(false)` field is no longer written through a forged switch, and a field's
  own `visible()` is kept next to its switch (`HasVisibility::andVisible()`) instead of being replaced — and
  decided on the modal's copy of the field, so `visible(fn ($get) …)` reads the modal's values. It still
  honours the model's guard, but loudly: a record that refuses a changed attribute is skipped and counted
  instead of being reported as updated. A field declared in a `ManagePage` form is now written even where the
  model guards it.

- **A builder keeps its items' data through a save.** A builder item's `type` carried no validation rule,
  so `validate()` left it out of the validated data, and the save — which keeps nothing of an item whose
  type names no block — wrote every block back empty. The type is now validated: required, and one of the
  declared blocks.

- **A builder or repeater inside a builder block keeps its items through a save.** The block's rules
  stopped at the nested container's own rules, so its items carried none: `validate()` left their `type`
  and fields out of the validated data, and `using()` and the save received the nested items empty. A
  repeater or builder in a block, a builder in a repeater row, and any deeper nesting now have their items
  validated at every level, by one rule collector the repeater and the builder share. An item whose type
  names no declared block fails its `in:` rule at any depth.

- **A builder item is validated by its own block's rules only.** Block field rules were mounted at one
  wildcard path per field name, `<path>.*.data.<field>`, whatever the item's type, and the first block
  declaring a name won. A `required()` `text` on a heading block failed every section item without one,
  and two `Select`s named `style` with different options held every item to the first one's `in:`. Each
  item now gets one rule that the validator resolves against the item itself: its `type`, and the rules
  of the block that type names — in a nested builder too. Error keys are unchanged (`<path>.<index>.data.<field>`),
  so messages still show next to their field. Fields no longer need distinct names across blocks.
  `Builder::getItemValidationRules()` now returns only the `type` rule every item shares; the rules of one
  item are `getItemValidationRulesFor($item)`. `Form::getValidationRules()` returns a `Rule::forEach()`
  at `<path>.*` for a builder in place of the per-field wildcard keys.

- **A field inside a builder block is dehydrated on save.** `Builder` items were written exactly as the
  browser sent them, because the dehydrator asked the builder for a schema it does not have — each item
  picks its block. A block's fields now get the same treatment as a repeater row's: a `TiptapEditor` or
  `RichEditor` is sanitised, a `FileUpload` moves its upload to its disk (and drops a path the browser
  made up), a cleared `Select` or numeric input writes `null`, a `DateTimePicker` applies its storage
  format, and a field's `dehydrateStateUsing()` runs. An item whose type names no declared
  block — unknown, missing or not a string — keeps no data, so naming a type nobody declared is not a way
  past the fields' transforms.

- **A field inside a repeater row or a builder block is hydrated on load.** The form's own load pass treats
  a repeater as a leaf, so a nested field that shapes a stored value before the form shows it — the rich-text
  editors sanitising it — received it exactly as the database held it. Loading now walks repeater rows and
  builder blocks the way saving does, at any depth. A stored item whose block is no longer declared is left
  as stored on load.

- **`Route::wire()` keeps a route group's guard, wherever the group is placed.** The `panel`, `zones`,
  `tenant-entry`, `tenants` and `media` groups start from `auth` in their defaults, but only a
  `wire-core.routes.groups` entry read those. `Route::wire('panel')` (and `wireResources()`, `wireResource()`,
  `wireZoneEntry()`) placed outside a group with `auth` served the create, edit and delete screens, the zone
  and tenant entries, company registration and private media files to guests. A group now declares what it
  must never run without (`Foundation\Routing\Contracts\GuardsRoutes::requiredMiddleware()`), and
  `Route::wire()` puts it on every route the group registers, on both paths and inside any group. The shipped
  groups require `auth`; `media` requires `wire-module-media.route.middleware` without `web`, so `['web']`
  still serves files publicly. What is already on a route is not added again: `auth` runs once, `auth:admin`
  around the call counts as the guard, and so does a middleware group of the application's own that contains
  `auth`. Dropping the guard is explicit: `without_middleware: ['auth']` on the call (a new option of every
  group), `'without_middleware' => ['auth']` on a config entry, `Route::withoutMiddleware('auth')` around the
  call, or under `routes` for one route.
  **Check your routes:** a config entry that lists middleware without `auth` (`'middleware' => ['web']`) now
  gets `auth` added; add `'without_middleware' => ['auth']` if the group is meant to be public. A group of your
  own that implements only `ProvidesRoutes` is unchanged. `Route::wire()` still does not apply a group's prefix
  or domain from `defaults()` — write them in the group around the call.
  **Upgrade note — your own sign-in middleware.** A middleware that signs somebody in on the way to a page
  (auto-login, SSO, impersonation) now meets the group's `auth`, and Laravel sorts `Authenticate` ahead of it:
  the person it would sign in lands on `/login`. Name it in the new `wire-core.routes.authenticate_after`
  (class names or router aliases, default `[]`); it is put in the middleware priority just before the guard,
  after the session. A name that is neither a class nor an alias throws at boot.

- **`Table::authorize()` and the `authorizeCreate|Update|Delete|View()` overrides are enforced.** They were
  documented as the table's policy checks and nothing asked them: an inline edit, a delete or a view went
  through whatever the policy said. The table now asks them on the server wherever it acts on a record. An
  inline edit, its live validation and a fill ask `update`, and the editors are drawn read-only for a record
  it refuses. An action asks the ability it exercises — `DeleteAction` `delete`, `EditAction` `update`,
  `ViewAction` `view`, `RestoreAction` / `ForceDeleteAction` their own — so the button is not drawn and a
  forged call is refused. An action of your own names its ability with the new `->recordAbility('delete')`,
  and a header action that creates with `->recordAbility('create')`. With `authorize()` on it fails closed: a
  model without a policy, or a policy without the ability, refuses. A table that never called either changes
  nothing. `authorizeView()` hides the view action; it never filtered rows and still does not — the docs'
  example that used it to keep another tenant's rows out of the list now points at the query instead.

- **Bulk actions are authorized per record.** They were asked once, about no record: `->authorize('delete')`
  on a bulk action refused everybody, nothing filtered the selection per record, a "select all matching"
  selection carried inactive rows that `selectable(false)` withholds, and `BulkEditAction` wrote rows the
  table's edit lock refuses to inline editing. Now the button is drawn without asking about a single record,
  and the run asks every selected record: the action's own `authorize()` / `permission()` /
  `authorizeUsing()` with the record, the table's rule for the ability it exercises (`DeleteBulkAction`
  `delete`, `BulkEditAction` `update`), the selection lock, and the edit lock for an action that updates.
  The callback gets only the records allowed, the user is told how many were left out, and a run with none
  left is refused with a message. A queued bulk action carries only the allowed keys. An `authorizeUsing()`
  callback that requires the record is not handed `null` to draw the button (`fn ($user, Order $record)`
  threw); one that takes only the user is still asked first and still hides it. `BulkEditAction` writes what
  the table's `update` rule allows when the table asks one, `authorizeUpdate()` over the policy included.

- **`authorizeInline()` is asked with the record.** It asked the Gate about no record and before the record
  was loaded, so `->authorizeInline('update')` against a model policy refused everybody but a `Gate::before`
  super-admin, and a rule per row was impossible. It is now asked with the record being written, on the
  write, its live validation and a fill, for every editable column (text input, select, toggle, checkbox, a
  plain `->editable()` column), and the editors are drawn read-only on a row it refuses. A gate defined
  without a record argument keeps working.

- **A delete, force-delete or restore preset with no callback no longer looks like it worked.** `DeleteAction`,
  `DeleteBulkAction`, `ForceDeleteAction`, `ForceDeleteBulkAction`, `RestoreAction` and `RestoreBulkAction`
  ship a label, an icon and a confirmation, and leave the behaviour to `->action()`. Given none, the user
  confirmed, the modal closed, and nothing changed. They now refuse with an error notification naming the
  missing callback. Every example in the docs now passes one.

- **`TextInputColumn::editPermission()` asks the Gate.** It let any user with a role literally named
  `Super Admin` through, ignored the super-admin role an application configures for its permission package,
  and threw `PermissionDoesNotExist` for a permission that was never created. It is now another name for
  `authorizeInline()`: asked of the Gate with the record, so `Gate::before` (the configurable super-admin
  included), gates and policies answer, and an unknown permission refuses instead of throwing. A role that is
  only *called* `Super Admin`, without being the configured super-admin, no longer passes.

- **A cell hidden for a record by `visibleForRecord()` can no longer be written for that record.** The cell
  was not drawn, but a forged `updateTableCell()` still wrote it.

- **wire-boost requires `laravel/mcp` `^1.2.1`.** The `^0.8` constraint allowed only releases with published
  security advisories (among them an SSRF through followed redirects), and Composer now refuses to install
  those, so wire-boost could not be resolved at all. 1.2.1 is the first release clear of every one of them.
  The MCP server, its tools and its resources are unchanged: clients that still open with `initialize` keep
  working, and clients on the 2026-07-28 protocol revision are served too. The monorepo's development
  `laravel/boost` moves to `^2.9`, the first line that accepts `laravel/mcp` 1.x.

- **Footer totals of a grouped table query total what the table lists.** A table whose query had `GROUP BY`
  (or `HAVING`, `DISTINCT`, a `UNION`, `LIMIT` or `OFFSET`) had the aggregate added to that query, so it ran
  once per group: SQLite showed the first group's sum as the total, and a limit was ignored. The footer,
  the export's summary rows and the sub-row grand totals now aggregate over the query's result set as a
  derived table whenever it has any of these, in the batched query and in the per-summary path alike
  (median, `when()` restrictions, closures). A plain query keeps its single aggregate over the base table.

- **A row action that moves the page answers with the page.** A row's button sits in the table's data region
  and is answered with that region alone. On a selectable table the wrapper around it carries the page's
  keys and the matching count (`data-page-keys`, `data-matching`) and the "select all N matching" strip, so
  deleting a row — or a write that took it out of the filter — left them as they were: the strip kept
  offering the old count. When a row action changes the page's selectable keys, the matching count or the
  page it is on, the answer is now the full render. An action that only changes its row keeps the region
  answer, and a table that is not selectable is not read before the action.

- **A field's length and range limits hold on the server, not only in the browser.** `maxLength()` and
  `minLength()` rendered `maxlength` / `minlength` and added no rule, although their docblocks said they
  did, so a request the browser did not build saved text of any length: a `Textarea` capped at 500 stored
  900 characters, a `TextInput` capped at 255 stored 400, in a page form and in an action modal alike. They
  now add `max:` / `min:` (with `nullable` on an optional field, so an empty one is not "too short"),
  through the one owner `HasCharacterLimits`, and every field using it gets them: `TextInput`, `Textarea`,
  and — moved onto the same concern — `MarkdownEditor`, `CodeEditor`, `RichEditor` and `TiptapEditor`, which
  gain `minLength()`. The rich editors count the visible text, as their counter does, not the stored HTML or
  Tiptap JSON. Next to a `numeric` / `integer` / `decimal` rule, where Laravel's `max:` would cap the value,
  the length is checked by a rule that counts characters (`Validation\Rules\CharacterLength`). On a
  `numeric()` / `integer()` input, `minValue()` / `maxValue()` add `numeric` with `min:` / `max:`
  (`MoneyInput` keeps its amount rule). A bound already written in `rules()` wins and is not added twice.
  `maxLength()` / `minLength()` also take a Closure, resolved when the field is validated. The rules reach
  fields inside a Repeater row and a Builder block too. **Upgrade note:** data that used to save may now be
  refused — an edit of a record that already exceeds a limit fails validation until the value is shortened
  or the limit raised. See *Field Limits Are Rules* in the forms validation docs.

- **An editable cell's length and range limits hold on the server too.** `TextInputColumn::maxLength()` /
  `minLength()` and, on a `numeric()` / `integer()` / `decimal()` input, `min()` / `max()` reached only the
  `<input>`, so an inline edit, a fill-handle drag or a crafted call to the cell endpoint stored whatever it
  was sent. The column's rules now carry the same `max:` / `min:` (and `numeric` with `min:` / `max:` for a
  number input) that a form field's limits produce, built by the same forms owner, with the same precedence
  (a bound in `rules()` wins) and the same character counting next to a numeric rule. Every write path asks
  the column — the cell save, the live check and the fill handle — and a refused edit answers with the
  cell's validation message and writes nothing. **Upgrade note:** a cell whose stored value already exceeds
  its limit can no longer be saved unchanged in length; shorten it or raise the limit.

### Security

- **The media library deleted, or registered, whatever path the create page's form state named.** The path the
  create page hands to `StoreUpload::record()` comes from Livewire state, which the client writes. A refused type
  (`UploadLimits::checkStored()`), a duplicate (the de-duplication) and a failed insert each deleted that path from
  the media disk, so a forged value could delete another tenant's file, a file the library keeps, or anything else on
  the disk; and a path that was not refused became a new row over a file the user never uploaded. This predates the
  tenancy work and is in 2.11.13. The create page now accepts exactly one fresh upload and refuses anything else in
  its state — a path, a path beside an upload, two uploads — with a validation error under its field; `checkStored()` no longer deletes; `record()` deletes only when its caller says
  it stored the file in the same request (`owned: true`, which the drop zone and the create page's fresh upload
  pass), and leaves every other path alone. A `record()` call of your own keeps its file on refusal.

- **`Table::performanceMode()` — a wide editable grid that is cheap to move around in.** Pressing Tab to the
  next cell repainted the whole table: the scroll region is one layer, a focus ring moving inside it makes the
  browser re-record every input on every row, and the cells' transitions repeat that once per animation
  frame. On a grid of twenty editable cells a row that was 1.2 s per step at 500 rows and 97 ms at
  100. With the mode each body row is painted on a layer of its own (`will-change: opacity`) and nothing inside
  the table transitions: 83 ms and 18 ms. Rendering only — the `<table>` gets a
  `data-wire-performance-mode` attribute and the rules that key off it ship with the table, once per page; no
  state, request or behaviour changes, and a table without the mode renders byte for byte as before. The
  trade: no hover, focus, toggle or checkbox animation inside the table (what opens out of it still
  animates), and each row is a stacking context. Off by default; `wire-table.defaults.performance_mode` sets
  it for every table.

- **`Table::lazyRowMenus()` — a row's right-click menu put into the page on its first open.** By default every
  row's menu is an `x-teleport` template, so Alpine starts one live panel per row in `<body>` as the page
  starts: 500 panels and their listeners on a 500-row page, all rebuilt by every sort or page change. With
  the switch on, the row ships the same panel markup in an inert `<template data-record-menu-template>` and
  the record-actions controller mounts it the first time that row's menu opens — the same items, calls,
  keyboard and touch items. On a 40-column, 500-row page Alpine's start-up drops from 2.2 s to 1.7 s, with
  500 fewer panels, 1 000 fewer listeners and 3.5 MB less heap. Off by default, and the default markup is
  unchanged byte for byte: with it on, a menu that has never opened is not in the DOM, and each row's first
  open also mounts its panel.

- **`Table::leanRows()`: rows that Livewire does not have to walk when it starts.** Livewire looks up the
  component of every element with a `wire:` attribute, walking back over the element's earlier siblings at
  every level — so a button in row 400 walks over the 399 rows before it, and start-up grows with the square
  of the rows. With `leanRows()` a row's action buttons, action-group items, context and touch menu items and
  record link carry what the call is about — the action, the row, whether it opens a modal — and the
  table's listener makes the same call, from the same element, aimed at the same island. It picks the
  method from a fixed pair and acts only on elements carrying the table's seal, a keyed hash of the
  visitor's session and the component's id (new with every mount), so HTML that copies those attributes into a cell does nothing. Behind the seal, the server answers a lean
  table's row call from the browser only for a record on the page it shows. The row keeps
  its `wire:key` and partial anchor. On a 500-row, 40-column page with a dozen actions a row, Livewire's
  start-up went from 6.7 s to about 4 s, and blocking time from 7.8 s to 5.4–6.7 s. An action with a loading indicator or `debounce()` keeps its
  `wire:click`. Off by default because the markup changes; `wire-table.defaults.lean_rows` or
  `WIRE_TABLE_LEAN_ROWS` turns it on for every table.

- **Rich text is sanitised on the server, on the way in and on the way out.** `TiptapEditor` and `RichEditor`
  stored whatever string was posted to their Livewire property, and `<x-wire::rich-content>`, `HtmlEntry` and
  `TextColumn::richContent()` printed what was stored as it was: an `<img src=x onerror=…>`, a
  `javascript:` link, a `<script>`, an `iframe srcdoc`, a `data:` URL or a TipTap JSON link mark with a
  `javascript:` `href` ran in the browser of everybody who opened the record — and, in a `RichEditor`, the
  moment its edit form opened, because the stored value is written into a `contenteditable` through
  `innerHTML`. Every one of those surfaces now goes through one owner, the `SanitizesHtml` contract
  (`symfony/html-sanitizer` underneath, a new dependency of `wire-core`), against an `HtmlPolicy`:
  - the editors sanitise when a record is loaded into the form and when it is saved, in repeater rows and
    builder blocks too, against what their extensions can write (`withImages()` keeps `img`,
    `withTables()` tables and column widths, `withTextAlign()` the alignment, `mentions()` the mention
    identity). A TipTap JSON document (`outputJson()`) is checked node by node: unknown nodes, marks and
    attributes are dropped, a link with an unsafe `href` and an image with an unsafe `src` go, a heading
    level, alignment or code language must be one the editor can write;
  - the display surfaces sanitise before they print, against `HtmlPolicy::richContent()` — everything any
    WireStack editor writes — so content stored before this release is safe to show without a migration;
  - links keep `http`, `https`, `mailto`, `tel` and relative URLs and always carry
    `rel="noopener noreferrer nofollow"`; images keep `http`, `https` and relative URLs; `style` keeps only
    `text-align` and table widths; `class` keeps only the classes the editors write. Scripts, styles,
    embedded documents, form controls, SVG and MathML are removed with their content; any other unknown
    element is unwrapped and its text kept.

  New API: `HtmlPolicy` (`Foundation\Html`), `SanitizesHtml` (`Foundation\Contracts`, bound to
  `SymfonyHtmlSanitizer`, replaceable), `RichContentRenderer`, and on `TiptapEditor`, `RichEditor`,
  `HtmlEntry` and `TextColumn` the shared `->sanitizeUsing(HtmlPolicy|Closure)` and
  `->dangerouslySkipSanitization()` switches; `<x-wire::rich-content>` takes `:policy` and
  `dangerously-skip-sanitization`. See [HtmlPolicy](docs/core/foundation/html-policy.md).

  **Behaviour change.** Markup that was accepted before and falls outside the policy is now stripped: event
  handlers, unsafe URLs, `iframe`/`script`/`style`, arbitrary classes and inline styles, and — on an editor —
  elements its extensions cannot write (an `img` on a `TiptapEditor` without `withImages()`, a table on a
  `RichEditor`). Stored values are not rewritten until they are saved again; saving re-serialises them, so a
  `"` in text is stored as `&#34;` and a void tag as `<img />`. Content only trusted authors write can keep
  the old behaviour with `dangerouslySkipSanitization()`. A plain `TextColumn::html()` column is unchanged
  and still prints what it is given.

  **Custom TipTap extensions.** An application whose editor loads its own TipTap extension declares what
  that extension writes, or its content is dropped like any other unknown node on the next save. Register
  it once in a service provider — `app(RichContentExtensions::class)->allowNode('nexusLink', attributes:
  ['documentId' => AttributeRule::pattern('/^[0-9A-Z]{26}$/')->required()], renderedAs: ['a' =>
  ['data-document-id' => '/^[0-9A-Z]{26}$/']])` — and every `TiptapEditor` and every display surface keeps
  it; or per field with `->schemaUsing(fn (TiptapSchema $schema) => $schema->allowNode(…))`, applied after
  the registry. Each attribute is held to an `AttributeRule` (`pattern()`, `oneOf()`, `url()`/`mediaUrl()`
  through the same scheme checks as `href`/`src`, `integer()`, `using()`); a custom node's children are
  still walked one by one. See [TiptapEditor → Custom Nodes and Marks](docs/forms/fields/tiptap-editor.md#custom-nodes-and-marks).

## [2.11.13]

### Changed

- **Dismissing a table's action modal renders the modal, not the table.** Escape, the backdrop, the X, the
  sheet grabber and Cancel called `closeActionModal` on the whole component, so cancelling a dialog that
  changed nothing answered with every row again — 2.6 MB on a 104-row page in an application, and three
  seconds of main thread on a slower machine. They now target the `action-modals` island
  (`$wire.$island('action-modals')`, `wire:island` on the Cancel buttons): 5 kB, about a tenth of the
  blocking. Submitting still renders the component, because what the action wrote is drawn behind it. The
  modal shells take this as `closeIsland` (`Modals\Html\Modal`, `SlideOver`, `Confirmation`; the call is
  built by `Modals\Support\ModalClose`, which refuses anything but a plain method and island name).
- **An editable cell's error room no longer uses `:has()`.** The row grew under a validation message through
  `tr:has([data-error-lines]) > td::after`. Cheap alone, but `:has()` anchors are re-checked together: with
  any `:has()` rule of an application's own, every DOM insertion and inline-style change re-evaluated it for
  every row, 25–30 ms of style recalculation per `x-show` or animation frame on a 104-row page. The cell now
  writes `data-row-error-lines` on its `<tr>` (core `editable/error-room.js`), again after a morph or a row
  partial replaces the row's attributes.

## [2.11.12]

### Added

- **Short classes for what a table repeats (`wire-core.stylesheet`).** A row's text input, select trigger,
  cell, message line and context-menu items wrote their full Tailwind class lists in every row — 30 % of a
  104-row editable page's HTML. With the switch on they write one short class (`wt-input`, `wt-td`,
  `wc-select-trigger`, `wc-menu-item`, `wc-menu-icon` …) that the application's Tailwind build gives the same
  utilities through the packages' stylesheets (`resources/css/wire-core.css`, `wire-table.css`,
  `@layer components` + `@apply`), imported once. Pixel-identical in a real application; that page drops from
  3.5 MB to 3.0 MB of HTML. An application restyles every table by declaring a class again after the import.
  Off by default — without the import the short classes have no style, so the markup keeps the utilities.
  The class maps (`CoreClasses::MAP`, `TableClasses::MAP`) generate the stylesheets
  (`php scripts/build-stylesheets.php`), and a test holds the shipped files to them.

## [2.11.11]

### Changed

- **An editable table cell starts on the first event inside it, not with the page.** A text, select, toggle
  or checkbox cell arrives as `x-ignore data-cell-deferred` markup showing what the server rendered, and
  becomes a `wireEditableCell` on the first press, focus, click, key, `input` or `change` inside it (one
  capture-phase listener per event for the whole page, core `editable/deferred.js`), or when a fill writes
  into it. The control's own state survives the start, so a checkbox clicked from code or a field filled by
  a script or a password manager keeps what the event carried. A cell that has not started has no state:
  controllers ask `cellState()`, and code outside the bundles `window.wireEditableCells.state(el)`, never
  `Alpine.$data(el)`, which answers with the enclosing component. Measured on a 104-row editable page in an
  application: load 2 322 → 1 849 ms and 1 118 → 703 ms of main-thread long tasks.

## [2.11.10]

### Fixed

- **A detail page no longer redraws itself after it loads.** Several surfaces drew their state only once
  Alpine had started — seconds after the HTML on a page with a large editable table — so the first paint
  showed the wrong one and then jumped:
  - `<x-wire::tabs>` drew its bar with an `x-for` and cloaked every panel, so the whole section (often the
    table itself) was blank until then. The bar and the active panel now come from the server; each
    `<x-wire::tab>` records itself in a `TabRegistry` the tab set hands down through `@aware`, nested sets
    included, and a panel needs no Alpine component of its own.
  - A `SelectColumn` cell showed an empty trigger: the label, or the muted placeholder, is now written into
    it (an option keyed by `''` counts as a choice). A `TextInputColumn` input now carries its `value`, and
    `ToggleColumn` / `CheckboxColumn` their position and colour.
  - In `wire-admin`, the menu branch holding the current page is drawn open, and a branch the visitor left
    open is unfolded by a script below the menu before the page paints.
- **The first press on a `SelectColumn` cell opens its list.** The list is cloned from the column's template
  on the first open, and its `@click.outside` was registered during that very click and closed it again.

### Changed

- **An editable cell carries no `wire:` attribute.** Livewire resolves the component of every element that
  has one when it starts, walking back over each ancestor's earlier siblings — for a cell, every row above
  it. The cell root is now keyed by its `id` (`wc-…`, which both morphs fall back to without a `wire:key`)
  and `wireEditableCell` marks it ignored for the morph itself (`__livewire_ignore_self`). Measured on a
  104-row editable page in an application: about half a second less start-up.
- **A `SelectColumn` cell starts its combobox when it is first touched** (press, focus, click, key) or when
  the cell saves, not with the page; until then the trigger shows the label the server wrote.

## [2.11.9]

### Changed

- **An editable text cell starts four times lighter.** A `TextInputColumn` cell drew its spinner, saved tick
  and error line into every row, and each started its own Alpine bindings when the page loaded: 17 directives
  and about 2 kB per cell. The three now live in one `<template>` per column, drawn beside the rows like the
  select panel, and `wireEditableCell` clones them into a cell the first time it saves or fails; the input is
  bound by the controller with native listeners and one effect. A cell is 4 directives and 818 B, and a
  104-row editable page in a real application loads in 2.2 s instead of 3.2 s. Look and behaviour are
  unchanged; a column with its own `view()` keeps drawing what its view draws.

## [2.11.8]

### Changed

- **The boost guidance covers closure rules and header filters over a custom data source.** The `wire-forms`
  guideline said a closure in `rules()` is evaluated with `$get` / `$set`, but not when one goes to the
  validator as a Laravel closure rule instead: a `$fail` parameter, or three parameters of which the field
  cannot supply a required one. The `wire-table` guideline now says a filter that needs a query is refused on
  a custom data source in a column header as well as in the filter panel.

## [2.11.7]

### Fixed

- **A Laravel closure rule whose failure callback is optional works too.** A closure rule written as
  `function ($attribute, $value, $reject = null)` was still called as a rule builder, and the form died with
  "Unable to resolve dependency". A closure with three parameters is now handed to the validator as a rule
  when the field cannot supply one of its required parameters, whatever the third one looks like.

## [2.11.6]

### Fixed

- **"Does not contain", "is not", "is none of" and "is empty" filter a table over a custom data source.**
  On a model these comparisons constrain the query themselves, because one SQL clause cannot keep the
  rows with no value. A table reading from `->dataSource()` has no query, and its plan carried nothing
  for them: a user who picked "does not contain gmail" was shown every row. A `TextFilter` or
  `SelectFilter` now sends them to the source as clauses that mean what they mean on a model —
  `NOT LIKE`, `!=` and `NOT IN` keep the rows with no value, and the new `IS EMPTY` / `IS NOT EMPTY`
  match a text value that is missing or blank. `CollectionDataSource` evaluates all of them. A source
  of your own that does not know one of them should throw `UnsupportedQueryAspectException`, as the
  contract asks; the operators it can receive are listed on the data sources page. Tables over a model
  build the same queries as before.
- **`CollectionDataSource` no longer treats a missing value as equal to `0` or `''`.** PHP's loose
  comparison held them equal, so "is not 0" dropped the rows with no value and "is 0" drew them.
- **A column's header filter that needs a query is refused on a custom data source, not ignored.** A
  date or yes/no header filter, or one with its own `query()`, has no clause to give a source; set, it
  was dropped and the user saw every row. It now throws `CustomDataSourceException` naming the column,
  as the same filter in the filter panel already did.
- **Appending to a state container no longer overwrites an existing entry.** `$state[] = $value` took
  the number of entries as its index, so on `[1 => 'existing']` it replaced `existing`, and after an
  `unset()` in the middle of a list it replaced the last entry. An append now takes the index after the
  highest integer key, as a PHP array would, and is still tracked as a change.
- **A Laravel closure rule works whatever its third parameter is called.** A field told a closure rule from a
  closure that builds the rule only by a parameter named `$fail`, so `function ($attribute, $value, $reject)`
  was called as a builder and the form died with "Unable to resolve dependency". A closure with exactly three
  parameters, none of which the field can supply, is now handed to the validator as a rule. A closure that
  asks only for `$get`, `$set`, `$state` and the like is still called to build the rule.
- **An outlined white button in a modal footer can be seen.** `ModalFooterAction::make()->color('white')->outlined()`
  drew white text and a white border on the modal's white panel, so the button was invisible in light mode and
  dark gray on dark gray in dark mode. It now has gray-900 text and border in light mode and white in dark mode.
- **`wire-admin:install` no longer overwrites a `ShowOverview` page the application wrote itself.** The step
  that writes the overview dashboard checked only for `app/Dashboards/OverviewDashboard.php`, then wrote that and
  `app/Livewire/Dashboards/ShowOverview.php`, replacing a page of the same name the application already had. If
  either file exists, neither is written now, and a dashboard that was not written is not registered either.
- **Escape pressed while an editable text cell is saving no longer brings the old value back.** The cell stays
  focused while it saves, so Escape still reached it and put back the value from before the edit. The save then
  went through, but the cell kept showing the old value, and the next Enter or blur wrote that old value back over
  the new one. Escape now does nothing until the save has finished. This applies to editable text columns and to
  editable text entries.
- **A tour's "Later" count no longer loses a postponement saved by a request running at the same time.**
- **A table over a collection sorts large whole numbers exactly.** Numbers were compared as floats, which hold
  only 53 bits, so 9007199254740992 and 9007199254740993 — as ints or as digit strings, the way a long id
  often arrives from JSON — compared equal, and their rows came out in whatever order the sort left them,
  on a page boundary sometimes on the wrong page. Whole numbers are now compared exactly, digit strings longer
  than an int included; only a decimal or an exponent is compared as a float.
- **A row from a custom data source with no native row behind it reaches actions with its attributes.** A
  record may answer `unwrap()` with null when its source has nothing native to give. The list drew such a row
  from the record itself, but a lookup by key — the row action that was clicked, its prefilled form, the
  selection lock of a row on another page — built a model from that null and got one with no attributes: the
  form opened empty, the action saw blank fields, and a row whose selection is withheld could still be ticked.
  The lookup now reads the record itself when there is nothing to unwrap.
- **A date filter named by a relation path shows the dates of its preset.** A `DateFilter` named
  `customer.created_at`, or a date column filter on such a column, keeps its state nested under `customer`, but
  the dates of a chosen preset (last 7 days, this month…) were looked up and written under the flat name. They
  were never worked out, so the picker showed empty or yesterday's from and to. They are now read and written
  at the filter's own state path.
- **`optimisticLock()` holds on a sub-row action too.** A sub-row action's modal remembers its row by the parent's
  key and the child's together, and the check compared that pair with the child's key alone. It never matched,
  so the check found no version to compare and let the action run, even when the child row had been changed
  since the modal opened. The child's key is now read from the pair, and the action is refused and its modal
  closed the same way a row action's is.

## [2.11.5]

### Fixed

- **A floating panel no longer occasionally raises "ResizeObserver loop completed with undelivered
  notifications".** When a panel's content changed size (a picked filter option, an option list
  being drawn), it was repositioned inside the `ResizeObserver` callback. Repositioning writes the
  panel's `maxHeight`/`maxWidth`/`overflowY`, and when that changed the panel's own size the browser
  gave up and reported it as a window error. That error failed every `assertNoJavaScriptErrors()`
  that happened to catch it, about once in eight filter picks. A resize now repositions in the
  next frame. Scrolling and window resizes still reposition at once.

## [2.11.4]

### Fixed

- **A sheet opened from a stacked modal is drawn above it.** On a phone a select, a dropdown or a picker opens
  as a bottom sheet with a backdrop, and both sat at the base layer. Opened from a modal that was itself opened
  from another, the sheet stayed behind that modal: it could not be seen or tapped, and its backdrop dimmed
  nothing. The sheet and its backdrop now sit just above the modal they were opened from.
- **The touch wheel of a date and time keeps a time before a `minTime()` with seconds off the wheel.** With
  `minTime('06:00:30')` the wheel still offered 06:00, and Done wrote 06:00:00, which the server then refused.
  The wheel now compares each time as it would save it, seconds included. `maxTime()` likewise.
- **`modalContent()` on a bulk action is handed no record.** The closure is promised the action's record, or
  null on a header or bulk action, but a bulk action's modal passed it the selected records. A closure typed
  `?Model` threw a `TypeError` while the modal rendered.

## [2.11.3]

### Fixed

- **A `FileUpload` with no record can tear a removed file down again, when its callback checks the path.**
  2.11.0 deleted a removed file only when the field's record held it, so a field with no record — a settings
  screen, a modal over files the application keeps elsewhere — dropped the reference and never called its
  `deleteUsing()` callback, and the file came back on the next visit. `deleteUsing($callback, verifiesPath: true)`
  now says the callback looks the browser-sent path up among the files it owns, and such a callback is called
  without a record. Without the flag nothing changes: no record, no delete. With a record the callback still
  runs only for a path the record holds.

## [2.11.2]

### Fixed

- **The first poll after a page renders no longer sends the whole table again.** With `rowPartials()`, a
  poll compares the page with the rows it last sent, but it recorded them only on a poll. So the first
  poll after the page opened, and after every page-size change or sort, found nothing to compare
  against and sent the whole data region again, even when nothing had moved. On an order detail with
  100 editable rows that was 3.9 MB, a second after every visit. Every render that sends rows now
  records them, and that first poll answers with nothing.
- **A poll stays small when a request also carries a call that asks for no render of its own.** That
  is a method or event listener marked `#[Renderless]`, or a call sent as renderless. Such a call
  used to count as "something else in the request", so the poll rendered the whole component. A
  typical case is a client status that a page reports to every component right after it loads, which
  Livewire bundles with the first poll. A renderless call that does need a render must ask for one
  itself (`forceRender()`). If it may run after the poll has already skipped the render, it also has
  to take that skip back.

## [2.11.1]

### Changed

- **A page of editable rows is lighter on the server and in the browser.** Measured on a real order detail with
  100 rows and fourteen editable columns:
  - the response is 21% smaller (4.7 MB → 3.7 MB);
  - the server render takes about a third less time;
  - the table has 49% fewer DOM nodes (37 900 → 19 400) for Livewire to walk on every update.

  How:
  - **A `TextInputColumn` cell renders its view once per column** and splices each record into it, the way the
    other cells already did. It rendered a Blade view for every cell before.
  - **Markup repeated in every row has its source indentation taken out:**
    - the editable text and select cells;
    - the selection cell;
    - the row context menu and its items.

    Between two tags that indentation was a whitespace text node: about fourteen in one text-input cell,
    18 959 on that page. `Foundation\View\Markup::squeeze()` takes them out. It removes only line breaks inside
    a tag and whitespace between tags, and it runs before any value goes in, so text a user typed is never
    touched.
  - **The loading spinner is a sprite reference** wherever icons are sprited (`wire-core.icons.sprite`), so its
    body is sent once instead of in every editable cell. It is built from the rendered `partials.spinner`
    view, so a published spinner is the one sprited.
  - **The messages an editable cell shows on a failed write are said once, on the table's wrapper,** instead of
    on every cell. `wireEditableCell` reads the nearest element that carries them. A table view published
    before this release falls back to English texts. Republish `tables/index` to get the translated ones back.

## [2.11.0]

### Security

- **A public method that only PHP should call can say so.** Livewire answers every public method a component
  or its traits define. `#[ServerOnly]` (`Foundation\Attributes\ServerOnly`) keeps a method public for PHP and
  makes a wire call to it fail exactly as an unknown method does. The mark holds through overrides, so a
  subclass or a class method that replaces a marked trait method does not reopen it. The table's PHP-side
  entry points carry it: the `execute*ActionWithData()` methods, `queueTableExport()`, `queueTableImport()`,
  `importTable()`, `buildTableExport()`, the debugging helpers and the data getters. So does a resource page's
  `recordForKey()`.
- **The browser can no longer rewrite what a modal runs.** Which action a modal frame runs, on which record,
  under which rules, and a halt's rules and redirect lived in public state that one `$wire.set()` could change.
  They are sealed now, and the browser may write only the form fields and the open flags a modal binds.
- **A save writes only what the user could edit.** A form wrote whatever the browser sent for every field with
  a rule, disabled and read-only ones included, so a forged request could set a column the form only displayed.
  A field inside a hidden section was validated and written, and a hidden relationship repeater deleted every
  child row. Hidden fields are now neither validated nor written. Disabled and read-only fields keep the
  record's value, or their default on create. A hidden or disabled relationship repeater leaves its rows alone.
  `Form::writableData()` applies the same rule.
- **Choice fields hold to the values they offer.** A `BelongsToSelect` that searched the server or offered a
  create-option form had no rule at all, so any related key, another tenant's row included, was saved. Every
  value, each item of a multiple one included, is now checked against the field's scoped options query. Its
  edit-option modal reaches only a row in that scope, and a new option is created from the declared, editable
  fields of its form instead of the modal's raw state. A multiple `Select` and a `CheckboxList` with known
  options validate every item.
- **`MorphToSelect` checks the type and the record.** The `{name}_type` / `{name}_id` pair was copied from the
  request, so it could point the relation at any model class and any row. The type must be one the field
  declares, and the record one that type's scoped query returns; otherwise the save fails validation.
- **`FileUpload` never reads a file named by an absolute path.** An absolute path in the field's state was
  copied onto the disk, so a forged state could publish `.env` or any other file the PHP process could read.
  The state now accepts a fresh upload, Livewire's signed temporary reference, or a path the field stored
  before. Anything else is dropped unread.
- **The form endpoints act only on what the user can see and use.** Field actions, select search and option
  modals, mention search, the repeater endpoints and `removeUploadedFile()` took a state path from the request
  and acted on whatever it named. A hidden field's action ran, a repeater that offered no add or delete could
  still be changed, and a path that was no repeater at all was written through. Each endpoint now resolves its
  field through `Form::findShownComponentByStatePath()` / `findShownRepeaterByStatePath()` and does only what
  the field allows. `removeUploadedFile()` deletes only the file the saved record holds.
- **Record pages ask the model's policy.** View, edit and create pages were guarded by their route alone, so a
  URL opened a record the list never offered. They now ask the policy's `view`, `update` or `create`, the
  edit and create pages again on every save, whenever the policy declares that ability. A nested resource finds
  its parent through the parent resource's own page and asks its `view`. The record and parent keys a page was
  opened for are locked.
- **Actions are authorized when called as well as when drawn.** Infolist entry, section header and widget
  actions ran on a call that named them, whatever `authorize()` or `disabled()` said. Modal footer actions had no
  visibility, disabled state or authorization at all. Both now follow the rules the button is drawn by. A
  nested action is reachable only through a parent the user may run.
- **Queued work runs as the user who started it.** Queued actions, exports and imports ran on the worker as
  nobody, so an authorized import refused and a user-scoped export read every user's rows. Exports and imports
  also signed their user in and never out, so the next job on that worker ran as them. All three now sign the
  user in for the job and out however it ends, and refuse to run when the user cannot be signed in. A job
  still waiting in the queue from an earlier release carries no user, and runs as nobody, as it was queued to.
- **Exports and imports answer only through their actions.** `exportTable()` streamed any format for anyone; it
  now answers only for a format the table's `ExportAction` offers the current user (403, or 400 for an unknown
  format). A queued export or import checks its action before it is dispatched. A cell `visibleForRecord()`
  hides is exported blank instead of in full.
- **Search, sort and filters ignore columns the user may not view.** They answered for hidden columns, which
  made them an oracle for what those columns hold. A sort the header does not offer falls back to the table's
  default.
- **Inline edits are guarded the same way everywhere.** A plain `->editable()` column ignored the table's lock
  on inactive records, a toggle or checkbox column stored whatever it was sent, and a failed write echoed the
  exception to the browser. Every inline write now honours the inactive-record lock, a boolean cell stores a
  boolean or refuses, and a failure shows a generic message and goes to the log. The same goes for editable
  panel entries, which also refuse a write to an entry the panel does not draw.
- **An "all matching" selection is dropped whenever the filters change.** Clearing or removing a filter,
  filtering by a cell or applying a saved view kept it, so a bulk action could reach rows the user never chose.
- **Media refuses files a browser would run.** `wire-module-media.refuses` lists HTML, SVG, XML, JavaScript and
  PHP types, matched against the name and against what the bytes are. An upload of one is refused with the
  `refused_type` message. Deduplication no longer hands back a file the user may not view, the detail and
  rename keys are locked, and the policy is asked before a file's URL is shown.
- **Impersonation stays within what the impersonator holds.** An account holding a permission the impersonator
  lacks can no longer be signed in as. A `canBeImpersonated($actor)` method on the user model has the last word.
- **One-time code attempts are reserved before the code is checked.** Parallel requests could all read a code
  with attempts to spare and all get a guess. The database now takes the attempt in one conditional statement,
  so at most the configured number of guesses ever reach the check.
- **Company invitations, ownership and slugs hold under concurrency.** An invitation is spent by exactly one
  request, the last-owner check runs under a row lock so two owners cannot remove each other at once, and a
  slug is compared lowercase, as stored.
- **The boost MCP tools are narrower.** `database-query` runs in a read-only transaction that is always rolled
  back (`query_only` on SQLite), so a statement that slips past the keyword check still cannot write. `tinker`
  runs on a local application only, unless `wire-boost.tools.tinker_outside_local`
  (`WIRE_BOOST_TINKER_OUTSIDE_LOCAL`) allows it elsewhere.
- **State the browser has no reason to change is locked.** The notification bell's limit (also clamped to
  1–100), the notifications list page size, the settings group, the current team and the navigation pins' zone.
- **A widget key is escaped in the polling and filter expressions** it is written into.
- **Every choice field checks what comes back on the server, whatever its options are.** Options from a
  closure (`Select::boolean()` included) were never checked, a `Select` with a remote search or a create-option
  form accepted any value, a `BelongsToSelect` with options or a search callback of its own skipped its scoped
  query, a disabled option could be submitted, and `Tags` took any string, any count and, in relationship
  mode, attached rows outside its scope. Closure options are now evaluated again on submit, a remote value must
  resolve through `getOptionLabelUsing()` / `getOptionLabelsUsing()`, a relationship select always checks its
  scoped query, disabled options are refused unless the record already holds them, and `Tags` validates each
  item, the count, duplicates and (with `allowNew(false)`) membership. A `MorphToSelect` pair is validated as
  form rules. The edit-option modal opens and saves only for an offered value and receives only editable data,
  a relationship search cannot be widened by a scope ending in `orWhere()`, and the search endpoint answers only
  a select that searches the server. A `CheckboxList` or multiple `Select` refuses a single value sent in place
  of its list, which used to pass and be stored as a scalar.
- **A column taken out with `hidden()` or `visible(false)` stays out.** Every column was toggleable by default,
  so a hidden column was still listed in the column picker, `toggleColumn()` could show its cells, and search
  and sort still ran on it; `toggleable(false)->hidden()` ignored `hidden()` altogether and exported the column.
  A column that did not call `toggleable()` and is hidden now does not exist for the request — no header, cells,
  picker entry, export, summary, search, sort or column filter, and no saved view brings it back.
  `toggleColumn()` refuses a column that is not toggleable or not permitted. Permissions still always win, and
  remain the way to express who may see a column.

### Changed

- **Grouped options are declared the same way on every choice field.** An entry of `options()` whose value is a
  map is a group: its key is the heading, its entries the options under it. `Select` draws the headings in its
  list, its touch sheet and as `<optgroup>` in the native control; `CheckboxList` draws them over its grid. A
  grouped option is offered, validated and labelled like a flat one.
- **`Select` takes `descriptions()`**, the line under an option that `Radio` and `CheckboxList` already had. The
  combobox list and the touch sheet show it; the browser's own `<select>` has no room for it.
- **A list's search reads more than the label.** In a `Select` and a `CheckboxList`, an option is found by its
  label, its description and its group's heading, word by word: `users` keeps the Users group and
  `users impersonate` the one row in it. A remote search is still answered by the server alone.
- **A disabled or read-only field's value is not taken from the browser.** A value your own code sets on such a
  field through `$set` is written only when the field calls `->dehydrated()`, which opts it back in, browser
  value included. A layout's own `disabled()` now cascades into its fields.
- **A forged choice fails validation instead of being dropped.** A `Select`, `CheckboxList` or role/permission
  picker sent a value it never offered used to lose it silently; the save now fails with a validation error and
  writes nothing.
- **`executeTableAction()`, `executeBulkAction()` and `executeHeaderAction()` ignore `$confirmed`.** It let a
  client skip an action's `before()` hooks. Only the modal's own submit starts the confirmed pass; PHP callers
  use the `*WithData()` methods.
- **Table methods meant for PHP are not callable from the browser.** A `wire:click` on one of the methods listed
  under Security now fails as an unknown method. `callTableAction()` with data, and
  `callTableBulkAction()`, open the action's modal, fill it and submit it the way the browser does, so the form's
  validation and the action's `before()` hooks run.
- **A queued action needs a host that can find it again.** `->queue()` on a host without
  `resolveActionByName()` throws `QueuedActionException::hostCannotQueue()` in the request instead of failing on
  the worker. A table host whose `mount()` takes parameters cannot queue an export or import either. Each queued
  export run gets a folder of its own instead of overwriting the last.
- **Relation filters through a `MorphTo` apply, and a broken relation path throws.** A filter whose path crossed
  a `MorphTo` was skipped and still showed as active; it now filters across every type the table points at. A
  segment that is not a resolvable relation throws `InvalidRelationPathException` instead of being dropped. A
  nested aggregate (`company.users->count()`) can be filtered on but throws when selected or sorted by;
  aggregate a relation of the model itself instead.
- **Table header and bulk buttons follow the action's size.** Both views carried a size scale of their own;
  they now use the shared button scale, so their padding and text size may change slightly.
- **Reorder mode loads at most `wire-sortable.reorder_limit` rows** (1000 by default, 0 for all), in order-column
  order. A drop only exchanges the positions of the rows it moved, so the rest are never disturbed.
- **Media files are served through a route group the application places.** `Route::wire('media')` in
  `routes/web.php`, which the installer's new "Media routes" step writes, or a `media` entry of
  `wire-core.routes.groups`. `wire-module-media.route.automatic` (`WIRE_MEDIA_ROUTE_AUTOMATIC`, on by default)
  keeps placing it for an application that has not, so an upgrade keeps its route.
- **Search terms are capped at `wire-core.search.max_terms` words** (16 by default). A search box can set its
  own with `SearchConfig::maxTerms()`.
- **Discovered resources and dashboards are cached with the configuration.** Once the configuration is
  cached, the folders are no longer walked on every boot; caching the configuration again rescans them.
- **A choice value the field cannot vouch for fails validation.** What the security fix above refuses used to be
  saved: a value outside closure options, a disabled option the record did not already hold, a remote-search
  value with no label callback to resolve it, a tag outside the suggestions of a closed list, an overlong or
  repeated tag. Add `getOptionLabelUsing()` to a remote select, or call `allowAnyValue()` where any value is
  fine. A closed relationship `Tags` field now fails on a new title instead of silently leaving it out.
- **A multiple `Select` enforces `minItems()` / `maxItems()` on the server**, as `array`, `min:` and `max:` rules.
- **Choice fields share one vocabulary.** `disabledOptions()` and `allowAnyValue()` work on `Select`, `Radio` and
  `CheckboxList`; `descriptions()` on `Radio` and `CheckboxList`; `modifyOptionsQueryUsing()` on
  `BelongsToSelect`, `Tags` and `MorphToSelect\Type`; `titleAttribute()` beside `relationship()` everywhere it is
  taken. `Radio::boolean()` and `Select::boolean()` take the same `(bool $condition = true, ?string $trueLabel,
  ?string $falseLabel)`. `BelongsToSelect::createOptionUsing()` is evaluated like every field callback, with
  `$data` by name. `Form::editableData()` returns what the user could edit, relationship fields included.

### Deprecated

- **`CheckboxList::groups()`, `grouped()` and `getGroups()`** — pass the groups to `options()` and read them
  with `getOptionSections()`. The old calls keep rendering and validating as before. Removed in 3.0.
- **`BelongsToSelect::isPreload()`** — use `isPreloaded()`, the getter every select has. Removed in 3.0.
- **`Select::relationship()` on a plain `Select`** — it was always ignored there and now raises a deprecation
  notice; use `BelongsToSelect`. Removed from `Select` in 3.0.
- **A `BelongsToSelect::createOptionUsing()` callback whose parameter is not named `$data`** — it is still
  handed the data positionally, with a deprecation notice, until 3.0.
- **Colours and icons take a Closure on every surface that has one.** Widget stats, list, progress and chart
  items, modal footer actions, halts, modals and confirmation dialogs, callouts, form alerts, ratings and
  sliders accept a Closure for their colour; sections, steps, tabs, empty states, callouts, alerts and the
  widget items accept a Closure for their icon. A Closure may return a `Color` or `Icon` enum. A notification
  action's `color()` accepts the `Color` enum.
- **`ActionGroup` takes a Closure for its label, icon, size, tooltip and colour, and has `visible()` /
  `hidden()`.** A Closure is given the row's `$record` (null on the toolbar); a hidden group renders nothing,
  and a hidden nested group drops out of its parent's menu. The actions inside a hidden group are hidden with it at any depth:
  they are refused on the direct call, the modal and the testing macros, not only left undrawn. Opening the modal
  of a hidden or unauthorized row or header action is refused as well.
- **The form `Alert` and the schema `Callout` share one implementation.** `Alert` keeps `title()` and
  `getTitle()`, gains `heading()`, and renders the same markup as before.
- **A column's `color()`, `prefix()` and `suffix()` take a Closure given the row's `$record`.** `color()` tints
  the column's icon (and a `RatingColumn`'s stars) per row, the same way `iconColor()` does; a `BadgeColumn`'s
  `colors()` / `colorUsing()` are unchanged. A `HeaderAction`'s `url()` takes a Closure.
- **A column and an infolist `TextEntry` share one `weight()`.** Both take a `FontWeight`, a keyword or a
  Closure, and both answer `getWeight()` and `getWeightClass()`.
- **Empty states share one name for their heading.** A table, a widget and a form repeater all take
  `emptyStateHeading()` (a string or a Closure). A table also gains `emptyStateDescription()` and
  `emptyStateIcon()`, and its `emptyState()` and a widget's `emptyState()` accept Closures.
- **Tables and widgets poll with the same names.** Both implement `Foundation\Contracts\Polls`: `poll()` and
  `pollOnlyVisible()` set polling up, and `poll(null)` turns it off on a table too.
- **Editable panel entries dehydrate through the shared seam.** `EditableEntry` implements `DehydratesState`;
  the panel save calls `dehydrateState($value, $record)`, and an entry class that still overrides
  `formatForSave()` keeps working. `EditableEntry::rules()` accepts a Closure, and its duplicate
  `permission()`/`getPermission()` are gone in favour of the inherited `HasAuthorization` ones (same behaviour).
- **`TextInputColumn` takes Closures where its neighbours do.** `helperText()` comes from the shared
  `HasHelperText` concern and accepts a Closure; `required()` accepts a Closure asked per record.
- **A column's `getDescription()` returns text.** It takes the row (`getDescription(?Model $record = null)`) and
  returns the resolved string — a Closure is called with the record, and answers null without one — instead
  of handing back the stored Closure. `getDescriptionPosition()` is new.
- **A widget's `heading()` and `description()` accept a Closure**, asked when the widget renders. A widget class
  that declares `protected ?string $heading = '…'` keeps working.
- **`BooleanColumn`, `IconColumn` and `IconEntry` share one set of true/false setters.** `trueIcon()`,
  `falseIcon()`, `trueColor()` and `falseColor()` come from `InteractsWithBooleanState` on all three: each takes
  an enum or a string, and null restores the default. `IconEntry` now accepts the `Icon` and `Color` enums too.
Each one still works and raises a PHP deprecation notice (`E_USER_DEPRECATED`) once per request, and each is
removed in 3.0.

- `Action::getRenderData()` — use `toButtonRenderArray()`.
- The `NyonCode\WireCore\Actions\Concerns\HasColor` trait — use `NyonCode\WireCore\Foundation\Concerns\HasColor`.
- The `HasButtonStyles` action trait, which no action uses any more.
- `TextComponent`, `SelectComponent`, `BooleanComponent`, `DateComponent` and `RelationComponent` under
  `NyonCode\WireCore\Core\Components` — nothing extends them; they are removed without a replacement.
- `TextInputColumn::url()` (the URL input type) — use `type('url')`. In 3.0 `url()` on a column makes its cell
  a link, as it does on every other surface.
- `toggleable()->hidden()` (or `->visible(false)`) on a column to start it unticked in the picker — use
  `toggleable(isToggledHiddenByDefault: true)`. In 3.0 `hidden()` takes a column out of the table on every column.
- `Column::getTextWeight()` — use `getWeight()`, the getter an infolist entry already had.
- `Action::hideLabel()` and `Action::onlyIcon()` — use `hiddenLabel()`, the name every labelled component uses;
  `Action::isHideLabel()` — use `isLabelHidden()`. `iconButton()` stays: it changes the button's shape, not only
  its text.
- `Repeater::emptyLabel()` and `Repeater::getEmptyLabel()` — use `emptyStateHeading()` and
  `getEmptyStateHeading()`.
- A widget's `pollingInterval()` and `pollingOnlyVisible()` — use `poll()` and `pollOnlyVisible()`, the names a
  table uses.
- `EditableEntry::formatForSave()` — use `dehydrateState()` (override `castStateForSave()` for a control's own cast).
- `TextInputColumn::getSaveOnBlur()`, `getSaveOnEnter()` and `getLiveValidation()` — use `shouldSaveOnBlur()`,
  `shouldSaveOnEnter()` and `hasLiveValidation()`.
- `Action::doesRequireConfirmation()` — use `isConfirmationRequired()`, the getter that pairs with
  `requiresConfirmation()`.

### Fixed

- **A picker or dropdown closed and reopened quickly no longer logs "Uncaught (in promise)".** Alpine cancels a leave transition that is interrupted by showing the element again, and rejects its promise with a marker it catches and ignores — a tick later. Reopened inside that tick, the browser reported the rejection as an unhandled error. Nothing broke, but the console filled and any check for a clean console failed. The core bundle now marks exactly that rejection as handled; every other unhandled rejection is reported as before.
- **Footer totals over a paginated table count every filtered row.** Once the page's rows were fetched, the
  `query`-scope totals ran over that one page: a sub-row column's grand total added up only the children of the
  parents on screen, and a parent column's total read zero past the first page. An expanded parent's
  panel also showed the sub-row grand total, counted over that parent alone; it now shows only its `subRows`
  summaries.
- **A modal footer action with no colour is neutral.** `ModalFooterAction` defaults to gray, but a filled one was
  drawn with the modal submit's colours, whose gray is the primary accent, so "Save & Close" beside "Save" read
  as a second primary button. A gray, `secondary` or unknown footer action now draws the neutral footer button,
  filled or outlined. The modal's own submit still turns a gray action primary, on purpose.
- **"Informational" is one colour.** A callout or alert given a hue it does not own (`purple`, `primary`, a typo)
  fell back to a fixed blue while `info` itself was cyan. The fallback is now the `info` role, so
  `wire-core.colors.info` moves both. A `gray` callout is gray instead of blue.
- **Colour odds and ends.** A toast action coloured `danger` is danger instead of the toast's own colour, a
  `Rating` coloured `secondary` is gray instead of amber, and a focused `ToggleColumn` rings in `primary` instead
  of a literal blue.
- **Field errors, the unread count and the page banners follow the colour roles.** A rejected field's border,
  ring, message and required asterisk, the notification bell's unread count, the remove and delete controls, the
  unsaved-draft and impersonation banners and a few status lines were literal `red`, `amber` and `green` classes,
  so re-pointing `danger`, `warning` or `success` in `wire-core.colors` repainted the buttons and left them as they
  were. They are drawn in their role now, through one status palette, and look the same with the shipped roles.
  Three small visible changes come with it: an inline cell that saved, a `TextInputEntry` that saved and
  `Primitives::successCheck()` are drawn in `success` (emerald) instead of a literal green; the remove buttons of
  `KeyValue` and `FileUpload` take the same `-600` hover as every other remove; and the media manager's error strip
  uses the alert shades.
- **A rejected field shows its border in dark mode, and in any role.** The error border sat on top of the control's
  own `dark:border-gray-600`, which won in dark mode, so a field with an error had no coloured border there at all.
  In light mode it won only by luck of Tailwind's ordering: `red` and `rose` sort after `gray`, but a role pointed at
  `amber`, `cyan` or `emerald` lost to it as well. A field's error border, ring and switch track are now marked
  important, so they win in both modes whatever the role.
- **No deprecation notice per coloured render.** About thirty call sites asked a colour resolver as
  `HasColor::getX()`, a static call on the trait itself, which PHP 8.1 deprecated. They ask
  `Foundation\View\Palette`, as Blade views are meant to.
- **A file an action returns is downloaded, and the toolbar's Export button exports.** A callback returning `response()->download()`, `streamDownload()` or `Storage::download()` had its file thrown away on every surface — row, bulk and header actions, a modal submit, a confirmed halt, a standalone `WithActions` host — and a returned `RedirectResponse` was not followed. `ExportAction` had no callback at all; it now asks for one of its formats and downloads through `exportTable()`.
- **An echoed action draws its button.** `Action` and `ActionGroup` are `Htmlable`, but `toHtml()` returned an
  empty string, so `{{ $action }}` and an action given to an empty state's `actions()` drew nothing while
  `render()` drew the button. `toHtml()` now returns what `render()` does. The button calls `mountAction()` by
  name, so its click runs only on a host that declares the action, such as `actions()` on a `WithActions`
  component.
- **`AuditTrailAction` shows the record's history.** It opened an empty slide-over asking *Are you sure you want
  to perform this action?* with a Confirm button, because nothing filled the modal and an empty modal is a
  confirmation. It now draws the row's audit entries, newest first, read-only with only a *Close* button. The
  body comes from the new `->modalContent()` on every action: any `Htmlable`, or a Closure given the record,
  shown in a read-only modal (a form beside it keeps its submit). The trail names each actor the way the audit
  log screen does, and no longer fails where `wire-core.audit.user_model` is not a class: it shows *Unknown
  user* with the key instead of calling a deleted user *System*.
- **Restoring a form draft no longer loses what is typed straight after.** The draft reached the server a
  roundtrip after it appeared in the form, and the answer was written over anything typed in between; a save sent
  in that moment wrote the draft instead of what was on screen. The form is inert until the restore is answered.
- **Picking or clearing a form `Select` or a table filter no longer throws in the browser.** Since 2.10.0 every
  combobox that holds its own value (a `Select` bound to a Livewire property, a select or ternary filter, a column
  filter) called a hand-off that only an editable table cell has. Every single pick and every clear logged
  `commit is not a function`. The value was saved all the same; the console is now clean.
- **Saving and leaving at once no longer fills the console with errors.** A save still in flight when the
  page changed was morphed over the old page after Alpine had torn it down, and every component with state on it
  threw from a binding (`display is not defined` from the time wheel, `typing is not defined` from the date
  picker). Nothing was visible, the tree was already out of the document. Core now skips initialising the clone
  of an element that has left the document, so a late answer finishes with nothing to evaluate.
- **Escape closes the mobile menu from an empty filter field.** The field above the admin menu kept every
  Escape for itself, so a keyboard user whose caret was in it could not close the drawer. A filter with text in
  it is still cleared first; an empty one lets Escape through.
- **Inline edits, row drags and board moves work on PostgreSQL over a joined table.** A table sorted or filtered
  by a relation reads through an outer join, and PostgreSQL refuses `FOR UPDATE` over one, so the write failed on
  that database only. The lock now names the model's own table there.
- **A grouped `CheckboxList`'s bulk toggles and chips see the grouped options.** With the options given only
  through `groups()`, *Select all* selected nothing and the chips stayed empty. The toggles and chips also lost
  every option whose key is a number, because a ticked box writes `"1"` and the list compared it with `1`.
- **Choice field details.** A multiple `Select` labels its selection from one evaluation of its options instead
  of one per value. A `BelongsToSelect` search applies its 50-row limit after the scope and the search term, and
  a `MorphToSelect` shows the error of either half of its pair. A `CheckboxList`'s bulk toggles leave disabled
  options as they are.
- **A form save is one unit.** The record, its relationship rows, the fields that save themselves and
  `afterSave()` now run in one transaction, and a failure anywhere also deletes the files stored for that save.
  The optimistic lock reads the row under `lockForUpdate()`, so two saves can no longer both pass it.
- **A nested repeater validates and saves at its own depth.** Its children's rules landed one level up, so a
  required child always failed, and a `FileUpload` in a nested row was saved as a pending upload.
- **`Tags::relationship()` works.** It loads the chips from the record and syncs the relation after the save,
  creating a row for a new title unless `allowNew(false)`.
- **`requiredIf()`, `requiredUnless()` and `visibleWhen()` match across value shapes.** A condition on a
  select's key held for the loaded `5` and failed for the `"5"` the browser sends back; an enum also matches its
  backing value. `0` still never matches `false`.
- **A `ManagePage` create modal stores locked fields at their defaults** instead of `null`.
- **A keyboard shortcut runs one action.** `mod` is Ctrl or Cmd, one key press runs only the first button that
  answers, and a row action's shortcut fires only on its own row and never from a text field.
- **Exports read sorted queries without losing or repeating rows.** `chunkById()` over a query sorted by
  anything but the key skipped and repeated rows. Exports, `Table::chunk()` and a bulk action over an
  all-matching selection now keep the sort and visit each row once.
- **A cached table's cursor pages are cached by cursor.** Every cursor page was served page one.
- **A relation join keeps the developer's `select()` and aggregates**, and the tenant filter is qualified
  against the model's table so a joined query stays unambiguous.
- **Sortable.** The saved column order applies to every render of the table, including a data region that
  re-renders on its own, and a hidden column keeps its place when the visible ones are dragged. Only record
  rows are draggable, not sub-rows or their nested tables. A focused handle moves its row with ArrowUp and
  ArrowDown, and every `wire:poll` modifier pauses while dragging. A slice with null or repeated positions
  renumbers the whole set instead of overwriting rows outside it, and a malformed drop is refused before any
  hook runs. The reorder toggle carries `aria-pressed`, a translated label and a `reorder-toggle` hook.
- **A board drop renumbers a lane in one statement** under a row lock, unless the model is observed, in which
  case the siblings are saved one by one as before so their events still fire.
- **Table scripts.** Two tables over the same records each open their own row menu, a live table leaving a
  broadcast channel no longer cuts off the others on it, and pinned columns are re-measured on a page reached
  with `wire:navigate`.
- **Signature pad and time pickers release their window listeners** when they leave the page.
- **Plugin hooks registered while serving a request no longer pile up under Octane**; they are dropped when the
  request ends. The button palette memo is flushed too.
- **The audit log never aborts a save and never records too much.** A failed audit write is reported instead of
  failing the user's save, and a filter that leaves no columns records nothing instead of every attribute.
- **Smaller core fixes.** Array-form model casts resolve, an empty numeric or date input becomes `null`, a
  literal dotted state key is written and forgotten where it is read, `MetadataCache::flush()` forgets what it
  stored, piping a stage onto a default action pipeline keeps the default stages, and an unsaved model's key no
  longer throws a `TypeError`. `BarChartWidget::percentageFor()` takes an optional `$ceiling`, so a closure
  series runs once per render instead of once per bar.
- **Fewer queries.** List tab counts run in one query, the admin menu is built once a request, the users list
  loads roles and teams with the page, company roles and a person's teams are read once a request, a settings
  group is read from the cache once a request, the audit table's schema is asked once, an export's summary
  totals are batched, a relationship select loads its options once, and the field behind a state update is
  looked up once per request.
- A column description that happened to name a PHP function (`->description('date')`) was called as one
  instead of being shown; only a Closure is called now.
- A `color()` Closure on a badge, icon, tags or poll column answers per row; the state-colour fallback used to
  ask it without the record.

## [2.10.13]

### Fixed

- **A large table re-renders without stalling the browser.** `wire-table-columns.js` measured the pinned
  column offsets after every morph, but `morph.updated` fires once per element the morph touched. Each call
  queued its own pass over the whole document, so a re-render was quadratic in the size of the page, even on
  a table with nothing pinned. On an editable grid of 50–100 rows × 20 columns, changing the page size took
  2.5–9 s in the browser. The passes are now coalesced into one per frame, which brings that down to 1.2–2.8 s.
  The offsets come out the same.

## [2.10.12]

### Fixed

- **A disabled action is disabled without a record too, and never runs.** A header or page action marked
  `disabled()` (a bool or a record-less closure) rendered as an enabled button, because the button asked
  `isDisabled()` only when it had a record. And no path to the callback asked it at all, so clicking a disabled
  button, row actions included, ran the action. `mountAction()` and the shared action pipeline now refuse a
  disabled action, so a modal whose action became disabled while it was open no longer runs it either. So
  does the component-action runner behind a widget's field actions and the palette, which no longer lists one.
- **Disabled actions render inert on every surface.** A disabled action with a `url()` rendered as a live link
  that still navigated; it renders as a disabled button now. Table header and bulk actions ignored `disabled()`
  altogether; they render disabled too, and a disabled header, bulk or row action no longer opens its modal.

## [2.10.11]

### Fixed

- **The passkey sign-in button works in Safari.** On the sign-in screen, pressing *Sign in with a passkey* in
  Safari did nothing. No sheet opened, no message appeared, and the button stayed greyed out until a reload. The
  screen keeps an autofill (conditional) passkey request open on the e-mail field. The button aborted that request
  and started its own straight away, and WebKit dropped the new request while it was still cancelling the old one.
  `wirePasskey` now waits for the aborted request to settle, for at most 1.5 s, before it starts its own ceremony.

## [2.10.10]

### Fixed

- **A sheet opened inside a modal dims the modal and looks like the modal.** On a phone, a `DateTimePicker`,
  `TimePicker`, `Select`, `Tags`, dropdown, action group or table filter opened from a modal slid its sheet over
  an undimmed modal: the sheet's backdrop sat below the modal's layer while the sheet sat above it. In dark mode
  the two ran together. Every sheet backdrop now sits on the modal's layer, with the modal's own tint and blur.
  The sheets also share the modal sheet's chrome. The touch wheel (`->touchOnMobile()`) lost a stray frame, and
  the grabber no longer paints square corners over a sheet's rounded top. `MobileSheet::BACKDROP` and
  `MobileSheet::SURFACE` hold these classes for a sheet of your own.
- **An icon has one size.** A hundred shipped views passed a size in `icon()`'s class argument as well as its
  size argument, so the `<svg>` carried both (`class="w-4 h-4 h-6 w-6"`) and the stylesheet's rule order picked
  the winner. Where the view asked for a larger icon it happened to win; where it asked for a smaller one it
  lost. A toggle's on/off icon is now the intended 12px, and an `xs` radio or checkbox-list choice icon, a hint
  action's icon and a text or list entry's icon are 14px. Every other icon keeps the size it already rendered at.
- **The touch wheel shows a date in the field's display format.** Below the breakpoint, `->touchOnMobile()`
  wrote the picked value in the browser's locale (`11/28/2026`, `28. 11. 2026`), while the desktop trigger of
  the same field read `28.11.2026`. The wheel now uses the same `displayFormat()`, or the configured
  `wire-forms.date_format` / `datetime_format` / `time_format`, as the desktop trigger. Only when no format is
  configured does it still fall back to the locale.
- **The touch wheel keeps a datetime inside its daily window.** With `->minTime()` / `->maxTime()` on a
  date-and-time picker, the phone wheel still offered all 24 hours. An empty field opened late in the evening
  and confirmed with Done stored a time the desktop list never shows (`23:45` under a 06:00–18:00 window),
  which the server then rejected. The wheel now offers only the hours inside the window, opens an empty field
  on the first allowed slot, and is rebuilt when the window changes.

## [2.10.9]

### Fixed

- **A reactive field in a page's action modal reacts.** `afterStateUpdated()` on a `->live()` field ran in a
  table's action modals and nowhere else. On a panel page's header actions, and in any `WithActions`
  component, the value changed and nothing else happened, with no error to say so. The same went for
  `validateLive()`, and for a field inside a repeater in such a modal. Both hosts now map a changed path to
  its modal form in one place. That place also answers for a modal still open behind a stacked one, which the
  table only did for the top modal. A halt form's `validateLive()` fields now validate as they change on a
  page too.
- **`Placeholder`, `Html`, `Alert` and `ViewField` closures receive `$get`, `$set` and `$state`.** They did not
  implement the state accessors, so `content(fn ($get) => …)` or `visible(fn ($get) => …)` on one of them died
  on "Unable to resolve dependency [Parameter #0 $get]". Display components now resolve them against the same
  bag a field beside them does: the form, the repeater item, or the action modal.
- **`validate-wire-component` no longer flags a rollup column.** `TextColumn::make('clients_count')->counts('clients')`
  was reported as an unknown attribute that would render blank. A rollup is now checked for its relation, and a
  rollup over a relation the model does not have is an `unknown-relation` error.

### Added

- **`validate-wire-component` checks action forms and pages.** Every action's modal form is built and its fields
  checked: a table's row, bulk and header actions, a page's header actions, a component's own `actions()`,
  actions inside a group, and each wizard step. Findings are targeted to the field, and `actionForms` counts
  what each form held. A page with only actions is inspected (`kind: actions`) instead of being refused. New
  arguments: `record`, a key set on a view or edit page's `$record` before it is built, and `action`, to check
  a single action. A builder or an action form that throws while it builds is now one `build-failed` finding
  against that target, and the rest of the component is still checked. Each form is built against the context
  its host hands it (a table row for a row action, a selection for a bulk action, the page's record for a
  page's actions). A form that throws because that record is missing is a `needs-record` warning, not an error.

## [2.10.8]

### Fixed

- **A right-click on the text of a `recordUrl()` cell opens the row's menu.** The record url wraps every plain
  cell in a link, and the row controller left any link inside a row to the browser — so the row's context menu
  answered only in the cell padding and a wide name column was nearly all link. The record link now carries
  `data-record-link` and the context menu (right-click and a long press) treats it as the row; a click still
  follows it, and a link a cell draws itself keeps the browser's menu.

- **A name that is already text is no longer title-cased into its label.** A component given no `->label()`
  fell back to `Str::headline()` of its name, which capitalises every word — `Section::make('Pro montážníky')`
  was headed "Pro Montážníky", a heading nobody wrote, and every translated string used as a name read the same
  way. A name with a space in it is now kept as written, only its first letter raised. Identifiers
  (`plan_period`, `sendReminder`) are humanised as before.

### Added

- **How a name becomes a label is the application's to choose.** One owner, `Foundation\Support\NameLabel`,
  now answers the fallback for fields, layouts, actions, modal footer actions, columns, filters and import
  columns, which each used to call `Str::headline()` themselves. `wire-core.labels.from_name`
  (`WIRE_LABELS_FROM_NAME`) picks the style — `headline` (default: "Plan Period"), `sentence` ("Plan period")
  or `name` (as written), also as the `Foundation\Enums\LabelStyle` enum — or names an invokable class that
  decides every label; `NameLabel::using(fn (string $name) => …)` does the same at runtime. An unknown style
  throws `LabelStyleException` rather than falling back.
- The docs for `Section` and `Fieldset` said a named section or fieldset draws no heading from its name. It
  always did; they now say so.

## [2.10.7]

### Fixed

- **A row button that opens a modal from its callback shows the modal.** Livewire 4 targets the island a
  button sits in, so a click in the table's `data-region` answered with the rows alone. A button whose action
  has a modal carries `wire:island="action-modals"`; one whose action has none and opens a modal from its
  callback (`openActionModal()` to the editor for the record's kind, `mountAction()`) does not, so the frame
  was mounted and nothing drew it: the click looked dead and the modal appeared with the next request. On a
  stacked mobile card every behaviour-only record action is such a button. `Actions\Support\ModalIslandHook`
  now queues the `action-modals` island beside the one the call targeted whenever that call mounted a frame —
  for a table and for a standalone `WithActions` host with islands of its own alike. The targeted island still
  renders, so a callback that also wrote rows is not left stale. Opening the modal without re-rendering the
  rows stays the button's choice: `->extraAttributes(['wire:island' => 'action-modals'])`.

## [2.10.6]

### Fixed

- **The bulk bar is back above the rows on a phone.** Since 2.10.5 it was pinned to the bottom edge below
  `sm`, where it floated over the records still being ticked and slid under an application's own bottom
  navigation bar (`z-30` under its `z-40`), hiding every action. It now sits above the rows at every width,
  as before. The pinned bar is opt-in: `Table::bulkBarAtBottomOnMobile()` or
  `wire-table.defaults.bulk_bar_at_bottom_on_mobile`, and `--wire-table-bulk-bar-offset` lifts it above a
  bottom bar of the application's own. The classes come from `LayoutRenderPlan::$bulkBarMobileClass`.
- **A right click outside an open panel closes it.** Every floating panel closed on `@click.outside` only, and
  a right click fires no `click`. So a `SelectColumn` list stayed open while the right click opened the row's
  context menu beside it, and the same went for the action group, the toolbar's filter and column panels, the
  column-filter popover, the date and time pickers, the builder's block menu, the tenant switcher and the
  admin top bar. Each now carries `@contextmenu.outside` with the same expression as its click twin.
  `tests/Integration/PanelsCloseOnRightClickOutsideTest.php` holds every view to it, and
  `workbench/scripts/verify-contextmenu-outside.mjs` checks it in a browser.

## [2.10.5]

### Changed

- **A page where no record has sub-rows drops the expander column.** With `subRowsHideWhenEmpty()` or
  `subRowsVisible()`, a page whose records all lost their sub-rows kept an empty column down the left, with a
  master chevron above it that opened nothing. The page now decides the column once
  (`Table::showsExpanderColumnFor()`, `ShellRenderPlan::$hasExpanderColumn`), from the per-record answers the
  chevrons already ask, and the header, the filter-row cell, every row, the footer, the group subtotals and
  every full-width colspan follow it. A table without either condition is unchanged. The view menu's
  "Expand on every row" switch stays. With `rowPartials()`, a write whose row may be the one deciding the
  column renders the data region instead of the row.

## [2.10.4]

### Fixed

- **Sub-row actions under a parent without sub-rows are refused.** A parent whose panel is never drawn —
  rejected by `subRowsVisible()`, or childless under `subRowsHideWhenEmpty()` — refuses its children's actions,
  so a forged sub-row key cannot reach them.
- **`subRowsExpandable(false)` is always open.** Documented as "always open, no toggle", it removed the toggle
  and left the baseline collapsed, so every panel stayed shut with nothing to open it. Every row with sub-rows
  is now expanded, and `toggleRowExpansion()` / the expand-all methods are ignored on such a table. The footer
  and group-subtotal rows kept their expander spacer only while the toggle existed, so they sat one column to
  the left of the rows; they now follow the expander cell the rows always draw.
- **A `subRowQuery()` that returns nothing.** A callback that mutates the builder without returning it worked
  for the eager load and the empty-row count but threw a `TypeError` from `getSubRowsQuery()` — the path a
  sub-row action, an active sub-row filter and "show all" take. The builder it was handed is now used.
- **`executeTableActionWithData()` honours an inactive row's lock.** `executeTableAction()` and
  `openActionModal()` refused a row whose `rowInactive()` withholds its actions; the form-submit entry point
  did not, so a direct call with data ran the action anyway — on the row, or on a sub-row under it.

## [2.10.3]

### Fixed

- **Sub-row actions run.** `Table::subRowActions()` drew buttons that called a bare `mountAction('name')`, a
  method a table host does not have, so an action on a child row did nothing but fail. The buttons now call
  the row action entry points (`openActionModal` / `executeTableAction`) under a `Support\SubRowKey` — the
  parent row's key and the child's (`SubRowActionClickResolver`) — and the host answers such a key from
  `subRowActions()` only, with the child found through its parent (`Table::findSubRowRecord()`: the table's
  own lookup, then `getSubRowsQuery()`). Modals, forms, halts and confirmation work as on a row; a key outside
  the table's query, under another parent or under a row whose `rowInactive()` withholds its actions is
  refused. One name used on both surfaces runs the action of the surface that was clicked.

## [2.10.2]

### Fixed

- **An outlined modal footer button takes its colour.** `ModalFooterAction::make()->color('yellow')->outlined()`
  drew the neutral grey button whatever colour was asked for — in a table's action modal and in the
  `WithActions` modal host alike. It now has the border and text of `HasColor::getOutlinedClasses()` on the
  panel's surface; the neutral outlined button looks exactly as before. Both views read the classes from one
  owner, `ButtonPalette::modalFooterAction()` (`HasColor::getModalFooterActionClasses()`).

## [2.10.1]

### Fixed

- **A halt raised from a row button now opens.** The row buttons sit in the table's `data-region` island,
  and a click there answers with that island alone — while the halt modal is drawn outside it. A row action
  with no modal of its own that halted set the halt state and sent nothing that draws it, so the click
  looked dead and the modal appeared only on some later full render. Raising a halt now renders the host
  (`Actions\Support\HaltRender`), on a table and on any `WithActions` host alike; a row action that does
  not halt still answers with the island alone.
- **`Radio::colors()` / `CheckboxList::colors()` take a `Color` case**, as `color()` always did. The case
  reached the view as given and failed the render with a `TypeError`.

## [2.10.0]

### Added

- **Column filters you can ask more than one question.** A filter can offer a choice of comparison —
  `->operators()` on any filter, `->filterOperators()` on a column: contains, does not contain, is, is not,
  starts with, ends with, is any of, is none of, greater / less than, is empty, is not empty — from one
  vocabulary, `FilterOperator`. The state becomes `{value, operator}`, goes into the URL (`…_op`) and saved
  views, and the chip says how it compares ("Email: does not contain gmail"). The negatives keep rows with
  no value, and across a relation they mean "no related record matches" (`whereDoesntHave`), never "has one
  that does not". "Is empty" on text also matches `''`. A single-date filter compares by day: is on, is
  before, is after.
- **Header filters in a popover.** `Table::columnFilterLayout(ColumnFilterLayout::Popover)` (or
  `wire-table.defaults.column_filter_layout`) puts a funnel beside each filterable column's label instead of
  the always-open filter row. It is marked while the column is filtered and opens that one filter —
  operator, value, Clear — in a panel sized for the filter, a bottom sheet on a phone. The row stays the
  default.
- **Counts and value lists.** `SelectFilter::withCounts()` / `->filterWithCounts()` shows how many records
  each option would leave ("Admin (3)"), counted under every other filter and the search but never under
  its own. `optionsFromColumn()` / `->filterAsValueList()` takes the options from the column's own distinct
  values, most common first — in the panel, the header and a query builder's fields alike. The counts are
  kept between requests for one viewer on one database, under the table's write generation, so a write
  through the table retires them at once and `wire-table.defaults.facet_cache_ttl` (60 s) bounds a write
  made elsewhere; ticking a row or saving a cell no longer runs a GROUP BY per counting filter.
- **Date presets.** `DateFilter::presets()` / `->filterPresets()`: today, yesterday, last 7 / 30 days, this /
  last week, month, quarter and year. The state stores the preset's name, so a saved view or a shared link
  of "last 7 days" stays relative; the dates are worked out when the query runs, in `->timezone()`.
- **Date filters use the forms pickers.** A single date is the forms `DateTimePicker`, a range the
  `DateRangePicker` (one box, two months, the presets beside them; on a phone the two pickers with the
  presets as chips) — in the header, the column popover and the filter panel alike, instead of the browser's
  date inputs. `DateRangePicker::rememberPreset()` writes the picked preset's key beside the two ends, which
  is how a filter keeps "last 7 days" relative.
- **Sheets move like iOS sheets.** One gesture for every sheet (`x-sheet-dismiss`, now `sheet.js`): grabbed
  anywhere in its top 56px; a list taller than half the screen opens at a medium height and is pulled up to
  92 % (`data-sheet-detents`), settling back on medium before it closes; a drag down on a list scrolled to
  its top moves the sheet; it rubber-bands past its largest height, the backdrop fades with the pull, and
  it rises above the iOS keyboard. A sheet with a search opens at the large height and keeps it as the results narrow, the search pinned under the grabber. A sheet keeps at least 1rem below its last row, and a list in one is
  inset from the screen's rounded corners.
- **A select in a column popover opens the touch list on a phone** — full height, with search — instead of
  a dropdown floating over the sheet it was opened from.
- **Filter from a cell.** `Table::cellFilterMenu()`: right-click a cell of a filterable column for "Only
  this value" and, where the filter can exclude, "Exclude this value". The value is read from the record on
  the server, not from the formatted cell. A row with its own context menu keeps it.
- **Conditions with AND / OR.** `QueryBuilderFilter::make()->constraints([...])`: conditions combined with
  "all of" / "any of", and groups of them one level deep. Every condition is one of the filters you list,
  so it compares exactly as that filter does anywhere else. A tree holds at most 50 conditions, with text
  values cut to 1000 characters and multiple choices to 100.
- **A deferred filter panel, and where it sits.** `Table::deferFilters()` applies the panel on an Apply
  button instead of on every change: its controls — the query builder's fields and groups included — edit a
  draft (`tableState.filterDraft`), so a page, a sort or a poll in between narrows nothing. `Table::filtersLayout()` draws it in the toolbar dropdown (default),
  above the rows, or above the rows behind a toggle (remembered per browser); `filtersFormColumns()` lays
  it out in up to four columns.
- **Resize and pin columns.** `Table::resizableColumns()` puts a grip on each header edge (drag, double-click to
  reset, ←/→); `Column::pinned()` and the user's own pins through `Table::pinnableColumns()` keep columns — and
  the selection checkboxes — at the start while the table scrolls sideways. Widths and pins (`columns.widths`,
  `columns.pinned`) travel with the remembered layout and saved views.
- **Paste a block from a spreadsheet, copy rows out.** With `fillHandle()`, tab-separated cells pasted into an
  editable cell land down the rows and across the fillable columns in one `fillTableCells()` request, every
  cell meeting the same server rules as a fill. In a keyboard-driven table, Ctrl/⌘+C copies the selected rows
  (or the focused one) as a block. A fill with several entries for one column now reports every row.
- **Take a delete back.** `->undoable(int $seconds = 10)` on an action turns its notice into *Deleted 2 records ·
  Undo* when the records were soft-deleted; Undo restores them (asking the `restore` policy) for the table and
  user that deleted them, through a one-use token — the keys never reach the browser.
- **Edit many records at once.** `BulkEditAction::make()->fields([...])` sets the same value on every selected
  record. Each field sits behind its own *Change …* switch, and only the switched-on fields are written; records
  are saved one by one through Eloquent, and a record a policy's `update` refuses is skipped and counted in the
  notification.
- **Shared saved views.** `Table::shareViews()` lists views published for everyone beside a user's own,
  marked with a group icon; the argument says who may publish and delete them (`true`, an ability, or a
  closure). Each endpoint checks this again on the server. It needs a store with an "everyone" — the database
  preference driver (`SharesViews`).
- **Sign in as somebody else.** `wire-module-users.impersonation`: *Sign in as* on the users list and *Back to my
  account* in the top bar, for holders of `users.impersonate`. Off by default; never as yourself, a super-admin
  only by a super-admin, never chained; `ImpersonationStarted` / `ImpersonationStopped` events for an audit trail.
- **Drafts of unsaved form input.** A panel form page that returns `true` from `remembersDraft()` keeps unsaved
  input in the browser (per page, record and user) and offers it back after a reload or a crash. Off by
  default, because it is plain browser storage.
- **Table helpers for tests.** `Livewire::test()` gains `searchTable()`, `sortTable()`, `filterTable()`,
  `resetTableFilters()`, `selectTableRecords()`, `callTableAction()`, `callTableBulkAction()`,
  `assertCanSeeTableRecords()`, `assertCanNotSeeTableRecords()` and `assertCountTableRecords()`.
- **Dialogs are bottom sheets on a phone.** `wire-core.modals.mobile` (`'sheet'` by default,
  `'full-screen'`, `'dialog'`) decides how a dialog presents below the mobile breakpoint when the action
  does not say; `->dialogOnMobile()` keeps the floating card. A sheet carries the grabber and is pulled
  down, or flicked, to close. A desktop slide-over still becomes a sheet only when asked.

- **`SelectColumn` is the same control as a form's Select.** The cell draws the shared combobox, bound to the
  cell's own write (every pick still goes through `updateTableCell()`), with `->searchableOptions()`,
  `->multiple()` (written once, as the list closes), `->createOptionForm()` / `->createOptionUsing()` (the new
  option lands in the row it was created from), `->selectablePlaceholder()`, and the shared `->native()`,
  `->nativeOnMobile()` and `->touchOnMobile()`. The list is drawn once per table and cloned by the first cell
  opened, and the cell is a skeleton filled per row, so a column of selects costs no view render per row. A
  pasted label is read as its option, and copied rows carry the labels.

- **The account menu and the collapse button can sit at the foot of the admin menu.** `wire-admin.layout.user`
  and `wire-admin.layout.rail_toggle` take `'topbar'` (today's place, the default) or `'sidebar'`, on their own,
  or per layout with `user-placement` / `rail-toggle-placement`. The account menu opens upwards there and keeps
  the application's entries and every package's (profile, sign-out); in the rail it is the avatar on the icons'
  axis. ⌘B is bound once for the page, so it works wherever the button sits. An unknown value throws a
  `ChromeSlotException`.

### Changed

- **A filter's `visible()` / `hidden()` and an action's are one implementation**, `Foundation\Concerns\HasContextualVisibility`,
  instead of two copies. `Filter::isHidden()` takes the same optional context as an action's, and the filter's
  `$hidden` / `$hiddenCallback` properties are protected now, as an action's always were — set them through
  `hidden()` / `visible()`.
- **`DateFilter`'s "before / after" wording comes from `FilterOperator::dateLabel()`**, the operator vocabulary's
  own, rather than a map inside the filter. The render plans' host is described by a `HostsTableShell` contract.
- **`DatePreset` lives in wire-core**, as `NyonCode\WireCore\Foundation\Enums\DatePreset` (it was added to
  wire-table earlier in this release), so a date field or a widget can name the same ranges.
- **A PDF export reads its rows in chunks and stops at `wire-table.export.pdf_max_rows` (5000)** with an
  `ExportException` that says to use CSV, instead of loading every model at once and running out of memory.
  CSV and spreadsheets still stream any size.
- **The page behind a dialog no longer scrolls.** One counted page lock (`x-scroll-lock`,
  `window.wireScrollLock`) for every overlay, released when the server's re-render removes the dialog; the
  admin drawer uses it instead of `overflow-hidden` on `<body>`, which iOS Safari ignores.
- **Dialogs fit a phone's real screen.** `dvh` instead of `vh` (an `85vh` sheet put its own footer under
  Safari's toolbar), safe-area padding on edge-to-edge footers, and `viewport-fit=cover` in the admin
  layouts so the safe-area insets are no longer always zero.
- **Where the focus lands when a dialog opens.** Not on the close button: a field (desktop), the dialog
  itself (touch — no keyboard over a sheet nobody has read), and Cancel in a confirmation, so an Enter out
  of habit does not run the thing being confirmed. The close button's ring shows for keyboard focus only.
- **On a phone the bulk-action bar rides the bottom edge**, above the home indicator, where the thumb is.
- **"Does not equal" keeps rows with no value.** `TextFilter::operator('!=')` was one `!=` clause, which
  drops NULLs.

### Fixed

- **Shared saved views were never shown.** The documented "row with no user" was neither listed nor loaded for
  anybody signed in; `Table::shareViews()` now lists and applies them.
- **A team member can change the e-mail address they sign in with.** The rule that keeps a team's manager
  off somebody else's credentials applied to everyone without the global ability — their own included —
  and the profile reported a save it had dropped.
- **Listing an installed module in `wire-core.plugins` no longer stops the application booting**; the same
  class under the same id is taken as already registered. Another class claiming the id is still refused.
- **A date filter compares across a relation** — `DateFilter::make('customer.created_at')->operators()`
  used the dotted name as a column; "is not on" and "is empty" across it are `whereDoesntHave`.
- **A day read in another timezone than the stored one** (`->timezone('Europe/Prague')` over UTC
  timestamps) is the range of that day's moments, not `DATE()` of the UTC value, so a row from 23:30 lands
  on the right day.
- **One Escape closes one panel.** A sheet opened from a column's filter (the touch list) and the filter
  itself closed together; every dropdown now leaves itself open when something inside it took the key, and
  returns focus to its trigger when it closes.
- **A sheet fits above the iOS keyboard** — its height is taken again from what the keyboard leaves
  visible, so a search at its top stays on screen. With "reduce motion" on, sheets fade in place instead of
  sliding.

- **Choosing an item from a row's context menu no longer closes the browser tab in Safari.** The menu
  item called `close()`, and inside the row menu, which has no dropdown around it, that name resolved
  to `window.close()`. Chrome ignores it; Safari on iPadOS closed the tab. The row controller now has
  its own `close()`, and a menu item never calls the window's.
- **A panel filter the query planner cannot express is applied.** It was silently dropped unless it also
  had a query callback or a range shape.
- **A range header filter starts with its keys.** Its state began as `null`, and binding into `.from` of
  `null` threw in the browser. Clearing a filter restores its empty slot instead of removing it.
- **Escape that a control inside a dialog consumed** — closing a select, a dropdown, a date picker — no
  longer closes the dialog too.
- **Two stacked dialogs no longer share a title id**; each has its own, plus `aria-describedby`.

### Security

- **A forms `Select` or `Radio` with a literal array of options only accepts those options.** The implicit
  `in:` rule covered enum options alone, so a forged submission could store any value in a field that offered
  three. It now covers a literal array as well; options from a closure, a remote search and a
  `createOptionForm()` stay unconstrained, and a rule of your own still replaces it.
- **An inline `SelectColumn` write must be one of the options.** The server took whatever value the browser
  sent; a forged `updateTableCell()` could store anything in the attribute. It now refuses a value that is not
  an option (and an empty one unless `->selectablePlaceholder()`), the cell rolling back with the message.
- **Uploaded files cannot run on the application's origin.** The media route sends
  `X-Content-Type-Options: nosniff` on every file, serves a type a browser would run (SVG, HTML, XML,
  JavaScript) as a sandboxed download, and encodes the file name per RFC 6266 instead of `addslashes()`.
- **`scope => 'all'` on the notifications screen needs an ability.** `wire-module-notifications.permission`
  names it; without one, or for a viewer who lacks it, the screen is the viewer's own inbox — reading,
  marking and deleting included. Set the permission if you rely on the administrative view.
- **Resending a sign-in code no longer tells whether the address has an account.** The "wait a moment"
  answer is decided by the address alone.
- **The settings screen checks its ability on every save,** not only on the route, so a page mounted
  without one is covered too.
- **Text filters match `%` and `_` literally** (escaped through `LikePattern`), case-insensitively on every
  engine; `50%` no longer matches every row with a 50 in it.
- **A column that hides its cell on some records (`visibleForRecord()`) gets no value list or counts,** and
  the cell menu ignores a cell the user cannot see — either would have shown the hidden values.

## [2.9.14]

### Fixed

- **Saving one cell no longer takes the focus from the cell being typed into.** On a table with draggable headers
  (`columnReorderable()`) and `rowPartials()`, every cell save blurred whichever input the user had moved on to —
  in the same row or any other — which saved it mid-word and locked it until the server answered: a grid had to be
  filled in one cell at a time. It was not the morph. After a row partial the drag controller puts the replaced
  row's cells back into the headers' order, and `reorderBodyColumns()` re-inserted every column cell of every row;
  inserting a node where it already stands still takes it out of the document, and a focused input inside it loses
  the focus. It moves only a cell that is out of place now, which outside a header drag is none.
  `verify-grid-typing` drives it on both answers a write can get (row partial, data region).

### Changed

- **A cell's validation message is plain text under the input again — and moves nothing.** No panel, no surface,
  no teleport: red text exactly as wide as the input, wrapping inside it, never widening the column. The row grows
  to hold it, and grows the same in every cell (`tables.partials.cell-error-styles`, a spacer behind each cell's
  content keyed on the line count `wireEditableCell` measures into `data-error-lines`) — a cell is aligned to the
  middle of its row, so a message added to one cell alone shifted its neighbours down and, in a taller row, its own
  input up. A row that grows is not clipped by the table's scroll box, which is what the floating panel was for.
  On a stacked card the message is simply in the flow. Needs `:has()`; without it the message lies over the row
  below. `showError()` is gone from `wireEditableCell`.

## [2.9.13]

### Fixed

- **A cell's validation message is exactly as wide as its input, always.** 2.9.12 wrote the width once, by hand,
  before anchoring the message; anything that rewrote its inline style left it as wide as its text, spreading past
  the column. `floatingAnchor()` takes `sameWidth` now — the panel pinned to its trigger's width, never wider, unlike
  `matchWidth`, which only sets a floor — written in `size` on every reposition, so it comes back with the
  coordinates. `size` also writes each value once and only when it changed: a value written twice per pass is a
  mutation the morph observer answers with another reposition, and pinned the page in a loop.

## [2.9.12]

### Fixed

- **A cell's validation message is teleported to `<body>` and pinned under the input.** 2.9.11 kept it inside the
  cell and moved it *above* the input on the last row, where the table's scroll box clipped it — a message that
  jumps sides depending on the row. It now goes through the canonical floating primitive every panel uses
  (`floatingAnchor`, from `showError()` in `wireEditableCell`): under the input and as wide as it on every row, out
  of reach of any ancestor's overflow, kept in place through scroll and morphs, and flipped only where the window
  itself has no room below. `errorAbove` and `placeError()` are gone.

## [2.9.11]

### Fixed

- **A validation message on the last row of a `TextInputColumn` is no longer cut off.** 2.9.9 laid the message under
  the input, out of the flow — and the table scrolls sideways in an `overflow-x: auto` box, which clips vertically
  too, so on the last row the message was in the DOM, shown, and invisible. `wireEditableCell` now places it above
  the input whenever below would be clipped and above has more room (`placeError()`, measured on the frame the
  message appears in). `workbench/scripts/verify-editable-error-placement.mjs` drives both rows.

## [2.9.10]

### Changed

- **A row with children is the heading of its group again, never a page.** 2.9.9 drew a parent that carried a URL
  — the index of its resource, filled in for every routed entry — as a link, with its children shown only inside
  the section and no way to fold them; a group heading became a link to a page and lost its disclosure. The row is
  a disclosure `<button>` with its arrow and remembered fold state once more, in the sidebar, the rail's popover
  (whose heading no longer links either) and the top bar's panels. What 2.9.9 dropped stays dropped: a parent is
  not repeated as its own first child — list its page as a child when it belongs in the menu — and a group row
  carries no pin.

### Added

- **Pins and recent pages switch on their own: `wire-admin.navigation.pins` and `wire-admin.navigation.recent`**
  (`WIRE_ADMIN_NAV_PINS`, `WIRE_ADMIN_NAV_RECENT`, both `true` by default). Before, the only way to hide either was
  to bind `NavigationMemory` to the `null` driver, which took both away together. Off means off on the server too:
  with `pins` off no row carries a pin, no "Pinned" section and no pin button beside a recent entry are drawn, and
  `NavigationPins::toggle()` writes nothing; with `recent` off the section draws no "Recent" and `page.mounting`
  records no visit. With both off the section is not mounted. `Support\MenuMemory` is the one place that answers
  both questions — the switch and a driver that keeps something.

## [2.9.9]

### Changed

- **A parent in the menu is drawn the way Filament draws one.** A parent with a URL is a link to its own page,
  and its children show under it while it or one of them is the page; a parent with no URL is a heading that
  always shows them. The disclosure button, its arrow and the remembered fold state (`wire-admin.sub.*` in
  `localStorage`) are gone — a group folds, a row does not. `NestNavigationEntries` no longer repeats a parent
  that is a page as its own first child, which listed the same page twice. While a child is the page, the parent
  is marked as the branch (`aria-current="true"`), never tinted and never `page`. Folded children stay in the
  markup, so the menu filter still finds them. An application whose parent and first child pointed at the same
  page now lists it twice and should drop the child.

### Fixed

- **A heading in the menu can no longer be pinned.** The pin was offered on every row with a key, a row that only
  opened its children included, and its pinned copy was a link standing for a list. A pin now goes only on a row
  that is a page; `NavigationPins::toggle()` refuses any other key, since the key arrives from the browser, and a
  heading pinned earlier is not drawn. The section reads the grouped menu, so a child adopted through `parent()`
  is pinnable as the sidebar draws it.
- **A validation message no longer widens a `TextInputColumn`, nor moves its input.** The cell is
  `whitespace-nowrap`, so the error under the input was one line as wide as its text and the column jumped the
  moment validation failed; and in the flow it grew the cell, so a cell aligned to the middle of its row moved the
  input up under the caret. The error is now laid right under the input, out of the flow (`top-full`), as wide as
  the input and wrapping inside it; the helper text wraps the same way and goes invisible rather than away while an
  error shows, so the cell keeps its height.

## [2.9.8]

### Fixed

- **Moving on to the next cell no longer loses the focus, or what was typed into it, when the previous one saves.** With `rowPartials()`,
  the full render drew a row inside Livewire's own pass, where every block `@if` of a cell view emits
  `[if BLOCK]` comments, and the partial after it, where none do. The partial morph pairs children by position,
  so a comment met the next input's wrapper and the wrapper was swapped for a new one — the focus fell to
  `<body>` the moment the save came back, on the first edit of every row after a full render. The row, the card,
  the totals and the group subtotals are now rendered outside the pass on both paths
  (`TablePartials::region()`, over `IslandViewScope::outsideLivewireRender()`), so they are one render rather
  than two kept in step; the group subtotal is drawn by `SummaryRenderer::groupRows()` on the page too, instead
  of an `@include` beside it. A table without `rowPartials()` renders as before. The read-only input cell draws
  one span either way and emits no markers at all.

## [2.9.7]

### Fixed

- **A row action works over a `CollectionDataSource`.** The list drew each row as a `CollectionRow` model, but
  clicking an action looked the row up again through the source and unwrapped it to an array, and the action
  engine (typed `Model`) died with a `TypeError` — a plain action, a modal action and its form prefill alike.
  Every lookup by key (row and modal actions, the halt, a cell edit, selection locks) now goes through
  `Table::findRecord()`, which answers with the same model the list drew; an Eloquent source's model is kept.
- **A relation manager keeps its query after an action.** A successful action drops the table
  (`invalidateTable()`) and the response builds a new one, but the manager remembered "query applied" as a flag,
  so the new table had none and the render threw `TableHasNoDataSourceException`. It now remembers the table
  instance the relationship was pinned to.
- **`->rules([function ($attribute, $value, $fail) { … }])` works.** Every Closure entry was evaluated as a rule
  factory, so Laravel's own closure rule asked the container for `$attribute` and failed. An entry that takes
  `$fail` is now passed to the validator as the rule itself; factories are unchanged.

## [2.9.6]

### Added

- **`HasLockVersion` — an exact optimistic-lock version for a model.** An integer column (`lock_version` by
  default, `$lockVersionColumn` to rename it) that the database raises on every Eloquent update
  (`lock_version + 1`, never computed in PHP), read back into the model after the write. `RecordVersion` then
  stamps the record `{lock version}.{updated_at}`: two writes inside one second — which `updated_at`, stored to
  the second, could not tell apart — are now two versions, and a query-builder write that raises no lock version
  still moves `updated_at` and is still a conflict. Every surface that reads the version (editable columns, the
  fill handle, editable panel entries, `optimisticLock()`) picks it up unchanged; the audit trail leaves the
  column out. Opt-in per model — without it the version is `updated_at`, as before.

### Fixed

- **Filling in a row fast no longer loses the second value.** Livewire holds a call back while another request
  of the component is in flight, with the arguments it was made with — so the second cell of a row committed
  while the first was on its way left with the version read *before* the first write, and was refused as
  "modified by another user": the value flipped back. A record's writes now queue in the browser and read their
  version when they leave (`editable/lanes.js`), so a user's own writes never conflict with each other, while a
  write somebody else made in between is still refused.
- **A saving cell keeps the focus.** The control was `disabled` while its write was out, which drops the focus:
  after Enter the next keystroke and the next Tab went nowhere. A text input is now `readonly` with `aria-busy`
  for that time, and a select, toggle or checkbox puts back a change made meanwhile — locked, still focused, and
  nothing else on the page waits for it. A second commit while one is out is refused rather than sent beside it.
- **Leaving a page does not drop an inline edit silently.** `wire:navigate` is held until the writes still on
  their way have landed — text typed and never committed is committed first — and then carries on by itself,
  asking only when a value cannot be saved. A reload, a closed tab or an ordinary link raises the browser's own
  prompt while anything is unsaved or still being written. A write that reached the server finishes there:
  `updateTableCell()`, `fillTableCells()` and `updatePanelEntry()` call `ignore_user_abort(true)`.
- **A reorderable table's columns stay draggable while a cell has the focus.** wire-sortable skips its re-setup
  after a morph while an editable cell is focused (rebuilding the drag-handle cells would take the focus), and
  with it skipped re-marking the header — so a write answered while the user was still in a cell left the
  headers unmarked and the next column drag failed. The header marks, outside `<tbody>`, are now put back on
  every morph; only the body setup waits for the focus to leave.
- **Live validation stays out of a write's way.** A check is not sent while the cell is writing (the write
  validates anyway), a pending one is cancelled when a write starts, and an answer for a value already typed over
  is dropped — each check is a request, and requests of one component queue behind each other.

## [2.9.5]

### Fixed

- **Picking the tour for a page read the same preference row once per question.** `TourState::match()` asks
  whether every registered tour was seen and whether it was put off, and the ledger answered each from a fresh
  `load()` — on the database driver two queries per tour on every page, about a dozen on an application with six
  tours, before the tour was even decided. The ledger now reads each user's bag once and answers every question
  from it; a write through the ledger forgets it. Held per ledger and keyed by the user object, so nothing is
  carried from one request to the next, under a long-lived worker (Octane) either.

## [2.9.4]

### Fixed

- **A remote select lists only what the search found.** The `preload()` seed stayed at the top of the list while
  the user typed, the term's matches merged in below it, so a shortlist answered for an empty term buried every
  search. A typed term now lists the server's matches alone — the seed is the list again once the term is
  cleared — and an answer for a term already typed over is dropped instead of listed. The selection keeps its
  label on the trigger whether or not the term matches it.

## [2.9.3]

### Fixed

- **A modal form made only of display fields submits.** A form of `Html`, `Placeholder` and the like declares no
  rules, and the form handed that empty list to Livewire's `validate()` — which reads an empty list as "use the
  component's `rules()`". On a host with none the submit threw `MissingRulesException`; on a host with rules of its
  own it validated properties the modal never showed. A form with nothing to check now returns without validating,
  in an action modal and in a standalone form alike.
- **A table action modal's footer actions carry `data-testid="modal-footer-action-{name}"`** and the action's
  label as `aria-label`, as the documentation says and the action modal host already rendered.

## [2.9.2]

### Fixed

- **A `HeaderAction` with a modal opens it from the table's empty state.** The empty state sits inside the
  `data-region` island, and Livewire targets the closest island by itself, so a click there asked for that island
  alone: the modal opened on the server and never reached the page. The header-action button now targets the
  `action-modals` island whenever the action has a modal, as wire-core's action button already did. In the toolbar
  the same attribute spares the table a render when a modal opens.
- **An open floating panel stays by its box when the page re-renders.** A poll tick (a `live()` table) re-rendering
  an open modal strips Floating UI's inline `left`/`top` from a teleported panel — a date picker, a select, a
  dropdown — and changes nothing else on it. The observer that re-pins the panel read every style-only change as its
  own write, so the panel stayed in the top-left corner of the page. It now skips a style change only while the
  coordinates it wrote are still on the panel.
- **A poll tick refreshes the data, never the page around it.** A tick answers with the changed rows, with nothing,
  or with the data region's island alone — the toolbar, the filter panels, the modals and every floating panel
  opened from them are left as the user has them. While an action modal was open a tick returned early without
  skipping the render, so Livewire re-rendered the whole component and morphed the open modal on every tick. It now
  sends nothing until the modal closes. A tick that shares its request with something else (a field typed in that
  modal, a page-size change) still renders in full, because Livewire decides a skip only after the request's last
  call (`Support\PollCommit`). The selection's page keys and matching count now travel inside the region, so
  "select the page" and "select all N" follow a tick that brought or removed rows, and the row context menu is
  restored after an island morph as it already was after a full one.

## [2.9.1]

### Fixed

- **A date or time picker opens on the first click in Safari.** Safari read a state path such as
  `tableState.modal.…` as an address field and drew its AutoFill button in the picker's box, and the first click
  went to that button, so the panel opened only on the second. Every text box that opens a panel or searches inside
  one — `DateTimePicker`, `TimePicker`, `DateRangePicker`, the searchable select (desktop and touch sheet), `Tags`,
  the `CheckboxList` search and the `ColorPicker` hex box — now says `autocomplete="off"`. An `autocomplete` given
  through `extraInputAttributes()` still wins.

## [2.9.0]

### Added

- **A desktop panel for `DateTimePicker`.** From the mobile breakpoint up the calendar's month name and year are
  buttons that open a grid of months and a grid of twenty years, so a date years away is year → month → day instead of
  a click per month. A `datetime` or `asTime()` picker picks its time on the same clock dial as `TimePicker`, beside the
  calendar, rather than with steppers, and the footer has **Today** / **Now**. The grid follows the keyboard: the
  arrows move a day or a week, Home/End go to the ends of the week, PageUp/PageDown move a month (a year with Shift),
  Enter picks, and Escape returns to the box. Days, months and years outside the bounds are greyed and skipped.
  Below the breakpoint the phone keeps its sheet, steppers, native input or touch wheel exactly as before.
- **`DateRangePicker` as one control on a desktop.** One box reads the whole period (`01.10.2026 – 31.10.2026`) and
  opens one panel with two months side by side and the presets listed beside them. The first click starts the
  period and the second ends it, with the span previewed under the pointer or the keyboard focus in between. A period
  clicked backwards is stored forwards, and a period can be typed (`1. 9. 2026 – 15. 9. 2026`). With `withTime()`
  one clock dial sets both ends, with a From / To switch above it that reads both times. The value still lands in
  the same two columns, and below the breakpoint the phone still gets the two pickers and the preset chips.
- **A daily time window: `minTime()` and `maxTime()`.** `DateTimePicker::make('appointment_at')->minTime('06:00')
  ->maxTime('18:00')` keeps the clock between 06:00 and 18:00 on **every** day, where a time carried by `minDate()` /
  `maxDate()` binds only on its own day; on a boundary day the stricter of the two wins. It works on `time` and
  `datetime` pickers, on `TimePicker` (its slot list and native `<select>` stop at the window) and on both ends of
  `DateRangePicker::withTime()`. Hours and minutes outside the window are greyed in the panel, and the server
  refuses a value outside it with its own message. `getMinTime()`, `getMaxTime()` and `getTimeBoundsFor($day)` read
  it back.
- **`DateBoundary::timeOfDay()`** reads a time of day (`H:i`, `H:i:s`, or a `DateTimeInterface`'s clock) into the
  padded `H:i:s` the pickers compare, and throws `InvalidDateBoundaryException` on anything else (`'6 pm'`,
  `'25:00'`) instead of letting it disable every hour or none.
- **A clock dial for `TimePicker` on a desktop.** From the mobile breakpoint up the time is picked on a dial drawn the
  way SAP's clock is: two big buttons read the time being chosen, the hours face has 1–12 outside and 13–23 and 00
  inside, and lifting off an hour turns it to the minutes, which snap to `minutesStep()`. The rim carries a dot for
  every value that can be picked — sixty at a one-minute step, none between the numbers at 15 — and the chosen value
  is a rim marker and a bubble that reads it, with a lighter one under the pointer. Hours and minutes outside the
  bounds or off the step are greyed. The dial edits a draft that only **OK** writes; **Cancel** and Escape leave the value. The face is a
  keyboard slider too: the arrows step, Enter moves on and then confirms. Below the breakpoint the phone keeps the
  slot list.

### Fixed

- **A `DateRangePicker` with `touchOnMobile()` no longer breaks the form on a phone.** Picking one end changes the
  other end's bounds, and the wheel met the changed bounds by being updated in place, which sent an internal
  placeholder to the server as the other end's value. The next render then threw `InvalidDateBoundaryException`
  ("Date bound of type [array]"). A wheel or picker whose bounds change is now rebuilt instead, so both ends stay
  dates.

- **A hidden range picker no longer blocks a form.** The two pickers a `DateRangePicker` shows on a phone are hidden
  on a desktop; marked `required()`, a hidden input would stop the browser submitting a surrounding `<form>`. They
  now say `aria-required`, and the server still requires both ends.

### Documentation

- `DateTimePicker`: the desktop panel and its keys, and the daily time window. `TimePicker`: the clock dial and the
  window. `DateRangePicker`: picking and typing a period, the window on both ends, and how the desktop control
  and the phone's two pickers share the same two columns.

## [2.8.2]

### Fixed

- **A time-only `DateTimePicker` shows its value again.** Since the configured `wire-forms.time_format` reaches the
  picker, its display ran the state through `formatState()`, which split `07:15` as if it were a date: the clock
  landed in the date tokens and every `asTime()` field read `00:00`, whatever it held. A changed time was stored but
  never shown, so editing one looked broken. A state that starts with the clock is now read as a time.

## [2.8.1]

### Added

- **`hasAlignment()` on a table column** says whether an alignment was set, as opposed to the left it falls back to.

### Fixed

- **A `vertical()` `SplitColumn` stacks its children.** A child's markup is often bare text, and bare text dropped
  into a flex container is one item: two amounts printed as `500 Kč1 000 Kč` on a single line, and the text beside an
  `ImageColumn` ran together the same way. Every child now gets a box of its own, and a child that renders nothing
  gets none, so it leaves no gap. A row without an image also lost the empty box it used to put in front of the first
  value, which pushed everything in by one gap.
- **A `SplitColumn` is searched through its children.** It answered `isSearchable()` for its children, but the query
  asks the column's `Searchable` capability, so a split whose children were all `->searchable()` was not searched at
  all unless the split itself was marked too. It is now searchable as soon as any child is, and a child's own
  `searchable(['first_name', 'last_name'])` columns are what it searches.
- **Alignment inside a `SplitColumn`.** A child's `alignRight()` went on a `<td>` the child never gets, and was lost;
  it now goes on the child's box. The split's own `alignRight()` moves a row of children to the end of the cell
  instead of leaving them on the left.
- **The filter chip row on a phone is clipped for real.** 2.8.0 contained its paint with the `contain-[paint]`
  utility, an arbitrary class an application's own Tailwind build need not generate. It is now an inline
  `contain: paint`, beside the mask the row already sets inline for the same reason.

## [2.8.0]

### Added

- **`minWidth()` and `maxWidth()` on a table column.** Beside `width()`, a column now takes a lower and an upper
  bound: `TextColumn::make('reference')->width('9rem')->minWidth('8rem')->maxWidth('12rem')`. The three are optional
  and independent, passed through as CSS as written — lengths, percentages, `auto`, `min-content` — and land on the
  column's `<th>`. A column with none of them gets no inline style, and the browser lays it out as before.
  `getMinWidth()` and `getMaxWidth()` read them back.
- **`HasNativeControl::mobileControlIdFor($id)`** answers the id of the control a phone sees when it is not the
  desktop one — `{id}-native` for `->nativeOnMobile()`, `{id}-wheel` for a date picker's wheel, `null` when the phone
  sees the desktop trigger. **`MobileSheet::labelTargets()`** turns it into the label copies to render, each with the
  classes that show it on its screen.

### Fixed

- **Tapping a field label on a phone focuses the control you see.** Below the mobile breakpoint `->touchOnMobile()`
  and `->nativeOnMobile()` put another element in front of the desktop control, which is then hidden — but
  `<label for>` still named the hidden one, so tapping the label did nothing and the label did not name the visible
  control. Form fields and the select and ternary table filters now render the label once per screen, each pointing
  at the control shown there.
- **Active filter indicators no longer paint outside their strip on a phone.** The horizontally scrolling row of
  filter chips now contains its own paint, so a chip scrolled out of view stays clipped.
- **The date picker's wheel backdrop covers the page.** It sat on `z-40`, below anything else on `z-50`; it is now on
  `z-50` with the sheet, and the sheet has a border.

### Documentation

- Table columns: the complete inline editing API, relation rollups (`counts()`, `sums()`, `averages()`, `mins()`,
  `maxes()`), `loadRelations()` for relations used only inside closures, the full typed summaries API, and corrected
  breakpoints for `onlyOnDesktop()`, `onlyOnTabletAndUp()` and `onlyOnLargeScreens()`.
- Infolists: typed API sections for `ColorEntry`, `KeyValueEntry` and `RepeatableEntry`, and when a color entry draws
  a swatch.

## [2.7.0]

### Added

- **One switch for `wire:navigate`: `wire-core.navigate` (`WIRE_NAVIGATE`, on by default).** Every link the
  framework renders between two pages of the application now follows it — the sidebar, breadcrumbs, the record
  sub-navigation, actions with a `url()`, a table's `recordUrl()`, `url` columns, `ButtonColumn` links, the list
  widget, the notification bell, board cards, the user menu, and the redirect after a save, a delete, a search
  result or a tour step. Turn it off and the whole admin goes back to full page loads.
- **`->navigate(bool)` on a link.** `Action`, `HeaderAction` and every table column take `->navigate(false)` to keep
  one link a full page load (a download, a page whose script must run on load) and `->navigate()` to make one
  navigate when the switch is off. `Table::recordUrl($url, navigate: false)` does the same for record links, and
  `<x-wire::menu-item>` takes a `:navigate` prop.
- **`@wireNavigate($url)`** writes `wire:navigate` on a link in your own Blade when the switch and the URL allow it,
  and nothing otherwise. `ClientNavigation` is the class behind it, for PHP that needs the same answer.

### Changed

- **The links that used to reload now navigate.** Actions with a `url()` — the row's *Edit* and *View*, header
  actions, menu rows, infolist actions — a table's record links, `url` columns and `ButtonColumn` links, the list
  widget, notification actions and the media manager's usage links did a full page load while the menu beside them
  navigated. They now follow `wire-core.navigate` like everything else.
- **A link to another site is never navigated.** The sidebar, top navigation, breadcrumbs and pins wrote
  `wire:navigate` on every item, so a navigation item pointing at another origin was handed to Livewire, which
  refuses it. A URL is navigated only when it is a page of this application.

## [2.7.1]

### Fixed

- **A new repeater row starts with its fields' defaults.** `addRepeaterItem` appended an empty row, so a
  required field with a `->default()` — a direction select, say — arrived blank and the save failed on it; a
  host had to override the endpoint to put the defaults in by hand. The row now carries every `->default()`
  its fields declare (through layouts, an enum default as its value, a repeater nested in another's row too).
  Defaults only, never the structural blanks a whole form self-seeds with: a relationship row becomes a record,
  and a key set to `null` there would override the column's database default.

### Added

- `wire-module-settings.width` — caps a group's screen to a modal width (`sm` … `7xl`, `full`), centred; null
  keeps the full page. An unknown width throws `SettingsScreenException`.
- `wire-module-settings.actions_alignment` — `left` (default), `center` or `right` for the save button.
- `Form::newRepeaterItemState()` and `FormRuntime::findRepeaterByStatePath()` / `getDefaultStateFor()`.

## [2.7.0]

### Added

- **A settings section an application already has can now be built on `wire-module-settings`.** Until now a
  group was a schema written as it stood, on the module's own screen, under the `settings` key — so a section
  with a preview, a rule across two fields or a calculator could not use the module at all, and an application
  that already had a `settings` resource could not install it (the registry refuses one key twice). Each
  capability is a small optional contract on the group, and a group that implements none is unchanged:
  - `TransformsSettings` — `fromStorage()` / `toStorage()` shape values for the form and back. `toStorage()`
    runs after the form shaped its own fields, so an upload is already on its disk.
  - `ValidatesSettings` — a rule across fields; its messages stop the save and are shown under the field.
  - `SpansSettingsGroups` — one screen over several storage groups, written in one transaction.
  - `ExtendsSettingsScreen` — something drawn under the form from its live state (a preview, a sum).
  - `RendersSettingsScreen` — a Livewire component of the group's own in place of the form.
  - `ConfirmsSettingsSave` — the group's own words for "saved".
- `wire-module-settings.screen` — `false` keeps storage, groups and contracts and registers no screen, route
  or menu heading. `SettingsPage` can then be routed (or extended) where the application's own section is; with
  no module route to link to, the groups switch on the page itself as `?group=…`.
- `wire-module-settings.switcher` — `links` (default) or `tabs`, the bar `<x-wire::tabs>` draws. Anything
  else throws `SettingsScreenException`.
- `Settings::fillMany([$group => $values, …])` — several storage groups in one transaction, each announced
  with `SettingsSaved`. `Settings::fill()` now goes through it.
- Hook names `settings-component` and `settings-extension`.

## [2.5.2]

### Fixed

- **`ManagePage` saves only what its form writes.** The create and edit modals passed the action frame's whole
  state to `Model::create()` / `$record->update()`. That state comes back from the browser, so a key no field
  declared — an owner id, a flag — reached any attribute the model left fillable: a user could create a record
  in somebody else's name. A field switched off with `dehydrated(false)` was written too, and on a model without
  that column the save failed. Both modals now write `Form::writableData($data)`: the keys of the form's fields
  and repeaters, minus a field that is no column and one that saves itself after the record — the same set the
  form's own save lifecycle writes.

### Added

- `Form::writableData(array $data)` — `$data` limited to what the form writes, for a host that persists a
  form's state itself rather than through `save()`.

## [2.5.1]

### Fixed

- **`stickyHeader()` pins the header to the page.** It used to cap the table at `70vh` and pin the header inside
  that box — the only place CSS `sticky` could reach, because the table's wrapper scrolls sideways and so becomes
  the scroll container a sticky header pins to. A long list became a short box with a scrollbar of its own. Now
  the header follows the page: it stays at the top of the window while the rows scroll under it, stops below a
  sticky top bar that declares `--wire-sticky-top` (the admin layout does), and leaves with the last row. The page's
  scroll drives it through a scroll-driven animation, so it moves in step with the rows; a browser without scroll
  timelines gets a script fallback. `stickyHeader(maxHeight: '32rem')` keeps the old boxed behaviour, and
  `Table::DEFAULT_STICKY_MAX_HEIGHT` is gone.

- **A `lazy()` table always arrives.** Livewire sends every call made in one tick as one request, and one
  `skipRender()` in it skips the render for all of them. A listener that skips its own render — a status ping a page
  dispatches on load, for example — could land in the same request as the placeholder's `loadTable()`: the table
  went ready, no markup came back, and the placeholder, which asks only once, stayed on screen. `loadTable()` now
  forces its render whichever way round the two calls arrive.

- **A desktop no longer shows the phone's sort control.** With the `wire_viewport` cookie saying the window is wide,
  a stacked table sends only the `<table>` — but the card sort control lives in the toolbar, outside the data
  region, and took its class from a rule that read "one half sent" as "show the cards". So a desktop drew the
  sort dropdown meant for the cards beside the header row that already sorts. `getStackedCardsVisibleClass()`
  now answers `hidden` when the table is the half sent, and `''` only when the cards are.

- **A table follows `config/wire-table.php`.** `defaults.per_page`, `defaults.per_page_options`,
  `defaults.searchable`, `defaults.sortable`, `defaults.striped` and `defaults.hoverable` were published and never
  read — every table used the values hard-coded in `Table`. They are now each table's default, and a table's own
  `perPage()`, `searchable()` and the rest still win over them. The same holds for `text_input` (the defaults of
  every `TextInputColumn`) and `notification_driver` (a driver class for every table's notifications; `null` means
  the driver `wire-core.notifications.default` names).

- **A table that is not searchable or sortable is not searched or sorted.** `searchable(false)` and
  `sortable(false)` hid the controls, but a shared `?sort=` link, a saved view or a client writing the table's state
  still filtered or re-ordered the rows, with nothing on screen to show it. The server now ignores both; an
  unsortable table keeps its `defaultSort()`.

- **A saved view cannot restore a page size the table does not offer.** A view stores its page size as it was, and
  restoring one skipped the check every other way of changing it goes through — so a size since dropped from the
  options, or the `-1` an `'all'` option left behind, reached the paginator. It now falls back to the table's own
  size.

- **Notifications go through the configured driver.** `wire-core.notifications.default` reached only the `wire`
  Laravel channel; a notification raised by an action, a table or a form always went to the session. It now goes
  through the configured driver — so `['session', 'database']` also keeps it in the bell. A driver set in code
  with `NotificationManager::setDefaultDriver()` still wins.

- **The bell appears after `wire:install`.** The installer writes `WIRE_NOTIFICATIONS_DRIVER=session,database`, and
  the admin layout, the bell's live updates, the broadcast channel, `about` and the notifications installer read
  that string as one driver named `session,database` — so the bell stayed hidden and broadcasting stayed off.
  Every reader now asks `ConfiguredDrivers`, which splits it the way the driver binding always did.

- **Every modal follows `wire-core.modals`.** `default_width`, `slide_over_width`, `close_on_click_away` and
  `close_on_escape` reached only a modal object passed to `->modal()` — the two close switches reached nothing at
  all. An action's own modal, `->slideOver()`, an `ActionHalt`, the `<x-wire-modals::*>` components and the
  notification bell always opened at `md` and always closed on a click outside or Esc. They now follow the config,
  and an explicit setting still wins. A width configured as the `ModalWidth` enum works too.

- **The colour roles repaint every surface.** `wire-core.colors.success` and the other roles did not reach the
  bell's icons and action buttons, a column's icon tile, the notification history's tiles or the Rating stars,
  which kept their shipped hues. They now resolve through the shared palette. Rating's `info` stars are cyan
  instead of amber.

- **`wire-core.icons.default_set` can name another set.** Pointing it at e.g. `lucide` while the shipped `default`
  entry stayed in `sets` failed at boot; the entry is now skipped. A `default_set` that `sets` does not list is
  refused at boot with a message naming the key, instead of quietly keeping Heroicons. `warn_missing` also accepts
  `WIRE_ICONS_WARN_MISSING=1`.

- **A date picker shows the configured format.** `wire-forms.date_format`, `time_format` and `datetime_format`
  were read by `DateTimePicker::getFormat()` alone, which nothing called — every picker showed its raw state
  (`2026-03-09`). They are now the default `displayFormat()` for their mode; the typed value, the bound messages
  and the time slots follow it, and the stored value keeps its shape. A field with seconds whose configured format
  has none still shows the value as stored. `getFormat()` now answers the stored format, which is what is written.

- **"This week" starts on the configured first day.** A `DateRangePicker` preset used the locale's first weekday
  while the calendar beside it used `wire-forms.first_day_of_week` (or a `firstDayOfWeek()` set through
  `configurePickers()`).

- **The rich editor's default toolbar has its heading buttons.** The shipped `rich_editor.toolbar` listed
  `heading` and `|`, which the editor does not know; it now lists `h2` and `h3`.

- **`FileUpload::acceptedFileTypes()` is checked on the server.** It reached only the input's `accept` attribute,
  which a dropped or crafted upload never passes through. The new `AcceptedFileTypes` rule checks a fresh upload
  (a stored path on an edit form passes), on each file of a `multiple()` field.

- **The media library follows its own config on every path.** `table` and `folders_table` are now the tables the
  migrations create. `max_size` and `accepts` are enforced on the drop zone, the picker and the image editor, not
  only on the create page; a refused file says which rule refused it, and the file inputs offer only what
  `accepts` allows. A file uploaded on the create page is now hashed, de-duplicated, measured and thumbnailed like
  every other upload. A replaced original's thumbnail goes on the queue when `thumbnails.queue` names one, and
  `WIRE_MEDIA_THUMBNAIL_QUEUE=true` or `1` means the default queue rather than a queue named "true".

- **The notification history reads the configured model.** The list used core's model whatever
  `wire-module-notifications.model` said, while the detail page used the configured one. A model that does not
  extend `DatabaseNotification` is refused. "Own" now means the recipient the application binds, as the bell
  already did.

- **The audit screen follows core's model and hides its menu entry from people who may not open it.**
  `wire-module-audit.model` defaults to `null`, which reads the trail through `wire-core.audit.model`, the model
  core writes it with. A `permission` now hides the menu entry as well as guarding the routes.
  `WIRE_AUDIT_ENABLED=1` reads as on in the installer and in `about`.

- **The tenants module registers into the configured company model.** Every screen and action resolves the model
  from `wire-core.tenancy.model` first, then the module's `model`. The pivot is created under
  `wire-core.tenancy.members_table`, and its columns follow the same convention `InteractsWithTenants` reads
  (`company_id` for a `Company`), so a person who registers an application-owned company can enter it.
  `WIRE_TENANTS_REGISTRATION=true` or `1` now means anyone, not nobody.

- **The user module's switches read the environment.** `roles`, `teams.enabled`, `avatar.enabled`, `two_factor`
  and `passkeys` accept `1`/`0`, `on`/`off` and `yes`/`no`; `WIRE_USERS_ROLES=1` used to mean off. With
  `teams.enabled` set to `true`, a person's teams are listed even when detection cannot find the team model.

- **A blank `WIRE_SETTINGS_CACHE_STORE` means the default store** in the installer and in `about`, as it already
  did for the cache itself.

- **An empty `WIRE_TOURS_POSTPONE` keeps the default of 3** instead of removing a tour's "Later" button.

- **`wire-sortable.animation` cannot break the table.** It was printed into the drag controller as written, so a
  null or a word left `animation: ,` and the table stopped working; it is now a number, `150` when unset.

- **The MCP server reports `wire-boost.server.name` and `version`** instead of the hard-coded identity, and the
  `wire-config` tool reads `wire-panels`, `wire-admin` and every `wire-module-*` namespace.

- **`make:wire-resource` points an unrouted resource at a route group that exists** — `wire-core.routes.groups` —
  instead of a `wire-panels` key nothing reads.

### Removed

- **The `'all'` page size.** `perPage('all')`, `'all'` in `perPageOptions()` and `Table::PER_PAGE_ALL` are gone;
  a page size is a positive whole number and anything else throws `TableConfigurationException`. A table that
  offered `'all'` lists a large size instead. The unused `wire-core.colors.palette` key is removed as well.

## [2.5.0]

### Changed

- **Every search box reads a term word by word.** `SearchConfig::tokenize()` is now on by default, so a table's
  search keeps a row when every word is found in some searchable column, in any order — `novak praha` finds the
  name in one column and the city in another. A "quoted phrase" stays one word. `->search(fn ($s) => $s->literal())`
  restores the old single-substring match. A column's `searchUsing()` callback is now called once per word.

- **The rest of the stack follows the same rule.** The palette (records, menu entries and commands),
  `BelongsToSelect`'s server search, the media library and the notification history search word by word through
  the new `Core\Query\Search\WordSearch`; a `CollectionDataSource` through `SearchText`, honouring the table's
  search configuration; and every list filtered in the browser — select options, `CheckboxList`, tag
  suggestions, the admin menu filter — through `searchMatcher()` in `core/resources/js/support/search.js`.

- **Accents and case are ignored wherever the stack compares text itself** (`novak` finds `Novák`): in PHP for a
  `CollectionDataSource` and the palette's menu and commands, in the browser for every filtered list. SQL keeps
  following the connection's collation, as before.

- **`> 100` with a space is one comparison** when ranges are on, rather than the word `>` and the word `100`.

- **A refused cell write renders nothing.** A write turned away by a guard, a rule, a permission, a missing record
  or a failed transaction changed nothing, and the cell rolls itself back from the answer — yet it rendered the
  whole data region, and on a `rowPartials()` table, where the cell calls the component rather than the island and
  no row is queued, the whole component: 1.6 s and 7 MB on a 104-row order page for a click on a locked cell. It
  now skips the render through `skipTableRender()`, so a view change in the same commit still takes the skip
  back. A conflict still renders — the record moved under the user, so the rest of its row is stale too. A fill
  the table refuses outright is skipped the same way.

- **A stacked table sends only the half the browser shows.** `stackedOnMobile()` rendered every record twice — the
  `<table>` and a card — and let CSS hide one. A new viewport script (`wire-table-viewport.js`) writes the
  breakpoint the window reaches into the `wire_viewport` cookie, and a request carrying it gets the table alone or
  the cards alone; a request without it still gets both. Crossing the breakpoint re-renders the table once. On a
  50-row page: 891 kB → 478 kB (table) / 450 kB (cards) of markup, half the DOM; the gzipped transfer is about the
  same. Row partials, poll partials and totals follow the same half. Off per table with
  `renderVisibleLayoutOnly(false)`, or for all with `wire-table.defaults.visible_layout_only`.

### Added

- `Breakpoint::minWidth()` and `Breakpoint::mediaQuery()` — the width each breakpoint starts at, as Tailwind v4
  declares it, for anything that has to agree with the `{breakpoint}:` utilities from JavaScript.

- **A repeated icon can travel once: `wire-core.icons.sprite`.** Inside a Livewire render — a component, an island,
  a partial a write answers with — every icon becomes the same `<svg>` (same classes, viewBox, fill/stroke, `aria-*`,
  forwarded attributes) holding `<use href="#wi-…"/>`, and its body goes out once per piece as a `<symbol>` inside
  the first sprited `<svg>` of that piece. Each piece defines what it references, so it paints correctly on its own
  whichever of them the browser morphs in; `wire-core-icons.js` (under 1 kB, pushed as a Livewire asset by the first
  component that draws one — no layout change) keeps every symbol it has seen in one sprite at the end of `<body>`
  for when the icon that carried one is morphed away. Outside a Livewire render — a PDF, a mail, plain Blade —
  nothing changes. A 50-row table with four icon columns and seven actions per row: **−17 % raw HTML, −22 % gzipped**
  (851 965 → 705 288 B, 22 315 → 17 297 B), render time unchanged.

  **Off by default**, for one reason: a `<use>` draws in a shadow tree that selectors do not cross, so an
  application stylesheet reaching *into* an icon (`.toolbar svg path { … }`) stops matching. Inherited properties
  (`color`, `fill`, `stroke`, `opacity`, `stroke-dashoffset`) still reach it — all the stack's own markup relies on.
  Bodies carrying ids or `url(#…)` are never sprited, and icons in a lazy menu's JSON spec stay inline.

### Fixed

- **A crowded table toolbar wraps instead of squeezing.** The search box, the filters, the header actions and the
  column menu sat on one line that could not wrap, so between a phone and a wide desktop the search box shrank to
  its icon, every header-action label broke over two lines and the last buttons were clipped at the card's edge.
  The two sides of the toolbar now share a line only while they fit; the actions drop onto the next line as one
  group that wraps button by button, labels on one line, and from `sm` up the search box keeps 12rem. A toolbar
  that fitted before looks the same, and a phone is unchanged. The group carries `data-wire="table-header-actions"`.

- **A row context menu no longer opens, closes or stacks on a divider.** `Action::divider()->onContextMenu()`
  groups the menu, but the dividers were drawn whatever the record hid, so a row where one group's items were all
  hidden showed a line first, last or two in a row. They are now settled per row by the rule the action-group
  dropdown already followed, which moved to one owner both share (`Actions\Support\MenuDividers`). A menu left
  with dividers only is no menu.

## [2.4.3]

### Changed

- **A menu item renders once per shape, not once per row.** `Action::renderForDropdown()` compiles its item into a
  `Skeleton` and splices the click expression, the same way `Action::render()` already did for the button. A table's
  row context menu rendered every item for every row — 30–45% of a whole table render, 91 of 283 ms for an
  eleven-item menu on 25 rows — and now costs no view render per row. The markup is unchanged apart from the
  view file's own surrounding whitespace, which a compiled skeleton trims.
- **A request about one widget asks only that widget whether it is visible.** A poll tick, a lazy load, a filter
  change and a widget's own action used to walk `getVisibleWidgets()` for the key, which asked every widget first —
  and `isVisible()` can cost as much as building the widget. Measured on a 12-widget dashboard, a tick went from
  10–18 queries and 40–60 ms to one query and under 10 ms. Same answer: found in the same layout, and it must
  still be visible.

## [2.4.2]

### Changed

- **The pin takes turns with the badge.** Instead of a slot kept free at the end of every row, the pin shows only
  while the row is pointed at or focused, in the badge's place, and the badge gives way meanwhile. A pinned row no
  longer shows its bookmark at rest — the *Pinned* section says what is pinned.
- **Unpin from the Pinned section, pin from Recent.** Each entry there offers its toggle on hover
  (`admin-nav-pinned-toggle`, `admin-nav-recent-toggle`).

## [2.4.1]

### Fixed

- **The admin menu marks the page, not the branch as well.** A row with children matched its own key on every
  page of its resource and was tinted like the page — "System" and "PHP Info" both lit on PHP Info. The branch
  is now marked as the branch (the edge mark, bold label, coloured icon) and only the child is tinted.
- **A child row can be pinned.** A child with a key — adopted through `parent()`, or a hand-written one given
  `key()` — carries a pin, and the *Pinned* section draws it. A child without one gets no pin.
- **The pin shows what pressing it does**: `bookmark` to pin, `bookmark-slash` to unpin, painted by the server
  in the right state so a pinned row does not flash the wrong one.
- **The pin no longer covers the badge.** A row with a pin keeps a slot free at its end for it.

## [2.4.0]

### Added

- **Generators for the parts of a table, a form and an infolist.** `make:wire-column Price` and
  `make:wire-filter Region` (wire-table), `make:wire-field MoneyInput` (wire-forms), `make:wire-entry Money` and
  `make:wire-action Archive [--bulk]` (wire-core) write a class under `app/Tables/Columns`, `app/Tables/Filters`,
  `app/Forms/Components`, `app/Infolists/Components` or `app/Wire/Actions` and, for everything that renders,
  the Blade view it names. Each lives in the package that owns its base class, so none needs a panel. A suffix
  is added unless the name already ends with it (a field takes none); an existing view is never overwritten and
  `--force` replaces the class only. The templates publish per package — `wire-table::stubs`,
  `wire-forms::stubs`, `wire-core::stubs` — and a published copy wins.
- The generated column overrides `renderCell()` and sets its view on `$view`, so `->view('…')` still overrides
  it per table and a name like a shipped `tables.columns.*` view never draws the shipped one. The generated
  filter renders its own view by name for the same reason.

- **A page links to itself by its class.** `OrderResource::url('edit', $order)` and `TaskBoard::url()`
  (`InteractsWithPageUrls`, composed by `DescribesRecords` and `Pages\Page`) replace the string-keyed
  `ResourceRoutes::urlFor('orders', …)` wherever a class is at hand: a model is reduced to its key, unknown
  parameters become the query string, and the zone defaults to the one being rendered.
- **A menu entry can name its own parent.** `NavigationItem::parent(ProductResource::class)` (and
  `Page::$navigationParent`) is `children()` written from the child's side. The entry moves under its parent; a
  parent that is a page is repeated as its first child; a parent missing from this menu leaves the entry where
  it was; an unknown parent, a self-parent and a third level throw `NavigationParentException`. The palette's
  flat list is unchanged. [Navigation](docs/panels/navigation.md) now opens with the common recipes.
- **Clusters.** A cluster is a `Page` its members name through `BelongsToCluster::cluster()`: one
  menu entry, one URL prefix (`{cluster}/{own}`, route names unchanged, the cluster's `can:` added), and the
  members drawn on every member page as a column beside the content or as tabs. The cluster's address goes to
  the first member the viewer may open. `make:wire-cluster`, and `make:wire-page --cluster=`.
- **The admin menu, from four more sides.**
  - **A filter above it** — `wire-admin.navigation.filter`: `auto` (from `filter_threshold` entries, 12),
    `always` or `never`. It narrows the list, and is not a second ⌘K.
  - **A bar under the header instead of a column** — `wire-admin.layout.navigation` (or
    `<x-wire-admin::layout navigation="top">`) takes `sidebar` or `top`; anything else throws
    `NavigationShapeException`. What does not fit goes under "More". Below `lg` it is still the drawer.
  - **Pinned and recent pages** above the groups, kept per person and per zone by `NavigationMemory` (wire-core)
    over the existing preference driver — and offered only when that driver stores something.
  - **The keyboard**: ↑/↓, Home/End, →/← into and out of a submenu, type-ahead, and ↓ from the filter into the
    list; in the bar, ←/→ along it and ↓ into a group. Tab still walks every row.
- **Multi-tenancy with the tenant in the URL.** The panel's route group takes `tenant: 'path'`
  (`app/{tenant}/…`) or `'domain'` (`{tenant}.example.com`), or a hand-written group adds `{tenant}` and the
  `wire.tenant` middleware. It finds the company by its route key, checks `HasTenants::canAccessTenant()` on the user
  (`InteractsWithTenants` answers it over `wire-core.tenancy.members_table`), enters it, and sets
  `URL::defaults()`, so every link the framework builds stays in the company. A stranger, an unknown slug and a
  guest all get the same **404**. The tenant and the zone both survive a Livewire round trip.
  - **One holder of the current tenant**: `CurrentTenant` (scoped per request and per job, `TenantEntered` /
    `TenantLeft` events), read by the default resolver; `Tenancy::runAs($tenant, fn () => …)` for jobs,
    commands, seeders and tests, which also dispatches a returned `PendingDispatch` inside the tenant.
  - **Isolation is a strategy**: `wire-core.tenancy.isolation` is `column` (the existing scope), `database` (a
    database per tenant; models use `BelongsToTenantDatabase`, with `wire:tenants:create` and
    `wire:tenants:migrate`), or a class implementing `IsolatesTenants`.
  - **Queued jobs carry their tenant** and re-enter it when they run. A job whose tenant was deleted fails.
  - **The zone's bare address** (`/app`, registered with `tenant:`) sends a person to their default company,
    or to `wire-panels.routes.tenant_entry.view` when they have none. A **company switcher** in the top bar
    keeps the page — or, on a record, lands on the same resource's list.
  - **Teams stay inside their company**: the users module keeps the current team per tenant, and follows the
    tenant when it changes.
- **`nyoncode/wire-module-tenants`, the companies module.** Registering a company (`registration`: `anyone`,
  `ability` or `false`; reserved slugs refused), its profile and soft delete behind its typed name, and a
  members screen with signed, expiring invitations bound to the invited address. Owners and members; the last
  owner can be neither removed nor demoted. Under database isolation a new company's database is provisioned
  on the queue. It becomes the tenant model and the no-company page only where the application named neither.
  Registration and invitations are the `tenants` route group, which `wire:install` places when tenancy is on;
  its company pages are routed only in a zone with `{tenant}` in it. See [Companies](docs/modules/tenants.md).
- `scripts/verify-clean-install.sh --tenancy` adds a tenant zone to the clean install, the way the docs tell an
  application to, and walks it; CI runs it.

### Changed

- **One rule for where a published stub is looked for.** `stubs/{package}/` first, then `stubs/`, then the
  package's own — it was written three times (the widget and dashboard generators, and wire-panels'), and is
  now `Foundation\Console\Support\PublishedStubs`, which every generator in every package uses. `StubWriter`
  moved beside it, from `NyonCode\WirePanels\Resources\Console\Support` to
  `NyonCode\WireCore\Foundation\Console\Support`.
- The admin's brand asks `ZoneDirectory::homeOf()` where home is: the zone's entry, or, where this request
  cannot build it — a tenant zone's `app/{tenant}` on the page for somebody in no company — the zone's own
  address.
- With a tenant entered, the users module's current team is kept under `wire.team.{tenant}` rather than
  `wire.team`. Without tenancy the key is unchanged.
- **Every package's routes are a route group the application places, and no provider registers a route.**
  A group is a `ProvidesRoutes` registered in `RouteGroups` — `panel`, `zones`, `tenant-entry`,
  `auth-codes`, `tenants` — placed two ways through one `WireRoutes`: `Route::wire('key', …options)` inside any
  Laravel group in `routes/web.php`, returning the routes keyed, or an entry of `wire-core.routes.groups`, which
  the framework's one route file (`packages/core/routes/web.php`) registers — every Laravel group attribute,
  `can`, the group's options, and `routes` for single routes; an entry named otherwise than its group is its
  zone. A group starts from its own defaults (the panel from `['web', 'auth']`), so an entry naming no middleware
  is guarded. The same route at two addresses throws; a group linked to by name refuses a `name()` group
  (`FixedRouteNames`); a `RequiresTenant` page is not routed outside a tenant zone. `Route::wireResources()`,
  `wireResource()` and `wireZoneEntry()` are the same call to the `panel` / `zones` group. Installers write
  through `Foundation\Setup\RoutesFile`.
- **Upgrading: `wire-panels.routes.enabled` and its zone keys are gone.** Describe the zones as entries of
  `wire-core.routes.groups` (`'admin' => ['uses' => 'panel', 'prefix' => 'admin']`), or write them out around
  `Route::wire('panel', zone: 'admin')`. Core's `RegistersPageRoutes` seam is removed; `wire-panels.routes` keeps
  only `zone_entry.primary`/`.view` and `tenant_entry.view`.
- **Upgrading: the one-time code flows need their group placed** — `Route::wire('auth-codes')` in
  `routes/web.php`, or an `auth-codes` entry. wire-module-auth no longer loads `routes/codes.php` itself.
  `wire:install` adds the line; without it every code flow is a 404, whatever its switch says.
- **An inactive row is gray by default.** `InactiveRow::color()` now defaults to `'gray'` instead of `null`,
  so a cancelled or archived record reads as set apart even with nothing configured. `->color(null)` (or
  `'color' => null` under `wire-table.inactive_rows`) restores the untinted row, and an explicit `rowColor()`
  still wins. The canonical gray tint is stronger too: `bg-gray-100 dark:bg-gray-700/40`, where
  `bg-gray-50 dark:bg-gray-900/20` was nearly invisible on white and darker than the card in dark mode. That
  also changes `rowColor('gray')` and any unknown hue, which falls back to gray. The dimmed text on an
  inactive row is `gray-600`, so it keeps 4.5:1 on the tint. A strikethrough is 2px and one step darker
  than the text it crosses (`gray-800`, `gray-200` in dark mode), because a 1px line in the text's own
  colour disappeared into dimmed glyphs.
  The strike also leaves the row's actions alone (the table's actions cell and the phone card's buttons),
  so an action that stays live, such as "Reactivate", no longer reads as cancelled.

### Fixed

- **The "Not filtered" mark no longer pushes its card below its neighbours.** The mark a widget declaring
  `ignoresDashboardFilters()` wears while a dashboard filter narrows was a paragraph in the grid cell's flow,
  above the card, so the moment a filter narrowed that card started a line lower than every card beside it —
  exactly when a reader compares them. It is now a small pill laid over the cell's bottom edge (`absolute`,
  half in the gap below), and takes no room; `data-testid="widget-unfiltered-{key}"` is unchanged.
- **The layout-edit toolbar sits above the card instead of on its corner.** The handle, size steppers and
  remove button were an `absolute -top-3 right-2` pill over the card's top-right corner, which is where a
  widget's own header actions live, so it crowded them — a "View all →" link sat right against its edge. The
  toolbar is now a strip in the flow above the card: every tile in the mode gets the same strip, so the cards
  stay level with each other and the header keeps its room. On a grid with a tall (`row-span`) tile the cell
  became a flex column in which only the widget fills and scrolls — the old `[&>*>*]:h-full` stretched every
  child of the cell, so the chrome would have been given the whole row height.
  `workbench/scripts/verify-dashboard-edit-chrome.mjs` drives both on the new
  `/previews/widgets-editable-filtered` page and fails without this change.
- **A custom filter's `apply()` could be skipped without a word.** A single scalar value goes to the table's
  query planner as `column = value` unless the filter's `bypassesPlanner()` returns `true`, so a subclass that
  only overrode `apply()` — as the custom filter docs showed, including their `JsonContainsFilter`, which then
  ignored its `jsonPath` — never ran it. The docs now explain the two paths and the examples return `true`; the
  generated filter does too.
- Boost's guidelines and skills for table, forms and core cover the generators and the `bypassesPlanner()` rule.
- **A row kept out of the selection could still be selected from the keyboard.** With
  `rowInactive(..., fn (InactiveRow $row) => $row->selectable(false))` only the checkbox cell was inert: Space on
  the active row, a Shift range, mod+click and the checkbox sweep reach the row through the row controller and
  ticked it anyway, and the entangled `selection.records` write they send was never checked, so a bulk action
  received the locked record. The client now selects only keys from `data-page-keys` (the list "select page"
  already used), and the server takes a locked key back out of an entangled write the same way
  `toggleRecordSelection()` refuses it. Deselecting stays allowed.
- **The open phone drawer let Tab walk on through the page behind it**, and closing it left focus where it
  was. It now keeps focus while open, starts on the first menu row, and hands focus back to the button that
  opened it. `<main>` takes `tabindex="-1"`, so the skip link moves focus instead of only scrolling.
- **Text that was hard to read in dark mode.** A solid button switched to a lighter shade in dark mode and kept
  its white label, which left most colours below WCAG's 4.5:1 (primary 3.8:1, success 2.5:1, warning 1.7:1).
  Deep hues now keep their `-600` background. Bright ones (emerald, green, teal, cyan, sky, lime, amber, yellow,
  orange) draw a `-400` background with a `gray-950` label, and a modal's submit button does the same. The
  muted `dark:text-gray-500` (3.0–3.7:1) is now `gray-400` everywhere it is text: sidebar group headings,
  "5 days ago" in list widgets and notifications, dropdown section headings, counters, empty states and
  placeholders. Separators, icons and disabled items keep their dimmer shade. Also fixed: the notification
  badge on the bell, the required-field asterisk, "Select all" in a checkbox list, input prefixes and suffixes,
  wizard step numbers, the notification row menu (it now uses the same `gray-800` surface as every other
  dropdown) and the media manager's secondary text.
- **Text that was hard to read in light mode.** The same audit in light mode found the mirror image. A bright
  hue's white label fell below 4.5:1 at `-600` (success 3.7:1, warning 2.2:1). Emerald, green, teal, cyan and
  sky buttons now use `-700`, and amber, yellow, orange and lime use `-400` with a `gray-950` label. This covers
  solid buttons, modal submits and choice buttons. Coloured text, outlined, ghost and icon buttons follow:
  bright hues and red, rose, pink and fuchsia (which failed on their own `-50` tint) are `-700`, and
  `ChartPalette::fillText()` and its safelist match. The muted `text-gray-400` (2.6:1 on white) is now
  `text-gray-500 dark:text-gray-400` wherever it is text or an icon-only control: placeholders, timestamps,
  headings, empty states, drag handles, move/remove buttons, picker toggles and the sortable handle. The
  required-field asterisk is `red-600`, and toast icons are `-600`.

## [2.3.2]

### Fixed

- **The generators say whether what they wrote is reachable.** `make:wire-resource` and `make:wire-page` ended
  with the same two reminders whatever was already set up, so people learned to skip them. They now read the
  application: a class listed in config, just added with `--register`, or inside a discovered folder counts as
  registered; `'routes' => ['enabled' => true]` or a route file calling `Route::wireResources()` counts as
  routed. With both in place they print *Ready* and the address (`/admin/order-lines`); otherwise only the
  missing step, written out for the class — including the exact `discover` line for its folder.

## [2.3.1]

### Fixed

- **A page of the application's own can be registered by itself.** 2.3.0 gave `Pages\Page` the panel's
  chrome but no way into the menu or the router except through a resource's `pages()`, so a standalone board
  or report needed a model-less resource to own it. A `Page` is now registered like a resource —
  `config('wire-panels.pages')` or a folder in `config('wire-core.discover.pages')` — and is routed at its key
  by `Route::wireResources()`, listed in the menu and shown by `wire:resources`. Statics on the page say where
  and how: `$slug`, `$navigationLabel`, `$navigationIcon`, `$navigationGroup`, `$navigationSort`,
  `$permission` (the route's `can:`, and it hides the entry) and `$shouldRegisterNavigation`. The pages join
  the catalogue as its third source through `Catalog::withSource()`. `make:wire-page` now says how to register
  the page it writes.
- **Boost knew nothing of 2.3.0.** `describe-resource` now reports whether a resource manages its trash, the
  parent of a nested resource, and every page with its component and permission; the guidelines and skills for
  panels, sortable, forms, core and table cover what 2.3.0 added.

## [2.3.0]

### Added

- **Every resource page can put actions beside its heading.** `protected function headerActions(): array` on
  `ListPage`, `CreatePage`, `EditPage` and `ViewPage` declares them; they are ordinary actions (modal, form,
  wizard, confirmation, halt) drawn by the canonical button view. Each page runs them through the engine it
  already has, never a second one: the list through its table (`findHeaderAction()` looks at the page's
  actions first), the others through the new `Pages\Concerns\HostsPageActions` over `WithActions`, which also
  mounts every action against the page's record so a record-aware `visible()` is asked the same question when
  the button is drawn and when it is clicked.
- **The list page offers *New* by default** — a link to the create page when the resource routes one and the
  user may open it (the same question the create route's `can:` middleware asks). `createHeaderAction()`
  builds it; `...parent::headerActions()` keeps it beside your own.
- **Edit and view pages offer *Delete* on request** — `$this->deleteHeaderAction()`. It is opt-in because who
  may delete what is the application's rule. The model's policy decides when it has one; without one, whoever
  may open the record's edit page may delete; with no edit page, nobody may. It deletes through the model (a
  soft-deleting model soft-deletes), flashes a notification and returns to the list.
- **`Pages\Page` — a page of the application's own** (a board, a calendar, a report) with the same heading,
  trail, header actions and action host as the resource pages, around a view it names in `$view`.
- **An infolist's own callback actions run on the view page.** It composes the action runtime now and hands
  its infolist to it; before, such an action needed a `url()` to do anything there.
- `ComponentRenderer` renders a component that names its view as a string, as the action modal host does.
- **A resource can manage its trash** — `ManagesTrashedRecords` on a resource over a soft-deleting model gives
  its list a `trashed` filter, *Restore* and *Force delete* per row and in bulk (bulk acting only on the trashed
  records of a selection), and its record pages a trashed record instead of a 404, with `restoreHeaderAction()`
  and `forceDeleteHeaderAction()` beside *Delete*. Policy first, then the edit page, per record.
- `RestoreAction` and `ForceDeleteAction` — record-level presets beside the bulk ones.
- **Nested resources** — `NestedResource` (`parentResource()`, `parentRelationship()`) routes a resource's pages
  under one record of its parent (`orders/{parent}/order-lines`, inheriting the parent's middleware and domain),
  scopes its list, record lookup and create page through the parent's relationship (a line of another order is
  a 404; a new line is filed under the order), leads the trail through the parent, and gives the parent record
  a tab to the list. One level deep; creating needs a `hasMany`-like relationship.
- **A board (kanban)** in `wire-sortable` — `Board` declares lanes over a model's column (`Lane`s, value => label,
  or a backed enum labelled and coloured by its own contracts), what a card shows and an optional order
  column; `WithBoard` renders it on any Livewire component and answers a drop. The drag is Livewire's own
  `wire:sort` across the lanes; a drop is checked against the board's lanes and query and
  `canMoveBoardCard()`, then `MoveBoardCard` writes the lane and renumbers it in one transaction. A board page is
  a `Page` composing `WithBoard`.
- **Resources and dashboards can be discovered** — `config('wire-core.discover')` maps a namespace to a
  directory, and every concrete resource (or dashboard) under it registers at boot, after the listed ones. Off
  until a directory is named.
- **A CLI for the panel.** `make:wire-resource` writes a resource and its pages (`--generate` reads fields,
  columns and entries off the model's table; `--view`, `--simple`, `--soft-deletes`, `--register`);
  `make:wire-page` writes a page of your own, or with `--resource` a record page that becomes one of the
  record's tabs; `make:wire-relation-manager` writes a relation manager; `wire:resources` lists what is
  registered — surfaces, pages, every route per zone and the permission each requires. No command overwrites a
  file without `--force`, and every template publishes with `wire-panels::stubs`.
- **`ManagePage` — a resource on one page**: the list, with *New* and *Edit* as modals rendering the resource's
  `form()`, and *Delete* on the row. Saving is `Model::create()` / `$record->update()`; the model's policy
  decides each action when there is one, the page's route otherwise.
- **Tabs above a list.** `tabs()` on `ListPage` returns `ListTab`s — a name, a `query()` that narrows the base
  query (wrapping the table's own `modifyQueryUsing()`, so a resource's scope holds in every tab), an icon, and
  `showCount()` or a `badge()` of your own. The active tab is `$activeTab`, kept in the URL as `?tab=`.
- **Widgets above and below any page's content** — `headerWidgets()`, `footerWidgets()`,
  `pageWidgetColumns()`. Drawn through the dashboard's grid, not hosted: polling, lazy and widget actions stay a
  dashboard page's.
- **Create and edit pages warn before unsaved input is left behind** — a reload, a closed tab or a
  `wire:navigate` link. `wireUnsavedChanges` (forms fields bundle) compares the form's state with what was last
  saved, holds off while the save is in flight (a create page redirects from inside it) and moves its baseline
  only on success; any form can use it. A page turns it off with `warnsAboutUnsavedChanges(): bool`.

### Changed

- **A table carrying a `TrashedFilter` finds a trashed row by its key** when that row's action is clicked, and
  keeps a ticked trashed row in a keyed selection. It used to look the key up in the base query, whose
  soft-delete scope hid the row — a *Restore* on a trashed row found nothing and did nothing. A row action with
  a modal now resolves its record through the data source, as one without a modal always did.
- **The `?action=` hand-off from the command palette is answered by `HostsPageActions`**, not by
  `ResolvesOneRecord`, so stock edit and view pages answer it. A page of your own that composed
  `WithActions` beside `ResolvesOneRecord` by hand composes `HostsPageActions` instead to keep receiving it.
- The users module's user and role lists draw *New* as the page's header action rather than as a table header
  action; its test id is `action-create` (was `header-action-create`).

## [2.2.6]

### Fixed

- **A refused recovery code comes back on the recovery half of the two-factor challenge.** The screen always
  opened on the authenticator-code boxes (`recovery: false`), so after a wrong recovery code the page came back
  with the error rendered under the recovery input, which was hidden. The person saw the code boxes, no error,
  and no hint that the code had been refused. The screen now opens on the half whose input the error belongs to
  (`$errors->has('recovery_code')`), and whichever half starts hidden carries `x-cloak`. It holds with and
  without JavaScript, because the challenge is rendered again either way. Found by an application that submits
  the auth screens in the background and morphs the card.

## [2.2.5]

### Fixed

- **A poll tick no longer slips past a table control that was held back.** 2.2.3 sequenced a table's island and
  root requests by the messages in flight, but Livewire attaches message interceptors only when a request
  leaves: a control held back behind another root request, and then released into Livewire's 5 ms send
  buffer, was invisible for that moment, and a tick landing in it went out beside it — the page-size change
  was undone just as before. `support/island-coordination.js` now tracks each action from the moment it is
  seen until its `onFinish` (which also fires on cancel, skip and error), including actions Livewire deferred
  within their own scope, and registers once per page even when the bundle executes twice (the guard moved
  onto `window`). Found by an application whose order detail dispatched an event on load that held the change
  back; `verify-island-poll-race.mjs` now fires a tick at the moment of release through `Livewire.fireAction()`
  and fails against 2.2.3.

## [2.2.4]

### Fixed

- **The one-time codes table migrates on MariaDB before 10.10.** `create_wire_auth_one_time_codes_table`
  declared `expires_at` and `created_at` as NOT NULL `timestamp` columns with no default. With
  `explicit_defaults_for_timestamp` off — the default on MariaDB up to 10.9 and on MySQL 5.7 — the database
  gives the second a zero date, which strict mode refuses (`1067 Invalid default value for 'created_at'`), so
  the migration failed; and it gives the first `ON UPDATE CURRENT_TIMESTAMP`, which would have moved a code's
  expiry to "now" on every wrong guess. Both are `dateTime` now; `DatabaseOneTimeCodes` writes them itself.
  An application that already published the migration and has not run it yet should change its copy the same
  way; one that already ran it (MySQL 8, MariaDB 10.10+) has correct columns and needs nothing. Found by an
  application deploying to MariaDB 10.6; `MigrationTimestampPortabilityTest` now refuses a NOT NULL timestamp
  without a default in any shipped migration, since CI's MySQL 8 and MariaDB 11 cannot produce the failure.

## [2.2.3]

### Fixed

- **A table control no longer undoes itself beside a poll tick.** The rows and modals of a table are Livewire
  islands and its `wire:poll` is not; Livewire 4 coordinates overlapping requests only within one scope, so a
  page-size change or a sort fired inside the island while a tick was in flight went out beside it with the
  same snapshot, and when the tick came back last its older snapshot overwrote the change — the select jumped
  back and the rows stayed. Cell saves and opened modals raced the same way, and so did the search box against
  a sort. wire-core now applies Livewire's own rules across all scopes of a component that renders
  `data-wire-islands="shared-state"`: a tick arriving while another request is in flight is dropped, a tick in
  flight is cancelled for a user action, anything else waits (`support/island-coordination.js`). The table
  renders the marker on its wrapper; a published table view needs re-publishing to get it. Opt-in, because
  independent island scopes are Livewire's documented default. Found by an application whose order detail
  lost page-size changes on a `live()` table; covered by `verify-island-poll-race.mjs`, which holds a tick's
  response back and fails against the previous bundle. `verify-island-cell-lock.mjs` holds the optimistic lock
  to the new ordering: an own edit during a tick lands and stays, another user's write made while the tick is
  cancelled is still refused as a conflict, and a save behind a root request leaves only after it.

## [2.2.2]

### Fixed

- **A dashboard no longer lists its tray on every render.** `WithWidgets::widgetGridData()` computed the
  tray outside edit mode too, and listing it asks every unplaced widget whether it is visible — on a
  dashboard with a default layout, whose widgets build their data to answer that, every render and every
  poll tick built the whole catalogue to draw nothing. The tray is drawn in edit mode alone, so it is listed
  there alone. Found by the first application to put a default layout on a catalogue of widgets; covered by
  `WidgetDashboardControlsTest`.

## [2.2.1]

### Added

- **A customisable dashboard can be shaped the way a real application's was.** Found by moving an application's
  own dashboard onto `Dashboard` / `DashboardPage`: its controls did six things the framework's could not, and
  each is now a declaration on the `Dashboard` (and a protected hook on a hand-written `WithWidgets` host):
  - `defaultLayout()` — what somebody sees before arranging anything, as keys in order with an optional size
    (`['kpi' => 'L', 'queue' => [2, 1], 'money']`); may depend on the user. Everything else declared starts in
    the tray, and Reset comes back here rather than to the whole declaration (`Support\DefaultWidgetLayout`,
    host hook `defaultWidgetLayout()`, `hasStoredWidgetLayout()`).
  - `autosave()` — every change in edit mode is stored at once; the mode then ends with Done instead of
    Save and Cancel (`autosavesWidgetLayout()`).
  - `maxWidgets()` — a widget past the limit is refused on the server and the tray says why instead of
    offering add buttons (`widgetLimitReached()`).
  - `filters()` — `DashboardFilter` selections over the whole dashboard, held in the address
    (`?dashboard[period]=week`), checked against their options, and read in `widgets()` through
    `$this->filter()`; a filter bar (`wire-core::widgets.partials.widget-filters`, buttons or a select, a reset
    while narrowed) that `DashboardPage` draws beside the controls. A widget that cannot be narrowed says
    `->ignoresDashboardFilters()` and is marked "Not filtered" while a filter narrows
    (`Concerns\InteractsWithDashboardFilters`, `Support\DashboardFilterState`).
  - Named sizes — `->sizes(['S' => [1, 1], 'M' => [2, 1], 'L' => [4, 1]])` offers those names as buttons
    instead of width and height steppers (`getSizeLabel()`, `hasNamedSizes()`, `WidgetSizeOffer::named()`).
  - The tray shows a widget's `description()`, and a dragged tile's drop position is drawn as a dashed
    target (`sortable-ghost`, no JavaScript).
  Hook names `widget-filters`, `widget-filters-reset`, `widget-layout-done`, `widget-tray-limit` and
  `widget-unfiltered`. Covered by `WidgetDashboardControlsTest` (21), `DashboardFiltersTest` (17) and four
  more in panels' `DashboardPageTest`. See `docs/core/widgets/index.md` § Customisable Dashboards and
  `docs/core/widgets/dashboards.md` § Filters over the whole dashboard.

### Changed

- **The ready-made layout controls offer Reset only while the user has a layout of their own.** On a
  dashboard nobody has arranged there is nothing to reset to. `Widget::group()` / `sizes()` moved into
  `Widgets\Concerns\HasLayoutOffer` (same API), which brings `Widget` back under the 300-line bound.
- **The boost guidance says how an auth screen is changed.** The `wire-modules` guideline and the
  `wire-modules-development` skill said who owns what — Fortify the security, `wire-module-auth` the screens —
  but not where a project adapts them, so an agent in an application signing in by username read the
  identity field posting under `fortify.username` as a package bug and wrote a workaround. They now name the
  seams: `AuthForms::extend()` for fields (and the three screens that post Fortify's `email`), the layout key,
  rebinding a Fortify response contract, `Fortify::*View()` inside `<x-wire-module-auth::screen>`, and
  `'views' => false`.


## [2.2.0]

### Added

- **Touch-built controls on a phone: `->touchOnMobile()` and `wire-core.mobile.touch`.** One switch
  (on `Foundation\Concerns\HasNativeControl`) on every select and picker renders a control made for a thumb
  below the mobile breakpoint, keeping every feature the field has — which the browser's element does not.
  One precedence for every surface: `native()` > `touchOnMobile()` > `nativeOnMobile()`. A select gets a
  bottom-sheet list (`wire-core::partials.select-touch-sheet`) driven by the same `wireSearchableSelect`
  state: 48px rows, 16px text, the search pinned on top and not auto-focused, checkboxes and a count for
  `multiple()`, "Done" and "Clear all", full height when searchable and content height when not; remote
  search, create/edit option and disabled options all work. Covered by `verify-touch-select` (20 checks).
  See `docs/forms/fields/select.md` § Touch list on phones.
- **A touch wheel for dates and times on a phone.** `->touchOnMobile()` on a `TimePicker` or a
  `DateTimePicker` (any mode but month) replaces the desktop panel below the mobile breakpoint with a bottom
  sheet of columns: hours and minutes, day / month / year, or a day column beside the clock for a datetime.
  The columns are CSS scroll-snap scrollers, so the coasting and the snap are the platform's own; rows tilt
  like a drum, Android vibrates on a turn. The field's slots, bounds and disabled days decide what is valid —
  an invalid row is greyed, past a bound the wheels land on the bound, 31 February rolls to the 28th — and
  nothing is written until "Done". Each column is a `spinbutton`; the sheet reuses the grabber and traps
  focus. Controller `wireWheelPicker`; covered by `verify-time-wheel` (29 checks). See
  `docs/forms/fields/date-time-picker.md` § Touch wheel on phones.

- **A select or picker can be the browser's own control on a phone only.** `->nativeOnMobile()` on
  `Select`, `BelongsToSelect`, `DateTimePicker`, `TimePicker`, `SelectFilter` and `TernaryFilter` keeps the
  custom control from the mobile breakpoint up and renders the native `<select>` / date / time input below
  it, where a phone opens its own wheel or list instead of a cramped panel. Both are in the markup, bound to
  one state, and CSS at the breakpoint (`MobileSheet::showBelow()` / `hideBelow()`) shows one — no flash, no
  client-side switch, and no sheet drawn for that field. The native twin takes `{id}-native` and an
  `aria-label`; `required()` becomes `aria-required` on both halves so the hidden one cannot block the form.
  Global default `wire-core.mobile.native` (`WIRE_MOBILE_NATIVE`, `false`). A control whose phone
  counterpart cannot do the job at all stays custom: remote search, create/edit option. Everything else goes
  native, and what a phone's control cannot show is made up for: a clock step (`minutesStep()`/`hoursStep()`,
  every `TimePicker`) renders a native `<select>` of the slots instead of `<input type="time">`, whose `step`
  iOS ignores — beside a native date input on a datetime, joined into one state by the new
  `wireNativeDateTime` controller — and the bounds and disabled dates, which a phone's wheel ignores, are
  validated on the server (below). Native controls are 16px below `sm`, so iOS Safari does not zoom in on tap. Resolved once by
  `HasNativeControl::getNativeControlMode()` into the new `Foundation\Enums\NativeControlMode`.
  See `docs/forms/fields/select.md` § Native on phones only and `docs/start/configuration.md` § Mobile.

- **Tours run on a phone, scroll to what they point at, and can span pages.** Below the sheet breakpoint
  the panel used to refuse to start; it now docks to the bottom of the screen while the highlight ring stays
  on the element, and every step — on any screen — scrolls its element into the room between the top bar and
  the panel instead of pointing at something below the fold. A control a phone does not show (the sidebar is
  a drawer there) is skipped like any hidden one, and the counter says the tour got shorter. The tour waits
  for the page to stop moving before it plans, so a drawer mid-slide is not counted as showing.
  `TourStep::on($resource, $page = 'index')` puts a step on another page of the same zone: "Next" navigates
  there with the tour in the query string, the host renders on that page only for an unfinished tour at a
  step really on it, and the counter is carried across so it reads the same on both pages. "Back" returns
  across the page boundary. Covered by seven tests in `TourAcrossPagesTest` and the `verify-demo-tour` and
  `verify-tour` drivers. See `docs/core/tour-step.md` § On Another Page.

- **A tour step never leads into a 403, and a tour left halfway picks up where it was left.** A step on
  another page is offered only when that page's route lets this person in: core gains
  `Foundation\Routing\Contracts\AuthorizesUrls` (answered "yes" by `UnguardedUrls` until something routes),
  and `wire-panels` binds its existing `RouteAccess` to it, so the question is the route's `can:` middleware
  put to the Gate — the same one the admin's entry and the account link already ask. And each step shown is
  recorded (`TourAcknowledgement::reach()`, bounded to the tour's steps server-side, under `reached` in the
  tours bag and stamped with `since()`), so somebody who clicks away mid-tour meets it again at that step —
  or, when that step was on another page, at the last one before it, so "Next" leads back on. Finishing,
  skipping and replaying clear it; a late request after "Finish" cannot reopen it. Covered by
  `TourProgressTest` (9), two more in `TourAcrossPagesTest`, one in panels' `RouteAccessTest`, and seven new
  checks in `verify-demo-tour`.

- **A tour can ask before it starts, and be put off.** `Tours\TourWelcome` opens a tour with a card in
  the middle of the screen — a heading, a line or two, and two buttons — instead of dimming the page and
  pointing at something uninvited. Opt-in per tour through `Tour::welcome()`, and shown only when the tour
  starts from the top: somebody carried onto a page by `TourStep::on()`, or returning to a walkthrough they
  left halfway, is put back where they were rather than asked whether to start something already running.
  The plan is built before the card is shown, so a tour with nothing it can point at still does not greet.
  "Later" is the third outcome, and the first that is not final — finishing and skipping are one call
  because both are decisions. It is stamped with the **session id** rather than a clock, so "not in this
  sitting" means the same on the `session` driver and on `database`, where a bare flag would have been a
  skip under another name; no duration to configure and no time zone to get wrong. Each one is counted
  under `postponed` in the tours bag, and the one that spends `Tour::postpone(int $times)`
  (`wire-core.tours.postpone`, `WIRE_TOURS_POSTPONE`, default 3) acknowledges the tour rather than
  recording a fourth state — so a greeting cannot return for ever. `postpone(0)` removes the button, and a
  tour that never offered the choice records nothing when the event is forged. Escape dismisses the card
  and means the same as Later. Five element hooks (`tour-welcome`, `-heading`, `-text`, `-start`,
  `-later`), `tour_start` / `tour_later` in both locales, and `TourWelcome::view()` for an application's
  own markup, included inside the tour's Alpine scope with `greeting`, `begin()`, `later()` and the
  `welcome` payload in reach. Covered by `TourWelcomeTest` (23), one more in `TourAcknowledgementTest`,
  and the new `verify-tour-welcome` driver (14 checks). See `docs/core/tour-welcome.md`.

- **A "replay the tour" button anywhere, not only in the user menu.** The menu entry is drawn only where a
  tour already claims the screen, so forgetting it there is enough — the browser reloads the page it is on.
  A trigger anywhere else is for a tour that runs where the person is not, and forgetting alone appears to
  do nothing. `TourState::replayNow()` forgets it *and* answers with the way to the screen it runs on: the
  address is built from the tour's own `zones()`, `resource()` and `page()` through `ResolvesPageUrls`,
  checked against the page's own rules with `AuthorizesUrls`, and carried in the same query a cross-page
  step already travels by, so the tour is running when the page opens. It is never taken from the request —
  what the first replay refused was a redirect target held in a public Livewire property, which is writable
  from the browser. Null is a real answer, for a tour scoped to nothing narrower than a zone or one whose
  page this person may not open, and the tour is forgotten either way. `Tours\TourDestination` is an
  extraction rather than an addition: `TourHost` already answered "where is this tour's page, and may this
  person open it", and this is the second asker. `TourState::postpone()` and `acknowledge()` are public
  beside it, which is what a test uses. See `docs/core/tours.md` § Replaying, which now shows the four ways
  to put the button on a screen — its own view, a table's header action, a render hook, and an entry of
  your own in the user menu.

- **A browser-sessions card on the profile page.** `BrowserSessionManagement` lists where the
  account is signed in — platform, browser, IP address, last activity — and, after the password,
  ends every other session: it deletes their rows on the `database` session driver and calls
  `logoutOtherDevices()` so `AuthenticateSession` ends them on any driver, keeping the current one
  signed in. On by default (`wire-module-users.profile.browser_sessions`); the list needs the
  `database` driver, the button does not. See `docs/modules/users.md` § Your Own Account.

- **A dashboard can keep more than one arrangement, each under a name.** The preference store has carried a
  `view` dimension since it was a table's — a saved view is the same bag under a name — and the dashboard
  side passed it through and never drove it: `widgetLayoutView()` was a seam with nothing on the other end,
  so the feature existed in the driver and nowhere a user could reach it, while `Table::savedViews()` had
  had the whole thing for a year. `Dashboard::savedLayouts()` is the opt-in, separate from `customisable()`
  because the wishes are — one is "you may rearrange this", the other "you may keep several arrangements",
  and the second is a switcher above the grid that a dashboard with one layout does not want. On the host:
  `saveWidgetLayoutAs()`, `applyWidgetLayout()`, `deleteWidgetLayout()` and `getWidgetLayoutNames()`, with
  the shipped controls gaining a "Save as…" and a switcher that appears once there is something to switch
  to. **Applying is a copy, not a pointer** — the saved arrangement is written onto the current layout, the
  way `applyTableView()` does, so nothing has to remember which name is in use and the answer survives a
  reload without a second piece of stored state to disagree with the first. Saving while the editor is open
  keeps the draft; on a dashboard nobody has arranged it captures what the grid shows, since a name over
  "the declaration" would restore nothing. Covered by ten tests in core and four in panels, and driven in a
  browser by `verify-dashboard-customise` — save, rearrange, switch back, delete.

- **`make:wire-dashboard` generates the page that makes the dashboard reachable.** It wrote a declaration
  and stopped: a dashboard that declares no `pages()` is routed nowhere, so the generated class appeared in
  the menu as an entry with no link and answered 404 at every address — after being registered, which is
  what made it read as a framework bug rather than as half a generator. The command now writes
  `app/Livewire/Dashboards/Show{Name}.php` beside `app/Dashboards/{Name}Dashboard.php`, and the stub
  declares the `pages()` that ties them together. The page extends wire-panels' `DashboardPage`, so
  **wire-panels generates it**: the new `make:wire-dashboard-page` command, with its own publishable stub
  (`wire-panels::stubs`), which core calls *by name* — the one thing a package may know about a package
  above it. Without wire-panels the dashboard is still written, with a line saying what to install; the
  declared `pages()` is inert until something routes and correct the moment it does. `--no-page` writes the
  declaration alone. Covered by a panels test that generates both halves, loads them, registers the
  dashboard and asserts `Route::wireResources()` registers a URL for it — the assertion that fails against
  the old stub.

- **`wire-admin:install` writes the dashboard the admin opens on.** An admin needs a page of its own to
  land on and there was none: the shell's own address forwarded to whichever screen sorted first in the
  sidebar. Measured on a clean `laravel new` → `wire:install --all` → sign in: zero dashboards registered
  and `/admin` redirected to `/admin/media`, the media library, because its navigation group happens to
  sort above the others; an application with no modules at all had nothing to forward to and answered 404
  at its own address. The installer now scaffolds `app/Dashboards/OverviewDashboard.php` and
  `app/Livewire/Dashboards/ShowOverview.php` and registers the first in `config/wire-core.php`. Both files
  are the application's — a dashboard counts *your* rows, so the shipped one counts what every Laravel
  application has (users, verified, new this week) and says to replace it. It claims the panel's own path
  (`routePrefix()` of `ConfiguresRoutes::ROOT`), so `/admin` **is** the dashboard rather than a redirect,
  and its menu entry names no group, which puts it above every group a module declares. Nothing is
  overwritten, both halves are idempotent, and a config that is not published yet leaves the pair on disk
  with the line to add. The clean-install gate asserts the landing is a widget grid rather than a forward,
  in the shell and in a browser.

### Changed

- **A resource page and another route can no longer share a path — in either order.** Laravel keys routes
  by method and URI, so a second route at a path does not shadow the first: it replaces it, name and all,
  without a word. `Route::wireResources()` guarded only the entry at a group's root (`wire.home`), and only
  against routes registered before it; a page could replace a route of the application's, and a route
  further down the route file could replace a page and leave its menu entry rendered and linking nowhere.
  The new `Routing\RouteClaims` records what the macros register. A page whose path a route already answers
  is refused with `ResourceRoutingException::pathTaken()`, and a route registered over a page later is
  refused with `pathTakenLater()` once every route is loaded — at boot, so `route:cache` refuses it too
  rather than caching the broken set. **This fails where it used to pass**: an application that has such a
  collision today stops at boot, with a message naming the resource, the page, the path and the route in
  its way. The entry at the root yields in both orders — a route the application puts there, before the
  group or after it, is its own claim on the root — and a page routed twice over itself, a landing page
  taking the root from the entry, one path on two hosts, and a collection swapped wholesale (installing
  cached routes) all still pass. Covered by eight tests in `RouteClaimsTest` and checked against the
  workbench in both orders. See `docs/panels/routing.md` § The URL shape.

### Fixed

- **Every select surface renders through one partial.** The native `<select>` was written four times
  (forms `Select`, `BelongsToSelect`, table `SelectFilter`, `TernaryFilter`) and the copies had drifted;
  `wire-core::partials.select-control` now owns the combobox and the native element for all seven select
  surfaces, and `native-select` is its only `<select>`. `searchable-select` stays as an alias for views that
  include it directly. `BelongsToSelect` renders the base `select` view; its own view is gone.
- **The combobox honoured `disabledOptions()` nowhere** — only the opt-in native `<select>` did. Disabled
  options now render disabled, cannot be picked, and are stepped over by the arrow keys.
- **Combobox options keep the order they were given.** They reached Alpine as a JS object, which lists
  integer-like keys ascending, so a relationship select ordered by name came out ordered by id. They now
  travel as `[value, label]` pairs (values still strings, as before). Remote-search results are unchanged.
- **The column header filters ignored the filter's own settings.** They read the sheet default straight from
  config, so `->native()` and `->sheetOnMobile()` on a `SelectFilter` / `TernaryFilter` changed its panel
  control and left the header one alone. Both now render from the filter.
- **`BelongsToSelect` lost `sheetOnMobile()`, `mobileBreakpoint()`, extra input attributes and disabled
  options** — its copied view never passed them. It also rendered an empty native list under
  `->searchable()->native()`, because the relationship query was skipped for "searchable, not preloaded".
- **`DateTimePicker` held its bounds in the browser only.** `minDate()`, `maxDate()` and `disabledDates()`
  were drawn by the picker and never validated, so a typed value — or a phone's date wheel, which on iOS
  ignores `min`/`max` — saved anything. The field now adds `Validation\Rules\DateWithinBounds` whenever it
  has something to hold (messages in `wire-forms::fields.date.*`, bounds named in `displayFormat()`).
- **A native time with seconds dropped them.** The input carried no `step`, and the browser's default is a
  minute. `DateTimePicker::getNativeStep()` now derives it from `secondsStep()` / `withSeconds()`,
  `minutesStep()` or `hoursStep()`; a `TimePicker`'s native input steps by its slot interval. The native
  input also carries the field's extra input attributes, which it silently dropped.
- **A multiple native filter select offered a "none" row**, which a multiple list has no use for.
- **A native single select with no placeholder showed its first option while the state was null** — the
  field looked filled and submitted nothing. It now always starts on an empty row: a real choice labelled by
  the placeholder or `—` on an optional field (how a phone clears it), disabled and hidden on a required one.
- **A select resolved its options twice per render**, and looked up a label for a selection already in the
  list — two options queries for a `BelongsToSelect`. `Select::getRenderedOptions()` resolves the list once
  and asks for a label only for a value the list does not carry, appended rather than moved to the top.
- **`SelectFilter::searchable()` pinned the control custom** instead of lifting an earlier `->native()` back
  to the default, so the global mobile-native switch could never reach a searchable filter.

- **The tick in a table's selection checkbox was a hairline.** The table is the only surface in the
  stack that draws a checkbox by hand — the row box is a `role="checkbox"` button, because Alpine
  owns the selection and a range sweep has to survive a shift-click a native input would eat — and
  it borrowed Heroicons' solid `check` for the mark. That glyph is a filled silhouette about 1.2px
  thick at 16px spanning its whole viewBox, so inside a bordered 16px box it came out as a hairline
  pressed into the corners, a pixel down and right of centre because `absolute inset-0` anchors to
  the padding box while `h-4 w-4` insisted on the full 16. Beside the native checkboxes the rest of
  the stack draws (wire-forms' `Checkbox`, `CheckboxList`, wire-core's checkbox entry, all styled by
  `@tailwindcss/forms`) it read as a different control, and `compact()` — more rows, less
  surrounding white — is where it stopped reading at all. The mark is now `table:checkbox-check`
  from wire-table's own icon set: 16x16, stroked at 2 units with round caps, inset clear of the
  border, and stretched to the button's content box so it centres itself — 1.75px of ink against
  1.2. It also **draws itself in** over 200ms when a row is selected, and the partial-selection bar
  (`table:checkbox-indeterminate`) is drawn at the same weight so the two states of one checkbox no
  longer look like two different checkboxes. Row, header and card select-all share one resolved
  string. See `packages/table/resources/icons/table.php`.
- **A field's `columnSpan()` was drawn against no grid at all, and three surfaces disagreed about what it meant.**
  Every item emitted one fixed `sm:col-span-N` while the grids around it ramped elsewhere — `Grid`, `Section`
  and an infolist reach their columns at `md` (`ResponsiveGrid::cols()`), while a step, a tab, a fieldset, a
  record panel and a repeatable entry reached theirs at `sm` through five copies of one local `match` — and a
  wire-forms field had a **third** map that stopped at two columns. Measured on a new
  `/previews/forms-grid-spans` screen before the fix: a `Section` declaring one column until `md` drew two
  uneven ones at 700px (494px and 510px), because a span-2 field asked for a column that was not there and
  CSS Grid answered by adding it; and at 1400px a `columnSpan(3)` field in a three-column grid was 369px —
  exactly as wide as its one-column neighbour — because the forms wrapper emitted **no class at all** for a
  span of 3 or 4, while `columnSpanFull()` was drawn as two columns rather than the row. A span is now
  resolved against the grid the component was told it is in (`HasColumnSpan::inGridOf()`, set by the layout
  that owns the grid) through `ResponsiveGrid::span()`, so it steps with the columns
  (`sm:col-span-2 md:col-span-3`) and is capped by them: a span wider than the grid is the full width of the
  grid, never an invented track. The five local `match` copies are gone — the field ladder is
  `ResponsiveGrid::fieldColumns()`, one owner beside the `cardColumns()` the widget grid uses — and the forms
  wrapper delegates to the canonical owner like every other surface. `columnSpan(5)` in a four-column grid now
  means four columns rather than one. Covered by new PHP tests in core and forms, and by
  `verify-grid-spans`, which measures the rendered track count against the declared column count at three
  widths — the only witness there is, since an over-wide span renders a page that still looks like a page.
- **`TableWidget` was still documented as wire-core's, two versions after it moved.** The dashboards page
  composed one in a `WithWidgets` example with no namespace anywhere on the page, and the wire-core
  guideline listed it beside `ChartWidget` and `CustomWidget` as though it shipped there — so both a reader
  and an agent would write `use NyonCode\WireCore\Widgets\TableWidget;`, which is the class 2.0 removed.
  The example now carries the full import block it always needed (`NyonCode\WireTable\Widgets\TableWidget`
  among them) and a line saying which package each half comes from; the wire-core guideline names it as
  wire-table's, and the wire-table guideline describes it at all, which it did not.

- **Pressing Customise halved every full-width widget.** The editor starts from the arrangement the
  declaration describes, and `WidgetLayout::fromWidgets()` read `columnSpanFull()` as one column — so a row
  of figures across the top of a two-column dashboard dropped to half width the moment the editor opened,
  before anybody had touched it. Found by putting the feature on a real application's zone dashboards,
  which all lead with such a row. `'full'` now becomes the grid's own column count.

- **A dashboard's draft was a public property, so the browser could write one and save it.** The host keeps
  the arrangement being edited, the editor's own mode, each widget's filter and the fetched deferred widgets
  in public Livewire properties — they have to survive the round trips a drag makes — and a public property
  is writable from the client unless it says otherwise. Measured: a client set `editingWidgets` true, wrote
  500 invented placements into `widgetLayoutDraft` and called Save. All 500 were stored verbatim — 15 kB in
  that user's preference row, and nothing caps it — and the dashboard then rendered **empty**, because
  `apply()` drops every key the declaration does not have and there was nothing else left. Self-inflicted
  rather than cross-user, and silent either way: no error, and the way out is a Reset the user has to know
  about. All four properties are `#[Locked]` now, so the only way in is the methods that check a key against
  the declaration and a size against the grid; and what is written is narrowed to the declared keys anyway
  (`WidgetLayout::only()`), which also cleans a stored layout left by an older declaration — a renamed
  widget stops being carried around the first time that user saves.

- **A widget could be made wider than the dashboard it sits on, and the whole grid paid for it.**
  The resize steppers were bounded by the widest grid there is (four columns) rather than by the
  dashboard's own `columns()`, and a tile wider than its grid does not clip — CSS Grid *adds* the
  missing track. Measured on a three-column dashboard at 1000px: stepping one tile to four columns
  turned a declared two-track grid into `269px 269px 153px 153px`, so every other widget on the page
  was squeezed into a sliver, with no error and nothing in the console. The same disagreement ran the
  other way at every width below `md`: a span was emitted as `sm:col-span-2` while the widget grid is
  one column until `md`, so between 640 and 768px a one-column dashboard silently became two uneven
  ones (measured: `216px 377px`). Spans are now resolved against the grid's own ladder —
  `ResponsiveGrid::span()`, beside the `cols()` that builds it, so the two read from one set of
  numbers — and step with it (`md:col-span-2 xl:col-span-3` for three columns on a three-column
  dashboard). Nothing a dashboard declares changes; what changes is that no span can reach the page
  that its grid cannot honour.
- **`Widget::sizes()` narrowed nothing.** It has been documented since it shipped as the way to say
  which sizes a widget looks right at — "letting a user find that out by dragging is worse than not
  offering it" — and `getSizes()` had no caller anywhere in the repository: only `getDefaultSize()`
  reached past it for the first pair. A widget declaring one size could still be stepped to any of
  the grid's twenty-four. The declaration is now the offer: the width buttons walk the offered widths
  (taking the height that width is offered at, so a `[[2, 1], [4, 2]]` has both pairs reachable), the
  height buttons walk the heights offered at the current width, a button with nowhere to go is drawn
  disabled, and the server snaps whatever the browser sends to the same answer. Both bounds — the
  declaration and the grid — have one owner, `Widgets\Support\WidgetSizeOffer`, because they are the
  same question asked twice.
- **`wireResources()` inside a nested group replaced the application's route at the group root.**
  Laravel merges the prefix into every layer of the group stack, so the last layer already carries the
  whole path; `ResourceRoutes::groupPrefix()` joined all of them, and a middleware or name group nested
  under `prefix('sales')` answered `sales/sales`. The root check never matched, `wire.home` was registered
  over the application's route at `sales` and took its name with it — silently, and against the documented
  promise that the entry never replaces a route already at that path. It is the shape a gradual migration
  needs (`->name('sales.')` on an inner group, beside hand-written routes that keep their old names). The
  prefix is now read off the last layer alone; a single group behaves as before. Covered by a regression
  test in `PanelEntryTest`.
- **A tablet can reach the row's actions.** A tablet is wide enough for the desktop table, so it got
  neither the stacked card's buttons nor anything a finger can do with a double click, a right click or a
  key — a table whose record actions were all gestures offered none of them on an iPad. The row now keeps
  each gesture for a finger: a tap is a click, a double tap a double click (counted by the table, so Safari
  does not zoom instead), a long press the right click. The menu a finger opens adds every behaviour-only
  record action it does not already hold (`Table::getTouchMenuActions()`), and a table with an actions
  column shows a `⋯` there on a touch screen. Nothing to declare; `recordActionButtonsOnMobile(false)`
  and `contextMenu(false)` turn it off, and a mouse sees none of it.
- **A total is formatted the way the cells above it are.** A summary read only `summaryDecimals()`,
  so a `numeric(2)` column of `1 089,75` totalled as `1089.75`. Without `summaryDecimals()`, a
  column's `numeric()` or `money()` now formats its summaries too, through the same `FormatsState`
  owner the cells use. `summaryDecimals()` still wins where it is set, and counts stay bare.
- **A `CollectionDataSource` sorts text by the application's language.** Rows were ordered byte by
  byte, which put every accented capital after `Z` — `Černý` after `Veselý`. Text is compared with
  the `intl` Collator for `app()->getLocale()`, or without accents where the extension is missing;
  numbers compare as numbers and an empty value sorts first, as a database would. Several sort
  clauses are one comparison now, the first deciding and the next breaking its ties.

## [2.1.1]

### Fixed

- **A table inside another table's page keeps its own rows.** Livewire 4 applies an island fragment by
  searching the component's DOM for the marker with the fragment's token, and the search does not stop
  at a nested component (`renderIsland()` passes no `hasReachedBoundary`; `walkElements()` honours
  `stop()` only for the element that matched). The token names the compiled island view, so every table
  on a page shares `data-region` and `action-modals` — and a sort or page size on the outer table landed
  in the nested one: the outer grid did not change, the inner one showed its rows and threw
  `isSelected is not defined`. wire-core now hides the same-token markers of nested components for the
  length of one message (`support/island-scope.js`). Present in every Livewire 4.x up to 4.4.6; remove the
  workaround once Livewire scopes `renderIsland()` to the component
  ([livewire/livewire#10737](https://github.com/livewire/livewire/pull/10737)).

## [2.1.0]

Includes everything listed under [2.0.1], which was not released on its own.

### Added

- **A person lands in their zone after signing in — `Route::wireZoneEntry()`.** With several zones,
  `/` belongs to none of them, and the only answer an application wrote there was a page of links, so
  a person who works in one zone chose it again after every sign-in. `Route::wireZoneEntry('/')` (or
  `wire-panels.routes.zone_entry.uri`) routes that address as `wire.zones` and decides without asking
  whenever there is one answer: the person's own `HasPreferredZone::preferredZone()`, else
  `routes.zone_entry.primary`, else the only zone they may enter. Each counts only if the zone's
  `can:` middleware lets them in, so a stale preference or a primary zone behind a permission they
  lack falls through instead of ending in a 403. A real choice shows `routes.zone_entry.view`
  (`$zones` key => URL, and `$primary`), and `?choose` shows it on request — the link a zone
  switcher's "all zones" entry wants. `ZoneDirectory` reads the zones off the router, so zones
  declared in a route file count the same as `routes.zones`. See `docs/panels/routing.md` § Zones.
- **The admin answers at its own address — `wire.home`.** Every page lives under the prefix, so
  `/admin` itself was a 404. `wireResources()` registers `wire.home` (`{zone}.wire.home` in a zone)
  at the group's root unless a landing page or an application route already has it; it sends the
  person to the first sidebar entry they may open, in the sidebar's order, skipping routes whose
  `can:` middleware the Gate refuses (`RouteAccess`). Nothing they may open is a 403, nothing
  registered a 404. The brand links there when it names no URL.
- **`Route::wireResource($class, pages: [...])`** routes only the named pages of a resource — a
  person's own account in every zone, without the user management beside it.
- **The own account is linked beside every sign-out, in whichever zone.** `ProfileLink` asks the
  current zone first and then wider; before, the user menu linked to the profile only where the
  current zone routed the users resource.
- **`wire:install` prepares the user model.** A module-auth setup step adds
  `TwoFactorAuthenticatable`, and `PasskeyAuthenticatable` with `PasskeyUser`, for the features
  `config/fortify.php` switches on. On a clean install the sign-in screen offered passkeys to accounts
  that could never hold one, and the profile drew neither card. The editing is
  `Foundation\Setup\ClassSource`, one helper for adding a trait or an interface to an application
  class.
- **`wire:install` sends a person who signs in to the admin.** Fortify publishes `home` as `/home`,
  which a fresh application does not route; a suite step points it at the admin's own address. An
  application that already changed `home` is left alone.
- **`composer verify:install` — a clean-install gate.** It creates `laravel/laravel`, requires every
  package from `packages/*`, runs `wire:install --all`, signs in, opens every sidebar entry and makes
  a browser pass. The skeleton and the workbench are wired by hand and cannot see an installer gap;
  this starts where a new user starts. CI runs it from `.github/workflows/clean-install.yml`.

### Fixed

- **A table over a `CollectionDataSource` draws.** The docs promised that a table with
  `->dataSource(new CollectionDataSource([...]))` and no model searches, filters, sorts and pages;
  it threw "No model or query defined for table." It now fetches through the source: search,
  Select/Text/NumberRange filters (the source understands `LIKE`, `BETWEEN` with an open end and
  `IS NULL`, and compares backed enums by value), sorting, pagination, footer summaries over every
  matching row, and "select all matching" with bulk actions. Rows reach columns and actions as a
  read-only `CollectionRow` model. What only a builder can do — `DateFilter`, `Filter::query()`, a
  search or sort callback, the selection as a builder — throws `CustomDataSourceException` naming
  it, once it is used.

## [2.0.1]

### Added

- **`php artisan wire:install` sets the application up, not just the packages.** Every package
  installer already knew what was still missing and said so — nine lines across seven packages,
  from "Run: php artisan migrate" to "`wire-core.audit.enabled` is off — nothing is being recorded
  yet" — and none of them could act on it. They can now. The command works through eight steps after
  the packages are installed: the outstanding migrations, a `Route::wireResources()` group written
  into `routes/web.php` under a prefix and middleware it asks for, **the first administrator**
  (with the super-admin role where the application has roles), `storage:link`, audit recording,
  stored notifications, the settings cache, and the frontend build.

  The first administrator is the one that was missing entirely: every package installed, every
  migration run, the shell scaffolded — and then a login screen with no account behind it and no
  command anywhere in the stack that made one. The documented answer was `php artisan tinker`.

  Each step detects, then asks, then acts, so a second run is quiet; `state()` may only look, which
  is what puts the whole phase under `--dry-run`. A step that *cannot* run — no database, no user
  model, no `routes/web.php` — reports why instead of being offered, because an installer that knows
  only done and not-done has to offer "run migrations?" to an application with no database, and then
  the answer is yes and the run dies inside a spinner with a PDO exception.

- **`php artisan wire:user` — an account, whenever one is wanted.** The installer's step makes the
  one that gets you in and stops there, because an installer that offered to add another
  administrator on every run is one nobody could run twice safely — which left the *second* account
  with no answer but `php artisan tinker`. `--name`, `--email`, `--password`, `--super-admin` and a
  repeatable `--role` make it scriptable; anything not given is asked for, and anything not given and
  not askable stops the command rather than being invented. Where the application has roles it offers
  the ones it has; the first account is asked separately whether it is the super-admin.

  Both ways in share `Support\Accounts` — the model, the column names and the roles, which are the
  application's rather than the package's. The step keeps only the decision of *when* to offer.

- **`WireCore\Foundation\Setup` — a package can contribute a setup step.** `SetupStep`,
  `SetupConsole`, the three states and a `SetupRegistry` a package registers into from its
  `registeredPackage()` hook. The steps live with the packages that know what they are about;
  `wire-suite` collects, orders and asks, and never learns what a media disk or a super-admin role
  is. `apply()` asks through a `SetupConsole` rather than a command, so a step is testable without a
  terminal.

- **`EnvFile`**, for the steps that flip a switch the config reads from the environment. `.env` is
  key=value and is the file the config already defers to; a published config is PHP, and editing it
  means a parser or a regular expression over somebody's source.

- **`wire:install` is a wizard in numbered steps, and it asks twice.** The stack first; the
  ready-made areas second, and only when the admin shell is part of the answer — ticked now or set
  up by an earlier run — because a module renders inside the panel and offering one without it is
  offering a screen with nowhere to appear. Each stage prints `Step N — …`, counted as the run goes
  rather than promised up front, since `--all` asks nothing and `--dry-run` installs nothing. The
  catalogue says which question a part belongs to through `Install\ComponentGroup` (`Stack`,
  `Module`, `Tooling`).

- **A part you untick takes its setup steps with it.** `SetupStep::package()` names the composer
  package a step belongs to; one that was offered and left out is not asked about afterwards —
  unticking the media module no longer ends in a question about linking its public disk. A package
  that was never a question (already set up, outside the catalogue) keeps its steps, and the
  migrations belong to `nyoncode/wire-suite`, which nobody can untick.

- **Three setup steps for what the sign-in and the role screens stand on.** `ConfigureFortify`
  (wire-module-auth) runs `fortify:install` — without it the screens are registered and their routes
  are not, so the login page is a 404 — and then asks which of registration, password reset, e-mail
  verification, two-factor and passkeys to have, ticked as the published config has them, and
  comments or uncomments each — a whole options array at a time, which is the shape Fortify
  publishes two-factor and passkeys in. It never offers the two features the profile cards are
  built on. `EnableTeams` (wire-module-users) asks whether roles are
  scoped to teams and sets `permission.teams` — in the file and in the running process — the team
  model and the relation; `EnableRoles` then runs `permission-extended:install` rather than a second
  copy of its model patching. Teams comes first because that installer ends in a `migrate` of its
  own, and Spatie's migration reads the switch as it makes the tables. Tables already made without
  teams count as "no", so the question is not put to every later run.

- **`php artisan wire:assign-role` — roles for an account that already exists.** `wire:user` gives
  roles only to the account it has just made, so an existing account had no way to get one. The
  command takes the address, a repeatable `--role` and `--team`, and never touches the name or
  password. `Accounts::assign()` takes the team; one the account is not a member of is refused
  (`Teams::isMember()`), because the role would sit where the switcher never offers it.

- **The super-admin is global, asked for, and never a role among others.** It can do everything, in
  every team — and with teams on it could not: an assignment made inside a team only counted while
  that team was current. It is now given only by `Accounts::makeSuperAdmin()`, as a global assignment
  (`laravel-permission-extended` 1.1's `assignGlobalRole()`, the only kind its gate honours with teams
  on), so it needs no team and the first administrator of a new installation can be one. It is its
  own question: `--super-admin` on `wire:user` and `wire:assign-role` (confirmed wherever somebody can
  answer, and never with `--team`), and a confirmation in the installer that says what it means.
  `--role=super-admin` is refused, `wire:user --admin` is gone, the roles select never offers it, and
  saving a user keeps it rather than stripping it.

- **The users screen shows the members of the current team.** With teams on, authorization was
  per team — Spatie scopes every permission read — and the data was not: anybody who could list
  users in one team listed everybody, and opened any account by its URL. The list, the view and
  edit pages and every row action now go through `Teams::scopeMembers()`; an account outside it is
  a 404, and a forged key finds nothing to act on. A super-admin and an administrator whose ability
  comes from a global role (`Teams::seesEveryTeam()`, over permission-extended 1.1's
  `hasGlobalPermission()`) see every team. An account created by a team's manager joins that team
  (`Teams::admitToCurrentTeam()`). There is no switch to turn this off.

- **The roles screen is scoped to the team, and two roles are guarded.** With teams, a team's
  manager sees the global roles (read-only) and their own team's roles; another team's role is not in
  the list, not by URL (404), not to a forged row action (`Teams::scopeRoles()`, shared by the role
  pages through `Concerns\ResolvesScopedRecord`). A role a manager creates belongs to their team
  (`Teams::placeNewRole()`). `Roles::mayChange()` decides Edit and Delete everywhere, teams or not:
  the super-admin role is never changed on these screens, and the administrator role
  (`wire-module-users.admin_role`, `admin`) only by a super-admin — who alone is offered it in the
  user form's roles select.

- **Whose account may be touched: `Support\AccountGuard`.** A super-admin's account is changed only by
  a super-admin — nobody else sees Edit or Delete on it, and its edit page is a 403 — and the last
  super-admin is never deleted, not even by itself from its profile. A team's manager gets **Remove
  from team** (`Teams::removeMember()`, which takes the account's roles in that team too) instead of
  Delete, and **Send password reset link** instead of the e-mail and password fields, which are locked
  on their form and stripped from the save. **`php artisan wire:revoke-role`** takes roles away —
  team, `--global`, or `--super-admin`, refusing the last super-admin without `--force` — which had
  no way back before but the database.

- **`team-admin` and `admin`, and `wire:assign-role --global`.** The team manager role
  (`wire-module-users.teams.admin_role`) and the administrator role (`admin_role`) are made the first
  time they are given, carrying the abilities of the user and role screens (`Permissions::abilities()`
  — exact names, because a granted `users.*` is a name). `--global` gives roles in every team at once
  (`Accounts::assignGlobal()`), which is how the administrator is held. A role given by name is now
  found among the global roles and the team's own, preferring the team's; it used to be a
  `firstOrCreate` by name that could pick up another team's role of that name.

- **Nobody hands out more than they hold.** A team's manager could tick any permission into a role of
  their team, give it to themselves, and hold what nobody gave them; the role form did not check the
  permissions at all. `Support\RoleGrants` is the one owner of that rule: the role form offers only
  the permissions its editor holds, the roles select only the roles whose every permission they hold,
  and both saves are narrowed to that change — what the editor may not change is kept as it was, and
  a forged addition is not written. It also carries the super-admin and administrator-role rules the
  role sync used to spell out itself.

- **`SetupConsole::select()`**, the plural of `choose()` — "which of these" — returning its default
  unattended. **`Foundation\Setup\ConfigFile`** for the one config value with no `env()` behind it:
  it rewrites a single-line `'key' => value,` that occurs exactly once and returns `false` for
  anything else, rather than adding a key or widening a regular expression over somebody's config.

- **A question asked after a step ran another command is drawn where somebody can see it.** Laravel
  Prompts keeps its output in a static that every command run points at its own, and only
  `Command::call()` puts it back — `Artisan::call()` does not. The package installers and
  `fortify:install` left it on their buffers, so every setup question after Step 3 was drawn into a
  buffer and the wizard sat at a prompt nobody could see. A call with `--no-interaction` did worse:
  Prompts then believed nobody was there, and every later question answered itself with its default —
  the routes were written without asking and the first administrator was skipped for want of an
  e-mail address. `CommandConsole` points Prompts back at the terminal, and at a person, before each
  question.

- **The first administrator can be made a super-admin in the run that set roles up.**
  `permission-extended:install` patches the user model on disk after the application booted, and PHP
  cannot load a class twice, so the in-process check went on saying there were no roles. The account
  was made without one, and the only person who could sign in got a 403 on the users screen.
  `Roles::waitingForRestart()` names that state, and the super-admin is then given by
  `wire:assign-role` in a fresh PHP process that reads the patched file.

- **The settings cache step offers only stores that answer.** A fresh Laravel lists `redis`,
  `memcached` and `octane` in `config/cache.php` whether or not anything is behind them, so the step
  offered `redis` first — and on a PHP with no Redis extension wrote it into `.env`, after which every
  settings read threw. Each store is now asked for one key before it is offered.

- **`composer workbench:clean`** resets the testbench skeleton — published views that shadow the
  packages' own, published migrations that collide with the workbench's, the layout scaffolds and
  the Fortify and permission config the setup steps leave behind — and rebuilds it.

- **`composer test:browser` — a pilot of Pest browser tests.** `pestphp/pest-plugin-browser` runs a
  real Chromium through Playwright from inside a Pest test, against the same Testbench application
  the feature tests use. One journey is ported — the password reset by code, typed digit by digit
  into the OTP boxes — beside its CDP driver, and `architecture/plans/pest-browser-pilot.md` records
  what each is worth. The plugin needs PHP 8.4 and Symfony 8, so it is not in `composer.json`:
  `composer test:browser` says how to install it where it is missing. Neither `composer test` nor CI
  runs it yet.

### Changed

- **`wire-core.notifications.default` accepts a comma-separated string.** An environment variable
  carries a string and nothing else, so `WIRE_NOTIFICATIONS_DRIVER=session,database` had no way to
  mean two drivers — which is what the notifications setup step needs to write. One name has no
  comma and is unaffected.

### Fixed

- **`php artisan wire:install` no longer sets up what is already set up.** `vendor:publish` is not
  idempotent where it matters: a migration shipped without a date prefix is stamped with the time the
  publish mapping was built, so its destination path differs in every process. Publish looked there,
  found nothing, and wrote a *second* copy of a migration the application already had — two
  `create_wire_preferences_table` files, and `php artisan migrate` failing on the second. Re-running
  after adding a module, which the docs ask for, was the way to hit it. `Install\Setup` now reads
  each part's declared publish groups and their destinations; a part with nothing left to write is
  named and left alone.
- **A failing installer now fails the command.** The exit code each package's installer returns is
  `wire:install`'s own, and the parts that failed are named. It used to come out as a green tick and
  a zero exit, which a scripted setup cannot see through.
- **`--no-interaction` reaches the installers it runs.** Each one prompts before touching a
  production application, and the prompt was drawn on this command's output from inside a running
  task spinner — the one place nobody can answer it.
- **A migration the application already has is no longer published into it a second time.** Every
  installer that publishes one wrote it whatever the application held, and the next `migrate` died
  on `duplicate column name: two_factor_secret` (Fortify's two-factor columns), `table "roles"
  already exists` (the permission installer, which only looked in `database/migrations`), or on any
  of this stack's own tables in an application that pruned its migrations into a schema dump.
  `Foundation\Setup\RedundantMigrations` is now the one owner of the question: the Fortify and roles
  steps and `wire:install`'s package installers publish through it, and each migration written is
  compared, the moment its tag is published, with the database and with every other migration the
  migrator will run (`MigrationFootprint` reads what it creates and adds). One whose schema is all
  already there is removed, and said; a partial overlap still runs. `Install\Setup` asks the same
  question, so a part whose tables are already in the database is not offered again for them.
- **The first administrator and `wire:user` check the e-mail address.** `admin` was accepted and
  made an account nobody could sign in with, and an address already in use came back as the
  database's unique-constraint error. Both now go through `Accounts::emailProblem()` — the user
  form's `email` rule, then whether the address has an account: typed, it is asked again (three
  times at most); passed as `--email`, the command fails.
- **…and the password.** `pw` was accepted, and no password at all. Both now go through
  `Accounts::passwordProblem()` — `Password::defaults()`, the rule the profile screen already held a
  new password to. Typed, it is asked for twice; passed as `--password`, a refused one fails.
- **The Users screen refuses an address already in use, and a new account without a password.** The
  first reached the column's unique index and the second its `NOT NULL`, each as a 500. The e-mail
  field is `unique()` (the record being edited left out), and the password is required on create
  and held to `Password::defaults()` whenever it is typed.
- **An answer can no longer leave `routes/web.php` or the users config a parse error.** The routes
  step wrote its prefix and middleware, and the teams step its relation, into PHP source unchecked:
  a quote in any of them took the application down. Each answer is held to its shape — a URL path, a
  middleware name, a class, a method — and asked again, three times at most, through the new
  `Foundation\Setup\Answers`, which the first administrator's questions now share. What is written is
  `var_export`ed.
- **The frontend build step no longer calls a stale build done.** `laravel new` builds the assets
  before `wire-admin:install` adds the `@source` line and the `primary` palette to `app.css`, so a
  manifest was there, the step said DONE, and the admin rendered unstyled. It is offered again when
  `resources/css/app.css` or the installed packages changed after the manifest was written.
- **`wire-core:audit-prune` no longer empties the trail on a zero.** `--days=0` computed a cut-off
  of this very second, deleted every entry and reported success; a negative period did the same.
  A period under one day — or an empty, fractional or non-numeric one — is refused, nothing is
  deleted and the command exits non-zero; `AuditLogger::prune()` throws
  `InvalidRetentionException`. `retention_days` read from `.env` is taken as a number. The docs now
  say what the trail cannot see: builder-level writes (`query()->update()`, `insert()`, `upsert()`)
  fire no model event, and wrapping one in `withoutAuditing()` never did anything.
- **The settings migration honours `wire-module-settings.table`**, and is guarded with `hasTable`
  for an application restored from a schema dump. `Settings::remove()` and `clear()` dispatch
  `SettingsSaved` with what now applies to each removed key, so a listener stops serving the old
  value. A builder-level write behind the model still fires nothing; `Settings::forget()` is
  documented as the step to take after one.
- **A password refused on the reset-by-code screen no longer costs the code.** Verifying spent it
  and the password was judged afterwards, so a confirmation that did not match sent the person back
  to `/forgot-password`. The session keeps a proof of the code it verified — the address, a keyed
  fingerprint of the digits and the code's own expiry — and the corrected attempt goes through on
  it. The address is normalised once, so a capitalised one no longer fails against the code filed
  under the lower-cased address.
- **A view or edit page on a key that resolves no record is a 404.** It rendered around nothing —
  an empty page with a 200, or a 500 from inside an infolist entry — so `/admin/media/1` on a fresh
  installation was a server error.
- **Confirming the password comes back to the page.** A refused button stored
  `url()->current()`, which inside a Livewire round trip is `/livewire/update`, and sent the person
  to a POST route with a GET. A card showing a "confirm your password" link stored nothing, and the
  person landed on the application's home. `InteractsWithPasswordConfirmation` stores the page URL
  Livewire remembers, and `returnHereAfterPasswordConfirmation()` does it on mount.
- **The sign-in screen no longer reloads itself when the browser holds no passkey.** The autofill
  ceremony's "nothing signed in" was taken for an arrival: a navigation to `/`, a bounce back to
  `/login`, a new ceremony, about twice a second, until the limiter answered 429. Only a real
  response signs in now, and a cancelled ceremony says what to do instead. The profile's passkey
  card follows Fortify's `confirmPassword` option instead of always sending people to confirm first.
- **`wire-admin:install` switches on what the field views need.** It adds
  `@plugin "@tailwindcss/forms"` and `@custom-variant dark (&:where(.dark, .dark *))` to
  `resources/css/app.css` and `@tailwindcss/forms` to `package.json`. Without them every form of a
  fresh install drew without borders or padding, and the theme switch's `dark` class did nothing.

### Security

- **The password reset token is no longer readable in the one-time codes table.** The reset code's
  row carried the broker's token as plain JSON, undoing the hash Laravel files it under: anybody who
  could read that table could post the address and the token to `/reset-password` without the six
  digits. The token is dropped; a correct code asks the broker for a fresh one in the request that
  spends it.
- **One-time codes can no longer be verified twice.** A code is consumed by its id and its hash,
  and a request that deleted nothing lost the race. `issue()` is a single `upsert`, so a
  double-submitted request no longer trips the unique index between a delete and an insert.
- **The media policy is asked about the file, and the picker cannot change the library.** Every
  check asked about the `Media` class, so a policy written the way `make:policy` writes it threw on
  every rename, move, replace and delete, and a per-record rule could not be written. The records
  are asked about now, one at a time for a selection. The picker extended the manager and is
  rendered on every page, so `deleteSelected` on it deleted the library: `picking` is `#[Locked]` and
  a picker refuses update, delete and replace whatever the policy says.
- **A notification page is scoped the way its list is.** The page found its record with a plain
  `find()`, so an id was permission: another person's notification rendered in full and was marked
  read. It resolves through `scopeToViewer()` now, and one outside the scope is a 404.
  `ResolvesScopedRecord` moves from module-users to wire-panels.
- **Credentials stay out of the audit trail whatever the config says.** `exclude_columns` was an
  exact list of `password` and `remember_token`, so two-factor secrets, recovery codes and rotated
  tokens were written into entries the audit screen shows. The logger drops passwords, anything
  ending in `_token` or `_secret`, two-factor columns, recovery codes and `api_key` on its own, as a
  floor under the list, which now accepts `*` patterns.

### Added

- **`wire:install --force`** — set up every part regardless, publishing over what each wrote. The
  flag an upgrade wants, and the way to run a part that was skipped. It requires
  `nyoncode/laravel-package-toolkit` `^2.5.2`, which is where republishing a timeless migration stops
  producing a duplicate; the constraint moved with it.
- **`wire-boost` and `wire-module-auth` are in the installer's catalogue**, having been listed
  nowhere and in the catalogue alone respectively. Boost is listed and never run: `wire-boost:install`
  asks which AI agents to configure, which is not a question to answer on someone's behalf from
  inside a spinner.

### Changed

- **The question is a Laravel Prompts multiselect** with every pending part already ticked, replacing
  a `choice()` that carried a synthetic "All of them" row to mean the same thing. The WireStack mark
  is drawn above it where the output is interactive — a banner in a deploy log is noise in the one
  place the output is read by a machine.

## [2.0.0]

### Added
- **A record can stop being writable without leaving the table — `Table::rowInactive()`.** A cancelled order, a voided invoice line, an archived customer: still listed, searched and counted, and no longer something anyone should type into. `->rowInactive(fn (Order $o) => $o->status === 'cancelled')` dims that row and locks every inline editor on it; the optional second argument configures `NyonCode\WireTable\Support\InactiveRow` in place, the way `gestures()` configures a `TableGestures` — `->strikethrough()` (off by default: a strike claims the *value* was voided, which is right for an order line and wrong for an archived customer), `->dim()` (on), `->color('danger')` (fed to the same canonical row tint `rowColor()` uses, and an explicit `rowColor()` wins over it), `->editing(true)`, `->selectable(false)`, `->actions(false)`. **The lock is server-side and is not a second gate**: the table pushes its rule into every editable column's own per-record disabled state through `Contracts\InheritsRecordState`, so the existing `Column::canEdit()` in `CellEditPipeline::commit()` refuses the write — a forged request and a fill-handle drag included — and a column's own `disabled()` still applies alongside it, in either declaration order. Row actions, the checkbox and a record click stay live by default, because the action that *undoes* the state lives in the row: `selectable(false)` makes the checkbox `inert`, drops the row from the keys "select page" and the client's ranges work from, and refuses a forged toggle (a "select all matching" selection is a query, so a PHP predicate cannot narrow it — a bulk action still checks the record); `actions(false)` makes the action cell `inert`, skips the context menu and refuses `executeTableAction()` / `openActionModal()` — a *bound* record action included, since it runs through the same two methods; `recordUrl()`, a plain link, is untouched. The row carries `aria-disabled` and `data-inactive`, the strike names the row's inputs explicitly (a form control does not inherit `text-decoration`), and the stacked card gets the same state. Project-wide default in `config('wire-table.defaults.inactive_rows')`. See `docs/table/inactive-records.md`.
- **A published stub was never read: `make:wire-dashboard` and `make:wire-widget` looked one directory above where `vendor:publish` puts them.** The toolkit namespaces published stubs by package — `stubs/wire-core/dashboard.stub` — so two packages shipping a `dashboard.stub` cannot overwrite each other; both generators looked in `stubs/`. Publishing the stubs and editing them therefore changed nothing at all, silently, and the generator kept producing the package's copy. The test covered it *wrongly*: it wrote to `stubs/`, the path the command read and the publish never wrote to, so it stayed green over a dead feature. Both generators now read `stubs/wire-core/` first and `stubs/` second (Laravel's own `stub:publish` convention, for a file put there by hand), and the tests write where `vendor:publish` actually writes.
- **`wire-table` stopped declaring migrations it no longer has.** With `table_preferences` moved to wire-core, `hasMigrations()` survived over an empty directory and answered `vendor:publish --tag="wire-table::migrations"` with "No publishable resources" — which reads as a broken install rather than as a thing that moved. The declaration, the empty directory and the install command's `publishMigrations()` step are gone; `wire-table:install` now runs three steps instead of four, one of which offered a decision with no consequence.
- **A customisable dashboard refuses widgets without their own key.** Keys are derived from a widget's *position* when none is set (`w0`, `w1`), which is fine until a layout addresses widgets by key: the first widget inserted at the top of the declaration makes every saved layout describe different widgets than it did yesterday — a user's revenue card becomes their churn card, at the size they chose for revenue — and the page still renders. `WidgetLayoutException` refuses at render with the sentence to write instead. A standalone `DashboardPage` can opt in through `protected static ?string $layoutKey`; deriving one from the class name was rejected, because renaming the page would orphan every saved layout with no error to say so.
- **Ready-made rearrange controls, and no `wire-module-dashboard`.** `wire-core::widgets.partials.widget-layout-controls` ships the Customise / Save / Cancel / Reset buttons every caller would otherwise write, and `DashboardPage` includes it — so a declared dashboard that says `customisable()` is rearrangeable with no view of your own at all. Both it and the grid render nothing on a dashboard nobody may rearrange, so they are included unconditionally and there is no condition in a page to keep in step with one in the grid. The planned module was dropped rather than built: the store ended up in wire-core, the page was already in wire-panels and the widgets belong to the application, so the package would have owned nothing — and "optional" is already what `customisable()` and the driver config mean. The methods stay public and the chrome stays replaceable; the workbench preview writes its own, which is what proves that path still works.
- **The tray: widgets a user can put on their dashboard but has not.** It appears with edit mode and is **one drag with the grid** — a tile dragged out goes back, one dragged in goes on — through `x-sort:group` with a name derived from the component id, so two dashboards on one page cannot pull tiles out of each other. Buttons do the same two things for anybody not using a pointer, which is also what makes it testable without a browser. There is no `WidgetPreset` class: a preset turned out to *be* the widget, which already has a key, a heading and a declaration, and gained `group()` (a tray heading, nothing on the dashboard itself) and `sizes()` (the `[w, h]` pairs it may take — a sparkline row is not a 1×1 tile, and letting a user find that out by dragging is worse than not offering it). **"Removed" and "available" are the same state**: nothing records that a widget was taken off, it is simply no longer in the layout, so a removal puts it back in the tray by construction rather than through a second mechanism that could disagree. A drop on the grid calls `placeWidget()`, not `moveWidget()`, because a drop cannot tell a tile moving within the grid from one arriving from the tray. Also new: `WithWidgets::widgetGridData()`, one call for everything the grid view needs — the view had started reaching for `$this`, which broke `<x-wire::widget-grid>`, where there is no Livewire host at all.
- **A customisable dashboard can now be rearranged: an edit mode, drag to reorder, size steppers.** `startEditingWidgets()` opens it, `saveWidgetLayout()` keeps the arrangement, `cancelEditingWidgets()` throws the draft away and `resetWidgetLayout()` forgets the layout entirely. **Nothing is written until Save** — the arrangement lives in a draft while the mode is open, which is what gives Cancel something to discard; a live drag persists on every drop, so a stray grab would overwrite a layout somebody was happy with and nothing could undo it. The drag is `x-sort`, Livewire's own Alpine plugin, so it costs **no JavaScript of ours** — and the server places the tile: a drop reports a key and a position, the draft is reordered, the grid re-renders. No revert is needed, unlike the repeater's controller, because widget cells carry a `wire:key` and the morph pairs them by key rather than by position. Two defects only a browser could find: `x-sort:item` is *evaluated* by the plugin, so the bare key threw `ReferenceError` and killed the whole Alpine tree while the markup read as correct (it is `@js()` now), and the resize expressions were built in the template with the key's quotes unescaped (they are `Widget::getResizeExpression()` now, beside the action and filter expressions). Verified by `verify-widget-layout`: 11 checks, including that SortableJS is bound to the grid rather than merely declared on it, and that the arrangement survives a reload.
- **A dashboard can let each user arrange it — `Dashboard::customisable()`, applied on the server.** Off by default, and a dashboard that says nothing consults no store and renders exactly as it did. Opting in stores an ordered list of what is *placed*, each entry with a column span and a row span, under `(dashboard key, user)` in the preference store that came down from wire-table; `wire-core.preferences` configures it separately, because whether a dashboard layout is worth a database row is its own question. Position comes from the order and size from two integers, packed by CSS Grid — no coordinates, so nothing collides and no hole needs re-packing, and equally no widget can be pinned to an absolute cell. `Widgets\Support\WidgetLayout` owns what a stored bag means rather than the host trait, because that is business logic and because it is the piece with the edges: a key the declaration no longer has is dropped, a size outside the grid is clamped rather than rendering as no class at all, a key listed twice is placed once. **An empty stored list is not the same as nothing stored** — the first is a user who took everything off, the second a user who has never touched the dashboard — and **a layout is a preference, never a grant**, so it is applied before the visibility filter and a widget a policy hides stays hidden. Height arrived as `Foundation\Concerns\HasRowSpan`; the grid only sets a row baseline when something on it spans rows, so an existing dashboard's cards stay as tall as their contents. No dragging yet: this is the half decided on the server, so that when a browser starts writing layouts there is a tested thing to write to.
- **`wire-core-sortable-list.js` went from 39 564 B to 2 103 B, because it stopped shipping a library Livewire already ships.** The bundle compiled SortableJS in — and Livewire 4 bundles the Alpine Sort plugin, which bundles SortableJS itself, so any page with a reorderable Repeater, Repeater table or Builder downloaded the same library twice, in two versions (ours 1.15.7, Livewire's 1.15.2). The library is not on `window`, but the directive that constructs it is: the three views now carry `x-sort` and hand `wireSortableList`'s complete option set over through `x-sort:config`, which is the documented way to pass raw SortableJS options. **Alpine owns the instance; the controller still owns how the drag behaves** — the revert-on-drop that keeps the server the only thing deciding order, the `<tr>` cell-width lock, and the morph guard that refuses to move a node twice mid-drag are all unchanged. Two things got simpler on the way: the `container: 'tbody'` selector is gone (the directive goes straight on the `<tbody>`, so nothing can point at the wrong node), and so is the `morph.updated` rebind, since Alpine re-initialises `x-sort` on a replaced element by itself. Verified by six browser drivers — `repeater-reorder`, `repeater-table`, `builder`, `sortable-everything`, `sortable-morph`, `sortable-partials` — every one of which performs real drags. `wire-sortable.js` still compiles its own copy; same finding, one package over, and a harder swap because that controller drives two Sortable instances and injects handle cells.
- **The per-user preference store moved from `wire-table` into `wire-core`.** `TablePreferenceDriver` + `table_preferences` are `Foundation\Preferences\Contracts\PreferenceDriver` + `wire_preferences`, with the three drivers, the model and the manager moving with them. A dashboard layout is the same shape as a table's remembered columns — a small JSON bag keyed by a surface and a user — and widgets live in core, which table depends on, so from a widget the table's store could not be reached; writing a second one would have been a second implementation of one idea. The config prefix became a parameter (`PreferenceManager::resolve(..., configPrefix:)`) so each surface still chooses its own store, and `config('wire-table.preferences')` is untouched. The migration **renames** an existing installation's table and column rather than leaving them behind. `wire-table`'s whole suite passes unchanged, which is the evidence the move kept the behaviour.
- **`TableWidget` renders rows, and moved to `wire-table` — which is why it never could.** It shipped from the beginning taking a closure that configured a `Table`, storing it, and drawing a card with a heading and an empty `<div>`; `getTableCallback()`'s only caller in the whole repository was a test asserting the getter, while the docs page showed a full working example with columns and a query. The cause was structural rather than neglect: `Widgets/` is in `wire-core`, the table engine is in `wire-table`, and table *depends* on core — so from core the engine could not be reached and the widget could only hold the callback. `WireCore\Widgets\TableWidget` is now `WireTable\Widgets\TableWidget`, draws columns and rows with each cell through `Column::renderCell()` and the query planned by `TableQueryService` (so a badge, a money format or a relation path is identical to a full table's), and caps at `->limit(5)` because there is no pagination to catch the rest. Deliberately no toolbar, search, filters, pagination or bulk actions: it stays plain markup inside the host, so the widget's polling, filter, header actions and `wire:partial` region all keep working, which a nested Livewire component would not. Not a contract in core with a renderer registered from table — that shape is for two modules inside one package; between two packages the direction is unambiguous and the honest fix is to put the class where it can do its job.
- **`emptyState()` moved from `HasWidgetItems` to the widget base.** It started on the series concern because the widgets that draw one needed it first; `TableWidget` has no `items()` and the same empty query. "A card with nothing in it says so" is a property of being a widget, not of having a series, so `Widgets\Concerns\HasEmptyState` owns it now.
- **Two more widget types, both pure CSS: `ProgressWidget` and `ListWidget`.** A stat card says a figure and a bar chart compares figures against each other; neither says how far a figure is toward the figure it is supposed to reach, which is `ProgressWidget` — rows of a fill against a track, with `ProgressItem::make($label)->value(84_000)->target(120_000)`, the fraction clamped to 0–100 in PHP and a `target <= 0` read as 0 rather than as complete ("0 of 0" is an unconfigured row far more often than a finished one). `ListWidget` is the panel a dashboard reaches for after its figures — "37 new orders" is the stat, *which* orders is this — ten rows of `ListItem::make($title)->description()->meta()->icon()->color()->url()`, where a url makes the whole entry the anchor rather than adding one three pixels tall inside it, and `newTab()` carries `rel="noopener noreferrer"` with it. Neither ships a line of JavaScript: the geometry is `getPercentage()` and the colours come from the canonical `HasColor` resolvers, so no caller-supplied name reaches Tailwind. Reference pages at `docs/core/widgets/{progress,list}.md`, EN and CS.
- **`Widget::lazy()` is back, and this time it defers.** The 2.0 removal below stands on its facts — the old flag was read by nothing — but the upgrade note that went with it said per-widget deferral was unavailable in principle, and that was true of islands and only of islands (`@island` inside a `@foreach` does not compile: its name is re-evaluated in a file that never sees the loop variable). A partial is chosen by the *server* and anchored with a plain attribute, which is why polling could already answer one widget's tick with one widget. `lazy()` is the same mechanism with a different trigger: the grid draws a skeleton card, `wire:init` calls `WithWidgets::loadWidget()`, and the response carries that widget's `wire:partial` region. Once fetched it stays fetched, so a later tick or filter change draws the real widget rather than dropping back to the skeleton. It stays opt-in and stays last resort — the render standard's rule is to make a render cheap rather than defer it.
- **A widget can carry buttons in its header: `Widget::headerActions()`.** Through the canonical `Foundation\Concerns\HasActions` — the same owner a schema section header and an infolist entry use — so an action written for one of those works on a widget unchanged, and every widget type draws them (pinned by a dataset test over all seven, because `StatsOverviewWidget::heading()` has already shipped twice as API one view forgot to read). A click runs the action's **callback** and answers with that one widget's region; no modal, no confirmation, no form, which is the bargain `callInfolistAction` already strikes and for the same reason — a widget is rebuilt from its declaration every request, so the button carries a name and there is nothing mounted to resume into. **How it reaches an `Action` at all** is the layering rule in miniature: `Widgets` and `Actions` are sibling L2 modules that may not import each other, so the widget answers with `Foundation\Contracts\ActionContract` and the new `Foundation\Contracts\RunsComponentActions` — bound to `Actions\Support\ComponentActionRunner` — runs it. `ModuleLayersTest` is unchanged; no edge was added. `callWidgetAction()` also rebuilds the declaration before re-rendering, because the widget it ran the action on was built *before* the action and would otherwise redraw the state from before the click — found by `verify-widget-interaction`, with a correct response and an empty console.
- **`make:wire-widget` writes the class *and* the view it names.** A `Widget` subclass declares `viewName()`, so a generator that wrote only the class hands back something that throws `View [widgets.revenue] not found` the first time it is put on a dashboard. `php artisan make:wire-widget Revenue` produces `app/Widgets/RevenueWidget.php` and `resources/views/widgets/revenue.blade.php`, both from stubs publishable with `vendor:publish --tag=wire-core::stubs`. An existing view is never overwritten — re-running the generator is usually about getting the class back, and `--force` covers the class alone.
- **A halt is no longer an action feature: any Livewire component can stop and ask.** "Ask before you continue" needed the whole action runtime, the wire-forms host that composes it, and an action to be raised from — while none of the mechanism is about actions: the object is a modal description, the state is five keys, and the resume is a method name plus scalars. `Actions\Concerns\InteractsWithHalt` is that part on its own — `$this->halt($halt, then: 'method', arguments: [...])`, `submitHaltModal()`, `closeHaltModal()` — plus `<x-wire-actions::halt-host :component="$this" />`, which the action modal host now includes so there is one owner for how a halt looks rather than a second copy. `WithActions` composes the concern and overrides only what is genuinely its own, that a confirmed halt re-runs the *action* instead of calling a named method; the four methods it had of its own are gone. **The resume is a name and not a closure** because a halt is drawn, read and answered on a later request than the one that raised it, and a closure does not survive that trip — the same reason the pipeline has always carried a name and scalars; the named method is a public method of the component, which the browser could already call. A component without wire-forms gives up only the fields, since `form()` needs the layer that renders, validates and dehydrates a schema: a halt there is a confirmation, and rules it declares are still checked against the data it is submitted with. Covered by `GlobalHaltTest` on a bare Livewire component — no actions, no forms.
- **Three more hooks where forms and table were still opaque — `import.configuring`, `cell.updating` and `form.filling` — and `Form`, `Column`, `Field` and `Filter` became macroable.** One of the three was an asymmetry this release had just created: `export.configuring` shipped and `import.configuring` did not, though the two are declared the same way in one `headerActions()`. It cost a single dispatch, because a queued import already re-enters through the same `importTable()` a streamed one calls. The second was a real hole: an inline cell edit is a save, and it was the only write path in the table with nothing that could change it — `CellUpdating` and `CellUpdated` are events, so they could watch a value change and never alter it. `cell.updating` runs inside `CellEditPipeline::commit()`, the one point the inline editor and the fill handle share, after the column's permission, conflict and validation checks, so a callback narrows and cannot widen; setting `$payload->refusal` stops the write and surfaces as the cell's own error. The third is an axis rather than a point: forms could be intercepted on the way out and not on the way in, so `form.filling` sits in `Form::fill()` — and deliberately not in `getInitialState()`, because an edit page calls both and a hook on each would fire twice per page. Macros complete the other half: a hook is for a component you never see, a macro for one you hold.
- **`HookDispatch::manager()`, so the seven double-dispatched names share the guard too.** The legacy pair cannot use `typed()` — what each site does with the array result and the DTO genuinely differs — so this hands back the manager instead, and with it the `hasHook()` short-circuit those sites never had: `TableQueryService`, `SaveHandler` and `InteractsWithActions` used to build both payloads whenever a manager was bound at all, which on `table.configuring` is once per table per render in an application that registered nothing.
- **Six more hooks, so the additive path reaches the rest of the system: `infolist.configuring`, `widget.configuring`, `export.configuring`, `navigation.building`, `page.mounting` and `search.querying`.** An installed module may only add, and applications are pointed at hooks to adjust what it ships, which is a promise only as good as the interception behind it — and until now that interception stopped at tables, forms and actions. `infolist.configuring` is the one that had grown a consumer on its own: four module packages send five resources with a detail page between them, so "add a field to the users form" was writable and "add a row to its detail" was not. Where each one is dispatched was decided by measuring what it can actually change, which moved three of them: `widget.configuring` runs before widget keys are stamped (a widget added after would carry none, or a borrowed one, and a poll tick could not reach it), `export.configuring` runs inside `buildTableExport()` so a streamed download and a queued file stay one export rather than two that agree today, and `navigation.building` runs on the flat entry list so the grouped menu and the flat one cannot disagree about what is in the menu. `page.mounting` fires last on purpose — Livewire calls a page's own `mount()` before the trait hooks, so a callback sees a resolved record and a seeded form, and adds to the state bag rather than being overwritten by the seed; what it changes is the page's **public** surface, because a page answers every request after the mount from a snapshot that carries public properties only (which is why the payload's title is read-only — a page's `$title` is protected, and a hook setting it would be right on the first paint and gone on the second). Two of the six belong to no component and are scoped by something else: a menu by its zone, a search by the searched resource's catalogue key or model. A dashboard page now answers with the key of the dashboard it shows, so `for: 'sales'` reaches one dashboard's widgets. All six are typed-only; the double dispatch stays frozen at the seven names that predate it.
- **`Core/Plugin/HookDispatch`, the guard eight dispatch sites share.** Offering a hook means checking a `PluginManager` is bound, checking anything is listening, and only then paying for a payload — three lines two sites wrote by hand and six more were about to. The payload arrives as a closure, which is the point: building one means reading a table's columns, a menu's entries or a dashboard's widgets, and an application that installs no plugin pays for none of it. `WithTable` and `Form` delegate to it rather than keeping their copies, and `Form::configuredSchema()` gained the `hasHook()` check it never had by moving.
- **Mentions in the TipTap editor — `@` for people, `#` for whatever else the site publishes — and a document that stores who was meant rather than what was typed.** A trigger is not a model, which is the whole design: `Mention::make('#')->sources([...])` puts articles, pages and products under one character, so what lands in the document is a morph type beside an id (`data-mention-type="article" data-id="12"`) — under one `#`, `12` alone would not say which table it meant. The type is written from `getMorphClass()` and read back through the morph map, because a morph-typed column is application data and an alias is what half of them hold; that question had two answers in this repository until it had one (`Foundation\Support\MorphedModels`, which the audit trail's `AuditedRecords` now delegates to). Sources are declared per field and scoped per source (`modifyOptionsQueryUsing()`), which is what a trigger-level config could never express and the reason the whole thing is not a config map: `wire-forms` sits below the application and knows nothing about its models, and a global map has nowhere to put "only this team's users". The suggestion endpoint sits beside `searchSelectOptions()` and re-resolves the field by state path the same way, so the scoping declared on the field is the scoping that runs — and it never answers an empty term, because an unfiltered mention list is a user-enumeration endpoint rather than a search. The node, TipTap's suggestion engine and a popup drawn without a popup library ship as a **third** ESM entry loaded only for a field that declares mentions, so an editor with tables and no mentions downloads none of it.
- **A canonical owner for reading rich text back, because a mention deliberately cannot render itself.** The stored span carries an identity and no `href` at all, so `{!! $post->body !!}` would print names frozen at the moment somebody typed them and links that outlive the permission that granted them. `Foundation\Mentions\MentionRenderer` resolves every mention on every render — one query per stored *type*, not per mention, so a document naming twelve articles and three users costs two lookups — and reaches three surfaces: `<x-wire::rich-content>` in Blade, `HtmlEntry` in an infolist, and `TextColumn::richContent()` in a table (which implies the `html()` that already existed rather than adding a second switch for the same thing; it also costs a lookup per row, and says so). A model says its own fresh name through `Mentions\Contracts\Mentionable`; a model the application does not own is registered at boot through `MentionRegistry`, which is also where viewer-scoped visibility belongs — a record the query excludes is not found, and *deleted* and *not allowed to see* then take the same path, the one that leaks nothing. Where that path ends is the stored label, rendered as plain text with no link: it was right when it was written, it is a fallback and never a source of truth, and it is the only reason a mention of a deleted article still reads as words. Foundation asks "where can this record be read" through the new `Foundation\Contracts\ResolvesRecordUrls` rather than reaching up at the resource registry — the module-layer gate refused the shortcut, correctly, and the audit trail's own link resolution now goes through the same owner.
- **A field now says whether it is a column at all, and what it writes when it is.** `dehydrated(bool|Closure)` keeps a value out of the record and `dehydrateStateUsing(Closure)` replaces it on the way there; `formatStateUsing(Closure)` is the mirror image on the way in, the same word a table column and an infolist entry already used for the same job, and now the same trait (`Foundation\Concerns\FormatsStateUsing`) behind all three. The order is fixed and is the point of having two hooks: the field type shapes the value first — a `FileUpload` moves its upload, a `DateTimePicker` applies its storage format — and the owner's callback sees that result rather than racing it over a raw wire value. What made this structural rather than convenient is the other end: `SaveHandler::persist()` carried one hardcoded branch per known not-a-column (relationship repeaters, relationship `Tags`, `MorphToSelect`, `SavesAfterRecord`), so a field from a package it had never heard of had no way to opt out, and the same rule was written four times. Those four are one sweep over the schema now, and each of them declares the reason in its own class — a relation name, a morph pair — through the new `Foundation\Contracts\CanBeDehydrated`.
- **`unique()` builds the rule the form already had every part of.** The table comes from the bound model, the column from the field name, and in edit mode the record excludes itself: `TextInput::make('email')->unique()`. The string it replaces cannot be written correctly in one place — `unique:companies,name` fails an edit against itself, and appending the id has nothing to append in create mode — which is why the docs taught an `isEditing()` ternary around it. `ignoreRecord: false`, an explicit `table:`/`column:`, and a `modifyRuleUsing:` closure over the `Unique` rule cover the rest. The rule is built when validation runs, not when the schema is declared, because the record reaches a field from the form runtime after `form()` has returned; a form with no model and no explicit table gets a `FormConfigurationException` naming the field rather than a query against a table called nothing.
- **`Table::stickyActions()` — the actions column stays while the table scrolls under it.** A table wide enough to need a horizontal scrollbar takes its actions column off screen first, because that column sits at the end of the row: the buttons are the thing a reader is scrolling *towards* and the thing that leaves first. The column now pins to the edge it already sits on, following `actionsPosition()` rather than offering a second choice about which edge, and it pins on all five surfaces the column is drawn on — the header, the column-filter row, the row, a group subtotal and the summary footer — because a pane with one row missing from it is worse than no pane at all. The hard half is that **a sticky cell is transparent**, and this repo's rows are not opaque either: an untinted, unstriped row has no background whatsoever, the stripe is `bg-gray-50/50`, the dark tints are `/20`, and the selection arrives from Alpine after the fact. Making the rows opaque would have meant an opaque twin of two 25-arm colour maps, and those twins would have been **invisible to Tailwind** — a utility only ever produced by string manipulation appears in no source file, so the extractor never emits it and the class silently does nothing. The cell composes out of two literals and CSS inheritance instead: it takes the row's own colour, paints an opaque surface over it, and inherits the row's colour back on top of the surface, so stripe, hover and selection all read through with no second vocabulary and no Alpine binding of their own. What it does not cover is written down rather than worked around: a full-width row — a group header, an expanded sub-row panel, the empty state — has no cell in that column, so its content scrolls through the pane's track. `workbench/scripts/verify-sticky-actions.mjs` is what says the pin resolves at all (one `overflow: hidden` ancestor would kill it with the markup unchanged), that a hit-test over the pane returns the pane, that the layers carry each row's own colour, and that a row action's dropdown still opens above the stacking context pinning creates.
- **Four fields wire-forms was missing: `MoneyInput`, `PhoneInput`, `SignaturePad` and `DateRangePicker`.** Each one is composed out of what the framework already owns rather than written beside it. **`MoneyInput`** shows the amount grouped the way it is written (`1 234,50`) and converts at the state boundary, so the column keeps a number — or whole minor units with `storeAsMinorUnits()`; the currency renders in the affix instead of inside the value, which is what makes reading it back unambiguous. Its currency vocabulary is the new `Foundation\ValueObjects\MoneyFormat`, extracted from `FormatsState::money()` and now shared by both surfaces, so an amount is written identically in a form and in a table. Because the state is text, Laravel's `numeric` would reject the very grouping the field writes: a `MoneyAmount` rule parses first and compares after, which is also what finally makes `minValue()` / `maxValue()` mean something on a text input. **`PhoneInput`** keeps the prefix inside the value — a number whose country lives only in the UI cannot be dialled from the database — so a dialling-code select and a national number compose one E.164 string over one column, validated against the digit range that country issues (`Foundation\ValueObjects\DialingCodes`; flags computed from the ISO code, never stored). **`SignaturePad`** draws through pointer events, sized in device pixels, and stores a data URI or — with `storeOn()` — a PNG on a disk, resolved for display through the same URL ladder a `FileUpload` uses; writing is idempotent, so a host that dehydrates twice per save leaves one file, not two. **`DateRangePicker`** is deliberately *not* a third calendar: it is a layout composing two `DateTimePicker`s, so the form flattens them into ordinary fields and a period persists into the two date columns an application already has — no array state, no JSON column, no save hook. What it owns is the coupling (neither end may cross the other, reactively and as an `after_or_equal` rule) and server-resolved presets that write both ends in one click. `TextInput::dynamicMask()` came out of the same work: an `x-mask:dynamic` expression for a pattern that changes as the value does.
- **The money and phone vocabularies became shared owners, and three surfaces stopped disagreeing.** `TextInputColumn` kept its own copy of the money grammar — decimals, separators, `number_format()` in three places and a parser of its own — and that parser stripped the thousands separator *by name* and left every other one standing: `1.234,50`, which is what a Czech keyboard and a paste from a spreadsheet both produce, became `1.234.50` and saved as **1.234**, a thousandfold loss on an inline edit. It now reads and writes through `Foundation\ValueObjects\MoneyFormat`, so the form field, the money column and the inline cell write the same figure and read the same one back. The phone half moved the same way: `DialingCode`/`DialingCodes` now live in `wire-core`, own how a number is written as well as how a prefix is matched, and are read by `PhoneInput`, the new **`PhoneColumn`** and the rule that validates either. `PhoneColumn` writes a stored E.164 number the way the field writes it and links it as `tel:`, with `notCallable()` for a number nobody rings.
- **`MoneyInput` and `PhoneInput` take their defaults from config.** `wire-forms.money.currency` / `.decimal_separator` / `.thousands_separator` and `wire-forms.phone.countries` / `.default_country` are what a field falls back to, so an application states its conventions once and a field states only what differs. `currency(null)` stays a choice — a bare figure — rather than being mistaken for "unset".
- **Every numeric setter in wire-forms now refuses a value that would render a field nobody can use.** Roughly twenty fluent setters take a count, a length, a size or a step, and each one stored whatever it was handed. These values become HTML attributes and Laravel validation rules, so a wrong one does not fail — it renders: `Rating::max(0)` draws an empty row, `OtpInput::length(0)` draws no boxes, `Slider::step(0)` is rejected by the browser and freezes the thumb, and `minLength(10)->maxLength(2)` compiles to `min:10|max:2`, a field no input can ever satisfy. All of them look like a styling problem, and all of them are found by whoever fills the form in rather than by whoever wrote the line. `FieldBounds` is the one place the rules live — a pure-helper `Support` class following `SqlSafety`, because a trait holding them would be business logic in a trait — and `FormConfigurationException` owns the three messages. **Zero and null still mean what they meant**: `minItems(0)` says "no floor", `maxItems(0)` says "empty only", and null removes the constraint, so only a negative bound is refused where zero is meaningful. A min/max pair is checked from whichever setter runs second, so the order it is written in does not decide whether the author is told. **What it deliberately does not check** is a bound it cannot see: a `Closure` needs a record to evaluate against and a string bound may be a date, so both pass — being silent about a dynamic value beats being loudly wrong about it. Covered: `TextInput`, `Textarea`, `Slider`, `Rating`, `OtpInput`, `FileUpload`, `CheckboxList`, the four editors, and everything using `HasCharacterLimits` or `HasItemLimits`.
- **One registration seam for the menu, the router and the ⌘K palette — `Foundation\Registration\Catalog`.** `Workspace` already read a seam rather than a registry, and that inversion was right: a menu could not be taught what a dashboard is, because `Workspace` is `Core/` (L1) and `Widgets/` is L2. Only one of the three consumers used it. `ResourceRoutes` held `app(ResourceRegistry::class)` and `GlobalSearch` took one in its constructor, with a docblock calling the coupling a feature — true on the day it was written, and false from the moment `DashboardRegistry` became a second source. The cost was measurable rather than theoretical: `route:list` registered **one of the workbench's four navigation keys**, so a dashboard could be listed in a menu and be neither routable nor findable, and a `DomainModule` that declares `resources()` and `dashboards()` got one surface out of three. All three now read one `Catalog`, filtered by each surface's own opt-in through `Catalog::implementing()` — registered is still not listed, routed or searchable. The uniqueness rule moved with it, out of `Workspace::registered()`, where it only ran if something rendered a menu: an application that routes and searches while drawing its own navigation was the one case it could not protect. `ProvidesPages`, `RoutePage` and `ConfiguresRoutes` moved **down** into `wire-core`'s `Foundation/Routing/` so a `Dashboard` (L2) can declare pages too — a dashboard is routed by `Route::wireResources()` like any resource now — while the URL convention (`ResourceRoutes`, the shape, the `wire.{key}.{page}` names) stayed in `wire-panels`, because it is a panel-layer opinion and an application on core + forms should not acquire one. A fourth contract was needed on the way: `for()` builds a route name from `$class::key()`, and once its parameter stopped being a resource nothing promised that method, so `HasRegistryKey` names what `DescribesResource` and `Dashboard` have both declared all along. See `docs/panels/resources.md` § Catalog API.
- **A menu entry and a search result carry their own URL — `ResolvesPageUrls`.** Both need one, both are `wire-core`, and the URL convention is `wire-panels`, which core may not name; so core declares the question, `wire-panels` answers it and `UnroutedPageUrls` answers `null` when no package owns routing. Null is a real answer: a menu entry without an href already renders, and a resource that declares no pages is deliberately unlinked. **The absence was not a missing feature, it was a defect with three copies.** `ResourceRoutes::urlFor()` existed, was tested to both edges, and was unreachable from where the URL was needed — so every application wrote a `key => url` map beside its routes, and this repository's own workbench wrote three, two of them as literal paths inside `toGlobalSearchResult()`. Both were wrong: one pointed at a preview shell, the other at a page with no record in it, and nothing failed. A result now derives its URL from the two halves it already carries — the resource key and the record key — and an explicit `url:` still wins. `NavigationItem` gained `url()`/`getUrl()`, filled by `Workspace` from the same seam.
- **Routes can register themselves from config — `wire-panels.routes`.** `Route::wireResources()` in an application's own route file stays the reference path; this is the same group arguments handed over once, for the application that would rather not keep a route file for them. Off by default, and that is a decision rather than caution: package providers boot before the application's, so these routes are matched **before** everything in `routes/web.php`, and an application with a catch-all under the same prefix wins today and would stop winning. Using both paths at once registers every page twice under one route name and is refused, with a message naming both lines that could be deleted. The ordering problem underneath is why `RegistersPageRoutes` exists rather than a `boot()` in `wire-panels`: `PackageManifest` order is not composer dependency order, so a routing package booting first would read an empty catalogue and register nothing — which looks exactly like a resource that declares no pages. Core knows *when* the registries are full and calls the seam then; the binding is made during `register()`, so it is there before core boots. Registration happens in `boot()` and never from a `booted()` callback, because Laravel installs a cached route collection from one of those.
- **A zone's landing page is one method, not a config key — `ConfiguresRoutes::ROOT`.** `/business` routes nothing until something claims it, and claiming it needed no new API: an empty `routePrefix()` adds no segment, so a dashboard that declares pages lands its index on the group's own path. Verified before designing anything, which is how the config key that seemed obvious got rejected on three counts: it would be **asymmetric** (zones written in a route file could not have it until the macro grew a `landing:` argument — two ways to say one thing), it would **duplicate membership** (the zone already says `only: ['business-overview', …]`, and the second statement is the one that drifts), and it is **the first key that is not an argument to `Route::group()`**, which is where config stops being three arguments and starts being a panel definition. Per-zone landings need nothing extra: two dashboards both declare the root and `only`/`except` decides which zone lands on which, the same list that decides everything else. **What did have to change is a refusal.** Two pages claiming the root of one group is not a shadowing, it is a deletion: Laravel keys its route collection by method and URI, so the second registration replaces the first *and takes its route name with it* — `route('…ls-overview.index')` threw `RouteNotFoundException` for a route the same call had just registered, which reaches a user as a menu entry that looks routed and silently links nowhere. `ResourceRoutes::all()` refuses it now, naming both keys. `ConfiguresRoutes::ROOT` is the readable spelling of `''`, because the weakness of this design was legibility and nobody guesses a bare empty string.
- **Zones — several mount points over one catalogue.** `admin`, `business`, `production`, each its own prefix, middleware and domain, and a resource may be in one, several or all of them. Two thirds of it turned out to already work and the design was rewritten around the measurement: **disjoint zones needed no code at all** (`only`/`except` inside route groups), and **a shared resource already routed correctly** through `Route::name('business.')`, which answers the open question about the hardcoded `wire.{key}.` prefix with a framework feature that was there all along. So a zone is a route-name prefix and nothing else — no `Zone` object to register, no membership list beside the routes. What was genuinely broken was one method: `urlFor()` built `wire.{key}.{page}` and could not see the group's name, so in a two-zone application every link pointed at a name belonging to no route. It now takes a `?string $zone`, as do `urls()`, `ResolvesPageUrls` and `Workspace::navigation()`/`items()`; `linkedOnly: true` drops the entries a zone cannot reach, which is the menu Filament gets by registering resources per panel, reached here while registering once. Config declares zones too (`routes.zones`), and is **safer than a route file** for them: the array key *is* the zone, so the name prefix cannot be forgotten or repeated, while `->name('business.')` is a line a route file can omit — and omitting it makes one zone silently take over the other's links. See `docs/panels/resources.md` § Zones.
- **A write can answer with the row it changed instead of the table — `Table::rowPartials()`.** On a 25-column, 20-row page an inline cell save costs 49.3 ms and 556 kB as an ordinary render and **3.2 ms and 26 kB as one row**, and on a shared table it stops a colleague's write from morphing whatever you have half-typed in a cell of your own. Every row is anchored with a plain HTML attribute — `wire:partial="row-42"` — so 200 rows cost 200 attributes and nothing else: no registration, nothing in the snapshot. That is the whole reason this is not islands. An `@island`'s name is re-evaluated **inside its own compiled view file**, which is given the component and its public properties and never the enclosing loop's variables, so `@island(name: 'row-'.$row['id'])` throws `Undefined variable $row` on the first render — one island per record does not exist, and `IslandSemanticsTest` pins that so a Livewire upgrade reopens the decision rather than quietly invalidating it. A row is never the whole answer, so the write queues everything its change moved: that record's **card** where the table is `stackedOnMobile()` (the same record rendered again for the width that hides the table — refresh one and not the other and a phone shows the old value while a desktop shows the new one), the **totals** in both footers where any column has a summary (a total is computed over the whole filtered set, so any write moves it), and that group's **subtotal rows** on a grouped table. Nothing refuses any more; what still takes a full render is a property of the *write* rather than the table — editing the column the table groups **by** moves the record into another group, which changes the page's shape rather than a row's contents. **What you trade** is that a re-rendered row keeps its position: an edit that would move the record under the current sort leaves it where it is until the next full render, which is why the flag is opt-in and off by default. Where `poll()` or `live()` is on, the same anchors serve the read side: `refreshTable()` compares each row against a hash of the record it last sent and answers with the rows that moved — **nothing at all when nothing moved**, not even markup, which is the common case on a table nobody is editing. Which rows changed is worked out **server-side from the listener's own page and deliberately not carried on the broadcast**: the channel is scoped to a model class rather than to a viewer, so record keys on it would tell every listener which records exist and change, including the ones their own query would never return — the event stays a bare "something moved" signal. That comparison hashes the record's own attributes rather than its `updated_at`, because that column is stored to the second and two writes inside one second would look identical; it shares `pollChangeDetection()`'s blind spot for a change that never touches the parent row. The engine underneath is Filament's `wire:partial` shape with two deliberate differences: **no container binding** — they swap `DataStore::class` app-wide to intercept the *read* of `skipRender`, this writes it from a `ComponentHook` closure that runs after the method and before the render that reads it (`SkipRenderFromHookTest`), so two packages doing this in one app cannot disable each other — and its own key and effect name, so a Filament install in the same app neither reads ours nor we theirs. The **coverage rule** is what makes a partial response correct rather than merely small: the view is skipped only when every call queued a region and no property update happened at all, because two calls in one request is ordinary (a cell edit on the way to a pagination click) and one uncovered call drops the partials and takes the full render. See `docs/table/advanced.md` § Row Partials and `docs/start/upgrade.md` § Row markup and partial rendering.
- **Opening an action modal no longer re-renders the table.** The modal is an `@island('action-modals', always: true)` and any action with a modal carries `wire:island="action-modals"`, so a targeted call makes Livewire `skipRender()` the component and return the island alone: **9 559 B against 125 603 B** for the same modal on a four-row preview, and the island is a fixed size while the full render is not. `always` is load-bearing — an island is skipped on every request that does not target it, so without it a modal opened by a keyboard shortcut, the row context menu, `openOn()` or a test calling the method would render nothing at all. The prerequisite was not predictable from the documentation: a full render shares the component with the *view factory*, so every nested view sees `$__livewire`, while a targeted island render puts it in the island body's own data — which `@include` carries and `view(...)->render()` does not. That is every modal in this framework, since rule 5 makes them `Htmlable` objects that build their view from an explicit array, so `@entangle` died with `Undefined variable $__livewire` on the very roundtrip the island exists to make cheap. `Foundation\Support\IslandViewScope` restores the same two keys the full path shares, on Livewire's own `renderIsland` hook.
- **An interaction inside the table re-renders only the table.** The desktop table, the stacked cards and the pagination footer are one `@island('data-region', always: true)`, and Livewire targets the nearest enclosing island automatically — no attribute needed, which also means **drawing the boundary is the whole policy**. A sort, a page change, a sub-row expansion or a row action renders that region alone and leaves the toolbar, the filter panels and the modals neither rendered nor morphed. Judge it by the absolute figure rather than a percentage: 43 % less markup on a four-row page, but **36 % of the time and 9 % of the bytes** on a 25-column, 20-row page, where 500 cells dwarf the chrome. Programmatic `$wire` calls carry no DOM origin and so were never targeted — the editable cell now routes its commit through `$wire.$island('data-region')` (59 123 B → 42 765 B), while the fill handle deliberately does **not**: it suppresses Livewire's morph through the `morph.updating` hook while a drag is in flight, and an island fragment is morphed by a path that never reaches that hook, so a targeted fill wiped the cells it had just painted.

### Fixed
- **In compact, the shell's top band came apart: the logo row stood 19 pixels short of the bar beside it, and the bar kept its height while everything inside it shrank.** `--spacing` drives `h-16` like every other utility, so the sidebar's logo row landed at 44.8px against a top bar pinned to 4rem — the rule under the logo sitting well above the one it continues, in the corner of the page where a misalignment is least missable. The row is a `<header>` now rather than a `<div>`, which is the whole fix: the bar is pinned by element name in `wire-core::partials.density`, so the row holds the same height by *being* the same element instead of repeating the number. The same rule now restores `--spacing` inside the band as well as pinning it. The band is a fixed 4rem at either setting, so tightening what sits in it buys no rows anywhere and only shrinks targets — the search trigger 34 → 30px, the avatar 40 → 28px, the bar's own inset 16 → 11px — which is the trade the phone rule beside it already refuses. And the menu's width is pinned in `wire-admin::partials.rail`, the file that owns that width: compact took the column to 179px (headings clipped to "BILLING & INVOICI…") and the drawer to 201px, while the rail beside them stayed the 4rem written there as a literal — a "narrow" menu 115 pixels wider than the narrow menu. Compact's gain in a menu is vertical, and it keeps it.
- **Three sharp edges on the one-time codes: a counter that could be outrun, a length that could fatal, and an address that had to be typed in the right case.** The attempt counter was read, incremented in PHP and written back as a literal, so N concurrent wrong guesses all read the same value and all wrote the same one — a burst cost a single attempt instead of one each. That matters because the route throttle is keyed per IP and the code's own docblocks name the row counter as the control for guesses arriving "from a hundred addresses"; it is `increment('attempts')` now, decided by the database, with the total read back before the limit is applied. `codes.length` was clamped at the bottom by `max(4, …)` and at the top by nothing: at 19 digits `10 ** $length` passes `PHP_INT_MAX`, becomes a float, and `random_int()` throws a `TypeError` — an uncaught fatal on whichever screen was minting the code. The digits are drawn one at a time now, which has no ceiling, needs no padding and is the same distribution. And `CodeLoginController::store()` looked the user up with the address exactly as typed while filing the code under the lower-cased one; on a case-sensitive collation `Ann@Example.com` matched no row, so no code was minted while the screen reported one sent. All three questions — the session key, the lookup and the code's identifier — now come from a single `Codes::identifierFor()` call, which `send()` and `verify()` were already using. Note on the tests: counting sequentially comes out the same either way, so the atomicity is asserted on the statement the store emits (`set "attempts" = "attempts" + 1`) rather than on a race a sequential test cannot stage.
- **Changing an e-mail address left the account flagged as verified on it, and a verify-email code would confirm whichever address the record carried by then.** Fortify's `UpdateUserProfileInformation` nulls `email_verified_at` and mails a fresh notification when the address changes; this module replaces that action with its own form and the behaviour did not come with it — a grep for `email_verified_at` across `packages/*/src` hit nothing but the code controller. So somebody could type an address they did not control and stay verified on it, and anything behind Laravel's `verified` middleware or keyed on `hasVerifiedEmail()` then applied to an address nobody had proven. The rule now lives on the model rather than in a form hook, because three screens here write that column and `Form::afterSave()` holds exactly one closure — a rule installed there is one the next page to add a hook silently removes, and an application's own page or a console command would never have been covered at all. It is narrow: it fires only when the address actually changed, and it stands aside whenever the same save writes `email_verified_at` itself, so a seeder, a backfill or an admin marking an address verified still wins. `wire-module-users.reverify_on_email_change` turns it off. The second half was worse and quieter: `Codes::identifierFor()` files a verify-email code under the user *key* — deliberately, so a code survives somebody editing their address mid-flow — while `markEmailAsVerified()` stamped whatever the column said by then. Request a code, change the address, type the digits, and an address that had never been sent anything was confirmed. The address now rides on the code's payload and is compared (trimmed and lower-cased, so case is not a change of address) before the flag is set; a mismatch is a wrong code, and the row is spent either way.
- **The mailed second factor could be used to skip an authenticator app entirely.** `SecondFactorCodeController::ensureChallenged()` asked only whether somebody was half signed in — `TwoFactorLoginRequest::hasChallengedUser()`, which is the presence of `login.id` and nothing more. But two branches write that key: Fortify's own, for a user with a confirmed TOTP secret, and `RedirectIfCodeRequired::codeChallengeResponse()`, for a user this installation mails codes to. The session cannot tell them apart. So somebody who knew a password and could read the inbox could sign in without the TOTP device: post the password, ignore the redirect to Fortify's challenge, post to `/two-factor/code/send` (`guest` + throttle, and a pending sign-in is not authenticated, so it passes), and type the digits that arrive. The same door reopened the one `CodeLoginController::handToTwoFactorChallenge()` had just shut — it refuses to open a session for a TOTP user and writes `login.id` instead, and this screen turned that straight back into a mailed code. `ensureChallenged()` now re-asks both questions the login pipe asks — `Codes::usesAuthenticatorApp()` and `Codes::wantedBy()`, the latter also honouring a `ReceivesLoginCodes` opt-out that only `RedirectIfCodeRequired` had been consulting — because a route is reachable by anybody who knows its shape, and a check that runs only in the pipeline is a check the pipeline can be stepped around. A TOTP user is sent to Fortify's challenge rather than to the login form: they *are* half signed in, they are simply owed a different question. `docs/modules/auth.md` promised both of these already ("an authenticator app always wins", "a code cannot walk past a second factor"); they are now true at the screen and not only in the pipe.
- **The user and role screens shipped with no permission, and any signed-in account could make itself an administrator.** `UserResource::pages()` and `RoleResource::pages()` declared bare class strings, so `ResourceRoutes` put no `can:` on any of them; no page base class authorizes on mount, `Form::$usePolicy` is false so `canSave()` returned true, and no policy was registered. The documented install (`Route::middleware(['web','auth'])->group(fn () => Route::wireResources())`, `docs/start/installation.md`) therefore served user administration to everybody who could sign in — read every user, set anybody's password, and, through `SyncsRoles` reading raw `$this->data['roles']` against a `Roles::options()` that offers every role including super-admin, grant it to yourself. **They now fail closed**: `wire-module-users.permissions` names an ability per screen and ships real defaults, so an installation with no such ability answers 403 rather than serving the screen. Null on any of them opens that one again, an empty string counts as null, and the profile page is deliberately unguarded — it resolves the record from `Auth::user()`, so an administrative ability there would lock everybody out of their own password. `about` and the installer both report which way an installation is set. Role assignment is checked a second time at the pivot write itself, on the *change* rather than on the list, so a save that leaves roles alone still works for somebody who cannot grant them.
- **Two-factor could be turned off, and the TOTP secret and recovery codes read, with no password confirmation — and the same for deleting a passkey.** Fortify puts `password.confirm` on every one of those routes and defaults it on (`stubs/fortify.php`), but `TwoFactorAuthentication` and `PasskeyManagement` resolve Fortify's actions out of the container and call them over Livewire, which reaches them around the HTTP middleware entirely. Anybody holding a borrowed session could strip a second factor, or read the secret off the rendered page and clone it permanently, without ever knowing the password. New `InteractsWithPasswordConfirmation` in `wire-core`'s Foundation reads the same window Laravel's own `RequirePassword` writes — `auth.password_confirmed_at` against `auth.password_timeout` — rather than inventing a second notion of "recently confirmed", so confirming a password anywhere in the application satisfies every surface using it. Every button on both cards refuses and redirects outside that window, both reveals return nothing, and the cards say why instead of silently rendering an empty panel. It fails closed where no confirmation screen exists at all: a surface that cannot ask for a password is not one to let through.
- **A rounded card, and nothing inside it rounded with it.** `rounded-2xl` on the table's card was a promise only its own border kept. A selected — or striped, hovered, or `rowColor()`-tinted — *last* row paints a rectangle down to the card's bottom edge and squares off the corner the border is still curving around; the edge overlays did the same at every corner they reached. Neither can carry a radius of its own: a `<tr>` has no border box to round, and a full-height overlay does not know which of its ends is at the card's edge — so the clip belongs on the element that owns the radius, and the card carries `overflow-clip` now. **`clip`, never `hidden`:** `overflow: hidden` makes the card a scroll container, and the nearest scroll container is what a `position: sticky` descendant sticks inside. The pinned header and the pinned actions column have a nearer scroller and would have been fine either way, but the stacked cards' group headings stick against the *viewport* and would have silently stopped doing so on a phone. `TableWidget`'s card carries the same clip, for its thead rule and its dividers.
- **The three scroll-edge gradients are gone; the scroll region shows a scrollbar instead.** A region that clips does it in silence, and the answer had been an overlay on each edge there was more content past — `x-data` on a frame wrapping the scroller, a `scroll` listener, and a ResizeObserver on both boxes because a column toggled off changes the answer without scrolling anything. For all that, a gradient says one thing: *there is more*. It cannot say how much more, cannot say where in it you are, and does not move the table when you drag it — while dimming everything it covers, which is the pinned header row, the rules between rows and the first characters of the first column. The scrollbar says all three and dims nothing. The only reason it was not already enough is that the platform hides it: macOS and iOS draw an **overlay** scrollbar that fades a second after the last scroll, so a table nobody has touched shows nothing at all, which is the one moment the hint is needed. Declaring `::-webkit-scrollbar` (`wire-core::partials.scroller-assets`, an `@assets` block, one per page however many scrollers) opts the element out of the overlay scrollbar and back onto a classic laid-out one — present exactly while the content overflows. The `@supports not selector(::-webkit-scrollbar)` guard around the standard `scrollbar-width` / `scrollbar-color` is load-bearing rather than tidy: **Chrome 121+ ignores every `::-webkit-scrollbar` rule on an element that also sets either of them**, so writing both unconditionally would have handed Chrome back the overlay scrollbar the partial exists to defeat. The rules sit in **wire-core** rather than beside the region that first needed them: a table three screens wide, a `TableWidget` in a dashboard card and a repeater with more columns than its field is wide are the same box with the same silence, and wire-forms sits below wire-table in the graph — `.wire-scroller` is now on all three. The frame element went with the gradients, so the table's region is one `<div>` again rather than two. Measuring any of this needed a change to the driver harness: `openPage()` passes `--hide-scrollbars`, under which Chrome reports a zero gutter on every element, styled or not — so `verify-table-header-chrome.mjs` now asks for `showScrollbars: true` and checks the styled 10px gutter against an unstyled scroller beside it, which still gets none.
- **The `buttons` variant's hover was invisible in the light theme, and did the wrong thing in every other case.** `hover:bg-gray-50` over `bg-white` moves the face by 1.5% of lightness, which reads as "nothing happened" — that much was the report. What the same one class was doing elsewhere is the part nobody had looked at, and it comes down to how the two variants beside it compile. `dark:` is a **zero-specificity** variant here (`&:where(.dark, .dark *)`), so `dark:bg-gray-800` never outranked the light-mode hover: pointing at an unselected button in a dark chrome repainted it near-white. And `peer-checked:` compiles to `.x:is(:where(.peer):checked ~ *)`, which merely *ties* with `hover:` on specificity and loses on source order — so hovering a **selected** button wiped its accent off entirely and left white text on a near-white face, in both themes. The unselected face now names both themes (`hover:bg-gray-100` / `dark:hover:bg-gray-700`, each with its border), and the selected one darkens its own accent instead of being repainted, as a `peer-checked:hover:` pair added to every arm of `HasColor::getChoiceColorClasses()`'s `solid` bundle — the one variant that outranks both. Radio and CheckboxList share the chrome and both were affected. A palette sweep in `HasColorTest` now holds every hue to owning that pair and to it being a *different* shade, so a colour cannot be added without one; `verify-choice-variants.mjs` measures all four cases in a real browser, in both themes, because a specificity tie is invisible to a markup assertion — Pest saw `hover:bg-…` in the class list and called it covered for as long as it has existed.
- **The admin chrome's global-search trigger turned pure white on hover in the dark theme.** The same defect, found by sweeping for it: `hover:bg-white` with no `dark:hover:` counterpart, over a `dark:bg-gray-800/60` that could not outrank it. It hovers to `gray-700` in the dark now.
- **A halted action outside a table was a dead end: it stopped, and the screen said nothing.** The pipeline that raises a halt is `wire-core`'s, so any `WithActions` host can be halted — but only `wire-table` had a view for one. A standalone component wrote `mountedHalt` state that nothing rendered and no method could confirm, so a `$halt()` there ran the action, stopped it, and left the user looking at a page that had not changed. The rendering moved into core beside the engine (`wire-core::actions.partials.halt-modal`, included by the modal host and by the table's own partial, which is now four lines of paths), and the standalone host gained `submitHaltModal()` / `closeHaltModal()` / `isHaltModalVisible()` with the same validate → dehydrate → re-execute order the table has had. Two things had to be fixed to make it work at all, both invisible from PHP: the halt form's fields bind to a **path**, and Livewire refuses to entangle one that does not exist, so the host now seeds `actionModalHaltData` from `Form::getInitialState()` (an empty bag threw `cannot be found on component` in the browser and the field never bound); and the parked form is now read back by the shared bridge rather than by the table alone, without which a failed validation returned a modal with a heading, two buttons and no fields. Covered by `StandaloneHaltTest` and, because none of the above is visible to a markup assertion, by `workbench/scripts/verify-standalone-halt.mjs` driving the whole loop in a real browser.
- **The halt form was parked in one global session key, which the `cookie` session driver could not hold.** Every host wrote `wire.halt_form_instance`, so two tables on a page — or the same page in two tabs — restored each other's schema into their own halt modal. It is now keyed by the Livewire component id and stored in the **cache**: a serialized schema does not fit in the 4 KB a cookie session holds, so on that driver it was written and silently gone by the next request, which is exactly how a halt came back without its fields. The cache access is guarded on both ends — a store with no table, no server, or `array` in a test degrades to "no parked form" instead of throwing on a page that is only trying to draw a confirmation — and a schema that cannot be serialized at all (one holding a Closure) now says so in the log rather than being swallowed. The workbench sets a file store for the same reason.
- **`ActionHalt::skipBeforeOnConfirm()` decided nothing, and a `before()` hook was told it was never confirmed.** The flag was read by no one: the confirmed pass skipped the before hooks unconditionally, which is the right default — a halt is normally raised *in* a before hook, and re-running it would raise the same halt for ever — but `skipBeforeOnConfirm(false)` promised the other behaviour and delivered the same one. It is threaded now (`withHaltConfirmContext()`, per request, set by the host from the halt's own context), and the wrapper that invokes a before callback passes the real `$confirmed` instead of a hardcoded `false` — which had been true by construction while the hooks only ever ran on the first pass, and was the reason a guard like `if (! $confirmed)` could not work on the second.
- **`ActionHalt::informative()` and `form()` were order-dependent and silent.** `->informative()->form([...])` set the instance, left `hasForm()` false, rendered no fields and offered no submit — while still serializing the form for a modal that had nowhere to put it. They overrule each other now, last call wins, and `informative()` clears the rules and prefill it drops along with the form.
- **`maxHeight()` on a confirmation was documented, serialized and ignored.** Every centred confirmation in the framework goes through one `Modals\Html\Confirmation`, and that object never had a `maxHeight` — so the setting was dropped three times over: on `ActionHalt`, which speaks the modal vocabulary and therefore advertises it; on `ConfirmationDialog`, which carries the same shared concern; and on `Action::modalMaxHeight()`, which reached the modal and the slide-over but not the confirmation branch that a `requiresConfirmation()` action actually renders. A halt asking eight questions had no way to keep its buttons on screen. The cap now lands on the **body block** rather than the panel — the general modal caps the panel because its header and footer are sticky rows of their own, while a confirmation has neither, so capping the panel would have pushed the two buttons out of the dialog it was trying to make fit. Passed at all three call sites, covered in `ConfirmationObjectTest` and end-to-end from a halt in `StandaloneHaltTest`.
- **The halt's API had no gate over it, and a rename proved it.** `docs:api` binds a page to a class by its H1, which makes every reference page checkable in both directions and leaves a class documented *inside a guide* checked by nothing — `ActionHalt` is the only one, and its `body()` → `description()` rename left three examples and an upgrade-table row calling a method that no longer existed. A page can now name its class in the front matter (`api_class:`), which puts it under the same contract as a reference page: it owes the class's full fluent API and may not invent one. Binding the two lifecycle pages found `source()` undocumented as well — pipeline-written, now marked `@docs-ignore` rather than described as something to call.

### Fixed
- **A single-file media picker had a checkbox you could tick and no way to finish.** Choosing one file is answered by the click itself and the confirm bar only exists for a multiple choice, so the tick selected a file that nothing in the modal could act on — a dead end reached by doing the most obvious thing on screen. The checkboxes and select-all are now rendered only where a selection is the answer. While the picker is open the folder tree also drops its rename and delete: housekeeping is not the question the modal asked, and a delete two pixels from the folder somebody meant to open is an accident waiting for a slow afternoon. Upload stays, because adding the picture you are about to insert is why you are there. The modal itself is centred rather than pinned to the top edge and 3xl rather than 5xl — it inherited the library screen's width for something that shows a tree and a handful of tiles — with a denser grid and a narrower rail inside it, which took the picker from two tiles across to four without making the modal any bigger, and the tiles scroll on their own so the search box and Upload never leave the top of a modal you are scrolling *because* the library is big. **On a phone the tree is a disclosure rather than a column**: stacked it was 158 pixels of navigation above the first file, on the one screen where the files are the entire reason the modal opened, so it folds behind a row naming the folder you are in — and the breadcrumb and the list/grid switch step aside for it, because two answers to "where am I" in a toolbar that is already wrapping is one too many. The grid is `60svh` there rather than two rows, and `svh` rather than `vh` because `vh` on iOS is measured against a viewport that still has the address bar in it. `verify-media-picker.mjs` grew a phone section over all of it; the dead end itself is covered in `MediaEcosystemTest`.
- **A package can ship a settings tab, not just ask the application to add one.** `wire-module-settings.groups` is the application's list and stays that way — a panel's owner says what their panel configures — but it could not express the other half: a package that ships a feature *and* the tab that configures it, which until now had to end its README with "now add this class to your config", the one instruction every other surface in this framework had already stopped giving. `SettingsRegistry::instance()->register(BillingSettings::class)` from the contributing package's provider is the whole of it, and the group is the same `SettingsGroup` with the same optional contracts saving into the same table — not a second kind of group. The application still wins: its own list is read first, so a group it declares under the same storage name replaces the contributed one and sorts ahead of it among groups that name no `sort()`, and `'except' => ['billing']` drops a contributed tab outright — a package-shipped screen an application cannot remove is what makes people stop installing them. `instance()` binds on first touch rather than relying on this module's provider having run: provider order is composer's discovery order and not a contract, and resolving an unbound concrete class hands out a fresh object every time, so a registration would otherwise land somewhere nothing reads and the tab would be missing on some machines depending on a lockfile. The registry is a container singleton and deliberately not a static list, because under Octane a static outlives the request — a tab registered by one would be shown to every later one, including after the package was removed.

- **A collapsed sidebar that is a menu rather than a column of stubs, and one that no longer opens itself on every page load.** The rail had icons and nothing else: a submenu vanished (its parent answered "show me what is under this" by re-expanding the whole menu, undoing the collapse just asked for), a badge lost its colour to a hard-coded `bg-primary-600`, a group folded shut lost its entries entirely — the heading that would unfold it is hidden at 64 pixels — and every row lost its accessible name along with the hidden label that carried it, so a screen reader read the badge, or nothing. What the width takes away now comes back on hover, and **as two different objects**, which is the whole of what makes a collapsed rail readable: an entry with no children gets a *tooltip* — one dark line, nothing you could mistake for something to open — and an entry with children gets a *popover* holding them. That is the rule SAP Fiori states for its own side navigation, and getting it wrong is easy and looks it: this first shipped giving every row the same menu-sized card, so pointing at an entry with no children answered "what is this icon?" with a panel holding a single word. The popover's child rows are rendered by the **same partial** that draws them under the parent in the wide menu, so a child row's URL, active state, badge colour and disabled case have one definition rather than a second copy that diverges the first time either side is touched.

  Hover intent is `wireFlyout` in `wire-core`'s interaction bundle: a dwell before opening (so reaching past the rail for the edge of the page opens nothing), a delay before closing (the panel is teleported to `<body>`, so the pointer crossing to it *leaves* the trigger's subtree), the panel's own `enter()` cancelling that pending close, and a `dismiss()` that outlives it — without which Escape reads as a key that does nothing, because focus returns to a row that opens on focus. Alpine's `.debounce` can express the delays and neither cancellation. `⌘B` / `Ctrl+B` toggles the rail, declining while the caret is in a field, because in a rich-text editor the same chord is bold.

  The logo was the last thing still picking its form from the store, and the corner where that is least forgivable: `x-show` runs after the first paint, so a collapsed menu drew the *wordmark* — clipped to 31 pixels by the header's own overflow — and swapped it for the square one frame later, on every load and every `wire:navigate`. It sat 16 pixels off the axis every icon below it sits on, too, because `justify-center` on a 32-pixel anchor centres it inside itself and leaves it wherever the header put it. Both forms are still in the document (rendering one would pop the logo in a frame late, which is the very thing being fixed), but `data-rail` picks between them and `flex-1` gives the centring something to centre in. The submenu list moved to the same footing: whether a branch is folded is Alpine's, whether the menu is a rail is CSS's, and asking the store for both meant two statements of one media query that could disagree — a disagreement that rendered the wide menu's child list inside the 64-pixel column, where `overflow-x-hidden` showed it as a stray vertical rule and a sliver of a highlighted row.

  The louder half was the flash. The choice lives in `localStorage`, so reading it from the Alpine store meant the first frame of every page was the *other* answer — and with `transition-[width]` on the column that one wrong frame became a third of a second of animation: measured at 288px → 284 → 269 → 235 → 186 → … → 64, on every load and every `wire:navigate`. It is now decided before the body is parsed, by the same kind of blocking head script that already decided the theme (`partials/rail.blade.php`, `window.wireAdminRail`), stamped on `<html data-rail>` and re-asserted across SPA visits — where Livewire copies the fetched document's `<html>` attributes over the live ones. The sidebar samples one width from the first frame now. Badge colour comes from the canonical `HasColor::getSolidBgClass()` and is resolved once for both surfaces that draw it, the active entry carries a mark against the column's edge (a tint is the same shape as a hover, and a rail is nine identical squares), and groups keep a divider where their heading was.

- **A `CheckboxList`'s bulk toggles no longer act outside what the search points them at.** *Select all* wrote every option value regardless of the filter, so narrowing a permission list to `invoices` and pressing it granted every permission in the system — and *Deselect all* revoked them. It was a deliberate decision with a written rationale (the values come from PHP, so the browser never derives them from the DOM) and the first half of that is still true: the matches are computed by filtering the PHP list on the same labels and the same comparison the rows filter themselves by, never by reading rendered rows. What changed is the scope. Both toggles now work against the matches and leave the rest of the selection alone — select adds, deselect removes — and with nothing typed the matches *are* every option, so an unfiltered list behaves exactly as before, through one code path rather than a special case. `verify-checklist-selected.mjs` covers all four combinations; the previous behaviour fails three of them.
- **`composer coverage:verify` died at 300 seconds and called it a coverage failure.** Composer caps a script at `process-timeout`, the full suite under pcov sits either side of that cap on a developer machine, and the run that gets killed has already written a *partial* `build/clover.xml` — so the packages whose tests never ran read as packages whose coverage collapsed, naming three of them with entire method bodies "uncovered" that a targeted run covers three ways. CI was never affected: `coverage.yml` invokes pest directly. `config.process-timeout` is `0` now, which is what a monorepo whose suite is minutes long wants for every script it ships, `composer test` included.

- **`Column::color()` reached agents as a bare signature on all eighteen columns.** Its one-line docblock had been orphaned: `iconColor()` was inserted between the summary and the method it described, so `iconColor()` ended up with two stacked docblocks — PHP honours the last, so that one was fine — and `color()` was left with none. Nothing about the code changed, and nothing about it looked wrong; what broke was `describe-component-api`, which hands an agent the summary and had none to give for the one colour method every column has. The docblock is back on its method, and `FluentApiDocumentationTest` is what noticed.
- **The notifications inbox carried a bulk-action helper it no longer had bulk actions for.** `NotificationResource::each()` applied a verb row by row over a selection, and the selection went away with `->selectable(false)` — an inbox marks all and then deals with the rest one at a time. It had no callers left anywhere. Removed rather than covered: a test over dead code is what makes dead code permanent. The header action beside it, `markAllAsRead`, is now driven through `executeHeaderAction` in a test instead of only being asserted to exist — including that it leaves a row somebody had already read at the timestamp they read it, and that it can no more reach past the viewer's own notifications than the list can.

- **A settings group is a URL again — `settings/mail` opened branding.** The route is `settings/{record}`, the shape every resource page here gets, so the group arrives under the name `record`; `SettingsPage::mount()` took only `$group`, which Livewire matches against neither a public property nor a mount parameter, so it filed the value away as an HTML attribute and the page silently fell back to the *first* declared group. Every bookmarked group URL rendered the wrong screen while looking exactly like it had worked, which also quietly retired the reason the switcher is links rather than tabs. `mount()` takes both names now; a group this application does not declare is a 404 and one this user may not see is a 403, because the alternative for both was a form with no fields in it and empty reads as "nothing to configure here".
- **A settings read from before `migrate` was the answer forever after.** `Settings::all()` wrapped the whole lookup in `rememberForever`, table check included, so the empty array a pre-migration read produced *became* the cache — and a fresh install whose deploy touched a setting before the migration ran came up with every value empty and stayed that way until something wrote one. The missing-table answer is now returned without the store ever being written to. Two neighbours of the same bug went with it: a row written past the support class (a seeder, a data migration, tinker) left the cache holding the old value, so invalidation moved onto the model where the write actually happens; and `Settings::fill()` was a loop of writes with no transaction, which is precisely the "your branding saved but your mail did not" the screen's one-group-at-a-time design exists to prevent, said about one group's own fields. It is one transaction now, and the group's cache is dropped after it commits.
- **Nothing guarded the settings screen.** Its two routes carried no `can:` middleware and its menu entry no visibility rule, on the screen where an application's behaviour is changed without a deploy. `wire-module-settings.permission` now becomes Laravel's own `can:` on both routes and hides the entry that leads to them — null by default, like every other module here, because a permission this package invented would lock the screen out of every installation that has no such ability, and the installer says so when it finds none named. The save re-checks: the group name is a public property, so it rides in the snapshot and comes back from the browser, and a user who may open one group must not be able to save another by editing the value that travels.

- **A filtered `CheckboxList` no longer leaves its group headings standing over nothing.** `grouped()` puts the search condition on each option row and had none on the group wrapper, so typing into a grouped list hid every option and kept every heading — a group that reads as one that failed to load. Invisible until something combined grouping with search, which is exactly what a permission list does. The heading now carries the same condition its options do, over its own labels, lowercased in PHP because the comparison runs on every keystroke.
- **The media module's "Uploaded" label printed a pluralisation string.** `uploaded` was defined twice in both language files — once as the label and once as the `{1} 1 file uploaded|[2,4] :count files uploaded|…` toast — and the second definition won, silently, in all three places the label is used: the list column header, the detail page entry, and the library's own detail panel. The toast is `uploaded_count` now and the label is the label.
- **The profile page's removal of the password and the role picker is recursive.** It filtered the composed schema one level deep, which was right for as long as the user resource laid its fields out flat — and would have silently become a no-op the moment that resource grouped them, matching three section headings, removing nothing, and rendering an administrator's password control on the screen where the administrator is the account holder. Every assertion over it would still have passed, because they read the top-level names too. Both the filter and the tests walk the flattened schema now, and a section left empty by the removal goes with it rather than staying as a heading over nothing.
- **Deleting a user or a role showed the translation key.** `wire-module-users::messages.user_deleted` and `.role_deleted` were referenced by the two list pages and defined in neither language file, so the success toast printed the raw key.
- **`<x-wire::button>`'s `color`, `size` and `outlined` did nothing.** They were constructor props that reached the view and were never read, so the documented `color="danger"` rendered white text on no background — invisible, on precisely the buttons where being seen matters most. It now resolves through the canonical owners, `HasColor` and `HasSize`, exactly as an action button does.
- **A halt modal's form was never validated.** The confirm button submits with no arguments — the view has none to give — and the guard here read `if ($validation && ! empty($formData))`, so the branch could not run from a browser: a halt could declare `->validation([...])` *and* a `required()` field and neither was ever checked before the action was re-executed. It validates the live halt bag now, in the two layers an action modal already had: the form's own field rules, then the rules the halt declared. Failures leave the modal open with the message on the field — the declared rules are re-keyed onto the fields' state paths on the way out, because a field looks itself up by state path and a confirmation modal renders no error summary to fall back on. **Behaviour change**: a halt form that declared rules and silently accepted anything will now reject what those rules reject.
- **A halt modal's form was gone by the time anyone confirmed it.** The form an action asks for mid-flight is not Livewire state; it survives to the confirm as a serialized copy in the session — and that copy was written *after* the host component had been bound to the form. A Livewire component cannot be serialized, so every halt form threw there and the copy was never written: the fallback had not once fired since it shipped, and the confirm re-executed the action with no schema to validate or shape anything with. The copy is taken before the binding now, which the restore end already re-applies. That is also what lets the halt door dehydrate at all.
- **A form behaved differently depending on which door its values left through.** `Form::save()` ran each field's `dehydrateState()`; an action modal ran none of them and handed its callback the raw wire bag. So the convention wire-forms documents for itself — "an unselected select stores null, not an empty string" — held on save and quietly lapsed the moment the same fields were shown in a modal: an enum cast threw on `''`, a numeric column got an empty string, a `DateTimePicker` handed over an unformatted wire value and a `FileUpload` a pending upload nobody had moved. The walk that applied all of this was private to `SaveHandler`; it is `Forms\Runtime\StateDehydrator` now, and both doors ask it. The modal's door is a seam of its own — `dehydrateMountedActionFormData()`, no-op in wire-core beside the validation seam it mirrors, implemented in wire-forms — so the standalone host, the table's `submitActionModal()`, a footer action that submits, and a halt modal carrying its own form (`$halt()->form([...])`, confirmed through `submitHaltModal()`) all pass through the same place. Deliberately *not* part of validation: that runs once per wizard step and again on every footer submit, and a transform with a side effect must not run once per step. It runs once, at the hand-over, after validation, and its result is never written back into the frame's bag — the browser is still bound to that.
- **`TextInput::numeric()` wrote an empty string to a numeric column.** A cleared `<input type=number>` submits `''` — there is nothing else a browser can send — and `TextInput` had no `dehydrateState()` at all, so `''` went straight at the column: rejected outright by Postgres and strict-mode MySQL, stored next to the decimals by SQLite. A number input now nullifies without being asked, exactly as `Select` already did for its empty option, and every other type asks with the new `->nullable()` — because on a text column `''` is a value an author may well mean and a `NOT NULL` column would reject a null written on their behalf. `nullable()` is the same method with the same meaning `TextInputColumn` already had; both take it from `Foundation\Concerns\CanBeNullable` now instead of keeping a copy each.
- **The validation docs promised rules that were never there.** A "Built-in Rule Helpers" table mapped `->numeric()` to `numeric`, `->email()` to `email`, `->maxLength(255)` to `max:255` and three more. None of them adds a rule — they set the HTML input type, the inputmode and the `maxlength` attribute — and `getValidationRules()` returns `[]` for every one of them; only `->required()` and `->unique()` are rules. The table now says what each helper actually does and which rule to write next to it, and names the fields that *do* carry implicit rules and why.
- **A password confirmation could not be saved, and the documented example was the one that broke.** `Dehydrator::dehydrate()` sets every key it is handed as an attribute, so a field with a validation rule and no column behind it — `password_confirmation`, exactly as `docs/forms/validation.md` showed it — was written onto the model and the save died on the missing column. Nothing covered it: no test in the repository mentioned the field, and the page it came from had been read as correct for as long as it had been wrong. The fix is the field saying so (`->dehydrated(false)`), and the example now says it.
- **`OtpInput` and `ColorPicker` stopped shipping their bodies per instance, and `numericOnly()` started doing what it says.** Both fields still carried their Alpine component inline in the view — 57 and 77 lines of it — which is the per-instance cost the other six controllers were moved out of the markup to avoid; they are now `wireOtpInput` and `wireColorPicker` in the shipped bundle, with only per-instance config left in the markup. While extracting it: `numericOnly()` was a keyboard hint and nothing more, so a letter typed on a desktop keyboard landed in a PIN box and a pasted `9a8b7c` filled the row with letters. It filters now — typed and pasted — and a rejected character leaves the digit already in the box alone, because a box is selected on focus and a typo would otherwise wipe a valid digit. Both fields have a CDP driver for the first time (`verify-otp-input`, `verify-color-picker`): the behaviour is entirely in the browser, and Pest sees six inputs and a swatch.
- **`wire-boost:install` could delete every other MCP server in `.mcp.json`.** The installer *merges*: it reads the agent's config, adds one `wire-boost` entry and writes the result back. `McpInstaller::read()` answered `[]` for anything it could not parse — a hand-edited file with a trailing comma, a half-finished edit, a document whose root is not an object — so the merge became a replacement, the write went through, and the command printed a tick beside a file that had just lost every server in it. "Could not read it" and "it was empty" are not the same answer, and only one of them is safe to write over: an unparseable file now stops the run with its path in the message, and `write()` checks the directory and the `file_put_contents` result it was ignoring, so an unwritable path is a typed `McpConfigException` rather than a tick beside nothing. `InstallScaffold` in wire-admin has always guarded its `mkdir` this way; this is the same shape.
- **A synchronous import of a file it could not read reported a clean import of nothing.** `CsvImporter::rows()` treated an unopenable path as "no rows" and `TableImport::import()` returned an `ImportResult` of 0 imported, 0 failed — byte-identical to what a genuinely empty file produces, which is the one answer that makes a lost upload look like a success. Only the queued path was guarded (`RunImportJob::pullDown()` throws `ImportException::fileNotFound()` before the download), so the case the user actually watches was the unguarded one, and the export side had thrown on an unwritable path all along. The reader now throws `ImportException::fileNotReadable()`; an empty file still yields zero rows, because that one is true.
- **`Table::debugQueryPlan()` reported a table that plans nothing, instead of saying it could not answer.** `TableIntrospector::queryPlan()` returned `['error' => 'No QueryPlan generated']` when the query service came back holding no plan — an error shape from a `Services` class, which `AI_CODING_STANDARD.md` bans, and on the worst possible surface for it: every other return from that method carries a `query_plan` key, so an absent one reads as "this table plans no joins, no filters, no sorting" to somebody who opened the helper precisely to find out why a query does what it does. Nothing checked for the key either, because no other return had one to compare against. It now throws `TableIntrospectionException`. The branch is unreachable through the bundled `TableQueryService` — `buildQuery()` has no return path that skips the planner — so no working caller changes; it is reachable, and covered, by binding a replacement to that class, which is what the message names. `tests/Integration/ExceptionContractTest.php` gained a fifth rule refusing `return ['error' => …]` anywhere in package source, so the shape cannot come back: a boundary that must not throw still formats there (wire-boost's `Response::error()`, a Livewire host's `['success' => false, 'message' => …]`), and both of those are shapes a caller can act on.
- **`ResourceRoutingException` was the only exception in the stack that `catch (WireException)` did not catch.** It shipped without the marker interface and without `final`, so the one clause the marker interface exists for — catching any wireStack failure in a single arm — silently skipped every resource routing failure. Nothing noticed because nothing could: the per-package contract test names four exceptions by hand. `tests/Integration/ExceptionContractTest.php` now reads the filesystem instead, holding every class under any package's `Exceptions/` to all three rules (implements `WireException`, is `final`, extends the SPL base a caller may already catch) and refusing any bare SPL `throw new` in package source. Seven such throws were left, all in the export writers and the icon config; they are `ExportException` and `IconSetRegistrationException` now, on the same SPL bases, so every existing `catch` keeps working.
- **A mistyped icon set or icon directory in `wire-core.icons` did nothing, quietly.** Both loops skipped an entry they could not use, so a typo in a class name or a path cost every icon addressed through that prefix — each one rendering the missing-icon placeholder, with nothing anywhere connecting the placeholder to the line of config that caused it. Both now throw `IconSetRegistrationException`, the way `wire-core.plugins` has always refused a class that is not a plugin. Config is read when the `IconManager` is first resolved, so neither can reach a request that would otherwise have worked. A single unreadable *file* inside a present directory is still skipped — `glob()` just listed it, so that is one file's permissions rather than a mistake, and it costs one icon instead of the folder.
- **`ResourceRoutes::urls()` took a menu down over one tenant-scoped resource.** It promises "every routed key mapped to its URL" and asks every key at once, so a resource on a `{tenant}.example.com` domain — or a page at a `uri()` with a segment of its own — threw `UrlGenerationException: Missing required parameter` and took the whole page with it, for an entry that would have rendered without an href anyway. `urlFor()` now answers `null` for a route it cannot finish, which is the same answer, and the same rendering, an unrouted key already gets. Found by writing a two-zone scratch test rather than by a report; given the parameter it is an ordinary URL again.
- **An action modal prefilled from an enum-cast column died on `Select::getOptionLabel(): Argument #1 ($value) must be of type string|int|null, App\Enums\Status given`.** `fillFormUsing(fn ($record) => ['status' => $record->status])` is the obvious way to write a prefill, and on a column with an enum cast the attribute is the case object, not its backing value. That object went into the modal's form-data bag untouched: `HasModal::getFormDefaults()` returned `$overrides + $seed` raw, and the bag is written **straight into Livewire state** by the host (`WithActions`, `InteractsWithTableActions`, `WithTable`) — the one seeding path that never passes through the form runtime, whose `StateManager::fill()` has collapsed enums to scalars all along. So the enum reached the field's own render, where `getSelectedOptionLabels()` handed it to a `string|int|null` parameter and PHP fataled — a 500 on opening the modal, before the user could touch anything. Two things were wrong with it beyond the crash: an enum instance cannot round-trip through Livewire state to the browser, and a `<select>` compares its `<option value>` against the scalar key, so even a field that survived the render would have shown nothing selected. `getFormDefaults()` now collapses the whole bag through the canonical `EnumResolver::scalarDeep()` — nested rows and multi-select arrays included — so the seeded state carries backing values, the option matches, and the choice still saves back through the cast. `Select::getSelectedOptionLabels()` normalises its own input the same way as a second line of defence, because its parameter is `mixed` and a host can also write the bag itself (an `$set`, a public property assigned from a model). Core gained no knowledge of `wire-forms` for it: `EnumResolver` is a Foundation resolver core already owns.
- **`Form::fieldPartials()` answers a field commit with the fields that moved, not the host view.** Opt-in. A `live()` field otherwise re-renders the whole component: on a 12-field form that is **19 860 B** of HTML to carry one field's **1 562 B** — 12.7× raw, 2.3× gzipped — plus the browser morphing all of it. Three outcomes, and the common one **sends nothing at all**: a field's value rides `wire:model` and the data payload rather than its markup — a `TextInput` renders no `value` attribute — so an ordinary keystroke commit moves no markup anywhere and neither a view nor a region is worth sending. Markup moves only when something *derived* does (a sibling whose `options()`, `label()` or `helperText()` closure reads the state; an error appearing; a field becoming disabled), and those come back as regions. **It decides by comparing rendered markup, never by reasoning about dependencies** — a graph would have to understand every closure a field's configuration can hold, and the one it missed would show a stale value silently; comparing markup is the same mechanism `Table::rowPartials()` uses to notice a changed row, and it makes `visibleWhen()` correct for free: a field appearing or disappearing changes the *set* of fields, which is a shape change no region describes and falls back to a full render on its own. **What you trade** is that the host's own view does not re-render on a covered commit, so anything it draws outside the form — a live preview of the data, a heading counting filled fields — keeps its previous value until the next full render. That is why it is opt-in.
- **A property update can now be covered by regions, where before it always forced a full render.** `PartialRenderHook`'s coverage rule treated any `wire:model` write as uncoverable, which was right as a default and made per-field partials impossible: the update path is the only one a form's partials exist for. The rule now asks the component — `InteractsWithPartials::coverUpdatesWithPartials()` — instead of deciding alone, and nothing that does not answer changes behaviour. Livewire's synthetic `$commit`, which `wire:model.live` sends alongside its updates, no longer counts as "a call that queued nothing" and so no longer forces the render it was accompanying. `IslandViewScope::asLivewireRender()` is the other half: a partial has to come out the same as the region it replaces, which needs the component's view error bag (or every field wrapper dies on `Undefined variable $errors`), `$this` bound (or `FileUpload`, `Repeater` and `Builder` throw `Using $this when not in object context`), and morph markers emitted (or the markup cannot pair against markup that has them). The render callback now runs *inside* that scope rather than only its final cast, so a closure that renders eagerly no longer does its work with nothing shared.
- **A drop writes the rows that moved, not the rows on the page.** The drag controller collected every `tr[wire:key]` in the tbody and sent the lot, so one UPDATE was issued per row on the page however far anything moved — measured, the query count rose **1:1 with the row count**, and `alwaysReorderable()` drops pagination, so "the page" can be the whole table. The client now records the key order on `onStart`, diffs it on `onEnd`, and sends the slice between the first and last position that changed: a drag moving one row three places costs four writes whether the table shows twenty rows or twenty thousand. This needed no new server logic and changes no result, because of a property `resolveReorderSlots()` already had — the dragged rows only ever exchange *their own* existing order values among themselves, and rows the write is not told about keep the slots they had, which is also what stops a filtered or paginated drag from renumbering rows it cannot see. `ReorderWriteCostTest` pins both halves: the query-count slope, and that a range payload lands byte-identical order values to the full one. A before/after list that cannot be compared — a morph that added or removed a row mid-drag — falls back to the whole tbody, which is always correct and only expensive.
- **Sub-rows are batched in reorder mode too, instead of going one query per parent.** `WithTable::getTableRecords()` lets a plugin trait intercept the record fetch, which is how reorder mode returns its own unpaginated set — and that intercept returned before `eagerLoadSubRows()` ran. A sub-row table in reorder mode therefore fell back to the N+1 the eager load exists to remove, on the one mode that also drops pagination and so has the most parents on the page. Measured before the fix: twelve more parents cost twelve more queries.
- **A drag handle no longer disappears when a `rowPartials()` table saves a cell in reorder mode.** The handle `<td>` is not server markup — wire-sortable creates it in the browser and prepends it to every `<tr>`, rebuilding it from Livewire's `morph.updated` hook. A row partial is morphed by wire-core's own applier, which drives `Alpine.morph()` directly and reaches neither morph hook, so an inline save replaced a three-cell row with the server's two-cell one and left that row undraggable — with no error anywhere, and only for the rows somebody had edited. The combination had no test of any kind: `grep -rn "rowPartials|wire:partial" packages/sortable/` returned nothing. Wire now dispatches **`wire:partials-applied`** on `document` after each batch, carrying `detail.elements` — the anchors it replaced — and wire-sortable re-adds the missing handles; if you decorate rows from your own JavaScript, listen for the same event. It is an *announcement* rather than a hook on purpose: `window.Livewire.trigger` is public, so firing `morph.updating` was available and is the wrong fix, because wire-sortable's guard `skip()`s the cell the user is typing in — right when the whole table re-renders around it, exactly backwards for a partial whose entire purpose is to carry that cell's saved value back. A listener repairs what it owns and cannot veto a targeted write. The repair is narrower than a re-init (no `destroyRowSortable()`, no width lock), which is what makes it safe to run while a cell is focused, and SortableJS binds to the `<tbody>` rather than the rows, so a replaced row needs only its handle back to be draggable again. The same handler also puts a replaced row's cells back into the column order the headers show — between a header drag and the server persisting it, a partial would otherwise put one row back into the old order. **Not** fixed by making `usesRowPartials()` return false while reordering: that is the cheap fix and it gives up partial rendering exactly where the table is largest, since reorder mode drops pagination.
- **`hiddenLabel()` now does something on infolist and panel entries.** Every entry view gated its label on `@if($field->getLabel())`, and `HasLabel::getLabel()` never returns null — it falls back to `Str::headline($name)` — so the one case the method documents ("the surrounding layout already names the value") did nothing on all ten entry views, and `->label('')` was the only way to suppress a heading. Both rules now live on one canonical predicate, `HasLabel::hasVisibleLabel()`, which every entry view and the form field wrapper read, so no surface restates them; the wrapper keeps only its own `$hideLabel` override on top. Making the flag reach the markup exposed a second bug behind it: `IconEntry` and badge `TextEntry` memoise their render through `HasViewRenderCache` on a signature that listed the label's *text* but not its visibility, so once the two rendered differently a `hiddenLabel()` entry and a labelled sibling collided on one cache entry and the hidden one drew a label anyway — the memo is request-scoped and shared across clones, so a single `RepeatableEntry` mixing the two is enough to hit it. Both signatures now record label visibility.
- **A table with a `copyable()` column parked a “Copied!” pill in its top-left corner, from first render.** The feedback pill is one element for the whole page, rendered `hidden` by `copy-assets.blade.php` and shown by the copy controller beside whichever button was pressed. `hidden` did not hide it: the pill also carries `inline-flex`, and Tailwind states the attribute as `[hidden]:where(:not([hidden="until-found"])){display:none}` — `:where()` contributes nothing to specificity, so that rule ties with `.inline-flex` and loses on order, utilities being emitted after preflight. The pill was therefore painted before anything was ever copied, and since it is `position: fixed` with no coordinates until the controller places it, it fell back to its static position: the corner of the table. Tailwind 4.1 hides the damage by marking its own rule `!important`, which is why the workbench previews never showed it and only apps on Tailwind 3.x or 4.0.x saw the stray pill — both inside the supported Tailwind range. The partial now carries the same scoped rule the fill handle already uses, `[data-copy-feedback][hidden] { display: none; }`, which outranks the utility on its own specificity and so holds whatever Tailwind the consumer builds with. No change to the shipped `wire-core-copy.js`. The `copy-cell` browser driver read `p.hidden` — the IDL property, which reports a fully painted element as hidden — and now reads `getComputedStyle(p).display` on both sides of a copy.

### Changed
- **The admin top bar reads as one row again.** The palette trigger carries the margin that splits the bar on its *trailing* side, which puts it beside the menu it searches instead of at the end of a cluster of six controls with a third of the bar empty in the middle. Every control in the row now sits on one 36px height — the trigger, the two menu handles, the bell and both preference switches sized themselves off their own padding and landed on four — a hairline separates the shell's own controls from who is signed in, and the shortcut in the trigger names this platform's modifier rather than ⌘ on every machine.
- **A widget filter is resolved on the server now, and every widget has one.** `ChartWidget::filter()` was wired to an Alpine `updateChart()` that assigned `this.labels` and `this.datasets` back onto the chart it was constructed with — the same two arrays — so changing the selection redrew the identical chart and the dataset closure never ran with anything but its default. The API existed and did nothing, which is the `StatsOverviewWidget::heading()` shape of defect. The selection now round-trips: `WithWidgets::filterWidget()` records it against the widget's key, pushes it back in before anything renders, and answers with that widget's `wire:partial` region. The vocabulary moved off `ChartWidget` to `Widgets\Concerns\HasWidgetFilter` on the base, so a list or a progress board takes the same options map; a widget answers only for the options it enumerated, because the key and the value both travel in the request. The chart wrapper's `wire:key` now carries the active filter — load-bearing, since Alpine never re-evaluates `x-data` on an element it has already initialised, so a patched attribute would be read by nobody. Verified in a browser by `workbench/scripts/verify-widget-interaction.mjs`, which reads Chart.js's own instance.
- **`wireChart` lost the two arguments and the method that did nothing.** With the filter resolved on the server, `filterOptions`, `activeFilter` and `updateChart()` had no reader left — `updateChart()` being the method that assigned `this.labels` and `this.datasets` back onto the chart it was built with. The Alpine factory takes four arguments now (`type`, `labels`, `datasets`, `options`); a published `widgets/chart.blade.php` left on the six-argument call passes `$options` where the factory reads `$filterOptions`, so re-publish it. Both upgrade guides show the diff.
- **`InteractsWithActions::invokeActionCallback()` is a two-line delegation now.** Its body — reflect the callback, pass the payload entries it names, let the rest fall to their defaults — moved to `Actions\Support\ActionCallbackInvoker` when a second caller appeared. Not copied: two implementations of one calling convention diverge, and the copy is the one nobody has exercised. Behaviour is unchanged to the argument, including the deliberate *not* using `app()->call()`, which would try to resolve an unmatched parameter from the container instead of skipping it.
- **One owner for "a series, or a closure resolving one": `Widgets\Concerns\HasWidgetItems`.** `BarChartWidget::items()` was the only implementation, and two new widgets drawing a series would have been two more copies of taking it, refusing the wrong class and saying what an empty one looks like. Extracted rather than retyped, per the adapter rule: the bar chart delegates and gains a closure form (`->items(fn (?string $filter) => …)`, validated on every render, which is what makes a filter on a bar chart mean anything), plus `emptyState()`. `BarChartWidget` also loses eleven lines it was over its size budget with.
- **`ActionHalt` composes the modal vocabulary instead of re-declaring it, and `body()` is `description()`.** A halt *is* a modal, so it now uses `Foundation\Concerns\HasModalProperties` — the same owner `Modal`, `ConfirmationDialog`, `SlideOver` and `Wizard` use — rather than its own copies of heading, description, width and their getters. Which is also the answer to a naming split that read like an accident: a thing that **is** a modal says `heading()` and `description()`; a thing that **has** one — an action, whose own `icon()` and `color()` belong to its button — prefixes them as `modalHeading()`. Composing it brings `closeOnClickAway()`, `closeOnEscape()`, `maxHeight()` and `id()` to halts for the first time, all of which the confirmation surface could already honour and the halt simply never passed (`danger()` was in the same position: set on the halt, dropped on the way to the view). The trait moved from `Modals\Concerns` to `Foundation\Concerns` to get there — `Actions` and `Modals` are both L2 and may not import each other, and the module-layer gate refused the edge, correctly. `body()` is gone in favour of the canonical `description()`; a closure passed to either is resolved at declaration, because a halt is serialized into state the moment it is raised and the scope that could answer it is gone by the next render.
- **Permissions are edited as a searchable checklist, grouped by resource, with what is granted as chips above it.** A role's permissions were a multi-select, and the two controls answer different questions: a multi-select shows what you have *chosen* and hides the rest, which is right for the two or three roles on a user, while a permission list is the opposite — the question is always "what else is there", over a hundred names nobody has memorised. `CheckboxList` already had every part of the answer (`searchable()`, `bulkToggleable()`, `groups()`, `columns()`), so this is the field using them rather than a new component. The grouping is the segment before the first dot — `invoices.view`, `invoices.*` → *invoices* — which turns an alphabetical wall into the matrix people think in, and it is declined where it would not separate anything: one group is the same list with a heading over it, and an application whose permissions are not dotted (`view invoices`, the other common convention) would get one group per permission, so both render flat. A name with no resource in it is not dropped — it gathers under one heading, because a permission missing from the form is a permission nobody can grant. The rule is `Roles::groupPermissions()`, split from the query it feeds on because it is the half worth testing.
- **The audit entry page reads top to bottom.** Six entries in a flat grid put the IP and the user agent between the actor and the diff, so on a wide change the thing the page exists for was below the fold. It is three sections in the order the questions arrive — what happened, what changed, and the request it came in on — with the last collapsed, because it is the half nobody opens the page for and the half that can be longest. Worth writing down from the same change: `Section::make()` takes a **key** and `label()` the heading, the same split `NavigationGroup` uses. Passing a translated string as the name sends it through `Str::headline()`, which title-cases it — "Co Se Stalo" in Czech, which is not how the language works.
- **The panel's self-registering routes require a signed-in user.** `wire-panels.routes.middleware` defaulted to `['web']`, so an application that turned `routes.enabled` on served every resource's create, edit and delete screen to anybody who knew the URL — with no error, no warning, and `php artisan route:list` reporting exactly what was asked for. It is `['web', 'auth']` now, the one default in that file that is a safety decision rather than a convenience. Without a package answering Laravel's `login` route the redirect goes to a route that does not exist, which is a loud failure and the right one; the alternative was a quiet open door. An application whose panel is deliberately public takes `auth` back out — the default is what you get for saying nothing, not a rule — and `wire-module-auth:install` reports which of the two an installation has, including the case it cannot read, where the routes are written by hand in a group nothing here can see. **Upgrade note:** an application that enabled these routes without publishing the config starts redirecting to `login`.
- **Every wire-forms field body is out of the markup now, and the base table cell stopped being built out of PHP strings.** Nine field views still carried their Alpine component inline — ColorPicker at 77 lines, OtpInput at 57, KeyValue, Slider, CodeEditor, CheckboxList, MorphToSelect, the FileUpload dropzone and the Repeater/Builder collapse state — which is the per-instance payload the other six controllers were moved out of the markup to avoid. They are `wireColorPicker`, `wireOtpInput`, `wireKeyValue`, `wireSlider`, `wireCodeEditor`, `wireCheckboxList`, `wireMorphToSelect`, `wireFileDropzone`, `wireCollapsibleItems` and `wireBuilderBlocks` in the shipped bundle; the Repeater and the Builder **share** the collapse controller, and MorphToSelect's "clear the id when the type changes" watcher moved from an `x-init` attribute into that controller's `init()`. Three of those views were not delivering the bundle at all (`file-upload`, `repeater`, `builder` had no `field-assets` include) — a field whose body had just moved out would have been inert in an app without `@wireStackScripts`.
- **`tables/columns/text.blade.php` builds its cell as markup again.** The base text cell — the most frequently rendered view in the stack — assembled its `<a>`, `<span>`, `<p>` and `<div>` by concatenating PHP strings, which is what the rendering standard forbids: no override point, invisible to Blade tooling, one element's markup split across two languages. The chrome is now written as tag pairs in the template, opened top-down and closed bottom-up in the fixed nesting order (description > tooltip > copy > link > icon + text), and the copy wrapper is inline rather than a second view render. The conditions stay raw `<?php if ?>` on purpose: Livewire wraps every `@if` in a morph-marker comment pair, and the directive version measured **3.6 kB per row against the fuse's 1.9 kB budget**. `partials.copyable` (ColorColumn's path) got the same treatment.
- **The users module's four screens are sections now, not a column of fields.** The user form put the avatar, the name, the e-mail, the password and the role picker in one flat list — so a password field sat between an e-mail and a role picker, reading as one more detail, which it is not. It is three sections (who they are, how they sign in, what they may reach) on the form and the same three, read-only, on the view page; roles and a role's permissions render as chips on both the list and the detail, instead of a comma-joined string in which a name containing dots and stars runs into the next one. The role form is two sections over the same split.
- **One page header, and the framework's own button under the form.** The five resource page views each carried their own copy of six lines of heading markup and had already drifted — the dashboard grew no breadcrumbs at all — and the create/edit save button was hand-written `bg-primary-600 px-4 py-2`, which made it the one button in the framework that did not move when the canonical colour and size resolvers did: no focus ring, no disabled state, no hover. They share `pages.partials.header` and `pages.partials.form-actions` now, the button is `<x-wire::button>`, and the heading's type scale and the page's spacing step with the viewport instead of being clamped for the narrowest screen. The submit is full width on a phone.
- **Every grid surface resolves its columns through `ResponsiveGrid`.** The infolist view, the schema `Grid` view and the `Section` view each carried a local `match` for the int case while delegating only the per-breakpoint map — so a schema `Grid` reflowed at `sm` and stopped at four columns, while `<x-wire::grid>` over the *same class* delegated, reflowed at `md` and went to twelve. One Grid, two layouts, depending on which surface drew it. `Infolist::columns()` takes the per-breakpoint map too, which it never did. Five entry views kept their own copy of `HasColumnSpan`'s span map beside six that called it; they call it now.

- **An infolist action with a `url()` renders as a link.** `Action::url()` is part of the vocabulary and the infolist's action partial ignored it: the action came out as a button that dispatched `callInfolistAction` and, having no callback to run, did nothing. That is also the only affordance that can work on a `ViewPage`, which composes no host trait *by design* — a read-only page has no state to bind and nothing to submit — and therefore has no `callInfolistAction()` for any button to reach. The canonical action button has had the url→`<a>` rule all along; this partial was a second copy of the button that had dropped it. `extraAttributes()` rides along, which is what makes `download="portrait.jpg"` expressible.
- **`InteractsWithRecordTitle` moved from the users module into `wire-panels`.** Three packages' view pages want a heading that names the record rather than the resource, and they cannot see each other; `ViewPage` lives in panels, which is the lowest layer that can own it. The attribute stays `abstract` — the trait carries the rule and the page, which is the thing that knows its own model, carries the one fact the rule needs.

- **`DomainModule` is now `Module`.** The name promised a bounded context and delivered a manifest: three lists of class names and a menu heading. It is not a domain layer, not an aggregate boundary and not a place to model anything — and the docs now say so in their first paragraph rather than inviting a reading the class cannot support. Renamed while 2.0.0 is unreleased, which is the only cheap moment for it.
- **`PluginManager::register()` after `boot()` throws.** It used to accept the plugin into a list nothing reads again: `boot()` is never called on it, and a module's resources, dashboards and navigation group reach no registry — an installed module with an empty menu and no error anywhere. `config('wire-core.plugins')` stopped skipping too: a blank entry is a trailing comma, anything else that cannot be a plugin says which of the two mistakes it is (`notAPlugin`), and a non-array value is `invalidPluginList` instead of a PHP error raised inside a package provider. The guard also showed that registering into a booted manager was common **in this repository's own tests**, in four places, all now registering in the phase a package provider registers from.
- **`relationship()` has one owner, and it is in `wire-core`.** The pair every relation-backed option list needs — the relationship name and the attribute its rows are labelled by — existed twice: as `WireForms\Concerns\HasRelationship` (used by `Select`, `BelongsToSelect`, `Tags`) and hand-written again in `WireTable\Columns\SelectColumn`, which reached across a package boundary's worth of the same four lines. It now lives in `WireCore\Foundation\Concerns\HasRelationship`, the lowest layer that can hold it, and both packages consume it. That closed the two divergences which had kept the move open: the signature is nullable everywhere (`relationship(?string $name, ?string $titleAttribute = null)`, so a `SelectColumn` no longer *requires* both arguments — it still needs both to load options, and `loadRelationshipOptions()` already returned early without them), and the getter has one name. **`SelectColumn::getRelationshipName()` is gone; call `getRelationship()`** — the forms vocabulary was the more widely used of the two. `RelationManagers\RelationManager` keeps its own `getRelationshipName()` / `getRelationship(): Relation` pair, because it configures a whole table around a parent record rather than a list of options; the trait's docblock says so, along with why `Repeater::relationship()` (binds child rows for saving, has no title attribute) and `MorphToSelect\Type::titleAttribute()` (one type per morph target) are deliberately not consumers.
- **A polling widget answers with itself, not with the dashboard.** Livewire reads a bare `wire:poll` as `$refresh` — `directive.expression ? directive.expression : "$refresh"` — and the widget grid carries no island, so island targeting (which needs `wire:island` on the origin element or `closestIsland(origin.el)` to find one) never engaged. One polling widget therefore re-rendered the entire host: every other widget on the page, and any table sharing the component. Measured on this repository, a 12-widget grid costs **6.5 ms and 57 219 B** to render against one widget's **0.311 ms and 3 940 B** — 21× the time and 14.5× the bytes, before anything else on the page is counted. The tick now names the widget (`wire:poll.30s.visible="refreshWidget('w1')"`) and `WithWidgets::refreshWidget()` answers with that widget as a `wire:partial` region. Nothing to configure; it is how a polling widget behaves. **Per-widget islands were not an option** and this is the mechanism that reaches where they cannot: an `@island` name is re-evaluated inside its own compiled view file, which never receives the enclosing loop's variable, so one island per widget does not compile at all — the same rule `IslandSemanticsTest` pins for table rows — while a partial is an ordinary attribute the server picks at write time. Widgets gained **`Widget::key()`** for it: keys default to the widget's position in `getWidgets()` — the unfiltered list, so hiding one does not renumber the rest — and a dashboard whose declaration order is likely to change can name its own. A key that resolves to nothing on the next request falls back to a full render rather than answering with half a page, which is the coverage rule the whole partial mechanism rests on. Two smaller things came with it: `PollDirective` learned an `expression`, so the one owner of the `wire:poll` vocabulary still owns it; and the grid now delivers wire-core's bundle when any widget polls, because the applier that reads `effects.wirePartials` lives in it and a widget-only dashboard has no dropdown, modal or table to pull it in — without that the response arrived and nothing on the page changed, which is exactly what the browser driver caught and Pest could not.
- **Seven field types stopped shipping their Alpine controller once per instance.** The date and time pickers, the searchable select, `Tags`, `Rating` and the rich and markdown editors each inlined their whole `x-data` body into the markup, so a page with six of them sent the same few hundred lines six times. The bodies are `Alpine.data()` factories now — six in a new `wire-forms-fields.js`, and the searchable-select combobox in **core's** `wire-core-dropdown.js`, because `wire-core::partials.searchable-select` is included by seven surfaces across forms *and* table and core is its canonical owner. Marginal HTML per field: DateTimePicker **28 444 → 14 541 B** (−48.9 %), TimePicker 12 965 → 7 585, Select 12 975 → 7 434, MarkdownEditor 10 589 → 6 705, Tags 10 679 → 8 015, RichEditor 15 767 → 14 115, Rating 10 598 → 9 414. The two small movers say what the number means: what is left is genuine markup — 42 calendar cells, toolbar buttons with inline SVG, star glyphs — not a body, which is why a field whose bulk was always its chrome barely moves. **Two things stay in the markup on purpose**: `state`, because `$wire.entangle` / `@entangle` are Alpine magics and are in scope only inside an `x-data` expression, and any server-side string the controller needs (a translated `prompt()` title). And a Blade `@if` inside a body becomes a runtime branch, because a factory is compiled once and shared by every instance. **If you override one of these field views**, the inline `x-data` you were copying is gone; call the factory with a config object instead. The browser gate earned its keep here: every PHP suite was green while all three date-picker drivers failed, because `@wireStackScripts` is additive and nothing was delivering the new bundle to a page that does not use the directive — each converted view now includes `wire-forms::partials.field-assets`.
- **The markdown preview's sanitiser is ordinary JavaScript again.** It lived in an `x-data` attribute, so it had to be written in HTML entities twice over — a raw `"` in a regex literal had once truncated the component mid-function, and an escape written once decoded to `replace(& with &)`, a no-op that let raw HTML reach `x-html`. In a real `.js` file neither trap exists and the code says what it means. The property is still pinned, now against the *shipped bundle*, which is also what catches a `resources/js` edit that was never rebuilt.
- **A `CheckboxList` costs one view render, not one per option.** `checkbox-list.blade.php` included its option partial from *inside* the `@foreach` — the only `@include` written in a loop anywhere in the wire-forms view tree — so a 210-option list was 216 view renders. The loop moved into the partial, which is included once per grid and now owns the grid `<div>` both layouts were emitting identically, so the flat and grouped layouts still share one Blade owner rather than each pasting a copy. Measured warmed, min-of-7, opcache off: **20 options 4.20 → 2.65 ms (−36.9 %)**, **100 options 11.34 → 4.13 ms (−63.6 %)**; markup verified unchanged across five shapes (flat, grouped, searchable, disabled, columns) — the only diff is one newline. The new `FormRenderCountTest` pins the per-option slope at zero, which is what stops an `@include` from being dropped back into the loop: it is invisible to every other test in the suite and shows up only on a customer's Debugbar.
- **A `Select` no longer renders its option-modal partial when no modal is open.** `select.blade.php` and `belongs-to-select.blade.php` gated the include on `@if($livewire !== null)` while the two conditions that actually decide whether anything is emitted lived inside the 111-line partial, so every Select on every page paid a view render to produce zero bytes. The mount rule moved onto `Select` itself (`hasMountedOptionModal()`), which both call sites gate on and the partial reads to choose *which* modal to draw — a copied Blade condition at two call sites would have reintroduced the drift the shared partial exists to prevent. Per-Select render count **7 → 6**, pinned by `FormRenderCountTest` along with an assertion that the gate still opens.
- **Every table's row is assembled in PHP from markup Blade compiles once.** `Support\RowRenderer` and `Support\CardRenderer` replace the layout that lived inside the row loop, which was emitting a Livewire morph marker for each of its conditionals on every row: **848–1035 B per row** and **1 347 B per stacked card**, whitespace included, on every table whether or not it uses row partials. The rendered markup is otherwise identical. Those markers were doing real work — they bracketed the children whose *presence* varies so a morph could pair them by position — so the net was replaced before it was removed, in two commits of pure addition gated on the drivers that would see a mispaired row: `ctx-{key}`, `sel-{key}` and `exp-{key}` on the row's conditional children, and `act-{key}-{name}` on every action button rendered **with** a record (a header action, a bulk action or an empty-state action renders without one and is unchanged). `RowMorphKeysTest` keeps them there. **If you published `tables/index.blade.php`**, note that it no longer contains the row body at all — it was split into `partials/data-region.blade.php` — so a published copy keeps working, keeps the old cost, and will not pick up `rowPartials()`.
- **A table's totals are computed once per render, not once per footer.** A stacked table renders its totals twice into one document — the desktop `<tfoot>` and a card footer for the width that hides the table — and each include asked the host to compute them, so the whole `SummaryBatch` ran twice per render and issued byte-identical SQL (4 queries, 2 aggregate → 3 queries, 1 aggregate). Invisible in the markup, which is why no render test saw it, and paid on every render of every stacked table with a summary; on the tables this is for, that aggregate runs over the entire filtered set. Memoised per render and dropped by `getTableProperty()` like the render plan, keyed by scope so the toggle still recomputes, and never used for the sub-rows scope, which is asked per parent record.
- **`tables/index.blade.php`'s opening `@php` block is a name table.** The 322-line block that computed ~102 locals is 171 lines of which 96 are one-line aliases off `TableRenderPlan`; the ninety-seventh is the plan itself. Every computation moved into eight resolved-once value objects, which is what made islands possible at all — an island body sees none of a view's locals.

### Removed
- **Every shim 1.x marked "will be removed in v2.0" is removed, including a method whose name was a typo.** Thirteen symbols carried that note through the whole 1.x line, and a promise kept in the release it names is worth more than one more minor of forwarding: `Action::hiddeLabel()` (→ `hideLabel()`), `Table::polling()` (→ `poll()`), the seven `ActionHalt` aliases `modalHeading()`, `modalDescription()`, `modalIcon()`, `modalSubmitLabel()`, `modalCancelLabel()`, `modalWidth()` and `formValidation()` (→ `heading()`, `body()`, `icon()`, `submitLabel()`, `cancelLabel()`, `width()`, `validation()`), the `class_alias()` pair `TableNotification` / `TableNotificationManager` (→ `Notification` / `NotificationManager`), and the pre-frame-stack confirmation API `confirmTableAction()`, `executeConfirmedAction()`, `closeConfirmationModal()`, `confirmBulkAction()`, `getConfirmationModalData()`. **The `modal*()` removals are `ActionHalt`'s and nothing else's** — an *action* keeps `modalHeading()` and the rest as its canonical vocabulary, which is exactly the collision that made the halt aliases worth deleting: the same call meant two different objects depending on what it was chained to. The five confirmation methods were already no-ops that logged a deprecation and returned — the halt modal has executed through `*WithData()` since the frame stack landed — so removing them turns a silent no-op into a loud error rather than changing behaviour.
- **Five more 1.x deprecations go with them, including the one that turned a whole table into a grid.** None of these named a release, all of them dragged from 1.x, and each is a rename: `Table::rowContextMenu([...])` → `recordActions([Action::make('edit')->onContextMenu(), …])`, `TextInputColumn::formatForSave()`/`formatAfterLoad()` → `dehydrateState()`/`hydrateState()`, `flattenSubRows()`/`isFlattenSubRows()`/`toggleFlattenMode()` → `subRowsDefaultExpanded()`/`isSubRowsDefaultExpanded()`/`toggleAllRowExpansion()`, and `WithTable`'s legacy magic properties (`$this->tableSearch` and twenty siblings, answered through `__get`/`__set` against a path map) → `$this->tableState->get()/set()`. **Two consequences worth reading before upgrading.** A `$queryString` array naming a legacy property now fails with Livewire's "property does not exist" — the supported replacement is `Table::queryString()`, which also validates what it reads back, and the docs' own "complete real-world example" was still showing the old shape. And binding the context menu as a record action makes the table a **grid**: the menu becomes keyboard-reachable, which is the point, but every row then carries the role and tabindex the keyboard layer needs — measured at ~260 B per row more than the mouse-only list, which is why `TablePayloadFuseTest`'s context-menu budget moved from 1050 to 1300 with the reason recorded in the test. An `ActionGroup` is no longer accepted in the menu list; binding its actions one at a time renders the same items. The last two deprecated names in the tree went with them: `TableQueryingPayload::$forceSortColumn` and `$forceSortDirection`, two constructor parameters the framework never filled and the pipeline never read — the typed `table.querying` payload is built *after* the plan, so honouring an override there would mean planning the query twice, and the array hook's `force_sort_column` key (what `SortablePlugin` uses) has always been the working path. A plugin that set the property watched its sort be ignored in silence; now the parameter is not there to set.
- **`WireForms\Components\Layout\{Section,Fieldset,Grid}` are gone, and the form sections that used them render *more* than before.** Each was a one-method subclass of the canonical `Foundation\Schema\*` layout that swapped in a form-specific copy of the view — and the copies had fallen behind the originals: no header actions, no `aside()`, a local column `match` instead of `ResponsiveGrid`, and no surface background. So a `Section` in a form rendered less than the same class in an infolist, which is the drift a subclass-per-package always ends in. The three views (`wire-forms::layouts.{section,fieldset,grid}`) go with them; the migration is the import line, and what arrives with it is header actions, `aside()` and the per-breakpoint column map. Covered by the rewritten `LayoutTest` case that now pins the canonical view name.
- **`InvalidChartDataException::notChartItems()` is gone; the shared owner throws `InvalidWidgetDataException::notItems()`.** The message it built named `BarChartWidget` in a string literal, and `items()` stopped being a chart feature. Both exceptions extend `InvalidArgumentException` and implement `WireException`, so a catch on either of those is unaffected; `InvalidChartDataException` keeps its unknown-type, unknown-variant and percentage-range constructors.
- **`Widget::lazy()` and `Widget::isLazy()` are gone, because they never deferred anything.** No widget view read the flag — no `wire:init`, no intersect directive, no island — so `StatsOverviewWidget::make()->lazy()` rendered in full like any other widget while the API said otherwise. Deleting the calls is the whole migration; nothing rendered differently before. Wiring it up rather than deleting it was considered and does not exist to be wired: per-widget deferral needs an island per widget, and `@island` inside `@foreach` does not compile — Blade emits one island body per *directive occurrence* and that body never receives the loop variable, the same rule `IslandSemanticsTest` pins for per-row islands (reproduced on the widget grid: `Undefined variable $widget`, thrown on the first render). The island shape that does work is one literal-named island around the whole grid, which is component-level lazy — `<livewire:my-dashboard lazy />` — and a different feature from the one the method named. See `docs/start/upgrade.md` § `Widget::lazy()` is gone.

## [1.17.1]

### Fixed
- **Booting an app that mixed 1.17 with an older release died on `Class "NyonCode\WireCore\Foundation\Assets\Bundle" not found`.** Every sibling requirement in the package graph was written `"nyoncode/wire-core": "^1.0|@dev"`, and that is not the constraint it looks like: `@dev` is a *stability flag*, so as a whole alternative it means "any version, at dev stability" — the expression therefore matches the entire `1.x` line, and Composer was free to pair `wire-forms` 1.17.0 with a `wire-core` from 1.13. That pairing is not merely untested, it cannot work: 1.17.0 replaced the asset registry that predated the toolkit, **adding** `Foundation\Assets\Bundle` and **deleting** `Foundation\Assets\AssetManager`, `Foundation\Assets\Js` and `Foundation\Assets\Contracts\Asset` in the same commit. So a downstream provider imported a class its resolved core did not have, and the failure landed where nothing could catch it — inside `configure()`, before the container is usable, as a fatal on `artisan` rather than an unsatisfiable-dependency message from Composer. It broke symmetrically: an app that updated *core* alone got 1.16's providers reaching for the now-deleted `Js`. Nothing in the monorepo could see any of it, because the root loads all five packages as symlinked path repositories — the versions are identical there by construction, and the mismatch only exists once the packages are split apart and resolved independently. The edges of that graph are internal API, not a published contract, so they are now pinned with `self.version`: the packages are cut from one tree and tagged together by `split.yml`, and `self.version` resolves to the shared dev version on any branch and to the exact tag once split — the same pin Filament uses between its own packages. A second, independent hole is closed with it: `hasAssetFallback()` exists only in `laravel-package-toolkit` 2.4.2, but `wire-forms` / `wire-table` / `wire-sortable` asked for `^2.4` while only `wire-core` required `^2.4.2`. Once an old core no longer forced the floor, Composer could settle on toolkit 2.4.0 and the same providers would fatal one line further down; all five packages now require `^2.4.2`. **No runtime code changed** — this is a resolution fix, and an app already holding a matched set is unaffected.

## [1.17.0]

### Added
- **The TipTap editor speaks Czech, and opens on a pre-formatted document — `->default()`.** Its toolbar tooltips were bare `__('Bold')` keys, which only an *app-level* translation file could ever answer: a Czech app shipped a fully translated form with an English editor bolted into the middle of it, and the two strings that live inside the JS bundle — the link and image `prompt()` titles — could not be translated at all. All of it now resolves from the package's own vocabulary (`wire-forms::fields.editor.*`, `en` + `cs`), including the prompt titles, which are read in PHP and handed to the editor through its Alpine config rather than being hardcoded in the bundle; the group is named `editor` rather than `tiptap` because **RichEditor and MarkdownEditor title their toolbars from the very same keys** — one vocabulary for all three editors, so they read alike in every locale and a reworded button is reworded once. RichEditor's link prompt moved from `prompt('{{ __('Enter URL') }}')` to `@js()`, which hex-escapes both quote characters: the old form rendered an apostrophe as `&#039;`, and a locale whose wording contains one would have closed the JS string and, with it, the `x-data` attribute around it. Headings read as *Heading 2* / *Nadpis 2* rather than `H2` — the glyph on the button stays `H1`/`H2`/`H3` in every locale, since those are symbols, not words. Separately, a starting template is now the canonical `->default()` and **not** a second editor-only method: the form runtime already seeds it into the state bag, and the field additionally hands it to the editor, which applies it when the bound value is empty and pushes the parsed document back into Livewire — so a host that never seeded (a `null` column, a hand-bound property) still opens on the template, and saving an untouched form stores it rather than nothing. The default is markup, so `'<h2>Zápis z porady</h2><p>Nějaký <strong>text</strong></p>'` arrives formatted; under `->outputJson()` it may be a JSON document string *or* the same HTML, which is where the old code dropped it — a non-JSON value was parsed with a `catch { return {} }` and became an empty editor. Re-opening a document the user deliberately cleared does not bring the default back: an emptied editor stores `<p></p>`, not `''`. Browser-verified by `workbench/scripts/verify-tiptap-split.mjs` (14/14) against a new `/previews/field-tiptap-default`, which reads the seeded document out of Livewire's state, not just off the screen. See `docs/forms/fields/tiptap-editor.md`.
- **JS bundles are served as static files out of `public/vendor`, and get there by themselves.** Serving a bundle from a package route only works when the request reaches PHP, and a very common nginx layout answers `.js` from a `try_files $uri =404` block that never forwards it — the same block 404s Livewire's own `/livewire/livewire.js`. On shared hosting that block is frequently not the application's to change, so a delivery mode whose correctness depends on a vhost the app cannot edit is not a delivery mode. It is now files: the first page render after a deploy mirrors each package's `dist/` into `public/vendor/<package>` and `@wireStackScripts` emits those paths. No command, no composer hook, no config key — and nothing for an app that already worked to do. The mirror is **incremental** (only a file missing or older than the shipped one is copied, so steady state is a handful of `stat` calls and zero writes, and an upgrade is one copy per changed bundle on one request), **atomic** (copies land through a temp file and `rename()`, so a browser fetching mid-copy never gets a truncated bundle — which would be a syntax error taking every controller in it down), **whole-directory** (TipTap's entry imports `./chunk-<hash>.js`, which the browser fetches itself and PHP is never asked to resolve, so a mirror driven only by registered bundles would break the editor), and **lazy** rather than booted (mirroring from `boot()` would put a directory walk on every queue job and API route that will never emit a `<script>`). Where `public/` cannot be written — read-only container, Vapor — nothing throws: the package route serves the bundle exactly as before, and an older copy already present is still preferred over a route that may be unreachable, with an unconditional console warning naming it. That last rule is not the obvious one: skipping a stale copy reads as strictly safer until you notice the app that has one is the app whose `public/` is unwritable, which is also the app whose nginx answers `.js` itself — falling back would trade a release-old bundle for none. The mirror itself lives in `nyoncode/laravel-package-toolkit` 2.3.0, not here — it belongs next to `hasAssets()`, the `{package}::assets` publish tag and the `public/vendor/<short-name>` destination it is the read side of, and its `MirrorsPackageAssets` trait declares each package's directory from the provider that named it rather than string-matching `/dist/` in a bundle path. The toolkit also carries `laravel-assets` alongside the per-package tag in one `publishes()` call, so `vendor:publish --tag=laravel-assets` still does the same copy ahead of time — an optimisation now, not a requirement. wire-core keeps only what the toolkit deliberately leaves out: the route fallback and the console warning. **This raises the floor to Laravel 12** (`illuminate/support ^12.0|^13.0`), matching the toolkit; Laravel 10 and 11 are no longer supported. `wire-core:install` and `wire-forms:install` consequently stop publishing assets (`wire-table` and `wire-sortable` never did); there is nothing to install. See `docs/start/getting-started.md` § JavaScript Assets and `docs/start/troubleshooting.md`.
- **A wizard can hand its navigation to the surface around it — `Wizard::navigation(false)`, and the Select option modal's footer picks it up.** A wizard inside a create-option modal rendered its own Previous / Next row at the bottom of the panel while the modal's own footer sat right underneath it with Cancel and Create — two navigations, one above the other, and a Create button live on step 1 of 3. `navigation(false)` drops the built-in row; the wizard keeps owning the step state and now publishes it, so an outer surface can render the controls instead. The bridge is two window events, `wire-wizard-state` (`{wizard, step, total, validating}`) out and `wire-wizard-navigate` (`{wizard, direction}`) in, both scoped by the wizard's name — window rather than a bubbling `$dispatch` because a driving footer is a *sibling* subtree of the wizard, not an ancestor, and a bubbling event would sail straight past it. `'next'` goes through the wizard's own `next()`, so an external button gates on exactly the same per-step server validation as the built-in one rather than reimplementing it. The Select's option modals consume this with no extra call: put a `navigation(false)` wizard in `createOptionForm()` and the footer shows Back / Next beside Cancel and reveals the submit button only on the last step. It seeds its step total server-side from the wizard's visible step count, so the controls are right on first paint instead of after the first broadcast, and the wizard stays silent until its own step count has synced — publishing the pre-sync `total: 0` would have told the footer there were no steps and collapsed its controls for a frame. That last one was caught by the browser driver, not by any test: `workbench/scripts/verify-option-wizard.mjs` (12/12) against a new `/previews/forms-option-wizard`, which clicks the footer and watches the wizard panel move rather than asserting on markup. Naming the wizard matters here — an unnamed one has an empty scope, which two simultaneously open option modals would share.
- **A Select's option form is a first-class form on its host, so a `Wizard` inside `createOptionForm()` finally gates its steps.** The option schema always accepted layout components, so a wizard *rendered* inside a create-option modal — indicator, panels, Previous/Next, all of it. It just never gated: "Next" calls `validateWizardStep()`, the host answers it by walking `fieldActionForms()`, and that enumeration knew only the host's own forms and an embedded table action-modal form. The mounted option form was not in it, so no wizard matched, the method returned `true`, and every step advanced regardless of what the user had typed. Nothing was ever saved invalid — `createSelectOption()` validates the whole form on submit — but the errors surfaced all at once at the end, possibly pointing at a step that is no longer on screen. The same omission was quietly breaking two more things through the same code path: `resolveFieldForAction()` shares that enumeration, so a `Select` nested in an option form could not reach the remote-search endpoint (it returned an empty option list), and field actions (`suffixAction()`, `hintAction()`, `Button`) inside an option form resolved to nothing and silently did not run. The fix is one addition — the mounted create/edit option forms join the enumeration — and one split that makes it possible: resolving an option form has to look its Select up somewhere, and looking it up in the full set would re-enter the very method being built, so field resolution now comes in a base flavour (`resolveBaseFieldForAction()`, host forms only) that the option-form lookup uses. Errors land on the option bag (`createOptionFormData.*` / `editOptionFormData.*`), which is where the modal already displays them, and the wizard's stale-error reset works unchanged because it clears by the same paths. One case is refused rather than supported: opening an option modal for a field that itself lives inside an option form. There is a single mounted path and a single data bag per kind, so honouring it would silently discard the form the user is filling in — before this change that combination was unreachable because the field could not be found, and it now has to be turned away explicitly. The wizard-aware footer (Next/Back in place of Create until the last step) is not part of this: the option modal's footer is still submit + cancel, and a wizard's own navigation drives the steps.
- **A Select's create/edit option modals are configured like every other modal — `createOptionModal()` / `editOptionModal()`.** The two option modals were rendered from four literals in the partial that hosts them — heading from a narrow setter, `width: 'md'` hardcoded, cancel label read straight out of the translation file, everything else unreachable. A `createOptionForm()` holding more than a name field was therefore squeezed into a dialog narrower than the form inside it, and there was no way to give it a description, an icon, sticky chrome or a click-away lock short of publishing the view. Both modals now carry the canonical `Modals\Modal` config object — the same one the action modals use — and the partial projects it onto the `Html\Modal` render object exactly as `actions/modal-host.blade.php` does, so heading, description, icon, width, `closeOnClickAway`/`closeOnEscape`, `maxHeight`, sticky header/footer, full-screen-on-mobile and both button labels all work. The configurator runs at schema-definition time and mutates the modal in place (returning a `Modal` replaces it wholesale); text that depends on state goes through the config's own closure support, `$modal->heading(fn (Select $field) => …)`, which is evaluated with the field as context. **`createOptionModalHeading()` and the new `createOptionModalWidth()` survive as shorthands that write into that same object** rather than a parallel bag, which is the point: the reason the cancel label was untouchable while the heading was settable is precisely that the old code had two owners for one modal. Width normalizes through `ModalWidth::resolve()` on the way in, so an unknown token settles to `md` at the one place that knows the scale instead of reaching the Tailwind `max-w-*` map and falling back there. Two things are deliberately **not** configurable: the modal's `id` and its `wire:model`/close action. Both option modals can be mounted at once and Livewire morphs them by that key, so a caller-set `id` would let their contents swap — the failure the existing teleport-key test was written for. One behaviour change to note: an unconfigured option modal now honours `wire-core.modals.default_width` like every other modal, where it used to be `md` regardless. `BelongsToSelect` inherits all of it. See `docs/forms/fields/select.md` § Configuring The Option Modal.
- **The toolbar folds its header actions into one dropdown on a phone — `collapseHeaderActionsOnMobile()`.** The toolbar has the same crowding problem the mobile cards had one level up: the search field, the filter trigger and the view menu already sit in that row, and two labelled buttons ("New invoice", "Import CSV") push it into a wrap below 640px. One call folds them into a single trigger. Unlike `collapseActionsOnMobile()` it needs **no `stackedOnMobile()`** — the toolbar is the same toolbar at every width, so the collapse is purely a width switch, and the switch is the table's `mobileBreakpoint()` (`sm` by default) rather than the stacking breakpoint; desktop renders exactly as before. It folds from **2** executable header actions up (clamped to at least 1, tunable as the second argument), sooner than a card's row actions because the toolbar shares its row with the search box, and only actions the viewer may run are counted — a table whose second action is gated by an authorization guard keeps the first as a plain button. Getting there needed a header action to be renderable as a *menu row*, and only row actions were: rather than teach `ActionGroup` a second kind of item, the menu surface became a contract, `RendersAsMenuItem`, which `Action` and `HeaderAction` both implement, so a folded header action goes through the same canonical `wire-core::actions.dropdown-item` partial and cannot end up looking like a second kind of menu row. The partial stays host-agnostic — the Livewire expression arrives through `ResolvesActionClick`, and wire-table maps it to its record-less header methods through a new `HeaderActionClickResolver`; `EmptyStateActionClickResolver` had hand-written that exact mapping and is now a subclass of it, so the mapping has one owner while keeping the name a caller looks for. `ActionGroup`'s record is optional throughout as a result (a group on a record-less surface is not "nothing to show"), `Table`'s row-action collectors filter for `Action` explicitly now that a group can hold members belonging to another surface, and `Breakpoint` gained `flexFromClass()` for the desktop half of the strip. Both halves sit in the document at every width with CSS picking one, so the folded copy renders **without** each action's `keyboardShortcut()` — a rendered shortcut is a *window* listener and two of them would run the action twice on one keypress — the same reason the mobile row actions and the mobile empty state clone. Browser-verified by `workbench/scripts/verify-collapse-header-actions.mjs` (10/10) against `/previews/table-header-actions-collapse`.

### Fixed
- **A date could only be clicked, never typed — and `readOnly()` on a picker meant nothing.** `DateTimePicker`'s trigger and `TimePicker`'s carried an unconditional `readonly`, so the calendar and the hour/minute steppers were the only route to a value: an appointment three years out cost 36 clicks on the month arrow, and at `TimePicker`'s 30-minute stride `08:07` could not be expressed *at all*, because a time between two slots is not in the list. The box now takes text, read back through the same format it displays — `displayFormat()` when there is one, the stored shape otherwise — by a parser that is the exact inverse of the formatter beside it: it takes the *order* of the parts from the format and fills each place with the next run of digits, so `9. 3. 2026 14:30`, `9.3.2026 14:30` and `9/3/2026 14:30` all land on the same value and a two-digit year is this century. Nothing half-read reaches the state: `31. 2. 2026` is refused rather than rolled into March the way `new Date()` would, and so is an hour past 23, a day outside `minDate()`/`maxDate()`, and one in `disabledDates()` — the same gate the calendar cells go through — with the previous value put back each time. A typed value takes the same clamp a picked one does, so a time before the bound on a boundary day is pulled up to it instead of being rejected. Commit is on blur and <kbd>Enter</kbd>, <kbd>Escape</kbd> abandons, and an emptied box clears the field; blur alone commits nothing, or clicking a day after focusing the input would have read as an empty edit and blanked the value. Two other things were wrong in the same markup. `readOnly()` was **decorative**: neither view read it, and while the input was already `readonly` by accident, the panel opened and wrote to the state regardless — only `disabled()` ever stopped it. And the panel could not be opened from the keyboard at all: the trigger listened for clicks only and the chevron was a `pointer-events-none` div, so `Enter`, `Space` and `↓` all did nothing and `Escape` merely closed. The chevron is now a real button with an `aria-label`, the input carries `aria-haspopup`/`aria-expanded` and opens on `↓`, and click on the input *opens* rather than toggling — with a caret in the box, clicking to place it must not close the panel. The toggle needed one more fix to be a toggle: Alpine runs `@click.outside` in the **capture** phase, so it closed the panel a beat before the chevron's own handler ran and the button could only ever open; the guard now excludes `$refs.trigger` explicitly rather than depending on that ordering. The parser is a shared partial (`wire-forms::partials.date-time-typing`) with a per-view `applyTyped()`, on the same reasoning as `date-time-native-input`: a date parser duplicated across two views and drifting by one format token stores the wrong day without saying so. Opting back out is the new `typeable(false)`, a canonical `Foundation/Concerns/CanBeTyped` distinct from `CanBeReadOnly` — it closes the keyboard and leaves the widget, where `readOnly()` closes both and now genuinely does. `DateFilter`'s panel inherits all of it; the inline header filters were already native `<input type="date">`. While in there, the display formatter's escape branch was dead in both views — `'\\\\'` in the Blade source reaches JS as a *two*-character string, which a single character can never equal, so `\` never escaped a literal. Browser-verified by a new `workbench/scripts/verify-datepicker-typing.mjs` (21/21). See `docs/forms/fields/date-time-picker.md` § Typing.
- **The MarkdownEditor was dead in the browser, and its preview sanitiser was a no-op.** Its Alpine component is written inline as an `x-data` attribute, which means the HTML parser reads that code before JavaScript ever does — and both halves of the field were broken by forgetting it. A **raw** double quote ends an attribute wherever it appears, whatever the JS around it means by it, so the regex literal `/\"/g` truncated the component mid-function: Alpine was handed an expression ending in `.replace(/\` and threw *Invalid regular expression: missing /* — a **warning**, not an error, after which nothing worked. No Write/Preview switch, no preview, no `entangle`, no toolbar insertion; the page source still looked complete, and every PHP test passed, because the markup that went *in* was fine. The mirror-image mistake sat three characters later: an entity is *decoded*, so `'&amp;'` written once arrived as `'&'` and the preview's first line read `replace(& with &)` — the HTML neutralisation that the comment above it promised was a no-op on all four characters, and raw markup went to `x-html` unescaped. Every quote in the expression is now an entity and every replacement is written twice over; the rendered output is byte-identical, and typing `<img src=x onerror=…>` into the editor now shows as text rather than making a request. Both are asserted against the attribute **as the parser decodes it** (`MarkdownEditorXDataTest`) rather than against the source, since the source looked right in each case, and browser-verified by a new `workbench/scripts/verify-markdown-editor.mjs` (7/7) against new `/previews/field-markdown-editor` and `/previews/field-rich-editor` previews — the two editors had no browser coverage at all, which is why this survived. Found while switching the three editors onto one translation vocabulary.
- **A reorderable table stopped responding to its own search box.** With `reorderable()` or `columnReorderable()` on, typing in the search field did nothing: the server filtered correctly and sent the rows back, and the client threw the whole response away — no error, nothing in the console, the same row count as before. The drag controller registers two Livewire morph hooks so a drag in progress, and a cell being typed into, survive a re-render, and both asked the wrong question: *is any input inside the table focused?* — of every node from the sortable wrapper down. `skip()` takes the whole subtree with it and `contains()` is inclusive, so the answer came back yes at the wrapper itself and the morph never entered the table. The search box is an input inside the table, which made it the one control guaranteed to silence the render it had just asked for; a filter input or the per-page select did the same. Both guards now name what they protect: the cell being edited, identified by the `[data-record-key][data-column-name]` pair the editable columns render — the selector `wireTableLive` already reads in `busy()` — and skipped only when the morph is at that exact node, so its siblings and the rest of the table reconcile normally. The drag guard is unchanged: a drag still stops the morph outright, because it has moved rows the server render knows nothing about. While at it, the post-morph re-init is queued once per morph instead of once per patched node — `morph.updated` fires for every element Livewire touches, so a table of any size was tearing down and rebuilding both SortableJS instances a hundred times a render. Both hooks are now also installed **once per document** instead of once per controller: `Livewire.hook()` has no off switch, so a pair registered from `init()` stacked another pair on every re-init — a second reorderable table, a `wire:navigate`, a table inside a lazily loaded modal — and every stacked copy went on answering for a component that no longer existed, a destroyed controller's `isDragging` still able to block every morph on the page. The live controllers sit in a module-level map keyed by their wrapper element, which is what `wire-table`'s record-actions guard and the fill handle already do; keyed by the element because Alpine calls `destroy()` with a merge proxy of the scope rather than the instance `init()` saw, so removing by identity removes nothing. Browser-verified by `workbench/scripts/verify-sortable-morph.mjs` (25/25) against a new `/previews/sortable-morph`, which fails on the old bundle exactly as reported: 6 rows in, 6 rows out, the morph stopping one node inside the wrapper.
- **The other half of the same complaint: a row-reorderable table ignored its search box on the server too.** With the morph guards fixed, `columnReorderable()` searched correctly and `alwaysReorderable()` still did not — and that one had no way out, because a table pinned into reorder mode never leaves it. `interceptTableRecords()` took the fetch over in reorder mode and returned `$table->getQuery()->orderBy($orderColumn)->get()`: the *bare* query, so pagination, the column sort, filters and search all went with it. Dropping pagination and the sort is right — a drag needs the list whole, and the sequence on screen is the sequence a drop writes back, so it can only be the order column's. Dropping search and filters was not; it left the search box, the filter inputs and the per-page select rendered and inert on every always-reorderable table, `/previews/sortable-overview` included. The fetch now runs through `WithTable::buildTableQuery()` and only `reorder()`s the result, so what a user narrows to is what they can drag. **The reason it was ever bypassed is the write, not the read**, and that had to be fixed first: the client reports each row's new position as `1..n`, so a drag over a filtered list would have stamped `1, 2, 3` onto three rows and shoved four hundred hidden ones down the table — and `paginatedWhileReordering()` had exactly that bug already, a tidy-up on page two silently rewriting page one. A drop no longer numbers the rows it was handed. It collects the order values those rows already hold, sorts them ascending, and redistributes them in the new visual order, so rows outside the drag keep their slots and a column with gaps (`10, 20, 30`) keeps its gaps; only a column that is null or constant, having no ordering to redistribute, falls back to the client's positions. The lookup goes through the table's base query, which is also what keeps a key outside the scoped set from bringing a slot back with it — the IDOR guard from `ReorderScopeTest` still holds, now by dropping the row from the write entirely. Asserted end to end by `ReorderSearchTest`, and a new `/previews/sortable-everything` puts row handles, draggable headers, search, pagination and a 3s poll on one table, since each of them is something reordering could quietly break and only together do they break in the ways worth seeing. The drag itself is browser-only — the payload comes from SortableJS reading the DOM in `onEnd`, and the answer arrives through a morph the drag controller may skip — so `workbench/scripts/verify-sortable-everything.mjs` (18/18) drives a real drop over that fixture; on the old write it fails exactly as reported, a searched drag shoving a third row onto page two and a page-two drag jumping a row onto page one. `/previews/sortable-columns` and `/previews/sortable-morph` also join the preview index, which they had been missing from since they were added — reachable only by typing the URL.
- **An open row context menu was thrown away by every poll tick.** A context menu is open only by way of inline style, and the server renders that panel with `display: none` on every request — so any morph re-applies "closed" over it, and a morph that re-creates the teleported panel throws the node away entirely. Under `poll()`, which renders every tick, a menu the user had open simply vanished mid-decision; when the panel survived but the focus did not, it stayed on screen with the arrow keys dead against it, since the keyboard path opens the menu with an item focused. The panel node cannot carry the fact that it is open, so the module now does — which record's menu, and where it was put — and a `morphed` hook restores the display, the coordinates and the focus afterwards. Deliberately a **restore rather than a skip**: a menu can stay open indefinitely, and refusing the morph for as long as it does would freeze the whole table behind it, which is the trap the sortable guards above were just dug out of. The one case that does not restore is the row having left the page — filtered out, or paged away by the tick — because acting on a record no longer on screen is the surprise this exists to prevent. Four fixtures, because polling has more than one shape and they stomp different things: `poll()` renders every tick and the morph is the hazard; `live()` skips the render but still carries a full snapshot back, so client state Livewire syncs from it (a half-typed search box) is stomped with nothing on screen to explain it; `live(broadcast: true)` puts an Alpine root on the poll wrapper, so pausing removes an `x-data` element wrapped around the whole table; and `poll()` with `queryString()` is the everyday shape, where the search term is read back from outside the component. Browser-verified by `workbench/scripts/verify-poll-client-state.mjs` (20/20) against the four new `/previews/table-gestures-*` fixtures.

### Changed
- **The toolkit renders the asset tags now, and `wire-core`'s asset layer is gone.** `Foundation\Assets\AssetManager`, the `Js` value object, `Contracts\Asset` and `AssetRegistrationException` existed for one reason: toolkit 2.3 had a mirror and no renderer, so nothing else could turn a declared bundle into a `<script>`. 2.4 added a renderer and left three gaps — no way to render every installed package from one line, no fallback when nothing is published, no remote URLs — and **2.4.2 closes all three** (the third by our withdrawing the requirement: nothing here ships from a CDN). So the four packages declare their bundles to the toolkit instead, with `hasAssets('dist', entries: [...])` and `hasAssetFallback()`, and about 400 lines of parallel registry came out. What is left on this side is `Foundation\Assets\Bundle`, which says the three things true of every bundle in the repo — `classic()`, because they are all esbuild IIFEs and a module's top-level declarations never reach `window`, so the Alpine registrar inside would silently register nothing; no `defer`, which `classic()` would otherwise add; and `data-navigate-once` — plus `Bundle::servedByRoute()`, the fallback pointing at the `{package}.asset` route each package already serves for the app whose `public/` cannot be written. **Nothing changes in a consuming app.** `@wireStackScripts` stays, as an alias for the toolkit's `@packageAssets`; the emitted tags are byte-identical apart from `data-navigate-track` gaining its `="reload"` value, which Livewire reads with `hasAttribute` either way; delivery, cache busting and the per-surface `@assets` fallbacks are unchanged. Verified against the full browser-driver suite, not only Pest. Two things were deliberately given up: the `console.warn` about a stale published copy, which cannot be rebuilt on this side without either a second registry or core learning which packages exist downstream, and belongs next to the toolkit's own `PublishedAssets::isStale()`; and `loadedOnRequest()`, whose only user was `wire-core-chart.js` — 671 bytes of Alpine registrar around the app's own `Chart.js`, not the heavy body it was filed as, and delivering a registrar late is the one thing asset registration forbids, so it now ships with the rest of the stack. TipTap, the genuinely heavy case, was never in the registry and still is not. Bundle entries are keyed by their shipped filename (`wire-core-dropdown.js`) rather than a short id (`dropdown`), which matters only to a package declaring its own bundles alongside Wire's — see `docs/forms/custom-fields.md` § Shipping JavaScript.
- **The minimum `nyoncode/laravel-package-toolkit` is now `^2.4.2`** (was `^2.4.0` earlier in this release). All five packages asked for `^2.3.0`, which was the release the `public/vendor` mirror landed in — but the mirror is only two thirds of a mechanism without `PublishedAssets::flush()`, and that shipped in 2.4.0. Under Octane the memo that is per-request everywhere else lives as long as the worker, so a worker that survives a deploy keeps answering with the previous release's `?id=<mtime>`: `data-navigate-track`, which exists to notice exactly that, never fires, and a visitor navigating with `wire:navigate` runs last release's controllers against this release's markup until the worker recycles. wire-core has called `flush()` from its `RequestTerminated` listener since the mirror shipped, behind a `method_exists()` guard, because the constraint allowed a release that did not have it — the guard made the flush a silent no-op on 2.3, which is the one deployment shape it exists for. Raising the floor makes the call reachable on every installation the constraint permits, and the guard is gone — with a test that declares the event class Octane would have brought and dispatches it, so the listener is finally exercised rather than only registered. The five providers were re-read against the 2.4 API while in there: the audit subscriber moved from a hand-written `Event::subscribe()` in the booted hook to `hasSubscriber(AuditEventSubscriber::class)`, which the toolkit subscribes in the same boot pass. The Blade component namespaces stayed manual, because declaring them through `hasComponentNamespaces()` also registers a publish tag that copies the packages' component classes into `app/View/Components/`, where their namespace does not resolve. It also pulls the toolkit's own floor through: 2.4.0 requires `illuminate/support ^12.61.1|^13.12.0`, so the effective Laravel minimum is 12.61 — tighter than the `^12.0|^13.0` the Wire packages declare, and the version an install actually resolves against. An app that does not name the toolkit in its own `composer.json` has nothing to do beyond `composer update`; one that does (because it builds its own package on the toolkit, or carries an old pin) has to widen that constraint to `^2.4` first, since Composer will report the Wire packages as uninstallable rather than the toolkit as too old. See `docs/start/upgrade.md` § Dependency floors and `docs/start/getting-started.md` § Requirements.
- **A `searchAs()` the search box can never ask for is now refused, instead of quietly returning nothing.** `searchAs()` declares what a column holds — a code, a number, a date — so the parser compares it as that rather than as text. But the comparison it allows has to be *typeable*: `10..20` is only a range if the table's search reads ranges, and otherwise it is looked for as literal text. Declaring the type without `->search(fn (SearchConfig $s) => $s->ranges())` therefore produced a table that came back empty and never said why — both halves were always required, and only one of them was checked. `SearchTypeGuard` now asserts the pair when the table renders, before anything is typed, naming the call that is missing. A `code` column is asked for `tokenize()` as well, because the series of a structured code arrives as its own word — `8866 01..08` is the word `8866` and the range `01..08`, so the column is only whole once the term is split too. It stays quiet where there is nothing to assert: a `text` declaration, which asserts no comparison; a column that is not searchable; a table with no search box. An application that carries this mismatch today has a search that already finds nothing for those columns, and will now be told so on the next render rather than at a support ticket.

## [1.16.0]

### Added
- **Search understands more than one substring — `Table::search()`.** The box matched whatever was typed as a single `LIKE '%term%'` across every searchable column, which meant `Ada Lovelace` could not find the row whose first name is in one column and surname in another, and a number could only ever be searched *for*, never compared. Three capabilities are now opt-in per table, through a fluent `SearchConfig`: `tokenize()` splits on spaces and ANDs the words — each word still ORs across all columns, which is exactly what makes a name spanning two columns match — with double quotes keeping a phrase together and never being read as an operator; `ranges()` reads `>100`, `>=100`, `<10`, `<=10`, `=42`, `10..20`, `10..`, `..20` and the same over dates; `wildcards()` lets `*` and `?` stand for runs and single characters. **Everything is off by default**, so an unconfigured table matches byte-for-byte what it always did — the whole term, one group, one substring. A typed date is read at the granularity it was written (`2026-01-31` is that day, `2026-01` that month, `2026` that year), so `<=2026-01-31` still includes a row stamped 23:30 on the 31st, which is the off-by-a-day this kind of feature usually ships with. A comparison is only ever asked of a column that can answer it — the value type comes from the model's casts, or from the new `Column::searchAs('numeric'|'date')` where the casts cannot speak for the column — and a comparison **no** column can answer (`>100` on a table of names) is searched as the literal text that was typed rather than contributing an empty WHERE group that matches every row. The engine lives in `wire-core` (`Core\Query\Search\`) as a parser producing tokens, a compiler turning a token plus a clause into SQL, and the three driver strategies reduced to the one thing that genuinely differs between engines: `LIKE` versus `ILIKE`. Comparisons are plain portable SQL and are therefore built once rather than three times over. `searchAs('code')` covers the structured reference — `8866 01`, `8866 02` — where the series is shared and the tail is zero-padded: typing `8866 01..08` yields one `BETWEEN '8866 01' AND '8866 08'` rather than a `LIKE` per number in the range. The space inside such a code is also what splits the term, so the range arrives separated from its series; rather than letting one reading win at parse time (`8866 01..08` and `praha 10..20` are the same shape and cannot be told apart syntactically), the range **carries the word typed before it** and each column takes the reading it can answer — a code column completes both bounds with the series, a numeric column ignores it and compares `1..8`. Comparing as text only orders correctly while the width is constant, which is the assertion `searchAs('code')` makes, so the number must be typed as it is stored; a range crossing a width boundary is completed rather than refused (`8866 50..100` reads as `050..100`, since a hundredth member can only exist in a three-digit series). Because the declaration only says what a column *can* answer and switches nothing on, a searchable column declaring a type while the table's search does not read ranges is now refused when the table renders, naming the `->search(...)` call it is missing — that configuration could otherwise only be discovered as an empty table, since `8866 01..08` was looked for as literal text. See `docs/table/overview.md` § Search syntax.
- **Four new columns, closing the gap where the table could not show what an infolist entry already could.** `ColorColumn` renders a stored CSS color as a swatch plus its value (`swatchOnly()` for a narrow column), the table-side counterpart of `ColorEntry`. `CheckboxColumn` is an inline checkbox writing a boolean straight to the record — the same optimistic write path, the same server-side `canEdit()` guard and the same sync node as `ToggleColumn`, for tables too dense for a switch track. `RatingColumn` draws a numeric score as stars (`max()`, `allowHalf()`, `showValue()`), the read-only half of the `Rating` field's vocabulary. `TagsColumn` renders a multi-value state — array, JSON cast, `Arrayable` relation collection, or a `separator()`-split string — as chips, with `limitList()` collapsing the overflow into a "+N" chip. None of them re-encodes a palette: the tag chip is the *same* `RendersBadgeSurface` chrome as `BadgeColumn` and takes the same `colors()` map, and rating/checkbox colors resolve through the canonical Foundation owners. The three state-driven ones (`ColorColumn`, `RatingColumn`, `TagsColumn`) memoise their view render by its data, so a page of rows sharing a color, a score or a tag set costs one render each rather than one per row. `ToggleColumn` and `CheckboxColumn` now share `CanEditBooleanCell`, which owns the server-side disabled guard — the point being that a *new* boolean cell cannot ship without it. Browser-verified over CDP by `workbench/scripts/verify-column-surfaces.mjs` (20/20) against a new `/previews/table-column-surfaces`: the swatch colors as the browser actually parsed them, the seeded row whose stored value is `red; background-image: url(…)` drawing no background and issuing no request for it, a half star clipped only where halves are allowed, the `+N` overflow chip, and a checkbox cell committing through Livewire and surviving a fresh GET. See `docs/table/columns/`.
- **`TrashedFilter` — soft deletes were not covered by any filter at all.** Unlike every other filter it constrains no column: it decides which global scope applies, mapping to `withTrashed()` / `onlyTrashed()`. Three states of which only two are options — "without deleted" is the placeholder, i.e. clearing the filter — rendered through the same select surface as `SelectFilter`, so an open soft-delete filter looks like any other. It `bypassesPlanner()`, since a scope change is not a column/operator/value definition. A model without `SoftDeletes` now fails with a `TableConfigurationException` naming both the filter and the model, rather than as an undefined `onlyTrashed()` deep inside the query builder — and the check runs only when the filter is *active*, so a cleared filter never inspects the model. It **extends `SelectFilter`** rather than `Filter`: the shared select panel calls `isSearchable()` on whatever it is handed, so the first version rendered a 500 on any table that used it — a failure every unit test missed, because they only asked the filter for its view's *name*. Browser-verified by `workbench/scripts/verify-trashed-filter.mjs` (14/14) against a new `/previews/table-trashed-filter`, which counts the rows that actually come back: 4 live, 2 with `only`, 6 with `with`, back to 4 when cleared. See `docs/table/filters/trashed.md`.
- **`CheckboxList::segmented()` / `::buttons()` — the multiple-choice half of the toggle-button vocabulary.** `Radio` has had `segmented()` and `buttons()` for a while; picking *several* options in that shape had no equivalent, so a multi-select of three short values was a column of checkboxes. Rather than adding a parallel field, the shared part of Radio's API — the variants, per-option `icons()` and `colors()`, `inline()`, and the size/color resolvers — moved into `HasChoiceVariants`, which both fields now use: one vocabulary, one chrome, and a single-choice and multi-choice control that look alike. In these variants the field shows the options alone; search, bulk toggle, grouping and columns are list chrome and do not apply. Radio's own `cards` variant stays with Radio. Browser-verified by `workbench/scripts/verify-choice-variants.mjs` (15/15): the peer-checked pill actually paints, and — the part markup cannot show — a second click *adds* to the selection rather than replacing it. See `docs/forms/fields/checkbox-list.md`.
- **`Repeater::table()` — repeat short rows as a table instead of a card per item.** One column per schema field, headed once, with the per-cell label hidden so it is not repeated on every row; same state paths, same add/remove/reorder endpoints, only the arrangement differs. Hiding that label is a new canonical `HasLabel::hiddenLabel()` — the label still *resolves*, so it can head the column and serve accessibility, which is what separates it from clearing the label. Per-item collapsing has no meaning for a row, so `collapsible()` is ignored in this layout. Browser-verified by `workbench/scripts/verify-repeater-table.mjs` (16/16): each field heads one column, every row's inputs still bind to their own item path, and add/remove run through the same endpoints. See `docs/forms/fields/repeater.md` § Table Layout.
- **The CDP drivers have a shared harness — `workbench/scripts/lib/cdp.mjs`.** Each of the ~50 existing drivers carries its own copy of the same 90 lines: spawn headless Chrome, speak DevTools over a raw WebSocket, collect console errors and 4xx/5xx, screenshot, print the summary the sweep greps for. The five new drivers import it instead, so a driver file is now only its checks. `finish()` always asserts a clean console and no 419 — a driver that renders the right markup over a broken Livewire roundtrip has verified nothing. Existing drivers are deliberately left alone: they pass, and rewriting 50 working files to prove a point is how a green suite stops being trustworthy. New workbench fixture alongside it: a `Document` model with soft deletes, a stored CSS color, a score and a tag list — its own model rather than columns bolted onto `Task`, which dozens of tests query and which adding `SoftDeletes` to would change every one of.
- **`Builder` — a repeater whose every item picks its own block type.** `Builder::make('content')->blocks([Block::make('heading')->schema([…]), …])` renders an "add" trigger that opens a picker of the declared blocks; each stored item is `['type' => …, 'data' => […]]` and its fields bind under `<path>.<index>.data`, so a field named `type` inside a block cannot collide with the item's own discriminator. It **extends `Repeater`** deliberately rather than standing beside it: the form runtime identifies a repeated subtree by `instanceof Repeater` in ten places (reactivity, flattening, save, relationship handling), and a sibling class would have had to be threaded through every one of them. It therefore inherits add/remove/reorder, per-item reactivity and item limits unchanged; only `relationship()` does not apply, since mixed block types have no single related model. Block rules mount at `<path>.*.data.<field>` — and because the resolver validates by wildcard path, **blocks sharing a field name share its rules**, which is stated in the docs rather than papered over. An item whose stored type names no declared block renders its type and no fields instead of breaking the form: stored content outlives the code that declared it, and a renamed block must leave the content recognisable, movable and deletable. Browser-verified by `workbench/scripts/verify-builder.mjs` (15/15) against a new `/previews/forms-builder`: the picker lists every declared block, choosing one appends an item edited with *that* block's schema, typing stays inside the item it was typed into, and removing one re-binds the paths of the rest. See `docs/forms/fields/builder.md`.
- **A table can now stay current for everyone looking at it — `Table::live()`.** Polling and change detection turned on together (`live()` is exactly `->poll($interval)->pollChangeDetection()`), plus the piece that was missing under both: a **write generation**, a cross-process counter scoped by model that every write through a table moves on. Without it change detection is blind to a write landing in the same second as the previous checksum — `updated_at` is stored to the second, so such an edit is indistinguishable from no edit, and the next tick compares against that same second again. It was not shown late; it was not shown at all. The counter also retires every cached slice of the table at once, which is what makes `cacheQuery()` and a live table usable together — the cache namespace is derived from the SQL, so every filter and search term a user ever opened has its own entry and the writer knows none of them to delete. `live(broadcast: true)` adds the push half: `TableRecordsChanged` fires wherever a write retires the cache, and the page subscribes, so another session's write arrives on commit instead of on the next tick (measured at ~690ms end to end against a 2s interval). The event carries **no data** — a nudge to re-read, not a payload to apply — so each client refreshes through its own component and re-evaluates its own authorization, filters, sort and page server-side; the channel therefore has nothing on it but the scope name, and is authorized by the app like any other (`TableRecordsChanged::channelFor()` names it readably: `wire-table.App.Models.Invoice`). No broadcaster is a dependency and none is privileged — the client half calls nothing but `window.Echo.private()`/`.leave()`, a surface `BroadcasterAgnosticTest` pins — though Reverb is the only one the path has actually been run against, by a driver that runs on demand locally and is not part of CI. It is **`ShouldBroadcastNow`**, not `ShouldBroadcast`, and that word is the feature: a queued broadcast is swallowed whole by the very common setup of a configured queue with no worker running for it — silently, because polling covers for it and the table refreshes a moment later anyway. Found exactly that way, against a real Reverb: the socket connected, the private channel authorized, and no event ever arrived, while the run looked healthy. The trade is stated in the docs — the write now waits on the broadcaster's HTTP call before it answers. Every way the transport can fail is harmless — no Echo on the page, no connection configured, authorization refused, a dropped socket — because the interval is still running underneath: a slower table, never a stale one. A burst of writes coalesces into one re-read, and a re-read is held off while one of your own cells has a save in flight. See `docs/table/advanced.md` § Live Tables.
- **`Action::optimisticLock()` — refuse a record action whose record moved while its modal was open.** An inline cell edit has been locked since it shipped; the modal path, which has by far the longer window (open, read, type, walk away, submit), carried nothing and overwrote whatever had happened in between. The baseline is captured when the frame is pushed and compared on submit through `RecordVersion` — the same object and the same convention the cell edit compares with, so there is one answer to "has this row moved" rather than two that can drift. On refusal the modal **closes** and a warning is raised; leaving the form up would put the user back in front of values that are no longer there with no way to tell. **Off by default**, deliberately: a moved record only invalidates an action that decided something from what it read. Approving an invoice whose total changed underneath is a lost update; deleting a record someone else renamed is not, and refusing it would be a new failure mode in exchange for nothing. Lives on `Action` rather than `BaseAction` because only a row action has one record to lock against. See `docs/table/actions.md`.

### Fixed
- **A paginated table had no defined order, so editing a row could hide another one entirely.** A page is a slice of an ordering, and the query carried none unless the user had sorted: `LIMIT`/`OFFSET` over an unordered result is undefined, and nothing says two pages were sliced from the same order. SQLite and MySQL/InnoDB happen to hand back primary-key order so it never showed — but PostgreSQL stores rows in a heap and an `UPDATE` writes a **new** tuple at the end of it rather than in place. Editing a row on page one therefore shifted everything behind it forward by one, and the record that would have led page two was skipped: the user never saw it, and nothing reported an error. Demonstrated against a live PostgreSQL — page 1 shows T1, T2; edit T1; page 2 shows T4, T5, and T3 is simply gone. The same hole exists on every engine whenever the sort column has duplicate values, since ties are returned in whatever order the engine found them. Every table query now ends with its primary key as a tiebreaker (`Core\Query\StableOrder`), following the direction already in force so newest-first stays newest-first among equals. It is appended **after everything else that orders — including a column's own `sortUsing()` callback, which runs outside the query pipeline**; applied any earlier it becomes the primary sort and silently replaces the ordering it exists to stabilise, which is exactly what the first attempt at this did. Skipped where a key is not a legal ordering term: `GROUP BY` (PostgreSQL rejects an ungrouped term, MySQL too under ONLY_FULL_GROUP_BY), `DISTINCT` (PostgreSQL requires ordering terms in the select list) and unions. Found while diagnosing seven PostgreSQL test failures that looked like a caching bug and were not: the write and the cache invalidation were both correct, the rows had simply moved.
- **A `%` typed into the search box matched every row.** The term went into the LIKE pattern raw, so its `%` and `_` were live metacharacters: searching `50%` returned the whole table and turned every search into a full scan, and `_` quietly matched any character. They are escaped now — and the escape character is `!`, not the backslash. **This was fixed once before and reverted**, because `ESCAPE '\'` is a syntax error on MySQL and MariaDB (the backslash inside a string literal escapes the closing quote) while SQLite and PostgreSQL accept it happily, so the test suite stayed green and every search on MariaDB died. `!` has no special meaning in a string literal on any supported engine, so one pattern shape works everywhere; the clause is always declared explicitly because SQLite's LIKE has no default escape character at all. A test now pins that the escape character is not a backslash, with the reason next to it.
- **A searchable number or date column took the whole page down on PostgreSQL.** PostgreSQL has no implicit cast for the pattern operators, so `amount ILIKE '%50%'` on a `numeric` column is not a search that misses — it is `operator does not exist: numeric ~~* text`, an error. MySQL and SQLite coerce silently, so `TextColumn::make('amount')->searchable()` worked everywhere else and failed only on PostgreSQL, and only once somebody typed into the box. The column is now cast to text there. The cast is unconditional rather than driven by the inferred value type: the type is a guess assembled from casts and registered schema and can be absent or wrong, while the column's real type is what the server enforces — and `ILIKE '%…%'` was never going to use an index either way. Found by running the behaviour suite against a real PostgreSQL 16, not by reading the code.
- **`Column::searchable(['first_name', 'last_name'])` did nothing on an ordinary column.** The list was stored and never read: only `StackedColumn` and `SplitColumn` declared `HasSearchColumns`, so the planner searched a plain `TextColumn`'s own name alone while `docs/table/columns/index.md` documented the array form as working. `Column` implements the contract now, so the columns listed are the columns searched.
- **Searching for `0` searched for nothing.** `! empty($search)` treated the string `"0"` as an absent term, so the table answered with every row instead of the ones containing a zero. A whitespace-only term is still no search.
- **The search documentation described an implementation that does not exist.** `docs/table/overview.md` claimed MySQL used `MATCH … AGAINST` fulltext and PostgreSQL `to_tsvector / ts_query`, with SQLite `LIKE` as a "fallback". There is no fulltext code anywhere in the repository and there never was: all three engines do a `LIKE`/`ILIKE` substring match. Both language versions now describe what actually runs.
- **`Column::editable()` stopped pretending it can choose an editor.** Its `$type` / `$options` arguments were documented as picking a `'text'` / `'select'` / `'toggle'` editor, and **no view has read an editor type in any revision since the first commit** — verified against every historical revision, not inferred. `TextInputColumn`, `SelectColumn` and `ToggleColumn` have existed since that same commit and always did the actual rendering, so this was never a regression: it was a second route that was drawn and never connected. An ordinary column with `->editable(true, 'select', […])` rendered the plain value, and the fill handle skipped it too, since the client looks for an editable root (`[data-record-key][data-column-name]`) that only a dedicated column emits. The parameters are gone from the signature; a variadic swallows and refuses them, naming the column type to use instead, and the properties and their two getters are deleted. The variadic is not decoration: PHP drops surplus *positional* arguments without a word, so simply removing the parameters would have let `editable(true, 'select', […])` — the exact call the docs taught — go on doing the silent nothing this removed. A named `type:` argument lands in the same variadic, so both call styles get the same message. **`editable(bool)` stays and is not deprecated** — on a dedicated column it is the switch that renders the editor or the plain value (`TextInputColumn::make('name')->editable(false)` shows text), and `isEditable()` has three real consumers: the write guard, `isFillable()`, and suppressing the row link on an editable cell. The docs that taught the dead form — `table/columns/editing.md` and `authorization.md`, in both languages — are rewritten, which mattered most: they were the only place the pattern was coming from.
- **`Column::authorizeInline()` was a silent no-op — the ability it names was never checked, and every inline edit went through.** `permission()` guards *seeing* a column; `authorizeInline()` was added to guard *writing* it inline, which is a different and narrower question (show a price to everyone, let only a manager edit it). `CellEditPipeline::guard()` consulted the first and never the second, so `canInlineEdit()` had **zero** callers in the whole repository: an author who wrote `->authorizeInline('edit-prices')` believed the cell was protected, the UI rendered an editable cell, and the write was accepted. Now checked alongside the other guards, and refused with the same message. Note the fail-closed consequence, which is intended: `Gate::allows()` denies a guest unless the ability accepts a nullable user, so an unauthenticated visitor cannot edit an ability-guarded cell. Found by an audit that walked every fluent setter on every built-in component type and asked whether the value it stores ever reaches anything that renders or acts on it.
- **`hintIcon()` and `hintColor()` did nothing, on all 41 field types.** The hint vocabulary is `hint()` + an icon + a color, but the shared field wrapper rendered only the text — both other setters stored their value and nothing ever read it. The wrapper now renders the icon next to the hint and colors the row through the canonical `HasColor` palette, defaulting to the muted gray it always used. Closures and `Color` enums resolve as they do everywhere else.
- **`extraInputAttributes()` moved to the fields that actually have an input, and now works there.** It lived on `HasExtraAttributes`, which every component shares, so 49 types offered it — widgets, infolist entries, `Placeholder`, `Alert` — and not one view implemented it. Counting the field views showed why a blanket implementation was the wrong answer: 13 have exactly one input, 8 have two to four (a `Radio` has one per option, `KeyValue` one per row — no single element the attributes could mean), and 10 have none at all. So the setter moved to its own `HasExtraInputAttributes` concern, mixed into the ten fields where one element carries the value (TextInput, Textarea, Checkbox, Hidden, Toggle, Slider, Select — and through it BelongsToSelect/MorphToSelect — ColorPicker, DateTimePicker, TimePicker), and is rendered on that element. The attribute fragment is built and escaped once in PHP (`getExtraInputAttributesHtml()`) rather than looped in ten views, `true` renders as a bare boolean attribute and `false`/`null` are dropped. **Removed from every other type** — where calling it was already a no-op, so no working code can break. The shared combobox partial takes the fragment as a parameter, since more than one host renders it. `extraAttributes()` (the outer element) stays universal.
- **`extraAttributes()` reached nothing on a form field, and neither `extraAttributes()` nor `extraHeaderAttributes()` reached anything on a table column.** Three setters, declared and documented, whose values no view read: on a field the attributes now land on the wrapper element (one place, every field type), and on a column they land on the cell and on the header cell respectively. Both column values are resolved once per column in the render-once preamble rather than per cell, so a table of N rows does not pay for them N times; header attribute values are escaped on the way out, while the cell setter stays the raw attribute string its signature promises.
- **A `Select` whose column is cast to an enum threw the moment a user cleared it.** The empty choice is what a native `<select>` submits for the placeholder and it arrives as `''` — not a valid backing value for any enum, so the cast raised `"" is not a valid backing value for enum …` on save; on a plain nullable column it quietly wrote an empty string where the author meant "nothing". `Select` now implements `DehydratesState` and stores an unselected single select as **null**. Multi-selects are untouched: their empty state is already `[]`, which the array cast stores correctly.
- **`TrashedFilter::options()` accepted a value it could never apply.** Inherited from `SelectFilter`, it wrote an option map that `getOptions()` overrides — the filter switches a soft-delete scope rather than matching values, so there is nothing for an arbitrary option to do. It now throws `TableConfigurationException::fixedFilterOptions()` naming the filter and pointing at `withTrashedLabel()` / `onlyTrashedLabel()`, which are the two labels that *can* change.
- **An inline-editable cell never picked up a server-side change — not from a modal, not from polling — and then falsely accused the user of a conflict.** The cell root carries `wire:ignore.self` so a morph cannot reset its Alpine state; what was not accounted for is that Livewire then stops updating that element's **own attributes** for the rest of the page's life. `data-server-value` and `data-record-version` were therefore whatever the FIRST render wrote, the `MutationObserver` watching them had nothing to wake it, and `syncFromServer()` could not run. Confirmed in a real browser rather than reasoned about: after a header action rewrote the same column, a plain `TextColumn` in that row refreshed while the editable cell kept the old value, kept the old version, and the user's own next inline edit came back "Record was modified by another user". The fresh value now arrives on a **sync node** — a small child element the morph does update and the cell watches — so a poll tick, a modal write or another session's change all reconcile the value *and* the lock version. Two comments and `docs/table/columns/editing.md` had asserted the opposite ("Polling refreshes each cell's version on the next cycle"); the claim was never true.
- **Inline edits no longer skip the table render, because everything else on the row was going stale.** `updateTableCell()` skipped unconditionally to protect the cell's Alpine state — which the sync node above now does properly — so summaries, rollups, any column derived from the edited value and the row's own position under the current sort all kept their pre-write values until something else forced a render. A write renders by default; `Table::refreshAfterEdit(false)` opts back out for a table where the query is expensive and nothing on screen depends on the edited value.
- **The optimistic lock was silently OFF for any model naming its timestamp column something other than `updated_at`.** Three hand-rolled copies of the version stamp survived on the table side — the `HasRecordVersion` trait plus inline `@php` in the text-input and select cell views — all reading the literal `->updated_at`. On a model with `const UPDATED_AT` that attribute is absent, so the client rendered the `'0'` sentinel, and `'0'` means "the client never had a version" to `RecordVersion::conflicts()`: the check was skipped and the edit went through unguarded. Demonstrated end to end — a concurrent change overwritten with `success: true` and no warning, while the same edit carrying the real stamp is correctly refused as a conflict. All three now delegate to `RecordVersion`, the canonical owner, which resolves the column via `getUpdatedAtColumn()`; the panel side had already been moved onto it when this was first found, and the table side had not.
- **`cacheQuery()` served stale rows for the whole TTL after any write.** `invalidateTable()` cleared the in-memory caches and never touched the `Cache::remember()` entry, so a modal action, an inline edit or a fill left the table showing pre-write data — through a full page reload, not merely until the next poll. Cache keys now carry the write generation, so one counter bump retires every cached slice at once.
- **A page change riding in the same Livewire commit as a cell edit was swallowed.** Same class of bug as the per-page one fixed earlier, but not fixable the same way: a per-page change is a property *update*, and Livewire applies every update before any call, so a flag consulted by `skipTableRender()` was enough. `setPage()` is a *call*, ordered by when the browser queued it, and the browser queues the edit **first** — clicking a pagination link blurs the input on the way, and the blur is what commits the cell. The skip was already granted by then. `markTableViewChanged()` therefore takes a skip back rather than merely refusing to grant one, via the same store `skipRender()` writes to; it is now the one way to say "this request changed what the table renders", and covers the page, column visibility and `resetColumns()` alongside the paths that already worked.
- **A save that failed without a server reply reported nothing at all.** `wireEditableCell.init()` read its three messages out of `this.messages` and assigned them straight back to it, so all three were `undefined` for the life of the component while the `data-msg-*` attributes carrying the real translations were never read by anyone. The visible consequence was in the `catch` branch: offline, or on a 500, the value rolled back and `error` was set to `undefined`, which `x-show` treats as false — the user's edit disappeared with no message. Read off the DOM now.

## [1.15.0]

### Added
- **`TimePicker` — a time picked from a list of slots, the way Flux UI does it.** `NyonCode\WireForms\Components\TimePicker` opens a scrollable list of times at a fixed interval (`00:00`, `00:30`, `01:00`, …); clicking one commits it and closes the panel. That is a different gesture from `DateTimePicker::asTime()`, which winds hour and minute steppers and stays open — and both remain available, because they suit different fields: a list is right when the times are *slots* (opening hours, appointments, schedules) and wrong when any minute of the day is valid. The interval is the **inherited `minutesStep()`** rather than a new `interval()` setter — one concept keeps one name — defaulted to 30 here because a list at the picker-wide default of one minute would be 1440 rows long, and floored at 1 because the view walks the day in these strides and a 0 would not terminate rather than render an empty list. `minDate()` / `maxDate()` read as times and **disable** the slots outside them so the range stays visible, and the panel opens on the current value or on the first slot the bounds allow, so a morning-to-evening field does not open at midnight. Everything on the value side is inherited and unchanged: the `H:i` / `H:i:s` state format, `withSeconds()`, `displayFormat()`, the native `<input type="time">` fallback, the mobile sheet, hydration/dehydration. It is an `instanceof DateTimePicker`, so the save pipeline and state hydrator see it unchanged. `mode()` is locked to `time` — `mode('date')`, and the inherited `asDate()` / `asMonth()` / `asDateTime()` aliases that route through it, throw the new `FormConfigurationException::fixedPickerMode()` — which is load-bearing rather than cosmetic here, since the view renders a slot list and nothing else, so a field that reached `date` mode would render a picker with no calendar in it. **The cost, stated plainly:** this is the one place the package now carries two implementations of "pick a time" — two views, two Alpine components, two sets of bounds logic — which is exactly the duplication a single shared owner exists to prevent, and it can drift. It was accepted deliberately; the native branch was extracted to a shared partial (`wire-forms::partials.date-time-native-input`) because that half would have drifted first. On a phone the panel is a bottom sheet like every other floating surface, which needed one addition to the shared vocabulary: **`MobileSheet::scrollArea()`** (new, reusable), the class pair for a scrolling region *inside* a sheet — full width, and a 60vh cap in place of its dropdown-sized one. The cap is deliberately raised rather than removed: `max-h-none` hands scrolling to the panel, which carries its own `max-h-[85vh]` + `overflow-y-auto`, and any list that reveals its current value by setting `scrollTop` then silently stops working, because the element it scrolls is no longer the one that scrolls. That is not hypothetical — the first implementation did exactly this, and the sheet opened at 00:00 with every selectable slot below the fold; the browser driver caught it and both the helper's tests and the driver now pin it. Browser-verified over CDP by `workbench/scripts/verify-time-picker.mjs` (12/12) against a new `/previews/field-time-picker` — 96 slots at a 15-minute interval, exactly the 37 inside 08:00–17:00 selectable, a disabled slot refusing to commit, a click committing and closing, the value marked active on reopen, the list opening scrolled past midnight — and by `verify-time-picker-sheet.mjs` (17/17) for the phone/desktop split: bottom-pinned full-width sheet with backdrop and grabber below the breakpoint, trigger-anchored panel with neither above it, the list widening and its cap growing on a phone while staying the scroll container, and a slot picked inside the sheet committing and closing. All seven pre-existing sheet drivers still pass. See `docs/forms/fields/time-picker.md`. **Not done:** `DatePicker` has no equivalent, and `datetime` mode's time half keeps its steppers.
- **An empty table can now offer the way out of being empty — `Table::emptyStateActions()`.** The empty state used to be a heading, a description and an icon: it could say "no posts yet" but never "write the first one", so the one thing a visitor wants at that moment lived somewhere else on the page. It now takes actions — `->emptyStateActions([Action::make('create')->label('Create post')->url(route('posts.create'))])` — rendered through the same canonical empty-state surface as the filter-empty reset, and accepting both `Action` and `HeaderAction`. The empty state is a **record-less** surface, so its actions run through the host methods header actions use (`executeHeaderAction` / `openHeaderActionModal`) rather than the row pipeline, which would carry an empty record key: `->form()`, `->requiresConfirmation()` and the whole modal stack work unchanged, and `findHeaderAction()` now searches both surfaces so a click resolves. Two consequences worth knowing: only a **static** `->url()` resolves without a record (a per-record `->url(fn ($record) => …)` closure is left unset and the action renders as a plain button), and an empty-state action should carry a **name of its own** — reusing a header action's name renders both when the table is empty, duplicating its `data-testid` and, if it carries a `keyboardShortcut()`, registering that window listener twice. They are deliberately **not** shown when a filter emptied the table: the records exist behind the filter, so that state keeps offering to clear it. Browser-verified over CDP by `workbench/scripts/verify-empty-state-actions.mjs` (13/13) against a new `/previews/table-empty-state`: the record-less button opens its modal form and closes again at desktop width, the card copy does the same at 390px, and the shortcut binding appears once across both layouts. See `docs/table/overview.md` § Empty State Actions.
- **A table can now say which of its records may have sub-rows at all — `Table::subRowsVisible()`.** `subRows()` was a table-wide switch, so in a table mixing record kinds every row got an expand chevron, including rows that can never have children; the only escape hatch, `subRowView()`, changes what the panel *renders*, not whether the chevron is there. `->subRowsVisible(fn (Model $record) => $record->isPiecework())` takes the decision per record (a plain `bool` works too): a rejected record loses the chevron, the child panel and its share of the eager load — but **keeps an empty expander cell**, because dropping the `<td>` would shift every other column on that row out of alignment with the header. Two placements are load-bearing rather than incidental: the short-circuit sits *ahead of* the detail-row branch in `getSubRows()`, or a hidden panel would still resolve to `[$record]` and render anyway, and it sits *inside* `eagerLoadSubRows()`, so a default-expanded table stops fetching children for parents that render none. Both layouts are in the document at every width, so the condition is asked two or three times per record per render: the result is **memoized for the request**, keyed by class+key, or by object identity for an unsaved record — a callback doing `$record->items()->exists()` would otherwise be that many queries, which is also why the docs push you toward a value already on the record. Note what this is **not**: it is not "has no children right now". A record that may have children but currently has none still expands, onto the `no_sub_rows` message — that case is `subRowsHideWhenEmpty()` below. New public API alongside it: `Table::hasSubRowsFor($record)`, the per-record counterpart to the structural, record-less `hasSubRows()` (which still decides whether the expander *column* exists at all). See `docs/table/sub-rows.md`.
- **…and which of them have nothing to expand right now — `Table::subRowsHideWhenEmpty()`.** The common case of the condition above — "this record has no children" — could already be written by hand, but written by hand it is a `COUNT` per row. The flag instead has the table's **own query** carry a constrained count of the sub-row relation, so the per-row check is an attribute read and a rendered page costs no extra query at all; a record the table never fetched (one handed straight to `hasSubRowsFor()`) falls back to a single `EXISTS` — not a `COUNT`, because nothing here needs the number — and a caller's own `withCount()`, the count a limited eager load ships alongside the children, or an already-loaded relation are all read instead of queried. The count is **constrained exactly as the panel is** (`subRowQuery()` plus any `Filter::subRows()`), so a parent whose children are all filtered out loses its expander rather than opening onto the empty-state message. The interactive per-child filter bar (`subRowsFilterable()`) is deliberately *not* folded in: those values change per parent as the user types, and the expander would appear and disappear under the cursor. The count is selected under a dedicated alias (`wire_sub_rows_count`) rather than the default `{relation}_count` — a rollup column may already hold that name under a different constraint (rollups honour the scoped filters but not `subRowQuery()`), and one alias selected twice makes which subquery wins a matter of ordering. Both conditions compose, and the cheap one runs first: a record `subRowsVisible()` has already rejected is never counted. Backed by a new `AggregateSubqueries::applySubRowPresence()` and a planner step in `TableQueryService`; covered by `SubRowsHideWhenEmptyTest`, which asserts the query *count* rather than only the visibility, since not costing a query per row is the whole point. See `docs/table/sub-rows.md` § Hiding Rows That Simply Have None.
- **One line in your layout now carries every wireStack Alpine controller — `@wireStackScripts`.** Delivery used to be strictly per-surface: each surface `@include`d its own asset partial, which is fine on a full page load and not fine in an app that navigates with `wire:navigate`. Livewire's **cached Back/Forward** path does not wait for newly injected `<head>` scripts before it initialises Alpine on the swapped-in page (`swapCurrentPageWithNewHtml` defaults its continuation to a no-op and the bfcache caller ignores the setter that would install a real one), so a bundle arriving *with* the new page can lose the race outright — no registration strategy closes that, only being in the document already does. Put `@wireStackScripts` once in the layout `<head>` and every installed package's controllers are there from the first paint; `@wireStackScripts('wire-table')` narrows it to one package. It is **additive**: apps that do not add it keep working, because each surface still emits its own bundle as a fallback, and the two dedupe. Backing it is a new canonical owner in the lowest layer, `NyonCode\WireCore\Foundation\Assets\` — `AssetManager` (container singleton; `register()`, `getScripts()`, `renderScripts()`, `get()`, `url()`), the `Js` value object (`make($id, $path)` plus `module()`, `defer()`, `navigateTrack()`, `navigateOnce()`, `loadedOnRequest()`), a `Contracts\Asset` interface and `AssetRegistrationException`. Each package registers its own bundles from its own provider's `bootedPackage()`, so **core never learns that `table`, `forms` or `sortable` exist**. `Js::make()` takes a *filesystem* path — that is where the `?id=<mtime>` cache-buster comes from — and resolves the URL from the `{package}.asset` route each package already serves, so assets stream straight out of `dist/`: no npm, no `vendor:publish`, no build step for a consumer. A path starting `http://`/`https://`/`//` is treated as remote and used verbatim. `@wireStackScripts` is the repository's first `Blade::directive`, and compiles to a one-line passthrough to the manager. See `docs/start/getting-started.md` § JavaScript Assets.
- **`wire-sortable` finally ships a real bundle, with SortableJS compiled in.** 400 lines of JavaScript and 145 of CSS lived inline in a Blade partial, and SortableJS itself was fetched from a CDN at runtime — which breaks an offline install and any strict Content Security Policy outright. The drag controller now builds to `packages/sortable/dist/wire-sortable.js` (`npm run build:sortable-assets`) with SortableJS bundled from npm, served by a new `wire-sortable.asset` route like every other package bundle; the published `partials/scripts.blade.php` is now a thin `@assets` wrapper holding the script tag and the `.wire-sortable-*` drag CSS (those classes stay inline: Tailwind's scanner never sees them, since JS applies them to elements JS creates).
- **A row `Action` renders without a record.** `Action::render()` and `Action::getUrl()` now take an optional record, matching the `RendersAsButton::toButtonRenderArray()` contract the class already implemented with a nullable one — which is what lets the same action object serve a record-less surface such as the empty state above. `->url()` now keeps a static string apart from a per-record closure, so the string resolves with or without a record while the closure stays null rather than being called with one; a purely additive change for every existing caller, which passes a record either way.

### Fixed
- **Every Alpine bundle registered its components only from `alpine:init` — an event that fires exactly once per document — so a bundle reaching a page late registered nothing at all.** This is the whole of `wireRecordSelection is not defined` after a `wire:navigate`, and of the same failure inside a lazily rendered table or an AJAX-loaded modal: the script arrives, it runs, it subscribes to an event that already fired, and `initTree` then evaluates `x-data="wireRecordSelection(…)"` against an empty registry. The visible symptom was worse than dead dropdowns — each mobile sheet backdrop is an `x-show="open"` over state that was never created, so *every one of them rendered* and the page came up as a full-screen grey scrim over a dead table. All six bundles (core dropdown, core chart, table records, table selection, forms image, sortable) now register **unconditionally and idempotently**, the idiom `tiptap-editor.js` already used and whose comment named the bug: register at script top level when `window.Alpine` exists, fall back to the `alpine:init` listener when it does not, and guard with a `registered` flag. That guard is load-bearing rather than defensive — the directive and a per-surface partial can both emit the same `src`, so the browser will execute the bundle twice. Late registration is legal by Alpine's own design (`Alpine.data()` is a plain assignment with no timing guard) and affects only trees initialised afterwards, which is exactly what a late-arriving surface needs.
- **`Table::lazy()` no longer force-ships the table's bundles with the placeholder render.** That existed only to dodge the `alpine:init` problem above, and it undercut the point of the feature: a lever meant to defer work pulled every bundle onto a page whose whole purpose was to defer them. Livewire awaits `payload.intercept` — which loads and runs the response's new `@assets` to completion — before `handleSuccess` morphs the markup in, so the factory exists before the deferred table is ever initialised. `lazy()` is now a lever for first-paint script weight as well as query and render cost.
- **The stacked-card layout had its own hand-rolled empty state, and it ignored most of what the table said about it.** A phone rendered a fixed inbox icon and the heading, dropping the custom `->emptyState()` icon and description entirely — and when a *filter* emptied the table, the cards showed the generic "no records" state with no way to clear the filter, while the desktop table two elements away showed the search icon, the filter wording and a reset button. It now renders through the same canonical `wire-core::partials.empty-state` surface as the desktop table, so the icon, description, the filter-empty reset and the new `emptyStateActions()` all reach a phone. Both layouts sit in the document at every width (CSS decides which is shown), so the card copy of an action drops its `keyboardShortcut()` — a rendered button binds that as a *window* listener, and two of them would answer one keypress twice; the same reason the mobile row actions clone (`getMobileEmptyStateActionsHtml()`).
- **`ChartWidget` never worked in a consuming app — its controller was delivered nowhere.** The widget pushed its Alpine controller into `@push('scripts')`: the only `@push` in the repository, and no package layout renders a matching `@stack('scripts')` (the sole consumer was a workbench preview, which is why it looked fine in development). In a real app the `<script>` was assembled and then dropped on the floor, so `x-data="wireChart(...)"` evaluated against an empty registry and every chart was a blank canvas next to a `wireChart is not defined`. The controller now ships as a package bundle, `wire-core-chart.js`, served by the existing `/wire-core/assets/{asset}.js` route and emitted through Livewire's `@assets` directive like every other controller in the project — so it also arrives when a chart renders inside a Livewire-loaded modal, where a DOM-morphed `<script>` would never execute. It registers unconditionally rather than only from `alpine:init` (that event fires exactly once per document, so a bundle arriving after a `wire:navigate` would register nothing), and it is fetched per surface rather than from the always-present core bundle, because a chart is an optional, heavy asset class — the body is lazy, the registrar never is. Chart.js itself remains the app's own dependency: without it the widget still logs one warning and leaves the canvas empty rather than throwing.

### Changed
- **`config('wire-sortable.sortablejs_cdn')` now defaults to `null`, and no longer affects reordering either way.** SortableJS is compiled into the package bundle, so the default is no CDN request at all — reordering works offline and under a strict CSP. The key is not removed and is not deprecated: an app that sets it still gets its `<script>` tag emitted, but the drag controller closes over the bundled import and never reads `window.Sortable`, so setting or clearing it cannot break (or fix) reordering. **Migration:** an application whose *own* JavaScript relied on that CDN script providing a global `window.Sortable` no longer gets one — this broke an in-repo browser driver, so it is a real consequence rather than a theoretical one. Either set the config key back to a CDN URL, or `npm install sortablejs` and assign `window.Sortable` in your own bundle. See `docs/start/upgrade.md` § JavaScript assets.


## [1.14.0]

### Added
- **The desktop gesture layer is opt-in, and switchable capability by capability — `Table::gestures()`.** Keyboard grid navigation, range selection and the drag sweep down the checkbox column are **off** until a table asks for them: each changes how the table answers a visitor who never meant to operate it (the rows enter the tab order, an active row is marked, a drag starts selecting, a `Shift`+click stops meaning a click), which is right for a back office and wrong for a public listing. A selectable table therefore starts as checkboxes and nothing more, and does not even mount the delegated Alpine controller. `->gestures()` is the call that promotes a table to an application; `->gestures(fn (TableGestures $g) => $g->keyboard()->dragSelect(false))` mixes the six capabilities (`keyboard`, `rangeSelection`, `dragSelect`, `contextMenu`, `shortcutHelp`, `fillHandle`); `->gestures(false)` leaves nothing at all — no bindings, no marker, and the delegated Alpine controllers not rendered. The rest stays as it was without asking: the checkboxes, the select-all controls, the bulk bar, the right-click menu and the fill handle (the last two already required an invitation of their own). `config('wire-table.defaults.gestures')` sets the project-wide default — `null`/absent keeps the shipped one, `true` turns the layer on for every table, `false` allows nothing, a map such as `['keyboard' => true, 'drag_select' => false]` mixes, and an unknown capability throws rather than doing nothing quietly. `NyonCode\WireTable\Support\TableGestures` owns the vocabulary (`defaults()` / `all()` / `none()`; `keyboard()` is three-state — `false` by default, `null` hands the decision to the table, `true` forces it). Every capability is a **permission, not a trigger**: allowing the sweep still needs `selectable()`, allowing the fill handle still needs `fillHandle()`. What the switch does *not* govern is an explicitly declared record action — a bound `onClick()` / `onDoubleClick()` is a statement about that table and keeps firing (the exception being `onKey()`, which needs a keyboard layer to listen with). It is off on the server too: no `role="grid"`, no roving `tabindex`, no context-menu panels in the markup, `fillTableCells()` refused, and the `?` legend drops the rows it no longer applies to, so it can never promise a key that answers nothing. See `docs/table/gestures.md`.
- **A table that asks for gestures becomes an ARIA grid with live keyboard selection.** `Table::usesGridSemantics()` is the single owner of the decision: once `gestures()` is on, record actions, `selectable()` and bulk actions all qualify. Rows of such tables render `role="row"` with a roving tabindex and become focusable; clicking a row marks it as the active row (default marker `bg-primary-100 dark:bg-primary-900/30`, override with `activeRowClass()`), the marked row suppresses its `hover:bg-*` tint while marked, and the arrow keys, `Space` (toggle selection), `Shift`+arrows (range) and `mod`+`A` (select page) work against the same selection state the checkboxes use. A row click only ever *marks* the row — it never toggles the checkbox. Opt back out per table with `gestures(fn ($g) => $g->keyboard(false))`, which removes the grid semantics while the mouse gestures stay, or with `gestures(false)` for the whole layer.
- **An action can hand out a copy that does not answer its keyboard shortcut — `HasKeyboardShortcut::withoutKeyboardShortcut()` (wire-core).** A rendered action button binds its `keyboardShortcut()` as a **window** listener, so the same action rendered on a second surface answers the same key twice over — and a surface that is present but not shown (the stacked mobile cards behind a desktop table) answers it invisibly, once per record. A surface that must not own the key now clones the action and strips it; the original, and the grid that fires it against the active row, are untouched.
- **Behaviour-only record actions now reach a phone — as ordinary buttons.** Every record trigger is a desktop one (a finger has no double-click, no right-click and no `Delete` key), so an action bound only to a gesture used to be unreachable once the table stacked into mobile cards. The card now renders it as a button, and only there — the desktop table is unchanged, which is what lets one table be an application on a desktop and a plain list on a phone from a single action declaration. Nothing doubles: an action already in `->actions()`, one merely referenced by name, and one promoted with `->alsoInRowActions()` all yield exactly one button, and the fallback buttons count towards `->collapseActionsOnMobile()`. The copy the card renders drops the action's `keyboardShortcut()` (new canonical `HasKeyboardShortcut::withoutKeyboardShortcut()`), because a rendered button binds its shortcut as a *window* listener and the cards are in the document at every width — without it, one `Delete` press ran the action once per card behind the desktop table. Opt out with `->recordActionButtonsOnMobile(false)`.
- **Modal shells can now be opened from JavaScript — `openOn:` on every canonical shell.** The modal, confirmation, and slide-over shells (both the Htmlable objects and the `<x-wire-modals::*>` tags via `open-on`) accept an optional window-event name: with no `wire:model` binding, `show` becomes plain Alpine state and dispatching the named event (`window.dispatchEvent(new CustomEvent('my-event'))`) opens the surface purely client-side — no Livewire roundtrip. Escape, the close/cancel buttons, and click-away still close it, and a Livewire update while it is open leaves it open and morphs its teleported body. `openOn` is ignored when `wire:model` is present, so an entangled modal keeps a single owner of `show`. This is the core seam for the upcoming keyboard-shortcut help.
- **A table can now describe its own keyboard gestures — `Table::shortcutLegend()`.** The legend is assembled from the table's own configuration and returned as data, not markup: localized sections (navigation, selection, actions, help) of `ShortcutHint` rows, each pairing equivalent keys with what they do. A plain data table returns an empty legend, `selectable()` adds the selection section, record actions contribute their Enter / Shift+Enter targets, the context menu, and every `onKey()` binding (a `Delete` binding also lists `⌫`, mirroring the client matcher's platform alias). Two new canonical owners back it: `NyonCode\WireCore\Foundation\Support\ShortcutLabelFormatter` formats a shortcut string for display and is now the single owner of that mapping — `HasKeyboardShortcut::getKeyboardShortcutLabel()` delegates to it, so an action label and a legend row always read the same, and arrow / paging keys finally render as glyphs (`Ctrl+↑`) instead of the old `Ctrl+ARROWUP`. `mod` resolves per platform at display time (`Ctrl+S` / `⌘S`) rather than being hard-coded to Ctrl. `NyonCode\WireCore\Foundation\ValueObjects\ShortcutHint` is the legend row itself, reusable by any surface that needs one (command palette, wizard, forms).
- **`?` opens the keyboard-shortcut help.** With a row focused, `?` shows what that particular table answers to — the legend above, rendered as a modal. It costs nothing until asked for: the grid controller dispatches a window event and the modal shell opens client-side, with no Livewire roundtrip. The key is matched on `event.key`, so it works on a layout where `?` is `Shift`+`,` (Czech) as well as on `Shift`+`/`; the same focus guard as every other grid key means a `?` typed into the search box or an inline-edit cell is left alone. Key labels render their Ctrl form server-side and swap to the Mac glyphs in the browser, where that is the platform. A table without grid semantics renders no help at all — which now includes every table that never called `gestures()`; `gestures(fn ($g) => $g->shortcutHelp(false))` drops the help while keeping the keyboard.
- **A grid table now describes itself to assistive technology, and announces what the selection does.** `role="grid"` used to be the whole story; the table now also carries `aria-rowcount` and `aria-multiselectable`, and every row an `aria-rowindex` counted through the **entire result set** rather than the page — so row 1 of page 2 is row 12, not row 1 again, and the column-filter row counts as the header row it is. Rows report `aria-selected`, bound rather than printed, so it keeps telling the truth across a Livewire morph instead of snapping back to the server's state. Selection changes are spoken through a polite live region that sits in the DOM from the first paint and starts empty: it announces "3 of 40 selected", "All 40 selected" when the selection escalates to everything matching, and "Selection cleared" on the way back down — the one message a region living inside the bulk bar could never deliver, since that bar is hidden at exactly that moment. New translation keys: `selection_announce_some`, `selection_announce_all`, `selection_announce_none`.
- **A date bound can now be written the way you would say it — `NyonCode\WireCore\Foundation\Support\DateBoundary` is the canonical owner.** Every surface with a min/max date (the picker, the date filter, a date column's header filter) accepts a `Carbon`/`DateTimeInterface` or any string PHP can read as a date — `'2026-07-10'`, `'10.07.2026'`, `'today'`, `'+1 week'` — and the shared owner reshapes it into the exact format that surface compares against (`Y-m-d`, `Y-m`, `H:i`, `Y-m-d\TH:i`), splitting the day half from the clock half for the consumers that need both. Two rules it encodes rather than leaving to each caller: a **day-granular upper bound covers the whole day**, so `->maxDate('2026-07-20')` on a `datetime` picker leaves 20 July selectable up to 23:59 instead of collapsing to its first second (a `date`-only widget drops the time anyway, and on a `time` widget midnight is a deliberate choice, so neither is stretched); and a bound that cannot be read at all now throws `InvalidDateBoundaryException` at the point it is declared, because the alternative is a calendar that looks right and behaves wrongly. `minDate()` / `maxDate()` on `DateTimePicker`, `DateFilter`, `Column::filterAsDate()` and `filterAsDateRange()` all widen to `string|DateTimeInterface|null` (plus `Closure` where they took one), which is a purely additive change.
- **The whole selection cell is now the checkbox's click target, and the active row is marked by more than a colour.** The 16×16 box was the only thing you could hit in a 64×59 cell, well under the 24×24 minimum; clicking anywhere in the cell now toggles the row, and the cell is registered as interactive so that click can never fall through into the row's record action. The active-row marker keeps its background tint but adds a stripe down the row's leading cell: the tint alone measures about 1.1:1 against a plain row — under the 3:1 non-text contrast floor, and no signal at all to a reader who cannot separate the two hues — while the stripe measures 4.3:1 against the tint and 4.8:1 against a plain row. It is drawn as an overlay, so nothing shifts when a row is marked. `activeRowClass()` still replaces the marker outright.

### Fixed
- **`Table::lazy()` left the loaded table dead under a stack of full-screen scrims.** A lazy table renders a placeholder and defers the real markup to a `loadTable()` roundtrip — but every Alpine bundle the table needs (`dropdown.js`, `selection.js`, `records.js`) was emitted from *inside* the deferred half, so the placeholder render shipped none of them. Each bundle registers its components from an `alpine:init` listener, and that event fires exactly once, when Alpine boots: a bundle first emitted by the deferred render arrives after it, so Livewire injected the script, the script ran, it subscribed to an event that would never fire again, and **nothing was ever registered**. The morphed-in markup then evaluated `x-data="wireDropdown(...)"` against an undefined factory — `ReferenceError: wireDropdown is not defined`, and the same for `isSelected` / `toggle` — killing every dropdown, the selection root and the record controller. The visible symptom was the worst part: each sheet backdrop is an `x-show="open"` over state that no longer existed, so instead of staying hidden **every one of them rendered**, and a lazy stacked-card table came up as a page-covering grey scrim with a dead table under it. The placeholder branch now emits the bundles itself — gated as the loaded table gates them (`selectable()`, the record controller), with the dropdown bundle unconditional because the toolbar alone is built from dropdowns — so they land before Alpine boots and the deferred markup initialises normally. Covered by `LazyTableAssetsTest` (checked to fail without the fix) and browser-verified over CDP at a 390px viewport: the collapsed `⋮` opens its menu, and the scrim count goes from 7 to 0.
- **`DateTimePicker::minDate()` / `maxDate()` only worked if you happened to write the bound in the widget's own format — otherwise it was dropped, or it disabled the entire calendar.** The bound was passed through raw, and both consumers compare it as a plain string. A native input ignores a `min` that does not match its type outright and says nothing: `<input type="datetime-local" min="2026-07-10">` is invalid, so `->native()` and `asMonth()` lost the constraint entirely. The custom calendar ran `dateStr < this.minDate` against a cell's `Y-m-d`, so `->minDate('today')` compared digits against letters and greyed out *every* day, `->minDate(fn () => now())` serialised to `2026-07-27T12:00:00Z` and disabled its own boundary day, and `'10.07.2026'` was nonsense in either direction. Only a bare `Y-m-d` string behaved, which is why it read as intermittent rather than broken. Bounds now go through `DateBoundary` (below) and are reshaped to the widget's own format before they reach either surface. Three further gaps closed with it: a `datetime` picker **never checked the clock at all**, so a bound of `'2026-07-10 08:30'` let you pick 00:00 on that day — the time half of a bound now binds on its own boundary day, pulling the clock back inside the range as the value is committed; the month arrows walked straight past the bounds and are now disabled at the edges; and an unset picker opened on today even when today was years outside the range, which reads as a calendar of nothing but greyed-out days — it now opens on the nearest month the bounds allow. `disabledDates()` had the identical string-comparison bug and is normalized the same way. Verified in a real browser by `workbench/scripts/verify-datepicker-bounds.mjs` (11/11) against a new `/previews/field-date-time-picker-bounds` preview: days outside the range refuse to be picked, both boundary days stay selectable, the clock clamps on each of them and moves freely between them, and the arrows stop at the edges.
- **The table's `DateFilter` handed the same unreadable bounds to its inline `<input type="date">`.** `->minDate()` / `->maxDate()` on a date filter (and `Column::filterAsDate()` / `filterAsDateRange()`, which are thin factories over it) were stored and rendered verbatim into the header filter's native input, where anything that is not `Y-m-d` — `Y-m` for month mode — is silently discarded by the browser. The docs' own `->maxDate(now()->format('Y-m-d'))` worked only because it pre-formatted by hand. The filter now normalizes through the same owner and its setters take a `DateTimeInterface` as well, so `->maxDate(now())` says what it means.
- **The image cropper was a dialog that behaved like part of the page.** The crop overlay covers the whole viewport but carried no `role="dialog"`, no `aria-modal`, and no focus management: opening it left the focus on `<body>`, and Tab reached the file picker *behind* the overlay before it reached the crop buttons. It is now announced as a modal dialog, takes the focus when it opens, keeps Tab inside, and hands the focus back when it closes — through the same shared implementation as the modal shells.
- **A modal left the keyboard unusable — during and after.** A modal shell never took the focus when it opened, so it stayed wherever it had been: on a grid table, the row behind the dialog. Tab then walked the page *behind* the modal instead of its buttons, which meant a dialog opened by a row click could not be operated from the keyboard at all; and when it closed, the focus was left on whatever the tabbing had reached — usually a checkbox — so the table's arrow keys, which only answer when a row itself has the focus, stayed dead until the user clicked a row again. All three shells (modal, confirmation, slide-over) now move the focus into the dialog on open, keep Tab and Shift+Tab cycling inside it, and hand the focus back to the element it came from on close, provided that element still exists. One shared implementation, not three.
- **Dragging a column header moved the checkbox column instead of the column's data.** The header move was mirrored onto the body by the index Sortable reported, which assumes a body row is the header row with different tags. It is not: a row leads with the teleport `<template>` carrying its context menu, and the drag handle, selection cell and actions column each sit on one side or the other — every one of them shifts the offset. The move therefore landed on whichever cell happened to occupy that position, parking the checkbox column between two data columns while the data itself never moved. On a table that persists column order the next render papered over it; where it does not persist (no authenticated user), the mangled layout was simply what the user was left with. The body now mirrors the header by column **name**, so fixed cells stay put, sub-rows and group headers are left alone, and the result no longer depends on how many non-column cells a table happens to have.
- **Shift-clicking a checkbox selected one row where Shift-clicking the row body selected the range.** The row controller set the range anchor on any click in the selection cell, including the Shift+click that was supposed to range *from* the previous anchor — so the anchor moved to the row being clicked and the range collapsed onto it. Worse, the modified click never reached the selection gesture at all, because the checkbox counts as an interactive element and the controller bailed out first: what looked like a range was really just a plain toggle. A modified click in the selection cell is now routed to the selection gesture exactly like one on the row body, and it no longer moves the anchor. Verified in a real browser: Shift+clicking a checkbox five rows down now selects five rows, as clicking the row body always did.
- **One click on the header checkbox in "select all matching" mode inverted the selection.** In `all` mode `selection.records` holds the *exclusions*, but the client `toggleAll()` ran its keys-mode arithmetic over that list anyway: it forced `mode` back to `keys` and kept exactly the rows the user had unticked — so "everything except Record 01" became "only Record 01" (or nothing), and bulk actions read that inverted set. The header checkbox now mirrors the server: a mixed page selects the page as an explicit set (`selectAllRecords`), a fully selected page clears the whole selection (`deselectPageRecords`), and exclusions never leak into keys mode.

### Breaking Changes
- **Four names moved with the registration seam, and none kept an alias.** `Core\Resources\Contracts\NavigationSource` → `Foundation\Registration\Contracts\RegistrySource` (and `navigableClasses()` → `registeredClasses()`); `WirePanels\Resources\Contracts\ProvidesResourcePages` → `WireCore\Foundation\Routing\Contracts\ProvidesPages`; `WirePanels\Resources\Contracts\ConfiguresResourceRoutes` → `WireCore\Foundation\Routing\Contracts\ConfiguresRoutes`; `WirePanels\Routing\RoutePage` → `WireCore\Foundation\Routing\RoutePage`. Consolidation over compatibility layers, per `CLAUDE.md`, and this line has not shipped — a shim for a rename nobody has depended on is cost without a reader. Two constructors changed and both are resolved from the container, so only code that built them by hand is affected: `Workspace` takes a `Catalog`, its navigation groups and a `ResolvesPageUrls`; `GlobalSearch` takes a `Catalog` instead of a `ResourceRegistry`. See `docs/start/upgrade.md` § Registration, routing and the menu.
- **A record action bound to a navigation key now throws instead of silently losing the gesture.** `->onKey()` on a key the table's grid navigation owns was silently dropped from the shortcut map — the action just never fired. It now throws a `TableConfigurationException` at configuration time, and the reserved list has grown from Enter/Space to everything the grid claims: `Enter`, `Space`, `ArrowUp`, `ArrowDown`, `Home`, `End`, `PageUp`, `PageDown`, `ContextMenu`, `F10` and `?`. If an app shipped `->onKey()` on one of these, it was already dead code — rebind it to a free key. `Backspace` is deliberately *not* reserved: it acts as a platform alias of `Delete` in the client matcher, and an explicit `->onKey('Backspace')` stays valid. A `keyboardShortcut()` stamped on the action itself (serving a toolbar or palette) is still only skipped, never fatal, when the action is reused as a record action.

### Changed
- **TipTap upgraded from v2 to v3 across the wire-forms rich editor.** Three v3 breaking changes reached the pre-bundled editor. First, **StarterKit v3 now bundles Link and Underline**, so registering them again from their standalone packages tripped v3's duplicate-extension warning; the standalone `Link`/`Underline` imports are gone and Link is configured through `StarterKit.configure({ link: { openOnClick, HTMLAttributes } })` (Underline is on by default). Second, **`setContent`'s second argument is now an options object, not a boolean** — the old `setContent(content, false)` no longer means "don't emit an update": a bare `false` is not an object, so it falls through to the v3 default `emitUpdate: true` and a server-driven fill echoes straight back into Livewire, re-entering ProseMirror mid-transaction — exactly the feedback loop the `$wire.$watch` guard exists to prevent. It is now `setContent(content, { emitUpdate: false })`. Third, **`@tiptap/extension-table` dropped its default export** (Table is a named export in v3 alongside `TableKit`), so the addon chunk's `import Table from …` resolved to `undefined` and the tables editor booted without ever registering the extension; switched to the named `import { Table }`. The ESM code-split dist is rebuilt (core entry + opt-in addon entry sharing one ProseMirror core chunk, unchanged in shape). Covered server-side by `TiptapAssetTest` (bundle delivery + shared-chunk reference, version-agnostic) and end-to-end in a real browser by `workbench/scripts/verify-tiptap-split.mjs` (11/11): the core editor boots via its module script with the addon chunk absent, `toggleBold`/`toggleUnderline`/`setHeading` prove StarterKit v3 registered the marks, the tables page loads the addon chunk and `insertTable()` renders a `<table>`, and a console-warning guard asserts no duplicate-extension registration.
- **`wire-core` no longer depends on `wire-forms` — the action/modal form coupling is now inverted through a core-owned seam.** The package graph is `wire-sortable → wire-table → wire-forms → wire-core`, and `InteractsWithActions` documents that "wire-core must not depend on wire-forms," yet six sites in core imported and even *constructed* wire-forms' concrete `Form` / `FormConfig` (`HasModal`, `ActionHalt`, the `HasForm` contract, both `FormSaving`/`FormSavedPayload` plugin hooks) and the core `actions.modal-host` view called a bridge method (`getActionModalFormInstance()`) that only wire-forms defines. In a split-published, standalone `nyoncode/wire-core` this is not academic: the payloads and contracts reference undefined classes, and opening any action modal on a plain `WithActions` host **fatally** calls the missing bridge method. Core now owns the seam: a narrow `ModalForm` interface (`extends Htmlable`; `statePath`/`livewire`/`fill`/`getInitialState`/`validate`), a `ModalFormFactory` resolved from the container via `ModalForms`, and a `FormConfigContract` for the hook payloads. wire-forms' `Form` implements `ModalForm` (no method-body changes), a `FormModalFormFactory` is bound in `WireFormsServiceProvider`, and `FormConfig` implements the contract. When wire-forms is absent the factory is unbound and `ModalForms::make()` degrades to `null` (the modal renders form-less) instead of fatally naming a class it does not ship; two new null form-instance seams on core `InteractsWithActions` (overridden by the bridge via `insteadof`) keep the core modal-host view honest. The public `HasModal::form()` / `ActionHalt::form()` API is unchanged in practice — `Form implements ModalForm`, so `->form(Form::make()->schema([...]))`, `->form([...])`, and closures all still type-check; only the internal type surface moved off the concrete `Form`. Field objects passed to `->form([...])` remain wire-forms types, so this is compile/load-level decoupling (a standalone core boots and references only its own dependencies), not a claim that core is value-level form-free. Covered by `ModalFormsTest` (factory resolution + graceful degradation when unbound), a form-free-host seam test in `InteractsWithActionsTest`, and the existing form-behaviour suites, which now build through the factory bound in the core `TestCase`.

## [1.13.2]

### Fixed
- **An `ActionGroup::lazyMenu()` item did nothing when clicked — a Delete never opened its confirmation modal, an edit never ran.** A lazy menu ships no server-rendered item markup; each item is built client-side from a serialized spec and invoked in JS as `$wire[method](...args)`. But the dropdown captured `$wire` into Alpine reactive state (`this._wire = this.$wire`), and assigning the Livewire proxy into reactive state wraps it in a `@vue/reactivity` proxy that corrupts its methods: `$wire[method]` reads back as `undefined` and `$wire.call` collapses to the native `Function.prototype.call`. So the click guard `typeof this._wire[item.method] === 'function'` was always false and the action silently no-op'd — while the eager path (a real `wire:click="method(...)"` evaluated server-side) worked, hiding the regression. It bit every resolution, not just mobile, and was invisible to server-side tests because the failure lived entirely in the teleported panel's JS. The dropdown now stores only the host component's `wire:id` (a plain string, safe in reactive state) and resolves the live component at click time via `Livewire.find(id).call(item.method, ...args)` — the same server-directed invocation the eager `wire:click` performs. Verified end-to-end in a real browser (`workbench/scripts/verify-lazy-menu.mjs`, 8/8) across mobile and desktop: a lazy Delete opens its modal, a lazy View/Edit fires its table action, and closing the modal leaves no lingering overlay. Requires rebuilding the core JS bundle (`npm run build:core-assets`).
- **A standalone single-date `DateFilter` never filtered anything.** `->filters([DateFilter::make('issued_at')])` (no `->range()`, no `->month()`) submits a scalar value, so it fell between the two routes in `TableQueryService`: the apply() route only picks up filters with a `->query()` callback, month mode, or an array (the range shape), while the planner route asks `toPlannerDefinitions()` — which `DateFilter` returns empty for *every* mode, because a date-truncated `whereDate` comparison cannot be expressed as a plain column/operator/value definition. The filter was therefore neither applied nor planned; the panel rendered, the indicator chip appeared, and every row survived. It hid because `bypassesPlanner()` was scoped to month mode only, and `DateFilterTest` asserted that scoping instead of exercising the single-date value through the real query pipeline. `DateFilter::bypassesPlanner()` now returns `true` in every mode — matching its own contract that all modes route through `apply()`, the same pattern `TernaryFilter` already follows — so single-date filters apply their `whereDate` constraint. Range and month were already applied (as an array and via month-mode bypass respectively) and are unchanged. Covered by a new single-date row in `FilterPipelineMatrixTest`, which drives each filter type through `TableQueryService` and asserts the surviving rows.
- **An action's `slideOverOnMobile()` / `fullScreenOnMobile()` was silently ignored on a confirmation action.** The mobile presentation flags were meant to be independent of the modal type — "a normal dialog on desktop, a bottom-sheet (or full-screen) on a phone" — and they worked for a form or infolist modal. But a confirmation action carries no form/infolist, and `doesRequireConfirmation()` returns true whenever the action has a modal but none of those (`slideOverOnMobile()` itself sets `hasModal`), so the blade routed it to the `Confirmation` render object — which had no `slideOverOnMobile` / `fullScreenOnMobile` / `breakpoint` at all. The flag was dropped: a `->requiresConfirmation()->slideOverOnMobile()` (or a bare `->slideOverOnMobile()`) action rendered a centered dialog on a phone, never a sheet. The asymmetry was that `slideOver()` *routes* (the blade tests it first, so it always reaches the slide-over shell) while `slideOverOnMobile()` was only ever a parameter of the `Modal` branch that a confirmation never enters. `Confirmation` (and its `ConfirmationStyle`) now accept the same three flags and **delegate the mobile-sheet variant to the canonical `ModalStyle` owner** instead of re-encoding it, so a confirmation honours `slideOverOnMobile()` / `fullScreenOnMobile()` / `mobileBreakpoint()` exactly like a form modal — the default centered dialog is byte-for-byte unchanged. Both action-modal render paths (the table partial and the core `WithActions` modal-host) pass the flags through. Covered by `ConfirmationStyleTest` (variant class delegation), `ConfirmationObjectTest` (the shell renders the sheet), and a confirmation-action row in the table's `ActionModalMobileVariantTest`.
- **The core `WithActions` modal-host dropped `mobileBreakpoint()` on its slide-over and plain-modal surfaces.** The same class of bug as the confirmation one: the table's action-modal partial passed `mobileBreakpoint` into every rendered surface, but the consumer-facing `wire-core::actions.modal-host` blade (the host an app includes in its own `WithActions` component) only passed it on the confirmation branch — the slide-over and `Modal` branches omitted it. A `->mobileBreakpoint('md')` on a slide-over or form action in a non-table host was therefore ignored and the sheet still switched at the default `sm`. Both branches now pass `breakpoint` through, matching the table path. Covered by a render row in `InteractsWithActionsTest` that drives the core modal-host and asserts the `md`-gated switch.
- **A `SlideOver` config object's `position('left')` was dropped when attached to an action.** `->modal(SlideOver::make()->position('left'))` translated the config into the action's modal state but never carried the panel edge, and neither action-modal blade passed a `position` to the rendered `SlideOver` — so an action slide-over always opened on the right regardless of the config. `HasModal` now stores the position (default `'right'`), `->modal()` maps it from `SlideOver::getPosition()`, `getModalConfig()` exposes it, and both blades pass it into the rendered panel. Covered by `HasModalTest` (config mapping) plus left-pinned render rows in `InteractsWithActionsTest` (core host) and `ActionModalMobileVariantTest` (table).

## [1.13.0]

### Added
- **Excel-style fill handle for editable tables.** `Table::fillHandle()` opts a table in; hovering or focusing a fillable cell parks a small handle just inside its bottom-right corner, and dragging it down writes that value over the rows below. Nothing is written and **no request is sent while dragging** — the drag only paints a preview. On release the whole range goes out as **one** request (`fillTableCells`). `Column::fillable(false)` excludes a column that is otherwise editable (a unique code, an invoice number); `Table::fillMaxRecords(int)` caps a single request (default 500). Mouse, touch and pen share one Pointer Events path, dragging past the viewport edge auto-scrolls, and Escape abandons the drag without writing. See `docs/table/columns/fill-handle.md`.
- **A fill is one request but not one `UPDATE`, and deliberately not all-or-nothing.** Every record still goes through the same path as a single inline edit — its own `canEdit()`, its own rules, its own optimistic-lock version — so one row losing its race (or being disabled for this user) is reported as a per-record failure while the rest land, and the client rolls back only the cells that were refused. A single `UPDATE … WHERE key IN (…)` was rejected as the implementation: it skips Eloquent events, casts and mutators, never touches `updated_at` (which is what the optimistic lock compares), and cannot express a column persisted through `editableUsing()`, a relation or a pivot. Records are resolved through the table's own query, so a key outside it is never written, and the endpoint refuses outright unless `fillHandle()` is on. Per-cell `CellUpdating`/`CellUpdated` fire exactly as for a single edit — there is no separate bulk event.
- **Known limit — the optimistic lock has one-second resolution.** A version is `updated_at` as a Unix timestamp, so two writes inside the same second are indistinguishable and a stale version is not caught there. It matters for a client that writes the same rows repeatedly: the fill controller therefore serialises its requests and reads each row's version at send time, rather than firing a second fill with the versions the page held before the first one answered. Left as-is rather than moving to sub-second stamps, which would change `RecordVersion` for every surface (including editable panels) and assumes a timestamp precision many schemas do not have. Covered by `FillHandleTest`.

- **"Select all matching" — a selection that can be larger than the page, or than memory.** Selection now has two shapes: an explicit key set (as before), or a mode meaning *everything the current filter matches*, in which `selection.records` holds the **exclusions** instead. Unticking one row out of 128 000 stores one entry, not 127 999, and no key list of the whole result set ever reaches the browser. The bulk bar always shows which shape is active and offers the way across ("3 selected. **Select all 1 284**" ⇄ "**Only this page**"). New on the component: `selectAllMatchingRecords()`, `selectsAllMatching()`, `selectOnlyPageRecords()`, `deselectPageRecords()`, `selectedRecordsQuery()`, `eachSelectedRecord()`, `getMatchingRecordsCount()`.
- **A filter or search change drops "all matching" back to an explicit selection.** "Everything" is defined by the filter that was on screen; narrowing it while that selection stands would silently redefine what the next bulk action touches — which is how a bulk delete reaches records nobody saw. Sorting and paging leave it alone, since neither changes the set.
- **Bulk actions are capped instead of dying.** An action callback takes a `Collection`, so `Table::bulkMaxRecords()` (default 1 000) bounds what one action may materialise; past it the action refuses with a notification naming the count and the cap. `eachSelectedRecord(callback, chunk: 500)` walks the selection through the query for actions that must handle any size, and `selectedRecordsQuery()` hands back the same selection as a builder. `bulkMaxRecords(null)` lifts the cap.
- **Active-filter chips scroll sideways on a phone instead of stacking into rows.** The chip row wrapped, pushing the table down by a line for every filter; below `sm` it is now a horizontal scroller that fades at the trailing edge, with the reset link pinned outside it so it never scrolls out of reach. It wraps again once there is width to wrap into.
- **Totals reach the card view.** The summary footer is a `<tfoot>` inside the table the stacked layout hides, so a phone showed no totals, no sub-row grand totals and no scope toggle — in an accounting table, the number the user opened it for. They now render below the cards as label/value rows sharing the right edge with each card's metric, with the same *All / This page / Selection* toggle. Nothing to configure: a column with `summarize*()` gets its total here as well.
- **The card view has a select-all, and sorting.** Both used to live only in the table header row — which the stacked layout hides — so on a phone selecting a page meant tapping every card, and sorting was impossible. A tri-state select-all strip now sits above the cards (the same `allSelected`/`someSelected` state the desktop header checkbox uses), and a sort control renders in the toolbar below the stacking breakpoint, naming the active sort on its trigger and opening as a bottom sheet. Neither is behind a gesture: what is not visible is not found.
- **The stacked mobile card reads as a record instead of a column dump.** It used to be the column order in disguise — first column as the title, every other column stamped into a two-column label/value grid, so reordering columns changed what the phone emphasised. Five named slots now carry the hierarchy (`title`, `subtitle`, `metric`, `meta`, and the detail grid for the rest), with the metric set right on the title line in tabular figures so a column of amounts can be compared down the edge. **No configuration is required**: `MobileCard` derives the slots (title = first column, metric = last right-aligned column — what `money()`/`numeric()` produce, meta = badge columns), so existing tables improve without a change. Override per column with `mobileTitle()` / `mobileSubtitle()` / `mobileMetric()` / `mobileMeta()` / `mobileDetail()`, or for the whole table with `Table::mobileCard(fn (MobileCardConfig $card) => …)`, which wins over both.
- **Sub-rows finally render on a phone with everything the desktop panel has.** The card used to flatten every child of every parent into one `<dl>` — three items across two columns arrived as six label/value pairs with nothing marking where one item ended. Children are now a list: name on the left, its figure on the same right edge as the card's own metric, supporting detail underneath. Per-parent subtotals, the "Show N more" affordance and per-child actions all work there for the first time. Child actions always collapse into a single `⋮` trigger regardless of `collapseActionsOnMobile()` — a child line is narrower than the card holding it, and two labelled buttons crush the item name to an ellipsis at any phone width. The collapsed toggle names the child count (`3 items`) when the number is already in memory and falls back to `Details` when it is not, since a collapsed row has no eager-loaded children and counting would cost one query per card; `->withCount('items')` on the base query lights it up for free.
- **Sub-row expansion is one control in the expander column header, not three buttons in the toolbar.** The header cell above the row chevrons now holds a master chevron that opens or closes every row; ⌥/Alt-clicking any row chevron does the same (the spreadsheet shortcut), and **Expand on every row** joins the column list in the view menu — which is the only bulk control a phone gets, since the stacked card layout has no header row to hang a chevron on. The `Expand all | Collapse all | Show all` toolbar (`partials/sub-rows-toolbar.blade.php`) is gone. The view menu now also opens for a table that has sub-rows but no toggleable columns, and its section heading is finally translated instead of a hardcoded Czech string.
- **Expansion state was two flags that fought each other; it is now a baseline plus exceptions.** `rows.flattenMode` and `subRowsDefaultExpanded()` both meant "everything is open" by different routes, so with flatten mode on, **Collapse all did nothing** — the template asked `isRowExpanded($key) || $flattenMode` and the second half won. State is now `rows.expandAll` (the baseline: `null` follows `subRowsDefaultExpanded()`, `true`/`false` is the user's own choice) with `rows.expanded` listing only the rows that differ from it. New: `toggleAllRowExpansion()`, `setSubRowsExpandAll(bool)`, `expandsSubRowsByDefault()`. `toggleFlattenMode()` and `flattenSubRows()`/`isFlattenSubRows()` remain as deprecated aliases, and the legacy `$flattenMode` property now points at `rows.expandAll`.
- **The expansion baseline is remembered per user.** Tables that opted into `rememberColumns()` now store it alongside the hidden-column set — one payload for the two "how I look at this table" settings. `loadColumnPreferences()`/`persistColumnPreferences()` are renamed `loadViewPreferences()`/`persistViewPreferences()`; `rememberColumns()` itself is unchanged.

### Fixed
- **A misspelled sub-row relation threw a cryptic `BadMethodCallException`.** `subRows('itemz')` surfaced as `Call to undefined method Invoice::itemz()`, which never mentioned `subRows()`. It now throws a `TableConfigurationException` naming the relation, the model and the likely cause; the check uses `Model::isRelation()`, so a relation registered via `resolveRelationUsing()` is still accepted.
- **A crafted request could sort the sub-rows of a table whose headers were not clickable.** `subRowsSortable(false, default: 'x')` configures a default sort without interactive headers, but `sortSubRows()` shared the whitelist guard `isSubRowColumnSortable()` — which must stay lenient toward the default column so the query can apply that default sort. A hand-posted `sortSubRows('x')` therefore rode that leniency and flipped the direction. `sortSubRows()` now additionally requires the table to be interactively sortable, while the query's own default sort is unaffected.
- **The interactive sub-row filter bar (`subRowsFilterable()`) filtered the parent table, or nothing at all.** Each control rendered through `Column::renderFilter()`, whose inline partials bind hardcoded to `tableState.columnFilters.<name>` — so a value typed under an expanded row was written to the *parent* table's column filters. When a sub-row column shared a name with a parent column it silently filtered the parents; otherwise it went to a key nothing read and did nothing, and the "✕ Reset" affordance never appeared. It survived because every server-side test set `rows.subRowFilters` by hand — exactly the state the broken control never produced. `renderFilter()` now takes a state path, the bar binds to `tableState.rows.subRowFilters.<name>`, filterable sub-row columns are seeded at mount (a select's `entangle` no-ops on an undefined path, the same gotcha the column filters already guard), and `resetSubRowFilters()` clears each slot instead of dropping the keys. Verified end-to-end in a browser (`workbench/scripts/verify-subrow-filter.mjs`): typing narrows the children 3→1, the parents stay put, and reset restores them. **Known gap left as-is:** the stacked mobile card has no sub-row filter bar (it never did); the fix is to the table-view bar, which is where the binding was wrong.
- **One `Event::listen('*', …)` anywhere in the app silently disabled the entire audit log.** `AuditEventSubscriber::subscribe()` guarded its own registration with `$events->hasListeners(AuditableEvent::class)` to stay idempotent for apps that kept a manual `Event::subscribe()`. But Laravel's `hasListeners()` also answers true for **wildcard** listeners matching the name (`hasWildcardListeners()` runs `Str::is($pattern, $eventName)` over every registered pattern) — so a single catch-all listener from Telescope's event watcher, Pulse, debugbar, or an app's own event log made the guard swallow the real registration. Nothing threw and nothing was logged: `HasAuditable` models fired `RecordCreated`/`RecordUpdated`/`RecordDeleted` into a void, `app(AuditLogger::class)->log()` still worked when called directly, and `Event::getListeners(AuditableEvent::class)` even *showed* listeners — the wildcard ones, which merge into that result — making the pipeline look wired while no row was ever written. Whether it bit depended on provider boot order, so the same code audited fine in one app and not in the next. The guard now inspects `getRawListeners()` for *this* subscriber's own `handleAuditableEvent` (as a class-string tuple, an object tuple, a `Class@method` string, or a subclass), which is what "already subscribed" actually means; wildcard and unrelated listeners no longer suppress it. Covered by `AuditPipelineTest` (a wildcard registered before the subscriber still audits, and still audits exactly once) and `AuditEventSubscriberTest`.
- **`AuditEntry::byUser()` was fatal for a UUID/ULID actor.** The scope type-hinted `int $userId` while the `user_id` column is a string and `AuditLogger::resolveUserId()` deliberately returns `int|string|null` for exactly that case — so the documented `AuditEntry::byUser($user->id)` threw a `TypeError` under `strict_types` on any app with non-integer user keys. Widened to `int|string`.
- **Switching the summary scope to "This page" was fatal on any paginated table.** `computeTableSummaries('page')` passed `getTableRecords()` straight to `Column::computeSummaries()`, which takes a `Collection` — but a paginated table hands back a paginator, so the toggle threw a `TypeError` on desktop and mobile alike. It survived unnoticed because summary coverage runs on unpaginated tables. The page scope is now unwrapped before it is summed. Found while giving the card view its own totals.
- **Selecting a page discarded the selection made on every other page.** `toggleAll()` and `selectAllRecords()` both *replaced* the set with the current page's keys, so selecting page one, paging, and selecting page two silently threw the first page away. Both now union, and `deselectPageRecords()` removes only the current page.
- **Labelled row actions crushed the card's identity to nothing.** On a stacked card the action buttons shared the title line; two labelled buttons take the width the title needs and `min-w-0` then collapses the record name and subtitle to zero — the card rendered as two buttons and no name. Labelled actions now render on their own row below the card; only a `collapseActionsOnMobile()` group — one icon wide — stays beside the title.
- **`setPage()` left the record memo pointing at the previous page.** Paging normally arrives as a fresh request where the memo is empty, but a programmatic `setPage()` within one request (select this page → page → select again) then read the old rows.
- **"Expand all" cost one query per open row and could show unfiltered children.** `expandAllRows()` resolved the page *before* writing the expansion state, so `eagerLoadSubRows()` had already run against the old (empty) expanded set and the record cache was consumed — every open parent then fell back to its own query. Worse, when the caller's own query eager-loaded the relation (`Invoice::with('items')`), `getSubRows()` took the in-memory fast path over a set that no `Filter::subRows()` scoping had ever touched, so a filtered table listed children the filter excluded. Expand/collapse-all now move the baseline and read no records at all, which also makes them O(1) and effective on pages the user has not visited — the old version only ever expanded the current page.
- **A `TernaryFilter` with a `->query()` callback returned the same rows for "Yes" and "No".** The callback was handed the raw select state, and the select submits the option *keys* `'true'` / `'false'` — both non-empty strings, so the natural `$value ? $q->whereNotNull(…) : $q->whereNull(…)` took the true branch either way. It failed silently: the table rendered, the indicator chip appeared, only the rows were wrong (and inverted for one of the two options). The value is now normalized to a real `bool` by `TernaryFilter::normalizeValue()` before the callback runs — as is `'1'`/`'0'`, `1`/`0` and a real bool arriving from a URL or a `->default()`. Anything else means "All": the filter is inactive and the callback is not called at all. `normalizeValue()` is a new hook on the base `Filter` (identity by default) for any filter whose UI state is a transport stand-in for another type.
- **The filter-panel path never reached `Filter::apply()`.** `TableQueryService` collected `getQueryCallback()` and invoked the closure itself, so any normalization or guard living in a filter's `apply()` was bypassed for panel filters — which is why the ternary bug hit the panel while the column header path (`Column::applyFilter()` → `apply()`) shared the same code. Custom callbacks now route through the filter's own `apply()`, which is the single owner of value normalization and callback invocation.
- **`TernaryFilter::getFormFields()` declared different option keys than the filter renders.** It offered `'1'`/`'0'` while `getOptions()` (and the rendered ternary view) uses `'true'`/`'false'`, so the two surfaces disagreed about what "false" looks like — and it is where the docs' incorrect `$value === '1'` recipe came from. Both now use `getOptions()`.
- **A table with `cacheQuery()` froze: changing the page size did nothing until you happened to change page.** `executeWithCache()` used the caller-supplied `cacheQuery($ttl, $key)` verbatim and appended only the page number, so a custom key carried none of the state that shapes the slice it caches — the per-page select, the sort, the search term and the filters all wrote to the state container and then read back the entry cached under the same key, for the whole TTL. Changing page finally shifted the key and the new page size appeared, which is exactly what made it look like a UI lag rather than a stale read. Cache keys are now built by one canonical owner, `Services\TableQueryCacheKey`: a **namespace** (the query's SQL and bindings, or the custom key, or an overridden `generateQueryCacheKey()`) plus a **state fingerprint** covering search, filters, column filters, sort, per-page and page — the fingerprint is appended to every namespace, so a custom key scopes entries without being able to collapse two views into one. The fingerprint normalises key order and numeric strings, so the `"25"` the select posts and the `25` the mount set share one entry instead of doubling the cache.
- **An out-of-range page rendered as an empty table instead of re-anchoring.** The clamp existed but ran only from `afterActionExecuted()`, so it caught a delete through a row action and nothing else: a shared or bookmarked `?page=5`, a filter that shrank the result set, or rows removed by another user between two polls all left the user parked on a page past the end with "no records" and no indication why. The rule now lives in `getTableRecords()` — every fetch that produces a `LengthAwarePaginator` past its last page re-anchors to the last populated page and re-queries once — so it holds for every route into that state. `clampPageToBounds()` stays as the explicit post-mutation hook. Simple and cursor pagination have no total to clamp against and are deliberately untouched.
- **A `wire:poll` tick could swallow the render a per-page/sort/filter change needed.** Livewire pools commits fired in the same tick, so `refreshTable()` could share a request with the user's change; `pollChangeDetection()` then compared checksums, found the *data* unchanged, and `skipRender()`ed away the render that change was made for — leaving it invisible until the next roundtrip. The poll now never skips a render in a request that also wrote result-shaping state.
- **The per-page select could display a page size the table was not using.** `perPageOptions()` returned the configured options untouched, so `->perPage(3)` against the default `[10, 25, 50, 100]` rendered a control claiming "10" above three rows — and picking "10" fired no change event, because the control already claimed to be on it. `getPerPageOptions()` now always offers the configured `perPage()`, and the option matching the live state is marked `selected` server-side rather than relying on the first paint landing on the right one.

### Changed
- **Behavioral fix: a `TernaryFilter` `->query()` callback now receives a `bool` instead of the raw select state.** Code that compares against a string (`$value === '1'`, `$value === 'true'`) stops matching and must branch on the bool — `$value === '1'` was never correct anyway, since the select submits `'true'`/`'false'`, so such a callback is already returning the wrong rows today. A callback that coerced defensively (`filter_var($value, FILTER_VALIDATE_BOOLEAN)`) keeps working unchanged; the coercion is simply redundant now. Every `->query()` callback also receives the raw submitted state as an optional third argument, for the rare case that needs the transport form.
- **`cacheQuery()` entries written before this release are orphaned by the new key format.** Nothing to do — the first load of each cached table after deploying is a cold read, then the cache warms as before. A `Cache::forget($yourCustomKey)` never busted a table's entries anyway (the old key already appended a `:page:` suffix) and still does not; clear the store or wait out the TTL.

### Security
- **The per-page value from the client was written to state unvalidated.** `tableState.pagination.perPage` is bound with `wire:model.live`, and nothing checked the incoming value — a crafted Livewire payload could ask for `perPage: 500000` and get the whole table read into one page. It is now coerced to an int and checked against the offered options (the URL-seeding path already did this), falling back to the configured `perPage()` otherwise. The same normalisation removes the int/string drift that previously reached the cache key and the query-string `except` comparison.

## [1.12.1]

### Security
- **Stored XSS in `ButtonColumn`'s `wire:click` attribute.** `getWireClick()` hand-builds the whole `wire:click` attribute and the cell view emits it raw (`{!! !!}`); the record-derived confirmation text was protected only with `addslashes()`, which is JS-string escaping, not HTML-attribute escaping. A record name (or a string primary key) containing `">` broke out of the attribute into element context and executed in the viewer's session. Every interpolated value is now escaped for the HTML attribute (`e()`) on top of the JS-string `addslashes()`, and the record key / column / action identifiers are escaped too. Covered by a `ColumnPartialRenderTest` regression that feeds a breakout payload through the cell.
- **`WithTable::importTable()` ran without checking the import action's authorization.** It is a public Livewire endpoint, so a client could invoke it directly — bypassing an `->authorize()` / `->hidden()` guard on the `ImportAction` and feeding an arbitrary server-readable path to the CSV importer. It now resolves the `ImportAction` and refuses (an empty `ImportResult`) when its `canExecute()` denies.

### Fixed
- **Record-aware `visible()` / `hidden()` / `disabled()` closures crashed an action rendered as a direct row button.** `button.blade.php` checked `isHidden()` without the row record, and `visible()` wrapped the closure in a variadic that masked its arity, so a `->visible(fn ($record) => …)` action fataled with `ArgumentCountError` whenever it was resolved without a record. `isHidden()`/`isDisabled()` now route through the same reflection guard as the dynamic label/color resolvers (degrading to the static default instead of erroring), `visible()` tracks inversion separately so the closure's arity survives, and the button view passes the row record. `ActionGroup` was unaffected (its dropdown always passed the record).
- **`Filter::visible(Closure)` silently discarded the condition.** `visible()` delegated to `hidden(! $visible)`; for a `Closure`, `! $closure` coerces the object to `false`, so the visibility condition was dropped and the filter always showed. `visible(Closure)` now stores the closure and inverts on read, a literal `hidden(bool)` clears any stale closure (last call wins), and `isHidden()` arity-guards a record-required closure.
- **`array`/`json`-cast columns were double-JSON-encoded on save.** The dehydrator pre-encoded the array to a JSON string before `Model::setAttribute()`, whose cast then encoded it again — persisting a double-encoded column that read back as a string (`KeyValue`, `CheckboxList`, `Tags`, multiple `FileUpload`, any array-cast field). The `array`/`json` arms now pass the value through and let the Eloquent cast encode it once, mirroring the `datetime` arm.
- **Editable panels bypassed the optimistic lock on a custom `updated_at` column.** `EditableEntry::getRecordVersion()` read the literal `updated_at` attribute, so a model naming its timestamp column differently (`const UPDATED_AT`) returned the `'0'` sentinel and was left unguarded on the load→first-edit window; it now delegates to the canonical `RecordVersion` owner, which resolves the column via `getUpdatedAtColumn()`.
- **`after()` callbacks ran when the action halted.** `AfterCallbacksStage` fired the `after()` hooks unconditionally, so an action that returned `$halt()` (e.g. to raise a confirmation modal) ran its side effects before the user confirmed and again when the action re-ran on confirm. The stage now short-circuits on a halted result, matching the before-hook behaviour; an `after()` hook that itself initiates a halt is unaffected.
- **`Radio` per-option colors/icons were misaligned for int-backed enums.** `getColors()`/`getIcons()` merged the enum-derived map with `array_merge`, which renumbers integer keys from 0, so an int-backed `HasColor`/`HasIcon` enum's map keys no longer matched the option values — every option rendered the wrong color/icon. It now uses `array_replace`, preserving the int keys while explicit `->colors()`/`->icons()` still win.
- **Summaries threw an ambiguous-column error over a relation-joined query.** Query-scope summaries wrapped the column unqualified; sorting by a relation column adds a `LEFT JOIN`, and a bare column present on both tables (`id`, `amount`) made the `SUM`/`COUNT` ambiguous — taking down the whole table render, not just the footer. Plain columns are now qualified to the base table in both `SummaryBatch` and `SummaryCalculator`; rollup columns aggregate a subquery alias over a derived table and stay unqualified.
- **CSV and Excel exports threw an ambiguous-`id` error over a relation-joined query.** The exporters iterate with `chunkById()`, whose default cursor is the unqualified `id`; a relation-sorted export query carries a `LEFT JOIN` where `id` is ambiguous. Both exporters now pass the qualified key to `chunkById()` (PDF was unaffected — it uses `->get()`).
- **`groupBy` on a `date`/object-cast column split every row into its own group.** Boundary detection and subtotal partitioning compared the raw group value with strict `===`; a date-cast column returns a fresh `Carbon` per record, so equal dates were distinct objects. A new `HasGrouping::getGroupComparisonKey()` normalises the value to a stable scalar (enum scalar, formatted date, scalar as-is) for both the boundary check and the partition matching, while the raw value still drives the header label.
- **Form save pipeline — four defects around relationship-shaped fields.** `MorphToSelect` fataled every save (its own name is a morph relation, not a column) and its `{name}_type`/`{name}_id` sub-fields carried no validation rule and were dropped — the phantom key is now replaced with the two real columns read from raw state. An unruled repeater **child** field was silently dropped by `validate()` (only ruled children got a wildcard rule, unlike top-level fields which fall back to `['nullable']`) — children now get the same fallback. A repeater child `DehydratesState` field (`FileUpload`, `DateTimePicker`) never dehydrated (`dehydrateFields()` matched only top-level keys) so a nested file was never stored and a nested date kept its raw value — they are now dehydrated per item. A relationship-bound `Tags` field fataled the same way `MorphToSelect` did and is stripped from the parent write.
- **A relationship repeater recreated every child on update.** The child's primary key is not a schema field, so `validate()` stripped it before the data reached `RelationshipSaveHandler`, which then matched no existing row and deleted-and-recreated every child — losing its identity and any column not in the form. The key is now restored from raw state before the relationship cascade.
- **Default searchable columns were dropped when any column used a custom search callback.** `TableQueryService` nulled the search term for the planner whenever a `->searchUsing(...)` column existed, so every plain `->searchable()` column was excluded and only the custom callbacks ran. The custom callbacks are now threaded into `ApplySearch` and OR-combined with the default-column clauses in the same search group.
- **A standalone `TextFilter` did an exact match instead of its operator.** `buildPlannerFilters()` built a generic `=`/`in` definition for every planner filter, ignoring the filter's own `toPlannerDefinitions()` — so `->filters([TextFilter::make('name')])` planned `name = 'term'` instead of `name LIKE %term%`. The standalone path now delegates to `toPlannerDefinitions()` like the column-header path already did.
- **A recordless wizard rendered an empty first step.** `ModalStep::getSchema()`/`getValidation()` evaluated their closure only when `$context` was truthy; a header-action wizard seeds its first step from an empty data bag, and `&& $context` treated `[]` as falsy, so the closure was skipped and the first step rendered no fields. They now evaluate for any non-null context (including `[]`); a literal `null` (the wizard chrome enumerating steps) still falls back to the base schema.
- **A wizard's last step never ran its `afterValidation()` hook.** The final step is never stepped off of, and the submit path re-validated every step with `runAfterValidation: false` to avoid double-firing — so a final-step async/uniqueness gate was bypassed. It now runs `afterValidation` for the last step on submit while still skipping the earlier steps.

### Added
- **Seam and whole-system test coverage for the recurring bug classes.** The fixes above were seams (view↔model, `validate()`↔persist, planner↔custom-callback) or one variant of a polymorphic input, which single-component unit tests kept missing. New pipeline / equivalence-class matrices exercise a whole surface at once — the cast round-trip (every cast type through the full save → DB read-back), the filter pipeline (every filter type, ternary three-state, empty-value no-op, filter over a JOIN), the summary aggregate types over a JOIN, and the wizard step-context matrix. On top of them, whole-system end-to-end tests drive the full stack through the real Livewire lifecycle: a rendered table (columns, relation, grouping, summary, row action) with search/filter/sort, the form hydrate→edit→persist→remount→re-hydrate loop, a reorderable table, inline cell edits with optimistic-lock conflict, and `exportTable()` reflecting the component's active filter/search. The Integration `TestCase` now boots the table and sortable providers too, so these run against the whole stack — and on the MySQL/PostgreSQL matrix, not just SQLite.

## [1.12.0]

### Added
- **Relation columns resolve by mechanism instead of forcing one JOIN for everything.** Dot-notation relation columns (`TextColumn::make('company.name')`) now always eager-load the displayed relation with `with()` — every relation type, including nested chains like `company.country.name` — so a shown relation value never triggers an N+1 and never depends on a join, while **sorting** a singular relation (`belongsTo`/`hasOne`/`hasOneThrough`) still uses a real `LEFT JOIN` and aggregate filters compile to a `whereHas` count rather than a fragile `HAVING`. Benchmarked against the previous join-everything path (`RelationSortBenchmarkTest`) and documented in the `wire-table` guideline.
- **Render engine: cells and view components render Htmlable-first with per-request memoisation.** A canonical `Foundation\Concerns\HasViewRenderCache` caches a component's rendered HTML per request, record-invariant primitive markup (spinner, success check) is owned once by `Foundation\View\Primitives` (singleton, string-memoised), the floating-dropdown asset URL is owned by `Foundation\View\FloatingAssets`, and icons render through a plain `icon()` helper (`{!! icon(...) !!}`) instead of a `<x-wire::icon>` component per cell — cutting the per-row view-render count on wide tables. Enforced by a render-count fuse (`TableRenderCountTest`, `TablePrimitiveRenderTest`) and codified in `AI_CODING_STANDARD.md#Rendering`.
- **Modals render as Htmlable objects (Rule 5).** Confirmation, modal, and slide-over surfaces are constructed as first-class Htmlable value objects with a shared style value object, so a host embeds `{{ $modal }}` rather than a `<x-wire-modals::*>` tag — one canonical render path across the framework, covered by object/style/render tests.
- **`Table::collapseActionsOnMobile()` — the mobile stacked card folds its row actions into one dropdown once a row has enough of them.** `stackedOnMobile()` renders each row as a card and laid every row action out inline in the card header, which crowds the header as soon as a row carries three or four buttons. Opting in collapses them into a single "⋮" trigger — but only from a **threshold** of actions (default **3**), so a one- or two-action row keeps its buttons inline where the extra tap of a dropdown would just be friction: `->stackedOnMobile()->collapseActionsOnMobile()`, or `->collapseActionsOnMobile(threshold: 2)` to fold sooner (the threshold is clamped to at least 1, i.e. "always collapse"). It reuses the canonical `ActionGroup` rather than inventing a second dropdown: a new `Table::getMobileActionGroup()` wraps the row actions in one group, flattening any nested `ActionGroup`s and dropping dividers so everything lands under a single trigger, and inheriting the table's `sheetOnMobile()` / `mobileBreakpoint()` so the menu presents as a bottom sheet on small screens by default. The threshold counts the same flattened, divider-free set the dropdown would actually contain (`shouldCollapseActionsOnMobile()`), and because `ActionGroup` already collapses to a lone inline button when only one action is visible, a row whose per-record guards hide all but one action still shows that action directly rather than a one-item menu. **Desktop is untouched** — the full table keeps its inline action buttons; only the stacked cards collapse. Covered by unit tests (threshold on/off, custom + clamped threshold, flattened non-divider counting, disabled-outright) and a `CollapseMobileActionsTest` feature test rendering the card end to end, and **browser-verified** at a 390px mobile viewport via the new `workbench/scripts/verify-collapse-mobile-actions.mjs` CDP driver (7/7): four cards each show one group trigger with no inline action buttons, and opening it reveals a bottom-sheet menu with all three actions. Documented in [`docs/table/advanced.md`](docs/table/advanced.md) / [`docs/table/overview.md`](docs/table/overview.md) (EN + CS).

### Changed
- **`describe-component-api` (wire-boost) returns a purpose for every fluent method, not a bare signature.** The MCP tool reflects a component type's public builder API and reads each method's one-line docblock as its `summary`, but most fluent setters carried no docblock — so an agent asking about a column or field got `color(string $color)` with no hint of *what* it does or which vocabulary it takes, the part it actually has to guess. Every public **fluent (chainable) setter** across the built-in `TypeCatalog` — 767 methods spanning core (schema layouts, widgets, infolist/panel entries, actions, `HasModal`), forms (all 24 field/display components), and table (columns + filters) — now carries a one-line `/** … */` summary, documented once at the declaring trait/base so every subtype inherits it (documenting `HasLabel::label()` covers every column, field, and entry at once). The summaries are surfaced live through reflection, so nothing in the shipped guidelines/skills or the docs corpus changed. This is codified as a contributor convention in [`AI_CODING_STANDARD.md#Fluent API`](AI_CODING_STANDARD.md) and enforced by a new `FluentApiDocumentationTest` guard that walks the catalog through the same `ComponentReflector` the tool uses and fails — naming the exact `Class::method` — if any chainable setter is added later without a summary (negative-control checked: removing one summary fails the guard).
- **Row actions render through one canonical `wire-core` owner — `core` no longer reaches up into `wire-table`.** `Action` and `ActionGroup` live in `wire-core`, yet their render path pointed straight at `wire-table` views (`Action::render()` → `wire-table::tables.actions.action`, `renderForDropdown()` → `…dropdown-item`, `ActionGroup::render()` → `…action-group`) and, worse, `Action::getRenderData()` hardcoded the table's own Livewire method names (`executeTableAction` / `openActionModal`) into the shared class — an upside-down dependency against the `wire-table → wire-forms → wire-core` graph that left any other host (a standalone `WithActions` form) rendering table-shaped markup it could not wire. The click contract is now injected, not assumed: a new **`Actions\Contracts\ResolvesActionClick`** maps an action + record to the bare `wire:click` expression, with **`MountActionClickResolver`** (core default → `mountAction($name)`) and **`TableActionClickResolver`** (the single place that still knows `executeTableAction` / `openActionModal`) as the two implementations, threaded through `render()` / `renderForDropdown()` / `ActionGroup::render()` / `getDropdownItemsHtml()` as an optional argument (absent → the mount default, so standalone hosts are unchanged). `core` now imports nothing from `table`.

- **The two parallel action-button renderers collapsed into one.** A row action was rendered by `wire-table`'s `action.blade.php` + its own `button-content` partial, while a standalone action went through `wire-core`'s `button.blade.php` + a near-identical `button-content` (the two differed only by defensive `?? ''`), and the core view branched on `method_exists()` — the anti-pattern the coding standard calls out. A new **`Actions\Contracts\RendersAsButton`** (`toButtonRenderArray(?Model, ?ResolvesActionClick)`) lets the view consume a resolved array instead of probing the object, and the four duplicated `wire-table` views (`action`, `dropdown-item`, `action-group`, `partials/button-content`) are deleted in favour of the single core owner. The hand-rolled `<svg>` spinner from the old table view now routes through the canonical `Foundation\View\Primitives::spinner()` (resolved once per request, wrapped in a per-record `wire:loading` span so the string stays cacheable), and the button base-class string — previously written out in three places — is now one `BaseAction::BUTTON_BASE_CLASSES` constant consumed by both the per-record assembly and the record-less fallback.

- **Record-invariant button fragments are memoised across rows.** `toButtonRenderArray()` resolves the button classes and icon SVG once per action and reuses them for every row, recomputing per record only when `color` / `size` / `icon` is a per-record closure — so a table of static-styled actions stops rebuilding identical class strings and re-rendering the same icon on every row. The render-count fuse (`TableRenderCountTest`, `TablePrimitiveRenderTest`, including its row-action spinner path) stays green, confirming the unification adds no per-row view render.

- **Row actions wrap instead of overflowing on a narrow viewport.** The actions cell laid its buttons out in a `flex` with no wrapping, so a row with several actions overflowed on a constrained screen; the desktop and mobile-card action containers now `flex-wrap`, a CSS-only change that defers and duplicates no markup (the opt-in `ActionGroup::lazyMenu()` / `Table::collapseActionsOnMobile()` remain the separate levers for actually restructuring the menu).

  A behaviour note for anyone asserting on raw markup: because the unified view echoes the whole `wire:click` expression through `{{ }}`, its quotes now render as `&#039;` entities (the old table view left them literal). This is functionally identical — the browser decodes the attribute before Livewire reads it — and safer than a raw echo for string record keys. Verified end to end in a real browser via CDP: the escaped `wire:click` actually fires Livewire for both a row button and a context-menu dropdown item, the group dropdown opens, and a narrow viewport does not overflow. Full core / table / forms / sortable / Integration suites green; Pint and PHPStan clean; new `ActionClickResolverTest` (core: resolver default, host-supplied click, `RendersAsButton` contract, memoised-vs-closure fragments, record-less render) and `TableActionClickResolverTest` (table: `executeTableAction` / `openActionModal` routing, rendered `wire:click`, group threading).

### Security
- **Inline cell edits and editable-panel writes now fail closed.** `WithTable::updateTableCell()` and `WithEditablePanel` delegated to a hand-rolled permission check that let the write through when no user was resolvable; both now delegate to the canonical fail-closed `HasAuthorization::isAuthorized()` (Gate/policy-backed), so an unauthorized or unauthenticated caller is denied.
- **`belongsTo` relation columns with a non-`id` owner key join on the correct column.** `RelationMetadata` never read `getOwnerKeyName()`, so a custom owner key fell back to `.id` and the planner joined on the wrong column (wrong rows / none); the owner key is now resolved correctly.
- **`BadgeColumn` escapes its value by default.** The badge view emitted the cell state with `{!! !!}`, a stored-XSS sink for any user-controlled column; it now escapes like `TextColumn` and only renders raw markup through the explicit `->html()` opt-in.
- **Sortable reorder writes are scoped to the table's base query.** `WithSortable::reorderRows()` wrote through a model-global query keyed only on the client-supplied primary key, an IDOR that let a caller reorder rows outside the visible/tenant scope; writes now go through a clone of the table's base query, plus a `canReorder()` gate.
- **Repeater relation rows save through the model, not a query-builder `update()`.** The relationship save handler bypassed casts, mutators, and model events on edit; it now fetches and `fill()`/`save()`s so casts and events apply.
- **`wire-config` MCP tool no longer exposes arbitrary application config.** A free-form key read *any* config path (`app.key`, DB passwords, service secrets) into the model context; it is now restricted to the wireStack namespaces. A `wire-core` boost guideline also wrapped a live component tag in `@verbatim` so the compiled guideline no longer renders it.
- **MarkdownEditor preview no longer executes injected markup (DOM-XSS).** The preview escaped only `<`, `>` and `&`, so a markdown link could break out of the `href` attribute (an unescaped `"`) or use a `javascript:` scheme — stored-XSS-capable when one user's markdown is previewed by another. Quotes are now escaped and link URLs are scheme-validated (only `http`/`https`/`mailto`/`#`/relative), with `rel="noopener noreferrer"`.
- **CSV and Excel exports neutralise spreadsheet formula injection.** Cell values were written raw, so a value such as `=HYPERLINK(...)` or `=cmd|'/c ...'!A1` was evaluated as a formula when the file opened (and OpenSpout turned a leading `=` into a live formula cell in `.xlsx`). Values a spreadsheet would evaluate — leading `=`, `@`, tab/CR, or a non-numeric leading `+`/`-` — are now prefixed with a single quote; genuine numbers (including negatives) are left intact. The guard is shared via `ResolvesExportValue`.
- **Audit entries keep a non-integer (UUID/ULID) actor.** `resolveUserId()` was typed `?int`, so a string user key was dropped (a caught `TypeError` under `strict_types`) or coerced to a wrong integer; it now returns `int|string|null`, and the `audit_logs` `user_id`/`auditable_id` columns are strings. `user_id` is no longer a `nullOnDelete` foreign key, so an audit entry retains who acted even after that user is deleted.

### Fixed
- **A per-record closure icon on a column no longer throws.** `TextColumn::make(...)->icon(fn ($record) => ...)` passed the raw `Closure` to `renderIcon(string)` → `TypeError`; the icon is now resolved with the record (and a closure icon opts out of the shared cell skeleton, since it is not record-invariant).
- **`FormatsState::since()` works on its own.** The `diffForHumans()` branch was gated behind `date()`/`dateTime()` also being set, so `->since()` alone was a silent no-op and returned the raw value; it now formats standalone.
- **Action button labels are no longer double-encoded.** The label was `e()`-escaped into the render array and then echoed again through `{{ }}`, turning `&` into `&amp;` and showing `<`/`>` as literal entities; the view is the single escaper now.
- **The confirmation dialog honours the action's configured icon.** The modal-host hardcoded `exclamation-triangle` and ignored `->modalIcon(...)`; it now reads the configured icon (falling back to the triangle).
- **`AuditEntry` no longer shadows Eloquent's `Model::getChanges()`.** The old/new diff was named `getChanges()`, overriding the framework method with an incompatible shape; it is renamed to `getChangeDiff()`.
- **The state-driven view-render memo is flushed between Octane requests.** `HasViewRenderCache` keeps its memo in a class static that would otherwise accumulate across requests in a long-lived worker (unbounded growth, potential cross-tenant bleed); `WireCoreServiceProvider` now flushes it on Octane's `RequestTerminated`, guarded by `class_exists` so there is no hard Octane dependency and it is a no-op on FPM/CLI.
- **Chart widgets no longer leak a Chart.js instance on re-render.** The widget's Alpine component had no `destroy()`, so a Livewire morph that changed the datasets baked into `x-data` re-initialised Alpine and ran `new Chart()` again — leaking the previous instance (and its RAF/listeners) and throwing "Canvas is already in use". It now tears the old chart down in `destroy()` and `wire:ignore`s the canvas Chart.js owns. Browser-verified via CDP.
- **A repeater no longer resets every row's collapse state when a row is added or removed.** The collapsed state was a per-item array (length = item count) baked into `x-data`, so changing the item count changed the attribute text → Alpine re-initialised the whole repeater. Collapse state is now keyed by index in a stable object, so `x-data` stays byte-identical across the add/remove morph. Browser-verified via CDP.

### Performance
- **The TipTap editor bundle is code-split — the default editor ships ~12.5 kB gzip less.** The opt-in extensions (`withTables()` / `withImages()` / `withHighlight()` / `withTextAlign()`) all default off yet were statically bundled into every editor page (~40 kB / ~12.5 kB gzip of `prosemirror-tables` alone). They now ship in a separate ESM addon bundle, and esbuild `--splitting` keeps the shared `@tiptap/core` + ProseMirror in one chunk both entries import — so a table-less page downloads less and enabling tables never ships a second copy of the ~270 kB core. The addon `<script type="module">` is injected via `@assets` only when a field on the page needs it. Browser-verified via CDP (core boots without the addon; enabling tables loads it and `insertTable()` works).
- **A searchable select no longer embeds its options map twice.** Every combobox instance baked the full options JSON into `x-data` under both `initialOptions` and `options`; `options` is now seeded from `initialOptions` at init, halving the options payload per select. Browser-verified via CDP.
- **Dead render-path views removed.** The base column `cell.blade.php` (superseded by the `tables.columns.text` render path) and the `filter-chevron` overlay (select-like filters delegate to the searchable-select combobox, which draws its own chevron) were unreferenced; both are deleted, along with `FilterControl`'s dead `withChevron` branch and a shared `entry-label` partial replacing the label markup copy-pasted across 10 infolist/panel entry views.

## [1.11.0]

### Added
- **`FileUpload::cropInteractively()` — the user places the crop frame, still without a dependency.** The centre crop shipped earlier implements the stated API (`imageCropAspectRatio('16:9')` names a ratio, not a UI), but choosing *which* 16:9 region needed a frame. Built on the canvas pipeline that was already there rather than on `cropperjs`: the only missing piece was an offset, so the whole feature is a draggable box — **4 KB of bundle against ~50 KB of library**, loaded only for fields that crop, and no v1/v2 API churn to track. Locked to the ratio (so the output shape cannot vary), guarded to a single raster image (there is no sensible frame to drag over five files at once, or over an SVG), and requires a ratio — an unbounded frame has nothing to constrain it. Verified in a real browser (`workbench/scripts/verify-image-crop.mjs`, 5/5) by pushing a half-red/half-blue image through the picker: framing the top yields red, the bottom yields blue. That pair matters — asserting only the top would pass just as well if the offset were ignored.

  The browser found two bugs a green suite could not. The frame rendered **0×0 and invisible**: `fitFrame()` ran on the image's `load`, which fires while the modal is still `display:none`, and the crop maths reads the image's *natural* size — so the pixels came out right while the user had nothing to drag. Underneath that, the modal had been placed outside the field's `x-data`, so the component could not see a single `x-ref`.

- **A multiple `FileUpload` now enforces per-file size, not just the file count.** The two limits cannot share a key — `max:` means kilobytes of a file but a *number of items* of an array — so a multiple upload could bound how many files it took and nothing about their size. Rules that describe one item of a list now mount at the wildcard path (`data.photos.*`) via a new `Contracts\ProvidesItemValidationRules`, generalising what the resolver previously did only for `Repeater`. `FileUpload` contributes `maxSize`/`minSize` there when multiple, and keeps `maxFiles`/`minFiles` on the field's own key. Driven through the real form runtime with actual oversized uploads (a rule sitting in an array proves nothing), and the tests were checked to fail when the per-item rules are withheld.

- **`FileUpload` manages files on a private disk end-to-end — previews that actually resolve, and real deletion — behind a new shared URL resolver.** The field's preview URL was built by a naive local resolver: a full URL passed through, everything else went to `Storage::disk()->url()`. On a **private** disk that throws (`This driver does not support retrieving URLs.`) and took the whole field down, and `visibility('private')` — which until now only chose `storePublicly*` vs `store*` at save time — was ignored on the way back out. The very same monorepo already resolved this correctly one package over, in `table`'s `ImageColumn` (`data:` passthrough, a signed `temporaryUrl()` for non-public files, a `url()` fallback for drivers that cannot sign). That ladder is now a single canonical owner — **`Foundation\Support\StoredFileUrlResolver`** in `core`, the lowest layer both consumers can reach — and `ImageColumn` and `FileUpload` both delegate to it instead of each carrying their own copy (the resolver names its downstream consumers in prose, not `@see`, so `core` never imports upward). On top of it `FileUpload` gains: **`visibility('private')`** previews served through a signed, expiring URL, its lifetime set by **`signedUrlExpiration(minutes)`** (default 5); a graceful **degrade to no-thumbnail** (the filename still shows) instead of a fatal when a driver — a `local` disk with no temporary-url route — cannot produce any URL at all; and **`previewUrlUsing(fn (string $path) => …)`** to supply the URL (or a `data:` URI) yourself for exactly that case. Deletion is now opt-in rather than never: removing a stored file still only drops the reference by default, but **`deletesFromDisk()`** also removes the physical file, and **`deleteUsing(fn (string $path) => …)`** runs custom teardown (a derived thumbnail, a detached record) and implies deletion — a full URL / `data:` URI (an external reference the field never stored) is never deleted either way. Runtime-checked in passing that a *single* pending upload holds a bare `TemporaryUploadedFile`, not a one-element array as an earlier note assumed — so no consumer normalisation is owed. New `StoredFileUrlResolver` at 100%, plus `FileUploadDiskLifecycleTest`; PHPStan and Pint clean; documented in [`docs/forms/fields/file-upload.md`](docs/forms/fields/file-upload.md) (EN + CS).

- **`FileUpload::fileNameUsing()` / `storeFileUsing()` — name the stored file, or own the whole path.** Storage could pick any disk (`disk()`, or the `wire-forms.file_upload.disk` config) and a folder (`directory()`), but the filename was all-or-nothing: a random hash, or the original client name via `preserveFilenames()` — nothing in between and no way to place a file at a computed path. `fileNameUsing(fn (UploadedFile $file) => $order->id.'.'.$file->extension())` names the stored file (within `directory()` on `disk()`) and wins over `preserveFilenames()`; returning an empty value falls back to the default naming. `storeFileUsing(fn (UploadedFile $file, string $disk) => $file->storeAs("reports/{$year}", 'summary.pdf', $disk))` hands you the whole store step — pick the folder, write to the disk, return the stored path — and takes precedence over `directory()` / `preserveFilenames()` / `fileNameUsing()`. Both route through `storeUploadedFile()` with a thin `resolveStoredFileName()` seam, so with neither callback set the stored path is byte-for-byte what it was before. Covered by `FileUploadStorageNamingTest` (default hash, `preserveFilenames`, custom name + fallback + precedence, full-path override + precedence + non-string result, and the private-visibility store branches); documented alongside (EN + CS).

- **Every fluent setter in the library now reaches a consumer — the dead-API debt is zero, and `composer api:dead` keeps it there with no baseline.** A gate added this version found **34 setters whose value nothing ever read** (all confirmed independently). They are now resolved one by one rather than counted: `TextColumn::fontFamily()` reaches the canonical text classes; `ToggleColumn::onIcon()`/`offIcon()` render inside the knob; `Section::aside()` puts the heading beside the fields; `DateTimePicker::closeOnDateSelection()` closes a datetime picker on the date click (browser-verified); `TextInput::revealable()` swaps the input type client-side, so the secret never leaves the field; `CheckboxList::groups()` renders a heading per group (its option markup extracted to a partial, so the flat and grouped layouts cannot drift); `ColorPicker::format()`/`hex()`/`hsl()`/`rgb()`/`rgba()` convert both ways around the hex-only native swatch (browser-verified 6/6); `PollColumn::refreshMethod()` names the host method the poll calls and `keepContentWhileLoading(false)` hides the stale value while refreshing.

- **`StackedColumn`/`SplitColumn::searchable(['name', 'email'])` searches every listed column.** The list was set and never read: the planner emitted one clause from the column's own name, so searching a stacked name-over-email cell only ever matched the name. A new core contract `Core\Query\Contracts\HasSearchColumns` lets a composite column widen its own search planning; an empty list means "no opinion" and falls back to the column name, so implementing it can never silently disable search. Care taken where it bites: the strategies OR their clauses inside one `where()`, so extra clauses widen the match rather than narrowing it, and a column's `sqlExpression` is applied only to the column it describes. Asserted against real rows, since the whole change lives in the SQL.

- **Editable panels — a new `wire-core` surface for editing one record in place (`NyonCode\WireCore\Panels`).** A *panel* looks like an [infolist](docs/core/record-panels.md) (the same declarative schema of sections, grids, and `Entry` components) but alongside read-only entries it hosts **editable** entries — `ToggleEntry`, `CheckboxEntry`, `SelectEntry`, `TextInputEntry` — that write **straight back to the bound Eloquent record**, each committing on its own with optimistic UI and optimistic locking. Infolists stay read-only by contract; the panel is the read-*and*-write surface (settings screens, quick inline edits) that sits between an infolist and a full form. It reuses the canonical machinery rather than duplicating it: editable entries extend the infolist `Entry` base (so read-only and editable entries mix in one schema) and commit through the **shared `wireEditableCell` engine** — generalized here with a configurable `commitMethod` (default `updateTableCell`, so existing editable columns are byte-for-byte unchanged) — into a new host trait `WithEditablePanel::updatePanelEntry()`, which mirrors the table's `updateTableCell` contract: `skipRender`, a **write whitelist** (only entries declared `EditableEntry` in the schema are writable — a read-only entry name or any out-of-schema attribute is refused), `permission()` + record-aware `disabled()`/`canEdit()` guards, and a locked `updated_at` optimistic-lock transaction. The record is always resolved **server-authoritatively** from the component's own bound record inside the transaction (the client-supplied key must match), so a component that shows one record can only ever write that record. Extend `PanelComponent` (holds your record, returns the schema from `panel()`) or compose the trait onto an existing Livewire host. Fully covered by `EditablePanelTest` (happy-path writes, whitelist rejection of read-only/out-of-schema names, optimistic-lock conflict, `disabled`/permission/key-mismatch guards, `saveUsing`/`afterStateUpdated`, layout-nested entries — 100% coverage on the new files), PHPStan level-6 clean, Pint clean, and **browser-verified end to end** via the new `workbench/scripts/verify-panel-editable.mjs` CDP driver against a Model-backed `/previews/panels-editable` screen (toggle, select, and text each flip optimistically *and* persist to the row, no 419, no console errors). Documented in [`docs/core/record-panels.md`](docs/core/record-panels.md) (EN + CS).

- **`wireEditableCell` now syncs its optimistic-lock version to sibling cells of the same record after a commit — editing several fields of one record in a row no longer falsely conflicts.** Every editable cell captures the record's `updated_at` version at render time, and the host `skipRender`s on commit (to preserve Alpine state), so once one field writes, the record's version advances while its siblings keep the stale version — the *next* field edited on the same record would hit a spurious optimistic-lock conflict. This was invisible in tables (one record per row) but is the common case for a panel (many fields of one record). On a successful commit the engine now broadcasts a `wire-editable-committed` event scoped to the host's Livewire component id + record key; sibling cells adopt the new version (unless mid-save or actively being edited). A genuine external change by another client still never dispatches this event, so real cross-client conflicts are still caught. Also fixes sequential edits of two cells in the same table row. Guarded against dist drift by `DropdownAssetTest`.

- **Nested modals can return data to any ancestor — new callback bindings `$set` / `$setParent` / `$setFrame` / `$parentData` / `$arguments`.** Because every stack level is state of one Livewire component, an action or footer callback can now write straight back into the form that opened it: `$set(path, value)` (own frame), `$setParent(path, value)` (the immediate parent — a safe no-op at the root), `$setFrame(depth, path, value)` (any level, for power users), `$parentData` (read the parent's live data), and `$arguments` (the arbitrary array passed to `mountAction($name, [...])` / `openActionModal($key, $name, [...])`). Any write re-renders the whole stack, so this is the canonical **create-and-select** pattern — a sub-form that fills a field on its parent, e.g. `->action(fn (array $data, $setParent) => $setParent('customer_id', Customer::create($data)->id))`. Kept deliberately callback-driven (no rigid fluent "return" API) so any composition is possible. Covered by new `ModalStackingTest` cases in both hosts (`$setParent` round-trip, `$setFrame` into an arbitrary depth, `$arguments` exposure).

- **Modal-navigation primitives `replaceMountedAction()` and `cancelParentActions()` (Filament parity).** Two lifecycle controls for composing deep flows, callable directly (`wire:click`) or from any action/footer callback as `$replace(name, arguments)` / `$cancelParents(?upTo)` (and via `$component`). `replaceMountedAction($name, $arguments = [])` swaps the **active** modal for another **in place** — pops the top frame and mounts the named action at the same depth, leaving parent frames untouched — so a footer button can navigate within a modal (e.g. "back to step one", or trade an edit modal for a confirm modal) instead of stacking a new layer; when the replaced modal was a single-record row action, its record is inherited unless the caller passes an explicit `record`/`recordKey`. `cancelParentActions(?string $upTo = null)` closes the active modal **and its parents**: with no argument it tears down the whole stack (one "Cancel" that dismisses every level), or given an action name it unwinds up to and including the nearest ancestor with that name. Both live in the shared engine (`InteractsWithActions`); each host implements a small `mountActionByName()` seam that routes a replacement through its own row/header/bulk resolution. Covered by new `ModalStackingTest` cases in both hosts (in-place swap with record inheritance, callback-driven `$replace` that survives the auto-close guard, full-stack and named-ancestor cancel) and demonstrated on the `/previews/actions-modal-stacking` workbench screen.

- **`BelongsToSelect::editOptionForm()` now auto-fills and auto-updates the related record through the relationship — matching `createOptionForm()`'s auto-create.** Previously only `createOption()` had a relationship-aware auto path (create the related model when no `createOptionUsing()` was given); the edit modal fell through to the base `Select`, which does nothing without explicit `fillEditOptionUsing()` / `updateOptionUsing()` callbacks. `BelongsToSelect` now overrides both: `getEditOptionFormData()` loads the selected related record by key and fills the edit form from **only the columns the edit schema declares** (a form of `[TextInput::make('name'), TextInput::make('email')]` pulls `name` and `email` alone — never the id, timestamps, or unrelated columns — so a subset edit form shows and touches exactly its own fields), and `updateOption()` writes the submitted data straight back to that record — each still yielding to an explicit `fillEditOptionUsing()` / `updateOptionUsing()` callback when you provide one. A **dotted field name walks a nested relation** on fill: `TextInput::make('company.name')` fills from `$related->company->name` into a nested `['company' => ['name' => …]]` state path (via `data_get`/`data_set`, relation-type agnostic, so an empty relation yields `null`). On write-back the relation **kind** decides ownership: an owned **`hasOne`** (or its polymorphic **`morphOne`**) — a 1:1 record the related model owns, e.g. `profile.bio` — is written back through the relation, updated in place or **created** if missing (a `morphOne` create sets the polymorphic `*_type`/`*_id` itself) — and the same owned record can equally be persisted explicitly from `updateOptionUsing($record)` via the relation's `save()` (`$record->avatar()->save($avatar)`, which likewise stamps the morph type on a new record), while a shared **`belongsTo`** (e.g. `company.name`, or its polymorphic **`morphTo`** — a `MorphTo` *is* a `BelongsTo`) and any other dotted relation are left to `updateOptionUsing()` rather than being mutated or crashing on a non-existent column — and to make that write-back ergonomic, both `fillEditOptionUsing()` and `updateOptionUsing()` are now **handed the resolved related `$record`** (Filament-parity), so the callback can read/write through the relation itself (`$record->company?->update(...)` / `$record->origin?->update(...)`) or **re-point** it (`$record->company()->associate(...)` / `dissociate()`) instead of re-loading the model — and for a **`morphTo`**, `associate()` re-points a *different type* (it sets both the `*_type` and `*_id`), while `dissociate()` nulls both. Re-pointing a `belongsTo` also works through the auto path when the foreign key is edited as its own column (it is, after all, a real column on the related model). An owned **`hasMany`** (or **`morphMany`**) is edited through a relationship-backed **Repeater** in the edit form (`Repeater::make('books')->relationship('books')`): the fill loads the existing rows into the repeater (scoped to its subfields plus the key, so rows can be matched), and the write-back **syncs** them through the same canonical `RelationshipSaveHandler` the main form save uses — creating new rows (a morph create sets the polymorphic `*_type`/`*_id` itself), updating matched ones in place, and deleting removed ones. (When you'd rather keep control, `updateOptionUsing($record)` can persist the collection explicitly with the relation's `saveMany()` — building the model instances yourself and letting the relation stamp each foreign key; `saveMany` creates and updates but never deletes, which is the caller's trade-off to make.) (The cascade now keys off `HasOneOrMany`, so both `hasMany` and `morphMany` repeaters save — from the edit-option modal **and** the main form, where a `morphMany` repeater previously no-op'd.) An owned **`belongsToMany`** (or either polymorphic direction, **`morphToMany`** / **`morphedByMany`**) works the same way through a relationship Repeater, but its rows carry the **related model's key plus pivot columns** (e.g. a `role`): the fill reads each row's key and pivot data off the loaded pivot, and the write-back **`sync()`s the pivot** in one statement — attaching new associations, detaching removed ones, and updating pivot columns on the rest (or, from `updateOptionUsing($record)`, a non-destructive `$record->tags()->syncWithoutDetaching([...])` that leaves unlisted associations attached, a `$record->tags()->toggle([...])` that flips membership of exactly the listed ids, or a `$record->tags()->updateExistingPivot($id, [...])` that rewrites the pivot columns of an already-attached row without attaching or detaching) (a morph sync writes the polymorphic `*_type` into the pivot on its own, since both `MorphToMany` and the `morphedByMany` inverse are a `BelongsToMany`). A **custom pivot model** (`->using(...)` — a plain `Pivot` for `belongsToMany`, a `MorphPivot` on either polymorphic direction) is honoured on both ends — the fill reads pivot columns through it (so its casts apply) and the write-back `sync()`s through it — because the flow works at the relation level rather than touching the pivot table directly; equally, an **ad-hoc pivot with no `->using()` model** (the framework's plain `Pivot`/`MorphPivot`) round-trips several declared pivot columns just the same. (Extending `RelationshipSaveHandler` with the `BelongsToMany` branch also means a relationship-backed `belongsToMany` Repeater now saves from the **main form** too, where it previously no-op'd.) A **read-through relation** (`hasManyThrough` / `hasOneThrough`) is deliberately **not** auto-written: it is a `HasOneOrManyThrough` — neither an owned `HasOneOrMany` nor a `BelongsToMany` — and it has no `create`/`sync` that could establish the through-link (which intermediate parent would own a new distant row is unknowable), so the fill still loads it for display (a `hasOneThrough` via a dotted field, a `hasManyThrough` via a repeater) but the write-back safely skips it — no orphaned or deleted distant rows — leaving any intentional write to an explicit `updateOptionUsing($record)`. Because the form runtime propagates the parent record into relationship fields everywhere (including per Repeater item), this works at the top level **and inside a Repeater item** with no callbacks at all. Covered by new `BelongsToRelationshipRecordTest` cases (auto-fill + auto-update at top level and inside a repeater item, a subset-columns form, nested-`belongsTo` (and polymorphic `morphTo`) dotted fill / empty-relation `null` / own-column-only write-back / shared-parent left untouched unless written via `updateOptionUsing` / re-associate via FK own-column and via `associate()`/`dissociate()` / `morphTo` re-associate to a different type and dissociate, nested-`hasOne` (and polymorphic `morphOne`) fill / write-back / create-when-missing / explicit `save()` update and create via `updateOptionUsing`, and nested-`hasMany` repeater fill-with-keys / sync create-update-delete / explicit `saveMany()` create and mixed-update via `updateOptionUsing`, nested-`belongsToMany` pivot fill / sync attach-detach-update-pivot, nested-`morphMany` fill-with-keys / sync with polymorphic type on create, nested-`morphToMany` pivot fill / sync with polymorphic type in the pivot, nested-`morphedByMany` inverse-morph pivot fill / sync, read-through `hasManyThrough` / `hasOneThrough` fill / safe-no-op write-back / explicit `updateOptionUsing` escape hatch, custom-pivot-model `belongsToMany` (plain `Pivot`) / `morphToMany` / `morphedByMany` (`MorphPivot`) whose cast round-trips through fill and sync, ad-hoc-pivot `belongsToMany` / `morphToMany` with no pivot model whose several columns round-trip through the plain `Pivot` / `MorphPivot`, a non-destructive `syncWithoutDetaching` pivot write via `updateOptionUsing` that never detaches an unlisted association, a `toggle` pivot write that flips membership of only the listed ids, and an `updateExistingPivot` write that rewrites an attached row's pivot without attaching a not-yet-related id).

- **Inline nested actions — `Action::registerActions([...])`.** A modal opened from within another can resolve its nested action without polluting the top-level `actions()` / `->actions()` list: declare it inline next to the action that opens it, and both host resolvers (the standalone `resolveAction()` and the table `findAction()`) find it by name via a shared, depth-first `matchRegisteredAction()`. Because the definitions live in the same `actions()` / `table()` closure that re-runs each request, they survive Livewire roundtrips (a raw closure-carrying inline instance would not). The table's `openActionModal()` / `openBulkActionModal()` / `openHeaderActionModal()` also gained an optional `array $arguments` so a callback can seed a nested action's `$arguments`. Covered by new `ModalStackingTest` cases (forms + table).

- **Sorting and filtering by a related column now actually work — through a real `LEFT JOIN`, for `belongsTo` / `hasOne` / `hasOneThrough`, and honouring the relation's own scopes and constraints.** The docs promised "simple belongsTo relations → LEFT JOIN (enables sort/filter)", but production silently didn't: `TableQueryService::registerRelationChain` registered the related *models* with the metadata registry and never the *relations*, so `MetadataRegistry::getRelation()` always returned null, the planner set `canJoin = false`, and a sort on `company.name` compiled to `select * from users` — no join, no `order by`, the sort lost. `RelationMetadata::fromRelation()` (the write side) was dead as a result. Now the chain registers the singular relations the join builder can key, and the whole path is covered end to end (the test that would have caught the original regression, plus a mutation check that both the join keys and the base-select qualification are load-bearing):

  - **`belongsTo` and `hasOne` join and are sortable/filterable**, including nested chains (`company.country.name` → two chained joins). The base `select *` is qualified to `{table}.*` when a join is present, so a base column and a joined column that share a name (`users.name` vs `companies.name`) no longer collide into the wrong cell. Filtering rides the same join: the table filter and the column-header filter both plan through it, so `SelectFilter::make('company.name')` (or `make('company')->column('company.name')`) constrains the joined table in SQL rather than silently dropping. Sorting and filtering the same relation share **one** join.
  - **`hasOneThrough` expands to two chained joins** through its intermediate table (base → intermediate → far), the intermediate getting its own synthetic alias so sort + filter still dedupe to those two joins. The scoping is deliberately narrow: only the singular, safely-keyable relations register — `hasMany` / `belongsToMany` / `hasManyThrough` / `morph*` stay eager-loaded for display (a join would multiply parent rows), each guarded by a test.
  - **The joined side matches what Eloquent's relation query returns.** A relation carrying any constraint — the model's **global scopes** (`SoftDeletes`, tenancy, an `active` flag, anything from `addGlobalScope()`) **or** constraints declared on the relation method itself (`belongsTo(...)->where('active', true)`) — is joined as a scoped **subquery** (`left join (select * from companies where deleted_at is null and active = ?) as …`) rather than the bare table, so trashed/scoped-away rows never contribute to sort or filter. The `LEFT JOIN` stays a `LEFT JOIN`: a parent whose related row is scoped away keeps its row with the related value read as `NULL`, it is not dropped. A relation with no scopes or constraints keeps a plain direct-table join (no subquery overhead). Two subtleties that a green SQLite run hid and a browser/real-DB reasoning surfaced: the subquery must be handed to `joinSub()` as the **Eloquent** builder, since global scopes are compiled in `toSql()` and are absent from the raw query builder; and "does this relation need a subquery?" can't be answered from `->wheres` alone (global scopes aren't stored there) — it is `getGlobalScopes() !== []` **or** a method-declared `where`.

  New `Core\Query\JoinScope` value object (pure, cacheable) carries how each side is constrained; `JoinClause` / `JoinRegistry` / `QueryPlanner` / `ApplyRelations` thread it through. Covered by `RelationJoinScopesTest` (global scope + soft-delete combined, a method constraint on a scope-less model, LEFT-JOIN preservation both ways, a through relation scoping both hops, the plain-relation direct-join fast path, combined scope + filter + sort binding order, and a nested chain whose first hop is a scoped subquery) and by new `TableQueryServiceTest` / `RelationMetadataTest` cases; PHPStan and Pint clean. Documented in [`docs/table/columns/relations.md`](docs/table/columns/relations.md) (EN + CS), where the remaining limits are stated: relation-method constraints are not applied to a `hasOneThrough` (only its models' global scopes are), a constraint that correlates to the parent row (`whereColumn('companies.x', 'users.y')`) can't be a subquery, and `morphOne` is not join-scoped.

### Changed
- **The action-modal endpoints split out of `WithTable` into `Concerns\InteractsWithTableModals`** — submit, close, run a bulk action, resolve which action a frame belongs to, and the pre-frame-stack confirmation API. A host concern for the same reason the action seams are: it works on the component's state container. `WithTable` is now **2,165 lines**, from 3,479 at the start of this version.

  A note left in the code for whoever reads that block next: it is filed under "Legacy Confirmation Modal (Backwards Compatibility)", but **only half of it is legacy**. `confirmTableAction()`, `executeConfirmedAction()` and `closeConfirmationModal()` are the pre-frame-stack API and carry `@deprecated … v2.0`; the three `*WithData()` methods sitting under the same heading are live — the halt modal executes through them. The heading is the only thing they have in common.

  Verified in a browser: `verify-nested-modal` 8/8 (a nested modal stacks over an inert parent, one scrim, Escape closes only the top frame, the parent's form value survives) and `verify-wizard-live` 14/14 (a live toggle adds a step, per-step validation blocks Next, a valid step advances).

- **The action-engine seams split out of `WithTable` into `Concerns\InteractsWithTableActions` — and doing so revealed that four core defaults were being overridden silently.** These are the seams the shared `InteractsWithActions` engine calls to ask where a table keeps its action frames (a stack under `modal.actions`, halt modal under `modal.halt.*`). They stay a host concern: they read and write the Livewire component's state container, so they cannot be a service.

  **The find:** while `haltModalFormStatePath()`, `afterActionExecuted()`, `resolveActionRecordIds()` and `sendActionNotification()` lived in `WithTable`'s own body, they *silently replaced* the concrete defaults in `InteractsWithActionForms` and `InteractsWithActions` — PHP lets a method defined in the using trait beat an imported trait's without any `insteadof` and without a trace. Moving them into a trait of their own turned all four into real collisions, which is the improvement: the table's answers now say out loud that they replace the engine's, next to the two `insteadof` lines that were already explicit. The behaviour is unchanged (`haltModalFormStatePath()` still returns the table's `tableState.modal.halt.formData`, not the engine's `actionModalHaltData` default) — it is just no longer invisible.

  **Also removed: four properties `WithTable` redeclared.** `$actionModalFormInstance`, `$haltModalFormInstance`, `$actionModalInfolistInstance` and `$actionModalConfigCache` are already provided by the traits it composes, and were declared a second time here — identically, which is why PHP accepted it (it only rejects an *incompatible* redeclaration) and why nothing noticed.

  Verified in a browser, since this is the modal frame stack: `verify-modal-layering` 13/13 and `verify-nested-modal` 8/8 — a nested modal stacks over an inert parent, one scrim, Escape closes only the top frame, and the parent's form value survives the round trip.

- **Sub-rows split out of `WithTable` into `Concerns\CanExpandSubRows` + `Services\SubRowFilters`.** The largest section of the trait (~480 lines) — expansion state, the eager-load fast path, sorting, "show all", and two different kinds of filtering. `WithTable` is down to **2,839 lines** from 3,479 at the start of this version.

  The filter *rules* became a service because they only ever needed the `Table` and the raw state arrays, never the Livewire host — so they can now be exercised without one. Worth keeping straight, because the two are easy to confuse: a **scoped main filter** (`Filter::subRows()`) constrains children the same way it constrained their parents, while the **interactive bar** is the per-column filter a user types under an expanded row. `SubRowFilters::hasActiveInteractive()` is load-bearing rather than informational — it is what disables the eager-load and in-memory fast paths, which would otherwise hand back unfiltered children.

  The expansion endpoints stay a host concern: the chevrons, the filter bar and "show all" call them. `getSubRows()`'s fast path is left exactly as it was, comments included — children are eager-loaded per page to avoid N+1, but only when no sub-row filter is active *and* the loaded set is complete, since a limited eager load ships a `*_count` so a later "show all" can tell it is looking at a partial set. Unlike `SummaryBatch`, that property was already guarded: `WithTableSubRowsTest` and `WithTablePerformanceTest` count queries.

  **A second copy of the "which filters are scoped to sub-rows" rule remains** in `TableQueryService`, where it is embedded in a larger classification loop that also sorts out custom callbacks and planner-incompatible filters. The two were checked against each other and agree — both require `appliesToSubRows()`, `canView()`, a non-empty raw value and a non-empty extracted value — so this is one rule written twice rather than a drift. Consolidating it means restructuring the query seam, which is its own change.

- **The `withCount`/`withSum` map that backs every rollup column had two copies — now `Services\AggregateSubqueries` — and record selection split out of `WithTable` into `Concerns\CanSelectRecords`.** `WithTable::getSelectedRecords()` rebuilt the five-arm aggregate map inline, its own comment admitting it "applies the same withCount/withSum aggregate subqueries that buildTableQuery() adds". A missing subquery does not error: the rollup attribute is simply absent, so a summary over it plucks nothing and renders **0** — a wrong total rather than a failure, which is exactly the kind of duplication that stays wrong quietly.

  **The copies had already drifted, and the difference is left alone on purpose.** `TableQueryService` passes a sub-row constraint so a filtered sub-row table and its rollup agree; the selection copy never did. With sub-row scoped filters active, a selection-scope rollup therefore counts *all* children while the query-scope one counts only the filtered ones. Whether selection should follow a sub-row filter is a product question — selection is deliberately an explicit set of keys, unaffected by the table's filters — so the shared applier is called without the constraint, preserving today's behaviour exactly. The difference is now written down in the code and pinned by tests rather than living in a copied `match`.

  `CanSelectRecords` is the first slice off `WithTable` (3,479 → 3,322 lines). It stays a host concern rather than a service: these are the endpoints a consumer's component calls. Worth knowing — **four of its nine methods have no internal caller at all** (`toggleRecordSelection`, `deselectAllRecords`, `isRecordSelected`, `areSomeVisibleSelected`): the table's own UI binds `tableState.selection.records` through Alpine's `$wire.entangle`, so those exist purely as consumer API and only tests exercise them.

- **A column's header-filter API moved into `Concerns\CanBeFiltered` + `Services\ColumnFilterFactory`.** Nineteen methods and the imports of all five concrete filter types lived in `Column` — a factory inside a component. `Column` now asks for a filter and gets one; the factory is the only place that knows which `Filter` backs `filterAsSelect()` and how it is configured, which also makes the legacy `filterable(type: 'select')` vocabulary and the fluent helpers share one map instead of two. Public API is untouched: `filterable()`, `filter()`, `filterAs*()`, `filterOperator()`, `filterUsing()`, `applyFilter()` and friends keep their signatures and behaviour — all fourteen entry points were checked to build the same filter as before, and the filters were driven against a real database (text, select, multi-select and number-range each return the right rows; an empty value still filters nothing). Verified in a browser on `/previews/table-column-filters` (8/8).

  **Correcting the audit that prompted this:** it called `Column` "a base class knowing every one of its own subclasses". It is not — `Column extends DataComponent`, `Filter` is its own root, and the two hierarchies are unrelated. The real problem was smaller and worth fixing anyway: factory logic embedded in a 1,577-line component.

- **`updateTableCell()`'s write path moved out of the trait — into `Services\CellValueWriter` and the shared `Foundation\Support\RecordVersion` — but the two edit hosts did *not* collapse into one action.** [The plan](architecture/plans/god-object-decomposition.md) proposed a single core `CommitEditableValue` that both `WithTable::updateTableCell()` and `WithEditablePanel::updatePanelEntry()` would delegate to, on the grounds that they were "structurally near-identical". They share a *skeleton*, not bodies: the table has five save strategies to the panel's two, plus `CellUpdating`/`CellUpdated` events, record-aware validation, two-phase dehydration, a conflict notification and its own translation namespace. One action covering both needs roughly seven injection points — a template disguised as a service, worse than the duplication it removes.

  What was genuinely shared is smaller and sharper: the **optimistic-locking convention**. A record's version is its `updated_at` timestamp as a string; `'0'` is the client's "I never had one" sentinel; an untimestamped record is unguarded. Three rules that had to agree across two hand-written copies, with the stamp itself spelled out eight more times. `RecordVersion` owns them, both hosts use it, and it is now the kind of thing you can test — including the `UPDATED_AT` bug it exposed (see Fixed).

  The table's five save strategies became `CellValueWriter`, where their **order is the contract**: an author's callback outranks the legacy callback, which outranks pivot, then relation, then a plain attribute. That chain lived in a transaction closure inside a 213-line method inside a 3,500-line trait. Authorization, validation, locking and versioning stay with the host — it is the only thing that can answer for them. Verified in a real browser on `/previews/panels-editable` (7/7: optimistic toggle, select and text writes all persist, no 419s, no console errors). **Worth naming: the table's inline editing has no preview at all** — `panels-editable` drives the panel host only — so the table's own commit path has never been browser-checked, only unit-tested.

- **`SummaryBatch` moved to `Services/` and stopped being a bag of statics — and the one thing it exists for finally has a test.** It was a `final class` whose static methods compiled and ran SQL, filed under `Columns/`, and whose `runRollup()` rebuilt by hand the `fromSub` wrapping that `SummaryCalculator::wrap()` already owns. It is now an instance service, injected, reusing `wrap()`; `WithTable`'s two call sites resolve it from the container. It did **not** fold into `SummaryCalculator` as the plan first proposed: the calculator computes one value and holds no column, the batcher compiles many summaries across many columns into one query and needs them — merging the two would have made one class with two responsibilities.

  **The gap worth naming:** `SummaryBatch` exists solely to run one aggregate query instead of one per summary per column, and nothing asserted that. 85 of its 88 statements were covered — but only *indirectly*, through the `WithTable` suites, which check the numbers and not the query count. Breaking the batching would have left every test green and merely made the footer slower on every render. `SummaryBatchTest` now counts queries (six summaries across two columns → one query; plain + rollup → two, not four; unbatchable summaries → zero, deferred to the per-summary path), and was verified to fail when the batching is deliberately disabled.

- **`HasSummary` (616 lines of SQL and statistics in a trait) is now `CanBeSummarized` + `Services\SummaryCalculator` + `Services\SummaryFormatter`.** It was the standard's anti-example made real: derived-table wrapping, nine SQL aggregates, sample variance and `number_format()` all lived in one trait mixed into `Column` — so all 13 column types carried median maths, and none of it could be tested without building a column. The split follows the shape the standard asks for: the concern keeps configuration and the fluent API (`summarize()`, `summarizeSum()`, `summaryDecimals()`, …) and delegates; two `final` services own the work; and what they need to know about a column arrives as immutable value objects — `Support\SummaryFormat` (decimals, separators, prefix/suffix) and `Support\SummaryTarget` (column, rollup flag, format). `SummaryCalculator::median()` and `::variance()` are now callable with a plain collection and no database.

  The formatter is a constructor dependency of the calculator rather than a peer, because exactly one summary type — `Range` — produces a rendered `"min – max"` string instead of a number. That is the single place computing and formatting genuinely meet, and it is why the two are not fully independent.

  Public API is unchanged: `computeSummaries()`, `getSummaries()`, `hasSummary()`, `hasSummaryInScope()` and `normalizeBatchedSummaryValue()` all keep their signatures, so `WithTable`, `TableExport` and `SummaryBatch` were untouched. **One subtlety worth recording:** of the five places the old trait plucked values, four ended in `->values()` and one — the closure branch for a real column at `query` scope — deliberately did not, handing the user's callback a key-preserving collection. Routing that through a shared helper would have silently reindexed it; the calculator keeps the asymmetry and says why.

- **`Foundation\Concerns\HasVisibility` split three ways — `Column` composes it, and stops carrying API that could never work.** It bundled three capabilities behind one name. A table column wants exactly one: `disabled()` is meaningless on a column, and `visibleWhen('field', 'value')` reads a *sibling field's* live state through the `$get` accessor that only exists inside a form — on a column `$get` is never injected, so it would answer "visible" whatever it was handed. The bundle also collided outright: `ButtonColumn::visibleWhen(Closure)` is a documented BC alias for `visibleForRecord()`, a different concept with the same name, and PHP rejects the incompatible signature.

  | Concern | Owns | Composed by |
  | --- | --- | --- |
  | `HasVisibility` | `visible()`/`hidden()`/`isVisible()`/`isHidden()` + `HasAuthorization` | everything, now incl. `Column` |
  | `CanBeDisabled` | `disabled()`/`isDisabled()` | fields, layouts, widgets |
  | `InteractsWithStateConditions` | `visibleWhen()`/`hiddenWhen()`/`disabledWhen()` | fields, layouts, widgets |

  Non-breaking: every surface that had the full set (`Component` — so every field —, `LayoutComponent`, `Widget`) composes all three, so no public method moved off any class it was on. The shared `stateCondition()` factory moved to `StateMatcher::condition()`, the canonical comparison owner whose docblock already named these three as its callers. `Column` gains authorization-aware visibility (`isVisible()` now answers false for an unauthorized column) and a working `hidden(Closure)` — see Fixed.

- **`Column` now uses the canonical `HasDefault`, `HasTooltip` and `HasPlaceholder` concerns instead of its own copies — and a `TextInputColumn` no longer offers `-` as its input hint.** Three of the capabilities `Column` hand-rolled already had a canonical owner in `Foundation/Concerns/`, which `CLAUDE.md`'s invariant says to extend rather than re-implement. Adopting them is a **widening**: all three canonical setters accept `string|Closure|null` and evaluate, so `->placeholder(fn () => …)`, `->tooltip(fn () => …)` and a Closure `->default()` now work on columns, where the local copies took plain strings and returned them unevaluated.

  The placeholder was not a swap — it was **two concepts wearing one name**. `Column::getPlaceholder()` hard-coded a `?? '-'` fallback, so it could never answer null, which is fine for "this cell is empty, show a dash" and wrong for "this is the hint an input shows while empty": `TextInputColumn` passed it straight to its input, rendering `placeholder="-"`. The two are now separate — `getEmptyCellText()` owns the dash (one place, not the six `?? '-'` / `?? ''` the old fallback had scattered around, several of which were dead code precisely because `getPlaceholder()` never returned null), and `placeholder()` keeps the canonical input-hint meaning. `SelectColumn` is unaffected: it sets its localized placeholder explicitly in its constructor, so its `?? Trans::get(…)` was always redundant rather than broken.

  **Three of the six planned adoptions did not land, and the reasons are worth recording** ([plan](architecture/plans/god-object-decomposition.md)):
  - **`HasExtraAttributes`** is type-incompatible, not hook-shaped: `Column` stores a raw `?string` attribute blob, the concern stores `array|Closure` and returns `array`. Unifying is an API change for anyone writing `extraAttributes('class="x"')`, not a refactor.
  - **`HasPrefixAndSuffix`** would hand every column `prefixIcon()`, `suffixIcon()`, `prefixAction()`, `suffixAction()`, `hintAction()`, `hasAffix()` and a dependency on `Action` — a form-field affix system, where a column wants two strings. It also carries a `getFieldAction()` that collides with `HasActions`'s. The concern needs splitting before anyone adopts it.
  - **`HasLabel` had the wrong target.** `Column` does not re-implement the concern — it overrides its *parent*, `Core/Components/DataComponent`, which owns its own `$label` + `getLabel()`. The duplication is `DataComponent` vs `HasLabel`, both in core, and they disagree: `DataComponent` renders `company_name` as "Company name", `HasLabel` (and Column's override) as "Company Name". Unifying changes the label casing of the five other `DataComponent` subclasses, so it is its own decision rather than a line item here.

- **`TableQueryService` moved from `Concerns/` to `Services/` — it was a `final class` in the directory the coding standard reserves for traits.** The name said service, the address said trait; nothing about it was ever a concern. It now lives at `NyonCode\WireTable\Services\TableQueryService`, and the three call sites that did `new TableQueryService` resolve it from the container instead. **It is deliberately not a singleton:** the service memoises the last query plan (`getLastPlan()`), so a shared instance would leak one table's plan into the next — it has no constructor, so `app()` auto-resolves a fresh one, matching the old `new` semantics exactly. The old FQCN keeps working through a `@deprecated` alias until v2.0, joining the shims already queued there; the alias is pinned by a test, because an alias nobody exercises is an alias that silently stops working. Its four unit tests moved to `tests/Unit/Services/` to match. Nothing in the docs asks a user to construct it (it is named only descriptively, in `table/overview.md`), so this is internal.

  This is the first step of [`architecture/plans/god-object-decomposition.md`](architecture/plans/god-object-decomposition.md), and the point is the directory more than the file: `packages/table/src` had **no `Services/` at all** — nor does `packages/forms/src` — which is precisely why logic accumulated in traits (`WithTable` is 3,520 lines; `HasSummary` is 616 lines of SQL and statistics mixed into every column). There was nowhere else to put it. The seam's path changed in `CLAUDE.md`, `AI_BLUEPRINT.md`, `AI_RECIPES.md`, `AI_COMPONENT_CATALOG.md` (where it was filed under "Main concerns" — wrong twice over) and `architecture/{table,integrations}.md`.

- **Table filters now render as the same select surface as a forms `Select` — `SelectFilter` and `TernaryFilter` default to the shared combobox, with `->native()` as the opt-out.** The forms `Select` has defaulted to the canonical combobox (`$native = false`) for a long time, but `SelectFilter` defaulted to `$native = true` and `TernaryFilter` had no choice at all (its panel view and the `filterAsBoolean()` column-header partial hard-coded a browser-native `<select>`) — so opening a filter gave you an OS-drawn control sitting next to comboboxes, and a table's header row mixed both designs at once. Both filters now default to the combobox and share one owner for the choice: the new `Foundation\Concerns\HasNativeControl` (core — the lowest layer that can own it, so `SelectFilter`, `TernaryFilter` and future select-like surfaces stop re-declaring the same `native()`/`isNative()` pair). `TernaryFilter` gained `getOptions()` (`['true' => …, 'false' => …]`) which models the "All" state as the combobox **placeholder** — picking it clears the filter — letting a ternary reuse the ordinary optional-select surface rather than a bespoke three-`<option>` view. `->native()` still opts any single filter back out to a `<select>` (both native paths were kept and are covered). Verified in a real browser via CDP on `/previews/table-overview` and `/previews/table-column-filters` (a header row with text + select + multi-select + boolean filters now reports **zero** native `<select>` elements), plus new `SelectFilterTest` / `TernaryFilterTest` coverage for both surfaces. Docs track it in [`filters/select.md`](docs/table/filters/select.md) and [`filters/ternary.md`](docs/table/filters/ternary.md) (EN + CS).

- **Every surface with a native/custom choice now shares one owner: `Foundation\Concerns\HasNativeControl`.** The forms `Select`, the table `SelectColumn` and the forms `DateTimePicker` were migrated onto the shared concern, retiring the last copies of the duplicated `$native` property + `native()` / `isNative()` pair. The concern was **renamed from `HasNativeSelect`** once the date picker joined: its `native` is `<input type="date">` vs the Alpine picker, not a `<select>`, so the old name would have lied about half its consumers (it was introduced earlier in this same unreleased version, so nothing external depended on the name). It holds `?bool $native = null` — distinguishing "never asked" from "explicitly off" — and exposes two extension points: `defaultNative()` for a surface whose *default* differs (necessary because PHP rejects a trait property redeclared with a different initial value; the same "default via overridable method" shape the repo already uses for `HasSheetOnMobile::defaultSheetOnMobile()`), and an aliasable `isNative()` for a surface that must *force* native in some mode — which is how `DateTimePicker` keeps month mode (`<input type="month">`, the custom calendar has no month-only grid) outranking an explicit `->native(false)`. Pure consolidation: no rendered output changes (core/forms/table/sortable/integration suites, PHPStan and Pint all green; the forms combobox re-verified over CDP at 14/14 on `/previews/forms-wizard-live`). One **API-visible nit**: `Select::native(bool $condition = true)` and `DateTimePicker::native(bool $condition = true)` are now `native(bool $native = true)` — only affects the (unused) named-argument form `->native(condition: …)`. Covered by `HasNativeControlTest` in core (both extension points) plus new `DateTimePickerTest` cases pinning the month-mode forcing.

- **`Foundation` no longer carries a compile-time dependency on `Modals` — `Foundation\Enums\ModalWidth` dropped its `HasModalProperties` import.** The import existed purely so a `{@see HasModalProperties::getMaxWidthClass()}` docblock link could be written short; the enum never referenced it in code, which left `Foundation` (the bottom layer) and `Modals` (an application surface above it) importing each other — a cycle on paper, in the one direction the `CLAUDE.md` invariants forbid. The reference is now named in prose, so nothing behavioural changed and the cross-reference is still there for a reader. **This was only harmless while both live in the same package:** the moment `Modals` / `Actions` / `Infolists` are split out of `wire-core` into packages *above* it (the direction modularity is heading), `core → wire-modals → core` becomes a composer-level cycle. Five more such references remain — all `Foundation` → `Actions\Action` / `Widgets\Widget`, and all **real typehints** rather than doc links, so they need a `Foundation\Contracts\Action` plus dependency inversion, not a docblock edit; see [`architecture/plans/v1/modularity-audit.md`](architecture/plans/v1/modularity-audit.md) §E. **Trap worth knowing before attempting the same fix elsewhere:** fully qualifying the name inside a `{@see}` tag does *not* work — Pint's `fully_qualified_strict_types` (part of the `laravel` preset; `pint.json` only adds `declare_strict_types`) rewrites it straight back into a real `use` import on the next `composer lint`, silently restoring the dependency. The reference must stay prose, not a tag; the enum's docblock now says so. Recorded there as well: the split of **vocabulary** (`ModalWidth`, in `Foundation`) from **mapping** (`getMaxWidthClass()`, in `Modals`) is *correct* and must not be "fixed" — the vocabulary has two consumers in two namespaces (`Modals\Concerns\HasModalProperties::width()` and `Actions\ActionHalt::width()`) so it belongs at the bottom, while the mapping has exactly one (`Modals\View\*` ×3 plus `modals/suspended.blade.php`), making `Modals` the lowest layer that can own it. (`HasColor` owning both vocabulary *and* mapping is not a contradiction: colours are cross-surface, modal width is not.) No behaviour change; Pint clean across repeat runs, PHPStan `No errors`, core suite green.

### Removed
- **Breaking: `PollColumn::maxPolls()` and `::onComplete()` are gone — neither could be honoured.** `maxPolls()` advertised a safety cap and enforced nothing: a column cannot see how many times it has polled, and unlike a forms field it has no route to the host (`Column` has no `getLivewire()`), so the count would have to live in table state that no host ever kept. `onComplete()` had the mirror problem: without per-record polling memory it cannot tell "just finished" from "was already finished", so wiring it naively would have fired the callback on every render of a completed row. Building that memory is a seam, not a patch — and rather than half-build it or leave two fake knobs, both are removed along with `handlePollComplete()`. `stopWhen()` / `pollWhile()` / `stopOnComplete()` remain: those are conditions the column can actually evaluate. Docs (EN + CS) now say the cap does not exist and why.

- **`FileUpload` crop, resize and avatar are real — and they run before the upload.** `imageCropAspectRatio()`, `imageResizeTargetWidth()`, `imageResizeTargetHeight()` and `avatar()` were dead setters: a field configured to crop uploaded the untouched original. The picked image is now cropped to the ratio (from its centre) and fitted inside the target box **in the browser**, which is the entire point — resizing a 12 MP phone photo *after* it has been uploaded has already cost the user the upload. `avatar()` implies a 1:1 crop (an explicit ratio still wins, either call order) and a round preview. Deliberately **no new dependency**: a canvas crops and downscales in a few lines, and nothing in this API asks the user to drag a frame — `imageCropAspectRatio('16:9')` names a ratio, and that is what it delivers. An interactive cropper is the remaining delta and is the part that would cost a library. Care taken where it bites: a PNG stays lossless, an SVG passes through (no pixels to resample), a failed decode returns the original rather than losing the file, and nothing is ever upscaled. The processing path also avoids racing Livewire — it listens on its own input, so rather than swallowing and re-dispatching `change` (which would come down to listener order), the user picks into an input we own and only the finished file is placed into the `wire:model` one. Fields without processing keep their original single-input markup untouched. Verified in a real browser (`workbench/scripts/verify-image-upload.mjs`, 6/6): a 1000×1000 PNG came out 320×180 at 16:9, 23 478 B → 1 953 B.

- **`FileUpload` limits are now enforced, not just advertised.** `maxSize()` reached nothing but the hint under the dropzone — the field said "up to 5 MB" and then accepted anything, because no rule was ever derived from its config; `minSize()`/`maxFiles()`/`minFiles()` reached nothing at all. `FileUpload` now implements the existing `ProvidesImplicitValidationRules` contract (as `Radio` and `Select` already did), honouring that the same word means different things to Laravel: on a single upload `max:` is kilobytes of file, on a multiple upload the state is an array and `max:` is a count of items — pinned by a test, since mixing them would silently validate the wrong thing. **Known gap:** per-file size on a *multiple* upload needs `field.*` rules, which only the Repeater's resolver path emits today.

- **`Foundation\Contracts\DehydratesState` / `HydratesState` — the form save path finally has a seam.** A component could shape its value on the way *in* (`getStateType()` → `StateHydrator`) but not on the way *out*: `Dehydrator` resolves the **model's** cast and never consults the field. Two consumers had already worked around the gap, each inventing its own protocol — `SaveHandler` hardcoded `instanceof FileUpload` as save step 2.5, and `WithTable` duck-typed `method_exists($column, 'formatForSave')` in **three** places. Both now speak one named contract in core: `FileUpload` implements `DehydratesState` (its store-on-submit body moved out of `SaveHandler` unchanged), `TextInputColumn` implements both halves (`formatForSave()` / `formatAfterLoad()` are kept as deprecated aliases — unlike `native()` they *work*, so removing them would break real behaviour rather than a fiction), and `FormRuntime` applies `hydrateState()` after the cast. Two interfaces rather than one, because most components need a single direction and a forced no-op counterpart is noise. **`dehydrateState()` is only promised to be a pure function of its arguments, and the table no longer needs more than that.** `updateTableCell()` dehydrates twice by design — once without a record to pre-validate outside its transaction, once with the locked record inside it — but both passes now start from the state the client sent instead of the second consuming the first's output. "Pure" never implied "idempotent under self-composition", yet the old code required it: `TextInputColumn` survived only by accident (its number parsing is guarded by `is_string()`, which a second pass fails), while a user's `->beforeSave(fn ($v) => $v + 1)` was silently applied twice. **Trap the swap itself walked into, worth knowing before expressing any seam this way:** `method_exists()` fails loudly, `instanceof` fails *silently*. `WithTable` never imported `DehydratesState`, so `$column instanceof DehydratesState` resolved against its own namespace to `NyonCode\WireTable\Concerns\DehydratesState` — a class that does not exist, and `instanceof` against one neither autoloads nor throws, it returns `false`. Every editable cell quietly stopped trimming, casing, parsing numbers and running `beforeSave()`, writing the raw client string to the column; PHPStan and Pint were clean on it, and the suite was green because the tests asserted the column's method in isolation rather than the transform happening *through* the host. Both are now covered end-to-end, and the new [`api:instanceof`](scripts/verify-instanceof-imports.php) gate fails the build on any `instanceof` target that resolves to nothing (449 across `packages/*/src` today).

- **`DateTimePicker::format()` and `::timezone()` do something at last.** Both were dead — [`api:dead`](scripts/verify-dead-api.php) flagged them and nothing read them — because there was nowhere for them to act; the whole "Format" section of their docs configured values the field ignored. `format()` now shapes the value written to the model (it cannot drive the state: state *is* the widget's value, and a native `<input type="date">` parses only `Y-m-d`), and `timezone()` converts in **both** directions — inbound only would have written the shifted time straight back, silently moving it. Both are **opt-in**: unset, the value is stored exactly as the widget produced it. That guard is not decoration — the first implementation formatted unconditionally via `getFormat()`, which defaults to `config('wire-forms.date_format')` (`d.m.Y`), and would have made every existing field quietly start writing `09.03.2026` into a column holding `2026-03-09`. A test caught it. `timezone()` applies to `datetime` only: a bare date or time is a wall-clock value that a conversion would corrupt.

- **`DateTimePicker::displayFormat()` is honoured by the custom picker.** Also dead: the input always showed the raw state (`2026-03-09T14:05`). It now formats with PHP `date()` tokens (`9. 3. 2026 14:05`), parsed from the state string rather than through `Date()`, which would drag the browser's timezone into a value that carries none. A native input deliberately does not get it — its display format belongs to the browser and the user's locale.

- **Breaking: `fileAttachmentsDirectory()` is gone from both `TiptapEditor` and `RichEditor` — it configured an upload neither editor can do.** No view, Blade or JS ever read it: the Tiptap toolbar inserts an image by URL (`setImage({ src })`) and uploads nothing, and `RichEditor` has no upload path at all — so the setter named a directory for a feature that does not exist. `RichEditor`'s was the worse of the two: unlike Tiptap's it was **documented**, with its own "File Attachments" section promising an "upload directory for embedded images/files". Both are removed along with their getters, mirroring the `native()` decision — a fake knob is worse than no knob — and the docs section and API row went with them (EN + CS). A test on each class pins the absence so the setter cannot be reflexively re-added.

  Worth noting for whoever audits next: the api-docs gate could not have caught `RichEditor`'s, because the method *was* mentioned on its page. The gate knows "documented but absent" and "present but undocumented"; it cannot know a documented method does nothing. Every dead setter found so far shares one shape — **a public setter whose getter has no production consumer** — which is the signal a future check would need.

- **Breaking: `SelectColumn::native()` / `::isNative()` are gone — they were a no-op dressed as a switch.** The editable cell's view never branched on `isNative()`: it commits through `wireEditableCell` (`x-model` + commit-on-change) and has no binding for the shared combobox, so it has always rendered a browser-native `<select>` and `->native(false)` silently did nothing — while [`docs/table/columns/select.md`](docs/table/columns/select.md) advertised a whole "Native vs Styled" section promising it produced a "custom styled dropdown". Rather than keep a documented-but-fake toggle (or ship a half-real one), `SelectColumn` no longer uses `HasNativeControl` at all: the choice does not exist for this surface, so the API no longer pretends it does. `Column` is not `Macroable` and defines no `__call`, so a leftover `->native(false)` now fails loudly with `Error: Call to undefined method` instead of being quietly ignored — an intentional trade: a call that never did anything cannot break behaviour by being removed, only by being noticed. Docs rewritten in EN + CS to state what actually renders and point at `SelectFilter` (or a forms `Select` in an edit action) for a searchable dropdown, and two tests pin it: the cell renders a native `<select>`, and `SelectColumn` exposes no `native()`/`isNative()` (guarding against someone reflexively re-adding the concern).

- **The literal Tailwind hues are now first-class colors, no longer aliases of the semantic roles — and the palette gains adaptive `white`/`black`.** Since 1.8.1 the full palette resolved on every surface, but five raw hue names were folded into a semantic role: `blue`→primary, `green`/`emerald`→emerald, `yellow`/`amber`→amber, `red`→danger, `cyan`→info — so `->color('blue')` painted the re-themeable brand primary rather than an actual Tailwind blue, and there was no way to ask for a literal blue/green/yellow at all. `blue`, `green` and `yellow` are now **their own literal hues**, distinct from `primary` / `success`(emerald) / `warning`(amber); `red` and `cyan` gain their own `Foundation\Colors\Color` cases too (they render the same hue as `danger`/`info` but stay addressable by name), while only the true same-hue aliases remain (`emerald`→success, `amber`→warning, `secondary`→gray). The palette additionally gains the two **achromatic endpoints** `white` and `black`: Tailwind has no numeric `white`/`black` scale, so both resolve **adaptively** through the canonical resolvers — `black` is a dark ink/fill in light mode and flips to white in dark mode, `white` is the inverse — keeping them readable on both themes (on filled surfaces they are literal `bg-white`/`bg-black`; on text-only surfaces they flip via `dark:` variants; the modal-submit resolver uses `!text-gray-900` for `white` to beat its `text-white` base). All **17 `HasColor` resolvers** (`getSolidColorClasses` / `getOutlinedColorClasses` / `getGhostColorClasses` / `getIconButtonColorClasses` / `getBadgeColorClasses` / `getChoiceColorClasses` / `getTextColorClasses` / `getLinkColorClasses` / `getSolidBgClass` / `getSoftBgClass` / `getRowTintClasses` / `getGradientFillClasses` / `getFillTextClasses` / `getModalSubmitButtonClasses` / `getAlertColorClasses` / `getModalIconBgClass` / `getModalIconTextClass`) and the `Color` enum (new `Blue`/`Green`/`Red`/`Yellow`/`Cyan`/`White`/`Black` cases; `resolve()` maps the literal hues to themselves) were updated together. **Breaking (in theory only):** `Color::resolve('blue')` now returns `Color::Blue` instead of `Color::Primary` (and `red`→`Red`, etc.) — but `resolve()` has **no production consumer** (enum-driven color flows through `->value`, and downstream surfaces read the string), so no rendered output for the semantic roles changes; only callers who explicitly asked for `blue`/`green`/`yellow` now get the literal hue they named. Because a consuming app scans both package `views` **and** `src/**/*.php`, the new literal class strings are picked up automatically; the bar-chart `safelist.blade.php` (views-only builds) was extended with the new `yellow`/`white`/`black` gradient + accent-text classes and its `BarChartSafelistTest` `colorKeys` widened. Covered by rewritten alias assertions and new literal-hue / adaptive-endpoint coverage in `ColorTest`, `Concerns\HasColorTest` and `Actions\HasColorTest` (core/forms/table/integration suites green, PHPStan clean, Pint clean). The color swatch reference in [`docs/core/foundation/index.md`](docs/core/foundation/index.md) (new **Achromatic (adaptive)** swatch group + reworked role table and notes), the forms [`radio.md`](docs/forms/fields/radio.md) supported-colors list (EN + CS) and the wire-core boost guideline all track it.

- **Stacked (nested) action modals are now a *live frame stack*, not a suspend-snapshot — every layer stays a reactive form.** [1.10.1] made modals stack, but only the **top** modal was a live wire-forms instance; each parent was frozen into a `suspendedActions` snapshot and rendered as a dead, dimmed *card* (heading + description only), and a nested modal had **no way to write back** into the modal that opened it. The runtime is rearchitected onto a single ordered array of **live frames** — the standalone host's `public array $mountedActions`, the table's `modal.actions` `StateContainer` bag — where **every** open modal (top *and* each parent) is a fully bound, reactive wire-forms `Form` at its own depth-scoped state path (`mountedActions.{depth}.data` / `tableState.modal.actions.{depth}.data`). The crux is threading that per-depth `statePath` through `HasModal::getFormInstance()` / `getStepFormInstance()` so the `FormValidationResolver` prefixes field bindings **and** validation error keys per level automatically; the engine (`InteractsWithActions`) trades its suspend/resume seams for depth-addressed ones (`pushActionFrame` / `popActionFrame` / `getActionFrameState` / `writeActionFrameData` / `resolveActionForFrame` …), with the top-frame convenience (`getMountedActionState`, `resolveCurrentModalAction`, `getMountedActionModals`) resolved concretely from the stack. Rendering draws every parent as a dimmed, **`inert`** — but still *live* — form behind the active modal, so a value written into a parent is reflected behind the child at once; only the top modal is interactive (Filament-style), and a **single** scrim covers everything beneath it so a deep stack never darkens to black. `ModalStack::MAX_DEPTH` remains a runaway-re-entrancy guard, not a UX limit. The four-package suite is green, PHPStan/Pint clean, and the `workbench/scripts/verify-nested-modal.mjs` CDP driver passes 8/8 (live parent form behind, form data preserved across the stack, one scrim, `Escape` pops only the top). Documented in [`docs/core/actions/index.md`](docs/core/actions/index.md) → "Stacked (Nested) Modals" (EN + CS) and the wire-boost guidelines, with a live workbench preview at `/previews/actions-modal-stacking` (six configurations on a standalone `WithActions` host: basic stacking, create-and-select, deep `$setFrame`, inline `registerActions`, slide-over, and a stacked wizard — CDP-verified end to end). **This supersedes the suspend-stack from [1.10.1].**

- **`isActionModalVisible()` is the single source of truth for "a modal is open" (`= actionFrameCount() > 0`).** The rewrite briefly carried three overlapping representations (a per-frame `show`, a stable `open` flag, and the frame count); the per-frame `show` is gone, `open` is now only the client-side entangle mirror the active modal binds to, and the table dropped four duplicated resolver overrides (`resolveCurrentModalAction` / `regenerateModalConfig` / the two infolist resolvers) — the header-action nuance (its **form** builds from the live form-data bag, while config/infolist keep the record context) now lives in exactly one place, `InteractsWithActionForms::actionFormContext()`. Resolved `[action, context]` is memoized per request (`resolvedActionFrameCache`, cleared on push/pop/invalidate) so a render re-hydrates each frame's record only once instead of O(depth) times, and the dead `modal.action.*` legacy-property aliases were removed from `TableStateSchema`.

### Fixed
- **Deleting the last row on a page left the user stranded on an empty page instead of stepping back.** Standard length-aware pagination (`paginate()`) reports its total independently of the page it hands back, so once a delete on, say, page 3 removed the only row there, the stored page number still pointed at 3 and Laravel returned an empty result set — a blank table with working "previous" links but nothing on screen. Neither Livewire's `WithPagination` nor the paginator self-heals here; the table only ever reset the page to 1 on a *search/filter/sort/perPage* change, never after a data mutation. `WithTable` now owns a `clampPageToBounds()` that runs from the post-action hook (`afterActionExecuted()`, after `invalidateTable()`), so it fires for both a row `DeleteAction` and a bulk delete — anything through the action pipeline. When the current page is past `lastPage()` it re-anchors to the last populated page (dropping the cached empty result so the next render re-queries the right page), which walks back across *several* pages a bulk delete may have emptied at once. Only the length-aware (`standard`) mode is touched — `simple` and `cursor` have no total to clamp against, guarded both by a mode check and an `instanceof LengthAwarePaginator` guard once records are fetched — and page 1 (which always exists, even empty) and a delete that leaves rows on the page are both left alone. **Why this survived a green suite:** every existing pagination test set the page directly and asserted the query, never the browser round-trip of *delete-while-deep-in-the-pages*; caught by `PaginationClampAfterDeleteTest` (step-back on an emptied tail page, no move when rows remain, a bulk delete clamping past several emptied pages to page 1, page 1 untouched, and `simple` mode deliberately not clamped). Full table suite (1205), PHPStan and Pint green.

- **`CellUpdated` carried a null `oldValue` for the most common edit there is.** Of the five ways `updateTableCell()` could persist a value, four returned `'oldValue'` from the transaction and the fifth — the plain attribute write, the default path — did not. The post-transaction `$result['oldValue'] ?? null` then handed `null` to the event, so any listener reading the previous value got nothing from an ordinary inline edit while working fine for a pivot, a relation or a save callback. `EventDispatchTest` asserted `newValue` and never `oldValue`, which is how it survived; it asserts both now, and was checked to fail against the old behaviour.

- **An inline-edited record whose model renames `UPDATED_AT` was not optimistically locked at all.** Both edit hosts read `$record->updated_at` literally, so a model declaring `const UPDATED_AT = 'modified_at'` had no version — and a record with no version is not guarded, it is waved through. `RecordVersion::stamp()` goes through `getUpdatedAtColumn()`.

- **`Column::hidden(fn () => …)` silently did nothing — the column stayed visible.** `hidden()` accepted a Closure and stashed it in `$hiddenCallback`; `isHidden()` returned the plain `$hidden` bool and **nothing in the package ever read the callback**. So `->hidden(fn () => ! auth()->user()->isAdmin())` rendered the column to everyone. A previous audit (2026-06-23) fixed exactly this shape on `visible(Closure)`; the `hidden()` twin was missed.

  **The test suite had frozen the bug in place.** `ColumnConfigCoverageTest` asserted `->hidden(fn () => true)->isHidden()` was `false`, under a comment reading *"hidden() accepts a Closure (stored, not evaluated by isHidden)"* — someone noticed the Closure was dropped and pinned it as intended while chasing branch coverage. Covered ≠ correct. `Column` now composes the canonical `Foundation\Concerns\HasVisibility`, whose `isHidden()` evaluates, and the test asserts the fix.

- **A `BadgeColumn` or `IconColumn` over an ordinary JSON column took the whole table render down — the icon ladder is now `Foundation\Support\IconResolver` + `Foundation\Concerns\InteractsWithStateIcon`.** `getIconForState()` indexed its map with an unguarded `isset()`, and `isset($map[$array])` does not answer false — it throws `Cannot access offset of type array in isset or empty`. **No `icons()` call was needed to trigger it:** `isset([][$array])` throws just the same, so pointing either column at an `array`/`json`-cast attribute was enough to fatal out of `renderCell()`. `Column::formatValue()` carries a comment saying it was hardened for exactly this state "so a plain Column over them never fatals" — `TextColumn` survives it; the icon twins were missed. Two further drifts went with it: `IconEntry::icons(['x' => Icon::Pen])` leaked an `Icon` enum out of `getResolvedIcon(): ?string` (the same latent shape `PollColumn` had for colour, never reported), and `IconEntry` had no `iconUsing()` while both columns did.

  This is the icon twin of the colour consolidation below, and it mirrors it exactly: a `final`, dependency-free resolver owns the ladder (callback → `Icon` unwrap → scalar key behind an `is_scalar` guard → enum `HasIcon` contract → default), and the concern holds only configuration plus the same three hooks — `resolveStateIconOverride()` (`boolean()` mode), `resolveStateIconMap()` (an `Entry`'s `Closure` map) and `getDefaultStateIcon()`. **`->icon()` now means something on a stateful column:** it was dead on `BadgeColumn`/`IconColumn` (nothing read `getIcon()`; an unmapped state returned `null`) and is now the fallback, matching what `IconEntry` always did. `PollColumn::stateIcons()` is deliberately left alone — it is a record-aware, already-scalarised map, the twin of `stateColors()`, and is not vulnerable. Pinned by `IconResolverTest` (the ladder in isolation, both the array and object shapes) and `StateIconFatalTest`, which drives `renderCell()` rather than the resolver, because the resolver is not where it broke. Full suite (3709), PHPStan and Pint green.

- **`PollColumn` threw a `TypeError` out of `renderCell()` for a colour every other column accepts — the four "state → colour" resolvers are now one owner, `Foundation\Concerns\InteractsWithStateColor` + `Foundation\Support\StateColorResolver`.** `BadgeColumn`, `IconColumn`, `PollColumn` and `IconEntry` each re-encoded the same ladder (callback → `Color` unwrap → scalar key → map → enum `HasColor` contract → fallback), and the copies had drifted: `PollColumn`'s was the degraded one, missing both the `Color` unwrap and `EnumResolver::scalar()`. So `->colorUsing(fn () => Color::Success)` returned the enum out of a `: string` method and **took the whole table render down** (`PollColumn::make('status')->badge()->colorUsing(fn () => Color::Success)->renderCell($record)`), and an enum state indexed the map directly (`Cannot access offset of type X on array`). It had fallen out of the enum-cast consolidation (1.9) — the one column of the four with no test over `colors()`/`colorUsing()` and no workbench preview, so neither gate could see it. The resolver is a `final`, dependency-free class (testable on its own, per `AI_CODING_STANDARD.md`: no business logic in traits); the concern holds only configuration and three extension points — `resolveStateColorOverride()` (`boolean()` mode), `resolveStateColorMap()` (an `Entry`'s `Closure` map, evaluated against the record) and `getDefaultStateColor()`.

  Two behaviour changes fall out, both widening what already worked elsewhere. **`->color()` now means something on a stateful column:** it was dead on `BadgeColumn`/`IconColumn`/`PollColumn` (nothing read `getColor()`; an unmapped state hard-coded `'gray'`), and is now the fallback before `Color::Gray` — matching what `IconEntry` always did. And **`PollColumn` now honours an enum's `HasColor` contract through a render**, which it structurally could not: `getCurrentState()` flattens an enum to its scalar to key the class/icon/content maps, so colour resolution now takes the raw state instead (`getStateForColor()`), the way `BadgeColumn` and `IconColumn` already let an enum answer. `IconEntry` also stops leaking a `Color` enum out of `getResolvedColor(): ?string` when a `colors()` map holds one — the same latent bug as `PollColumn`'s, never reported. Pinned by `StateColorResolverTest` (the ladder in isolation) and `PollColumnStateColorTest`, whose last two cases drive the real Blade path rather than the resolver, because the resolver is not where it broke. Full suite (3670), PHPStan and Pint green; `/previews/table-overview` re-checked in the running app.

- **Every `colors()` / `icons()` example in the docs was keyed the wrong way round — a copy-paste would render a silently grey badge.** The maps are indexed by the **state** (`['active' => 'success']`), but every example wrote colour-to-state (`['success' => 'active']`), so `getColorForState('active')` found no key and fell through to grey; `icons()` had the same inversion, and `icon.md` additionally documented an array *value* (`'danger' => ['inactive', 'error']`) that the code never accepted. 32 entries across `badge.md`, `icon.md`, `poll.md`, `patterns.md`, `advanced.md`, `overview.md` and `getting-started.md`, in EN and CS. No gate could catch it — the method exists and the argument is still an array of strings, so reflection is satisfied while the reader gets the wrong output. A new semantic check in `verify-api-docs.php` closes that: colour and icon names are closed vocabularies, so it derives them from `Color::values()` and `DefaultIconSet::names()` (no hard-coded list) and fails when a map **key** is one of them — a key that is a colour cannot be a state. Verified to catch a re-introduced inversion, and to run over guides as well as class-reference pages (`getting-started.md` carries these examples too).

- **`DateTimePicker::timezone()` is now covered by a round trip through a real column** — `DateTimePickerTimezoneRoundTripTest`, on the MySQL/Postgres matrix. The existing tests only exercised the two halves in isolation; these save through an Eloquent `datetime` cast and read back, covering what the halves cannot: that a loaded value written back **does not drift** (the one-sided-conversion bug, asserted over three save cycles), that a summer-time offset is resolved per date rather than fixed, and that a date-only field keeps its calendar day. Verified with teeth, not just green: injecting the one-sided conversion fails 3 of the 6 cases. Run locally against MySQL 8 and Postgres 16 in containers, not only asserted to be matrix-eligible — the whole matrix scope passes on both (367 tests each).

  Correcting an earlier claim: it was said that SQLite "would happily pass a wrong implementation". **It does not** — the injected bug fails on SQLite too. The field converts in PHP and stores a plain string, so for a `dateTime` column the round trip is driver-independent; the matrix run still guards against a driver that coerces on write (a Postgres `timestamptz` would), but that claim overstated the case.

- **Czech docs anchors are readable again — `#rezimy`, not `#re-imy`.** `slugify()` lowercased bytes and then dropped everything outside `[a-z0-9]`, so a diacritic was **discarded rather than transliterated**: every Czech heading got a mangled, collision-prone id (`Režimy` → `re-imy`, `Souhrnná patička (agregáty)` → `souhrnn-pati-ka-agreg-ty`, `Volby času` → `volby-asu`) and the whole CS site linked to them. It now uses Laravel's own `Str::slug` — no `ext-intl` needed, which this repo does not require — and the 89 internal links that pointed at the old ids were remapped by computing both the old and new id for every heading, not by hand.

  The JS mirror in `verify-docs.mjs` was rewritten to follow `Str::slug` step for step, and the two are **asserted equivalent across all 1759 headings in the tree**. That check earned its keep immediately: a naive `[^a-z0-9]+ → '-'` mirror disagreed on 37 of them, because `Str::slug` *removes* punctuation before collapsing separators (`Date/Time Formatting` → `datetime-formatting`, not `date-time-formatting`). Left unnoticed, the gate would have quietly condemned working anchors and passed dead ones.

  **Breaking for deep links:** an external link to an old id (`#re-imy`) no longer resolves. Judged worth it — those ids were unreadable accidents nobody could have linked to deliberately, and nothing in the repo referenced one.

- **Four fluent setters that nothing read are now wired up — `ImageColumn::stacked()` / `stackLimit()` / `visibility()` and `SelectColumn::relationship()`.** All four configured state no caller ever consumed, so they were `native()`-class traps: fluent, documented, and inert. `ImageColumn` only ever rendered a single `<img>` from a plain Storage URL, so an array state is now a gallery — `stacked()` overlaps the images like avatars (`-space-x-2` + a separating ring, matching the infolist `ImageEntry` precedent), `stackLimit()` caps how many are drawn and summarises the rest as a `+N` chip, and a JSON array (as an `array`-cast column delivers it) is understood too. `visibility()` now decides how the URL is built: it **defaults to `'public'`** (previously `'protected'`, which nothing read) so every existing `->disk()` column keeps the exact URL it renders today, while any other value asks the disk to sign a temporary one, with a new `urlExpiry()` (default 5 min) — a driver that cannot sign, such as `local` without the temporary-url route, falls back to the plain URL rather than taking the table down with it. `SelectColumn::relationship()` set a relation name that no renderer read, so `->relationship('category', 'name')` produced an **empty** `<select>` while the docs promised it "loads options from a related model"; options are now loaded on the first cell render and memoized — the related list is identical for every row, so it costs **one query per render, not one per row** (pinned by a test counting queries across five rows), and an explicit `->options()` still wins. Covered by a new `ImageColumnGalleryTest` (gallery, JSON state, stacking, the `+N` cap, signed vs plain URLs, and the unsignable-driver fallback via a throwing mock disk) plus new `SelectColumnRelationshipLoadingTest` cases.

- **`ImageColumn` no longer mangles an inline `data:` URI into a storage path.** `resolveImageUrl()` gates "is this already a URL?" on `FILTER_VALIDATE_URL`, which **rejects** a data: URI — so an inline SVG or base64 image fell through to the storage branch and rendered `src="/storage/data:image/svg+xml,…"`, a guaranteed broken image. A `data:` source is now passed through untouched. Found while building the gallery preview: the browser reported all 28 images undecodable (`naturalWidth === 0`) even though every server-side assertion was green — the markup was right, the URL was not.

- **`PollColumn::stopWhen()` / `pollWhile()` were documented with the wrong argument — every example was a no-op.** The callbacks receive the **record** (`($this->stopWhen)($record, $this)`), but the docs showed `fn ($state) => $state === 'done'`, which compares an Eloquent model to a string: always false, so the column would poll forever. All four examples across EN + CS now pass `$record`, the API lines read `fn($record, $column) => bool`, and the previously undocumented `stopOnComplete()` shorthand is written up with a note about the argument.

- **A filter with no default never reached the server when rendered as a combobox — Livewire's `entangle()` silently no-ops on an undefined path.** `mountWithTable()` only seeded `tableState.filters.<name>` when the filter declared a `default()`, and `columnFilters.<name>` only for multi-select columns. That was invisible while filters rendered as native `<select>`s — `wire:model.live` *creates* the path on write — but a combobox binds via `$wire.entangle('tableState.filters.<name>.value')`, and Livewire bails out of entangle entirely when the property is `undefined` at render (`if (typeof … === 'undefined') { console.error('Livewire Entangle Error…'); return }`), so the picked option updated the Alpine label and **nothing else**: no roundtrip, no query, no console noise the user would see. Every *rendered* filter (and every filterable column) now gets a state slot at mount, holding its wrapped default or `null`; a null slot stays inactive everywhere (`apply()` ignores it, and it is not counted as an active filter or an indicator chip), and hidden filters are still only seeded when a default actually forces a value. This also fixes `SelectFilter::searchable()`, which has been quietly broken the same way since it started rendering the combobox. **Why this survived a green suite:** every server-side test sets filter state directly, so the one broken hop — browser → server — was the only thing never exercised; caught by driving the real preview over CDP (picking an option left all 4 rows on screen, while the native path filtered to 1). Covered by a new `WithTableQueryStringTest` case pinning the "every rendered filter has a slot" invariant.

- **Choosing an option in a filter's dropdown closed the whole Filters panel instead.** Both the table's Filters panel and the combobox inside it are teleported to `<body>` (so an ancestor's `overflow` can't clip them), which makes the inner panel a **sibling** of the outer one rather than a descendant — so Alpine's `@click.outside`, which tests plain DOM `contains()`, read a click on an option as "outside" the Filters panel and ran its `close()`. The panel collapsed mid-selection and left the option list stranded at the top-left of the viewport. The canonical dropdown primitive (`packages/core/resources/js/dropdown.js`) gained a `$clickedInside($event)` magic that walks the ancestor chain **through teleports** — hopping from a teleported subtree back to the `<template x-teleport>` it was cloned from via Alpine's `_x_teleportBack` link — so containment follows the nesting the author wrote rather than the flattened DOM. Applied to every teleported panel that can host another (`@click.outside="$clickedInside($event) || close()"`), it is a pure short-circuit guard: behaviour is unchanged when nothing is nested. Guarded against dist drift by `DropdownAssetTest`.

- **A `BelongsToSelect` relationship now actually receives the form's parent record — so `createOptionForm()` auto-creates the related model *and* relationship options auto-load.** `BelongsToSelect` resolves its related model by introspecting the `belongsTo` method on `$this->record`, which the field's docblock said was *"set by the form runtime"* — but nothing ever called `->record()`. As a result, through the real host flow both features silently no-op'd: `resolveRelationshipOptions()` returned `[]` (a relationship select with no manual `->options()` showed nothing) and `createOption()` returned `null` (so `->relationship('author', 'name')->createOptionForm([...])` without an explicit `createOptionUsing()` created nothing and selected nothing — Filament auto-creates here). `FormRuntime::prepare()` now propagates the form's `->model()` to every field exposing a `record()` setter (a Model instance as-is; a bare class string instantiated for relationship introspection) via a recursive schema walk that descends through layouts **and Repeater templates** — a Repeater is a `LayoutComponent`, so the record rides its template children into each per-item clone, which is what lets a relationship Select inside a repeater item auto-create too. Both the auto-create and the option-loading paths are covered by new `BelongsToRelationshipRecordTest` cases exercising the full Livewire host (relationship auto-create at top level and from inside a Repeater item, options loading, and the record dependency of `createOption()` itself).

- **A Select's `createOptionForm()` / `editOptionForm()` overlay opened from *inside* a stacked action modal no longer renders behind that modal.** The option overlay is a plain `<x-wire::modal>` at the base layer (`z-50`), but an action modal stack lives at `z-50 + depth·10` — so a "+ Create" affordance on a Select embedded in an action modal popped its form up *behind* the modal it was opened from (topmost element at centre-screen was the action modal, not the create form), leaving it unreachable. The overlay now reads the host's live `actionStackDepth()` (a new side-effect-free public accessor on `InteractsWithActions` — unlike `getMountedActionModals()` it rebuilds no forms, so it is safe to call mid-render from a field's own Blade) and layers itself one step above the top action frame via `ModalStack::zIndexForDepth()`; outside any action modal it stays on the base layer. The create/edit flow already resolved the frame-scoped field (`resolveFieldForAction()` searches the active modal form) and wrote back through `StateContainer::writeInto()`, so only the stacking z-index was wrong. Covered by new `SelectCreateOptionInModalTest` cases (frame-scoped resolution, write-back into the open frame, and the elevated z-index) and demonstrated on `/previews/actions-modal-stacking` (the depth-1 "Add note" modal now carries a create-enabled *assignee* Select).

- **A floating *panel* (Select/combobox list, date picker, tag list, action menu) opened from *inside* a stacked action modal no longer renders behind that modal.** The sibling of the option-overlay fix above, and the same root cause one layer down: the overlay that a Select's "+ Create" opens was lifted onto the action-frame layer, but the Select's **own dropdown panel** — the list you must reach *first* — was still stranded at its `z-50` class while the depth-1 modal around it sat at `z-60`, so the options rendered behind the modal that owned them. Teleporting every panel to `<body>` is what lets it escape an ancestor's `overflow` (a horizontally scrolling table, a modal's clipped body), but it also means the panel lands in the **root stacking context** — the wrapper it is teleported into is `position: static` and establishes no context of its own — where its class-level z-index competes directly against `ModalStack::zIndexForDepth()` and loses. The canonical `floatingAnchor()` primitive (`packages/core/resources/js/dropdown.js`, so every floating surface inherits it at once rather than each view re-encoding a z-index) now resolves the layer of the surface its **trigger** lives in and pins the panel one step above it: it walks the trigger's ancestors and takes the **outermost** explicit z-index rather than the nearest — a nearest-match for a trigger inside a modal's sticky header (`z-10`) would pin the panel *under* the modal — and the resolved layer is applied only when it **raises** the panel above the z-index its own view already gives it, so a trigger inside low-z page chrome can never drag its panel down. The offset is `+1`, never `+10` (`ModalStack::Z_INDEX_STEP`), so a panel clears its own modal but a modal opened on top of it still wins; the layer is re-asserted on every reposition because a Livewire morph strips the whole inline `style` attribute (absent from the server HTML) and would otherwise drop the panel back behind its modal on the next re-render. **Why this survived a green suite:** a buried panel still reports `offsetParent !== null` and still passes every server-side and naive DOM assertion — only a hit test at the panel's own coordinates catches it (`elementFromPoint` at the panel's centre returned the modal's sticky footer). Guarded by the new `workbench/scripts/verify-modal-layering.mjs` CDP driver (13/13 — panel outranks and is hit-testable inside a depth-1 modal, the create-option overlay above it, and no regression for page-level dropdowns, which keep their own layer with no inline override) and against dist drift by `DropdownAssetTest`.

- **A modal stacked over a *slide-over* (or any surface-type change up the stack) no longer renders off to the left edge and no longer closes when you click inside it.** The `<x-wire-modals::modal|slide-over|confirmation>` surfaces teleport to `<body>` via Alpine `x-teleport`; without a stable key, Livewire's morph reconciled the previously-active surface into the new one across a **type change** (slide-over → modal), collapsing the modal's flex-centering container so the panel became a direct child of the backdrop — pinned top-left, and clicks bubbling to the backdrop's close-on-click-away. Each teleported surface now carries a per-type `wire:key` (`wire-modal-modal` / `-slideover` / `-confirmation`) and each suspended parent shell a per-depth key, so morph never cross-reconciles differently-typed surfaces. (Browser-only; the stable `actionModalOpen`/`modal.open` visibility flag still prevents the separate Escape-closes-both morph-reset.)

- **A footer/action callback that mutates the stack — `$close()`, opening a nested modal, or `replaceMountedAction()` — is no longer fought by the auto-close step.** The "auto-close unless the callback opened a nested modal" guard compared frame **counts** (`actionFrameCount() <= $depthBefore`), which mis-fired two ways: a callback that *popped* its own frame (count `<` before) tripped a second close that removed the parent, and a callback that *replaced* the modal (pop + push, net-zero count) would have had its replacement immediately torn down. All three hosts (`InteractsWithActions::callModalFooterAction`, `WithActions::callMountedAction`, `WithTable::submitActionModal`) now compare a per-request **stack-mutation counter** (`actionStackVersion`, bumped on every push/pop): the modal auto-closes only when the callback left the stack completely untouched. Covered by regression tests for both the `$close()` and the `$replace(...)`-from-a-callback paths in each host.

- **`Action::registerActions()` now resolves for header and bulk actions too, not just row actions.** `matchRegisteredAction()` was generalized to the shared `BaseAction`, and `WithTable::findHeaderAction()` / `findBulkAction()` now recurse into registered nested actions (they previously did a flat name match), so a nested action declared inline on a header/bulk action and opened via `openHeaderActionModal()` / `openBulkActionModal()` resolves instead of silently no-oping.

- **A searchable Select inside a *table* action modal no longer pins to the top-left corner either.** The `wire-table` action-modal partial now preloads `wire-core::partials.floating-assets` on the table's initial render (same fix as the standalone host below), covering a table with no filters / column toggle / row context menu whose action modal contains a dropdown.

- Hardening from the same review pass: the standalone host no longer persists a raw Model inside a frame's `arguments` bag (`WithActions::mountAction` strips the record, which is already stored as a `{class,key}` descriptor); `getMountedActionModals()` keeps one entry per frame index-aligned with depth (a frame whose action vanished from the registry yields an empty config rather than shifting the array); `getValidationAttributes()` is threaded with the per-frame state path like its siblings; and the dead `ModalHostComponent::$showModel` prop was removed.

- **A searchable Select / floating dropdown inside a standalone `WithActions` action modal no longer pins to the top-left corner.** The floating-dropdown bundle (Alpine's `$float` magic, Floating UI) ships via `@assets`, but that directive sits inside the searchable-select partial — which, on a standalone `WithActions` host, first renders inside the teleported modal that only appears on the action roundtrip. Livewire does not inject a teleported `@assets` block in time, so the dropdown's `$float` was `undefined` (`TypeError: this.$float is not a function`) and the panel had no computed position. The core action modal-host view now `@include`s `wire-core::partials.floating-assets` once on the host's **initial** render (the host view is always present, even with no modal open), so the bundle is registered before any modal opens — no effect on wire-table, whose own dropdowns already load it on first paint.

- **Closing a nested modal no longer briefly hides the resuming parent (Alpine morph-reset).** The active modal element is reused across pushes/pops; binding its `wire:model`/entangle to a per-depth path (`…actions.{depth}.show`) changed the `x-data` text on every pop, forcing Alpine to re-initialise and reset the enter transition — so `Escape` on a child could flash the whole stack closed. The active modal now entangles a **stable** visibility flag (`actionModalOpen` / `tableState.modal.open`, managed by push/pop) instead, mirroring why the old single-slot `modal.action.show` worked. Caught only in the browser; verified fixed by the CDP driver (8/8).

## [1.10.2]

### Changed
- **Per-column header filters are now a placement of the canonical `Filter`, not a second filtering engine.** The header-filter machinery had grown into a parallel mini-API baked into `Column`: a `$filterType` string discriminator with **two** `match` maps (`applyFilterCondition()` for SQL + `renderFilter()` for the view), ~14 ad-hoc `$filter*` properties, and duplicated apply logic (`applyBooleanFilter` / `applyDateRangeFilter` / `applyNumberRangeFilter`) that re-implemented what `TernaryFilter` / `DateFilter` / `NumberRangeFilter` already did — a textbook violation of the repo's "one canonical owner per behavior / no parallel `match` maps" invariant. A column filter is now a **placement** of a canonical `Filter` in the header cell: `Column` holds a single `?Filter`, and `filterAsSelect()` / `filterAsMultiSelect()` / `filterAsDate()` / `filterAsDateRange()` / `filterAsNumberRange()` / `filterAsBoolean()` (plus `filterOperator()` / `filterSearchable()` / `filterPlaceholder()` / `filterDebounce()` / `filterUsing()`) become **thin, 100%-BC factories** over `TextFilter` / `SelectFilter` / `DateFilter` / `NumberRangeFilter` / `TernaryFilter` — the column owns *where* it renders and *which attribute* it targets, the `Filter` owns *how* it applies / renders / indicates / persists. The ~360-line duplicated engine (property bag + both `match` maps + the four `apply*` methods) is **deleted** from the hot `Column.php`; relation wrapping now has one owner (`Filter::applyToColumn()`); and the 7 inline header partials stay as a distinct UI surface but are repointed from `$column->getFilterX()` to `$filter->getX()` (view selection is polymorphic via `Filter::inlineView()`). Column filters are now **planned through the same `QueryPlanner`** as panel filters — each `Filter::toPlannerDefinitions()` emits a `FilterDefinition` (text → `LIKE` / comparison, select → `=`, multi-select → `IN`, number-range → `BETWEEN` with one-sided degradation), so join handling + column qualification are shared; the two types the planner can't express as one clause (date `whereDate`, boolean `= false OR IS NULL`) transparently fall back to the shared `Filter::apply()` via the existing `bypassesPlanner()` seam. **No public API is removed** — every `filterAs*` signature and behavior is preserved (header state still lives under `columnFilters.<name>`); a new `Column::filter(Filter)` / `getFilter()` is the canonical entry point for attaching a ready-made filter. Because header filters are now real `Filter` objects, they inherit for free: **authorization** (`->can()` / `->visible()` gate both render and apply), **indicator chips** (`getActiveColumnFilterIndicators()` / `removeColumnFilter()` render removable chips alongside panel-filter chips, sharing the new `filter-chip` partial), and **query-string persistence** (`Table::queryString()` tracks/seeds column filters under a `col_<column>` URL parameter — ranges use `col_<column>_min` / `_max`; dotted relation names are skipped as with panel filters). A new **`TextFilter`** (operator-aware substring/`LIKE` filter) is the engine behind `->filterable()` text filters and is also usable as a standalone panel filter. Covered by new `ColumnCanonicalFilterTest`, `CanonicalFilterPrimitivesTest`, `FilterInternalsCoverageTest`, extended `WithTableFilterIndicatorsTest` / `WithTableQueryStringTest`, and migrated `ColumnFilterCoverageTest` / `ColumnTest` — all four package suites green (table 1008 passing), PHPStan clean, and **every `packages/table/src/Filters/*` file at 100% line coverage**. Documented in [`docs/table/filters/column-level.md`](docs/table/filters/column-level.md), the new [`docs/table/filters/text.md`](docs/table/filters/text.md), [`docs/table/filters/index.md`](docs/table/filters/index.md) and [`docs/table/columns/editing.md`](docs/table/columns/editing.md) (EN + CS), the wire-boost guidelines, and an implementation plan under `architecture/plans/column-filter-canonical-unification.md`.

### Fixed
- **`FileUpload` uploads no longer get collapsed to a dead temp path when they pass through the table state container.** Root cause: `StateSerializer::serializeValue()` (used by `TableStateSynthesizer` to dehydrate the `StateContainer`) stringified any `Stringable` value — and `Illuminate\Http\UploadedFile` / Livewire's `TemporaryUploadedFile` are `Stringable` via `SplFileInfo::__toString()` (which returns the pathname). So a file living in action-modal form state (`modal.action.formData.*`) was cast to its raw `/tmp/phpXXX` path **before** Livewire's own file-upload dehydration ran, and Livewire's file synth never saw it — the upload was lost and a dead path persisted. `StateSerializer` now hands any `SplFileInfo` (file-upload object) straight through untouched so Livewire's `$dehydrateChild` handles it. Covered by a new `StateEngineTest` case (a file object is returned as-is, even nested deep in the state tree).
- **`FileUpload` no longer persists (or renders) a leaked raw upload path as if it were a stored file (defense-in-depth).** Even when a `FileUpload` value still reaches the save step as a bare **absolute** filesystem path — e.g. a raw PHP `$_FILES` tmp_name like `/tmp/phpA1B2C3` — `SaveHandler::storeFieldFiles()` used to treat any non-`UploadedFile` string as an already-stored path and write it straight to the model, so the DB ended up holding a dead temp path (the file is deleted at the end of its upload request). `FileUpload` now owns one canonical classifier, `isStoredReference()` — a legitimate stored value is a disk-relative path or a full URL, **never** an absolute filesystem path — used by `SaveHandler` (a leaked absolute path is now **rescued** onto the configured disk via the new `FileUpload::storeFileFromPath()` when the file still exists, or **dropped** when it is gone, instead of persisting the raw path), and by `FileUpload::getStoredFiles()` / `getFilePreviews()` (a leaked absolute path is never rendered as a stored file). Legitimate relative paths and URLs pass through unchanged. Covered by new `SaveHandlerTest` cases (gone temp path → null; existing path → rescued to a disk-relative path; multiple field filters the dead entry but keeps real paths) and `FieldTypesTest` cases (`isStoredReference` / `storeFileFromPath` / `getStoredFiles` / `getFilePreviews`).
- **Stacked modals: polished layering, a canonical z-index owner, and a depth cap (follow-up to the 1.10.1 stacking).** The z-index scale and safety cap now have one canonical owner — `Modals\ModalStack` (`BASE_Z_INDEX` / `Z_INDEX_STEP` / `MAX_DEPTH`, `zIndexForDepth()`) — instead of `50 + depth*10` hard-coded in Blade. Suspended parent shells now paint **no** backdrop of their own — the active modal draws a **single** full-viewport scrim — so stacking N levels no longer compounds into a near-black overlay; each suspended shell is `inert` + `aria-hidden` so keyboard and assistive tech skip it entirely; deeper parents progressively scale/lift for a "stacked-cards" depth cue; and opening is capped at `ModalStack::MAX_DEPTH` levels to bound pathological re-entrancy. Covered by a new `ModalStackTest` (z-index owner) plus `ModalStackingTest` / `ModalComponentRenderTest` cases (single scrim, inert shell, depth-cue transform, three-levels-deep pop-back, and the max-depth guard), and re-verified in a real browser via the `table-modal-nested` driver (single scrim, elevated z-index, `Escape` pops only the top).

## [1.10.1]

### Fixed
- **Opening an action from within an open modal no longer destroys the parent modal — modals now stack.** The action runtime was built around a **single** open modal at a time (one `mountedAction` bag in the standalone `WithActions` host, one `modal.action.*` slot in the table's `StateContainer`), so opening an action while a modal was already open **clobbered** the parent: its form state was silently discarded and it could never be returned to. Opening an action now **stacks** the new modal on top instead: the parent stays open, dimmed behind the new one, and closing the top modal (`Escape` / close button / backdrop / a footer action that closes) pops just that level and **resumes the parent with its form data intact** — the last close clears the stack. There is **no new public API**: any callback that receives the host `$component` (a `ModalFooterAction`, a field action, an infolist action) can call `$component->mountAction(...)` (standalone) or `$component->openActionModal(...)` / `openBulkActionModal()` / `openHeaderActionModal()` (table) and it just stacks; a footer action that opens a nested modal is **not** auto-closed afterwards (a depth guard skips the close when the callback pushed a level). Implemented as a **suspend-stack** that leaves the existing single active-slot machinery untouched (the active modal is the top of the stack) and adds a stack of *suspended* parent frames: new engine seams on `InteractsWithActions` (`suspendCurrentAction` / `resumeSuspendedAction` / `suspendedActionCount` / `getSuspendedActionModals` + `suspendActiveActionIfOpen()`, with a resume-aware `closeMountedAction()`), so **the form `statePath` / validation / binding layer is unchanged**. The standalone host stores suspended frames in `public array $suspendedActions` with records reduced to serializable `{class, key}` descriptors (re-resolved by key, since Livewire does not reliably serialize Eloquent models nested in arrays); the table host stores them under `modal.suspended` in the `StateContainer` (record re-resolved from `recordKey` via the query) and seeds it in `TableStateSchema::defaults`. Rendering draws each suspended parent as a dimmed, inert shell (`wire-core::modals.suspended`, `pointer-events-none`) behind the active modal, and the new `:z-index` prop on the `Modal` / `SlideOver` / `Confirmation` components layers each level by depth (`50 + depth*10`); only the top modal binds `Escape`/click-away. Covered by new `ModalStackingTest` suites (standalone forms host + table host: stack push, parent resume on close, per-level form-data preservation, suspended-modal exposure, footer-action-keeps-nested-open) and `ModalComponentRenderTest` cases (the `z-index` prop and the suspended-shell partial), with the full four-package suite green; verified in a real browser via a new `table-modal-nested` preview + `workbench/scripts/verify-nested-modal.mjs` CDP driver (nested modal on top, dimmed parent behind at the correct z-index, `Escape` pops only the top, parent form value preserved across the round-trip). Documented in [`docs/core/actions/index.md`](docs/core/actions/index.md) → "Stacked (Nested) Modals" (EN + CS) and the wire-boost guidelines.

## [1.10.0]

### Added
- **User-level browser-testing selectors + render-loop optimization for the table.** **Every** active part of the table now carries a stable `data-testid` (with an accessible name/role where the control is icon-only), so [Pest v4 Browser Testing](https://pestphp.com/docs/browser-testing) can target it at the user level instead of via brittle CSS — the search box, table-filters trigger + reset + active-filter chips, column picker, page-size selector, pagination (prev/next/numbered), sortable headers, per-column filter cells, body cells (+ `data-column`), inline-edit cells, rows (+ `data-row-key`, plus the mobile `table-card`), select-all / per-row / per-card checkboxes (`role="checkbox"` + `aria-label`), sub-row expanders (`aria-expanded`), the bulk bar + deselect, and **every** action surface: `action-{name}` (row), `header-action-{name}`, `bulk-action-{name}` and `menu-action-{name}` (context-menu / action-group items), all with `aria-label` (the core `Action` button, the table action view, the header/bulk action views and the dropdown-item view were all tagged, so form/standalone actions get it too). Actions and filter options stay reachable by visible text. Alongside this, the render hot loop was optimized: the column-static getters (`getAlignmentClass`, `getResponsiveClasses`, `shouldWrap`, `isEditable`, `hasResponsiveDisplay`) are now resolved **once per column** into a `$columnMeta` map reused by the header and every body cell, instead of being re-called for every cell (N rows × M columns → M). **The same convention was then rolled out across the whole shared UI** (audited in three parallel passes), so an end-to-end flow is mappable, not just the table: every wire-forms field gets a `form-field-{statePath}` container (+ `data-field`) plus per-type control hooks (`form-toggle-{path}`, `form-repeater-{path}-add|remove-{i}`, `form-file-{path}-remove-{i}`, `form-checklist-{path}-select-all`, `form-tags-{path}-remove-{i}`, `form-keyvalue-{path}-add`, `form-datetime-{path}-trigger`, `form-button-{path}`, field/hint actions); the canonical searchable combobox (forms Select + table filters) gets `select-trigger` / `select-search` / `select-option-{value}` / `select-clear`; modal chrome gets `modal-close` / `slide-over-close` / `modal-cancel` / `modal-submit` / `modal-back` / `modal-next` / `confirmation-confirm` / `confirmation-cancel` / `modal-footer-action-{name}`; layout gets `wizard-step-{i}` / `wizard-back` / `wizard-next` / `tab-{i}` / `section-toggle` / `callout-dismiss`; toasts get `toast-dismiss` / `toast-action-{i}` / `toast-expand`; infolist actions get `infolist-action-{name}`; and the sortable drag handle gets `sortable-handle` (`role="button"` + `aria-label`). The rollout goes all the way down to the **granular micro-controls**, following the convention `form-{type}-{statePath}` with sub-controls appending `-{action|value|index}`: the date-time picker's month nav / calendar days / hour-minute-second steppers / clear / done (`form-datetime-{path}-…`), colour-picker swatches (`form-color-{path}-swatch-{color}`), rating stars (`form-rating-{path}-star-{n}`), OTP digit boxes (`form-otp-{path}-{i}`), individual radio / checkbox / checkbox-list options (`form-radio-{path}-{value}`, `form-checkbox-{path}`, `form-checklist-{path}-{value}`), sliders (`form-slider-{path}`), and the markdown/rich/tiptap editor toolbar buttons + tabs + body (`form-editor-{path}-…`) — each carries a `data-testid` (dynamic ones bound per value/index) so even a single star or calendar day is addressable. The full selector reference (all surfaces + the naming convention) is tabulated in the docs. Covered by a `TableTestHooksTest` and a new `FormTestHooksTest` (asserting field containers, per-type controls AND the micro-controls render), with all four package suites (core/forms/table/sortable) green, plus a real-browser check that every hook is queryable in the live previews; documented in [`docs/table/advanced.md`](docs/table/advanced.md) → "Browser Testing Selectors" (EN + CS) with a ready Pest Browser example.
- **Multi-select column filter — `Column::filterAsMultiSelect()`.** Per-column header filters covered text, single-select, date, date-range, number-range and boolean, but there was no way to filter a column by **several** values at once — even though `applyFilterCondition()` already did a `whereIn` for array values, no API or UI exposed it. `filterAsMultiSelect(array|string $options, ?string $placeholder)` adds it, matching **any** of the chosen values (`whereIn`); an empty selection constrains nothing. Options accept an array or an enum class (shared `EnumResolver`). Because Livewire only treats header checkboxes as an array group when the bound value is already an array, `mountWithTable()` now **seeds each multi-select column filter's `columnFilters.<name>` state to `[]`** — without which the second pick would replace the first instead of adding (a bug caught only in the browser). Covered by new `ColumnFilterCoverageTest` cases (config, `whereIn` apply + empty-selection skip, checkbox render) and a `WithTableMultiSelectFilterTest` (mount seeds `[]`, `whereIn` row filtering, empty = all rows), plus a real-browser CDP run (open the dropdown, tick two roles → table narrows via `whereIn` with the panel staying open across the live roundtrip, count in the trigger, clearing restores all rows); a live demo lives at `/previews/table-column-filters`, documented in [`docs/table/columns/editing.md`](docs/table/columns/editing.md) (EN + CS). Both `filterAsSelect` and `filterAsMultiSelect` now render the **canonical searchable combobox** (`wire-core::partials.searchable-select`, the same owner used by the wire-forms `Select` and the table `SelectFilter`) rather than a native `<select>` / bespoke dropdown, so a column select filter gains an in-panel **search** for free (on by default; `Column::filterSearchable(false)` opts out) and looks identical to a form Select. The rest of the header-filter controls (text, boolean, date, number-range) were unified onto one canonical style owner — **`Support\FilterControl::classes()`** — that mirrors the **wire-forms field look** (same border, shadow, background, text size, hover and focus ring as `TextInput`), so the whole filter row reads like the rest of the form UI instead of a mix of native and custom widgets. (Multi-select column filters seed their `columnFilters.<name>` state to `[]` on mount so the combobox's array entangle binds cleanly.)
- **Right-click row context menu — `Table::rowContextMenu([...actions])`.** Power users can now right-click a row to open a menu of actions pinned at the cursor, a shortcut alongside the actions column. The menu's actions are declared **separately** from `->actions()` — an explicit dedicated list, not an implicit mirror of the row toolbar (pass the same objects to match) — and render through the exact menu-item markup of the action-group dropdown (`Action::renderForDropdown()`), so only **visible/authorized** actions appear, action groups are flattened in, and a row with no visible action renders no menu. A new canonical **`wireContextMenu`** Alpine factory (shipped in the pre-built `wire-core-dropdown.js` bundle, loaded via the existing `@assets` floating-assets `<script src>`) pins a teleported `position: fixed` panel at the pointer and clamps it inside the viewport; a module-level guard keeps **only one menu open at a time** (right-clicking another row closes the previous); it closes on outside-click, `Escape`, scroll, or after choosing an action (which runs normally, e.g. opening its modal). The per-row `<template x-teleport>` is a valid script-supporting child of `<tr>`, so no markup is duplicated. Desktop pointer feature (touch devices have no context menu — the actions column remains). Covered by a new `RowContextMenuTest` (dedicated-actions gating, separation from the toolbar actions, menu-HTML incl. hidden-action omission, action-group flattening, empty-when-unconfigured, and render wiring on/off) plus a `DropdownAssetTest` bundle-registration assertion and a real-browser CDP run (right-click opens the dedicated actions at the cursor, single-open across rows, viewport-clamped, choosing/Escape closes, no JS errors); documented in [`docs/table/advanced.md`](docs/table/advanced.md) (EN + CS).
- **Per-user column layout memory — `Table::rememberColumns()`, driver-based.** Toggling columns previously lived only for the component's lifetime (a full page reload reset the layout), so a user's chosen columns never stuck. `Table::rememberColumns('key')` now loads the current user's saved hidden-column set on mount and persists it on every toggle, scoped to `auth()->user()` — **one key serves every user**, so it scales to any number of tables (distinct keys) and users. Where it is stored is a pluggable **`TablePreferenceDriver`** selected in `config('wire-table.preferences')`: `null` (the default — no persistence), `session` (no migration), or `database` (a `table_preferences` row per user+table; publish `--tag="wire-table::migrations"` and migrate — the migration is publish-only, never auto-run). A `TablePreferenceManager` resolves the driver (per-table `Table::preferenceDriver()` override > global default, with a separate `guest` driver so a DB-backed default still falls back to per-session memory for visitors); a stored column that no longer exists is dropped on load, and a "Reset columns" control in the picker clears the saved layout (`resetColumns()`). Covered by a new `TablePreferencesTest` (18 cases: fluent API, manager resolution incl. guest/override/swap/unknown-alias fallback, all three drivers' load/save/forget + scoping, mount-load over defaults, stale-column pruning, toggle-persist, reset-forget, a fresh-mount round-trip, and the reset control's render gating), plus a real-browser CDP check of the toggle persisting across a page reload and the reset restoring defaults; documented in [`docs/table/advanced.md`](docs/table/advanced.md) (EN + CS).
- **Conditional whole-row coloring — `Table::rowColor()` and a Closure-aware `Table::rowClass()`.** Painting a row by a per-record condition previously meant hand-writing background utilities in a `rowClass()` Closure — except `rowClass()` only accepted a static `string` and `getRowClass()` never invoked a Closure, so the documented dynamic-class example did not actually work. `Table::rowColor(string|Closure|null)` now tints an entire row with a semantic role or raw Tailwind hue (`danger`, `warning`, `success`, `primary`, `gray`, … or any hue), resolved through a new canonical **`HasColor::getRowTintClasses()`** owner — the lightest `-50`/translucent-dark tint with a matching same-hue hover, so a tinted row reads cleanly and drops the neutral hover + zebra striping it would clash with (return `null` from the Closure for no tint). `Table::rowClass(string|Closure|null)` was widened so its Closure actually resolves per record (the record is passed in), for arbitrary utilities (font weight, ring, opacity) layered on top of a tint. Both compose into one `Table::getRowClasses($record, $rowIndex)` consumed by the row view, keeping the Blade free of layered conditionals. Covered by new `TableTest` cases (static + Closure resolution, empty-string = no tint, tint suppresses hover/striping, tint + custom class, unknown-color gray fallback) and `HasColorTest` (row tint across the full palette), plus a real-browser CDP check of the rendered tints; a live demo lives at `/previews/table-row-color`, documented in [`docs/table/overview.md`](docs/table/overview.md) (EN + CS).
- **`BarChartWidget::verticalLabels()` — rotate each bar's label vertically beside it.** Long category labels (e.g. package names) truncated or overflowed under/above the bars. `verticalLabels()` moves each bar's label out of the header/caption to a rotated caption (reading bottom-to-top) beside its bar, so long names fit; the value/percentage stays in place. Opt-in and vertical-charts only (finance + system); the horizontal layout is unchanged. Covered by `BarChartWidgetTest` (default off / toggle + rotated render on both vertical variants + horizontal-by-default); documented in [`docs/core/widgets/index.md`](docs/core/widgets/index.md) (EN + CS).
- **Named repeater items — `Repeater::itemLabel()`.** Repeater item blocks were headed only by their number (`#1`, `#2`), which makes a collapsed list of items hard to tell apart. `itemLabel(string|Closure|null)` shows a name next to the number, either static or derived from the item's state via a closure (`fn(array $state, int $index): ?string`) — e.g. `->itemLabel(fn ($state) => $state['name'] ?? null)` renders "#1 Ada". The label re-renders on the item's reactive cycle, so pairing it with a `->live()` field updates it as the user types. Covered by `RepeaterTest` (static/closure/null resolution) and a `RepeaterReactivityTest` render case; documented in [`docs/forms/fields/repeater.md`](docs/forms/fields/repeater.md) (EN + CS).
- **`FileUpload` now actually stores uploads — orphan-free, on submit — and merges them with existing files.** Uploads previously never reached the server: the field only client-previewed the picked `File` via Alpine, and no host composed Livewire's file-upload machinery, so nothing was ever persisted. `InteractsWithFileUploads` now composes `Livewire\WithFileUploads` (so `wire:model` file inputs upload for real) and, via the `updated`/`updating` lifecycle hooks, folds each finished upload into the field state as a **pending** `TemporaryUploadedFile` — a **multiple** field appends to whatever was already there (existing paths + earlier pending uploads, captured in `updating`), a **single** field keeps the newest. Files are moved to permanent storage only on **save**: a new `SaveHandler` step walks the schema, and for each `FileUpload` calls `FileUpload::storeUploadedFile()` (honouring `disk()`/`directory()`/`visibility()`/`preserveFilenames()`), dehydrating a single field to one path and a multiple field to an array while keeping already-stored paths — so an abandoned form leaves nothing behind (the temporary upload expires on its own). The field is resolved from the changed state path via `Form::findComponentByStatePath()`, so it works in standalone form hosts and table/form action modals alike; the Blade view renders both stored paths and pending uploads (image previews via disk URL / `temporaryUrl()`, a "Pending upload" label, and index-based removal). Covered by `FieldTypesTest` (`storeUploadedFile` + `preserveFilenames`), `WithFormsTraitTest` (merge stays pending; index removal), and `SaveHandlerTest` (single store, multiple merge, no-upload → null) with `Storage::fake`, plus a real-browser CDP upload round-trip.
  - **`FileUpload` now displays already-stored files, with a per-file remove control.** The field's Alpine view only tracked freshly-selected `File` objects, so editing a record that already had a stored path (or an array of paths) showed *nothing* — the existing upload was invisible and un-removable. `FileUpload::getStoredFiles($state)` now turns the bound state into displayable descriptors (`path`/`url`/`name`/`isImage`), skipping transient `TemporaryUploadedFile` instances and empties and resolving each path to a URL through the configured `disk()` (a value that is already a full URL passes through) — reusing the `ImageColumn` resolution pattern. The Blade view renders those existing files below the drop zone (thumbnail for images, document icon otherwise, a link, and an `×`), separate from the client-side preview of new uploads. Removal is backed by a new canonical host trait **`InteractsWithFileUploads::removeUploadedFile($statePath, $path)`** — composed into every form host (`WithForms`, form/table action modals via `WithActions`/`WithTable`), mirroring `InteractsWithRepeaters` and writing through `StateContainer::writeInto()` so it works inside table action modals too — which drops the path from form state (the physical file is left untouched); `->deletable(false)` renders stored files read-only. Covered by new `FieldTypesTest` cases (deletable toggle, array/single/skip/full-URL descriptors) and `WithFormsTraitTest` host cases (remove from a multiple field, clear a single string path, ignore an absent path), plus a real-browser CDP check of the render + remove round-trip; documented in [`docs/forms/fields/file-upload.md`](docs/forms/fields/file-upload.md) (EN + CS).
  - **Toast notifications gained a countdown bar, action buttons, persistence, a collapsible stack, and a max-visible cap.** `<x-wire-notifications::toast-container />` now renders a per-toast **countdown bar** that depletes toward auto-dismiss and **pauses (with the timer) on hover** — driven by a single `requestAnimationFrame` loop rather than per-toast `setTimeout`s. New container props: `progress` (bar on/off, default on), `stack` (collapse toasts into a pile that fans out on hover; direction from `topAnchored()`), and `max` (cap visible toasts, overflow into a clickable "+N more" pill). The container is now an `aria-live="polite"` region (error toasts `role="alert"`) and honors `prefers-reduced-motion` (no collapse/fan-out, transitions off). `Notification` gained `->persistent()` (sticky: `duration 0`, no bar) and `->action('Undo', 'event')` / `->action(NotificationAction::make(...))` / `->actions([...])`; the new immutable **`NotificationAction`** value object (`Notifications\NotificationAction`: `make(label, event)`, `->payload()`, `->color()`, `->keepOpen()`) renders a toast button that runs `Livewire.dispatch(event, payload)` on click, which the host listens for with `#[On(event)]`. Covered by new `NotificationTest`/`CurrentComponentDriverTest` cases and a real-browser CDP check; a live demo lives at `/previews/core-toasts`, documented in [`docs/core/notifications/index.md`](docs/core/notifications/index.md) (EN + CS).

### Fixed
- **Editable `ToggleColumn`/`SelectColumn` cells now update optimistically, and a per-record disabled cell can no longer be written by a forged request.** `updateTableCell()` calls `skipRender()` so the table is not re-rendered (a DOM morph destroys Alpine cell state), which requires each editable cell to switch its own appearance client-side. `TextInputColumn` did this; `ToggleColumn` was a plain `wire:click` and `SelectColumn` a plain `wire:change`, so a toggle's visual only caught up after a reload/poll and neither participated in optimistic-locking or error rollback. All three inline-editable cells now share one canonical Alpine component — **`wireEditableCell`** (shipped in the pre-built `wire-core-dropdown.js` bundle, loaded via the existing `@assets` floating-assets `<script src>` so it survives Livewire morphs and strict CSP) — which flips the cell optimistically, calls `$wire.updateTableCell(...)` with the row's version, rolls back to the last server-confirmed value on failure, adopts the server's value on an optimistic-lock conflict and surfaces the conflict/error message **inline on the cell itself** (a red state on toggle/select/text — no toast or `NotificationManager` setup required; opt in to *also* raise a toast for conflicts with `Table::notifyEditConflicts()`), and reconciles via a `MutationObserver` on `data-server-value`/`data-record-version` when polling refreshes the row. `TextInputColumn`'s editable cell was migrated onto the same base (its live validation / save-on-blur/enter / escape-to-revert now layer on top). **Security:** `ToggleColumn` and `SelectColumn` gained a server-side `canEdit(Model $record)` guard (consulted by `updateTableCell`) so a per-record `disabled()` cell is rejected on the server, not just hidden client-side — record identity is passed via `data-*` attributes rather than interpolated into JS. Covered by a new `WithTableInteractionsTest` case (forged edit to a disabled toggle/select is rejected and does not write; an enabled record still saves), an updated `ColumnPartialRenderTest`, a `DropdownAssetTest` bundle-registration assertion, and a real-browser CDP run (optimistic flip before the server responds, save confirmation, conflict rollback, no JS errors).

### Changed
- **Notifications resolve the active Livewire component themselves — no more threading `$this`, and the default driver carries the full payload.** Producers used to pass the component into every send (`NotificationManager::send($n, $driver, $this)`) so a driver could `dispatch()` a browser event; forget it and the live toast silently never fired. The built-in default is now **`CurrentComponentDriver`** — a decorator that resolves the currently rendering component via `Livewire::current()` and delegates to a wrapped `SessionDriver` — so `NotificationManager::send($n)`, `InteractsWithNotifications::notify()`, `WithTable::sendNotification()`, and `InteractsWithActions::sendActionNotification()` all drop the `$this` argument. `SessionDriver` was also changed to dispatch the **full** `Notification::toArray()` payload (previously only `type`+`message`), so titles, durations, and the new toast actions survive the server round-trip without switching to `LivewireEventDriver`. Fully backwards compatible for callers (the `$livewireComponent` argument still exists and wins when passed); a custom component-dependent driver used directly can be wrapped in `CurrentComponentDriver` for the same auto-resolution. Covered by `Livewire::test(...)->assertDispatched(...)` cases across core/table/forms.

## [1.9.1]

### Added
- **Forms self-seed their initial state from the schema — `->default()` now actually applies, and array fields never collapse.** A form field's `->default()` was settable (inherited from `Foundation\Concerns\HasDefault`) but nothing consumed it, so the documented `TextInput::make('status')->default('draft')` silently did nothing; worse, array-backed fields (`CheckboxList`, `Tags`, `KeyValue`, multi-`Select`) whose key was absent from the fill data started as a missing/null value, which makes Livewire collapse grouped array inputs into one shared value (checking one checks all) — the reason action forms had to hand-list every field in `fillFormUsing`. Fields now declare a type-correct **blank** via the new `Field::getBlankState()` (derived from `getStateType()`: `array → []`, `bool → false`, else `null`), and `Form`/`FormRuntime` expose `getInitialState()` — a schema walk seeding a key for every field (and top-level `Repeater`) with its `->default()` when set, otherwise its blank. `Form::fill()` now layers this seed **under** the incoming data with a union merge, so the seed only fills genuinely-absent keys: defaults apply in create mode and to new/virtual fields, and a record's persisted value — **even an intentional `null`** — is never overwritten. Action modals route through the same canonical seed: `HasModal::getFormDefaults()` returns the form's `getInitialState()` with `fillFormUsing` overrides on top (via a new side-effect-free `resolveFormForSeeding()` that never mutates the instance that later renders), so the old "run `fillFormUsing` even without context so `CheckboxList` gets an array" workaround is gone — array fields are seeded structurally whether or not `fillFormUsing` is set. Covered by new `FormRuntimeTest` cases (blank/default/array seeding, layout descent + top-level repeater seeding, create-mode fill, intentional-null preservation, caller-wins) and `HasModalTest` cases (schema seed with/without `fillFormUsing`, closure/array/no-form resolution); documented in [`docs/forms/fields/index.md`](docs/forms/fields/index.md) (EN + CS).

### Fixed
- **Teleported floating panels no longer flash open on page load.** Every floating dropdown is rendered inside `<template x-teleport="body">` and hidden with `x-show` + `x-cloak`. Because the panel is cloned into `<body>` and made visible *before* Alpine evaluates `x-show` (and the global `[x-cloak]{display:none}` rule does not reliably cover freshly teleported nodes), the open panel briefly painted in the top-left corner on load / Livewire re-render before snapping shut. Each panel now also carries an inline `style="display: none;"` — which the browser honors immediately regardless of CSS/JS timing, and which Alpine's `x-show` overrides the moment the panel should open — closing the flash. Applied to the generic `<x-wire::dropdown>` (`wire-core::foundation.dropdown`), the action-group menu, the bar-chart widget menu and the table column-toggle + filter panels; and now **also** to the three panels the first pass missed — the shared searchable-select (`wire-core::partials.searchable-select`, so `Select` / `BelongsToSelect` / table `SelectFilter`), the forms `Tags` suggestion list and the `DateTimePicker` calendar — which previously had no `x-cloak` on the panel at all and so were the most exposed. The same guard is applied to the teleported **modal / slide-over / confirmation** overlays (`wire-core::modals.*`), whose root `x-show`/`x-cloak` wrapper (backdrop + panel) could flash the same way — hiding the root keeps every child inert until Alpine opens it. Purely presentational; no behavioral or API change.

## [1.9.0]

### Added
- **Optimistic locking for forms — `Form::optimisticLock()`.** Concurrent edits could silently overwrite each other: two users open the same record, both save, and the second save clobbers the first with no warning — the worst class of data loss in ERP/MES workflows. `Form::optimisticLock(string $column = 'updated_at')` opts a form into a version check: the lock column's raw value is captured when the form is filled from the record and carried through the Livewire round trip, and on save the **authoritative current database value is re-read**; if it no longer matches the captured baseline (someone else saved — or deleted — the record in the meantime) the save is aborted with a `WireForms\Forms\Runtime\StaleModelException` plus a conflict notification (`wire-forms::messages.stale`) instead of overwriting the newer data. Works with a timestamp or any integer/version column; opt-in and fully backwards compatible (no lock unless called). The guard runs only in update mode and fails open when no baseline was captured (e.g. `->model()` set after `->fill()` — set the model first). Covered by `OptimisticLockTest` (happy path, concurrent-change conflict, opt-in control, custom version column, fail-open, bound/unbound conflict notification).
- **Per-record cell visibility — `Column::visibleForRecord()`.** Column visibility (`->hidden()` / `->visible()` / `->authorize()` / `->permission()`) is *structural* — evaluated once, without a record, deciding whether the column exists in the table at all (it also drives the header, column toggle and export, and is memoized once per parent for sub-rows). To hide or **redact a single cell per row** — e.g. show `salary`/`margin` only on records the user may see — the base `Column` gains `->visibleForRecord(fn ($record) => bool)`, consulted at cell render *alongside* the structural check: a denied cell renders empty while the column keeps its place in every other row. It is deliberately a separate closure rather than folded into `canView()`/`authorizeUsing()`, which would misfire structurally with a null record. Wired across the whole column family (text, badge, boolean, icon, image, poll, select, toggle, text-input, split incl. its child columns, and stacked — which also gained the structural `canView()` guard it was missing). `ButtonColumn::visibleWhen()` becomes a backwards-compatible alias for it (one canonical owner). Covered by `ColumnVisibleForRecordTest`; documented in [`docs/table/columns/index.md`](docs/table/columns/index.md).

### Fixed
- **A remotely-searched combobox selection keeps its label after being picked.** In remote-search mode (`Select::getSearchResultsUsing()` / `BelongsToSelect`), choosing an option went blank: the shared `wire-core::partials.searchable-select` reset `search` to `''` on select, which fired the `search` watcher → `fetchRemote('')` → the server returned nothing for the empty term, so `options` was rebuilt from `initialOptions` alone. Because the just-chosen option existed only in the transient remote results (and Alpine never re-reads the render-time `x-data` seed across a Livewire morph — the same constraint behind `upsertOption`), `selectedLabel`/`isSelected`, which read purely from `options`, lost the choice and the trigger fell back to the placeholder — most visibly for a value picked in a fresh create/action modal (an existing record's label survives because the view seeds it via `getSelectedOptionLabels()`). `select()` now persists the chosen option into `initialOptions` **before** resetting the search (new `persistSelectedOption()` helper, mirroring `upsertOption` and the server-side seed), in both the single branch and when a value is *added* in the multiple branch — so the label survives the post-select `fetchRemote('')` and every subsequent remote search. One canonical owner, so the base `Select`, `BelongsToSelect` and the table `SelectFilter` all inherit the fix; non-remote selects are unaffected (no `search` watcher, `options` is never rebuilt). Covered by `SelectTest` (helper present, writes into `initialOptions`, and runs before the search reset in both branches).

### Changed
- **`authorizeUsing()` callbacks now receive the row's record.** The shared `Foundation\Concerns\HasAuthorization` custom-authorization callback was passed only the authenticated user, so `->authorizeUsing(fn ($user) => …)` could not gate per record — even though row actions already carry one. `isAuthorized($context)` now forwards the record to the callback: `->authorizeUsing(fn ($user, $record) => $user->id === $record?->owner_id)`, enabling per-record **action** authorization out of the box (approve only your own records, guard a transition only for the owner). Fully backwards compatible — existing one-argument closures keep working (PHP ignores the extra argument), and record-less surfaces (structural column/filter visibility, fields, widgets) pass `null`. Covered by `HasAuthorizationTest` (per-record forwarding + one-arg backward compatibility). This intentionally does **not** turn structural `Column::canView()` per-record; for per-cell redaction use `->visibleForRecord()` above.
- **`Form::using()` + relationship repeaters — documented behavior, regression-tested.** A custom `using()` callback receives the full data array **including relationship `Repeater` arrays** (e.g. a `children` key), which the default persistence path strips before writing the parent — so a naive `Model::create($data)` inside `using()` would try to mass-assign them. The [save lifecycle guide](docs/forms/save-lifecycle.md) now spells this out: assign only the parent's own attributes, return the persisted `Model` and the Step-6 relationship cascade still runs for you, or return a non-`Model` (an id/DTO/command result) and the cascade is skipped so your callback owns persistence entirely. No behavior change — the cascade already ran for any `Model` result; locked by two `SaveHandlerTest` regression tests (`using()`→Model cascades children; `using()`→non-Model skips).

## [1.8.1]

### Changed
- **The `Split` schema layout is renamed to `Flex`.** The side-by-side layout added in 1.8.0 is implemented purely as a flexbox row (`flex-row` with `justify`/`align`/`gap`/`wrap`/`grow`), so its name now matches what it does — and stops colliding conceptually with a proportional/resizable "split". `WireCore\Foundation\Schema\Split` → `Flex`, the standalone tag `<x-wire::split>` → `<x-wire::flex>` (auto-registered from `Foundation\View\Flex`), and the views `wire-core::schema.split`/`wire-core::foundation.split` → `.flex`. Fixed-ratio column division stays owned by `Grid` + `columnSpan`; the unrelated table `SplitColumn` (which splits space *within a single cell*) is unchanged. **Breaking:** update `Split::make()` → `Flex::make()` and `<x-wire::split>` → `<x-wire::flex>`. Docs (`docs/core/schema/layout/flex.md`, foundation/infolists/forms/schema overviews), the wire-core boost guideline and `TypeCatalog` (short name `split` → `flex`) track it; covered by the renamed `FlexTest`, `InfolistTest`, `LayoutTagsTest` and boost `TypeCatalogTest`.
- **`->color()` accepts the complete Tailwind palette on every surface.** The canonical `Foundation\Concerns\HasColor` resolvers had drifted to different-width palettes: badges and text tints accepted a handful of raw hues, but the button/link/modal/choice surfaces only knew the semantic set (`primary`/`success`/`danger`/`warning`/`info`/`gray`), so `->color('purple')` produced a purple badge next to a gray-fallback solid button. Every owner-facing resolver — `getSolidColorClasses()`, `getOutlinedColorClasses()`, `getGhostColorClasses()`, `getIconButtonColorClasses()`, `getLinkColorClasses()`, `getSolidBgClass()`/`getSoftBgClass()`, `getBadgeColorClasses()`, `getTextColorClasses()`, `getChoiceColorClasses()`, `getModalSubmitButtonClasses()`, `getModalIconBgClass()`/`getModalIconTextClass()` and the chart `getGradientFillClasses()`/`getFillTextClasses()` — now resolves the full palette: the semantic roles (with aliases `blue`→primary, `green`/`emerald`→emerald, `yellow`/`amber`→amber, `cyan`→cyan, `secondary`→gray) **plus** every raw Tailwind hue family (`slate`, `zinc`, `neutral`, `stone`, `orange`, `lime`, `teal`, `sky`, `indigo`, `violet`, `purple`, `fuchsia`, `pink`, `rose`), so one color value renders identically on a badge, a solid/outlined/link button, a modal, a choice card and a chart bar. Class strings stay literal (never interpolated from the owner-supplied name) so Tailwind's JIT scanner sees every hue and the maps double as a safe allow-list; the chart hues are additionally mirrored in `bar-chart/safelist.blade.php` (guarded by `BarChartSafelistTest`) for consumers that scan only package views. The type-safe `Foundation\Colors\Color` enum gained a case for every raw hue family (`Color::Teal`, `Color::Rose`, …) and its `resolve()` maps the semantic aliases. Docs (`docs/core/foundation/index.md` **Colors** section rewritten from "7 semantic color names" to the full palette + resolver table) and the wire-core boost guideline track it, and a new **Full Color Palette** preview (`/previews/palette`, wired into the docs-site capture pipeline) shows every hue across surfaces. Covered by parametrized `HasColorTest` cases over the whole palette (a test double exposes the protected button resolvers) and the extended `BarChartSafelistTest`.
- **Type-safe value enums for every fluent token — `Breakpoint`, `Size`, `FontWeight`, `Alignment`, `IconPosition`, `Placement`, `ModalWidth`.** Following the canonical `Foundation\Colors\Color` pattern, seven scattered "magic string" vocabularies are promoted to canonical enums in `Foundation\Enums\`, each the single owner of its tokens (`values()` + `resolve()` with a sensible default). Every owner-facing setter that took a string now accepts `string|Enum` and is **fully backwards compatible** — `->size('lg')` and `->size(Size::Lg)` are interchangeable: `Breakpoint` (`sm`…`2xl`) on column `visibleFrom()`/`hiddenFrom()`/`mobileBreakpoint()`, `Table::stackedOnMobile()`, the mobile-sheet/modal `mobileBreakpoint()` and `ResponsiveGrid`; `Size` (`xs`…`xl`) on every `size()`/`sm()`/`md()` surface (actions, buttons, `ImageColumn`, badge/icon columns); `FontWeight` (`thin`…`black`) on column `weight()` and `TextEntry::weight()`; `Alignment` (`left`/`center`/`right`) on column `alignment()` and `Table::actionsAlignment()`; `IconPosition` (`before`/`after`) on `->icon($icon, $position)` across actions/buttons/fields; `Placement` (`{bottom,top}-{start,end}`) on `ActionGroup::dropdownPosition()`; and `ModalWidth` (`sm`…`7xl`/`full`) on modal/slide-over/action-modal `width()`/`modalWidth()`. This consolidates the duplicated `match` maps into one owner per concern — the column/table/grid breakpoint maps, `HasResponsive`, `ActionGroup`'s three dropdown-placement maps, and the modal-width resolver all now delegate — and the `Breakpoint`/`Alignment`/`Placement` enums own the **literal** Tailwind class each token maps to (`tableCellClass()`, `textClass()`/`justifyClass()`, `panelClasses()`/`originClass()`), so the table Blade views consume a scannable utility instead of interpolating `text-{$align}` / `{$breakpoint}:hidden` (a latent Tailwind-JIT gap, now closed in `index`, `group-subtotal`, `summary-footer` and the responsive-cell partials). Docs (`docs/core/foundation/index.md` gains a **Type-safe value enums** table) and the wire-core boost guideline track it. Covered by dedicated `Foundation/Enums/*Test` suites (full case + resolver coverage) plus enum-acceptance cases threaded through `FoundationTraitsTest`, `ColumnConfigCoverageTest`, `TableTest`, `ActionGroupTest`, `MobileSheetTest` and `ModalTest`; PHPStan surfaced and fixed the contravariance where a downstream override (`forms\Components\Button::size()`/`icon()`) had to widen to match the widened trait.


## [1.8.0]

### Added
- **Infolist actions — interactive buttons on section headers, entries, and repeatable rows.** A read-only infolist can now carry [`Action`](docs/core/actions/index.md) buttons built from the same fluent API as table/modal actions, wired through the canonical field-action contract instead of a parallel mini-API: a new shared `WireCore\Foundation\Concerns\HasActions` (the canonical owner of "a display component carries actions") stores the list and implements `Foundation\Contracts\HasFieldActions`, so infolist actions share one resolution vocabulary with form-field affix actions. `Section::headerActions([...])` renders actions in the section header (receiving the bound record); `Entry::actions([...])` renders them below an entry value (receiving the record and the entry's `$state`); and `RepeatableEntry::actions([...])` renders **per row**, invoked with that row's item as `$record`/`$state`. Dispatch lives in the core action runtime next to `callModalFooterAction()` — `InteractsWithActions::callInfolistAction(string $actionName, ?int $rowKey = null)` re-resolves every infolist the host exposes (`infolistsForActions()`, defaulting to the action-modal infolist and overridable), locates the action-bearing component by name via a depth-first `findInfolistAction()`, and invokes its callback through the shared `invokeActionCallback()` payload resolver; for a repeatable row the record is the item at `$rowKey` (rows are re-indexed from zero by the new `RepeatableEntry::getRowItems()`, out-of-range is a safe no-op). Rendered by the shared `wire-core::partials.component-action` button (optional `rowKey`) plus `wire-core::infolists.entry-actions`; because infolists are stateless and re-resolved per request, the button carries only the action name (and row index). Actions dispatch on any host composing the action runtime — an action modal (`WithTable` / `WithActions`) out of the box. Covered by `HasActionsTest`-style cases across `EntriesTest` / `InfolistTest` (storage, hidden filtering, name resolution, header/entry/row rendering wired to `callInfolistAction`) and `WithActionsTest` (entry, header, and per-row dispatch end-to-end through Livewire, including out-of-range and callback-less no-ops).
- **Three new infolist entries — `BadgeEntry`, `BooleanEntry`, `ListEntry`.** `BadgeEntry` and `BooleanEntry` are thin first-class presets over the canonical entries (a `TextEntry` with `badge()` on, and an `IconEntry` with `boolean()` on), so the badge / boolean chrome stays owned in one place while `BadgeEntry::make('status')` / `BooleanEntry::make('is_verified')` read as intent. `ListEntry` renders a collection state as a bulleted list or a row of badge chips — the middle ground between a single `TextEntry` and a full `RepeatableEntry`: `separator()` splits a delimited string into items, `limitList(n)` caps the visible items with a `+N` overflow indicator, `badge()` switches to chips, and items reuse the `TextEntry` formatting (`formatScalar` was promoted to `protected` for the subclass). Rendered by the new `wire-core::infolists.entries.list` view. Covered by `EntriesTest` and `InfolistTest` (preset defaults + view names, item resolution from arrays/separators, empty-state and overflow, chip vs bullet rendering).
- **`Split` schema layout.** A new canonical layout in `WireCore\Foundation\Schema` (alongside `Grid`/`Section`/`Fieldset`, reusable by forms) that arranges its children side by side on one horizontal axis and stacks them vertically on small screens: `Split::make()->from('lg')->schema([...])`, where `from()` sets the breakpoint (`sm`/`md`/`lg`, default `md`) at which the row turns horizontal. Children grow to share the row evenly. Rendered by `wire-core::schema.split`; covered by `InfolistTest` (side-by-side rendering, record propagation, custom breakpoint, invisible-child skipping).
- **`RepeatableEntry::with()` — N+1 hardening for relation rows.** When repeatable rows are Eloquent models whose child entries read a **nested** relation path (e.g. `product.name` per order line), that path lazily loaded the relation once per row. `RepeatableEntry::make('lines')->with(['product', 'tax'])` now eager-loads the declared relations across every model row in a single query per relation before rendering — `getRowItems()` filters the model rows and runs `loadMissing()` on a temporary `Eloquent\Collection`, which populates the very instances the rows render from (a no-op for array rows; repeated `with()` calls merge). This mirrors the table's own `WithTable::eagerLoadSubRows()` collection-load pattern, kept in core with no table dependency. Covered by `RepeatableEagerLoadTest`, which proves via the query log that `with()` collapses three lazy per-row loads into one.
- **Standalone actions — declare and fully run modal/slide-over/wizard/confirmation/form actions in any Livewire component, no table required.** Previously the whole action runtime (opening a modal, confirmation, hosting a reactive form, the before → callback → after → halt → notification → redirect lifecycle) lived only inside `WithTable`, so `<x-wire-actions::button :action="$action" />` outside a table was purely presentational. The new host trait `WireForms\Concerns\WithActions` makes any component a first-class action host: declare named actions in `actions(): array`, render them with `<x-wire-actions::button :action="$this->fooAction()" />` (the button now auto-derives `wire:click="mountAction('foo')"` when no handler is given, and skips rendering a hidden action), and drop `<x-wire-actions::modal-host :component="$this" />` once to render the mounted action's modal/slide-over/wizard/confirmation + form + footer. The trait adds `mountAction($name, ['record' => $model])` (opens the modal, or runs a plain action immediately, optionally record-scoped), `callMountedAction()` (validate + run), `unmountAction()`, `nextActionModalStep()`/`prevActionModalStep()`, and `callModalFooterAction()`; the modal form binds to the public `actionModalFormData` property, so `fillFormUsing`, field actions and `createOptionForm` behave exactly as in a table action modal. It lives in `wire-forms` because a form-capable host has to compose the wire-forms field concerns — the same engine backs `WithTable`. New `Actions\View\ModalHostComponent` (+ `wire-core::actions.modal-host` and `partials/modal-host-*`). Covered by `WithActionsTest` end-to-end through Livewire (mount/submit/validation, confirmation, halt, record scoping, multi-step wizard, footer + field actions, auto-`mountAction` render) and a form-free `InteractsWithActionsTest` in core (the engine works with no wire-forms present).
- **Mobile bottom-sheets — every floating panel and modal becomes a native sheet on small screens, with a configurable breakpoint.** Action-group menus, the generic `<x-wire::dropdown>`, the shared searchable-select, `DateTimePicker`, `Tags`, and the table filter & column-toggle panels now present as a bottom sheet (full-width, pinned to the bottom edge, slide-up transition, dimming backdrop) below a breakpoint instead of a trigger-anchored floating panel; from the breakpoint up the original desktop panel is byte-identical. The class vocabulary is owned once by `WireCore\Foundation\Support\MobileSheet` (breakpoint-parameterised literal Tailwind strings — `panel()`/`motion()`/`grabberShow()`/`backdropHide()`/`px()`) and the opt-in behavior by the `WireCore\Foundation\Concerns\HasSheetOnMobile` trait (`->sheetOnMobile(bool)` + `usesSheetOnMobile()`). Global defaults live in a new `wire-core.mobile` config block — `sheet` (`WIRE_MOBILE_SHEET`, default `true`) and `breakpoint` (`WIRE_MOBILE_BREAKPOINT`, `sm`|`md`|`lg`, default `sm`). Sheets add **safe-area padding** (`env(safe-area-inset-bottom)`), a **drag-to-dismiss grabber** (the `x-sheet-dismiss` Alpine directive: dragging the panel down past a threshold runs its close, mobile-only) and a **focus trap** (the `x-focus-trap` directive: focus moves into the sheet, Tab cycles within it, `aria-modal` is set, focus restores to the trigger on close) — all shipped in the core JS bundle and served through `@assets`. Searchable `Select`/`SelectFilter` default to the classic floating dropdown (the search box stays usable); an explicit `->sheetOnMobile()` still wins. The modal variants align to the same switch: `->slideOverOnMobile()` renders a bottom-sheet and `->fullScreenOnMobile()` fills the viewport below the breakpoint (`ModalComponent`), and the compose `->slideOver()->slideOverOnMobile()` path (`SlideOverComponent`) becomes a full-width sheet too. Covered across `MobileSheetTest`, `DropdownAssetTest`, `ActionGroupTest`, `SelectTest`, `SelectFilterTest`, `ModalComponentRenderTest` and browser-driven verification.
- **Per-component mobile breakpoint — `->mobileBreakpoint('sm'|'md'|'lg')`.** The sheet switch and the modal sheet/full-screen variants gate at the global `wire-core.mobile.breakpoint` by default, and any component can now override it for one instance: `HasSheetOnMobile::mobileBreakpoint()`/`getMobileBreakpoint()` (fields, filters, `ActionGroup`, `Table`), `HasModal::mobileBreakpoint()` for action modals (threaded into `ModalComponent`/`SlideOverComponent` via a `breakpoint` prop, including the width cap so a tablet sheet spans full-width), and `:breakpoint` on `<x-wire::dropdown>`. `MobileSheet` methods take an optional breakpoint override that falls back to config. So a searchable select can stay a sheet up to `lg` (tablet portrait) while the rest of the app switches at `sm`. Covered by `SelectTest`, `ModalComponentRenderTest` and browser verification at 700/900px widths.
- **Per-breakpoint column maps — Filament-style responsive columns.** `columns()` on `CheckboxList` and the schema layouts (`Grid`/`Section`/`Step`/`Fieldset`/`Tab`) now accepts an int (mobile-first reflow, unchanged) **or** a per-breakpoint map keyed by `default`/`sm`/`md`/`lg`/`xl`/`2xl` — `->columns(['default' => 1, 'md' => 2, 'lg' => 3])`. The canonical `WireCore\Foundation\Support\ResponsiveGrid::cols(int|array)` maps it to literal `grid-cols-*` utilities, clamping to 1–12 and ignoring unknown breakpoints; because the runtime interpolates the class name, a `scannableClasses()` allowlist of every emittable utility keeps Tailwind's scanner generating them (Tailwind 3 and 4 compatible). Covered by `ResponsiveGridTest` and `CheckboxListTest`.
- **`Callout` layout — a canonical colored notice box.** A new `WireCore\Foundation\Schema\Callout` (shared by forms and infolists) with `->heading()`/`->title()`, `->color()`/`info()`/`success()`/`warning()`/`danger()`, `->icon()`, `->content()` (or child components) and `->dismissible()`; color hues delegate to the canonical `HasColor::getAlertColorClasses()` palette and the markup lives in the shared `wire-core::partials.callout` view. The forms `Alert` display field is now the field-style alias of the same surface — it renders through that partial, so there is one owner of the notice box. Covered by `CalloutTest` (API, palette, closures, render).
- **`EmptyState` layout — a canonical "nothing here" surface.** A new `WireCore\Foundation\Schema\EmptyState` (`->icon()`/`->heading()`/`->description()`/`->actions([])`) rendered by the shared `wire-core::partials.empty-state` view; the table's own "no records" / filter-empty state now delegates to the same partial (and honors `->emptyState(icon:)`, previously ignored in that markup). Covered by `EmptyStateTest`.
- **`Split` fluent controls — `justify()` / `align()` / `gap()` / `wrap()` / `grow()`.** The side-by-side schema layout gained real flexbox control on top of `from()`: main-axis distribution (`start|end|center|between|around|evenly`), cross-axis alignment (`start|end|center|stretch|baseline`), a Tailwind gap scale (0–12, default 4), `wrap()`, and `grow(false)` to keep children at their natural width instead of the default even growth — all mapped to literal utilities. Covered by `SplitTest`.
- **Standalone `<x-wire::*>` layout tags.** The layout vocabulary is now usable in plain Blade views without a schema array: slot-based `<x-wire::grid>` (int or per-breakpoint `:columns`), `<x-wire::split>` (from/justify/align/gap/wrap/grow, children grow via a `[&>*]:flex-1` variant), `<x-wire::section>`, `<x-wire::fieldset>`, `<x-wire::callout>` and `<x-wire::empty-state>` (reusing the shared partials), plus the Alpine-driven `<x-wire::tabs>`/`<x-wire::wizard>` with self-registering `<x-wire::tab>`/`<x-wire::step>` children (client-side panel/step switching via new `wireTabs`/`wireWizard` data in the core bundle; no per-step validation — use action-modal or form-schema wizards for that). Covered by `LayoutTagsTest` (render) and browser-driven interactivity checks.
- **wire-boost catalogs layout components.** `TypeCatalog` gained a `layouts` category so the MCP tools (`list-component-types`, `describe-component-api`) discover the schema layouts (`Grid`, `Section`, `Split`, `Fieldset`, `Tabs`/`Tab`, `Wizard`/`Step`, `Callout`, `EmptyState`) by kebab short name — a pre-existing gap, since `LayoutComponent` lives in `Foundation/Components` while its concrete types ship in the sibling `Foundation/Schema` directory (the scanner now targets that directory for this category). Covered by `TypeCatalogTest`.
- **`TableWidget` and `CustomWidget`.** Two additions to the widget set alongside the stats/chart widgets. `TableWidget::make()->table(fn (Table $table) => $table->columns([...]))` embeds a full wire-table inside a widget grid (rendered by `wire-core::widgets.table`; the closure is exposed via `getTableCallback()`), and `CustomWidget::make()->view('dashboard.pipeline')->viewData([...])` renders an arbitrary Blade view as a widget tile for one-off content (falling back to `wire-core::widgets.custom`; `getCustomView()`/`getViewData()`). Both extend the base `Widget`, so heading, description, column span and polling apply unchanged. Covered by the widget suite (`WidgetBaseTest`, `WithWidgetsTest`).

### Fixed
- **Action `after()` hooks — and pipeline-driven notifications/redirects — actually run.** The default `ActionPipeline` wired the action **twice**: as a middle `ActionExecutionStage` that ran the callback and returned *without* calling `$next`, and again at the pipeline's terminal. Because the middle stage was terminal, every stage sequenced after it — `AfterCallbacksStage`, `NotificationStage`, `RedirectStage` — was dead code: `->after()` callbacks never fired, and a result's notification/redirect never reached the context (row redirects only worked because a separate `handleActionSuccess()` path re-read the config). Removing the redundant `ActionExecutionStage` from the default stage set (the action already runs once at the terminal — proven by the pipeline's own custom-stage test) restores the intended onion: before-callbacks guard/halt ahead of the action, after-callbacks/notification/redirect post-process the result. That in turn exposed a latent bug in the now-live notification branch — `Notification::make()` was called with no arguments against a `make(string $type, string $message)` signature — now fixed. Finally, the declarative `->successNotification()` / `->failureNotification()` config (whose getters were never called at runtime) is wired: when a run produces no result-notification, the engine falls back to the action's configured success/failure message, resolved with the record and delivered through the component's notification driver (fires only when a message is configured, so silent actions stay silent). Covered by the form-free `InteractsWithActionsTest` (after-run + after-halt, result notification, `successNotification`/`failureNotification` config, result and config redirects) and all four `Core\Actions\Stages` reaching full coverage.
- **Inline radio cards no longer overflow the viewport on a phone.** `Radio::inline()` laid its option cards in a single, always-horizontal track (`grid-flow-col auto-cols-fr`), so three or more cards ran off the edge of a narrow screen with no way to reach them. The inline layout now stacks to one column on mobile and only flows horizontally from `sm` up (`grid-cols-1 sm:grid-cols-none sm:grid-flow-col sm:auto-cols-fr`); the multi-column `CheckboxList` fallback got the same mobile-first reflow (`grid-cols-2` → `grid-cols-1 sm:grid-cols-2`). Covered by `RadioTest` and `CheckboxListTest`.

### Changed
- **One canonical owner for the action runtime.** The action lifecycle engine was extracted out of the ~3.6k-line `WithTable` (~420 lines of payload resolver, `ActionPipeline` bridge, halt-modal handling, form/wizard hosting, footer + infolist actions removed) into a shared, form-agnostic `WireCore\Actions\Concerns\InteractsWithActions` plus a `WireForms\Concerns\InteractsWithActionForms` bridge for the wire-forms parts (Form build/validate, wizard steps, halt form). `WithTable` now `use`s both behind thin record-scoping wrappers and six state seams that back the engine with its `tableState` StateContainer bag (`modal.action.*` / `modal.halt.*`), so table behavior is preserved 1:1 (full table + sortable + integration suites unchanged) while the standalone `WithActions` host backs the same engine with plain public properties — following the repo's "shared behaviour lives once in wire-core" rule.
- **Docs, catalog and boost guidelines track standalone actions and the pipeline change.** The [actions guide](docs/core/actions/index.md) gains a "Standalone Actions (without a table)" section (`WithActions`, the `mountAction`/`callMountedAction`/`unmountAction`/wizard/footer method table, the `actionModalFormData` binding, and `<x-wire-actions::modal-host />`); the wire-forms boost guideline + `wire-forms-development` skill mirror it, and the wire-core guideline notes actions are no longer table-only. The engine docs are corrected for the pipeline change — `architecture/core.md` and `core/unified-engine.md` no longer describe an `ActionExecutionStage` and explain the terminal-action onion. `AI_COMPONENT_CATALOG.md` and `architecture/forms.md` list the new `InteractsWithActions` / `InteractsWithActionForms` / `WithActions` / `ModalHostComponent`.
- **Docs track the 1.8.0 infolist additions.** The [infolists guide](docs/core/infolists/index.md) documents the three new entries (`BadgeEntry`/`BooleanEntry`/`ListEntry`) with an API table for `ListEntry`, the `Split` layout, the new **Actions** section (header / entry / per-row actions, name-uniqueness, and the host-composition requirement for dispatch), and the `RepeatableEntry` per-row actions plus the `with()` eager-load note on avoiding N+1 over relation rows; the entry-types table and table of contents were extended to match.
- **Docs and boost guidelines track the mobile and layout additions.** The [foundation guide](docs/core/foundation/index.md) gains a **Layout Components** section (the shared `Grid`/`Section`/`Fieldset`/`Split`/`Tabs`/`Wizard`/`Callout`/`EmptyState` vocabulary with per-breakpoint columns) and a **Standalone Blade tags** subsection; [modals](docs/core/modals.md) documents the mobile bottom-sheet variants, `->mobileBreakpoint()` and the safe-area/grabber/focus-trap behavior; [configuration](docs/start/configuration.md) documents the `wire-core.mobile` block (`sheet` + `breakpoint`), the per-component overrides and their priority, plus the `WIRE_MOBILE_*` env vars. [Getting started](docs/start/getting-started.md) is corrected to scan the package **`src`** as well as `resources/views` (both Tailwind 3 `content` and Tailwind 4 `@source`) — utility classes emitted from PHP (mobile-sheet classes, color/size resolvers, responsive grid columns) are otherwise never generated in a consumer build. The wire-core boost guideline mirrors it: a **Mobile sheets** section (config + per-component overrides) and a **Layouts** section (all layout components, per-breakpoint columns, and the standalone tags).
- **Larger touch targets for icon-only buttons on mobile.** `HasSize::getButtonSizeClasses()` — the single owner of the button-size scale for action buttons, action-group triggers and `ButtonColumn` — now enlarges an icon-only button one step below `sm` (the default `p-1.5` → `p-2.5`, `xs` `p-1` → `p-2`, `lg` `p-2.5` → `p-3`) so a tap clears roughly 40px on a touch screen, snapping back to the compact desktop padding from `sm` up. Text buttons are unchanged.

## [1.7.2]

### Added
- **Standalone `Wizard` — server-driven per-step validation and morph-safe step navigation.** The standalone wizard layout navigated purely client-side and validated everything only on submit, so users clicked through steps with invalid data and a failed submit rendered its errors into hidden panels (an error on step 1 was invisible from step 3). "Next" now validates the current step on the server before advancing: the wizard view calls the new `validateWizardStep(int $stepIndex, ?string $wizard)` Livewire endpoint (`WireForms\Concerns\InteractsWithWizards`, composed by `WithForms` **and** `WithTable`, so a wizard inside a table action-modal form gates too), which validates only that step's fields via `Form::validateWizardStep()` / `FormRuntime::validateWizardStep()` — a step-scoped `FormValidationResolver` over the step's flattened schema and repeaters — clears the step's stale error-bag entries first (`LayoutComponent::getDescendantFieldStatePaths()`, with a `{path}.*` wildcard override on `Repeater`), surfaces failures on the host error bag without aborting the call, and returns pass/fail to the client. Two client behaviors ride on the same render-time sync — a dedicated carrier element whose `x-init="sync(total, errorStep)"` re-runs whenever a Livewire morph changes its expression, kept separate from the root `x-data` (whose attribute text must stay byte-identical across morphs, or Alpine re-initializes the component and resets the active step; caught by driving the workbench preview in headless Chrome): a failed full-form submit **jumps to the first step containing an errored field**, and when a `visible()` condition adds/removes a step mid-form the indicator re-aligns and the active step is clamped to the rendered range — previously the Alpine `step`/`total` seed went stale on morph and navigation desynced from the server-rendered steps. Step indices always follow the *visible* steps (matching `Wizard::getSteps()` re-indexing); multiple wizards are addressed by name (`Wizard::make('signup')`), an unnamed lookup takes the first in the schema; without a Livewire host "Next" falls back to plain client-side navigation. Skippable indicator jumps still bypass validation, like Filament. Covered by `WizardStepValidationTest` (step-scoped errors incl. repeater items, error clearing, visible-step re-indexing, name/out-of-range no-ops, error-step + sync render wiring).

### Fixed
- **The combobox honors `live()` — a selection syncs to the server immediately.** The shared searchable-select always entangled deferred (`$wire.entangle(statePath)` with no modifier), silently ignoring `Select::live()` / `Form::live()`: picking an option only reached the server on the next unrelated roundtrip, so `afterStateUpdated()`, sibling `visibleWhen()` and any dependent reactive behavior lagged one interaction behind (most visibly inside create/action modals). `wire-core::partials.searchable-select` now accepts a `live` flag and entangles with `.live` when set; the forms `Select` and `BelongsToSelect` views pass `isLive()`/`isLiveOnBlur()`, and the table `SelectFilter` combobox passes `live: true` — matching its native `<select>` path, which was already `wire:model.live` (a combobox filter previously didn't apply until another roundtrip). `Toggle` and `DateTimePicker` had the same defect (bare `@entangle` with no modifier) and now append the field's wire-model modifier like every other entangle-based field (slider, tags, rating, …). Covered by `SelectTest` (`.live` modifier renders with `live()`, deferred otherwise).
- **A created/edited select option lands in the combobox without a page refresh.** The combobox seeds its Alpine option map from render-time `@js()` state and never re-reads it on a Livewire morph, so an option created through `createOptionForm()` — although selected server-side — rendered an unreadable trigger (no label) and was missing from the dropdown until a full page reload. `InteractsWithSelectCreation::createSelectOption()` / `updateSelectOption()` now dispatch `select-option-created` / `select-option-updated` browser events carrying `statePath` + `value` + `label`, and every combobox instance listens window-wide, merging the option into its map when the state path matches (`upsertOption`). Selection itself syncs through the existing entangle. Covered by `SelectCreateOptionTest` / `SelectEditOptionTest` (events dispatched with the resolved label).
- **`BelongsToSelect::createOptionForm()` actually works — consolidated onto the canonical Select create-option flow.** The relationship select's create-option path was broken end to end: its "+ Create new" footer called `mountAction('{name}_create_option')`, an action nothing ever registered; the schema was stored on a `BelongsToSelect`-local property the parent's `getCreateOptionForm()` never read; and its view rendered no modal at all. The duplicate property and overrides are gone — the schema lives on the parent `Select` (`createOptionSchema`), so the shared `InteractsWithSelectCreation` modal flow (mount → validate → `createOption()` → select + `select-option-created` event) applies unchanged, with `BelongsToSelect::createOption()` still creating the related model (or delegating to `createOptionUsing()`). The view now renders the canonical `select-option-actions` panel footer (create **and** edit) plus the shared `select-option-modals` partial — extracted from the base select view so both variants have one owner. Covered by `BelongsToSelectTest` (canonical footer wiring, form builds from the schema, footer omitted without a host).
- **`visibleWhen()` / `hidden()` evaluate per repeater item.** The repeater view rendered every item component unconditionally — unlike every other layout view, it never consulted `isVisible()` — so a per-item conditional field (`TextInput::make('other')->visibleWhen('type', 'other')`) showed in all items regardless of each item's state. The item loop now skips invisible components, and `Repeater::getItemSchema()` re-binds the owning Livewire instance to item clones (fields directly, layout clones via `prepareChildren(..., livewire:)`), so per-item reactive closures resolve live state even when the repeater renders outside a full form-level prepare. Combined with the live combobox fix, a `live()` select inside a repeater item toggles its siblings on the spot. Covered by `RepeaterReactivityTest` (field visible only in the matching item, flips on the controlling field's roundtrip).

### Changed
- **`wire-forms::partials.select-option-modals` is the shared owner of the create/edit option modals.** The modal markup was extracted from the base select view into a partial consumed by both `select.blade.php` and `belongs-to-select.blade.php`; the orphaned `wire-forms::partials.belongs-to-create-option` partial (which wired the never-registered `mountAction('{name}_create_option')`) was deleted. If you published/overrode the forms views, re-publish or mirror the split.
- **Docs and boost guidelines track the 1.7.2 changes.** The select guide gains a "Reactivity" section (the combobox binds deferred by default; add `live()` when siblings react via `afterStateUpdated()` / `visibleWhen()` / `Form::live()`) and notes that a created/edited option merges into the open combobox immediately via the `select-option-created` / `select-option-updated` browser events; the belongs-to-select guide documents that inline create shares the canonical Select modal flow (create + `editOptionForm()`, selected and merged without a page refresh); the wizard guide gains a "Per-Step Validation" section (server-gated Next, error-step jump, dynamic step re-sync, named wizards, hostless fallback); the repeater guide gains a "Per-Item Reactivity" section and the reactive-fields guide extends its repeater paragraph with per-item conditional visibility plus a pointer to wizard step validation. The wire-forms boost guideline mirrors all of it: per-step wizard validation, per-item `visibleWhen`, and the no-refresh create/edit-option + live-combobox notes.

## [1.7.1]

### Added
- **`wire-core:audit-prune` artisan command.** Audit retention could only be enforced by hand-rolling a scheduled job around `AuditLogger::prune()`. The bundled command prunes entries older than `wire-core.audit.retention_days` — schedulable with `Schedule::command('wire-core:audit-prune')->daily()` — and takes a `--days=` override for ad-hoc runs; without a configured period (and no `--days`) it warns and exits as invalid instead of silently pruning nothing. `AuditLogger::prune()` accepts an optional `?int $days` parameter that wins over the config. Covered by `AuditPipelineTest`.
- **`ModalFooterAction` confirmation — `requiresConfirmation()` / `confirm()`.** A custom modal footer action can now ask the user to confirm before its callback runs: `ModalFooterAction::make('reset')->requiresConfirmation()` uses the shared translated confirm message (`wire-core::actions.confirm_description`), `->confirm('Really reset?')` sets a custom one. The message is carried through `toArray()` as `confirmMessage` and rendered as a native `wire:confirm` dialog on the footer button in `modal-footer-actions.blade.php` (wizard and non-wizard footers alike). Covered by `ModalFooterActionTest` and `ModalFooterActionsConfirmRenderTest`.

### Fixed
- **`AuditEntry` JSON casts apply on Laravel 10.** The model declared its casts via the `casts()` method, which Laravel only consults from 11 up — on 10.x the `old_values`/`new_values`/`metadata` arrays were never JSON-encoded and every `AuditEntry::save()` failed with an "Array to string conversion" QueryException (latent until the new end-to-end audit test first persisted an entry). The casts are now declared as the `$casts` property, supported across 10–13.
- **Audit events persist out of the box — the package now registers its own subscriber.** `HasAuditable` models fired `RecordCreated`/`RecordUpdated`/`RecordDeleted` events, but nothing listened: the package never registered `AuditEventSubscriber`, so no audit entries were written unless every application added `Event::subscribe(AuditEventSubscriber::class)` to a service provider itself (the docs even prescribed it as a setup step). `WireCoreServiceProvider` now subscribes automatically; `AuditLogger` still gates on `wire-core.audit.enabled`, so nothing persists with auditing off. The subscription is idempotent (it skips when an `AuditableEvent` listener already exists), so applications that keep their manual `Event::subscribe` from the old setup do not double-log — the manual line can simply be removed. Covered by `AuditPipelineTest` (persists with zero app wiring, no duplicates with a manual subscribe, respects the enabled switch) and `AuditEventSubscriberTest`.
- **`Select::createOptionForm()` / `editOptionForm()` work inside table action modals.** The "+ Create" / "Edit" panel-footer buttons rendered in a table action modal form (the guard was only `$livewire !== null`), but `WithTable` did not compose `InteractsWithSelectCreation`, so clicking them failed with a missing `mountCreateOption()` wire method. `WithTable` now composes the trait (like `WithForms`), and `selectCreatedOption()` writes the new value through `StateContainer::writeInto()` instead of a plain `data_set()` — the table modal form binds into the `tableState.modal.action.formData` StateContainer bag, where `data_set()` silently drops the write. Covered by `SelectCreateOptionTableTest` (create + select into the StateContainer bag, multi-select append, validation keeps the modal open).
- **`BelongsToSelect` remote search actually searches.** The relationship select was designed for server-side search (`searchOptions()` exists, and a `searchable()` non-`preload()` select deliberately ships an empty option list "to be loaded via AJAX") — but nothing ever wired it: the blade never passed `remoteSearch` to the shared combobox and the inherited `getSearchResultsUsing()` API was equally dead, so a searchable relationship select rendered an empty, dead dropdown. `BelongsToSelect` now participates in the standard remote-search pipeline: `searchable()` without `preload()` is remote by default (`isRemoteSearch()`), the host `searchSelectOptions` endpoint accepts it (`hasSearchResultsCallback()`), `getSearchResults()` falls back to the relationship `searchOptions()` (an explicit `getSearchResultsUsing()` callback wins), the selected value's label resolves via a single keyed lookup instead of loading the whole related table (`getOptionLabel()`), and the blade passes `remoteSearch` + seeds the current selection's label — mirroring the base select view. `preload()` keeps the original client-side behavior (full list, local filtering). Covered by `BelongsToSelectTest` (remote flag semantics, relationship fallback vs explicit callback, keyed label lookup, remote render wiring).
- **Reactive dispatch reaches fields inside repeater items.** `afterStateUpdated()`, live validation (`validateLive()`/`validateOnBlur()`), field actions (`suffixAction()`/`prefixAction()`/`hintAction()`, the `Button` field) and `Select` remote search silently no-oped for a field inside a repeater item: every dispatch resolved the target by matching `getStatePath()` over `getFlatComponents()`, and flattening treats a `Repeater` as a leaf (its template children live at wildcard paths), so an item path like `data.contacts.0.email` never matched anything. A new canonical lookup — `Form::findComponentByStatePath()` / `FormRuntime::findComponentByStatePath()` — resolves flat fields directly and item paths through the repeater's prepared per-item schema (`{repeater}.{index}.{field…}`, descending into layouts and recursing into nested repeaters), and all three dispatch sites (`DispatchesStateUpdates::dispatchAfterStateUpdated()`, `::dispatchLiveValidation()`, `InteractsWithFieldActions::resolveFieldForAction()` — which also backs `searchSelectOptions()`) now route through it, so the fix applies to standalone forms and table action modals alike. Covered by `FindComponentByStatePathTest` (flat, layout-wrapped, item, nested-repeater and negative paths) and `RepeaterReactivityTest` (all four capabilities end-to-end through Livewire).
- **Column filters stay qualified over joined base queries.** `Column::applyFilter()` emitted the bare column name for a standard (non-relation) column, so a filterable column whose name also exists on a joined table — e.g. a `RelationManager` over a belongs-to-many whose pivot carries a colliding column — produced an ambiguous-column SQL error. Search and sort were already qualified by the query planner (`tableAlias: $baseTable`); the filter path now qualifies the column against the base table too (`$query->qualifyColumn()`, dotted names pass through; select aliases are unaffected because SQL forbids aliases in `WHERE` anyway). Covered by `JoinedQueryQualificationTest` (search/sort/filter on a colliding column over a belongs-to-many join).
- **`RepeatableEntry` deep-clones its schema per row.** `getRows()` shallow-cloned each child entry, so a nested `RepeatableEntry` (rows within rows) shared its inner schema instances between every row clone — the same clone-sharing pattern that leaked per-item state paths across `Repeater` items in forms. `RepeatableEntry::__clone` now deep-clones the child schema, mirroring `LayoutComponent::__clone`. Covered by `EntriesTest` (nested repeatable rows are distinct instances resolving their own item's state).
- **`TableImport::updateExisting()` fails fast when a match attribute is unmapped instead of overwriting the first record.** With `updateExisting(['email'])` and a file whose headers never map the `email` column, the `updateOrCreate` key set became empty and `updateOrCreate([], $data)` matched — and overwrote — the **first record in the table, once per CSV row** (silent data destruction). The import now asserts, right after header mapping is resolved and before any row persists, that every `updateExisting()` attribute is fed by a mapped file column, and throws a `RuntimeException` naming the unmapped attribute(s) otherwise. Covered by `TableImportTest` (unmapped match column and match attribute without any import column both abort with no rows touched).
- **`RelationManager` no longer hydrates pivot columns over related columns on belongs-to-many.** `getTable()` pinned the query via `$relation->getQuery()`, which joins the pivot table but leaves the select at `*` — so a pivot column sharing a name with a related column (a pivot `id`, `name`, timestamps, …) overwrote the related attribute during hydration; a colliding pivot `id` even corrupted the row key, sending row actions to the wrong record. The belongs-to-many query now constrains the select to the related table (`select(related.*)`), like Eloquent's own `get()`. Covered by `RelationManagerTest` (pivot with own `id` + colliding `name` hydrates the tag names and keys, not the pivot's).
- **Repeater item state paths reach fields wrapped in a layout, and item clones no longer share child instances.** `Repeater::getItemSchema()` shallow-cloned each schema entry and set the item path only on the top-level component — a field inside a `Grid`/`Section` (`Repeater::make('addresses')->schema([Grid::make()->schema([TextInput::make('street')])])`) kept its bare `street` state path, so the input rendered unbound (no `wire:model` item prefix) and never filled or saved; the shallow clone also shared the child instances between every item clone, and a nested layout carried a stale `resolvedStatePath` from the form-level prepare that shadowed the newly set path. `LayoutComponent` now deep-clones its schema on `clone`, and `getItemSchema()` re-prepares layout clones under the item prefix (`prepareChildren($itemPath)`), recomputing the resolved path and cascading the prefix into descendants — flat fields are unchanged. Covered by `RepeaterTest` (Grid-wrapped and nested-layout children get `data.addresses.N.street`, per-item instances are distinct, the original schema stays untouched).

### Changed
- **1.7.0 feature docs caught up — imports, relation managers, chart presets, and server-driven selects.** Four features shipped in 1.7.0 without documentation; they now have it: a new [Imports](docs/table/imports.md) guide (`ImportAction`/`TableImport`/`ImportColumn`, header mapping, per-row validation, `updateExisting`, `createUsing`, wiring an upload to `importTable()`), a new [Relation Managers](docs/table/relation-managers.md) guide (defining, rendering with `ownerRecord`, persistence helpers), the widgets guide covers `LineChartWidget`/`PieChartWidget`/`DoughnutChartWidget` and Chart.js `options()`, the select guide documents remote search (`getSearchResultsUsing()`/`getOptionLabelUsing()`/`preload()`) and the create/edit-option modals, and the standalone `Tabs` and `Wizard` layouts get their own guides (including the mobile behavior: scrollable tab bar, active-step label under the indicator). The select guide's "Native vs Custom" section was also corrected for the unified combobox (every non-native select renders the combobox; `searchable()` only adds the search input).
- **Docs and boost guidelines track the 1.7.1 fixes.** The audit guide no longer prescribes a manual `Event::subscribe()` setup step and documents `wire-core:audit-prune` + scheduling; footer-action confirmation, repeater-item reactivity, and the `BelongsToSelect` server-search semantics are documented in the modals/reactive-fields/validation/belongs-to-select guides; the wire-core boost guideline gains Audit log + chart-preset coverage and the wire-forms guideline covers repeater-item reactivity and server-driven selects.

## [1.7.0]

### Added
- **Relation managers — a relationship-scoped table as a standalone Livewire component.** The standalone counterpart to Filament's relation managers: `WireTable\RelationManagers\RelationManager` is an abstract Livewire component (`use WithTable`) that pins its table's query to a parent record's relationship, so the list shows only the related rows — `class PostsRelationManager extends RelationManager { protected string $relationship = 'posts'; public function table(Table $t): Table { return $t->columns([TextColumn::make('title')]); } }`, rendered from the parent view with `@livewire(PostsRelationManager::class, ['ownerRecord' => $author])`. It exposes relationship-aware persistence helpers for the create/attach/detach actions to call — `createRelatedRecord($data)` (sets the foreign key for has-one/has-many, creates + attaches for belongs-to-many), and `attachRelated($id, $pivot)` / `detachRelated($id)` (belongs-to-many, with clear exceptions on the wrong relationship type) — plus `getOwnerRecord()` / `getRelationshipName()` / `getRelationship()`. The scoped query is applied by overriding `getTable()` (via a trait alias `getTable as resolveBaseTable`, since `getTable()` comes from the `WithTable` trait, not a parent class) to force `->query($relation->getQuery())`. Rendered by `wire-table::relation-manager`; covered by `RelationManagerTest` (query scoping per owner, has-many/belongs-to-many create, attach/detach, guard exceptions, Livewire render). Because it is the first concrete `WithTable` host in an analysed path — and `WithTable` is only PHPStan-clean as a trait (Livewire runtime magic, `method_exists` guards) — the file is listed in `phpstan.neon` `excludePaths`, consistent with every other concrete host (tests, workbench, wire-sortable) sitting outside analysis.
- **`Select` server-driven options — async remote search, option labels, and preloading.** A searchable select can now resolve matches on the server as the user types instead of filtering a preloaded list in the browser: `Select::make('author_id')->getSearchResultsUsing(fn (string $search) => User::where('name', 'like', "%{$search}%")->pluck('name', 'id')->all())->getOptionLabelUsing(fn ($value) => User::find($value)?->name)`. `getOptionLabelUsing()` / `getOptionLabelsUsing()` resolve the label(s) for the current selection so the trigger stays readable even when the chosen option was never preloaded, and `preload()` eagerly seeds the remote list on render. The combobox calls the new `WireForms\Concerns\InteractsWithFieldActions::searchSelectOptions()` endpoint (re-resolving the field from the live form definition, like `callFieldAction()`); the canonical shared `wire-core::partials.searchable-select` gains a backward-compatible `remoteSearch` mode (fetches via `$wire.searchSelectOptions`, with a loading row), so the table `SelectFilter` is untouched. Covered by `SelectTest` and `SelectRemoteSearchTest`.
- **`Select` create & edit option from a modal.** Users can create a new option (`Select::make('category')->createOptionForm([TextInput::make('name')->required()])->createOptionUsing(fn (array $data) => Category::create($data)->getKey())`) or edit the currently selected one (`->editOptionForm([...])->fillEditOptionUsing(fn ($value) => Category::find($value)->only('name'))->updateOptionUsing(fn ($value, array $data) => Category::find($value)->update($data))`) directly from the combobox — a "+ Create" / "Edit" affordance in the panel footer opens an isolated modal reusing the `Form` runtime and `<x-wire::modal>`. Backed by the new host trait `WireForms\Concerns\InteractsWithSelectCreation` (`mountCreateOption` / `createSelectOption` / `unmountCreateOption` and the edit equivalents; one modal open at a time, isolated from the table action-modal bag), composed into `WithForms`. Validation keeps the modal open with errors; on success the new value is selected (appended for a multi-select). `Select::createOption()` returns the raw handler result and the static `Select::normalizeOptionValue()` reduces it to a key (scalar or `getKey()`), so `BelongsToSelect` — which already carried a create API returning a `Model` — stays LSP-compatible. Covered by `SelectCreateOptionTest`, `SelectEditOptionTest`, and `SelectTest`.
- **Standalone `Tabs` and `Wizard` form layouts.** Two new canonical schema layouts in `WireCore\Foundation\Schema` (alongside `Grid`/`Section`/`Fieldset`, so infolists can reuse them): `Tabs::make()->schema([Tab::make('Personal')->icon('user')->schema([...]), Tab::make('Contact')->schema([...])])` and `Wizard::make()->skippable()->schema([Step::make('Account')->description('Login')->schema([...]), Step::make('Profile')->schema([...])])` — the standalone counterpart to the action-modal wizard (`HasModal::steps`). Switching is client-side (Alpine): tabs expose `activeTab`, the wizard a step indicator with Previous/Next and `skippable()`. All panels stay in the DOM so nested fields flatten (`prepareChildren`/`flattenComponents` recurse into any `LayoutComponent`) and validate together on submit regardless of the active tab/step. `Tab`/`Step` carry label (headline fallback) / icon / column grid; `Step` adds a description. Rendered by `wire-core::schema.{tabs,tab,wizard,step}`; covered by `TabsWizardTest` (core) and `TabsWizardFormTest` (forms flatten + validation + render).
- **CSV import — `ImportAction` + `TableImport`, the mirror of the export system.** Declare an importer on a table's header actions and import an uploaded file: `ImportAction::makeImport()->importConfig(TableImport::make()->model(Contact::class)->columns([ImportColumn::make('name')->requiredMapping()->rules(['required']), ImportColumn::make('email')->rules(['email'])->guess(['e-mail']), ImportColumn::make('age')->castStateUsing(fn ($v) => (int) $v)])->updateExisting(['email']))`. Columns map to a file header by label / attribute name / `guess()` alias (case-insensitive); each cell is cast and validated per column, and rows persist via `create`, `updateExisting` (updateOrCreate), or a custom `createUsing()` handler. Per-row validation failures are collected in an `ImportResult` (`getImported()` / `getFailedCount()` / `getFailures()`) instead of aborting the run; a missing required column throws before processing. The host seam is `WithTable::importTable(string $filePath): ImportResult` (resolves the `ImportAction` config and invalidates cached records, mirroring `exportTable()`); the app wires the file-upload UI to it. `WireTable\Import\{TableImport, ImportColumn, ImportResult, ImportAction, CsvImporter, Contracts\Importer}`, covered by the `Import/*` test suite. CSV-only (like Filament's importer); the app wires the upload modal to `importTable($path)`.
- **`LineChartWidget` / `PieChartWidget` / `DoughnutChartWidget` + Chart.js options.** Declarative convenience widgets over `ChartWidget` preset to their type — `LineChartWidget::make()->labels([...])->datasets([...])`, `PieChartWidget::make()`, `DoughnutChartWidget::make()` — instead of `ChartWidget::make()->type('pie')`. `ChartWidget` gains `options(array)` / `getOptions()` (merged over per-type defaults via `getDefaultOptions()`), so any Chart.js option is customisable and the pie/doughnut widgets show the legend by default; the resolved options are passed through `wire-core::widgets.chart` to Chart.js (previously hard-coded). Covered by `ChartWidgetTest` and `ConvenienceChartWidgetsTest`.
- **Field-level actions — `suffixAction()` / `prefixAction()` / `hintAction()`.** An input can now carry an interactive `Action` in its affix or hint area — a Filament-style lookup/generate/verify button — running server-side with the same reactive `$get` / `$set` / `$state` context as `afterStateUpdated()`: `TextInput::make('title')->suffixAction(Action::make('to_upper')->action(fn ($get, $set) => $set('title', strtoupper($get('title')))))`. The action's Closure cannot be serialised to the client, so the rendered button carries only the field's state path and the action name; on click the new `WireForms\Concerns\InteractsWithFieldActions::callFieldAction()` endpoint re-resolves the field from the live form definition, locates the action, and invokes its callback with the field accessors. Affix actions are owned in core by an extended `Foundation\Concerns\HasPrefixAndSuffix` (now holding prefix/suffix/hint `Action` slots plus `hasPrefixContent()`/`hasSuffixContent()`), behind the new `Foundation\Contracts\HasFieldActions` contract that `Field` implements; the dispatch trait is `use`d by both `WithForms` and `WithTable`, so field actions work in a standalone form **and** inside a table action modal (which exposes its form via `getActionModalFormInstance()`). Rendered through `wire-forms::partials.affix-action` and the hint area of `partials/field-wrapper-start.blade.php`. Covered by `TextInputTest`, `FieldActionsTest`, and `FieldActionsTableTest`.
- **`Button` interactive form field.** A first-class, design-system-styled button bound to a Closure — `Button::make('generate_slug')->label('Generate')->icon('heroicon-o-sparkles')->action(fn ($get, $set) => $set('slug', Str::slug($get('title'))))` — the supported alternative to hand-rolling a `<button>` inside an `Html` field (which renders raw markup and bypasses the palette). Presentation (label / icon / color / size / outlined) is delegated to an internal core `Action`, so a form button shares the exact styling and colour resolver as table and modal actions, and it dispatches through the same `callFieldAction()` path. `WireForms\Components\Button`, rendered by `wire-forms::components.button`; covered by `ButtonTest` and `FieldActionsTest`.
- **Reactive `$get` / `$set` accessors now reach layout components, not just fields.** A `visible()` / `hidden()` / `disabled()` Closure on a `Grid`, `Section` or `Fieldset` now receives the same live accessors a field does — `Section::make('Billing')->schema([...])->visible(fn ($get) => $get('type') === 'business')` — so a whole section can show/hide on a sibling's value. The accessor wiring was hoisted from the forms-only `InteractsWithFormState` into a canonical core owner, `Foundation\Concerns\InteractsWithState` (fields keep their own-value/`$state` semantics by overriding `resolveOwnState()`; layouts resolve sibling state against their resolved absolute path). `LayoutComponent` implements `HasStateAccessors` and binds the owning Livewire instance to itself inside `prepareChildren()` (covering top-level and nested layouts). Covered by `LayoutTest` and `ComponentTest`.
- **`describe-component-api` resolves display components by short name.** The wire-boost MCP tool (and `list-component-types`) could not resolve `html`, `placeholder`, `alert` or `view-field` — display components lived in a sub-directory with no registered base class, so `TypeCatalog` had no category for them and only an FQCN worked. A canonical `WireForms\Components\Display\Display` base class (which `Html` / `Alert` / `Placeholder` / `ViewField` now extend) plus a `displays` entry in `TypeCatalog::CATEGORIES` makes them discoverable by kebab short name like every other component type. Covered by `TypeCatalogTest`.
- **CI runs the behaviour suite against live MySQL, MariaDB and PostgreSQL.** All six test `TestCase`s now build the `testing` connection from environment variables (`DB_CONNECTION` + `DB_HOST`/`DB_PORT`/`DB_DATABASE`/`DB_USERNAME`/`DB_PASSWORD`), defaulting to in-memory SQLite so local runs and the main matrix are unchanged. A new `.github/workflows/database-tests.yml` spins up `mysql:8.0`, `mariadb:11` and `postgres:16` service containers and runs the result-based tests that execute real queries (search, filters, sorting, exports, CRUD via `TableQueryServiceTest` + the Feature/Standalone/Integration suites) against each server; the dialect-specific Unit suites that assert exact `toSql`/`toRawSql` strings stay on SQLite in the main workflow.

### Fixed
- **`reorderable_column_orders` migration runs on MySQL/MariaDB.** The composite `unique(['user_id', 'model_type', 'table_identifier'])` let Laravel auto-generate the index name `reorderable_column_orders_user_id_model_type_table_identifier_unique` (67 chars), which exceeds MySQL/MariaDB's 64-character identifier limit and aborted `migrate` with `SQLSTATE[42000] … Identifier name … is too long`. SQLite/PostgreSQL tolerate it, so it only surfaced once the new live-database CI matrix ran the suite against `mysql:8.0`/`mariadb:11`. The unique index now carries an explicit short name, `reorderable_column_orders_owner_unique`.
- **Wizard modals render their `modalFooterActions()`.** Footer actions added to a stepped action (`->steps([...])->modalFooterActions([...])`) were silently dropped — `getModalConfig()` carried them, but `wizard-footer.blade.php` never rendered them and `action-modal.blade.php` did not pass them into the wizard include, so the callback never fired and no error surfaced. The wizard footer now renders `before`/`after` footer actions alongside Back / Next / Submit, exactly like the non-wizard footer.
- **Column `filterOperator()` is honoured on the main table.** A `TextColumn::make('email')->filterable()->filterOperator('starts_with')` was silently ignored on the primary table: `TableQueryService::buildPlannerFilters()` hard-coded `operator: '='` for column-level filters, so `getFilterOperator()` (default `like`) only affected sub-row filtering. Column filters now route through the canonical `Column::applyFilter()` — the same owner sub-rows already use — so the configured `filterType` / `filterOperator` (partial `like` by default, `starts_with` / `ends_with` / comparison operators, relation `whereHas`) apply consistently on the main table. Covered by `TableQueryServiceTest` (default `like` partial match vs a `filterOperator('=')` exact match).
- **Repeater validation descends into nested layouts.** `Repeater::getItemValidationRules()` collected rules only from direct `Component` children, so fields wrapped in a `Grid`/`Section` inside a repeater — `Repeater::make()->schema([Grid::make()->schema([TextInput::make('name')->required()])])` — were never validated and invalid rows could be saved. Rule collection now recurses through `LayoutComponent` children. Covered by `RepeaterTest`.
- **`Form->disabled()` propagates into layout children and repeaters.** Only direct field components received the disabled state; fields inside a `Section`/`Grid`/`Repeater` in a disabled form stayed editable, and a repeater's add/remove/reorder buttons stayed active. `LayoutComponent::prepareChildren()` now takes a `disabled` flag, marks the layout, and cascades to descendants (`FormRuntime::prepare()` forwards `config->isDisabled`), so the repeater's own `isAddable()`/`isDeletable()`/`isReorderable()` — already gated on `isDisabled()` — turn off. Covered by `FormStandaloneTest` and `ComponentTest`.
- **Context-free dynamic action properties evaluate on record-less actions.** The `HasDynamicProperties` getters skipped their Closure whenever `$context` was falsy (`if ($callback && $context)`), so a `HeaderAction`/`BulkAction` — which carry no record — silently ignored a `->label(fn () => …)` / `->color(fn () => …)` and fell back to the default. A new `shouldInvokeDynamicCallback()` gate now runs zero-argument Closures even without a record, while a record-scoped `fn ($record) => …` still falls back (instead of erroring on a null record). Covered by `HeaderActionTest`.
- **Exports and the rendered table apply the default sort identically.** With a `defaultSort` configured, the export path (`getFilteredTableQuery()`) fell back to `getDefaultSort()` when no explicit sort was set, but the render/summary path (`buildTableQuery()`) passed `null` (no sort) — a latent asymmetry if the sort state was ever emptied while a default existed. `buildTableQuery()` now mirrors the `?: getDefaultSort()` fallback.
- **PostgreSQL search no longer interpolates the column into raw SQL.** `PostgresSearchStrategy` built its qualified-column clause with `orWhereRaw("{$column} ILIKE ?")`, inconsistent with `MySqlSearchStrategy` (safe `orWhere`) and with the `SqlSafety` gate `ApplySorting` uses. It now routes through the query builder — `orWhere($column, 'ilike', $term)` (the Postgres grammar supports `ilike`) — so the qualified column never reaches a raw string; the value stays bound as before. Not an exploitable hole (the column comes from Eloquent metadata) but it makes the safety convention uniform. Covered by `SearchStrategiesTest`.
- **Incomplete `BETWEEN` filter bounds no longer produce a match-nothing clause.** `ApplyFilters` passed `whereBetween($column, [$values[0] ?? null, $values[1] ?? null])`, so a single-sided range emitted `BETWEEN x AND NULL`, which matches nothing and silently returns no rows. A `BETWEEN` with only one bound now degrades to a `>=` / `<=` comparison and one with no bounds is skipped; a `NOT BETWEEN` requires both bounds (single-bound is ambiguous, so it is skipped). Not reachable through the shipped range filters (which already use `>=`/`<=`), so this is a hardening of the core query layer. Covered by `ApplyFiltersTest`.
- **`SelectFilter::searchable()` (and `native()`) actually change how the filter renders.** The flags were dead on the UI path: `tables/filters/select.blade.php` always emitted a browser-native `<select>` and the `Select` form field built by `getFormFields()` — the only place `->searchable()` was forwarded — is never rendered for a filter (that view path serves only the range filters). The same latent bug sat in the base forms `Select`: `components/select.blade.php` ignored `isSearchable()`/`isNative()` too, so the searchable combobox existed **only** in `BelongsToSelect`. The searchable Teleport + Floating UI combobox is now extracted to one canonical owner — `wire-core::partials.searchable-select` (single **and** multiple selection, `$wire.entangle`-bound, with an optional `$panelFooter` slot) — and consumed by the forms `Select` view (when `searchable() && ! native()`), the `BelongsToSelect` view, and the table `SelectFilter` view. `BelongsToSelect` previously carried its own near-identical copy of the combobox markup; it now delegates to the shared owner and contributes its "create new option" button through the panel-footer slot (`wire-forms::partials.belongs-to-create-option`), so the combobox UI lives in exactly one place. `SelectFilter::searchable()` now also opts the filter out of native rendering so `->searchable()` works on its own (an explicit later `->native()` still forces the native element). Covered by `SelectFilterTest` (native vs combobox render, multiple passthrough, `searchable()->native()` override), `SelectTest` (default native, searchable combobox, `native()` override), and `BelongsToSelectTest` (shared combobox render, native fallback, create-option footer).

### Changed
- **Wizard modal button labels are configurable and translatable.** The wizard `Back` / `Next` and the submit-in-progress `Saving…` labels were hard-coded `__('…')` calls in the default translation namespace with no fluent API. `HasModal` gains `modalPreviousActionLabel()` / `modalNextActionLabel()` / `modalSavingLabel()`, surfaced through `getModalConfig()`, each falling back to a new `wire-core::actions.{wizard_previous,wizard_next,submit_saving}` key (English + Czech shipped). The non-wizard footer's `Saving…` uses the same configurable label. Covered by `HasModalTest`.
- **Remaining hard-coded UI strings moved to translation keys.** The table's actions-column header fell back to a hard-coded Czech `'Akce'` (`tables/index.blade.php`) and `ExportAction::makeExport()` set a literal English `'Export'` label; both now resolve through `wire-table::messages.{actions_label,export_label}` (English + Czech), so every user-facing string in the runtime packages is translatable.
- **Reactive field-action recipes are documented for AI agents.** The bundled wire-forms guideline (`packages/boost/resources/boost/guidelines/wire-forms.blade.php`) documents `suffixAction()` / `prefixAction()` / `hintAction()`, the `Button` field, and the layout-level `$get`/`$set` accessors, so an agent reaches for a first-class field action instead of an `Html` field with a hand-wired `wire:click`. `DocsIndexTest` asserts the shipped corpus surfaces these recipes.


## [1.6.1]

### Added
- **Filament-style reactive state accessors in every field closure.** Dynamic field callbacks — `visible()`, `hidden()`, `disabled()`, `afterStateUpdated()` — now receive `$get`, `$set` and `$state` resolved against the **live** Livewire state bag, so a field can react to a sibling's value without reaching for a global `Livewire::current()` + `data_get()` workaround. The mechanism is a new canonical seam: `EvaluatesClosures::evaluate()` merges named accessors into the evaluated Closure when the component implements the new core contract `Foundation\Contracts\HasStateAccessors`, and `WireForms\Concerns\InteractsWithFormState` supplies them for fields. `$get('sibling')` reads another field under the same `statePath`; `$get()` reads the field's own value **live** (reflecting a `$set` made earlier in the same closure), while `$state` is a snapshot taken at call time; `$set('sibling', $value)` writes through the canonical `StateContainer::writeInto()` so it is StateContainer-safe and works identically inside a table action modal. Documented in the new `docs/forms/reactive-fields.md`.
- **`afterStateUpdated()` reactive hook with a single canonical owner.** A field can run a callback right after its bound value changes — `->afterStateUpdated(fn ($state, $old, $get, $set) => …)` — receiving the new value, the previous value, and the reactive accessors (parameters resolved by name, any subset in any order). Registering a callback **auto-enables `live()`** (without a server roundtrip the hook could never fire). The hook is owned in core by the `Foundation\Concerns\HasAfterStateUpdated` concern behind the `Foundation\Contracts\HasStateUpdatedCallback` contract; both form hosts route to it through one place — `WireForms\Concerns\DispatchesStateUpdates` maps the Livewire `updated` dot-path to the matching prepared field and fires its callback, so standalone `WithForms` components and table action modals share the lookup instead of each re-implementing it.
- **Modal footer actions.** Add extra buttons to an action modal's footer with `->modalFooterActions([ModalFooterAction::make('generate_slug')->action(fn ($data, $set) => …)])`. Each callback receives the live form-data bag as `$data`, a `$set` writer for it, `$component`, and the modal's `$record` / `$records` context, so a footer button can read and write the in-progress form without submitting it. `->submitsForm()` validates the form first, `->closesModal()` closes the modal after the callback returns, and `->position('before'|'after')` places the button around the built-in Cancel/Submit. Owned by `Core\Actions\ModalFooterAction` and the `Modals\Concerns\HasFooterActions` trait, rendered through `tables/partials/modal-footer-actions.blade.php`.

### Fixed
- **A form now propagates its Livewire instance to every field, not just the StateManager.** `Form::livewire()` forwarded the host only to the `StateManager`, leaving each `Field`'s `BelongsToComponent::getLivewire()` `null`, so `$component->getLivewire()` inside a `visible()` / `disabled()` closure returned `null` and reactive visibility could only be made to work through a `Livewire::current()` hack. `FormRuntime::prepare()` now forwards the resolved instance to every component — directly for top-level fields and recursively via `LayoutComponent::prepareChildren($parentPath, $live, $livewire)` for nested layouts — so fields resolve live state through the declared API. Combined with the accessors above, the `Livewire::current()` workaround is no longer needed.
- **`required()` on a hidden field no longer blocks submit.** `FormValidationResolver` flattened the schema and collected rules from **every** field regardless of `visible()`, so a `required()` rule on a field hidden by `->visible(fn ($get) => …)` failed validation against a value the user could never enter — the form refused to submit and `->action()` never ran. The resolver now skips components whose `isVisible()` is `false` when building rules, messages and attributes (visibility evaluated against live state, so a field toggled hidden by a sibling's value is excluded only while it stays hidden); repeaters are filtered the same way.
- **Multi-step wizard steps for a header action receive runtime context.** `getStepFormInstance($livewire, $context, $step)` passes `$context` into `ModalStep::getSchema($context)`, but for a `HeaderAction` the context was always `null` (header actions carry no record), so a `->schema(fn ($data) => …)` Closure that builds a later step from earlier answers could not resolve. `resolveCurrentModalAction()` and `resolveActionModalFormInstance()` now expose the live `modal.action.formData` bag as the header-action context, so a wizard's second step can branch on what was entered in the first. Covered by `WithTableWizardTest` ("passes the live form-data bag as context to a header wizard step", "builds the second step schema from first-step data").
- **Repeater add / remove / reorder no longer fatals with "Public method [addRepeaterItem] not found on component".** The Livewire action endpoints backing a `Repeater`'s buttons were not exposed on every host that can embed a form. They are now owned by one canonical trait, `WireForms\Concerns\InteractsWithRepeaters` (`addRepeaterItem` / `removeRepeaterItem` / `reorderRepeaterItems`), `use`d by both `WithForms` and `WithTable`, with writes routed through `StateContainer::writeInto()` so they work through the table's `tableState` StateContainer bag as well as plain array properties.

### Changed
- **`StateContainer::writeInto()` is the one writer for nested state.** Writing a value at a dot-path that crosses a `StateContainer` (the bag a table action modal binds) cannot go through `data_set()` — it silently drops the write on the overloaded `ArrayAccess` element. `writeInto()` walks the path, delegates to the container's `set()` / `replace()` when one sits on the path, and falls through to `data_set()` for plain hosts. `StateManager::set()`/`fill()`/`setState()`, the field `$set` accessor, and the repeater mutation endpoints all delegate to it, so the StateContainer-aware traversal lives in exactly one place.
- **Reactive-field behaviour is documented across the docs site and the AI guidelines.** New `docs/forms/reactive-fields.md` (accessors, conditional fields, `afterStateUpdated()`, prefilling a form from an action, footer actions); `docs/forms/overview.md` notes the live accessors on the inherited field API; `docs/core/modals.md` gains a "Building a step from earlier data" example showing `->schema(fn (array $data) => …)` (live even for header actions) and `docs/core/actions/index.md` cross-links it. The bundled wire-boost guidelines (`wire-core`, `wire-forms`) and the `wire-forms-development` skill document the `$get`/`$set` accessors, `afterStateUpdated()`, hidden-field validation skipping, `fillFormUsing()`, footer actions, and the dynamic wizard-step schema — so an AI agent stops reaching for `Livewire::current()`.

## [1.6.0]

### Added
- **New `nyoncode/wire-boost` package — AI tooling for the whole Wire ecosystem.** A `laravel/boost`-style companion that teaches AI agents the wireStack API surface and lets them introspect a running app. It ships an MCP server (built on `laravel/mcp`) exposing **20 tools** — including wireStack-specific introspection (`ListWireComponents`, `ListComponentTypes`, `DescribeComponentApi`, `DescribeForm`, `DescribeTable`, `DescribeInfolist`, `ListIcons`, `SearchDocs`, `WireConfig`) alongside general app tools (`ApplicationInfo`, `DatabaseSchema`/`DatabaseQuery`/`DatabaseConnections`, `ListRoutes`, `ListArtisanCommands`, `Tinker`, `ReadLogEntries`, `LastError`, `BrowserLogs`, `GetAbsoluteUrl`) — plus bundled AI guidelines (`wire-core`/`wire-forms`/`wire-table`/`wire-sortable`) and agent skills per package. An `InstallCommand` wires the MCP server and guidelines into the host app, and the tool set degrades gracefully when optional packages (`wire-forms`/`wire-table`/`wire-sortable`) are absent. Like `wire-sortable`, the package is excluded from `composer analyse`.

### Fixed
- **`TernaryFilter` actually filters again.** Selecting "Yes"/"No" returned **zero rows** for every boolean column. `TernaryFilter` carried correct boolean-coercion logic in its `apply()` (mapping the rendered `<select>` strings `'true'`/`'false'` to a real boolean `where`, plus a `= false OR IS NULL` branch under `nullable()`), but never overrode `bypassesPlanner()` (inherited `false`), so `TableQueryService` routed it through the `QueryPlanner` as a plain `FilterDefinition('active', '=', 'true')`. The resulting `where active = 'true'` matches nothing against a 0/1 boolean column — `apply()` was dead code on the UI path. `TernaryFilter::bypassesPlanner()` now returns `true` (same opt-out `DateFilter` uses for its non-planner-expressible month mode), routing ternary state through `apply()` so the string→boolean coercion and the nullable `OR IS NULL` expansion run. Covered end to end by `TernaryFilterApplyTest` (truthy / falsy / `nullable()` NULL-as-false / inactive).
- **`BarChartWidget` bars render with their colour in consuming apps.** The bar fill (`from-*-500 to-*-600`) and accent text (`text-*-600 dark:text-*-400`) are chosen at runtime by the canonical `HasColor::getGradientFillClasses()` / `getFillTextClasses()` resolvers, whose literal class strings live only in package **`src/`**. A consumer's Tailwind build scans the package **views** (`resources/views/**/*.blade.php`) but not `src/` (per `docs/start/getting-started.md`), and Tailwind v4's project auto-scan stops at the gitignored `vendor/`, so those gradient/text utilities were never emitted into the host CSS — bars rendered with the correct width/height (`w-[var(--value)]` / `h-[var(--value)]`, which *are* literal in the partials) but **no visible colour**. A scanner-only safelist view (`resources/views/widgets/bar-chart/safelist.blade.php`, hidden and never `@include`-d) now lists every gradient-fill / accent-text class the widget can emit plus `bg-gradient-to-r` / `bg-gradient-to-t` and the value-driven sizing utilities, so a host scanning the package views generates them without any manual `tailwind.config.js` safelist. `HasColor` stays the canonical runtime owner; the safelist only guarantees static discoverability and is kept in sync by `BarChartSafelistTest`. The monorepo workbench masked the bug because its `app.css` also scans `packages/*/src`.
- **wire-boost AI guidelines and skills no longer ship example code that fails to run.** A code-grounded audit of the bundled guidelines (`packages/boost/resources/boost/guidelines/*.blade.php`) and agent skills (`packages/boost/resources/boost/skills/*/SKILL.md`) against the actual package source found six concrete examples an agent would copy verbatim and ship broken: `BadgeColumn::make(…)->color(fn ($state) => …)` (×2 — `Column::color()` takes `string|Color|null`, never a Closure; per-row badge colour is `->colorUsing()`); `->summarize(SummaryType::sum())` (no such static — `SummaryType` is a string-backed enum, so `SummaryType::Sum`); `EditAction::make()->modal(fn () => Modal::make()…)` (`HasModal::modal()` takes a `ModalContract` instance, not a Closure — `->modal(Modal::make()…)`); `Grid::make(2)` (the argument is the component name, not a column count — `Grid::make()->columns(2)`); and `Stat::make('Users', User::count())` (the `$value` parameter is typed `string`, so `(string) User::count()` under `strict_types`). The dynamic side of wire-boost (the reflection-based MCP tools, config keys and icon lookups) was verified accurate and unchanged.

### Changed
- **wire-boost guidelines spell out *when* to use each colour/icon setter, not just that it exists.** Reflecting a real divergence in the wireStack API surfaced by the audit above: on `BadgeColumn`/`IconColumn`, colour resolves four ways by intent — `->color('success')` (one fixed colour, `string|Color|null`), `->colors([state => color])` (static map), `->colorUsing(fn ($state) => …)` (computed per row), or nothing when the state is an enum implementing `HasColor` (auto-resolved); icons mirror this (`->icon()` / `->icons()` / `->iconUsing()` / enum `HasIcon`). On **actions**, by contrast, `->label()` / `->icon()` / `->color()` / `->tooltip()` / `->size()` each accept `string|Closure|null` directly (the Closure receives the record, `fn (Model $record)`), so dynamic values do **not** go through a `*Using()` variant. The guidelines now document both rules side by side so an agent does not cross-apply one surface's convention to the other, plus that `->action(fn ($record) => …)` receives the current record.

## [1.5.3]

### Added
- **Multi-step wizard modals render end to end.** `HasModal::steps([ModalStep::make()…])` previously only stored the steps and set `hasModal = true` but never built a form instance, so an action with steps fell through to the empty/confirmation branch — `action-modal.blade.php` rendered only `$actionFormInstance` / `$actionInfolistInstance`, with no step renderer, indicator, or navigation. The wizard now has a full runtime: each step's schema is built as a `Form` sharing the single `modal.action.formData` state bag (data persists across steps); the modal renders a step indicator plus Back / Next / Submit driven by `modal.action.currentStep`; `nextActionModalStep()` validates the current step (field schema via the Form runtime, then `ModalStep::validation()` rules, then the `afterValidation` hook) before advancing and runs the next step's `before` hook to pre-fill it; `prevActionModalStep()` steps back without validating; and `submitActionModal()` re-validates every step cumulatively before executing (the per-step `afterValidation` hooks are skipped on submit so they don't fire twice). `HasModal::getStepFormInstance()` / `getModalStep()` / `getStepCount()` own per-step form building, and `hasFormModal()` / `hasFormInstance()` / `doesRequireConfirmation()` now account for multi-step actions.
- **`Action::modal(ModalContract)` configures an action from a declarative modal object.** The `Modals\{Modal, SlideOver, ConfirmationDialog, Wizard}` config objects shipped with full fluent APIs and tests but were wired to nothing — no action consumed them, and the only rendered path was the action-fluent API (`requiresConfirmation()` / `slideOver()` / `steps()`). They are now first-class inputs: `->modal(Wizard::make()->steps([…]))`, `->modal(SlideOver::make()->heading(…))`, `->modal(ConfirmationDialog::delete('User'))`, and `->modal(Modal::make()…)` translate the config object into the action's modal state and render through the existing runtime (a `Wizard` flows into the multi-step runtime above). `ModalContract` is enriched with the common getters every implementation already had — `getIcon` / `getIconColor` / `getColor` / `getSubmitLabel` / `getCancelLabel` / `hasStickyFooter` / `hasStickyHeader` / `getMaxHeight` / `getId`. (The `Modals\View\{Modal, SlideOver, Confirmation}Component` Blade components are unaffected — they remain the registered `<x-wire-modals::*>` rendering primitives.)

### Fixed
- **Teleported dropdown panels stay pinned across Livewire morphs.** A Livewire re-render can detach/replace a dropdown trigger or strip the inline `left` / `top` styles Floating UI writes (they are absent from the server HTML), so the panel recomputed its position against a disconnected node and collapsed into the **top-left corner** until the next scroll/resize. The dropdown bundle now guards `reposition()` with an `isConnected` check (positioning is skipped until both the reference and floating ends are reconnected) and re-pins via a `MutationObserver` on every morph that touches the panel, ignoring its own inline-style writes to avoid an update loop. Ships in the precompiled `wire-core-dropdown.js`.

### Changed
- **`SqlSafety` is now the wired canonical owner of SQL keyword / identifier safety.** It was documented as the mandatory gate for "anything touching SQL identifiers" but had **zero call sites**, while the actual safety was re-encoded inline. `SqlSafety` gains `normalizeDirection()` and `normalizeNullsPosition()`, and `SortClause` delegates to them — its duplicated `asc`/`desc` and `FIRST`/`LAST` allow-lists are removed. The two raw-SQL query pipes now route through it: `ApplyFilters` calls `assertValidOperator()` before interpolating an operator into a `whereRaw` sql-expression filter (the operator allow-list was documented but never enforced), and `ApplySorting` calls `assertValidQualifiedColumn()` before interpolating a column into a `NULLS` `orderByRaw`. This was not an exploitable hole — user input already flows through the query builder (quoted identifiers, bound values) and the raw paths use developer-provided expressions — but it makes the documented invariant true and removes the duplicate allow-list.
- **Button sizing has one canonical resolver.** The `xs/sm/md/lg` button padding scale (and its icon-only square-padding variant) was copy-pasted verbatim across `BaseAction::resolveButtonSizeClasses()`, `ActionGroup::getTriggerClasses()`, and `ButtonColumn::getButtonClasses()`; all three now delegate to the new `HasSize::getButtonSizeClasses($size, $iconOnly)` (next to `getBadgeSizeClasses`).
- **The confirmation modal's submit button delegates to the canonical colour owner.** `ConfirmationComponent::submitButtonClasses()` re-implemented its own hue `match` that had drifted from `HasColor::getModalSubmitButtonClasses()` (different hover hue, missing `active:` state); it now calls the canonical resolver, so the confirmation footer matches the table action-modal footers.
- **Column responsive visibility is owned by the `HasResponsive` trait.** `Column` carried an inline copy of `visibleFrom` / `hiddenFrom` / `getResponsiveClasses` / `hasResponsiveVisibility` that was byte-for-byte identical to the `HasResponsive` trait — which had no consumers. `Column` now `use`s the trait (its single canonical owner) and the inline copy is removed; the trait absorbs the previously Column-only `2xl` hidden breakpoint and `hasResponsiveVisibility()`.
- **Dead table concerns removed.** `Concerns\HasFormatting` (standalone static money/number/date formatters, superseded by `Column::formatStateUsing()` and column-local helpers like `TextInputColumn::money()`) and `Concerns\WithRowPolling` (a self-described legacy shim whose real `refreshRow()` lives on `WithTable`) had no production consumers and are deleted.

## [1.5.2]

### Fixed
- **Header-action form modals seed their `fillFormUsing` defaults.** `HasModal::getFormDefaults()` and the fill step in `getFormInstance()` were both gated on `$context !== null` — a guard meant to avoid calling a record-typed row-action closure with `null`. Header actions, however, legitimately have **no record** (`$context` is always `null`) and supply a zero-argument closure, so that guard silently discarded their defaults: `fillFormUsing(fn () => ['permissions' => []])` never ran and the modal's `tableState.modal.action.formData` stayed `[]`. Scalar fields hid the problem (an uninitialised text field still renders an empty input), but an array-typed field bound by `wire:model` was left **undefined**, so Livewire collapsed a `CheckboxList`'s grouped checkboxes into a single shared boolean — ticking one box ticked them all. Both gates now run whenever `fillFormUsing` is set; row/bulk actions still always pass a non-null context (they return early when no record is found), so only header actions are affected.


## [1.5.1]

### Changed
- **Reusable view markup is owned in PHP, not duplicated in Blade.** A multi-threaded audit of the "Htmlable render" convention (reusable UI markup lives behind PHP htmlable getters / canonical resolvers; Blade only consumes) consolidated the remaining drift. The loading-spinner SVG, previously hand-inlined in four places (table column partial, `header-action`, `action-modal` ×2, forms `file-upload`), now has a single canonical owner `wire-core::partials.spinner` (`$class`, optional `$wireTarget`) that every site delegates to. The sortable drag handle is no longer a JS template string — its markup moved to `wire-sortable::partials.drag-handle`, rendered by the new `Table::getDragHandleHtml()` macro and injected into the Alpine component as config. The infolist column-span `match` (duplicated across six entry views) is now `HasColumnSpan::getColumnSpanClass($default)`; `StackedColumn` builds its stacked lines via `getLinesHtml(): Htmlable` (escaped) instead of a Blade closure; `BarChartWidget` exposes `getCardRadiusClass()` / `getPartialName()`; and the table's responsive stacked-layout classes resolve through `Table::getStackedTableHiddenClass()` / `getStackedCardsVisibleClass()`. `HeaderAction::getBadgeHtml()` now returns `Htmlable`, matching `ActionGroup`.
- **Forms colour palettes and modal/stat surfaces delegate to canonical resolvers.** The `Alert` and `Rating` Blade `match` maps and the unsafe `text-{$color}-…` string interpolation in `stats-overview` are gone. `Alert::getColorClasses()` delegates to a new `HasColor::getAlertColorClasses()` (soft banner surface — `bg-*-50` / `border-*-200` / `text-*-800`); `Rating::getColorClasses()` keeps its brighter `-500/-400` star scale as an owner-local `rating-active` surface (values unchanged). The action-modal submit button (two formerly inline `match` blocks, slide-over + centered) now resolves through `HasColor::getModalSubmitButtonClasses()`, surfaced via `HasModal::getModalConfig()['submitButtonClasses']`, so both footers stay in sync. `Stat` gains `getValueColorClass()` / `getDescriptionColorClass()` / `getChartColorClass()` and `TextEntry` gains `getTextColorClass()` / `getBadgeColorClass()`, all routed through the canonical (JIT-safe, allow-list) `HasColor` palette.

## [1.5.0]

### Added
- **Enum-sourced options auto-add an `in:` validation rule.** When a single-value `Select` or `Radio` takes its options from an enum class, the field is automatically constrained to those keys (`Rule::in([...])`) — a tampered or stale submission outside the enum is rejected without the owner restating the rule. The logic lives on `WireForms\Concerns\HasOptions` behind the new `WireForms\Contracts\ProvidesImplicitValidationRules`, and `HasFormValidation` merges it in. It is skipped when options are a plain array (the set may be dynamic), for multi-value fields (array state can't be a single `in:`), and when the owner already declared an `in:` / `Rule::in()` / `Rule::enum()` rule.
- **`TextInput::datalist()` accepts an enum class.** Passing an enum class uses its case labels as the input's suggestion list, mirroring the option-field shorthand.
- **Enum classes can populate field options directly (Filament-style).** Any option-based surface now accepts a backed/unit enum class-string instead of a `[value => label]` array — `->options(Status::class)` — and expands it to a map keyed by the backing value (or case name for unit enums). Enums implementing `Foundation\Contracts\Enum\HasLabel` render `getLabel()` as the option label; enums exposing a `label()` method use that; everything else falls back to a headline of the case name. The expansion is owned by a single canonical method, `EnumResolver::options()` (plus `isEnumClass()` and the pass-through `normalizeOptions()`), and every surface delegates to it: form `Select`, `Radio`, and `CheckboxList` (via the new shared `WireForms\Concerns\HasOptions` trait), table `SelectColumn`, and table `SelectFilter` (whose former package-local enum `match` map is removed in favour of the shared owner). The generic column-level APIs accept it too — `Column::editable(type: 'select', options: Status::class)`, `Column::filterable(type: 'select', options: Status::class)`, and `Column::filterAsSelect(Status::class)`. Closures returning an enum class are expanded too; arrays pass through untouched.

### Changed
- **A label-less enum now displays a headline of its case name everywhere, not its backing value.** `EnumResolver::label()` (and therefore every display surface — table columns, infolist entries, exports, grouping, filter chips) previously fell back to the raw scalar for an enum that does not implement `Enum\HasLabel` (`Status::Active = 'active'` rendered `active`). It now resolves through the same canonical order as option labels — `HasLabel::getLabel()`, then a `label()` method, then `Str::headline($case->name)` (`Active`, `InReview` → `In Review`) — so the same enum reads identically on a cell, an export, and a `<select>` option. Enums implementing `HasLabel` and non-enum values are unaffected; `scalar()` (used for keys, copy values, comparisons, serialization) still returns the backing value.

### Fixed
- **`Action::visible(Closure)` is honoured again.** The Actions `HasVisibility` trait implemented `visible()` as `hidden(! $visible)`; for a closure, `! $closure` coerced the object to `true`, so the callback was discarded and `hidden(false)` made the action **always visible** — silently bypassing per-record visibility logic such as `->visible(fn ($record) => $record->canEdit())`. The trait now branches on the closure and stores a negating wrapper, matching the Foundation `HasVisibility` behaviour.
- **Repeater state path keeps its form prefix.** A `Repeater` nested in a form (or any layout) never had its own state path set during `prepareChildren()`, so `getStatePath()` dropped the prefix (returned `contacts` instead of `data.contacts`) and the add/remove handlers and `wire:model` bindings wrote to the wrong location. `LayoutComponent` now records a resolved absolute path during preparation (idempotent — re-running never double-applies the prefix) and `Repeater::getStatePath()` reads it.
- **Repeater items are validated at the correct paths.** Repeater child fields were flattened and validated at the template path (`data.label`) instead of the per-item path, so per-item rules never matched real data, and the repeater's own `min/max-items` / `array` rules were never collected (the resolver called `getValidationRules()` while `Repeater` defined `getRules()`). The validation resolver now treats repeaters as opaque during flattening and emits container rules at the repeater path plus per-item **wildcard** rules (`data.contacts.*.label`); `required()` on a repeater adds `required` + `array`.
- **`<x-wire-actions::button>` no longer fatals for header/bulk actions.** The component's fallback (taken when an action has no `getRenderData()`, i.e. `HeaderAction` / `BulkAction`) called the `protected` `resolveSolidColorClasses()` / `resolveButtonSizeClasses()` with missing arguments, throwing `ArgumentCountError`. The fallback now uses a single public `BaseAction::getButtonClasses()` that assembles base + size + color via the canonical resolver.
- **Relation (dotted) filter names work from the UI.** A filter named `customer.status` is bound nested by `wire:model` (`filters.customer.status.value`) but was read back with a flat key, so the value never applied and the chip's remove button couldn't find it. Filter init, the query service, indicator chips, sub-row filters, and `removeTableFilter()` now read/write through `data_get` / `Arr::set` / `Arr::forget` (pruning empty parent nests), so dotted names round-trip end to end.
- **Multi-value field state is typed as an array.** `Select` (multiple) and `CheckboxList` inherited `getStateType() === 'string'`, so a stray scalar was left as a string the bound control couldn't use. Both now report `'array'` (Select only when `->multiple()`), matching `Tags` / `KeyValue` / `FileUpload`.
- **`DateTimePicker` stores a serializable date string, not a Carbon.** The field hydrated its state to a `Carbon` instance inside the Livewire array, which is fragile to serialize and unparseable by the Alpine/native picker. A new format-qualified hydrator type (`date:<format>`) parses any date-like input and returns a mode-appropriate **string** (`Y-m-d`, `Y-m`, `H:i[:s]`, `Y-m-d\TH:i[:s]`); the core `StateHydrator` owns the generic formatting while the field owns its format.
- **Column text filters ignore non-scalar values.** `applyTextFilter()` built `"%$value%"` without a type guard, so a crafted/stale array column-filter value raised an "Array to string conversion" warning and a garbage `LIKE`. Non-scalar values are now ignored.
- **Cleared range filters no longer count as active.** The toolbar derived active filters with a bare `array_filter($tableFilters)`, so a range filter typed then emptied (`['min' => '', 'max' => '']` — a truthy array) stayed "active", contradicting the (correctly empty) indicator chips. The active check now recurses and rejects all-empty values.
- **`Toggle` colours and icons render.** `onColor` / `offColor` / `onIcon` / `offIcon` were fully wired in PHP but the view hardcoded `bg-primary-600` / `bg-gray-200` and drew no icons. The toggle now resolves its track colours via `getOnColorClasses()` / `getOffColorClasses()` (purge-safe, toggle-specific) and renders the on/off icons.
- **Sortable column reordering supports all columns and non-integer user keys.** Non-sortable column `<th>`s emitted no `data-column`, so they couldn't be drag-reordered and were silently dropped from the saved order; every column header now carries `data-column`. The per-user column-order persistence typed the user id as `?int`, throwing on UUID/ULID auth keys — the model, concern, and migration now accept `int|string` (migration column type configurable via `wire-sortable.user_key_type`: `id` / `uuid` / `ulid`).
- **`SortableTable::alwaysReorderable()` actually enables reordering.** The method was missing on the subclass and fell through to a `Table::macro` writing a different property, so `isReorderable()` stayed `false` and reorder mode never engaged. It is now a real method (implying `reorderable()`), and `getOrderColumn()` reads the `wire-sortable.order_column` config default that was previously ignored.

### Changed
- **Bulk-action buttons delegate to the canonical colour owner.** `actions/bulk-button.blade.php` re-encoded the palette with an inline `match` map whose outlined branch only handled `primary` / `danger` (rendering `success` / `warning` / `info` grey); it now calls `getButtonClasses()`, so every hue and the solid/outlined split come from the shared `HasColor` resolver.
- **Toggle track colours delegate to the canonical palette.** The forms `Toggle` carried two package-local `match` maps for its on/off track fills (drifting from the shared palette, e.g. `info → cyan-600` instead of `cyan-500`); both now resolve through Foundation `HasColor` — `getOnColorClasses()` via the existing `getSolidBgClass()` and `getOffColorClasses()` via a new canonical soft-fill resolver `HasColor::getSoftBgClass()` (muted tinted background, same hue vocabulary, neutral-gray default). The table `ToggleColumn` is wired to the same owners: it already used `getSolidBgClass()` for the "on" track, and now honours `offColor()` through `getSoftBgClass()` instead of hardcoding `bg-gray-200` in the view (gray default keeps existing toggles visually unchanged).
- **Dead filter views removed.** `tables/filters/{date,number-range,text}.blade.php` were never resolved (filters render through `form-field`, `select`, or `ternary`) and one carried an inconsistent `wire:model` shape; they are deleted to prevent drift.

### Security
- **Repeater relationship saves no longer mass-assign a client-supplied primary key.** `RelationshipSaveHandler` passed the full item array (including its `id`) straight to `->create()` / `->update()`, letting client state set the primary key on create. The key is now stripped from the payload before persistence (it is still used to match existing rows).

## [1.4.2]

### Fixed
- **Table filters no longer fatal with `htmlspecialchars(): … array given`.** Single-value filter views echoed/cast their state value directly into a string context, so an array value reaching a single-value filter — via an array `default()`, a multiple/single-select mismatch, or stale URL/session state — raised a `TypeError` and took down the whole table render. The filter views are now defensive: `filters/select.blade.php` normalizes the current value into a list of comparable strings used uniformly for single and multiple selects (dropping the `(string) $currentValue` cast that blew up on arrays), `filters/form-field.blade.php`, `filters/text.blade.php`, and `filters/date.blade.php` guard their input value with `is_scalar()` before echoing, and the column-level `columns/partials/filter-select.blade.php` guards the value before its option comparison.

## [1.4.1]

### Fixed
- **`ActionGroup` dividers now render in every dropdown.** The generic `<x-wire-actions::group>` view rendered a bare `{{ $items }}` slot that `GroupComponent` never populated, so the dropdown came out empty — no items and no `Action::divider()` / `divided()` separators. Dropdown body rendering is now owned by `ActionGroup::getDropdownItemsHtml($record)` (sibling of `getBadgeHtml()`): it resolves auto- and manual dividers and renders each item through the canonical dropdown-item partial. Both the core group view and the table row-action group view consume the single method, and the group correctly collapses to one inline button when only a single executable action is visible.

### Changed
- **Action group rendering unified into one canonical view.** The duplicated core (`actions/group.blade.php`) and table (`tables/actions/action-group.blade.php`) dropdown markup is consolidated: the table view now `@include`s the core view, and item/divider/single-action rendering live on `ActionGroup` as htmlable getters (`getDropdownItemsHtml`, `getSingleActionHtml`, `countExecutableActions`) plus `Action::renderForDropdown()` / `Action::renderDivider()`. The dead, never-included `wire-core::actions.dropdown-item` partial was removed. Dropdown design polished to match the rest of the UI (`rounded-lg`, `ring-black/5`, `x-cloak`).

- **Table search no longer fails on MySQL / MariaDB.** A 1.4.0 hardening attempt wrapped every `LIKE`/`ILIKE` predicate with an explicit `ESCAPE '\'` clause to escape user-typed `%`/`_` wildcards. On MySQL/MariaDB the backslash is itself a string-literal escape, so `'\'` is an unterminated string and the query died with `SQLSTATE[42000] … syntax error … near '\')'` — any table search was unusable. The escaping (and the `EscapesLikeTerm` concern) is reverted; the search strategies are back to the proven `LIKE ?` / `ILIKE ?` form with the term bound as a parameter. (The wildcard-escaping behaviour will be reintroduced per-dialect, since `ESCAPE '\'` is not portable: MySQL/PostgreSQL already default to a backslash escape, only SQLite needs the explicit clause.)

## [1.4.0]

### Added
- **PHP enum casts work everywhere a value is displayed.** When an Eloquent model casts an attribute to a PHP enum (`$casts = ['status' => Status::class]`), the raw enum instance now flows safely through every surface instead of fataling on `(string) $enum`. A single canonical owner, `Foundation\Support\EnumResolver`, normalizes any value — `scalar()` (backed → value, unit → case name), `label()` (human text), `color()` and `icon()` — and every downstream surface delegates to it rather than re-encoding `(string) $enum` or local `match` maps: table columns (`TextColumn`, `BadgeColumn`, `IconColumn`, `SelectColumn`, `TextInputColumn`, `PollColumn`), grouping/summary/filter indicators, all three exporters (CSV/Excel/PDF, via `ResolvesExportValue`), infolist entries (`TextEntry`, `IconEntry`, …), and form state (`StateManager::fill()` reduces enum-cast values to their scalar form so the wire-bound state stays safe and matches `<option>` values). `StateSerializer` now delegates its enum branch to the same owner. Non-enum values pass through untouched.
- **Opt-in enum contracts `Foundation\Contracts\Enum\{HasLabel, HasColor, HasIcon}`.** An enum used as a cast may implement these to carry its own display label, palette color, and icon (Nova/Filament-style). `BadgeColumn`, `IconColumn`, and `IconEntry` auto-resolve color and icon straight from the enum case when no explicit `colors()`/`icons()` map matches; display surfaces render `getLabel()` when present, falling back to the backing value / case name. Distinct from the builder-facing `Foundation\Contracts\HasLabel`/`HasIcon` (which carry fluent setters for components). Exports and group-by labels use the display label, matching what is shown on screen.
- **`EnumResolver::display()` – canonical display normalizer.** One entry point that turns any owner-provided value into a `(string)`-safe form: enum → label, array / JSON-cast attribute → compact JSON, scalars untouched. Used by the base column formatter, the shared `FormatsState` concern, infolist entries, and the exporters.

### Changed
- **`StateSerializer` enum serialization delegates to `EnumResolver`.** The wire-transfer serializer no longer carries its own `BackedEnum`/`UnitEnum` branch; it reuses the canonical owner so serialized and displayed enum values stay in lockstep. Behavior is unchanged.

### Fixed
- **Array / JSON-cast attributes no longer render as the literal `Array`.** A column, infolist entry, or export over an `array`/`json`-cast attribute previously hit `(string) $array`, raising an "Array to string conversion" warning and printing `Array`; it now renders compact JSON via `EnumResolver::display()`.
- **`NULLS FIRST/LAST` sorts no longer double-prefix the keyword.** A `SortClause` built with `'NULLS LAST'` combined with the `ApplySorting` pipe (which already prepends `NULLS`) would have emitted the invalid `NULLS NULLS LAST`. `SortClause` now stores the bare `FIRST`/`LAST` keyword (accepting either form on input).

### Security
- **Sort direction and `NULLS` position are normalized before reaching raw SQL.** `SortClause` now collapses `direction` to an `asc`/`desc` allow-list and `nullsPosition` to `FIRST`/`LAST`/null in its constructor — the single owner of a sort clause. Previously these flowed unnormalized into `orderByRaw` for SQL-expression and `NULLS` sorts; the URL query-string path already validated direction, but this hardens the sink itself (and stops a tampered direction from throwing on plain `orderBy`).

##[1.3.0]

### Added
- **`BarChartWidget` – pure-CSS bar chart widget (no JS/Chart.js).** A dependency-free dashboard widget rendered entirely with Tailwind utilities, distinct from the existing JS `ChartWidget` (both coexist). Three visual modes selected from `type()` + `variant()`: vertical *finance* bars (value above, light max-height track, `MM / YYYY` caption below), vertical *system* bars (icon + label + percentage above a 0–100 % track with optional grid lines via `showGrid()`), and horizontal *system* progress bars (label left, value right). Fluent API mirrors the other widgets: `heading()`, `description()`, `type()` (vertical\|horizontal), `variant()` (finance\|system\|default), `items([ChartItem, …])`, `showGrid()`, `showMenu()`, `maxValue()`, `height()`, `rounded()`, `lazy()`. Each `ChartItem::make($label)` carries `value()`, `formattedValue()`, `color()`, `percentage(0–100)`, and `icon()`. Fill size is the only dynamic style, passed as a CSS variable (`style="--value: 72%"`) consumed by Tailwind arbitrary values (`h-[var(--value)]` / `w-[var(--value)]`). Inputs are validated (`type`/`variant` allow-lists throw on invalid values; per-item percentage clamped to 0–100), and colors map through a safe allow-list — no arbitrary class injection.
- **`HasColor::getGradientFillClasses()` / `getFillTextClasses()`** – canonical resolvers for bar/progress fills and their matching accent text, using literal chart hues (`blue` → `blue-500/600`, `green` → `green-500/600`, `gray` → `slate-400/500`).
- **Infolists – read-only, schema-driven display of a single record.** A new `wire-core` subsystem (alongside widgets) and the display counterpart of a form: `Infolist::make()->record($model)->schema([...])`. Binds an Eloquent model or a plain array, resolves each entry's value by name with dot notation (`data_get`), and reuses the canonical schema layout (`Section`, `Grid`, `Fieldset`) and Foundation concerns (label, icon, color, size, visibility, column span). Full entry set: `TextEntry` (money/numeric/date/dateTime/since via the shared `FormatsState` concern, plus `badge()`, `copyable()`, `limit()`, `weight()`, `prose()`, `listWithLineBreaks()`/`bulleted()`), `IconEntry` (`boolean()` and state→icon `icons()`/`colors()` maps), `ImageEntry` (`disk()`, `imageSize()`, `circular()`, `stacked()`, `defaultImageUrl()`), `ColorEntry`, `KeyValueEntry`, and `RepeatableEntry` (nested schema per relation/array item). `Infolist` is `Htmlable`, so it renders with a plain Blade echo. Host trait: `Infolists\Concerns\WithInfolists`.
- **`Action::infolist()` – open a record in a read-only modal.** `HasModal` gains `infolist(array|Infolist|Closure)` alongside `form()`: the action's record is bound automatically, the modal is not a confirmation, and it renders only a close button. `ViewAction::make()->slideOver()->infolist([...])` shows a record without a submit action; the table runtime resolves it lazily (stateless) and the action-modal partial renders it in both centered and slide-over variants.
- **`Foundation\Concerns\FormatsState`** – canonical numeric/money/date state formatting extracted from `TextColumn`, now shared by table columns **and** infolist text entries so a value formats identically wherever it is displayed.
- **`Foundation\Schema\{Section, Grid, Fieldset}`** – the schema layout is promoted into `wire-core` so forms and infolists share one owner. The `wire-forms` layout classes become thin subclasses (keeping their form-specific Blade chrome) for full backward compatibility; they are deprecated for removal in v2.0 in favor of the core schema layout.

##[1.2.0]

### Added
- **Poll change detection** – `Table::pollChangeDetection()` skips the full poll re-render (query + summaries + DOM morph) when a cheap checksum of the filtered data (`COUNT(*)` + `MAX(updated_at)` in one query) is unchanged since the last poll. Pass a closure (`->pollChangeDetection(fn ($query) => …)`) when parent timestamps don't capture relevant changes (e.g. child-table rollups). Opt-in; default behavior is unchanged.
- **Sub-row grand totals in the main footer** – a `query`-scoped summary on a sub-row column (`->summarizeSum('Celkem')`) renders the total of all children across all parents in the main table footer, computed in SQL over the child table. No parent rollup column needed; honours `Filter::subRows()`, `subRowQuery()`, the interactive sub-row filter bar, and the footer scope toggle (all / page / selection parents).
- **Row grouping with subtotals** – `Table::groupBy('customer')` keeps groups contiguous (group order is prepended to the active sort), renders a header row per group (`groupLabel(string|Closure)`), and adds per-group subtotal rows for every column with a summary (`groupSummaries(false)` to disable); the grand-total footer stays.
- **Summaries in exports** – CSV, Excel, and PDF exports append the `query`-scoped column summaries (the footer grand totals) after the data rows as `Label: value` cells; opt out with `TableExport::withSummaries(false)`. Custom PDF views receive a new `summaryRows` variable.
- **`SummaryType` enum** – summary aggregate types are a backed enum (`NyonCode\WireTable\Columns\SummaryType`): `->summarize(SummaryType::Median)` with full IDE completion. The enum owns the per-type semantics (default labels, count formatting, SQL portability, empty-set results). Strings stay accepted and are normalized to the enum; unknown type strings now throw an `InvalidArgumentException` instead of silently rendering an empty footer value.

### Changed
- **Rollup grand totals compute in SQL.** Summarizing a rollup column (`->sums()` + `->summarizeSum()`) previously loaded every filtered parent row into memory and summed floats in PHP; the rollup alias is now aggregated in SQL over a derived table — no row loading, database decimal precision.

### Performance
- **Row selection is client-side — a checkbox click no longer costs a server roundtrip.** Selection state lives in Alpine, entangled (deferred) with `tableState.selection.records`: checkboxes, the select-all header state, row highlight, and the selection bar (count, plural label, deselect) all react instantly without re-rendering the table. The server state syncs with the next request (bulk actions always see the current selection); tables with a summary footer auto-commit selection changes debounced (~350 ms) so selection-scope totals and the scope toggle stay correct. Server methods (`toggleRecordSelection()`, `selectAllRecords()`, …) remain for backwards compatibility.
- **`subRowsLimit()` no longer loads full child sets into memory.** The eager load now fetches only `limit` rows per parent (native per-parent eager-load limit, window function) plus one `loadCount` query for exact "show more" totals; parents flagged show-all still load their full set. Previously every expanded/flattened parent loaded *all* children just so the limit could be applied in memory. On Laravel 10 (no per-parent eager-load limit) the loader transparently falls back to the previous full-load + in-memory limit, so behaviour is identical there.
- **Footer summaries batch into a single SQL query.** Every `query`-scoped summary previously ran its own aggregate query on each Livewire render (a footer with 5 summaries = 5+ queries per interaction). All SQL-native summaries now compute in one aggregate query (plus one for rollup columns over the derived table); sub-row grand totals batch the same way over the child query. Closure summaries, statistical types (median, stddev, …), and `when()`-restricted summaries keep the per-summary fallback with identical results.
- **Package views no longer go through the deprecated magic properties.** `index.blade.php` and the sub-row partials read `$component->tableState` directly (precomputed once per render) instead of `$component->tableFilters` & co., which rebuilt the legacy property map on every access — per row, per column. The map itself is now memoized, so user code on the legacy properties is cheaper too.
- **Row loops reuse the precomputed visible-column set.** Header, filter row, body cells, and sub-row tables no longer re-evaluate `canView()` (which may hit the Gate) and `isColumnVisible()` per cell — visibility resolves once per render (once per parent for sub-rows).
- **Selected records are memoized per request** (selection-scope summaries, grand totals, and bulk modals previously each ran the same query) and **group subtotals partition the page once** instead of re-filtering all page records per group.
- **`StateContainer::get()` traverses the path once** instead of the previous `has()` + `resolve()` double walk — it runs hundreds of times per table render.
- Capability auto-resolution in `TableQueryService` is skipped when the metadata registry holds no column/accessor metadata — removes a no-op per-column walk from every query build.

### Fixed
- **Query cache no longer serves page 1 for every page.** Pagination is applied inside the cache callback, so the page number was missing from the cache key (`cacheQuery()`) — all pages shared one entry for the TTL. The current page (or cursor) is now part of the key, including with a custom `cacheQuery(key: …)`.
- **`subRowsLimit()` on Laravel 10 showed too few children.** The per-parent eager-load limit (a window function) only exists on Laravel 11+; on Laravel 10 it applied a single global `LIMIT` across all parents, so the first parent received fewer than `limit` rows. The loader now detects the framework capability and falls back to full-load + in-memory limiting on Laravel 10.


## [1.1.0]

### Added
- **Sub-row scoped table filters** – `Filter::subRows()` targets the child records of `Table::subRows()`: parents reduce to those with a matching child (`whereHas`), expanded panels show only matching children, and rollup aggregates (`->sums()`, `->counts()`, …) plus their footer grand totals count only the matching children.
- **`DateFilter::month()`** – Month/Year filtering (`whereYear` + `whereMonth`) rendered as a native month picker; combines with `subRows()` for filtering by the month of child records.
- **`DateTimePicker::asMonth()`** (wire-forms) – month mode rendering a native `<input type="month">`.
- **URL query-string persistence** – `Table::queryString()` keeps search, sort, per-page, and filter state in the URL (shareable/bookmarkable table views). Incoming values are validated against the table config; an optional prefix (`queryString('orders_')`) avoids collisions between multiple tables on one page.
- **Filter indicator chips** – active filters render as removable chips under the toolbar with per-type labels (option labels, range bounds, translated month names); customizable via `Filter::indicator(string|Closure)`, removable via the new `removeTableFilter()` action.

### Fixed
- Multiple-select filter (`SelectFilter::multiple()`) no longer crashes the select view when an array value is active, and renders the selected options correctly.
- **Action modal forms no longer lose typed text.** Action forms forced `wire:model.live` on every field, so each keystroke pause triggered a full component re-render whose DOM morph raced further typing and erased it. Fields now default to deferred `wire:model` (values are sent with the submit call), eliminating both the text loss and the per-keystroke server roundtrip + table re-render. Fields that drive reactive behavior opt in per field via `->live()`.
- **Rollup columns export their values.** Exporters resolved cell values only by column name, so a rollup column named differently from its aggregate attribute (e.g. `items_total` vs `items_sum_line_total`) exported empty cells; exporters now read the computed aggregate attribute.

## [1.0.0] – 2026-06-11

### Added
- **`wire-sortable` package** – drag & drop row sorting as a table plugin (`SortablePlugin`, `SortableTable`).
- **Plugin system** in `wire-core` (`PluginManager`) with string and typed hooks (e.g. `form.saving`) and plugin toolbar widgets.
- **Widget system** with toolbar widgets and workbench previews.
- **Audit subsystem** (`HasAuditable`) and **authorization trait** (`HasAuthorization`).
- **Table exports** with optional exporter drivers.
- **Bundled Heroicons** solid and outline sets (`outline:` prefix) in `DefaultIconSet`; `IconManager` is now resolved via DI.
- **Table summaries & subrows** – new summary types, numeric formatting with prefix/suffix, footer scope toggle, sortable subrows with actions and eager loading (N+1 fix).
- **Row polling** (`poll()`) and stable table identifiers for multi-table pages.
- **Macroable support** and `ActionMacros` cross-package integration.
- **Relation aggregate columns** (rollup attributes such as `items_sum_total`).
- **docs-site** with per-field live previews and six new guides: custom fields, testing, theming, cookbook, troubleshooting, upgrade.

### Changed
- **Design-system consolidation** – canonical color/size vocabulary now lives in `Foundation/Concerns` (`HasColor`, `HasSize`, `HasIcon`); table columns and forms delegate to it, inline SVGs replaced by `<x-wire::icon>`.
- Nine custom-UI table columns migrated from inline `renderCell()` to Blade partials via `HasView::renderView()`.
- Forms UI refreshed.

### Fixed
- Livewire `morph.updating` bug.
- `poll()` no longer accepts invalid polling interval values.
- `ImageColumn::size()` LSP violation that caused a fatal error.
- `ColorPicker::swatches()` `TypeError` when passing a `Closure` (missing import).
- Latent fatal in `HasColor` consumers – modal view components now define `getColor()`.

## [0.1.0] – 2026-04-18

### Added
- **Monorepo structure** with three packages: `wire-core`, `wire-forms`, `wire-table`.
- `wire-core` package with shared traits, actions, modals, notifications, icons, colors.
- `wire-forms` package with 20+ field types, layout components, standalone form support.
- GitHub Actions CI (tests matrix PHP 8.2/8.3/8.4 × Laravel 10/11/12, PHPStan, Pint).
- Monorepo split workflow for per-package releases.

### Breaking Changes

#### Namespace Changes

The following classes have moved to new namespaces. Update your `use` statements:

| Before | After |
|--------|-------|
| `NyonCode\WireTable\Actions\Action` | `NyonCode\WireCore\Actions\Action` |
| `NyonCode\WireTable\Actions\BulkAction` | `NyonCode\WireCore\Actions\BulkAction` |
| `NyonCode\WireTable\Actions\HeaderAction` | `NyonCode\WireCore\Actions\HeaderAction` |
| `NyonCode\WireTable\Actions\ActionGroup` | `NyonCode\WireCore\Actions\ActionGroup` |
| `NyonCode\WireTable\Actions\ActionHalt` | `NyonCode\WireCore\Actions\ActionHalt` |
| `NyonCode\WireTable\Actions\DeleteAction` | `NyonCode\WireCore\Actions\DeleteAction` |
| `NyonCode\WireTable\Actions\DeleteBulkAction` | `NyonCode\WireCore\Actions\DeleteBulkAction` |
| `NyonCode\WireTable\Actions\EditAction` | `NyonCode\WireCore\Actions\EditAction` |
| `NyonCode\WireTable\Actions\ViewAction` | `NyonCode\WireCore\Actions\ViewAction` |
| `NyonCode\WireTable\Actions\ModalStep` | `NyonCode\WireCore\Actions\ModalStep` |
| `NyonCode\WireTable\Actions\ModalFooterAction` | `NyonCode\WireCore\Actions\ModalFooterAction` |
| `NyonCode\WireTable\Notifications\TableNotification` | `NyonCode\WireCore\Notifications\TableNotification` |
| `NyonCode\WireTable\Notifications\TableNotificationManager` | `NyonCode\WireCore\Notifications\TableNotificationManager` |
| `NyonCode\WireTable\Notifications\Contracts\NotificationDriver` | `NyonCode\WireCore\Notifications\Contracts\NotificationDriver` |
| `NyonCode\WireTable\Notifications\Drivers\SessionDriver` | `NyonCode\WireCore\Notifications\Drivers\SessionDriver` |
| `NyonCode\WireTable\Notifications\Drivers\LivewireEventDriver` | `NyonCode\WireCore\Notifications\Drivers\LivewireEventDriver` |
| `NyonCode\WireTable\Notifications\Drivers\FlasherDriver` | `NyonCode\WireCore\Notifications\Drivers\FlasherDriver` |
| `NyonCode\WireTable\Forms\Fields\Field` | `NyonCode\WireForms\Components\Field` |
| `NyonCode\WireTable\Forms\Fields\TextInput` | `NyonCode\WireForms\Components\TextInput` |
| `NyonCode\WireTable\Forms\Fields\Textarea` | `NyonCode\WireForms\Components\Textarea` |
| `NyonCode\WireTable\Forms\Fields\Select` | `NyonCode\WireForms\Components\Select` |
| `NyonCode\WireTable\Forms\Fields\Checkbox` | `NyonCode\WireForms\Components\Checkbox` |
| `NyonCode\WireTable\Forms\Fields\CheckboxList` | `NyonCode\WireForms\Components\CheckboxList` |
| `NyonCode\WireTable\Forms\Fields\Radio` | `NyonCode\WireForms\Components\Radio` |
| `NyonCode\WireTable\Forms\Fields\Toggle` | `NyonCode\WireForms\Components\Toggle` |
| `NyonCode\WireTable\Forms\Fields\DatePicker` | `NyonCode\WireForms\Components\DateTimePicker` (use `->asDate()`) |
| `NyonCode\WireTable\Forms\Fields\DateTimePicker` | `NyonCode\WireForms\Components\DateTimePicker` |
| `NyonCode\WireTable\Forms\Fields\TimePicker` | `NyonCode\WireForms\Components\DateTimePicker` (use `->asTime()`) |
| `NyonCode\WireTable\Forms\Fields\ColorPicker` | `NyonCode\WireForms\Components\ColorPicker` |
| `NyonCode\WireTable\Forms\Fields\FileUpload` | `NyonCode\WireForms\Components\FileUpload` |
| `NyonCode\WireTable\Forms\Fields\RichEditor` | `NyonCode\WireForms\Components\RichEditor` |
| `NyonCode\WireTable\Forms\Fields\Hidden` | `NyonCode\WireForms\Components\Hidden` |
| `NyonCode\WireTable\Forms\Fields\Section` | `NyonCode\WireForms\Components\Layout\Section` |
| `NyonCode\WireTable\Forms\Fields\Fieldset` | `NyonCode\WireForms\Components\Layout\Fieldset` |
| `NyonCode\WireTable\Forms\Fields\Grid` | `NyonCode\WireForms\Components\Layout\Grid` |
| `NyonCode\WireTable\Forms\Fields\Placeholder` | `NyonCode\WireForms\Components\Display\Placeholder` |
| `NyonCode\WireTable\Forms\Fields\Alert` | `NyonCode\WireForms\Components\Display\Alert` |
| `NyonCode\WireTable\Forms\Fields\Html` | `NyonCode\WireForms\Components\Display\Html` |
| `NyonCode\WireTable\Forms\Fields\ViewField` | `NyonCode\WireForms\Components\Display\ViewField` |

#### Composer Changes
- `nyoncode/wire-table` now requires `nyoncode/wire-core` and `nyoncode/wire-forms`.
- `nyoncode/engine-core` dependency removed (absorbed into `wire-core`).

#### Config Changes
- Notification driver config keys in `wire-table.php` now reference `NyonCode\WireCore\Notifications\Drivers\*`.

### Migration Guide

1. Update `composer.json`:
   ```bash
   composer require nyoncode/wire-table:^0.1
   ```
   This will automatically install `wire-core` and `wire-forms`.

2. Find and replace namespaces in your codebase using the table above. Most common replacements:
   ```
   NyonCode\WireTable\Actions\ → NyonCode\WireCore\Actions\
   NyonCode\WireTable\Forms\Fields\ → NyonCode\WireForms\Components\
   NyonCode\WireTable\Notifications\ → NyonCode\WireCore\Notifications\
   ```

3. Layout components moved to sub-namespace:
   ```
   NyonCode\WireForms\Components\Layout\Section
   NyonCode\WireForms\Components\Layout\Grid
   NyonCode\WireForms\Components\Layout\Fieldset
   ```

4. Display components moved to sub-namespace:
   ```
   NyonCode\WireForms\Components\Display\Alert
   NyonCode\WireForms\Components\Display\Html
   NyonCode\WireForms\Components\Display\Placeholder
   NyonCode\WireForms\Components\Display\ViewField
   ```
5. DatePicker/TimePicker unified into `DateTimePicker`:
   ```php
   // Before:
   DatePicker::make('birth_date')
   TimePicker::make('start_time')

   // After:
   DateTimePicker::make('birth_date')->asDate()
   DateTimePicker::make('start_time')->asTime()
   ```

6. Blade render syntax changed:
   ```blade
   {{-- Before --}}
   {!! $this->getTable() !!}

   {{-- After --}}
   {{ $this->table }}
   ```

7. If you customized notification driver config, update class references to `NyonCode\WireCore\Notifications\Drivers\*`.
