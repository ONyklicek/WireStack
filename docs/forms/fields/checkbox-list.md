---
summary: Many checkboxes from one options array, with search, bulk toggles and groups for when the list is long.
---

# CheckboxList

Multiple checkboxes from an options array.

```php
use NyonCode\WireForms\Components\CheckboxList;
```

## Usage

```php
CheckboxList::make('permissions')
    ->label('Permissions')
    ->helperText('Pick everything this role is allowed to do.')
    ->options([
        'view' => 'View records',
        'create' => 'Create records',
        'edit' => 'Edit records',
        'delete' => 'Delete records',
    ])
    ->columns(2)
```

<!-- preview: field-checkbox-list -->

## Dynamic Options

```php
CheckboxList::make('roles')
    ->options(fn () => Role::pluck('name', 'id')->toArray())
```

## Enum Options

Pass a PHP enum class to expand its cases into `value => label` options. Labels come from
`getLabel()` when the enum implements `Foundation\Contracts\Enum\HasLabel`, otherwise the
case name is headlined. See [Select › Enum Options](select.md#enum-options) for details.

```php
CheckboxList::make('permissions')->options(Permission::class)
```

## Multi-Column Layout

`columns()` takes a number, or a column count per breakpoint:

```php
CheckboxList::make('permissions')
    ->label('Permissions')
    ->helperText('What members of this role may do.')
    ->options([
        'view' => 'View records',
        'create' => 'Create records',
        'edit' => 'Edit records',
        'delete' => 'Delete records',
        'export' => 'Export records',
        'import' => 'Import records',
        'share' => 'Share records',
        'archive' => 'Archive records',
    ])
    ->columns(['default' => 1, 'md' => 2, 'xl' => 4])   // [tl! focus]
```

<!-- preview: field-checkbox-list-responsive -->

## Search

A permission list: searchable, grouped by resource, with the bulk toggles.

```php
CheckboxList::make('permissions')
    ->label('Permissions')
    ->helperText('Search, group by resource, and see what is granted above the list.')
    ->options([
        'invoices.view' => 'invoices.view',
        'invoices.create' => 'invoices.create',
        'invoices.*' => 'invoices.*',
        'users.view' => 'users.view',
        'users.create' => 'users.create',
        'impersonate' => 'impersonate',
    ])
    ->groups([
        'invoices' => [
            'invoices.view' => 'invoices.view',
            'invoices.create' => 'invoices.create',
            'invoices.*' => 'invoices.*',
        ],
        'users' => [
            'users.view' => 'users.view',
            'users.create' => 'users.create',
        ],
        'Other' => ['impersonate' => 'impersonate'],
    ])
    ->searchable()                 // [tl! focus]
    ->bulkToggleable()
    ->showSelected()
    ->columns(['default' => 1, 'sm' => 2])
```

<!-- preview: field-checkbox-list-permissions -->

`searchPrompt()` replaces the *Search...* placeholder:

```php
CheckboxList::make('permissions')
    ->options([...])
    ->searchable()
    ->searchPrompt('Filter permissions...')
```

The search reads each option's label, its description and the heading of its
group, word by word, ignoring case and accents: `users` keeps the whole Users
group, and `users create` the one row in it.

## What Is Selected

`showSelected()` puts the chosen options above the list as chips, each one
removable.

```php
CheckboxList::make('permissions')
    ->options([...])
    ->searchable()
    ->showSelected()
```

This is the half a checklist gives up to a multi-select. A long list only shows
the rows near the scroll position and a searched one only the matches, so in
both cases "what have I actually picked" is off screen — and clicking a chip is
the fastest way to undo a wrong tick without hunting for it in two hundred rows.

The chips read the field's **state**, not the ticked boxes, which is what makes
them survive a filter that removes those boxes from the page. They keep the order
the options were declared in rather than the order things were ticked: a chip row
that reshuffles itself as somebody works down a list is harder to read than the
list it summarises. With nothing selected the row is absent entirely, and a
`disabled()` list gets no remove buttons.

Off by default — on a list of five options it is a second copy of the same five
words.

The state is an array the browser sends back, so every item in it is validated
against the options: a rule is mounted on each item (`permissions.*`) — `in:` for
a literal list or an enum class, a check that evaluates the closure again on
submit for options given by a Closure. A grouped option is checked like a flat
one. A key the list never offered fails validation instead of
being saved; `allowAnyValue()` opts out. See
[Choice Fields Hold To Their Options](../validation.md#choice-fields-hold-to-their-options).

## Disabled Options And Descriptions

```php
CheckboxList::make('permissions')
    ->options(['posts.view' => 'View posts', 'posts.delete' => 'Delete posts'])
    ->disabledOptions(['posts.delete'])                       // shown, not tickable
    ->descriptions(['posts.delete' => 'Only an owner can grant this.'])
```

A disabled option renders a disabled checkbox, and the bulk toggles leave it as it
is — ticked or not. Submitted anyway, it fails validation, unless the record
already holds it: an edit keeps a permission the user could not have granted.
`descriptions()` puts a line of helper text under an option, as on
[`Radio`](radio.md#descriptions); the toggle-button variants have no room for it.


## Bulk Toggle

```php
CheckboxList::make('permissions')
    ->bulkToggleable()
    ->selectAllLabel('Select All')
    ->deselectAllLabel('Deselect All')
```

**Both toggles act on what the search left, and leave the rest alone.** With
`invoices` typed, *Select all* adds the matching options to whatever is already
selected, and *Deselect all* removes only those — a control that acted outside
what it is pointed at is the oldest way a bulk action becomes an accident, and on
a permission list that accident grants or revokes everything.

With nothing typed the matches *are* every option, so an unfiltered list behaves
exactly as you would expect: everything, or nothing.

## Grouped Options

An entry of `options()` whose value is itself a map is a group: its key is the
heading, its entries the options under it. A `Select` reads the same shape, so a
list moves between the two fields unchanged.

```php
CheckboxList::make('permissions')
    ->options([
        'Posts' => ['create_post' => 'Create', 'edit_post' => 'Edit', 'delete_post' => 'Delete'],
        'Users' => ['create_user' => 'Create', 'edit_user' => 'Edit'],
        'impersonate' => 'Impersonate',          // ungrouped, drawn without a heading
    ])
```

A grouped option is an option like any other: it is validated, labelled on the
chips and taken by the bulk toggles. `getOptions()` returns every option in one
flat map, and `getOptionSections()` the groups as the view draws them.

**With `searchable()`, a group goes when its options go.** Filtering hides each
option row on its own; a heading left standing over nothing reads as a group that
failed to load, so the heading carries the same condition its options do.

`groups()` and `grouped()` are deprecated since 2.11 and removed in 3.0. They
still work: `groups()` replaces the options on screen while its map has something
in it, and an empty map renders the flat list.

## Toggle-Button Variants

Where the list is short, the same options read better as a row of toggle buttons
than as a column of checkboxes. `segmented()` and `buttons()` render the exact
chrome of the matching [Radio](radio.md) variants — this is the multiple-choice
half of that shared vocabulary, so a single-choice and a multi-choice control
look alike:

```php
CheckboxList::make('permissions')
    ->label('Permissions')
    ->helperText('Several can be active at once.')
    ->options(['view' => 'View', 'create' => 'Create', 'edit' => 'Edit', 'delete' => 'Delete'])
    ->segmented(),                 // [tl! focus]

CheckboxList::make('skills_choice')
    ->label('Skills')
    ->options(['php' => 'PHP', 'js' => 'JavaScript', 'css' => 'CSS'])
    ->icons(['php' => 'code-bracket'])
    ->colors(['php' => 'danger'])
    ->buttons()                    // [tl! focus]
    ->inline(),
```

<!-- preview: field-checkbox-list-choices -->

These variants show the options alone: search, bulk toggle, grouping and columns
are list chrome and do not apply.

## Methods

| Method | Type | Description |
|--------|------|-------------|
| `options(array\|string\|Closure)` | array | Option list, or an enum class (`value => label`) |
| `columns(int)` | int | Number of columns (default `1`) |
| `searchable(bool)` | bool | Enable filter-by-label search box |
| `searchPrompt(string\|null)` | string | Placeholder for the search input |
| `showSelected(bool)` | bool | Show the chosen options as removable chips above the list |
| `bulkToggleable(bool)` | bool | Show select-all / deselect-all controls |
| `selectAllLabel(string\|null)` | string | Label for the select-all button |
| `deselectAllLabel(string\|null)` | string | Label for the deselect-all button |
| `grouped(bool)` | bool | Deprecated — groups come from `options()` |
| `groups(array\|Closure)` | array | Deprecated — pass the groups to `options()` |
| `default(array\|Closure)` | array | Pre-selected values |
| `disabled(bool\|Closure)` | bool | Disable all checkboxes |
| `disabledOptions(array\|Closure)` | array | Option keys rendered disabled and refused on submit |
| `descriptions(array\|Closure)` | array | Per-option helper text (`value => description`) |
| `allowAnyValue(bool $condition = true)` | bool | Accept any submitted value, not only an offered one (default: `false`) |
| `required()` | — | Mark as required |
| `live()` | — | Trigger Livewire update on change |

See [Common Field API](index.md#common-field-api) for label, hint, tooltip, and other shared methods.
