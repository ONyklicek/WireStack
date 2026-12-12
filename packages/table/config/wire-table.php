<?php

declare(strict_types=1);
use NyonCode\WireCore\Foundation\Preferences\Drivers\DatabasePreferenceDriver;
use NyonCode\WireCore\Foundation\Preferences\Drivers\NullPreferenceDriver;
use NyonCode\WireCore\Foundation\Preferences\Drivers\SessionPreferenceDriver;

return [

    /*
    |--------------------------------------------------------------------------
    | Default Table Settings
    |--------------------------------------------------------------------------
    */
    'defaults' => [
        'per_page' => 10,
        'per_page_options' => [10, 25, 50, 100],
        'searchable' => true,
        'sortable' => true,
        'hoverable' => true,
        'striped' => false,

        /*
        | Table::performanceMode() for every table: no transitions inside the
        | table, and each body row painted on its own compositing layer, so a
        | focus change on a wide editable grid repaints one row instead of the
        | whole table. Off by default. A per-table performanceMode() wins.
        */
        'performance_mode' => false,

        /*
        | The desktop gesture layer: keyboard grid navigation, Shift-ranges, the
        | drag sweep down the checkbox column, the right-click row menu, the `?`
        | shortcut help and the fill handle.
        |
        | null keeps the shipped default, where the two loudest — keyboard
        | navigation and the drag sweep — are OFF until a table asks with
        | Table::gestures(). Set true to make every table an application, false
        | to allow nothing at all, or list capabilities to mix:
        |
        |   'gestures' => ['keyboard' => true, 'drag_select' => false],
        |
        | A per-table gestures() always wins over this.
        */
        'gestures' => null,

        /*
        | A table stacked on mobile is two renderings of every record — the table
        | and a card each — of which CSS shows one. With this on, a request that
        | carries the `wire_viewport` cookie (written by the table's viewport
        | script) gets only the half that browser shows; one without it still
        | gets both. Crossing the breakpoint re-renders the table once. Turn it
        | off per table with Table::renderVisibleLayoutOnly(false).
        */
        'visible_layout_only' => true,

        /*
        | Rows that carry no Livewire attribute but their own keys: a row's
        | action buttons, menu items and record link carry what their call is
        | about as data, sealed for the table, and the table's listener makes it. Livewire's start-up no longer
        | grows with the square of the rows. The requests are the same; the
        | markup is not, so it is off unless asked for. Per table:
        | Table::leanRows().
        */
        'lean_rows' => env('WIRE_TABLE_LEAN_ROWS', false),

        /*
        | What a record marked inactive with Table::rowInactive() looks like and
        | what it still permits, project-wide. null keeps the shipped defaults:
        | the row is dimmed and tinted gray but not struck through, and inline
        | editing is locked (refused server-side too) while its actions, its
        | checkbox and a record click stay live.
        |
        |   'inactive_rows' => [
        |       'strikethrough' => true,     // strike the row's text
        |       'dim' => true,               // mute it
        |       'color' => 'danger',         // tint it through the row-tint owner
        |       'editing' => false,          // inline editing on an inactive row
        |       'selectable' => true,        // may it be ticked
        |       'actions' => true,           // are its row actions operable
        |   ],
        |
        | A per-table rowInactive(..., fn (InactiveRow $row) => ...) always wins
        | over this.
        */
        'inactive_rows' => null,

        /*
        | Where a column's header filter lives. 'row' (the default) draws a
        | second header row with every filter always open; 'popover' puts a
        | funnel beside each filterable column's label that opens the filter —
        | the operator picker, the value and "Clear" — in a panel of its own (a
        | bottom sheet on a phone), and marks the column while it is filtered.
        | Per table: Table::columnFilterLayout(ColumnFilterLayout::Popover).
        */
        'column_filter_layout' => env('WIRE_TABLE_COLUMN_FILTER_LAYOUT', 'row'),

        /*
        | Where the bulk bar sits on a phone (below `sm`). false (the default)
        | keeps it above the rows, as on a wider screen. true pins it to the
        | bottom edge, where the thumb is — over the rows, and over a bottom
        | navigation bar of the application's own unless the application lifts
        | it with the `--wire-table-bulk-bar-offset` CSS variable.
        | Per table: Table::bulkBarAtBottomOnMobile().
        */
        'bulk_bar_at_bottom_on_mobile' => env('WIRE_TABLE_BULK_BAR_AT_BOTTOM_ON_MOBILE', false),

        /*
        | Where the filter panel (Table::filters()) is drawn: 'dropdown' behind
        | the toolbar's Filters button (the default), 'above' always open above
        | the rows, or 'above_collapsible' above the rows behind a toggle.
        | Per table: Table::filtersLayout(FiltersLayout::AboveContent).
        */
        'filters_layout' => env('WIRE_TABLE_FILTERS_LAYOUT', 'dropdown'),

        /*
        | Apply the filter panel only when the user presses Apply, instead of on
        | every change. Per table: Table::deferFilters().
        */
        'defer_filters' => env('WIRE_TABLE_DEFER_FILTERS', false),

        /*
        | How long a select filter's option counts (SelectFilter::withCounts(),
        | optionsFromColumn()) are kept, in seconds. A write through the table —
        | an inline edit, an action — retires them at once; this bounds how long
        | a write made anywhere else goes unseen. 0 counts on every request.
        | A table with cacheQuery() keeps them as long as its rows.
        */
        'facet_cache_ttl' => env('WIRE_TABLE_FACET_CACHE_TTL', 60),
    ],

    /*
    |--------------------------------------------------------------------------
    | TextInputColumn
    |--------------------------------------------------------------------------
    */
    'text_input' => [
        'save_on_blur' => true,
        'save_on_enter' => true,
        'live_validation' => false,
        'live_debounce' => 500,
    ],

    /*
    |--------------------------------------------------------------------------
    | Notification Driver
    |--------------------------------------------------------------------------
    |
    | Default notification driver class.
    | Built-in options:
    |   - \NyonCode\WireCore\Notifications\Drivers\SessionDriver::class
    |   - \NyonCode\WireCore\Notifications\Drivers\LivewireEventDriver::class
    |   - \NyonCode\WireCore\Notifications\Drivers\FlasherDriver::class
    |
    */
    /*
    |--------------------------------------------------------------------------
    | Export
    |--------------------------------------------------------------------------
    |
    | The most rows a PDF export renders. A PDF cannot stream — its layout
    | needs every row at once — so past this the export refuses and says to
    | use CSV or a spreadsheet, which stream any size.
    |
    */
    'export' => [
        'pdf_max_rows' => env('WIRE_TABLE_PDF_MAX_ROWS', 5000),

        // The most rows one download writes. Past it the export is queued —
        // the file lands on a disk and a notification says where — or, for a
        // host a worker cannot rebuild, refused with the count and the limit.
        // An export of 100 000 rows took 60 s in a request; past PHP's time
        // limit the file was cut off mid-row after a 200. null = no limit.
        'max_rows' => env('WIRE_TABLE_EXPORT_MAX_ROWS', 10000),

        // The route a browser downloads the file from, streamed, instead of
        // the file travelling base64-encoded inside the Livewire response.
        // Placed like every route group: `Route::wire('exports')`, or an
        // `exports` entry of wire-core.routes.groups. While `automatic` is on,
        // an application that places it nowhere gets it under `prefix`.
        'route' => [
            'automatic' => env('WIRE_TABLE_EXPORT_ROUTE', true),
            'prefix' => 'wire-exports',
            'middleware' => ['web'],
        ],
    ],

    'notification_driver' => null, // null = the driver wire-core.notifications.default names

    /*
    |--------------------------------------------------------------------------
    | Per-user Table Preferences
    |--------------------------------------------------------------------------
    |
    | Where a table remembers each user's column layout when it opts in with
    | Table::rememberColumns('key'). 'default' is used for signed-in users,
    | 'guest' for unauthenticated visitors (so a database-backed default can
    | still fall back to per-session memory for guests).
    |
    | Built-in drivers:
    |   - null     : do not persist (column toggles last only for the request)
    |   - session  : store in the session (no migration needed)
    |   - database : store in the `wire_preferences` table (publish + run the
    |                migration: vendor:publish --tag="wire-core::migrations")
    |
    | Point an alias at your own class to use a custom store.
    |
    */
    'preferences' => [
        'default' => env('WIRE_TABLE_PREFERENCES_DRIVER', 'null'),
        'guest' => env('WIRE_TABLE_PREFERENCES_GUEST_DRIVER', 'session'),
        'drivers' => [
            'null' => NullPreferenceDriver::class,
            'session' => SessionPreferenceDriver::class,
            'database' => DatabasePreferenceDriver::class,
        ],
    ],

];
