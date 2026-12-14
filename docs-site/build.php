<?php

declare(strict_types=1);

use Illuminate\Support\Str;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\MarkdownConverter;
use Symfony\Component\Yaml\Yaml;

require dirname(__DIR__).'/vendor/autoload.php';

$root = dirname(__DIR__);
$siteRoot = __DIR__;
// The deploy job points every per-branch, per-locale build at one shared output
// tree (DOCS_DIST_DIR) so the whole matrix assembles into a single dist/ without
// any cell clobbering another; local builds default to docs-site/dist.
$distRoot = rtrim((string) (getenv('DOCS_DIST_DIR') ?: $siteRoot.'/dist'), '/');

// Canonical matrix of locales x versions. The deploy job feeds ONE copy of this
// file to every branch build via DOCS_VERSIONS_FILE so the switchers can never
// drift between the 1.x and 2.x branches; the values baked into config.json are
// the local-dev fallback.
//
// Each run builds exactly one (version, locale) cell — selected with
// DOCS_BUILD_VERSION / DOCS_BUILD_LOCALE — into its own output root:
//
//   dist/            v1.x, default locale (EN)
//   dist/cs/         v1.x, cs
//   dist/v2/         v2.x, default locale
//   dist/v2/cs/      v2.x, cs
//
// so the deploy job iterates the matrix, assembling every cell into a single
// dist/ tree without any cell clobbering another (see recreate/preserve below).
[$siteVersions, $locales, $siteBaseUrl] = loadSiteConfig($siteRoot);

// - `path`:      output sub-directory ('' = the version/dist root). Also the URL
//                segment the switcher links to.
// - `available`: whether the version has been (or will be) built. Unavailable
//                versions render as a disabled "coming soon" entry.
//
// Resolve which version this run builds.
$activeVersionLabel = (string) (getenv('DOCS_BUILD_VERSION') ?: '');
$activeVersion = null;

foreach ($siteVersions as $version) {
    if ($activeVersionLabel !== '' && $version['label'] === $activeVersionLabel) {
        $activeVersion = $version;
        break;
    }
}

if ($activeVersion === null) {
    foreach ($siteVersions as $version) {
        if (! empty($version['available'])) {
            $activeVersion = $version;
            break;
        }
    }
}

$activeVersion ??= $siteVersions[0];
$activeVersionLabel = $activeVersion['label'];
$outputSubdir = trim((string) ($activeVersion['path'] ?? ''), '/');
$versionDir = $outputSubdir === '' ? $distRoot : $distRoot.'/'.$outputSubdir;

// Resolve which locale this run builds. The default locale owns the version root
// (no URL segment); every other locale lives in its own sub-directory.
$activeLocaleCode = (string) (getenv('DOCS_BUILD_LOCALE') ?: '');
$activeLocale = null;

foreach ($locales as $locale) {
    if ($activeLocaleCode !== '' && (string) ($locale['code'] ?? '') === $activeLocaleCode) {
        $activeLocale = $locale;
        break;
    }
}

if ($activeLocale === null) {
    foreach ($locales as $locale) {
        if (! empty($locale['default'])) {
            $activeLocale = $locale;
            break;
        }
    }
}

$activeLocale ??= $locales[0];
$activeLocaleCode = (string) ($activeLocale['code'] ?? 'en');
$activeLocaleLabel = (string) ($activeLocale['label'] ?? $activeLocaleCode);
$localeSubdir = trim((string) ($activeLocale['path'] ?? ''), '/');
$localeIsDefault = $localeSubdir === '';
$defaultLocaleCode = (string) ($locales[0]['code'] ?? 'en');
foreach ($locales as $locale) {
    if (! empty($locale['default'])) {
        $defaultLocaleCode = (string) ($locale['code'] ?? $defaultLocaleCode);
        break;
    }
}

// The write root for this run: version dir, then locale sub-dir for non-default
// locales. Every output path below is resolved against $versionRoot, so pointing
// it at the locale root is all that is needed to relocate a whole language.
$versionRoot = $localeIsDefault ? $versionDir : $versionDir.'/'.$localeSubdir;

// Non-default locales own a docs/<code>/ overlay tree and a <version>/<path>/
// output sub-directory; collect both so the manifest can skip overlay sources
// and the recreate step can preserve sibling-locale output.
$localeSubdirs = [];
$overlayLocaleCodes = [];
foreach ($locales as $locale) {
    $path = trim((string) ($locale['path'] ?? ''), '/');
    if ($path !== '') {
        $localeSubdirs[] = $path;
        $overlayLocaleCodes[] = (string) ($locale['code'] ?? '');
    }
}

