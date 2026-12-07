---
order: 23
summary: True and false as coloured icons, with optional words beside them.
---

# BooleanColumn

Displays true/false values as colored icons with optional text labels.

```php
use NyonCode\WireTable\Columns\BooleanColumn;
```

## Basic Usage

```php
->columns([
    TextColumn::make('name')->label('Name'),
    BooleanColumn::make('is_active')->label('Active'),
    BooleanColumn::make('email_verified_at')->label('Verified'),   // null = false, non-null = true
])
```

<!-- preview: table-boolean-basic -->

## Custom Icons & Colors

```php
->columns([
    TextColumn::make('title')->label('Task'),
    BooleanColumn::make('completed')
        ->label('Completed')
        ->trueIcon('check-circle')
        ->falseIcon('x-circle')
        ->trueColor('success')
        ->falseColor('danger'),
])
```

<!-- preview: table-boolean-icons -->

## With Labels

```php
->columns([
    TextColumn::make('title')->label('Document'),
    BooleanColumn::make('is_published')
        ->label('State')
        ->labels('Published', 'Draft'),
])
```

<!-- preview: table-boolean-labels -->

## BooleanColumn API

```php
->trueIcon(string|Icon|null $icon)        // default: 'check-circle'
->falseIcon(string|Icon|null $icon)       // default: 'x-circle'
->trueColor(string|Color|null $color)     // default: 'success'
->falseColor(string|Color|null $color)    // default: 'danger'
->labels(?string $trueLabel, ?string $falseLabel)  // text beside the icon
```
