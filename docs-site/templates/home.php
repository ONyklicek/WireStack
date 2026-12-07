<!DOCTYPE html>
<html lang="<?= htmlspecialchars($htmlLang ?? 'en', ENT_QUOTES) ?>" data-search-index="<?= htmlspecialchars($searchIndexUrl, ENT_QUOTES) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($siteTitle.' — '.$t('Tables, forms and admin panels for Laravel & Livewire'), ENT_QUOTES) ?></title>
    <meta name="description" content="<?= htmlspecialchars($t('WireStack is an open-source admin layer for Laravel and Livewire: fluent tables, forms, resources and ready-made admin areas you adopt one package at a time.'), ENT_QUOTES) ?>">
<?php include __DIR__.'/partials/head-meta.php'; ?>
    <script>
        // Landing page only: if the visitor previously chose a non-default
        // language (and the choice is still fresh), send them to it. Explicit
        // navigation elsewhere always wins; deep pages never auto-redirect.
        (function () {
            try {
                var s = <?= $localeState ?? '{}' ?>;
                if (!s.storageKey) return;

                // A ?lang= marker means the visitor just picked this language in
                // the switcher (the language links on this page carry it). Store
                // the choice and stand down — without this the redirect below
                // would bounce the switch straight back to the old language, and
                // the home page could never be switched at all.
                var explicit = new URLSearchParams(location.search).get('lang');
                if (explicit && s.paths && Object.prototype.hasOwnProperty.call(s.paths, explicit)) {
                    localStorage.setItem(s.storageKey, JSON.stringify({ code: explicit, ts: Date.now() }));
                    if (explicit === s.current) {
                        // Drop the marker again so the address bar stays clean;
                        // the preference is remembered, not carried in the URL.
                        if (history.replaceState) {
                            history.replaceState(null, '', location.pathname + location.hash);
                        }
                        return;
                    }
                    // A marker for another language (a shared link, say) falls
                    // through: the redirect below carries the visitor over.
                }

                var raw = localStorage.getItem(s.storageKey);
                var pref = raw ? JSON.parse(raw) : null;
                if (s.current === s.default && pref && pref.code && pref.code !== s.default) {
                    var fresh = pref.ts && (Date.now() - pref.ts) < s.maxAgeDays * 864e5;
                    var path = s.paths ? s.paths[pref.code] : '';
                    if (fresh && path) {
                        location.replace('./' + path + '/');
                        return;
                    }
                }
                localStorage.setItem(s.storageKey, JSON.stringify({ code: s.current, ts: Date.now() }));
            } catch (e) {}
        })();
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap">
    <link rel="icon" href="<?= htmlspecialchars(str_replace('site.css', 'brand/favicon.svg', $cssUrl), ENT_QUOTES) ?>" type="image/svg+xml">
    <link rel="icon" href="<?= htmlspecialchars(str_replace('site.css', 'brand/favicon-32.png', $cssUrl), ENT_QUOTES) ?>" sizes="32x32">
    <link rel="apple-touch-icon" href="<?= htmlspecialchars(str_replace('site.css', 'brand/apple-touch-icon.png', $cssUrl), ENT_QUOTES) ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars($cssUrl, ENT_QUOTES) ?>">
    <script>
        (function () {
            try {
                var stored = localStorage.getItem('wire-docs-theme');
                var theme = stored || (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
                document.documentElement.setAttribute('data-theme', theme);
            } catch (e) {
                document.documentElement.setAttribute('data-theme', 'light');
            }
        })();
    </script>
    <script>
        // Opt into entrance/scroll motion unless the visitor prefers less of it.
        try {
            if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                document.documentElement.classList.add('has-motion');
            }
        } catch (e) {}
    </script>
    <script defer src="<?= htmlspecialchars(str_replace('site.js', 'gsap.min.js', $jsUrl), ENT_QUOTES) ?>"></script>
    <script defer src="<?= htmlspecialchars(str_replace('site.js', 'scrolltrigger.min.js', $jsUrl), ENT_QUOTES) ?>"></script>
    <script defer src="<?= htmlspecialchars($jsUrl, ENT_QUOTES) ?>"></script>
