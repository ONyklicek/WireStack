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
         *
         * A number is the longest edge, ratio kept. A box —
         * `['width' => 800, 'height' => 450]` — is a copy of exactly that
         * ratio, cut from the original around the focal point a person set on
         * it (the centre where nobody did) and remade when the point moves.
         */
        'sizes' => [
            'row' => env('WIRE_MEDIA_THUMBNAIL_ROW', 96),
            'preview' => env('WIRE_MEDIA_THUMBNAIL_PREVIEW', 1200),
            // 'card' => ['width' => 800, 'height' => 450],
        ],

        /*
         * An AVIF copy beside every WebP one, offered first by
         * `$media->picture()` to the browsers that take it.
         *
         * Off by default, and on purpose: AVIF is a smaller file and a far
         * slower one to make — several times the work of the WebP copy, on
         * every upload and every backfill — so an upgrade must not turn it on
         * behind anybody's back. Where the server cannot encode it (GD built
         * without libavif) the WebP copies are made as ever and one warning per
         * process says why. Run `php artisan migrate` before turning this on,
         * then `wire-module-media:thumbnails` for the files already there.
         */
        'avif' => env('WIRE_MEDIA_AVIF', false),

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

        /*
         * The visibility every copy is written with. Null writes each with its
         * original's — a thumbnail of a private file is as private as the file
         * — and where the disk keeps none (a bucket with ACLs switched off),
         * with the disk's default.
         */
        'visibility' => env('WIRE_MEDIA_THUMBNAIL_VISIBILITY'),

        /*
         * Widths for a `srcset` in width descriptors (`… 640w, … 1280w`), for a
         * page that draws a picture at a width it decides — a hero, an article
         * image — rather than at one of the sizes above.
         *
         * `widths` is made of every image; `conversions` gives one size its own
         * list, which `$media->widthSrcset('preview')` then offers instead. A
         * width wider than the original is never made: it is capped to the
         * original's own width. Empty — the default — makes nothing, and every
         * srcset stays the `1x`/`2x` one it always was.
         *
         * Run `php artisan migrate` before turning this on, then
         * `wire-module-media:thumbnails --widths` for the files already there.
         */
        'responsive' => [
            'widths' => env('WIRE_MEDIA_WIDTHS', []),

            'conversions' => [
                // 'preview' => [480, 960, 1440],
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Addresses Of Private Files
    |--------------------------------------------------------------------------
    |
    | A file on a disk with no `url` of its own is served through the route
    | above. `temporary` hands out a signed, expiring address straight to the
    | disk instead, where the disk can sign one (S3, a local disk that serves
    | its files) — no request through the application for every image. Only
    | inside the file's own tenant and past the Media policy, because whoever
    | holds the address can fetch the file until it expires; everywhere else,
    | the route.
    |
    | `expiry` is in minutes. An address lasts between one and two of them and
    | stays the same within a window, so a browser can cache what it fetched.
    |
    */
    'urls' => [
        'temporary' => env('WIRE_MEDIA_TEMPORARY_URLS', false),

        'expiry' => env('WIRE_MEDIA_TEMPORARY_URL_EXPIRY', 60),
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
