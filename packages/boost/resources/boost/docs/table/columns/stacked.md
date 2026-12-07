---
order: 23
summary: An avatar, a primary line and a secondary one in a single cell — the shape a "user" column keeps wanting.
---

# StackedColumn

Vertically stacks content — avatar + primary text + secondary text. Perfect for "user" cells.

```php
use NyonCode\WireTable\Columns\StackedColumn;
```

## Avatar + Name + Email Pattern

```php
StackedColumn::make('user')
    ->avatar('avatar_url')
    ->primary('name')
    ->secondary('email')
    ->circular()
    ->avatarSize('md')
```

## Without Avatar

```php
StackedColumn::make('details')
    ->primary('title')
    ->secondary('subtitle')
```

## Avatar from Name (Generated)

```php
StackedColumn::make('customer_stack')
    ->label('Customer')
    ->primary('customer')       // no avatar given → initials on a colour from the name
    ->secondary('number')
```

<!-- preview: table-display-columns -->

## Custom Stack

```php
StackedColumn::make('info')
    ->stack([
        ['column' => 'name', 'weight' => 'bold'],
        ['column' => 'department.name', 'size' => 'sm', 'color' => 'gray'],
        ['column' => 'email', 'size' => 'xs', 'color' => 'gray', 'icon' => 'mail'],
    ])
```

## Search Through Stacked

```php
StackedColumn::make('user')
    ->primary('name')
    ->secondary('email')
    ->searchable()
    ->searchColumns(['name', 'email'])  // search both fields
```

## StackedColumn API

```php
->primary(string $column)            // primary (bold) text column
->secondary(string $column)          // secondary (muted) text column
->avatar(string $column)             // avatar image URL column
->avatarUrl(string|Closure $url)     // explicit avatar URL
->circular(bool $circular = true)    // round avatar
->square()                           // square avatar
->avatarSize(string $size)           // 'xs', 'sm', 'md', 'lg', 'xl'
->avatarBackground(string $color)    // fallback background color
->stack(array $items)                // custom stack items
->searchColumns(array $columns)      // columns to include in search
```
