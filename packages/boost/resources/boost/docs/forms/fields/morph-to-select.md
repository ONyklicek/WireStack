---
summary: "A polymorphic relationship as two selects: the type first, then the record inside it."
---

# MorphToSelect

`MorphToSelect` renders a type selector plus a record selector for polymorphic relationships.

## Basic Usage

```php
use App\Models\Document;
use App\Models\Task;
use NyonCode\WireForms\Components\MorphToSelect;
use NyonCode\WireForms\Components\MorphToSelect\Type;

MorphToSelect::make('subject')
    ->label('Related record')
    ->helperText('The record list follows the type.')
    ->types([                                                            // [tl! focus:start]
        Type::make(Task::class)->titleAttribute('title')->label('Tasks'),
        Type::make(Document::class)->titleAttribute('title')->label('Documents'),
    ])                                                                   // [tl! focus:end]
```

<!-- preview: field-morph-to-select -->

This is useful when a form field may point to more than one model type.

## How State Is Stored

By default the component writes two values:

- `subject_type`
- `subject_id`

You can customize the suffixes if your schema uses different column names.

```php
MorphToSelect::make('subject')
    ->typeColumnSuffix('_model')
    ->idColumnSuffix('_key')
```

## What Is Accepted

Both values come back from the browser, so the pair is validated like any other
field's value — as rules on its own two keys (`commentable_type`,
`commentable_id`), whenever the form validates, not only on save:

- the type must be one of the declared `types()`;
- the id must be a record that type's query returns, with the type's
  `modifyOptionsQueryUsing()` scope applied;
- both or neither: half a pair — a type with no record — fails on the missing
  half, and an empty pair (both blank) clears the relation. `required()` makes
  both halves required.

The error shows under the field. The save checks the pair once more before either
column is written. Without this a forged request could point the relation at any
model class and any row.

```php
MorphToSelect::make('commentable')
    ->types([
        Type::make(Post::class)
            ->titleAttribute('title')
            ->modifyOptionsQueryUsing(fn ($query) => $query->where('published', true)),
    ])
```

Here an unpublished post's id is refused even though it is a `Post`. A hidden or
disabled `MorphToSelect` writes neither column.

`titleAttribute()` and `modifyOptionsQueryUsing()` on a `Type` are the same
methods, with the same meaning, as on [`BelongsToSelect`](belongs-to-select.md) and
[`Tags`](tags.md). Every type's records are listed when the field renders, so keep
large tables scoped.

## When to Use It

Use `MorphToSelect` when:

- the model uses a `morphTo` relationship
- users must choose both the target type and the target record
- a plain `Select` would hide too much context

## Related Docs

- [BelongsToSelect](belongs-to-select.md)
- [Select](select.md)
- [Forms Overview](../overview.md)
