---
order: 23
summary: Pravda a nepravda jako barevné ikony, volitelně se slovy vedle nich.
---

# BooleanColumn

Zobrazuje hodnoty true/false jako barevné ikony s volitelnými textovými popisky.

```php
use NyonCode\WireTable\Columns\BooleanColumn;
```

## Základní použití

```php
->columns([
    TextColumn::make('name')->label('Name'),
    BooleanColumn::make('is_active')->label('Active'),
    BooleanColumn::make('email_verified_at')->label('Verified'),   // null = false, non-null = true
])
```

<!-- preview: table-boolean-basic -->

## Vlastní ikony a barvy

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

## S popisky

```php
->columns([
    TextColumn::make('title')->label('Document'),
    BooleanColumn::make('is_published')
        ->label('State')
        ->labels('Published', 'Draft'),
])
```

<!-- preview: table-boolean-labels -->

## API BooleanColumn

```php
->trueIcon(string|Icon|null $icon)        // výchozí: 'check-circle'
->falseIcon(string|Icon|null $icon)       // výchozí: 'x-circle'
->trueColor(string|Color|null $color)     // výchozí: 'success'
->falseColor(string|Color|null $color)    // výchozí: 'danger'
->labels(?string $trueLabel, ?string $falseLabel)  // text vedle ikony
```