</head>
<?php // Chrome strings the scripts render at runtime (copy buttons, search states).?>
<body
    class="docs-body"
    data-copy-label="<?= htmlspecialchars($t('Copy'), ENT_QUOTES) ?>"
    data-copied-label="<?= htmlspecialchars($t('Copied'), ENT_QUOTES) ?>"
    data-copy-aria-label="<?= htmlspecialchars($t('Copy code'), ENT_QUOTES) ?>"
>
    <div class="site-shell">
        <aside class="site-sidebar" data-sidebar>
            <div class="sidebar-header">
                <a class="brand-link" href="./">
                    <?php include __DIR__.'/partials/brand-mark.php'; ?>
                    <span class="brand-name">WireStack</span>
                </a>
                <button class="sidebar-close" type="button" data-nav-close aria-label="<?= htmlspecialchars($t('Close navigation'), ENT_QUOTES) ?>">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6 6 18M6 6l12 12"/></svg>
                </button>
            </div>

            <div class="sidebar-tools">
                <?php include __DIR__.'/partials/locale-switcher.php'; ?>
                <?php include __DIR__.'/partials/version-switcher.php'; ?>
            </div>

            <?php include __DIR__.'/partials/sidebar-nav.php'; ?>
        </aside>

        <div class="site-overlay" data-nav-close></div>

        <main class="site-main home-main">
            <div class="reading-progress" aria-hidden="true"><span data-reading-progress></span></div>
            <header class="topbar">
                <button class="nav-toggle" type="button" data-nav-toggle aria-label="<?= htmlspecialchars($t('Open navigation'), ENT_QUOTES) ?>">
                    <span></span><span></span><span></span>
                </button>

                <div class="search-shell" data-search-root>
                    <input
                        type="search"
                        class="search-input"
                        placeholder="<?= htmlspecialchars($t('Search documentation…'), ENT_QUOTES) ?>"
                        autocomplete="off"
                        spellcheck="false"
                        data-search-input
                    >
                    <span class="search-kbd"><kbd>⌘</kbd><kbd>K</kbd></span>
                    <button class="search-cancel" type="button" data-search-close><?= htmlspecialchars($t('Cancel'), ENT_QUOTES) ?></button>
                    <div
                        class="search-results"
                        data-search-results
                        data-empty-title="<?= htmlspecialchars($t('No matches'), ENT_QUOTES) ?>"
                        data-empty-hint="<?= htmlspecialchars($t('Try a package name, field type, or API term.'), ENT_QUOTES) ?>"
                        hidden
                    ></div>
                </div>

                <div class="topbar-actions">
                    <button class="icon-button search-trigger" type="button" data-search-open aria-label="<?= htmlspecialchars($t('Search documentation'), ENT_QUOTES) ?>">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                    </button>
                    <button class="icon-button theme-toggle" type="button" data-theme-toggle aria-label="<?= htmlspecialchars($t('Toggle theme'), ENT_QUOTES) ?>">
                        <svg class="icon-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/></svg>
                        <svg class="icon-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/></svg>
                    </button>
                </div>
            </header>
            <div class="search-backdrop" data-search-close></div>

<?php
/*
 * The landing page is written for a developer choosing an admin layer. Every
 * visual block is a real screen captured from the workbench (see
 * docs-site/scripts/capture-previews.mjs, the `landing-*` captures), and every
 * code sample beside one is the code that renders it — trimmed, never invented.
 * Copy runs through $t() so the Czech home stays a translation of this one.
 */
$e = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES);
$installCopy = "composer require nyoncode/wire-suite\nphp artisan wire:install";

