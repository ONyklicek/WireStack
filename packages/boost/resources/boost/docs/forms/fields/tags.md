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
    ->suggestions(['PHP', 'Laravel', 'Vue', 'React', 'TypeScript'])
```

When `allowNew(false)` only suggestions can be picked:

```php
Tags::make('category')
    ->suggestions(fn () => Category::pluck('name')->toArray())
    ->allowNew(false)
```

## Limits

```php
Tags::make('tags')
    ->minItems(1)
    ->maxItems(5)
```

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
- **`allowNew(false)` closes the list.** A title with no row is then left out
  instead of created, so only existing rows can be attached.

```php
Tags::make('tags')
    ->relationship('tags', 'name')
    ->suggestions(fn () => Tag::pluck('name')->all())
    ->allowNew(false)   // attach existing tags only, never create one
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
| `placeholder(string\|Closure)` | string | Input placeholder |
| `disabled(bool\|Closure)` | bool | Disable the input |
| `readOnly(bool\|Closure)` | bool | Read-only mode |
| `live()` | — | Trigger Livewire update after each tag change |

See [Common Field API](index.md#common-field-api) for label, hint, tooltip, and other shared methods.
