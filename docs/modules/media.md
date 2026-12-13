---
order: 80
summary: A media library — uploads become rows, deleting a row deletes the file, and previews come from the disk it was stored on.
---

# The Media Module

Upload, find, delete. The row and the file are one thing: deleting the record
deletes the file, because a library that leaves orphans behind fills a disk
nobody is looking at.

```bash
composer require nyoncode/wire-module-media
php artisan wire-module-media:install
php artisan migrate
php artisan storage:link
```

## How It Works

**The disk is stored on every row.** It is part of a file's address — the same
path means different files on `public` and `s3` — so changing the configured disk
moves new uploads and leaves the old rows readable.

**Metadata is read from the disk, not from the browser.** The mime type and the
size are what the stored file actually is; what an upload claimed about itself is
a claim.

**The row is written at the persistence step**, through the form's `using()`
seam. That is not an implementation detail you can ignore if you extend this: the
file fields dehydrate *after* `mutateDataBeforeSave()`, so anything reading
`path` earlier gets the temporary upload rather than the stored file.

**Editing an image produces a new file by default.** Replacing the bytes under a
path other records already point at is how a library quietly changes what a
published page shows — so the ordinary outcome of the editor is a new row, and
the other one is behind a warning that names what it will break. See
[Editing an image](#editing-an-image).

## Configuration

```php
// config/wire-module-media.php
'disk' => 'public',                 // stored on every row too: changing it moves new uploads only [tl! focus]
'directory' => 'media',
'table' => 'wire_media',
'folders_table' => 'wire_media_folders',

'accepts' => [],                    // MIME types or extensions; empty accepts whatever your own rules do [tl! focus:start]
'refuses' => ['html', 'svg', 'js', 'php', 'text/html', /* … */], // refused whatever `accepts` says
'max_size' => 10240,                // kilobytes, the unit Laravel's rules use [tl! focus:end]

'route' => [
    'enabled' => true,              // the only way a private disk's files reach a browser
    'prefix' => 'wire-media',
    'middleware' => ['web', 'auth'],
    'automatic' => true,            // place the `media` route group until the application does
],

'thumbnails' => [
    'enabled' => true,
    'width' => 400,                 // the tile: the longest edge, never enlarged
    'sizes' => ['row' => 96, 'preview' => 1200], // a box too: 'card' => ['width' => 800, 'height' => 450]
    'avif' => false,                // an AVIF copy beside every WebP one, where the server can encode it
    'directory' => 'thumbnails',
    'queue' => false,               // true, or a queue name, where a worker is actually running
    'visibility' => null,           // null: each copy as private as its original
    'responsive' => [
        'widths' => [],             // e.g. [320, 640, 1280, 1920]: a srcset in widths; empty makes none
        'conversions' => [],        // one size's own list: ['preview' => [480, 960, 1440]]
    ],
],

'urls' => [
    'temporary' => false,           // a signed address straight to a private disk that can sign one
    'expiry' => 60,                 // minutes; the address lasts one to two of them
],

'tenancy' => 'auto',                // read only while wire-core tenancy is on; see Tenancy below

'navigation' => [
    'group' => 'content',
    'label' => null,                // null uses the module's own group heading
    'icon' => 'outline:photo',
    'sort' => 80,
],
```

Each block has a section of its own below: [Private Files and Who May See
Them](#private-files-and-who-may-see-them) for the route,
[Tenancy](#tenancy) for `tenancy`, [Thumbnails](#thumbnails) for the sizes
and the queue, [A box cut around the focal point](#a-box-cut-around-the-focal-point)
for a size with a fixed ratio, [AVIF beside WebP](#avif-beside-webp) for `avif`,
[Responsive widths](#responsive-widths) for `responsive`, and
[Signed addresses](#signed-addresses) for `urls`. Three keys have no section
because there is nothing more to them than the line above:

- **`accepts` and `max_size`** are the library's own upload rules. `accepts`
  empty means the library refuses nothing that your validation lets through —
  useful for a private library, and the wrong default for one anybody uploads to.
- **`refuses`** is refused whatever `accepts` says: the types a browser runs
  rather than shows, among them `html`, `htm`, `xhtml`, `mht`, `svg`, `svgz`, `xml`, `xsl`,
  `js`, `mjs`, `php`, `phtml`, `phar` and their MIME types. On the default
  `public` disk a stored file is served from your application's own origin, so an
  HTML page or an SVG carrying a script would run with the session of whoever
  opened its link. An entry is read like `accepts` — a MIME type when it has a
  slash, an extension otherwise — and is matched against the name the file
  arrived with, the type the browser claimed **and** the type its bytes turn out
  to be, so a page renamed `photo.png` is still refused. A refused upload fails
  with `wire-module-media::messages.refused_type`, and a file a form field had
  already stored in that request is deleted rather than left on the disk. A path
  is never deleted because a form's state named it: the create page takes only a
  fresh upload, and refuses a path the client wrote. Empty the list only for
  a library that serves its files from another origin, or only through the
  download route.
- **`table` and `folders_table`** name where rows live, for an application that
  already had a `media` table when this one arrived.

The wording is a published translation file and the markup a published view —
`wire-module-media::translations` and `…::views`, with what each costs in
[Theming → Localization](../start/theming.md#localization) and
[Overriding Views](../start/theming.md#overriding-views).

## Folders

A folder is **a row, not a directory**. Nothing on the disk moves when a file is
filed somewhere else, and that is the trade this makes on purpose: moving the
bytes would change the URL of a file a published page already links to, and a
tidier bucket is not worth a broken image on a live page. The disk layout stays
whatever `directory` says it is; the tree is what the library shows you.

```php
use NyonCode\WireModuleMedia\Models\MediaFolder;

$brand = MediaFolder::createIn(null, 'Brand');       // [tl! focus:3]
$logos = MediaFolder::createIn($brand, 'Logos');

$logos->moveTo(null);                                 // back out to the root
```

Each folder stores its **full path** rather than walking its parents, because a
breadcrumb is drawn on every screen of the library and walking is one query per
level. Renaming or moving a folder rewrites the paths below it, which is the cost
of that choice and the reason those two operations are the only ones that touch
more than one row.

Every refusal comes from the model, as a `MediaException` carrying a sentence
that says what it will not do and why:

| It refuses | Because |
| --- | --- |
| Two folders with one name beside each other | They cannot be told apart in a breadcrumb |
| Moving a folder into itself or its own subfolder | Nothing in that branch could be reached again |
| Deleting a folder that still holds anything | Deleting a folder must not be a way to lose files without being asked |

The screen catches those and raises a notification. It does not re-check any of
them — which is what keeps a console command, or your own code, getting the same
answer the screen does.

## The Library Screen

The index page is a file manager rather than a table: a folder tree on the left,
a grid or list on the right, and a breadcrumb that walks back out.

- **Drop files from the desktop** anywhere on the right-hand pane and they upload
  into the folder you are looking at. **Upload a whole folder** with the button
  beside the Upload one — the files are filed into the folder you are looking at,
  because a folder here is a row and inventing four of them from a directory
  somebody happened to drag is not a decision this screen should make quietly.
- **The tray** reports every file of a batch: stored, already here — with a link
  to the row the library kept — or refused, with the reason. It survives opening
  another folder, which is exactly what somebody does while a long batch is still
  going. "3 failed" in a toast is a sentence that makes the person who dropped
  forty photographs go and find the three themselves.
- **Drag a tile onto a folder** to file it there; drag a folder onto another to
  move the whole branch. A tile that is **part of the selection drags all of
  it**. A collapsed branch you hover over during a drag opens itself after a
  moment, and every rung of the **breadcrumb is a drop target** — which is how a
  file goes back up one level without hunting for its folder in the tree.
- **`⌘X` and `⌘V`** do the same thing without a mouse: cut the selection, open a
  folder, paste. A drag across a tree thirty folders deep is a gesture not
  everybody can make, and on a touch screen it is not a gesture at all.
- **The tree folds**, remembers what you left open, and carries a file count per
  folder from one grouped query.
- **Select** with the checkboxes for a bulk move or delete. The bar that appears
  stays at the bottom of the pane while the grid scrolls under it: a selection is
  made by scrolling through files, and a bar at the top is one you have to scroll
  back to. Deleting goes one row at a time on purpose — a mass delete would not
  fire the model event that removes the file, and the bytes would stay behind
  with no row pointing at them.
- **The list is a list**: sortable headers over name, kind, size, dimensions,
  folder and upload date. The headers set the same `sort` the toolbar and the URL
  use, so a sorted view is still something you can send to somebody, and the four
  words it used to hold still work in a link somebody bookmarked.
- **Rename** changes what the file is *listed* under, never where it is stored.
- **Set the focal point** of a picture in its details panel: click the part that
  must stay in view, nudge it with the arrow keys, or type the two numbers. The
  picker offers the same through the viewfinder button on every picture — see
  [A box cut around the focal point](#a-box-cut-around-the-focal-point).
- **Search looks through the whole library**, not the open folder. Searching only
  where you happen to be standing is how a file nobody remembers filing stays
  lost.

<!-- preview: landing-media -->

## Private Files and Who May See Them

A disk your application **publishes** — the one with a `url` in its
`filesystems.disks` entry — answers its own address and the browser fetches the
file directly. That is the fastest thing that can happen and nothing here touches
it.

A disk you do not publish has no such address, and the library used to answer
`null`: blank tiles, a missing download link, nothing saying why. Those files are
now streamed through the module's own route.

```php
'route' => [ // [tl! focus:4]
    'enabled' => true,
    'prefix' => 'wire-media',
    'middleware' => ['web', 'auth'],
    'automatic' => true,
],
```

**The route is a group your application places**, like every route group of the
framework — no service provider registers it. `php artisan wire:install` writes
it into `routes/web.php` in its *Media routes* step, under the prefix and
middleware the config names today, so the URLs stay what they were:

```php
// routes/web.php
Route::middleware(['web', 'auth'])->prefix('wire-media')->group(function () {
    Route::wire('media');                 // `show` and `download`, under fixed names
});
```

Or name it as a `media` entry of `wire-core.routes.groups`, which starts from
`wire-module-media.route.prefix` and `.middleware`. The route names are fixed
(`wire-media.show`, `wire-media.download`), because every file's URL is built
from them.

**The guard travels with the group.** `Route::wire('media')` puts
`wire-module-media.route.middleware`, without `web`, on both routes itself, so a
file stays exactly as private as the config says wherever the call sits — inside
a group that forgot `auth`, or outside every group. Set the key to `['web']` to
serve files to anyone with the link, or drop the guard where you place the group
with `without_middleware: ['auth']` ([the group's own guard](../panels/routing.md#the-groups-own-guard)).
The prefix is not carried the same way: a bare call answers `/{media}`, so keep
the `prefix()` around it.

**`automatic` keeps an upgraded application working.** Every installation before
the group existed had the route without asking for it, and would lose every
private file's URL the day it stopped being there. So while
`route.automatic` (`WIRE_MEDIA_ROUTE_AUTOMATIC`) is on — the default — an
application whose route file does not place `media` and whose config does not
name it gets the group placed for it, at the same address and under the same
names. Placing the group yourself, or naming it in `wire-core.routes.groups`
(`false` included), turns that off; so does setting it `false`.

**"Published" is the disk's `url` key, not what `Storage::url()` says.** Laravel
answers `/storage/{path}` for *any* local disk whether or not that address
resolves — a convenience for the `public` disk and a wrong guess for every other
one. Taking it at its word is how a private contract ends up linked from a page
as though it were public.

Switch the route off and an unpublished disk answers `null` again, deliberately:
a broken image is a better answer than a public URL for a file somebody meant to
keep private.

**The route is cached by version.** Every address the library builds carries the
row's version (`?v=…`), and the bytes under one version never change — replacing
them moves the version, and so the address. A request for the current version is
answered `Cache-Control: private, max-age=31536000, immutable`; one without it,
or for a version that has moved on, keeps the hour it always had. Both carry an
`ETag` and a `Last-Modified`, and a browser that already holds the copy gets a
`304` without a byte being read from the disk. `private` throughout, because a
shared cache holding the file would undo the policy check.

### Signed addresses

Streaming every image of a private S3 library through the application is a
request per picture. Where the disk can sign an address itself — S3, or a local
disk that serves its files — the library can hand that out instead:

```php
'urls' => [ // [tl! focus:3]
    'temporary' => true,    // WIRE_MEDIA_TEMPORARY_URLS
    'expiry' => 60,         // WIRE_MEDIA_TEMPORARY_URL_EXPIRY, minutes
],
```

`url()`, `previewUrl()` and `widthSrcset()` then answer in this order:

1. **A published disk** (one with a `url` key) — its own address, as before.
2. **A signed address**, when `temporary` is on, the disk can sign one, and the
   file may be handed out here: it belongs to the current tenant (see
   [Tenancy](#tenancy)) and the Media policy allows `view`. A signed address is
   good for whoever holds it until it expires, so it is only issued where the
   route would have served the file anyway.
3. **The route**, for everything else — a disk that cannot sign, another
   tenant's file however it was loaded, a console or a worker with no tenant —
   which asks the policy and the tenant again on every fetch.

The expiry is rounded to a window of `expiry` minutes and lasts one to two of
them, so the same file answers the same address for a while: an address that
changed on every render would be an image no browser caches. On S3 the address
also carries `ResponseCacheControl: private, max-age=…`, so the bucket answers
with the same instruction.

### A policy

Register one and it is obeyed everywhere at once — the screen, the picker, and
the route that streams the file:

```php
Gate::policy(NyonCode\WireModuleMedia\Models\Media::class, MediaPolicy::class);
```

The abilities are Laravel's own: `viewAny`, `view`, `create`, `update`, `delete`.
Every mutating method on the manager asks before it acts, rather than the view
hiding a button — a Livewire method is a public endpoint, and a hidden button is
not a check.

**The question carries the file.** `view`, `update`, `delete` and `replace` are
asked about a record, so the ordinary shape of a media policy works:

```php
public function delete(User $user, Media $media): bool
{
    return $media->uploaded_by === $user->id;
}
```

`viewAny` and `create` are asked about the class, because there is no record to
ask about yet. A selection is asked one row at a time: deleting ten files where
the policy refuses three deletes the other seven and says so once. The same
goes for what is only *shown*: the details panel and the rename box ask `view`
before they show a file's name (and the panel asks again on every render, since
it stays open while the answer can change), the picker asks `view` of each file
before it hands back its URL, and the keys of the open panel and the file being
renamed are locked, so the browser cannot point them at another row.

**The picker is a chooser, not the library.** The picker modal is rendered on
every page of the panel, so a form field can open it — which means its methods
are reachable from every page too. It refuses `update`, `delete` and `replace`
outright, whatever the policy says. `create` stays open: fetching the file you
came to pick is what it is for.

**With no policy registered, nothing is refused.** Laravel's gate denies an
ability nobody defined, so asking it unconditionally would have locked every
existing library out of its own files the moment it upgraded. Not writing a
policy is how an application says "this is not access-controlled", and that is
taken at face value.

## Tenancy

With [tenancy](../start/authorization.md#multi-tenancy) on, every file and
folder belongs to the company it was created in. Nothing is written for it in
your application: the module's own models use `BelongsToTenant`, so the scope
is wire-core's, the one your own tenant-owned models have.

**What it covers.** Every way into the library answers for the current tenant
only, because every one of them is an Eloquent query on those models:

- the library screen, its search, its folder tree and every action that takes a
  file's key — opening it, editing, renaming, moving, deleting;
- the picker, and what `MediaField` draws and saves;
- the de-duplication on upload: the same bytes uploaded in two companies are two
  rows, never the other company's row handed back;
- `HasMedia` — `attachMedia()` and `syncMedia()` skip a key the current tenant
  cannot see, including one written into rich text as `data-media-id`, so a
  record is never listed among another company's file's uses;
- a new file or folder is attributed to the current tenant. With tenancy on and
  no tenant entered, creating one throws rather than storing a row every scoped
  query would then hide;
- two companies may each have a folder called *Invoices*.

**The file route sits outside any tenant zone** — `/wire-media/{media}` is not
under `/app/{tenant}` — so it does not rely on the scope alone. Inside a tenant
(a request your resolver answers, or a zone the route is placed in) it is an
ordinary scoped lookup. Outside one it finds the file in its own company and
streams it — original, download or a named thumbnail — only to somebody
`HasTenants::canAccessTenant()` admits to that company, inside that company, so
the Media policy is asked there too. Anybody else, a file not yet assigned to a
company, and a company that is gone all get the same **404**, the answer a
tenant zone gives, so the route does not say which files exist. The URLs do not
change.

**The queue and the console.** A thumbnail made on a queue runs in the company
the upload happened in — queued work carries its tenant, and so does every job
`wire-module-media:thumbnails --queue` dispatches from inside a company's pass.
A [signed address](#signed-addresses) is only issued for a file of the current
company; any other gets the route, which checks again. The two commands run
in no tenant, where a scoped library is empty, so under tenancy they enter each
company in turn, or only those named:

```bash
php artisan wire-module-media:thumbnails                    # every company
php artisan wire-module-media:thumbnails --tenant=acme      # key or route key, repeatable
php artisan wire-module-media:usage --model="App\Models\Post" --tenant=acme
```

`usage` matches each record against its own company's library and syncs it in
that company's pass only, so the model it scans must say whose a record is: a
model using `BelongsToTenant` is read through its scope, any other is filtered
on its tenant column, and one with neither is refused rather than linked to
every company's files in turn.

**The switch.** `tenancy` is read only while `wire-core.tenancy.enabled` is on;
an application without tenancy never reaches it, reads no column and asks the
schema nothing.

| `WIRE_MEDIA_TENANCY` | With tenancy on |
| --- | --- |
| `auto` (default) | Scoped once the tenant column is migrated; before that, the library works as it did |
| `true` | Scoped regardless — a missing column is an error rather than a shared library |
| `false` | One library shared by every company |

**Upgrading an application that already has tenancy on.** Publish the new
migration (`php artisan vendor:publish --tag=wire-module-media-migrations`) and
run `php artisan migrate`. It adds a nullable `tenant_id` — the name `wire-core.tenancy.column` gives, and the
type of your tenant model's key — to both media tables, and makes a folder path
unique per company. From then on `auto` scopes, and the files already in the
library, which have no company, are hidden from every company until they are
given one — the fail-safe, never "visible to all". One command gives them one:

```bash
php artisan wire-module-media:assign-tenant --dry-run        # the plan, as a table; writes nothing
php artisan wire-module-media:assign-tenant                  # by usage only
php artisan wire-module-media:assign-tenant --tenant=acme    # and the rest to acme (key or route key)
```

- **Usage decides first.** A file attached to records — through `MediaField`,
  `HasMedia` or a picture inserted into rich text, the links
  [Where a file is used](#where-a-file-is-used) counts — whose records all
  belong to one company gets that company, whatever `--tenant` says. A record's
  company is its tenant column, read through its `BelongsToTenant` scope or off
  the column. A record of a model without that column, a record whose column is
  empty and a link to a record that is gone have no say.
- **`--tenant` assigns the rest** — every row, in a library nothing is attached
  in. Without it, those rows are listed and left.
- **A file used by records of several companies is never assigned**, with
  `--tenant` or without: either answer hides it from the other company's
  records. Each one is listed with the companies using it. Give each company its
  own copy — upload the file again inside each and point that company's records
  at it — or decide yourself:
  `Media::acrossAllTenants()->whereKey($id)->update(['tenant_id' => …])`.
- **A folder follows its files.** It gets a company when every file in it and in
  every folder below it has that one, counting what this run assigns. A folder
  holding files of several companies, or a file still without one, is listed
  and left. An empty folder follows its parent, or takes `--tenant` at the root.
  A folder under another company's folder, and a second folder at a path the
  company already has — the per-company unique index — are listed instead of
  failing on the index.

Only rows without a company are read, so a second run changes nothing it has
already done. It reads in chunks and writes each chunk in one transaction, past
the scope, and leaves `updated_at` — the version in every file URL — alone. While
tenancy is off, or the library is shared, it refuses to run.

An application whose library was meant to be shared sets
`WIRE_MEDIA_TENANCY=false` before migrating and keeps it as it was.

**Outside a tenant zone.** A tenant-scoped library opened where no tenant is
current — the admin zone, when the tenants live in a zone of their own — has
nothing to show and nowhere to store a new file. The library screen and the
picker say so instead of drawing an empty library: the library belongs to a
tenant, there is none on this page, and the two ways out — open it inside a
tenant zone, or set `WIRE_MEDIA_TENANCY=false` for one library shared by every
tenant. A `MediaField` shows the same notice in place of its button
(`isMissingTenant()`). An upload there — the drop zone, the picker, the create
page — is refused the way a file of the wrong type is, with
`wire-module-media::messages.no_tenant_upload` (under `file`, on the create page
under its field), before anything is stored; it is never the 500 the
attribution would throw. The file route is unchanged: outside the file's own company it
answers 404. The notices carry the hook names `media-no-tenant` and
`media-field-no-tenant`.

## Thumbnails

The grid used to load originals: a hundred files meant a hundred full-size
photographs, scaled down by the browser after paying for every byte. Now an
upload gets a scaled copy — one WebP, longest edge 400 pixels by default — and
the grid, the picker and the media field all show that instead. The detail panel
and the download link keep the original, which is never touched.

```php
'thumbnails' => [
    'enabled' => true,
    'width' => 400,       // the tile: the longest edge, ratio kept, small images not enlarged
    'directory' => 'thumbnails',

    'sizes' => [          // [tl! focus:3]
        'row' => 96,
        'preview' => 1200,
    ],
],
```

**One copy used to serve three surfaces.** A 32-pixel list row, a grid tile and a
detail preview all loaded the same 400-pixel WebP, and two of those three paid
for pixels they threw away on every screen of the library. Each surface now asks
for the size it actually draws, and a retina screen gets the next size up through
`srcset` — resolution descriptors, not widths, because a `sizes` attribute is a
guess about a layout the model cannot see.

`width` still names the **tile**, and `thumb_path` still holds it. A library that
upgrades renders exactly as it did and gains the other sizes as files are
uploaded — or all at once:

```bash
php artisan wire-module-media:thumbnails --force              # remake everything
php artisan wire-module-media:thumbnails --size=preview       # [tl! focus]
```

`--size` fills in one name that was added to the config later, leaving the copies
that already exist alone. A size that was never made falls back to the tile, and
then to the original: a missing variant is never a broken image.

**A private disk gets them too.** It has no address of its own, so the streamed
route takes the size as a parameter — without that, a grid of a hundred private
photographs stayed a hundred full-size photographs, which is the thing thumbnails
exist to prevent happening to the people who need them most.

**Every tile is painted before its picture arrives.** Making the copies is a
resize, and a one-pixel resize on the way through is free — so the row stores the
image's average colour as `#rrggbb`, and the grid has its shape and its rough
colours immediately instead of reflowing forty times as the images land. The
stored `width` and `height` go onto every `<img>` for the same reason.

**A thumbnail is a convenience, so nothing about it may fail an upload.** A PDF
has no pixels, an SVG needs no raster copy, a GIF would lose its animation, and a
server may be built without GD. Every one of those leaves `thumb_path` null, and
`previewUrl()` falls back to the original — so no view needs a second code path
and no upload is ever refused for it. A disk that fails while the copies are
being written is reported and treated the same way; the backfill below finishes
the file later.

Between dropping a photograph and seeing it there used to be a spinner — a round
trip at best, and longer when the thumbnail is made on a queue. The browser
already holds the bytes, so the tile appears **immediately**, drawn from the file
itself through an object URL, with a bar that moves. The stored file replaces it
when it lands, and the object URL is released — each one pins the whole file in
memory until it is, and a library is exactly where somebody drops forty
photographs at once.

Where thumbnails are queued, the screen refreshes itself until the ones on it
have arrived, and then stops. It asks only when the answer can change: thumbnails
on, made on a queue, and the file uploaded in the last few minutes. A PNG that GD
refused two months ago is null for good, and a screen left open on that folder
would otherwise ask about it every three seconds until the tab was closed.

Files that arrived before thumbnails existed catch up on demand:

```bash
php artisan wire-module-media:thumbnails          # [tl! focus:2]
php artisan wire-module-media:thumbnails --force  # after changing the width
```

It chunks, and it reports two numbers: how many it made, and how many it looked
at. The difference is not a failure to investigate — it is the PDFs.

**It is safe to run again, and to stop half-way.** Each file is finished or left
as it was: the copies are written first, every write overwrites, and the row is
updated last, only naming copies that exist. A run without `--force` reads
nothing for a file that already has everything, so re-running over fifty
thousand files is cheap. Files whose disk failed — a bucket that timed out — are
counted, the command exits with a failure so a scheduler notices, and the same
command again finishes them. `--queue` hands every file to the queue instead;
there a failing disk releases the job and tries again (three attempts, thirty
seconds apart) before giving up as quietly as an upload would.

```bash
php artisan wire-module-media:thumbnails --queue                  # one job per file, in its own tenant
```

### On S3 and every other disk

The copies are made the same way on every Flysystem disk. The original is read
through the disk's own stream into a temporary file, resized there, and every
copy is written back through the disk — with `image/webp` as its content type,
because a bucket infers nothing, and with the original's visibility, because a
thumbnail of a private file is as private as the file. Nothing asks the disk for
a local path; a local disk is read in place only because its adapter is the one
case where a path is known to be a file. The temporary directory is removed
whether the work succeeds or throws.

```php
'thumbnails' => [
    'visibility' => null,   // [tl! focus] null: the original's; 'public' or 'private' to force one
],
```

A bucket with ACLs switched off cannot say what an original's visibility is, and
then each copy takes the disk's default.

The upload's facts are read the same way. A new upload is hashed and measured
from its own temporary file — the same bytes, without a round trip to the
bucket — and a file the create page stored is read through the stream, so
duplicate detection, the stored dimensions and the average colour work on S3
exactly as on `public`.

### Responsive widths

The named sizes answer the library's own screens, which know exactly how large
they draw a picture. A page of your own often does not: a hero that spans the
viewport on a phone and half of it on a desktop. For that the library can make
**widths**, and offer them as a `srcset` in width descriptors that the browser
picks from by the `sizes` you give it:

```php
'thumbnails' => [
    'responsive' => [
        'widths' => [320, 640, 960, 1280, 1920], // [tl! focus:start]
        'conversions' => [
            'preview' => [480, 960, 1440],       // this size offers its own list
        ],                                       // [tl! focus:end]
    ],
],
```

`widths` (`WIRE_MEDIA_WIDTHS`, comma-separated) is made of every image;
`conversions` gives one named size its own list, which
`$media->widthSrcset('preview')` offers instead of the global one. A width is
made once, whichever lists name it.

**Never enlarged.** A width the picture does not have is capped to the picture's
own: an image 1000 pixels wide asked for `[640, 1280, 1920]` is made at 640 and
1000, so the largest screen still gets every pixel there is and none are
invented. The descriptor is the copy's real width — a portrait picture is scaled
by its width, not by its longest edge.

**Empty by default, and opt-in all the way.** With no widths nothing is made,
`widthSrcset()` answers `null`, and every `srcset` the library renders stays the
`1x`/`2x` one it always was. Turning it on needs the migration that adds the
`responsive_variants` column, then a backfill for the files already there:

```bash
php artisan migrate
php artisan wire-module-media:thumbnails --widths             # [tl! focus]
```

`--widths` fills in the missing widths and leaves the named sizes alone; a plain
run fills them in too. Remove a width from the list and `--force` deletes its
copies once the row stops naming them.

```blade
<img
    src="{{ $media->previewUrl('preview') }}"
    srcset="{{ $media->widthSrcset('preview') }}"
    sizes="(min-width: 1024px) 50vw, 100vw"
    width="{{ $media->width }}"
    height="{{ $media->height }}"
    alt="{{ $media->altText() }}"
    loading="lazy"
>
```

The image entry, the image column and `<x-wire::file-thumb>` take the same pair
fluently, and give a width srcset the `sizes` from `wire-core.images.sizes`
(`100vw`) when you name none — see
[ImageColumn](../table/columns/image.md#responsive-images) and
[ImageEntry](../core/infolists/entries.md#imageentry). The file's own page uses
it: its preview offers the widths at `sizes="240px"`. On a private disk every
width goes through the route as `?variant=640w`, or a
[signed address](#signed-addresses) where those are on.

| Method | Answers |
| --- | --- |
| `widthSrcset(?string $size = null)` | `… 320w, … 640w, …` from the widths made, or `null` |
| `srcset(string $size)` | `… 1x, … 2x` — the named size and the next one up, as before |
| `previewUrl(?string $size = null)` | one named size, or `640w` for one width |

### A box cut around the focal point

A named size is a longest edge: the copy keeps the picture's own ratio. A card
grid, a share image or a hero band wants a fixed ratio instead, and a ratio cut
blindly out of the middle is how a portrait loses its face. So a size can be a
**box**, cut around the picture's **focal point**:

```php
'thumbnails' => [
    'sizes' => [
        'row' => 96,
        'preview' => 1200,
        'card' => ['width' => 800, 'height' => 450], // [tl! focus]
    ],
],
```

**How the box is cut.** The largest rectangle of the box's ratio that fits the
original is moved so the focal point sits in its middle, then pushed back inside
the picture wherever the middle would put an edge outside it — a point near the
top edge gives a box flush with the top rather than one hanging over it. So the
point is always inside the copy, and centred whenever the picture leaves room for
it to be. The cut is then scaled to the box's width and never enlarged: a picture
smaller than the box gives a smaller copy of the same ratio. A picture nobody set
a point on is cut around its centre. In the size order the `1x`/`2x` srcset reads,
a box counts by its longer side.

**The point is two fractions**, `focal_x` across and `focal_y` down, `0` the left
or top edge and `1` the right or bottom one — so it means the same thing on the
original and on every copy of it, whatever size they are drawn at. It is set in
the library's details panel, in the picker through the viewfinder button on every
picture — the moment somebody chooses a hero image is the moment they know what
in it has to survive the crop — or in code:

```php
use NyonCode\WireModuleMedia\ValueObjects\FocalPoint;

$media->setFocalPoint(new FocalPoint(0.3, 0.25)); // [tl! focus]
$media->setFocalPoint(null);                      // forget it: boxes go back to the centre
```

**Saving a point remakes the boxes, and only them** — inline, or on the queue
where thumbnails are queued, AVIF twins included. The original, its address and
every scaled copy stay exactly as they were. A coordinate outside 0–1 is refused:
from code as a `FocalPointException`, an `InvalidArgumentException` naming the
axis; on the screen as a validation error under the numbers. Half a point — an
`x` with no `y` — is refused on the screen and read as no point at all from the
columns.

**The picker may set it, and nothing else.** A picker refuses every change to
what is already in the library, because it sits on every page of the panel. The
focal point is the one exception: it changes no byte of the original and no
address, and moving it back undoes it. It is still the policy's `update` on that
file, asked for that file.

**Outside a box the point still counts.** `$media->objectPosition()` answers
`30% 25%`, and the [`<picture>` helper](#drawing-a-picture-on-a-page-of-your-own) puts it
on the `<img>` — so a picture drawn with `object-fit: cover` in a box of any
shape keeps the point in view, whichever copy the browser picked. A pick from the
library hands it over too: every file in the `wire-media-picker:picked` answer
carries `focal` (`{x, y}` or `null`) and `objectPosition`.

The point lives in two nullable columns, so run the migration before setting one,
and fill in a box added to the config later with `--size`:

```bash
php artisan migrate
php artisan wire-module-media:thumbnails --size=card          # [tl! focus]
```

A thumbnailer bound in GD's place that cannot crop makes an ordinary scaled copy
for a box instead — see [Using something other than GD](#using-something-other-than-gd).

### AVIF beside WebP

```php
'thumbnails' => [
    'avif' => env('WIRE_MEDIA_AVIF', false), // [tl! focus]
],
```

On, every copy the library makes — each named size, each box, each width — gets
an **AVIF twin** beside its WebP one: the same path ending in `.avif`, listed in
the row's `avif_variants` under the same key (`tile`, `card`, `640w`). AVIF is the
smaller file for the same picture, and the `<picture>` helper offers it first to
the browsers that take it; every other browser keeps the WebP `<img>`.

**Off by default, on purpose.** AVIF is several times slower to encode than WebP,
and the cost is paid on every upload and every backfill. An upgrade must not
quietly multiply that work, so the switch is yours to flip — and while it is off
nothing is made, the new column is never written, and every page renders exactly
as it did.

**Where the server cannot encode it, it is skipped — and said once.** GD writes
AVIF only where PHP was built with libavif (`gd_info()['AVIF Support']`). Asked
for AVIF on a server without it, the library makes the WebP copies exactly as it
otherwise would and logs **one warning per process** saying why. Per process, so
under Octane or a queue worker that is once per worker rather than once per
upload: often enough to be seen, never enough to bury the log. A thumbnailer
bound in GD's place writes AVIF only if it says it can, through `EncodesAvif`.

Turning it on for a library that already has its thumbnails is the migration and
the backfill, which fills in the missing twins and remakes nothing else:

```bash
php artisan migrate
php artisan wire-module-media:thumbnails                       # [tl! focus]
```

A copy remade while AVIF is off loses its twin, so `--force` after switching it
off clears them from the disk. On a private disk a twin goes through the route as
`?variant=tile.avif` and is served as `image/avif`.

### Drawing a picture on a page of your own

`$media->picture()` draws a file the way the library would want it drawn, and
returns an `Htmlable`, so Blade echoes it:

```blade
{{ $post->cover->picture('card')
    ->sizes('(min-width: 1024px) 33vw, 100vw')
    ->class('aspect-video w-full rounded-xl object-cover')
    ->alt($post->title) }}
```

What comes out, in order:

1. **`<source type="image/avif">`** — only where AVIF twins exist, and shaped like
   the srcset beside it: widths where the `<img>` offers widths, with the same
   `sizes`; the size at `1x` and the next one up at `2x` otherwise; the size alone
   when there is no next one.
2. **`<img>`** — `src` is `previewUrl($size)`; `srcset` is `widthSrcset($size)`
   where widths were made and `srcset($size)` otherwise; `sizes` only beside
   widths, `wire-core.images.sizes` when you named none. Then the stored `width`
   and `height`, the average colour as a background while the file loads, and the
   focal point as `object-position`.

A browser takes the first source whose type it understands, so AVIF goes first;
one that does not understand it never fetches it. A file with no address renders
nothing at all. The markup is a published view, `wire-module-media::picture`,
and the `<picture>` carries the hook `media-picture`.

```php
$media->picture(?string $size = null): MediaPicture
    ->size(?string $size)          // a named size, a box, or null for the tile
    ->sizes(?string $sizes)        // for a width srcset — default wire-core.images.sizes
    ->alt(?string $alt)            // default $media->altText()
    ->class(?string $class)        // on the <img>
    ->eager(bool $eager = true)    // loading="eager" for the picture at the top of a page — default lazy

$media->avifSrcset(?string $size = null): ?string
$media->focalPoint(): ?FocalPoint
$media->setFocalPoint(?FocalPoint $point): Media
$media->objectPosition(): ?string  // '30% 25%', or null where no point was set
```

### Using something other than GD

GD is bound by default because most PHP builds have it. An application with
Imagick, Intervention, or a resizing CDN replaces one binding:

```php
$this->app->bind( // [tl! focus:4]
    NyonCode\WireModuleMedia\Contracts\MakesThumbnails::class,
    ImagickThumbnailer::class,
);
```

The contract is two methods — `supports()` and `make()` — and the same rule
applies to anything implementing it: answer false, never throw.

Two more abilities are contracts of their own, so a thumbnailer written before
them keeps compiling and keeps working. `CropsThumbnails::crop()` cuts a box out
of the original; without it a box is made as an ordinary scaled copy, which
`object-fit: cover` and the focal point's `object-position` still frame. And
`EncodesAvif::supportsAvif()` says whether `make()` and `crop()` write AVIF to a
destination ending in `.avif`; without it no AVIF is made. GD implements both.

## Editing an image

Crop, straighten, resize. The picture is opened from its panel and everything
happens in a canvas in the browser, by the same code the file upload field uses
to shrink a phone photograph — extended with rotation, a free crop and stepped
downscaling rather than copied.

**In the browser, and that is a decision.** A server-side editor would download
the original for every adjustment and upload every preview of it — on S3, the
configuration a large library is most likely to be on, a round trip per click.
The browser reads a URL once, and every disk has one.

Saving has **two outcomes and two buttons**, never a checkbox that changes what
one button does:

| Button | What it does |
| --- | --- |
| Save as a new file | A new row, `derived_from_id` pointing at the original, filed in the same folder, carrying the original's alt text. The original is untouched |
| Replace the original | The same row, the same path, new bytes |

The panel shows both directions of that link — what a file was cut from, and what
has been cut from it — so a crop can be traced back rather than being related to
its original only by a name somebody typed. **Deleting an original does not
delete its crops**; they lose the pointer and stay.

### Replacing, and what it costs

Replacement changes every use of the file at once, including the ones the library
[cannot see](#where-a-file-is-used). So the editor says what it is about to
break, from the known-use count, and says the count is a floor. **There is no
undo.**

The bytes are written **to the same path on purpose**. Moving them would change
the URL of a file a published page already links to — which is exactly the kind
of use that cannot be warned about — so keeping the path is what makes a
replacement safe for the uses nobody can enumerate. Same address with different
content is what a browser and a CDN get wrong, so `url()` carries the row's
`updated_at`:

```
/storage/media/2026/hero.jpg?v=1788766728
```

Everything the row says about the file is re-read from the disk afterwards —
size, dimensions, checksum — and the thumbnail is remade. A row whose checksum
still describes the old bytes lies to duplicate detection first.

Replacing asks the policy for its own ability:

```php
public function replace(User $user, Media $media): bool
{
    return $user->isAdmin();
}
```

A policy that does not define `replace` is asked for `update` instead, so a
library written before the editor existed keeps working exactly as it did.

## Using the Library From Everywhere Else

A media module that is only a screen is only a screen. What makes the files
worth keeping is that a post, a product and a rich text editor can all point at
the **same row** — one file, one URL, one description, changed once.

### Attaching files to any record

```php
use NyonCode\WireModuleMedia\Concerns\HasMedia;

class Post extends Model // [tl! focus:3]
{
    use HasMedia;
}

$post->attachMedia($cover, 'cover');   // a named collection
$post->media('gallery');               // what is in one
$post->syncMedia([$b, $a], 'gallery'); // exactly these, in this order
```

The link is a row in `wire_mediables`, never a column on your table, which is
what lets two records share a file instead of each storing a path of its own.
Collections (`cover`, `gallery`, `attachments`) are named sets, so one record can
carry a hero image and a list of downloads without either knowing about the
other.

Detaching removes the link and leaves the file. Deleting the *file* takes its
links with it — a link to a file that no longer exists is a broken image on a
page nobody remembers publishing.

### Records keyed by a ULID or a UUID

`wire_mediables.mediable_id` is an unsigned big integer, which holds an
auto-incrementing key and nothing else. A model using `HasUlids` or `HasUuids`
has nowhere to write its link: MySQL and PostgreSQL refuse the insert. When
one of your models is keyed that way, publish the migration that widens the
column and run it:

```bash
php artisan vendor:publish --tag="wire-module-media::string-morph-keys"
php artisan migrate
```

It changes the column to a string of 36 characters: a UUID fits, so does a ULID
(26), and so does every integer key already written, so the links you have keep
working and integer-keyed models attach exactly as before. The morph index and
the unique "one file once per collection" index stay on the column. It is
not part of `wire-module-media:install`, and nothing changes until you run it:
altering a column on a table that may hold millions of rows is a decision for
the application, taken once. A second publish rewrites the same file rather than
adding another, and running it on a column that already holds strings does
nothing.

```php
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use NyonCode\WireModuleMedia\Concerns\HasMedia;

class Invoice extends Model
{
    use HasMedia;
    use HasUlids;
}

$invoice->attachMedia($scan, 'attachments');
Invoice::query()->with('allMedia')->whereHas('allMedia')->get();
```

A record's key is always compared with the column as a string, so one model
works against either shape of the column on every supported database. The join
`whereHas()` builds casts the record's key to a string once the column holds
strings — PostgreSQL refuses to compare a number, or a native `uuid`, with
text — and whether it does is asked of the schema once per process. Restart
queue workers and long-running servers after migrating, so they ask again.

Rolling back puts the integer column back, and refuses while any link points at
a key that is not a number: detach those records' files first, because a ULID
truncated into an integer column is a link nobody can recreate.

### Where a file is used

`wire_mediables` is a complete record of one kind of use. Attaching through a
field writes a link row, and a link row is findable in both directions.

The rich text editor used to write no such row. It stored `<img src="…">` and
nothing else, so a photograph in twelve articles reported **zero** uses — and the
confirmation in front of every delete was built on that zero. A warning that says
"nothing uses this" about a file that is on the front page is not a weak warning;
it is a false all-clear.

The editor now keeps the id, and a model says which of its attributes hold
written content:

```php
use NyonCode\WireModuleMedia\Concerns\HasMedia;
use NyonCode\WireModuleMedia\Concerns\SyncsMediaUsage;

class Post extends Model
{
    use HasMedia;          // [tl! focus:4]
    use SyncsMediaUsage;

    protected array $mediaContent = ['body', 'perex'];
}
```

On save, the ids are read out of those attributes and **synced** — not appended —
into `wire_mediables` under the reserved collection `__content`. An image taken
out of an article takes its link with it, or a count that only ever grows stops
meaning anything the first time somebody edits.

It is the same table a field writes to, so "where is this file" is one query and
one mental model. The reserved name is underscored so it can never collide with a
collection of your own, and `media('gallery')` never returns content uses.

**The number is a floor, and every screen says so.** A URL pasted into a Blade
template, a seeder or an e-mail layout by hand is invisible to this and always
will be. An honest floor is usable — "definitely in use, possibly more" — where a
number presented as complete would be trusted and would eventually be wrong at
the moment it mattered.

The file's panel lists the uses it knows about, linking through to the record
where a resource exists for its model. Deleting **warns** with the count and does
not refuse: retiring a file whose old article is allowed to end up with a broken
image is a legitimate thing to want, and refusing would make the library
un-cleanable.

Articles already in the database carry no id, so they are matched by URL, once:

```bash
php artisan wire-module-media:usage --model="App\Models\Post"           # [tl! focus:2]
php artisan wire-module-media:usage --model="App\Models\Post" --dry-run
```

It reports how many links it wrote and across how many records, and how many
records pointed at nothing the library holds. That difference is not a failure to
investigate — it is the pictures that were never in this library.

### A field on any form

```php
use NyonCode\WireModuleMedia\Forms\MediaField;

MediaField::make('cover'), // [tl! focus:5]

MediaField::make('gallery')
    ->multiple()
    ->collection('gallery')
    ->accepts('image/'),
```

**It saves itself.** The field's name is a collection, never a column, so it
implements `SavesAfterRecord`: its value is taken out of the data before the
record is written and written to the pivot afterwards, once the record has a key.
The model needs `HasMedia` and nothing else — no column, no migration, no
`afterSave` closure to remember.

### The rich text editor

`TiptapEditor::make('body')->withImages()` used to ask for a URL. With the media
module installed, its image button opens the library instead, and the alt text
comes back with the file.

Nothing was configured to make that happen, and nothing could have been:
`wire-forms` sits below this package and must never require it. So the editor
*offers* the job as a cancelable DOM event and whoever handles it claims the
event:

```js
const request = new CustomEvent('wire-media-picker:open', { // [tl! focus:6]
    cancelable: true,
    detail: { token: 'anything-unique', multiple: false, accepts: 'image/' },
});

window.dispatchEvent(request);

if (! request.defaultPrevented) { /* nobody is listening — do what you did before */ }
```

The answer arrives on `wire-media-picker:picked`, carrying the token it was
opened with so two pickers on one page cannot cross. Your own code can open the
library the same way.

### Where the modal comes from

The picker has to be in every page, and the shell that renders every page
(`wire-admin`) sits *above* this module and has never heard of it. So this module
registers its view and the shell renders whatever is registered:

```php
app(NyonCode\WireCore\Foundation\View\PageChrome::class)
    ->add('wire-module-media::picker-modal');
```

An application rendering its own layout instead of the shell's adds the same
loop to it, and one that renders neither simply has no picker — a button that
says so, rather than a page that breaks.

### One file, once

The library refuses a second copy of a file it already holds. The sha-256 of the
stored bytes is matched against what is there, and an upload of a file already in
the library hands back the existing row and deletes the copy it just made. The
same photograph uploaded from three screens should be one row with one URL and
one alt text, or every use of it drifts apart.

**Only a row the uploader may see counts.** The match is library-wide, but not
past the policy: handing back a row the user may not `view` would hand them its
key, its name and its URL in answer to an upload of the same bytes. A copy they
cannot see becomes a new row of their own.

Checksums are taken on every disk. A new upload is hashed from its own temporary
file, so S3 costs nothing extra; a file the create page already stored is read
back through the disk's stream once.

## What You Get

| Screen | Notes |
| --- | --- |
| Media | The file manager: folder tree, grid or list, breadcrumb, search across the library |
| Upload | Drag files onto the pane, or pick them — the disk, directory, accepted types and size limit come from config |
| One file | Read-only, headed by the file's own name: a preview at a size you can see it at, then what the file is (type, size, dimensions, folder, upload date), what somebody wrote about it (alt text and title), and — folded away — the disk and path it lives on. Open and Download sit in the preview's header, as links: a private disk goes through the module's streamed route, and a file with no address at all offers neither |

## Related

- [File uploads](../forms/fields/file-upload.md) — the field this uses
- [Modules](../panels/modules.md) — how a package ships an area like this