// PHP samples are highlighted from PHP's own tokenizer, so a sample cannot be
// coloured differently from how it parses. CSS samples are shown plain.
$highlight = static function (string $code, string $language) use ($e): string {
    if ($language !== 'php') {
        return $e($code);
    }

    $keywords = ['public', 'private', 'protected', 'static', 'function', 'return', 'final', 'class', 'implements', 'use', 'new', 'fn', 'array', 'self', 'string', 'bool'];
    $tokens = token_get_all('<?php '.$code);
    array_shift($tokens);
    $html = '';

    foreach ($tokens as $index => $token) {
        if (is_string($token)) {
            $html .= $e($token);

            continue;
        }

        [$id, $text] = $token;
        $next = '';
        for ($i = $index + 1; isset($tokens[$i]); $i++) {
            $candidate = is_string($tokens[$i]) ? $tokens[$i] : $tokens[$i][1];
            if (trim($candidate) !== '') {
                $next = $candidate;
                break;
            }
        }

        $class = match (true) {
            $id === T_CONSTANT_ENCAPSED_STRING => 'c-s',
            $id === T_VARIABLE => 'c-v',
            $id === T_COMMENT => 'c-m',
            in_array(strtolower($text), $keywords, true) => 'c-k',
            $id === T_STRING && $next === '::' => 'c-c',
            $id === T_STRING && $next === '(' => 'c-f',
            $id === T_STRING && ctype_upper($text[0]) => 'c-c',
            default => null,
        };

        $html .= $class === null ? $e($text) : '<span class="'.$class.'">'.$e($text).'</span>';
    }

    return $html;
};

$installBlock = static function () use ($e, $t, $installCopy): void { ?>
                    <div class="install-snippet">
                        <div class="install-lines" aria-label="<?= $e($t('Install commands')) ?>">
                            <code><span class="prompt" aria-hidden="true">$</span> composer require nyoncode/wire-suite</code>
                            <code><span class="prompt" aria-hidden="true">$</span> php artisan wire:install</code>
                        </div>
                        <button class="install-copy" type="button" data-copy-text="<?= $e($installCopy) ?>" aria-label="<?= $e($t('Copy code')) ?>">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
                            <span><?= $e($t('Copy')) ?></span>
                        </button>
                    </div>
<?php };

// A screenshot in browser chrome, so a whole screen reads as an application.
$shot = static function (string $image, string $alt, string $address = '') use ($e): void { ?>
                        <figure class="browser-frame">
                            <div class="browser-bar" aria-hidden="true"><span></span><span></span><span></span><?php if ($address !== '') { ?><em><?= $e($address) ?></em><?php } ?></div>
                            <img src="<?= $e($image) ?>" alt="<?= $e($alt) ?>" loading="lazy">
                        </figure>
<?php };

$githubIcon = '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 .5a11.5 11.5 0 0 0-3.64 22.41c.58.1.79-.25.79-.56v-2c-3.2.7-3.87-1.37-3.87-1.37-.53-1.33-1.28-1.69-1.28-1.69-1.05-.72.08-.7.08-.7 1.16.08 1.77 1.19 1.77 1.19 1.03 1.77 2.7 1.26 3.36.96.1-.75.4-1.26.73-1.55-2.55-.29-5.24-1.28-5.24-5.69 0-1.26.45-2.29 1.19-3.1-.12-.29-.52-1.46.11-3.05 0 0 .97-.31 3.17 1.18a11 11 0 0 1 5.77 0c2.2-1.49 3.17-1.18 3.17-1.18.63 1.59.23 2.76.11 3.05.74.81 1.19 1.84 1.19 3.1 0 4.42-2.7 5.39-5.26 5.68.41.36.78 1.06.78 2.14v3.17c0 .31.21.67.8.56A11.5 11.5 0 0 0 12 .5Z"/></svg>';

