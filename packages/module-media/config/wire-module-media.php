<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Where Files Live
    |--------------------------------------------------------------------------
    |
    | The disk is stored on every row as well, because it is part of a file's
    | address: changing this moves new uploads and leaves the old ones readable.
    |
    */
    'disk' => env('WIRE_MEDIA_DISK', 'public'),

    'directory' => env('WIRE_MEDIA_DIRECTORY', 'media'),

    'table' => env('WIRE_MEDIA_TABLE', 'wire_media'),

    'folders_table' => env('WIRE_MEDIA_FOLDERS_TABLE', 'wire_media_folders'),

    /*
    |--------------------------------------------------------------------------
    | What May Be Uploaded
    |--------------------------------------------------------------------------
    |
    | An empty list accepts anything the application's own validation allows.
    | Size is in kilobytes, the unit Laravel's rules use.
    |
    */
    'accepts' => [],

    /*
    | Refused whatever `accepts` says: types a browser runs rather than shows.
    | On the default `public` disk a stored file is served from the
    | application's own origin, so an HTML page or an SVG carrying a script
    | would run with the session of whoever opened its link. Entries are read
    | like `accepts` — a MIME type when it has a slash, an extension otherwise —
    | and are matched against the name and against what the bytes turn out to
    | be. Empty the list only for a library that serves its files from another
    | origin, or only through the download route.
    */
    'refuses' => [
        'html', 'htm', 'shtml', 'xhtml', 'xht', 'mht', 'mhtml',
        'svg', 'svgz', 'xml', 'xsl', 'xslt',
        'js', 'mjs', 'php', 'phtml', 'phar',
        'text/html', 'application/xhtml+xml', 'image/svg+xml', 'text/xml', 'application/xml',
        'text/javascript', 'application/javascript', 'application/x-httpd-php',
    ],

    'max_size' => env('WIRE_MEDIA_MAX_SIZE', 10240),

    /*
    |--------------------------------------------------------------------------
    | Serving Private Files
    |--------------------------------------------------------------------------
    |
    | A `public` disk answers its own URL and the browser fetches the file
    | directly — the fastest thing that can happen, and untouched by this. A
    | private disk has no such URL, and without a route the library can only show
    | blank tiles.
    |
    | The route is a group the application places, like every other:
    | `Route::wire('media')` in routes/web.php (the installer writes it) or a
    | `media` entry of `wire-core.routes.groups`, which starts from the prefix
    | and middleware below. The middleware is the application's: this ships
    | `web` and `auth` because a file behind a private disk is a file somebody
    | meant to be behind a login, and it is checked against the Media policy
    | as well, if one is registered.
    |
    | `automatic` places the group for an application that has not placed it
    | itself, so the route an installation always had is still there after an
    | upgrade. Placing it yourself turns this off; so does setting it false.
    |
    */
    'route' => [
        'enabled' => env('WIRE_MEDIA_ROUTE', true),

        'prefix' => env('WIRE_MEDIA_ROUTE_PREFIX', 'wire-media'),

        'middleware' => ['web', 'auth'],

        'automatic' => env('WIRE_MEDIA_ROUTE_AUTOMATIC', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Thumbnails
    |--------------------------------------------------------------------------
    |
    | A scaled copy made on upload, so a grid of a hundred files is not a
    | hundred full-size photographs. `width` is the longest edge in pixels; an
    | image already smaller than that is copied rather than enlarged.
    |
    | Switched off, or on a server without GD, every preview falls back to the
    | original and the library works exactly as it did — slower to load, and
    | nothing else.
    |
    */
    'thumbnails' => [
        'enabled' => env('WIRE_MEDIA_THUMBNAILS', true),

        'width' => env('WIRE_MEDIA_THUMBNAIL_WIDTH', 400),

        /*
         * The other sizes to make, by name. `width` above is the **tile** and
         * stays exactly what it was; these are the ones that were missing.
         *
         * One 400-pixel copy used to serve a 32-pixel row, a grid tile and a
         * detail preview — two of those three paying for pixels they throw
         * away, on every screen of the library.
         *
         * Remove a name and nothing asks for it: a view whose size is missing
         * falls back to the tile and then to the original, exactly as it always
         * did. Add one and `wire-module-media:thumbnails --size=<name>` fills it
         * in without remaking anything else.
         */
        'sizes' => [
            'row' => env('WIRE_MEDIA_THUMBNAIL_ROW', 96),
            'preview' => env('WIRE_MEDIA_THUMBNAIL_PREVIEW', 1200),
        ],

        'directory' => env('WIRE_MEDIA_THUMBNAIL_DIRECTORY', 'thumbnails'),

        /*
         * Make them on a queue rather than in the request that uploaded the
         * file. Off by default, because a queue that is not being worked would
         * mean thumbnails that never appear — which is worse than an upload that
         * takes a moment. Turn it on where a worker is actually running: a large
         * photograph is seconds of resizing, and it is seconds the person who
         * dropped it spends watching a spinner.
         *
         * `true` uses the default queue; a string names one.
         */
        'queue' => env('WIRE_MEDIA_THUMBNAIL_QUEUE', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Tenancy
    |--------------------------------------------------------------------------
    |
    | Read only while `wire-core.tenancy.enabled` is on; an application without
    | tenancy never reaches it. On, every file and folder belongs to the tenant
    | it was created in: the library, the picker, the form field, the file
    | route and the console all answer for the current tenant only.
    |
    | `auto` scopes once the tenant column is migrated
    | (`php artisan migrate` after upgrading), so an installation that has not
    | run it yet keeps working as it did. `true` scopes regardless — a missing
    | column is then an error rather than a shared library. `false` keeps one
    | library shared by every tenant.
    |
    */
    'tenancy' => env('WIRE_MEDIA_TENANCY', 'auto'),

    'navigation' => [
        'group' => 'content',
        'label' => null,
        'icon' => 'outline:photo',
        'sort' => 80,
    ],

];
