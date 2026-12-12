---
order: 23
summary: Images and avatars in a cell, and what an array of them renders as.
---

# ImageColumn

Displays images/avatars in table cells. An array state renders as a gallery.

```php
use NyonCode\WireTable\Columns\ImageColumn;
```

## Basic Usage

```php
ImageColumn::make('avatar_url')
    ->circular()
    ->size('md')

ImageColumn::make('photo')
    ->size('lg')
    ->defaultImageUrl('/images/placeholder.png')
```

## Galleries

An array state (including a JSON array, as an `array`-cast column delivers it)
renders every image. `stacked()` overlaps them like avatars; `stackLimit()` caps
how many are drawn and summarises the rest as a `+N` chip.

```php
ImageColumn::make('avatar_url')
    ->label('Single')
    ->circular(),

ImageColumn::make('photos')                 // an array of three URLs
    ->label('Gallery'),

ImageColumn::make('team_avatars')           // an array of six URLs // [tl! focus:start]
    ->label('Stacked (limit 3)')
    ->circular()
    ->stacked()                 // overlap, with a separating ring
    ->stackLimit(3),            // draw 3, then "+N" for the rest (default 3) // [tl! focus:end]
```

<!-- preview: table-image-gallery -->

`stackLimit()` only applies to a stack — an unstacked gallery wraps and shows
everything.

## Private Files

By default the column builds a plain Storage URL. For a file that is not
publicly readable, ask the disk to sign a temporary one:

```php
ImageColumn::make('scan')
    ->disk('s3')
    ->visibility('private')     // sign a temporary URL
    ->urlExpiry(30)             // minutes the signed URL stays valid (default 5)
```

> Not every driver can sign a URL — the `local` driver throws unless Laravel's
> temporary-url route is registered. The column falls back to the plain URL in
> that case, so one unsignable image cannot break the table.

## Responsive Images

`srcset()` offers the browser candidates for each image, and `sizes()` says how
wide the cell draws it. A closure is asked once per image with that image's own
`$state` and the `$record`, so a gallery's candidates differ picture by picture:

```php
ImageColumn::make('cover_url')
    ->srcset(fn (string $state, Model $record): ?string => $record->cover?->widthSrcset())
    ->sizes('40px')             // the cell draws it 40 pixels wide
```

`sizes` is only rendered beside **width** candidates (`… 320w, … 640w`): a
density srcset (`… 1x, … 2x`) is picked by the screen and the browser would
ignore it. Without `sizes()`, a width srcset gets `wire-core.images.sizes`
(`WIRE_IMAGE_SIZES`, default `100vw`) — set it, because in a table cell the
whole viewport is the largest file on offer. The default image never takes a
srcset: the candidates describe the record's picture, and the placeholder is
not it. With no srcset the cell renders exactly as before.

## ImageColumn API

```php
->size(string|Closure $size)          // scale: xs | sm | md | lg | xl | 2xl (default md)
->circular(bool $circular = true)     // rounded-full (otherwise rounded-md)
->defaultImageUrl(?string $url)       // fallback image when the value is empty
->disk(?string $disk)                 // resolve relative paths via a Storage disk
->ring(int $ring)                 // avatar ring width
->stacked(bool $stacked = true)       // overlap an array state like avatars
->stackLimit(int $limit)              // images drawn before the "+N" chip (default 3)
->visibility(?string $visibility)     // 'public' (default) or anything else => temporary URL
->urlExpiry(int $minutes)             // signed-url lifetime (default 5)
->srcset(string|Closure|null $srcset) // candidates; fn (string $state, Model $record): ?string
->sizes(string|Closure|null $sizes)   // drawn width for a width srcset — default wire-core.images.sizes
```

> `size()` takes a named scale, not pixels — the scale maps to Tailwind
> width/height utilities (`md` → `w-10 h-10`). Its signature matches the
> canonical `HasSize::size(string|Closure)` so the column stays usable; passing
> an unknown value falls back to the `md` scale.