$features = [
    [
        'eyebrow' => 'Resources',
        'title' => 'One class per entity. Four screens and their routes.',
        'copy' => 'A resource names the model, the pages that render it and the table, form and detail it shows. The list, create, edit and detail screens, their URLs and the sidebar entry all come from that one class.',
        'uses' => ['DescribesResource', 'ListPage', 'RoutePage', 'ListTab', 'TransitionAction', 'make:wire-resource'],
        'code' => <<<'PHP'
final class InvoiceResource implements
    DescribesResource, ProvidesPages, ProvidesResourceTable
{
    use DescribesRecords;

    public static function pages(): array
    {
        return [
            'index' => ListInvoices::class,
            'create' => CreateInvoice::class,
            'view' => ViewInvoice::class,
            'edit' => RoutePage::make(EditInvoice::class)
                ->permission('invoices.update'),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('number')->searchable()->sortable(),
                TextColumn::make('customer')->searchable(),
                BadgeColumn::make('status'),
                TextColumn::make('issued_at')->dateTime('d.m.Y'),
            ])
            ->actions([
                TransitionAction::to(InvoiceStatus::Paid)
                    ->workflow(self::workflow()),
                TransitionAction::to(InvoiceStatus::Overdue)
                    ->workflow(self::workflow()),
            ]);
    }
}
PHP,
        'language' => 'php',
        'file' => 'InvoiceResource.php',
        'points' => [
            'Tabs above the list narrow the query and show a count per tab.',
            'State changes are actions that follow a workflow — only the allowed next states appear on each row.',
            'A permission on a page becomes route middleware, checked by Laravel’s Gate.',
            'php artisan make:wire-resource writes the resource and its pages for you.',
        ],
        'image' => 'assets/previews/landing-invoices.png',
        'address' => '/admin/invoices',
        'alt' => 'The invoices list page with tabs, search and workflow actions',
        'href' => 'panels/resources',
    ],
    [
        'eyebrow' => 'Forms',
        'title' => 'Forms you declare, not assemble.',
        'copy' => 'The same schema drives create and edit: labels, validation, defaults and saving are derived from the fields. More than thirty field types ship with the package, from a text input to a rich editor wired to the media library.',
        'uses' => ['Form', 'TextInput', 'Select', 'DateTimePicker', 'MediaField', 'TiptapEditor', 'Repeater', 'Wizard'],
        'code' => <<<'PHP'
public function form(Form $form): Form
{
    return $form->schema([
        TextInput::make('number')->required(),
        TextInput::make('customer')->required(),
        Select::make('status')->options([
            'draft' => 'Draft',
            'sent' => 'Sent',
            'paid' => 'Paid',
            'overdue' => 'Overdue',
        ])->required()->default('draft'),
        DateTimePicker::make('issued_at'),
        MediaField::make('attachments')->multiple(),
        TiptapEditor::make('notes')->withImages(),
    ]);
}
PHP,
        'language' => 'php',
        'file' => 'InvoiceResource.php',
        'points' => [
            'Laravel validation rules, run on the server and shown under each field.',
            'Repeaters, block builders, tabs and multi-step wizards from the same schema.',
            'Reactive fields that show, hide or fill each other as the user types.',
            'A warning before leaving a page with unsaved changes.',
        ],
        'image' => 'assets/previews/landing-invoice-form.png',
        'address' => '/admin/invoices/create',
        'alt' => 'The create-invoice form with a select, a date picker, a media field and a rich editor',
        'href' => 'forms/overview',
    ],
    [
        'eyebrow' => 'Record pages',
        'title' => 'A detail page with its related records under it.',
        'copy' => 'The detail page reads the record through an infolist and lists its relationships below it as full tables — searchable, paginated and with their own actions. A history tab sits next to it.',
        'uses' => ['ViewPage', 'Infolist', 'TextEntry', 'RelationManager'],
        'code' => <<<'PHP'
public function infolist(Infolist $infolist): Infolist
{
    return $infolist->schema([
        TextEntry::make('number'),
        TextEntry::make('customer'),
        TextEntry::make('status')->badge(),
        TextEntry::make('issued_at')->dateTime('d.m.Y'),
    ]);
}

public function relationManagers(): array
{
    return [InvoiceItemsRelationManager::class];
}
PHP,
        'language' => 'php',
        'file' => 'InvoiceResource.php',
        'points' => [
            'Text, badge, icon, color, key-value and repeatable entries.',
            'A relation manager is an ordinary table scoped to the owner record.',
            'Header actions beside the title, such as sending a reminder.',
        ],
        'image' => 'assets/previews/landing-invoice-view.png',
        'address' => '/admin/invoices/1',
        'alt' => 'An invoice detail page with its line items listed below',
        'href' => 'panels/pages',
    ],
    [
        'eyebrow' => 'Table gestures',
        'title' => 'Tables that behave like a desktop app.',
        'copy' => 'One switch turns on keyboard navigation, range selection, a drag sweep over the checkboxes, a right-click menu on every row and a ? overlay that lists the shortcuts. Bulk actions act on whatever the gestures selected.',
        'uses' => ['->gestures()', 'BulkAction', 'DeleteBulkAction', 'BadgeColumn'],
        'code' => <<<'PHP'
return $table
    ->gestures()
    ->columns([
        TextColumn::make('name')->searchable()->sortable(),
        BadgeColumn::make('status')->colors([
            'active' => 'success',
            'paused' => 'warning',
            'archived' => 'gray',
        ]),
        TextColumn::make('amount')->sortable(),
    ])
    ->selectable()
    ->bulkActions([
        BulkAction::make('activate')->icon('check')->color('success'),
        BulkAction::make('archive')
            ->icon('outline:archive-box')
            ->color('warning'),
        DeleteBulkAction::make(),
    ]);
PHP,
        'language' => 'php',
        'file' => 'OrdersTable.php',
        'points' => [
            'Arrow keys move between rows; Shift extends the range.',
            'A spreadsheet-style fill handle copies a value down editable cells.',
            'Each gesture can be turned off on its own.',
        ],
        'image' => 'assets/previews/landing-gestures.png',
        'address' => '',
        'alt' => 'A table with a keyboard-selected range, the bulk bar and the row menu open',
        'href' => 'table/gestures',
    ],
    [
        'eyebrow' => 'Inline editing',
        'title' => 'Edit in the cell. Lock what is closed.',
        'copy' => 'Text, select and toggle columns save straight from the table. A record that is cancelled, voided or archived stays in the list but stops being writable — and the server refuses the write, not only the interface.',
        'uses' => ['TextInputColumn', 'SelectColumn', 'ToggleColumn', '->rowInactive()'],
        'code' => <<<'PHP'
return $table
    ->columns([
        TextColumn::make('name'),
        TextInputColumn::make('email'),
        SelectColumn::make('role')->options([
            'admin' => 'Administrator',
            'editor' => 'Editor',
            'viewer' => 'Viewer',
        ]),
        ToggleColumn::make('is_active'),
    ])
    ->rowInactive(
        fn (User $record) => ! $record->is_active,
        fn (InactiveRow $row) => $row
            ->strikethrough()
            ->color('danger')
            ->selectable(false),
    );
PHP,
        'language' => 'php',
        'file' => 'UsersTable.php',
        'points' => [
            'Locked cells and column permissions are enforced again on the server, so a forged request cannot write to them.',
            'An inactive row can still offer the action that brings it back.',
            'With ->stackedOnMobile(), rows become cards on a phone instead of scrolling sideways.',
        ],
        'image' => 'assets/previews/landing-inline-edit.png',
        'address' => '',
        'alt' => 'A users table with editable cells and a struck-through inactive row',
        'href' => 'table/inactive-records',
    ],
    [
        'eyebrow' => 'Dashboards',
        'title' => 'Dashboards your users can rearrange.',
        'copy' => 'Stats with sparklines, bar and Chart.js charts, lists and progress widgets in a grid. Turn on customisation and each person can move, resize and hide widgets and save the layout.',
        'uses' => ['Dashboard', 'StatsOverviewWidget', 'Stat', 'BarChartWidget', 'ListWidget', 'ProgressWidget'],
        'code' => <<<'PHP'
StatsOverviewWidget::make()
    ->columnSpanFull()
    ->stats([
        Stat::make('Invoiced · 30 days', $this->money($current))
            ->description('+2 % vs previous 30 days')
            ->descriptionIcon('arrow-trending-up')
            ->color('success')
            ->chart($this->weekly($invoices)),
        Stat::make('Overdue', (string) $overdue->count())
            ->descriptionIcon('exclamation-triangle')
            ->color('danger'),
    ]);
PHP,
        'language' => 'php',
        'file' => 'OverviewDashboard.php',
        'points' => [
            'A dashboard is a class with a route and a sidebar entry of its own.',
            'Saved layouts per person, switched from the page header.',
        ],
        'image' => 'assets/previews/widgets-overview.png',
        'address' => '',
        'alt' => 'A dashboard of stats with sparklines and a chart widget',
        'href' => 'core/widgets/dashboards',
    ],
    [
        'eyebrow' => 'Theming',
        'title' => 'Dark mode included. Your brand without forking views.',
        'copy' => 'The admin follows the system theme and lets each person switch between light, dark and system. Colours, radii and fonts are tokens; elements carry stable data-wire hooks, so most restyling is a few lines of CSS.',
        'uses' => ['data-wire hooks', 'design tokens', 'theme scoped to the admin'],
        'code' => <<<'CSS'
/* resources/css/admin.css */
[data-wire="admin-sidebar"] {
    @apply bg-gray-50 dark:bg-gray-950;
}

[data-wire="admin-avatar"] {
    border-radius: 0;
}
CSS,
        'language' => 'css',
        'file' => 'admin.css',
        'points' => [
            'Ten levels of customisation, from one token to a published view.',
            'Each level says what it costs you at upgrade time.',
        ],
        'image' => 'assets/previews/landing-dashboard-dark.png',
        'address' => '/admin',
        'alt' => 'The same dashboard in dark mode',
        'href' => 'start/theming',
    ],
];

