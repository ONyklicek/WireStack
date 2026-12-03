---
summary: "A polymorphic relationship as two selects: the type first, then the record inside it."
---

# MorphToSelect

`MorphToSelect` renders a type selector plus a record selector for polymorphic relationships.

## Basic Usage

```php
use App\Models\Post;
use App\Models\Video;
use NyonCode\WireForms\Components\MorphToSelect;
use NyonCode\WireForms\Components\MorphToSelect\Type;

MorphToSelect::make('commentable')
    ->types([
        Type::make(Post::class)->titleAttribute('title'),
        Type::make(Video::class)->titleAttribute('name'),
    ])
```

This is useful when a form field may point to more than one model type.

## How State Is Stored

By default the component writes two values:

- `commentable_type`
- `commentable_id`

You can customize the suffixes if your schema uses different column names.

```php
MorphToSelect::make('subject')
    ->typeColumnSuffix('_model')
    ->idColumnSuffix('_key')
```

## What Is Accepted

Both values come back from the browser, so on save the pair is checked against
what the field offers before either column is written:

- the type must be one of the declared `types()`;
- the id must be a record that type's query returns, with the type's
  `modifyOptionsQueryUsing()` scope applied.

Anything else fails the save with a validation error on the type or the id
select. Half a pair — a type with no record — fails the same way, and an empty
pair (both blank) clears the relation. Without this check a forged request could
point the relation at any model class and any row.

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

## When to Use It

Use `MorphToSelect` when:

- the model uses a `morphTo` relationship
- users must choose both the target type and the target record
- a plain `Select` would hide too much context

## Related Docs

- [BelongsToSelect](belongs-to-select.md)
- [Select](select.md)
- [Forms Overview](../overview.md)
