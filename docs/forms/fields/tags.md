---
summary: Free-form tags committed with Enter or a comma, with suggestions, limits and a relationship mode.
---

# Tags

Free-form tag input. The user types text and commits it as a chip by pressing Enter or comma. Supports predefined suggestions, limits, and relationship mode.

```php
use NyonCode\WireForms\Components\Tags;
```

## Basic Usage

```php
Tags::make('labels')
```

State is an array of strings: `['php', 'laravel', 'vue']`.

## With Suggestions

```php
Tags::make('skills')
    ->label('Skills')
    ->helperText('Type and press Enter to add a tag.')
    ->suggestions(['PHP', 'Laravel', 'Vue', 'React', 'TypeScript'])
```

<!-- preview: field-tags -->

When `allowNew(false)` only suggestions can be picked — and the server holds the
submitted chips to them too, so a tag typed into the request fails validation:

```php
Tags::make('category')
    ->suggestions(fn () => Category::pluck('name')->toArray())
    ->allowNew(false)
```

## What Is Accepted

The chips come back from the browser, so the server checks them against the
field's configuration, whatever the input allowed:

- each chip is a string of at most 255 characters (`Tags::MAX_TAG_LENGTH`);
- no chip twice, unless `allowDuplicates()` (a `distinct` rule on the items);
- the count within `minItems()` / `maxItems()`;
- with `allowNew(false)`, only a suggestion — or, in relationship mode, the title
  of a row the scoped related query returns.

A failing chip carries its error at its own index (`tags.1`), and nothing is
saved.

## Limits

```php
Tags::make('tags')
    ->minItems(1)
    ->maxItems(5)
```

The input stops at the maximum, and the server enforces both bounds.

## Split Keys

By default Enter and comma commit a tag. Override if needed:

```php
Tags::make('tags')
    ->splitKeys(['Enter', ' '])   // space-separated tags
```

## Relationship

```php
Tags::make('tags')
    ->relationship('tags', 'name')   // many-to-many
```

Bound to a `belongsToMany`, the chips are the titles of the related rows, and the
field's name is no column of the parent:

- **On an edit form** the chips are read off the record — the `name` of every
  row the relation holds — when nothing else was filled into the field.
- **On save**, after the record itself is written (so a new record has its key),
  the relation is synced to the chips: a title that matches a row attaches that
  row, a chip that was removed detaches its row, and a title with no row creates
  one, `['name' => $title]`, on the related model.
- **`allowNew(false)` closes the list.** A title with no row then fails
  validation instead of being created, so only existing rows can be attached.
- **`modifyOptionsQueryUsing()` scopes the rows**, the same method as on
  [`BelongsToSelect`](belongs-to-select.md#scoped-options). Only a row the scoped
  query returns is ever attached; a title that exists only outside the scope (a
  tag another tenant owns) is treated as new — created when `allowNew()`, refused
  when not — and never attached.

```php
Tags::make('tags')
    ->relationship('tags', 'name')
    ->modifyOptionsQueryUsing(fn ($query) => $query->where('team_id', auth()->user()->team_id))
    ->suggestions(fn () => Tag::where('team_id', auth()->user()->team_id)->pluck('name')->all())
    ->allowNew(false)   // attach existing tags of this team only, never create one
```

The sync runs inside the save's transaction, so it commits or rolls back with the
record. A `Tags` field without `relationship()` is a column as before: its array
is written to the parent like any other value.

## Methods

| Method | Type | Description |
|--------|------|-------------|
| `suggestions(array\|Closure)` | array | Predefined values shown as autocomplete |
| `splitKeys(array)` | array | Keys that commit the input (default `['Enter', ',']`) |
| `minItems(int\|null)` | int | Minimum tag count |
| `maxItems(int\|null)` | int | Maximum tag count |
| `allowNew(bool)` | bool | Allow tags not in suggestions (default `true`) |
| `allowDuplicates(bool)` | bool | Allow the same tag twice (default `false`) |
| `relationship(?string, ?string)` | — | Many-to-many relationship name and title attribute |
| `titleAttribute(?string)` | string | Title attribute on its own (same as the second argument of `relationship()`) |
| `modifyOptionsQueryUsing(?Closure)` | — | Scope the related rows: `fn (Builder $query) => Builder` |
| `placeholder(string\|Closure)` | string | Input placeholder |
| `disabled(bool\|Closure)` | bool | Disable the input |
| `readOnly(bool\|Closure)` | bool | Read-only mode |
| `live()` | — | Trigger Livewire update after each tag change |

See [Common Field API](index.md#common-field-api) for label, hint, tooltip, and other shared methods.