$modules = [
    ['name' => 'Sign-in', 'package' => 'wire-module-auth', 'href' => 'modules/auth', 'image' => 'assets/previews/auth-login.png', 'copy' => 'Login, registration, password reset, e-mail verification and two-factor over Laravel Fortify — with passkeys and one-time codes.'],
    ['name' => 'Users & roles', 'package' => 'wire-module-users', 'href' => 'modules/users', 'image' => 'assets/previews/landing-roles.png', 'copy' => 'User administration, roles with their permissions, and the signed-in person’s own profile.'],
    ['name' => 'Profile & security', 'package' => 'wire-module-users', 'href' => 'modules/teams-and-two-factor', 'image' => 'assets/previews/landing-profile.png', 'copy' => 'Name, photo and password, two-factor, passkeys and browser sessions — each card switched on when the application supports it.'],
    ['name' => 'Tenants', 'package' => 'wire-module-tenants', 'href' => 'modules/tenants', 'image' => 'assets/previews/landing-tenants.png', 'copy' => 'Companies over tenant zones — registration, a profile, invitations and member management.'],
    ['name' => 'Audit', 'package' => 'wire-module-audit', 'href' => 'modules/audit', 'image' => 'assets/previews/landing-audit.png', 'copy' => 'Who changed which record and when, with every field before and after.'],
    ['name' => 'Notifications', 'package' => 'wire-module-notifications', 'href' => 'modules/notifications', 'image' => 'assets/previews/landing-notifications.png', 'copy' => 'The history behind the notification bell — unread, read, and actions on each message.'],
    ['name' => 'Settings', 'package' => 'wire-module-settings', 'href' => 'modules/settings', 'image' => 'assets/previews/landing-settings.png', 'copy' => 'Typed application settings with storage, a cache and a screen to edit them.'],
    ['name' => 'Media', 'package' => 'wire-module-media', 'href' => 'modules/media', 'image' => 'assets/previews/landing-media.png', 'copy' => 'A media library with folders, uploads and previews — and a field that picks from it.'],
];