// Runtime locale state shared by every page: the client remembers the visitor's
// choice (see templates) and, on the version-root landing only, redirects to it.
$localePaths = [];
foreach ($locales as $locale) {
    $localePaths[(string) ($locale['code'] ?? '')] = trim((string) ($locale['path'] ?? ''), '/');
}
$localeState = (string) json_encode([
    'storageKey' => 'wire-docs-locale',
    'maxAgeDays' => 90,
    'current' => $activeLocaleCode,
    'default' => $defaultLocaleCode,
    'paths' => $localePaths,
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

// UI-chrome translator: maps an English source string to the active locale, or
// returns it unchanged (default locale, or no translation yet). See lang.php.
$localeStrings = (array) ((require $siteRoot.'/lang.php')[$activeLocaleCode] ?? []);
$t = static fn (string $string): string => $localeStrings[$string] ?? $string;

// Absolute URL of a built page in any locale of the version being built. Search
// engines and social cards need the published address, which the relative links
// the site navigates by cannot express. Empty base URL (an unconfigured local
// build) means the templates simply omit those tags.
$absoluteUrl = static function (string $pageOutput, string $localePath) use ($siteBaseUrl, $outputSubdir): string {
    if ($siteBaseUrl === '') {
        return '';
    }

    $pagePath = preg_replace('#(^|/)index\.html$#', '$1', trim($pageOutput, '/')) ?? '';
    $segments = array_values(array_filter(
        [$outputSubdir, $localePath, trim($pagePath, '/')],
        static fn (string $segment): bool => $segment !== '',
    ));

    return $siteBaseUrl.'/'.($segments === [] ? '' : implode('/', $segments).'/');
};

// hreflang set for one page: the same page in every locale, plus x-default
// pointing at the locale that owns the version root.
$alternatesFor = static function (string $pageOutput) use ($locales, $localePaths, $defaultLocaleCode, $absoluteUrl): array {
    if (count($locales) < 2) {
        return [];
    }

    $alternates = [];

    foreach ($locales as $locale) {
        $code = (string) ($locale['code'] ?? '');
        $href = $absoluteUrl($pageOutput, $localePaths[$code] ?? '');

        if ($code === '' || $href === '') {
            continue;
        }

        $alternates[] = ['hreflang' => $code, 'href' => $href];
    }

    if ($alternates !== []) {
        $alternates[] = ['hreflang' => 'x-default', 'href' => $absoluteUrl($pageOutput, $localePaths[$defaultLocaleCode] ?? '')];
    }

    return $alternates;
};

$pages = pageManifest($root, $overlayLocaleCodes, $localeIsDefault ? '' : $activeLocaleCode);
$pageMap = [];

foreach ($pages as $page) {
    $pageMap[$page['source']] = $page;
}

// Recreate only the (version, locale) cell this run owns, preserving every
// sibling cell so the deploy job can assemble the matrix incrementally:
//   - a non-default locale is a leaf directory -> wiped clean, no siblings inside;
//   - the default locale owns the version root -> keep the locale sub-dirs;
//   - the default version root is also the dist root -> keep sibling versions too.
$preserveSubdirs = [];
if ($localeIsDefault) {
    $preserveSubdirs = $localeSubdirs;
    if ($outputSubdir === '') {
        foreach ($siteVersions as $version) {
            $path = trim((string) ($version['path'] ?? ''), '/');
            if ($path !== '' && $path !== $outputSubdir) {
                $preserveSubdirs[] = $path;
            }
        }
    }
}

ensureDirectory($distRoot);
recreateDirectoryPreserving($versionRoot, $preserveSubdirs);

copyDirectory($siteRoot.'/assets', $versionRoot.'/assets');

$environment = new Environment([
    'renderer' => [
        'soft_break' => "\n",
    ],
]);
$environment->addExtension(new CommonMarkCoreExtension);
$environment->addExtension(new GithubFlavoredMarkdownExtension);
$converter = new MarkdownConverter($environment);

// Metadata for each captured runtime preview image.
$previewMeta = [
    'auth-login' => ['title' => 'Signing In', 'caption' => 'The sign-in screen with everything switched on: a password, a passkey, and a one-time code — each drawn from the switch that registers its routes.'],
    'auth-register' => ['title' => 'Creating An Account', 'caption' => 'Routed only where Features::registration() is on — the fields are AuthForms::register(), so a company name is a closure rather than a published view.'],
    'auth-two-factor' => ['title' => 'The Two-Factor Challenge', 'caption' => 'Between a correct password and the panel. Six boxes over one hidden field, so the code still posts with JavaScript off — and a toggle to a recovery code.'],
    'auth-verify-email' => ['title' => 'Confirming An Address', 'caption' => 'The signed-out-looking screen with a signed-in user behind it. The way out is on it, because a screen you cannot leave is a trap.'],
    'auth-code-challenge' => ['title' => 'A Mailed Code', 'caption' => 'One screen for three flows — signing in without a password, a mailed second factor, confirming an address. The boxes advance themselves and post one value.'],
    'auth-reset-code' => ['title' => 'A New Password From A Code', 'caption' => 'No token field: the mail carries a code whose row carries the broker\'s token, and the reset itself is still Fortify\'s.'],
    'auth-passkeys' => ['title' => 'Passkeys', 'caption' => 'The profile card, with a key registered through a real WebAuthn ceremony. Adding one opens the platform\'s own dialog; removing goes through the package\'s own action.'],
    'forms-overview' => ['title' => 'Form Layout', 'caption' => 'Sections, grid layout, toggle, textarea, and action footer.'],
    'forms-repeater' => ['title' => 'Repeater', 'caption' => 'Nested rows with add, remove, and reorder controls.'],
    'forms-builder' => ['title' => 'Builder', 'caption' => 'Mixed blocks in one list, with the add picker open — each item carries its own block type and is edited with that block\'s schema.'],
    'table-overview' => ['title' => 'Table Surface', 'caption' => 'Search, filters, actions, and full row rendering.'],
    'table-actions-quiet' => ['title' => 'Quiet Row Actions', 'caption' => 'Neutral at rest, colour on hover/focus; a solid Approve stays prominent and Delete stays legibly red.'],
    'table-selection' => ['title' => 'Selection State', 'caption' => 'Bulk-selected rows with the active selection toolbar.'],
    'table-subrows' => ['title' => 'Sub-rows', 'caption' => 'Expanded invoice line items with sortable headers, row actions, and a per-invoice subtotal.'],
    'table-image-gallery' => ['title' => 'Image Gallery', 'caption' => 'A single image, an array state rendered as a gallery, and a stacked one capped with a “+N” chip.'],
    'table-summary' => ['title' => 'Summary Footer', 'caption' => 'Per-row rollup totals, a sum + average footer, and the page/all scope toggle.'],
    'table-subrows-limit' => ['title' => 'Show More', 'caption' => 'Limited child rows with the per-parent “show more” affordance.'],
    'table-subrows-filter' => ['title' => 'Sub-row Filters', 'caption' => 'A per-child interactive filter bar above the sub-row table.'],
    'sortable-overview' => ['title' => 'Sortable Table', 'caption' => 'Full reorderable table rendered through the sortable runtime.'],
    'sortable-detail' => ['title' => 'Reorder Detail', 'caption' => 'Closer view of row ordering and drag handles.'],
    'core-overview' => ['title' => 'Core Actions', 'caption' => 'Stats, actions, and shared runtime components.'],
    'palette' => ['title' => 'Full Color Palette', 'caption' => 'Every Tailwind hue rendered through the canonical HasColor resolvers across solid, soft, badge, button, and text surfaces.'],
    'core-modal' => ['title' => 'Modal Surface', 'caption' => 'Real modal rendering from the shared core component set.'],
    'core-toasts' => ['title' => 'Toast Notifications', 'caption' => 'Countdown bar with hover-to-pause, action buttons, a collapsible stack, and a max-visible “+N more” cap.'],
    'widgets-overview' => ['title' => 'Widget Dashboard', 'caption' => 'A stats overview with sparklines and a Chart.js chart widget composed in a grid.'],
    'widgets-chart' => ['title' => 'Chart Widget', 'caption' => 'A single chart widget with heading, description, and a live quarter filter.'],
    'widgets-bar-chart' => ['title' => 'Bar Chart Widget', 'caption' => 'Pure-CSS bars: vertical finance, vertical system metrics with grid lines, and horizontal progress.'],
    'infolists-overview' => ['title' => 'Infolist Overview', 'caption' => 'Read-only record display with sections, a column grid, and formatted text/icon/badge entries.'],
    'infolists-entries' => ['title' => 'Infolist Entries', 'caption' => 'Every built-in entry — text, badge, list, boolean icon, color, key-value, and repeatable — bound to one record.'],
];

// Field variant shots. A field page's first screenshot (field-<slug>.png) is its
// hero; these are placed inline, under the section they show, through
// `<!-- preview: slug -->` in the page's markdown (see placeInlinePreviews()).
$previewMeta += [
    'landing-dashboard' => ['title' => 'The Admin Dashboard', 'caption' => 'The admin shell: the sidebar with its groups, the top bar, and a dashboard of stats and charts.'],
    'landing-dashboard-dark' => ['title' => 'Dark Mode', 'caption' => 'The same dashboard with the theme switched to dark.'],
    'landing-invoices' => ['title' => 'A Resource List', 'caption' => 'The invoices resource: list tabs, search, filters, a status badge and row actions.'],
    'landing-invoice-form' => ['title' => 'The Create Page', 'caption' => 'A resource form in sections, with the save and cancel actions in the footer.'],
    'landing-invoice-view' => ['title' => 'The View Page', 'caption' => 'The record read-only, with a History tab, a header action, and its line items as an embedded relation manager.'],
    'landing-users' => ['title' => 'The Users Screen', 'caption' => 'Users with an avatar and their roles as badges; the row actions follow what the signed-in user may do to each.'],
    'landing-profile' => ['title' => 'The Profile Page', 'caption' => 'The signed-in user’s own account: the profile card with a photo, name and e-mail, and the password card under it.'],
    'landing-audit' => ['title' => 'An Audit Entry', 'caption' => 'One entry: what happened, who did it and when, and the old and new value of every changed field.'],
    'landing-notifications' => ['title' => 'Notifications', 'caption' => 'All, unread and read tabs, each entry coloured by its type and one carrying an action; the bell in the top bar counts the unread.'],
    'landing-settings' => ['title' => 'The Settings Screen', 'caption' => 'Each settings group is a tab with its icon, and its description sits above its fields.'],
    'landing-media' => ['title' => 'The Media Library', 'caption' => 'The folder tree beside the files, with search, a type filter, sorting and upload.'],
    'landing-tenants' => ['title' => 'Members Of A Company', 'caption' => 'The members of the current company with their roles; a member is promoted or removed from the row, and invited from the header.'],
    'landing-inline-edit' => ['title' => 'Inactive Rows', 'caption' => 'Cancelled records stay listed, muted, with their inline cells locked.'],
    'landing-gestures' => ['title' => 'Selection And The Row Menu', 'caption' => 'A range selected from the keyboard, the active-row marker, and the row context menu open.'],
    'field-checkbox-list-responsive' => ['title' => 'Columns Per Breakpoint', 'caption' => 'One column on a phone, two from md, four from xl.'],
    'field-checkbox-list-permissions' => ['title' => 'Search, Bulk Toggle And Groups', 'caption' => 'A search box, select all / deselect all, and the options grouped under their headings.'],
    'field-checkbox-list-choices' => ['title' => 'Segmented And Buttons', 'caption' => 'The same two looks as Radio, with several options active at once.'],
    'field-tiptap-default' => ['title' => 'A Default Document', 'caption' => 'The editor opens on the default markup while the field is empty.'],
    'field-tiptap-tables' => ['title' => 'Tables And Images', 'caption' => 'With ->withTables() and ->withImages(): two more buttons at the end of the toolbar.'],
    'field-file-upload-document' => ['title' => 'Documents', 'caption' => 'A file field that is not an image field: a drop zone for contracts, exports and archives.'],
    'forms-repeater-controls' => ['title' => 'Row Controls', 'caption' => 'Named rows with drag, move, duplicate and delete; only the last row is open.'],
    'forms-repeater-table' => ['title' => 'Table Layout', 'caption' => 'Short uniform rows laid out as a table instead of a card per item.'],
    'forms-grid-spans' => ['title' => 'Column Spans', 'caption' => 'Children spanning one, two, three and four columns of the grid.'],
    'forms-tabs' => ['title' => 'Tabs', 'caption' => 'Tabs over one form, the first one carrying an icon.'],
    'forms-wizard' => ['title' => 'Wizard', 'caption' => 'Numbered steps with a label and a description each, and Next to move on.'],
    'table-column-surfaces' => ['title' => 'Display Columns', 'caption' => 'ColorColumn, RatingColumn with a half star, TagsColumn capped with “+N”, and CheckboxColumn in one table.'],
    'table-select-cells' => ['title' => 'Select Cells', 'caption' => 'Editable select cells: a status list, a native control, the owner, and a multi-value labels column.'],
    'table-split-columns' => ['title' => 'Split Columns', 'caption' => 'Two values in one cell: the name above, the e-mail under it.'],
    'table-editable-fill' => ['title' => 'Inline Editing', 'caption' => 'Text, select and toggle cells edited in place, saved per cell.'],
    'table-column-layout' => ['title' => 'Widths And Pinning', 'caption' => 'Columns the user can resize, with long text cut at the column edge.'],
    'table-column-filters' => ['title' => 'Filters In A Row', 'caption' => 'A filter under every column header: an operator, then the value.'],
    'table-column-filters-popover' => ['title' => 'Filters In A Popover', 'caption' => 'The funnel in the header opens the column’s filter.', 'note' => true],
    'table-column-filters-row-operators' => ['title' => 'Operators On A Column', 'caption' => 'Each column offers the operators that fit its type.'],
    'table-trashed-filter' => ['title' => 'The Trashed Filter', 'caption' => 'The filter button in the toolbar holds the with / only / without trashed choice.'],
    'table-paginated' => ['title' => 'Pagination', 'caption' => 'The per-page select, the record count and the page links under the table.'],
    'table-empty-state' => ['title' => 'The Empty State', 'caption' => 'An icon, a heading, a line of help and two actions where the rows would be.'],
    'table-header-actions-many' => ['title' => 'Header Actions', 'caption' => 'Several header actions beside the search, each with its own colour and icon.'],
    'table-actions-group' => ['title' => 'Action Groups', 'caption' => 'The row actions folded into one menu.', 'note' => true],
    'table-list' => ['title' => 'A List Instead Of A Table', 'caption' => 'Every record as an entry: its fields stacked, its actions in the corner.'],
    'widgets-progress-list' => ['title' => 'Progress And List Widgets', 'caption' => 'Targets with their fills, a feed of recent records, and an empty state.'],
    'widgets-editable' => ['title' => 'Arranging A Dashboard', 'caption' => 'Edit mode: each widget gets move, resize and remove controls, and the tray lists what is left to add.', 'note' => true],
    'infolists-order' => ['title' => 'An Infolist In Flex', 'caption' => 'A record page built from an infolist: sections side by side, entries with icons, badges and actions.'],
    'sortable-columns' => ['title' => 'Reordering Columns', 'caption' => 'Columns the user drags into their own order, saved per user.'],
    'sortable-everything' => ['title' => 'Rows And Columns Together', 'caption' => 'Reordering with everything else switched on: search, live polling and pagination on the same table.'],
    'table-modal-form' => ['title' => 'A Form In A Modal', 'caption' => 'A header action opens its form in a modal over the table: fields, a toggle, Cancel and Confirm.'],
    'table-modal-wizard' => ['title' => 'A Wizard In A Modal', 'caption' => 'The same action split into numbered steps, with Next moving on.'],
    'table-modal-nested' => ['title' => 'A Modal On Top Of A Modal', 'caption' => 'A second modal opened from the first one’s footer; the first waits underneath.', 'note' => true],
    'task-board' => ['title' => 'A Board', 'caption' => 'Lanes by status with a count each, and cards that are dragged between them.'],
    'tree-basic' => ['title' => 'A Tree', 'caption' => 'A three-level site menu: drag handles, open nodes with their children indented under them, and each node’s URL beside its title.'],
    'tree-collapsed' => ['title' => 'A Tree Opened To One Level', 'caption' => 'The roots open; a node a level down stays closed and shows how many children it holds.'],
    'tree-readonly' => ['title' => 'A Tree Nobody May Rearrange', 'caption' => 'The same menu without drag handles: it is read, not moved.'],
    'tree-dragging' => ['title' => 'A Node Mid-Drag', 'caption' => 'Blog dragged under Contact and to the right: the placeholder shows the level the drop would take.', 'note' => true],
    'tree-refused' => ['title' => 'A Move The Server Refuses', 'caption' => 'Products moved into Home would make a fourth level; nothing moves and the status line under the tree says why.', 'note' => true],
    'resource-manage' => ['title' => 'A Resource On One Page', 'caption' => 'The list, with create and edit opening in modals instead of pages of their own.'],
    'panels-editable' => ['title' => 'An Editable Record Panel', 'caption' => 'Entries that save the moment they change: a text input, a select and a toggle, with no Save button.'],
    'resource-relation-manager' => ['title' => 'A Relation Manager', 'caption' => 'The invoice’s line items, listed under its edit form as a table of their own.'],
    'workspace' => ['title' => 'The Workspace Menu', 'caption' => 'Declared groups with their own heading, icon and order, badges on the entries, and the active one highlighted.'],
    'zones' => ['title' => 'One Menu In Two Zones', 'caption' => 'The same navigation resolved in two zones, as registered and with linkedOnly: what a zone cannot reach is greyed out or gone.'],
    'cluster-setup' => ['title' => 'A Cluster', 'caption' => 'The cluster’s members in a sub-navigation beside the page.'],
    'menu-bar' => ['title' => 'The Menu As A Bar', 'caption' => 'The same groups as a bar under the top bar, each opening its entries.'],
    'table-row-color' => ['title' => 'Row Colours', 'caption' => 'Each row tinted by its record’s state, and overdue rows set in bold.'],
    'table-collapsible-groups' => ['title' => 'Collapsible Groups', 'caption' => 'Rows grouped by customer under headers that fold.'],
    'table-subrows-fixed' => ['title' => 'Only Some Rows Have Children', 'caption' => 'An invoice with lines shows them under its row; an invoice without any shows nothing extra.'],
    'table-filter-select' => ['title' => 'Select Filter', 'caption' => 'The filters panel opened, with the status select.', 'note' => true],
    'table-filter-text' => ['title' => 'Text Filter', 'caption' => 'The filters panel opened, with the customer text filter.', 'note' => true],
    'table-filter-date' => ['title' => 'Date Filter Presets', 'caption' => 'The filters panel and the date picker opened, the presets on the left.', 'note' => true],
    'table-undoable-delete' => ['title' => 'Undoable Delete', 'caption' => 'Right after deleting two rows: the toast offers Undo while it counts down.', 'note' => true],
    'table-selection-range' => ['title' => 'A Range Selection', 'caption' => 'A row clicked, then Shift+↓ four times: the range is selected and the bulk actions appear.', 'note' => true],
    'core-tour-step' => ['title' => 'A Tour Step', 'caption' => 'The first step of a running tour, pointing at the Overview entry in the sidebar.', 'note' => true],
    'core-tour-welcome' => ['title' => 'The Welcome Dialog', 'caption' => 'Shown once on the first visit, before the tour starts.', 'note' => true],
    'widgets-dashboard-page' => ['title' => 'Rearranging The Dashboard', 'caption' => 'After Customise: each widget can be moved, resized or removed, then the layout saved.', 'note' => true],
    'core-toasts-only' => ['title' => 'Toasts', 'caption' => 'A few toasts fired at once: titled ones with an action, a stack, and the queue past its limit.', 'note' => true],
    'table-filters-above' => ['title' => 'The Query Builder', 'caption' => 'Field filters on top, then the condition builder with Add condition and Add group, applied with one button.', 'note' => true],
    'global-search' => ['title' => 'The Search Palette', 'caption' => 'Opened with ⌘K: results grouped by resource, each with its details under the title.', 'note' => true],
    'layout-tags' => ['title' => 'Standalone Tags', 'caption' => 'A callout, a section with a grid, flex panels, a fieldset and an empty state — the Blade tags on their own.'],
    'field-tiptap-mentions' => ['title' => 'Mentions', 'caption' => 'Typing # opens the suggestion list, grouped by model and searched as you type.', 'note' => true],
    'auth-verify-email-code' => ['title' => 'Confirming An Address By Code', 'caption' => 'Six boxes for the code that was mailed, with a way to send it again.'],
    'profile-browser-sessions' => ['title' => 'Browser Sessions', 'caption' => 'Every device this account is signed in on, this one marked, and one button that signs out the rest.', 'note' => true],
    'table-display-columns' => ['title' => 'Display Columns', 'caption' => 'A stacked customer over the invoice number with a generated avatar, an icon per state, a line count, a polled payment state and a button per row.'],
    'table-ternary-range-filters' => ['title' => 'Yes/No And Range Filters', 'caption' => 'The filter panel with a ternary Published filter and a From–To score range.', 'note' => true],
    'field-time-picker' => ['title' => 'Time Picker', 'caption' => 'Shown open: the clock dial, hours first.', 'note' => true],
    'field-date-range-picker' => ['title' => 'Date Range Picker', 'caption' => 'Shown open: preset periods beside two months, the chosen range filled in.', 'note' => true],
    'field-signature-pad' => ['title' => 'Signature Pad', 'caption' => 'Shown signed, with the pad’s clear button.', 'note' => true],
    'field-morph-to-select' => ['title' => 'Morph-To Select', 'caption' => 'Shown filled: the type chosen first, then a record of that type.', 'note' => true],
    'field-radio' => ['title' => 'Card Variant', 'caption' => 'Cards with an icon and a description; the selected card carries the accent ring.'],
    'field-radio-segmented' => ['title' => 'Segmented Variant', 'caption' => 'A compact segmented control — a pill highlight slides over a shared track.'],
    'field-radio-buttons' => ['title' => 'Buttons Variant', 'caption' => 'Separate buttons; the selected one is filled with the accent color.'],
    'field-radio-color' => ['title' => 'Any Accent Color', 'caption' => 'Every variant tints the selected option with ->color() — here a row of danger-colored cards.'],
    'field-radio-sizes' => ['title' => 'Sizes', 'caption' => 'The segmented and buttons variants scale with ->sm() / ->md() / ->lg().'],
];

$renderedPages = [];
$searchIndex = [];

/*
 * The share card every page falls back to.
 *
 * A page with no runtime screenshot used to emit no `og:image` at all, which
 * drops the tweet, the Slack unfurl and the Discord embed to a bare title —
 * the one place where the docs look unfinished to someone who has not opened
 * them yet. The brand card is the honest answer there: it names the project
 * rather than showing a screenshot that belongs to a different page.
 *
 * Empty when the build has no base URL, like every other absolute tag, so a
 * local build never points at a site it is not.
 */
$brandCardUrl = $siteBaseUrl !== ''
    ? $absoluteUrl('index.html', $localeSubdir).'assets/brand/github/social-preview.png'
    : '';

foreach ($pages as $page) {
    $content = renderMarkdownPage(
        markdown: $page['markdown'],
        converter: $converter,
        currentPage: $page,
        pageMap: $pageMap,
        repoRoot: $root,
    );

    $currentFile = $versionRoot.'/'.$page['output'];
    $renderedPages[] = array_merge($page, $content);

    // Screenshots sit next to the text that explains them: a page places each
    // one inline with `<!-- preview: slug -->`, under the code that draws it.
    [$content['contentHtml'], $placedPreviews] = placeInlinePreviews(
        $content['contentHtml'],
        $page['sourceRelative'],
        $currentFile,
        $versionRoot,
        $previewMeta,
        $t,
    );

    // A shared link previews with the page's first screenshot.
    $ogPreview = $placedPreviews !== [] ? 'assets/previews/'.$placedPreviews[0].'.png' : null;

    $html = renderTemplate($siteRoot.'/templates/page.php', [
        'siteTitle' => 'WireStack Docs',
        't' => $t,
        'page' => array_merge($page, $content),
        'navSections' => buildNavSections($pages, $page['source'], $versionRoot),
        'versionMenu' => buildVersionMenu($siteVersions, $page['output'], $outputSubdir, $localeSubdir, $activeVersionLabel),
        'localeMenu' => buildLocaleMenu($locales, $page['output'], $localeSubdir, $activeLocaleCode),
        'htmlLang' => $activeLocaleCode,
        'localeState' => $localeState,
        'isVersionHome' => false,
        'canonicalUrl' => $absoluteUrl($page['output'], $localeSubdir),
        'alternateUrls' => $alternatesFor($page['output']),
        'ogTitle' => $content['title'].' | '.'WireStack Docs',
        'ogDescription' => $content['excerpt'],
        'ogImage' => $ogPreview !== null && $siteBaseUrl !== ''
            ? $absoluteUrl('index.html', $localeSubdir).$ogPreview
            : $brandCardUrl,
        'searchIndexUrl' => relativeAssetPath($currentFile, $versionRoot.'/search-index.json'),
        'cssUrl' => relativeAssetPath($currentFile, $versionRoot.'/assets/site.css'),
        'jsUrl' => relativeAssetPath($currentFile, $versionRoot.'/assets/site.js'),
        'homeUrl' => relativePageUrl($currentFile, $versionRoot.'/index.html'),
    ]);

    ensureDirectory(dirname($currentFile));
    file_put_contents($currentFile, $html);

    $searchIndex[] = [
        'title' => $content['title'],
        'section' => $t($page['section']),
        'url' => relativePageUrl($versionRoot.'/index.html', $currentFile),
        'excerpt' => $content['excerpt'],
        // Headings carry their anchor so a match inside a page can link straight
        // at the section instead of dropping the reader at the top of it.
        'headings' => array_values(array_map(
            static fn (array $heading): array => [$heading['id'], $heading['text']],
            $content['headings'],
        )),
        'text' => $content['plainText'],
    ];
}

// A docs path, as a link from the home page of the version and locale being built.
$homeLink = static fn (string $path): string => relativePageUrl($versionRoot.'/index.html', $versionRoot.'/'.$path.'/index.html');

$homeHtml = renderTemplate($siteRoot.'/templates/home.php', [
    'siteTitle' => 'WireStack',
    'docLink' => $homeLink,
    'repoUrl' => 'https://github.com/ONyklicek/WireStack',
    't' => $t,
    'navSections' => buildNavSections($pages, null, $versionRoot),
    'versionMenu' => buildVersionMenu($siteVersions, 'index.html', $outputSubdir, $localeSubdir, $activeVersionLabel),
    'localeMenu' => buildLocaleMenu($locales, 'index.html', $localeSubdir, $activeLocaleCode),
    'htmlLang' => $activeLocaleCode,
    'localeState' => $localeState,
    'isVersionHome' => true,
    'canonicalUrl' => $absoluteUrl('index.html', $localeSubdir),
    'alternateUrls' => $alternatesFor('index.html'),
    'ogTitle' => 'WireStack — '.$t('Tables, forms and admin panels for Laravel & Livewire'),
    'ogDescription' => $t('WireStack is an open-source admin layer for Laravel and Livewire: fluent tables, forms, resources and ready-made admin areas you adopt one package at a time.'),
    'ogImage' => $brandCardUrl,
    'searchIndexUrl' => 'search-index.json',
    'cssUrl' => 'assets/site.css',
    'jsUrl' => 'assets/site.js',
    'cards' => [
        [
            'title' => 'Wire Forms',
            'href' => relativePageUrl($versionRoot.'/index.html', $versionRoot.'/forms/overview/index.html'),
            'copy' => 'Standalone forms, layouts, validation, and nested repeaters.',
            'image' => 'assets/previews/forms-overview.png',
        ],
        [
            'title' => 'Wire Table',
            'href' => relativePageUrl($versionRoot.'/index.html', $versionRoot.'/table/overview/index.html'),
            'copy' => 'Searchable tables, actions, filters, exports, notifications, and responsive states.',
            'image' => 'assets/previews/table-overview.png',
        ],
        [
            'title' => 'Wire Sortable',
            'href' => relativePageUrl($versionRoot.'/index.html', $versionRoot.'/sortable/overview/index.html'),
            'copy' => 'Row and column reordering built on top of the table runtime.',
            'image' => 'assets/previews/sortable-overview.png',
        ],
        [
            'title' => 'Wire Core',
            'href' => relativePageUrl($versionRoot.'/index.html', $versionRoot.'/core/foundation/index.html'),
            'copy' => 'Actions, widgets, modals, notifications, plugins, and shared foundations.',
            'image' => 'assets/previews/core-overview.png',
        ],
        [
            'title' => 'Wire Panels',
            'href' => relativePageUrl($versionRoot.'/index.html', $versionRoot.'/panels/overview/index.html'),
            'copy' => 'One entity declared once — its pages, its place in the menu, and its URLs.',
            'image' => 'assets/previews/infolists-overview.png',
        ],
        [
            'title' => 'Wire Admin',
            'href' => relativePageUrl($versionRoot.'/index.html', $versionRoot.'/admin/overview/index.html'),
            'copy' => 'The optional shell: a layout and a sidebar over everything registered.',
            'image' => 'assets/previews/core-preview.png',
        ],
    ],
    'galleryCards' => [
        [
            'title' => 'Table Selection',
            'href' => $homeLink('table/selection'),
            'copy' => 'Bulk-selected rows with the selection toolbar ready for a bulk action.',
            'image' => 'assets/previews/table-selection.png',
        ],
        [
            'title' => 'Sub-rows',
            'href' => $homeLink('table/sub-rows'),
            'copy' => 'Expanded invoice line items with sortable headers, row actions, and a per-invoice subtotal.',
            'image' => 'assets/previews/table-subrows.png',
        ],
        [
            'title' => 'Summary Footer',
            'href' => $homeLink('table/summaries'),
            'copy' => 'Per-row rollup totals, a sum + average footer, and the page/all scope toggle.',
            'image' => 'assets/previews/table-summary.png',
        ],
        [
            'title' => 'Forms Repeater',
            'href' => $homeLink('forms/fields/repeater'),
            'copy' => 'Focused nested repeater with item actions.',
            'image' => 'assets/previews/forms-repeater.png',
        ],
        [
            'title' => 'Widget Dashboard',
            'href' => $homeLink('core/widgets'),
            'copy' => 'A stats overview with sparklines and a Chart.js chart widget composed in a grid.',
            'image' => 'assets/previews/widgets-overview.png',
        ],
        [
            'title' => 'Toast Notifications',
            'href' => $homeLink('core/notifications'),
            'copy' => 'Countdown bar with hover-to-pause, action buttons, a collapsible stack, and a max-visible “+N more” cap.',
            'image' => 'assets/previews/core-toasts.png',
        ],
    ],
]);

file_put_contents($versionRoot.'/index.html', $homeHtml);
// Every page fetches this, so it ships compact — pretty-printing an index no
// human reads cost a fifth of its weight on every phone that opened the docs.
file_put_contents(
    $versionRoot.'/search-index.json',
    json_encode($searchIndex, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
);

// The not-found page is served for any unknown path at any depth, so it links
// by absolute path rather than relatively to a directory it will never sit in.
file_put_contents($versionRoot.'/404.html', renderTemplate($siteRoot.'/templates/not-found.php', [
    't' => $t,
    'htmlLang' => $activeLocaleCode,
    'assetPrefix' => rtrim('/'.implode('/', array_values(array_filter([$outputSubdir, $localeSubdir]))), '/').'/',
]));

// One sitemap per (version, locale) cell: a build only ever knows the cell it
// owns, and the deploy assembles the cells into one tree. robots.txt — written
// once, by the cell that owns the site root — points at all of them, which it
// can do from the canonical matrix even for cells this run never builds.
if ($siteBaseUrl !== '') {
    $sitemapEntries = [['output' => 'index.html']];
    foreach ($pages as $page) {
        $sitemapEntries[] = ['output' => $page['output']];
    }

    $urls = '';
    foreach ($sitemapEntries as $entry) {
        $loc = $absoluteUrl($entry['output'], $localeSubdir);
        $urls .= "    <url>\n        <loc>".htmlspecialchars($loc, ENT_XML1)."</loc>\n";
        foreach ($alternatesFor($entry['output']) as $alternate) {
            $urls .= '        <xhtml:link rel="alternate" hreflang="'.htmlspecialchars((string) $alternate['hreflang'], ENT_XML1).'"'
                .' href="'.htmlspecialchars((string) $alternate['href'], ENT_XML1)."\"/>\n";
        }
        $urls .= "    </url>\n";
    }

    file_put_contents($versionRoot.'/sitemap.xml', <<<XML
        <?xml version="1.0" encoding="UTF-8"?>
        <urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">
        {$urls}</urlset>

        XML);

    if ($outputSubdir === '' && $localeIsDefault) {
        $sitemaps = '';
        foreach ($siteVersions as $version) {
            if (empty($version['available'])) {
                continue;
            }

            foreach ($localePaths as $localePath) {
                $prefix = implode('/', array_values(array_filter([trim((string) ($version['path'] ?? ''), '/'), $localePath])));
                $sitemaps .= 'Sitemap: '.$siteBaseUrl.'/'.($prefix === '' ? '' : $prefix.'/')."sitemap.xml\n";
            }
        }

        file_put_contents($distRoot.'/robots.txt', "User-agent: *\nAllow: /\n\n".$sitemaps);
    }
}

echo "Built docs site ({$activeVersionLabel} · {$activeLocaleLabel}) in {$versionRoot}\n";

/**
 * Load the canonical locale x version matrix. DOCS_VERSIONS_FILE (set by the
 * deploy job) wins so every branch build shares one source of truth; otherwise
 * docs-site/config.json is used. Both fall back to sane defaults if unreadable.
 *
 * The base URL is part of the same contract: canonical links, hreflang
 * alternates, social cards and the sitemap all need the address the site is
 * actually published at, which no relative path can express.
 *
 * @return array{0:array<int, array<string, mixed>>, 1:array<int, array<string, mixed>>, 2:string}
 */
function loadSiteConfig(string $siteRoot): array
{
    $defaults = [
        'versions' => [
            ['label' => 'v1.x', 'badge' => 'Latest', 'path' => '', 'branch' => '1.x', 'available' => true],
            ['label' => 'v2.x', 'badge' => 'Soon', 'path' => 'v2', 'branch' => '2.x', 'available' => false],
        ],
        'locales' => [
            ['code' => 'en', 'label' => 'English', 'path' => '', 'default' => true],
        ],
    ];

    $configPath = (string) (getenv('DOCS_VERSIONS_FILE') ?: $siteRoot.'/config.json');
    $config = [];

    if (is_file($configPath)) {
        $decoded = json_decode((string) file_get_contents($configPath), true);
        if (is_array($decoded)) {
            $config = $decoded;
        }
    }

    $versions = (isset($config['versions']) && is_array($config['versions']) && $config['versions'] !== [])
        ? array_values($config['versions'])
        : $defaults['versions'];
    $locales = (isset($config['locales']) && is_array($config['locales']) && $config['locales'] !== [])
        ? array_values($config['locales'])
        : $defaults['locales'];

    $baseUrl = rtrim((string) (getenv('DOCS_BASE_URL') ?: ($config['baseUrl'] ?? '')), '/');

    return [$versions, $locales, $baseUrl];
}

/**
 * Build the page manifest for one locale. Pages are always enumerated from the
 * canonical (default-locale) docs/ tree, so identity — source key, output path,
 * navigation — is locale-independent; only the markdown body is swapped for a
 * translation when docs/<locale>/<same-path> exists. Missing translations fall
 * back to the canonical body and are flagged `translated => false`.
 *
 * @param  array<int, string>  $overlayLocaleCodes  Codes whose docs/<code>/ trees are translation overlays (excluded from enumeration).
 * @param  string  $localeCode  Locale being built ('' = default/canonical).
 * @return array<int, array<string, mixed>>
 */
function pageManifest(string $root, array $overlayLocaleCodes, string $localeCode): array
{
    $pages = [];
    $isDefault = $localeCode === '';

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root.'/docs', FilesystemIterator::SKIP_DOTS)
    );

    /** @var SplFileInfo $file */
    foreach ($iterator as $file) {
        if (! $file->isFile() || strtolower($file->getExtension()) !== 'md') {
            continue;
        }

        $source = $file->getRealPath();
        if (! is_string($source)) {
            continue;
        }

        $sourceRelative = str_replace('\\', '/', substr($source, strlen($root) + 1));

        // Skip translation overlays — they are pulled in as bodies for their own
        // locale below, never enumerated as canonical pages of their own.
        foreach ($overlayLocaleCodes as $code) {
            if ($code !== '' && str_starts_with($sourceRelative, 'docs/'.$code.'/')) {
                continue 2;
            }
        }

        // Read the translated body when present, else fall back to canonical.
        $readFrom = $source;
        $translated = true;
        if (! $isDefault) {
            $overlay = $root.'/docs/'.$localeCode.'/'.substr($sourceRelative, strlen('docs/'));
            if (is_file($overlay)) {
                $readFrom = $overlay;
            } else {
                $translated = false;
            }
        }

        $markdown = file_get_contents($readFrom);
        if ($markdown === false) {
            throw new RuntimeException('Unable to read markdown file: '.$readFrom);
        }

        $document = parseMarkdownDocument($markdown, $sourceRelative);
        $frontMatter = $document['frontMatter'];
        $section = normalizeSection($frontMatter['section'] ?? inferSectionFromSource($sourceRelative));
        $order = resolvePageOrder($frontMatter['order'] ?? null);
        $group = resolveNavGroup($sourceRelative, $frontMatter['group'] ?? null, $order);
        $title = trim((string) (
            $frontMatter['nav_title']
            ?? $frontMatter['title']
            ?? extractFirstMarkdownHeading($document['markdown'])
            ?? guessTitleFromFilename($sourceRelative)
        ));

        $pages[] = [
            'source' => $source,
            'sourceRelative' => $sourceRelative,
            'section' => $section,
            'sectionWeight' => sectionSortWeight($section),
            // A group renders as one collapsible entry inside its section, so a
            // directory of 25 column pages costs the sidebar one line instead of
            // 25. `groupWeight` places the whole group on the same axis as an
            // ungrouped page's `order` — see resolveNavGroup().
            'group' => $group['label'],
            'groupKey' => $group['key'],
            'groupWeight' => $group['weight'],
            'navTitle' => $title !== '' ? $title : guessTitleFromFilename($sourceRelative),
            'order' => $order,
            // Pages can opt out of the sidebar with `nav: false` in front matter;
            // they are still built and reachable (e.g. from an index page's table).
            'nav' => ! in_array($frontMatter['nav'] ?? true, [false, 'false', 'no', 0], true),
            'preview' => resolvePreviewKey($frontMatter['preview'] ?? null),
            'summary' => trim((string) ($frontMatter['summary'] ?? $frontMatter['excerpt'] ?? '')),
            'output' => outputPathForSource($sourceRelative),
            'translated' => $translated,
            'markdown' => $document['markdown'],
        ];
    }

    // An ungrouped page's slot is its own `order`; every page of a group shares
    // the group's weight, which is what keeps a group's members adjacent and lets
    // the group sit *between* two loose pages rather than always after them.
    usort($pages, static fn (array $left, array $right): int => [
        $left['sectionWeight'],
        $left['groupWeight'],
        (string) $left['groupKey'],
        $left['order'],
        strtolower($left['navTitle']),
        $left['sourceRelative'],
    ] <=> [
        $right['sectionWeight'],
        $right['groupWeight'],
        (string) $right['groupKey'],
        $right['order'],
        strtolower($right['navTitle']),
        $right['sourceRelative'],
    ]);

    return $pages;
}

/**
 * @return array{frontMatter:array<string, mixed>, markdown:string}
 */
function parseMarkdownDocument(string $markdown, string $sourceRelative): array
{
    if (preg_match('/\A---\R(.*?)\R---\R?/s', $markdown, $matches) !== 1) {
        return [
            'frontMatter' => [],
            'markdown' => $markdown,
        ];
    }

    try {
        $frontMatter = Yaml::parse($matches[1]);
    } catch (Throwable $exception) {
        throw new RuntimeException('Invalid front matter in '.$sourceRelative.': '.$exception->getMessage(), 0, $exception);
    }

    return [
        'frontMatter' => is_array($frontMatter) ? $frontMatter : [],
        'markdown' => substr($markdown, strlen($matches[0])),
    ];
}

function extractFirstMarkdownHeading(string $markdown): ?string
{
    if (preg_match('/^\s*#\s+(.+?)\s*$/m', $markdown, $matches) !== 1) {
        return null;
    }

    return trim((string) preg_replace('/[*_`]+/', '', $matches[1]));
}

/**
 * The sidebar section a page belongs to, inferred from where it lives.
 *
 * One directory under docs/ is one section, and the set of them is the package
 * graph a reader actually installs: the owner layer (`panels`), the optional
 * shell (`admin`) and the ready-made areas (`modules`) are their own sections
 * rather than 15 more entries under Core, which is what they were in v1 when
 * none of those packages existed yet.
 */
function inferSectionFromSource(string $sourceRelative): string
{
    return match (true) {
        str_starts_with($sourceRelative, 'docs/start/') => 'Start Here',
        str_starts_with($sourceRelative, 'docs/forms/') => 'Forms',
        str_starts_with($sourceRelative, 'docs/table/') => 'Table',
        str_starts_with($sourceRelative, 'docs/core/') => 'Core',
        str_starts_with($sourceRelative, 'docs/panels/') => 'Panels',
        str_starts_with($sourceRelative, 'docs/admin/') => 'Admin',
        str_starts_with($sourceRelative, 'docs/modules/') => 'Modules',
        str_starts_with($sourceRelative, 'docs/sortable/') => 'Sortable',
        str_starts_with($sourceRelative, 'docs/boost/') => 'Boost',
        str_starts_with($sourceRelative, 'docs/') => 'Start Here',
        default => 'Start Here',
    };
}

/**
 * Directories that collapse into one group inside their section.
 *
 * Keyed by the directory relative to docs/. `label` is the heading the sidebar
 * shows; `weight` is the group's slot on the same numeric axis as an ungrouped
 * page's front-matter `order`, so `table/columns` (20) lands between Overview
 * (10) and Actions (40) instead of after every loose page in the section.
 *
 * Longest matching prefix wins, which is how a nested directory opts out of its
 * parent's group — nothing does today, and `core/schema` deliberately swallows
 * `core/schema/layout` rather than nesting a third level the sidebar would have
 * to indent twice.
 *
 * @return array<string, array{label:string, weight:int}>
 */
function navGroupTable(): array
{
    return [
        'forms/fields' => ['label' => 'Fields', 'weight' => 50],
        'table/columns' => ['label' => 'Columns', 'weight' => 20],
        'table/filters' => ['label' => 'Filters', 'weight' => 30],
        'core/foundation' => ['label' => 'Foundation', 'weight' => 10],
        'core/actions' => ['label' => 'Actions', 'weight' => 20],
        'core/notifications' => ['label' => 'Notifications', 'weight' => 40],
        'core/widgets' => ['label' => 'Widgets', 'weight' => 50],
        'core/infolists' => ['label' => 'Infolists', 'weight' => 55],
        'core/schema' => ['label' => 'Schema', 'weight' => 70],
        'core/plugins' => ['label' => 'Plugins', 'weight' => 90],
    ];
}

/**
 * Resolve the group a page renders in.
 *
 * Front matter wins over the directory: a string names the group outright, and
 * `group: false` pulls a page out of the group its directory would put it in —
 * which is how a directory's own index page stays a loose entry above the group
 * it introduces.
 *
 * @param  mixed  $override  Front-matter `group` value.
 * @param  int  $order  The page's own order, used as its slot when it has no group.
 * @return array{key:?string, label:?string, weight:int}
 */
function resolveNavGroup(string $sourceRelative, mixed $override, int $order): array
{
    if (in_array($override, [false, 'false', 'no', 'none'], true)) {
        return ['key' => null, 'label' => null, 'weight' => $order];
    }

    $relative = str_starts_with($sourceRelative, 'docs/') ? substr($sourceRelative, strlen('docs/')) : $sourceRelative;
    $directory = trim(dirname($relative), './');

    $match = null;
    foreach (navGroupTable() as $key => $group) {
        if ($directory !== $key && ! str_starts_with($directory, $key.'/')) {
            continue;
        }

        if ($match === null || strlen($key) > strlen($match)) {
            $match = $key;
        }
    }

    if ($match === null) {
        return is_string($override) && $override !== ''
            ? ['key' => 'custom:'.$override, 'label' => $override, 'weight' => $order]
            : ['key' => null, 'label' => null, 'weight' => $order];
    }

    $group = navGroupTable()[$match];

    return [
        'key' => $match,
        'label' => is_string($override) && $override !== '' ? $override : $group['label'],
        'weight' => $group['weight'],
    ];
}

function normalizeSection(string $section): string
{
    $normalized = strtolower(trim($section));

    return match ($normalized) {
        'start here', 'start-here', 'start_here', 'start' => 'Start Here',
        'forms' => 'Forms',
        'fields' => 'Forms',
        'table' => 'Table',
        'core' => 'Core',
        'panels' => 'Panels',
        'admin' => 'Admin',
        'modules' => 'Modules',
        'sortable' => 'Sortable',
        'boost' => 'Boost',
        default => ucwords(str_replace(['-', '_'], ' ', $section)),
    };
}

function sectionSortWeight(string $section): int
{
    // Reading order, not alphabet: the two surfaces most people arrive for, then
    // what they are both built out of, then the layers that assemble an admin.
    return match ($section) {
        'Start Here' => 10,
        'Forms' => 20,
        'Table' => 30,
        'Core' => 40,
        'Panels' => 50,
        'Admin' => 60,
        'Modules' => 70,
        'Sortable' => 80,
        'Boost' => 90,
        default => 999,
    };
}

function resolvePageOrder(mixed $value): int
{
    if (is_int($value)) {
        return $value;
    }

    if (is_string($value) && is_numeric($value)) {
        return (int) $value;
    }

    return 9999;
}

function resolvePreviewKey(mixed $value): ?string
{
    if (! is_string($value)) {
        return null;
    }

    $value = strtolower(trim($value));

    return match ($value) {
        '', 'none', 'false', 'off' => null,
        default => $value,
    };
}

/**
 * Resolve the per-field runtime preview image for a field doc page, if one
 * was captured (assets/previews/field-<slug>.png).
 */
/**
 * Replace every `<!-- preview: slug -->` in a rendered page with the screenshot
 * it names, captioned, so the picture sits under the section it illustrates.
 *
 * A slug with no captured image fails the build: a reference that renders as
 * nothing is exactly the broken page this exists to prevent.
 *
 * @param  array<string, array{title:string, caption:string}>  $previewMeta
 * @return array{0:string, 1:list<string>}
 */
function placeInlinePreviews(string $html, string $sourceRelative, string $currentFile, string $versionRoot, array $previewMeta, callable $t): array
{
    $placed = [];

    $html = preg_replace_callback(
        '#(?:<p>)?\s*<!--\s*preview:\s*([a-z0-9-]+)\s*-->\s*(?:</p>)?#',
        static function (array $match) use (&$placed, $sourceRelative, $currentFile, $versionRoot, $previewMeta, $t): string {
            $slug = $match[1];
            $image = $versionRoot.'/assets/previews/'.$slug.'.png';

            if (! is_file($image)) {
                throw new RuntimeException(sprintf('%s places preview "%s", but assets/previews/%s.png does not exist.', $sourceRelative, $slug, $slug));
            }

            $placed[] = $slug;
            $meta = $previewMeta[$slug] ?? null;
            $alt = $meta !== null ? $t($meta['caption'] ?? $meta['title']) : ucfirst(str_replace('-', ' ', $slug));

            // A dark twin, when one was captured, swaps in with the site's theme.
            $dark = $versionRoot.'/assets/previews/'.$slug.'-dark.png';
            $figure = '<figure class="doc-preview">'
                .previewImageTag($image, $currentFile, $alt, is_file($dark) ? 'shot-light' : null)
                .(is_file($dark) ? previewImageTag($dark, $currentFile, $alt, 'shot-dark') : '');

            // The shot sits under the code that draws it, so it needs no words.
            // A caption stays only where it says what the code cannot: a panel
            // opened, a second device signed in.
            if ($meta !== null && ($meta['note'] ?? false) === true) {
                $figure .= '<figcaption>'.htmlspecialchars($t($meta['caption']), ENT_QUOTES).'</figcaption>';
            }

            return $figure.'</figure>';
        },
        $html,
    ) ?? $html;

    return [$html, $placed];
}

function previewImageTag(string $image, string $currentFile, string $alt, ?string $class): string
{
    [$width, $height] = getimagesize($image) ?: [0, 0];

    return '<img src="'.htmlspecialchars(relativeAssetPath($currentFile, $image), ENT_QUOTES).'"'
        .($class !== null ? ' class="'.$class.'"' : '')
        .' alt="'.htmlspecialchars($alt, ENT_QUOTES).'"'
        .($width > 0 ? ' width="'.$width.'" height="'.$height.'"' : '')
        .' loading="lazy" decoding="async">';
}

/**
 * @param  array<string, string>  $page
 * @param  array<string, array<string, string>>  $pageMap
 * @return array{title:string, excerpt:string, contentHtml:string, plainText:string, headings:array<int, array{level:int, text:string, id:string}>}
 */
function renderMarkdownPage(string $markdown, MarkdownConverter $converter, array $currentPage, array $pageMap, string $repoRoot): array
{
    $rendered = (string) $converter->convert($markdown);

    $doc = new DOMDocument('1.0', 'UTF-8');
    @$doc->loadHTML('<?xml encoding="utf-8" ?><div id="page-root">'.$rendered.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);

    $xpath = new DOMXPath($doc);
    $root = $xpath->query('//*[@id="page-root"]')->item(0);

    if (! $root instanceof DOMElement) {
        throw new RuntimeException('Unable to parse rendered HTML for '.$currentPage['sourceRelative']);
    }

    $headings = [];
    $slugCounts = [];

    /** @var DOMElement $heading */
    foreach ($xpath->query('.//h1 | .//h2 | .//h3', $root) as $heading) {
        $text = trim($heading->textContent);
        $baseSlug = slugify($text);
        $count = $slugCounts[$baseSlug] ?? 0;
        $slugCounts[$baseSlug] = $count + 1;
        $id = $count === 0 ? $baseSlug : $baseSlug.'-'.($count + 1);
        $heading->setAttribute('id', $id);

        $headings[] = [
            'level' => (int) substr($heading->tagName, 1),
            'text' => $text,
            'id' => $id,
        ];
    }

    $title = $currentPage['navTitle'];
    $firstH1 = $xpath->query('./h1[1]', $root)->item(0);

    if ($firstH1 instanceof DOMElement) {
        $title = trim($firstH1->textContent) !== '' ? trim($firstH1->textContent) : $title;
        $firstH1->parentNode?->removeChild($firstH1);
    } elseif ($headings !== []) {
        $title = $headings[0]['text'];
    }

    /** @var DOMElement $link */
    foreach ($xpath->query('.//a[@href]', $root) as $link) {
        $href = $link->getAttribute('href');
        $rewritten = rewriteHref(
            href: $href,
            currentSource: $currentPage['source'],
            currentOutput: $currentPage['output'],
            pageMap: $pageMap,
            repoRoot: $repoRoot,
        );

        if ($rewritten !== null) {
            $link->setAttribute('href', $rewritten);
        }

        if (preg_match('/^https?:\/\//i', $href) === 1) {
            $link->setAttribute('target', '_blank');
            $link->setAttribute('rel', 'noreferrer');
        }
    }

    $excerpt = $currentPage['summary'];
    $firstParagraph = $xpath->query('./p[1]', $root)->item(0);

    if ($excerpt === '' && $firstParagraph instanceof DOMElement) {
        $excerpt = trim(preg_replace('/\s+/u', ' ', $firstParagraph->textContent) ?? '');
    }

    $contentHtml = innerHtml($root);
    $plainText = trim(preg_replace('/\s+/u', ' ', $root->textContent) ?? '');

    return [
        'title' => $title,
        'excerpt' => $excerpt,
        'contentHtml' => $contentHtml,
        'plainText' => $plainText,
        'headings' => array_values(array_filter(
            $headings,
            static fn (array $heading): bool => $heading['level'] >= 2 && $heading['level'] <= 3
        )),
    ];
}

/**
 * Sidebar tree: section -> items, where an item is either a link or a group of
 * links. A group is emitted at the position of its first member, which the sort
 * in pageManifest() has already placed among the section's loose pages, so the
 * order here is read off the page list rather than declared twice.
 *
 * @param  array<int, array<string, mixed>>  $pages
 * @return array<int, array{title:string, items:array<int, array<string, mixed>>}>
 */
function buildNavSections(array $pages, ?string $activeSource, string $distRoot): array
{
    $sections = [];
    $groupPositions = [];
    $activeOutput = null;

    foreach ($pages as $page) {
        if ($page['source'] === $activeSource) {
            $activeOutput = $distRoot.'/'.$page['output'];
            break;
        }
    }

    $homeFile = $distRoot.'/index.html';
    $fromFile = $activeOutput ?? $homeFile;

    foreach ($pages as $page) {
        if (! ($page['nav'] ?? true)) {
            continue;
        }

        $section = $page['section'];
        $sections[$section] ??= [];

        $link = [
            'type' => 'link',
            'title' => $page['navTitle'],
            'href' => relativePageUrl($fromFile, $distRoot.'/'.$page['output']),
            'active' => $page['source'] === $activeSource,
        ];

        $groupKey = $page['groupKey'] ?? null;

        if ($groupKey === null) {
            $sections[$section][] = $link;

            continue;
        }

        if (! isset($groupPositions[$section][$groupKey])) {
            $groupPositions[$section][$groupKey] = count($sections[$section]);
            $sections[$section][] = [
                'type' => 'group',
                'title' => (string) ($page['group'] ?? $groupKey),
                // A group holding the current page renders open; every other one
                // starts closed, so a section costs one line per group at rest.
                'active' => false,
                'items' => [],
            ];
        }

        $position = $groupPositions[$section][$groupKey];
        $sections[$section][$position]['items'][] = $link;
        $sections[$section][$position]['active'] = $sections[$section][$position]['active'] || $link['active'];
    }

    $ordered = [];
    foreach ($sections as $title => $items) {
        $ordered[] = [
            'title' => $title,
            'items' => $items,
        ];
    }

    return $ordered;
}

/**
 * Flatten a nav tree to the reading order the prev/next footer walks.
 *
 * @param  array<int, array{title:string, items:array<int, array<string, mixed>>}>  $navSections
 * @return array<int, array<string, mixed>>
 */
function flattenNavSections(array $navSections): array
{
    $flat = [];

    foreach ($navSections as $section) {
        foreach ($section['items'] as $item) {
            if (($item['type'] ?? 'link') === 'group') {
                foreach ($item['items'] as $child) {
                    $flat[] = $child + ['section' => $section['title'], 'group' => $item['title']];
                }

                continue;
            }

            $flat[] = $item + ['section' => $section['title']];
        }
    }

    return $flat;
}

/**
 * Resolve the version switcher entries for a page in the version currently being
 * built. Cross-version home links are computed purely from path depth (no
 * filesystem lookups) so they are correct even before the other version's files
 * exist on disk. Each version links to its own home page (dist root for the ''
 * path, dist/<path>/ otherwise); unavailable versions render as disabled.
 *
 * @param  array<int, array<string, mixed>>  $versions
 * @param  string  $pageOutput  Output path of the current page relative to its locale root, e.g. 'table/overview/index.html'.
 * @param  string  $activeVersionSubdir  Sub-directory of the version being built ('' = dist root).
 * @param  string  $activeLocaleSubdir  Sub-directory of the locale being built ('' = version root).
 * @param  string  $activeLabel  Label of the version being built.
 * @return array{current:string, items:array<int, array{label:string, badge:string, current:bool, href:?string, disabled:bool}>}
 */
function buildVersionMenu(array $versions, string $pageOutput, string $activeVersionSubdir, string $activeLocaleSubdir, string $activeLabel): array
{
    // Steps up from the current page to the dist root, then back down into the
    // target version while keeping the current locale segment.
    $depthToVersionRoot = substr_count(trim($pageOutput, '/'), '/') + ($activeLocaleSubdir === '' ? 0 : 1);
    $depthToDistRoot = $depthToVersionRoot + ($activeVersionSubdir === '' ? 0 : 1);
    $up = str_repeat('../', $depthToDistRoot);
    $localePrefix = $activeLocaleSubdir === '' ? '' : $activeLocaleSubdir.'/';

    $items = [];

    foreach ($versions as $version) {
        $label = (string) ($version['label'] ?? '');
        $path = trim((string) ($version['path'] ?? ''), '/');
        $available = (bool) ($version['available'] ?? false);
        $isCurrent = $label === $activeLabel;

        $href = null;
        if ($available || $isCurrent) {
            $target = $up.($path === '' ? '' : $path.'/').$localePrefix;
            $href = $target === '' ? './' : $target;
        }

        $items[] = [
            'label' => $label,
            'badge' => (string) ($version['badge'] ?? ''),
            'current' => $isCurrent,
            'href' => $href,
            'disabled' => $href === null,
        ];
    }

    return ['current' => $activeLabel, 'items' => $items];
}

/**
 * Resolve the language switcher entries for the page being built. Because every
 * locale mirrors the same page structure, a switch links to the *same* page in
 * the sibling locale (up to the version root, then down the sibling's segment).
 *
 * @param  array<int, array<string, mixed>>  $locales
 * @param  string  $pageOutput  Output path of the current page relative to its locale root.
 * @param  string  $activeLocaleSubdir  Sub-directory of the locale being built ('' = version root).
 * @param  string  $activeCode  Code of the locale being built.
 * @return array{current:string, items:array<int, array{label:string, code:string, current:bool, href:string, disabled:bool}>}
 */
function buildLocaleMenu(array $locales, string $pageOutput, string $activeLocaleSubdir, string $activeCode): array
{
    if (count($locales) < 2) {
        return ['current' => '', 'items' => []];
    }

    $pageOutput = trim($pageOutput, '/');
    $pageDir = dirname($pageOutput);
    $pageUrlRel = ($pageDir === '.' || $pageDir === '') ? '' : $pageDir.'/';
    $depthToVersionRoot = substr_count($pageOutput, '/') + ($activeLocaleSubdir === '' ? 0 : 1);
    $up = str_repeat('../', $depthToVersionRoot);

    // The landing page — and only the landing page — auto-redirects to the
    // language the visitor last read (see templates/home.php). That would bounce
    // an explicit switch straight back to the language being switched away from,
    // so home links carry the chosen code: it tells the target page the visit is
    // a deliberate choice, to be stored rather than overridden.
    $isHome = $pageOutput === 'index.html';

    $currentLabel = '';
    $items = [];

    foreach ($locales as $locale) {
        $code = (string) ($locale['code'] ?? '');
        $label = (string) ($locale['label'] ?? $code);
        $path = trim((string) ($locale['path'] ?? ''), '/');
        $isCurrent = $code === $activeCode;

        if ($isCurrent) {
            $currentLabel = $label;
        }

        $target = $up.($path === '' ? '' : $path.'/').$pageUrlRel;
        $href = $target === '' ? './' : $target;

        $items[] = [
            'label' => $label,
            'code' => $code,
            'current' => $isCurrent,
            'href' => $isHome ? $href.'?lang='.$code : $href,
            'disabled' => false,
        ];
    }

    return ['current' => $currentLabel, 'items' => $items];
}

function outputPathForSource(string $sourceRelative): string
{
    if ($sourceRelative === 'README.md') {
        return 'project/readme/index.html';
    }

    if ($sourceRelative === 'docs/index.md') {
        return 'documentation/index.html';
    }

    if (preg_match('#^packages/([^/]+)/README\.md$#', $sourceRelative, $matches) === 1) {
        return 'packages/'.$matches[1].'/index.html';
    }

    if (preg_match('#^packages/table/docs/(.+)\.md$#', $sourceRelative, $matches) === 1) {
        return 'legacy-table/'.$matches[1].'/index.html';
    }

    if ($sourceRelative === 'architecture/README.md') {
        return 'architecture/index.html';
    }

    if (preg_match('#^docs/(.+)$#', $sourceRelative, $matches) === 1) {
        return outputPathFromRelativeMarkdown($matches[1]);
    }

    if (preg_match('#^architecture/(.+)$#', $sourceRelative, $matches) === 1) {
        return 'architecture/'.outputPathFromRelativeMarkdown($matches[1]);
    }

    throw new RuntimeException('No output mapping for source: '.$sourceRelative);
}

function outputPathFromRelativeMarkdown(string $relativePath): string
{
    $relativePath = str_replace('\\', '/', $relativePath);

    if (str_ends_with($relativePath, 'README.md')) {
        return dirname($relativePath).'/index.html';
    }

    if (str_ends_with($relativePath, 'index.md')) {
        $directory = dirname($relativePath);

        return $directory === '.' ? 'index.html' : trim($directory, '/').'/index.html';
    }

    return substr($relativePath, 0, -3).'/index.html';
}

/**
 * @param  array<string, array<string, string>>  $pageMap
 */
function rewriteHref(string $href, string $currentSource, string $currentOutput, array $pageMap, string $repoRoot): ?string
{
    if ($href === '' || str_starts_with($href, '#') || preg_match('/^(https?:|mailto:|tel:)/i', $href) === 1) {
        return null;
    }

    [$pathPart, $anchor] = explodeAnchor($href);
    $resolved = resolveSourcePath($repoRoot, dirname($currentSource), $pathPart);

    if ($resolved === null || ! isset($pageMap[$resolved])) {
        return null;
    }

    $targetOutput = dirname(dirname($currentSource)).'/'; // placeholder
    $targetOutputFile = dirname(__DIR__).'/docs-site/dist/'.$pageMap[$resolved]['output'];

    return relativePageUrl(dirname(__DIR__).'/docs-site/dist/'.$currentOutput, $targetOutputFile).$anchor;
}

function resolveSourcePath(string $repoRoot, string $currentDirectory, string $path): ?string
{
    $normalized = null;

    if (str_starts_with($path, '/')) {
        $normalized = realpath($repoRoot.'/'.ltrim($path, '/'));
    } else {
        $normalized = realpath($currentDirectory.'/'.$path);
    }

    if ($normalized && is_dir($normalized)) {
        $readme = realpath($normalized.'/README.md');

        return $readme ?: null;
    }

    if ($normalized && is_file($normalized)) {
        return $normalized;
    }

    $try = str_starts_with($path, '/')
        ? $repoRoot.'/'.ltrim($path, '/')
        : $currentDirectory.'/'.$path;

    if (is_dir($try) && is_file($try.'/README.md')) {
        return realpath($try.'/README.md') ?: null;
    }

    if (! str_ends_with($try, '.md') && is_file($try.'.md')) {
        return realpath($try.'.md') ?: null;
    }

    return null;
}

function relativePageUrl(string $fromFile, string $toFile): string
{
    $fromDir = dirname($fromFile);
    $toDir = dirname($toFile);
    $relative = relativePath($fromDir, $toDir);

    return ($relative === '' || $relative === '.')
        ? './'
        : rtrim($relative, '/').'/';
}

function relativeAssetPath(string $fromFile, string $toFile): string
{
    return relativePath(dirname($fromFile), $toFile);
}

function relativePath(string $from, string $to): string
{
    $from = canonicalPath($from);
    $to = canonicalPath($to);

    $fromParts = explode('/', trim($from, '/'));
    $toParts = explode('/', trim($to, '/'));

    while ($fromParts !== [] && $toParts !== [] && $fromParts[0] === $toParts[0]) {
        array_shift($fromParts);
        array_shift($toParts);
    }

    return implode('/', array_merge(array_fill(0, count($fromParts), '..'), $toParts)) ?: '.';
}

/**
 * Resolve a path the same way whether or not it exists yet.
 *
 * realpath() alone cannot do this: a page directory is only created after its
 * HTML is rendered, so the *from* side of a link resolved to nothing while the
 * *to* side (assets, already copied) resolved through the symlink — on macOS
 * /var -> /private/var, i.e. any mkdtemp build dir, which is exactly what the
 * docs checks build into. The two halves then shared no common prefix and every
 * asset URL came out as "../../../../private/var/...", a site that builds clean
 * and loads nothing. Resolve the deepest existing ancestor, then re-append the
 * part that is not on disk yet, so both halves speak the same path.
 */
function canonicalPath(string $path): string
{
    $path = rtrim(str_replace('\\', '/', $path), '/');
    $missing = [];
    $probe = $path;

    while ($probe !== '' && $probe !== '/' && ! file_exists($probe)) {
        $missing[] = basename($probe);
        $parent = dirname($probe);

        if ($parent === $probe) {
            break;
        }

        $probe = $parent;
    }

    $resolved = realpath($probe);

    if ($resolved === false) {
        return $path;
    }

    $resolved = rtrim(str_replace('\\', '/', $resolved), '/');

    return $missing === [] ? $resolved : $resolved.'/'.implode('/', array_reverse($missing));
}

/**
 * Heading → anchor id.
 *
 * Transliterates rather than discards: a byte-wise strtolower() plus [^a-z0-9]
 * left every Czech heading mangled ("Režimy" → "re-imy", "Souhrnná patička"
 * → "souhrnn-pati-ka"), so the whole CS site had unreadable, collision-prone
 * anchors.
 *
 * Str::slug over a hand-rolled transliteration on purpose: it is Laravel's own,
 * needs no ext-intl (which this repo does not require), and is mirrored in
 * docs-site/scripts/verify-docs.mjs — the two are asserted to agree on every
 * heading in the docs.
 */
function slugify(string $value): string
{
    return Str::slug($value) ?: 'section';
}

/**
 * @return array{0:string,1:string}
 */
function explodeAnchor(string $href): array
{
    $parts = explode('#', $href, 2);

    return [$parts[0], isset($parts[1]) ? '#'.$parts[1] : ''];
}

function innerHtml(DOMElement $element): string
{
    $html = '';

    foreach ($element->childNodes as $child) {
        $html .= $element->ownerDocument->saveHTML($child);
    }

    return $html;
}

function renderTemplate(string $template, array $variables): string
{
    extract($variables, EXTR_SKIP);
    ob_start();
    include $template;

    return (string) ob_get_clean();
}

/**
 * Recreate a directory but keep the named top-level entries (used to preserve
 * sibling version sub-directories when rebuilding the root version).
 *
 * @param  array<int, string>  $preserve
 */
function recreateDirectoryPreserving(string $directory, array $preserve): void
{
    ensureDirectory($directory);

    $entries = scandir($directory);

    if ($entries === false) {
        return;
    }

    foreach ($entries as $entry) {
        if ($entry === '.' || $entry === '..' || in_array($entry, $preserve, true)) {
            continue;
        }

        $path = $directory.'/'.$entry;

        if (is_dir($path) && ! is_link($path)) {
            deleteDirectory($path);
        } elseif (file_exists($path) || is_link($path)) {
            unlink($path);
        }
    }
}

function recreateDirectory(string $directory): void
{
    if (is_dir($directory)) {
        deleteDirectory($directory);
    }

    ensureDirectory($directory);
}

function ensureDirectory(string $directory): void
{
    if (! is_dir($directory) && ! mkdir($directory, 0777, true) && ! is_dir($directory)) {
        throw new RuntimeException('Unable to create directory: '.$directory);
    }
}

function deleteDirectory(string $directory): void
{
    if (! is_dir($directory)) {
        return;
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );

    /** @var SplFileInfo $item */
    foreach ($iterator as $item) {
        $path = $item->getPathname();

        if ($item->isDir() && ! $item->isLink()) {
            if (is_dir($path)) {
                rmdir($path);
            }

            continue;
        }

        if (file_exists($path) || is_link($path)) {
            unlink($path);
        }
    }

    rmdir($directory);
}

function copyDirectory(string $source, string $destination): void
{
    if (! is_dir($source)) {
        return;
    }

    ensureDirectory($destination);
    $items = scandir($source);

    if ($items === false) {
        return;
    }

    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }

        $from = $source.'/'.$item;
        $to = $destination.'/'.$item;

        if (is_dir($from)) {
            copyDirectory($from, $to);
        } else {
            ensureDirectory(dirname($to));
            copy($from, $to);
        }
    }
}

function guessTitleFromFilename(string $sourceRelative): string
{
    $basename = basename($sourceRelative, '.md');

    if (strtoupper($basename) === $basename) {
        return $basename;
    }

    return ucwords(str_replace(['-', '_'], ' ', $basename));
}
