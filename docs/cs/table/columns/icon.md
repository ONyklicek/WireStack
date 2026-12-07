---
order: 23
summary: Stav namapovaný na ikonu, s barvou a velikostí, které z toho stavu plynou.
---

# IconColumn

Zobrazuje ikony mapované podle stavu s barvami a velikostmi.

```php
use NyonCode\WireTable\Columns\IconColumn;
```

## Ikony podle stavu

```php
IconColumn::make('status')
    ->label('Paid')
    ->icons([                       // [tl! focus:start]
        'paid' => 'check-circle',
        'pending' => 'clock',
        'overdue' => 'exclamation-triangle',
    ])                              // [tl! focus:end]
    ->colors([
        'paid' => 'success',
        'pending' => 'warning',
        'overdue' => 'danger',      // jeden záznam na každý stav
    ])
```

Obě mapy jsou klíčované **stavem**. Stav, který mapa neuvádí, spadne zpět na
vlastní `->icon()` / `->color()` sloupce — bez nastavené barvy na `gray`, bez
nastavené ikony se ikona nezobrazí.

<!-- preview: table-display-columns -->

## Dynamické resolvování

```php
IconColumn::make('health')
    ->iconUsing(fn ($state) => match(true) {
        $state > 80 => 'check-circle',
        $state > 40 => 'minus',
        default => 'exclamation',
    })
    ->colorUsing(fn ($state) => match(true) {
        $state > 80 => 'success',
        $state > 40 => 'warning',
        default => 'danger',
    })
```

## Boolean režim

```php
IconColumn::make('has_subscription')
    ->boolean()
    ->trueIcon('star')
    ->trueColor('warning')
    ->falseIcon('minus')
    ->falseColor('gray')
```

## Velikost ikony

```php
IconColumn::make('rating')
    ->iconSize('lg')    // xs, sm, md, lg, xl
```

## API IconColumn

```php
->icons(array $map)                  // ['state_value' => 'icon_name'|Icon, ...]
->iconUsing(Closure $fn)             // fn($state) => 'icon_name'|Icon|null
->colors(array $map)                 // ['state_value' => 'color_name'|Color, ...]
->colorUsing(Closure $fn)            // fn($state) => 'color_name'|Color|null
->iconSize(string $size)             // 'xs', 'sm', 'md', 'lg', 'xl'
->boolean(string|Icon $trueIcon = 'check-circle', string|Icon $falseIcon = 'x-circle')  // zapnout boolean režim
->trueIcon(string|Icon|null $icon)
->falseIcon(string|Icon|null $icon)
->trueColor(string|Color|null $color)
->falseColor(string|Color|null $color)
->booleanColors(string|Color $true = 'success', string|Color $false = 'danger')
```