$layers = ['core', 'forms', 'table', 'sortable', 'panels', 'admin'];

$gates = [
    'Pest suites for every package, with PHPStan and Pint on every pull request.',
    'Tested against PHP 8.2 to 8.5 on Laravel 12 and 13.',
    'A clean-install gate: a fresh Laravel app, wire:install, sign in, open every page.',
    'Browser drivers that exercise the Alpine and Livewire behaviour in real Chrome.',
    'A coverage gate: every changed line has to be covered by a test.',
    'Documentation whose code examples are checked against the real classes.',
];
?>

            <section class="home-hero">
                <div class="home-hero-inner">
                    <span class="hero-badge"><span class="dot"></span> <?= $e($t('Open source · MIT licensed · Laravel & Livewire 4')) ?></span>
                    <h1><?= $t('The admin layer your <span class="grad">Laravel app</span> builds on.') ?></h1>
                    <p class="lead">
                        <?= $e($t('Tables, forms, resources and ready-made admin areas for Livewire — declared in fluent PHP, styled with Tailwind, and adopted one package at a time. Start with a single table, or set up the whole stack in two commands.')) ?>
                    </p>
                    <?php $installBlock(); ?>
                    <div class="hero-actions">
                        <a class="btn btn-primary" href="<?= $e($docLink('start/installation')) ?>"><?= $e($t('Get started')) ?> →</a>
                        <a class="btn btn-ghost" href="<?= $e($docLink('documentation')) ?>"><?= $e($t('Browse the docs')) ?></a>
                        <a class="btn btn-ghost btn-icon" href="<?= $e($repoUrl) ?>" rel="noopener"><?= $githubIcon ?> GitHub</a>
                    </div>
                    <ul class="hero-meta">
                        <li>PHP 8.2 – 8.5</li>
                        <li>Laravel 12 &amp; 13</li>
                        <li>Livewire 4</li>
                        <li>Tailwind CSS</li>
                    </ul>
                </div>
                <div class="hero-shot">
                    <?php $shot('assets/previews/landing-dashboard.png', $t('The WireStack admin: a dashboard inside the sidebar shell'), '/admin'); ?>
                </div>
            </section>

            <section class="home-section">
                <div class="section-intro">
                    <p class="eyebrow"><?= $e($t('What you build with it')) ?></p>
                    <h2><?= $e($t('Every screen below is real — and so is the code beside it.')) ?></h2>
                    <p><?= $e($t('Each screenshot is captured from a running application, and each sample is the code that renders it. This is exactly what you will write.')) ?></p>
                </div>

                <?php foreach ($features as $index => $feature) { ?>
                    <article class="feature-row<?= $index % 2 === 1 ? ' is-flipped' : '' ?>">
                        <div class="feature-row-copy">
                            <p class="eyebrow"><?= $e($t($feature['eyebrow'])) ?></p>
                            <h3><?= $e($t($feature['title'])) ?></h3>
                            <p class="feature-row-lead"><?= $e($t($feature['copy'])) ?></p>
                            <ul class="feature-points">
                                <?php foreach ($feature['points'] as $point) { ?>
                                    <li><?= $e($t($point)) ?></li>
                                <?php } ?>
                            </ul>
                            <div class="feature-uses">
                                <span><?= $e($t('You will use')) ?></span>
                                <?php foreach ($feature['uses'] as $use) { ?>
                                    <code><?= $e($use) ?></code>
                                <?php } ?>
                            </div>
                            <a class="feature-link" href="<?= $e($docLink($feature['href'])) ?>"><?= $e($t('Read the guide')) ?> →</a>
                        </div>
                        <div class="feature-code">
                            <div class="window-bar" aria-hidden="true"><span></span><span></span><span></span><em><?= $e($feature['file']) ?></em></div>
                            <pre><code><?= $highlight($feature['code'], $feature['language']) ?></code></pre>
                        </div>
                        <div class="feature-row-shot">
                            <?php $shot($feature['image'], $t($feature['alt']), $feature['address']); ?>
                        </div>
                    </article>
                <?php } ?>
            </section>

            <section class="home-section">
                <div class="section-intro">
                    <p class="eyebrow"><?= $e($t('Ready-made areas')) ?></p>
                    <h2><?= $e($t('Skip the screens every admin needs.')) ?></h2>
                    <p><?= $e($t('Seven areas ship as their own Composer packages, built from the same tables and forms you use. Install the ones you need; each can be taken back out.')) ?></p>
                </div>

                <div class="module-grid">
                    <?php foreach ($modules as $module) { ?>
                        <a class="module-card" href="<?= $e($docLink($module['href'])) ?>">
                            <div class="module-card-image">
                                <img src="<?= $e($module['image']) ?>" alt="<?= $e($t($module['name'])) ?>" loading="lazy">
                            </div>
                            <div class="module-card-copy">
                                <strong><?= $e($t($module['name'])) ?></strong>
                                <code><?= $e($module['package']) ?></code>
                                <p><?= $e($t($module['copy'])) ?></p>
                            </div>
                        </a>
                    <?php } ?>
                </div>
            </section>

            <section class="home-section">
                <div class="section-intro">
                    <p class="eyebrow"><?= $e($t('The stack')) ?></p>
                    <h2><?= $e($t('Six layers. Take only what you need.')) ?></h2>
                    <p><?= $e($t('Each package builds on the one below it and installs on its own. Dependencies only point down, so a lower layer never drags in a higher one.')) ?></p>
                </div>

                <ol class="layer-chain" aria-label="<?= $e($t('Package layers, from the base up')) ?>">
                    <?php foreach ($layers as $layer) { ?>
                        <li><code>wire-<?= $e($layer) ?></code></li>
                    <?php } ?>
                </ol>

                <div class="feature-grid">
                    <?php foreach ($cards as $card) { ?>
                        <article class="feature-card">
                            <a href="<?= $e($card['href']) ?>">
                                <div class="feature-image">
                                    <img src="<?= $e($card['image']) ?>" alt="<?= $e($card['title'].' preview') ?>" loading="lazy">
                                </div>
                                <div class="feature-copy">
                                    <h3><?= $e($t($card['title'])) ?> <span class="arrow">→</span></h3>
                                    <p><?= $e($t($card['copy'])) ?></p>
                                </div>
                            </a>
                        </article>
                    <?php } ?>
                </div>
            </section>

            <section class="home-section">
                <div class="section-intro">
                    <p class="eyebrow"><?= $e($t('More components')) ?></p>
                    <h2><?= $e($t('Captured from the runtime, not mocked up.')) ?></h2>
                    <p><?= $e($t('Sub-rows, summaries, repeaters, widgets and notifications — each one a page in the docs with its full API.')) ?></p>
                </div>

                <div class="preview-grid preview-grid-3">
                    <?php foreach ($galleryCards as $card) { ?>
                        <article class="preview-card">
                            <a href="<?= $e($card['href']) ?>">
                                <figure class="preview-card-image">
                                    <img src="<?= $e($card['image']) ?>" alt="<?= $e($card['title'].' preview') ?>" loading="lazy">
                                </figure>
                                <div class="preview-card-copy">
                                    <strong><?= $e($t($card['title'])) ?></strong>
                                    <p><?= $e($t($card['copy'])) ?></p>
                                </div>
                            </a>
                        </article>
                    <?php } ?>
                </div>
            </section>

            <section class="home-section">
                <div class="quality">
                    <div class="quality-intro">
                        <p class="eyebrow"><?= $e($t('Engineered to be relied on')) ?></p>
                        <h2><?= $e($t('Every change passes the same gates.')) ?></h2>
                        <p><?= $e($t('An admin is the part of an application nobody wants to babysit. These checks run in CI before anything is released.')) ?></p>
                        <p class="quality-boost">
                            <?= $e($t('Working with an AI agent? Wire Boost gives Claude Code, Cursor, Copilot and others an MCP server and guidelines for this stack, so they read your real tables and forms instead of guessing.')) ?>
                            <a href="<?= $e($docLink('boost/overview')) ?>"><?= $e($t('Wire Boost')) ?> →</a>
                        </p>
                    </div>
                    <ul class="gate-list">
                        <?php foreach ($gates as $gate) { ?>
                            <li><?= $e($t($gate)) ?></li>
                        <?php } ?>
                    </ul>
                </div>
            </section>

            <section class="home-section">
                <div class="cta-band">
                    <h2><?= $e($t('Two commands to a working admin.')) ?></h2>
                    <p><?= $e($t('Install the suite into a fresh Laravel application, pick the parts you want, and sign in.')) ?></p>
                    <?php $installBlock(); ?>
                    <div class="hero-actions">
                        <a class="btn btn-primary" href="<?= $e($docLink('start/installation')) ?>"><?= $e($t('Read the installation guide')) ?> →</a>
                        <a class="btn btn-ghost" href="<?= $e($docLink('start/getting-started')) ?>"><?= $e($t('Add it to an existing app')) ?></a>
                    </div>
                </div>
            </section>

            <footer class="site-footer">
                <div class="site-footer-inner">
                    <span>© <?= date('Y') ?> WireStack · <?= $e($t('Open source under the MIT licence.')) ?></span>
                    <a href="<?= $e($repoUrl) ?>" rel="noopener">GitHub</a>
                </div>
            </footer>
        </main>
    </div>
</body>
</html>
