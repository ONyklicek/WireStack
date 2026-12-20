---
order: 20
summary: "Řada čísel s trendem — přehledový widget a hodnotový objekt, ze kterého je každá karta postavená."
---

# Statistiky

Nejběžnější panel na dashboardu je číslo se slovem pod ním a šipkou vedle.
`StatsOverviewWidget` je řada takových a `Stat` je jedna karta: popisek, hodnota,
volitelný popis, trend a sparkline.

## StatsOverviewWidget

Grid stat karet — ideální pro KPI, počítadla a souhrnné metriky.

Nakonfigurovaný počet sloupců je *desktop* layout: grid se vždy sbalí
na jeden sloupec na mobilu a dva od breakpointu `sm`, rostoucí na
nakonfigurovaný počet (max 4) na velkých obrazovkách.

```php
use NyonCode\WireCore\Widgets\StatsOverviewWidget;
use NyonCode\WireCore\Widgets\Stat;
```

### Základní použití

```php
StatsOverviewWidget::make()
    ->heading('Overview')
    ->columns(3)
    ->stats([
        Stat::make('Total Revenue', '$45,231')
            ->description('12% increase')
            ->descriptionIcon('arrow-up')
            ->color('success'),

        Stat::make('New Users', '1,234')
            ->description('3% decrease')
            ->descriptionIcon('arrow-down')
            ->color('danger'),

        Stat::make('Orders', '856')
            ->description('Same as last month')
            ->color('gray'),
    ])
```

### Sloupce gridu

```php
->columns(int $columns)   // 1-4 sloupce (oříznuto)
```

Výchozí jsou 3 sloupce. Grid je responzivní.

### StatsOverviewWidget API

```php
->stats(array $stats)               // pole instancí Stat
->getStats(): array
->columns(int $columns)             // sloupce gridu (1-4)
->getGridColumns(): int
```

---

## Stat

Jednotlivá stat karta uvnitř `StatsOverviewWidget`.

```php
use NyonCode\WireCore\Widgets\Stat;
```

### Kompletní příklad

```php
Stat::make('Monthly Revenue', '$12,430')
    ->description('8% increase from last month')
    ->descriptionIcon('arrow-up')
    ->color('success')
    ->icon('currency-dollar')
    ->chart([7, 3, 4, 5, 6, 3, 5, 8])
    ->extraAttributes(['class' => 'ring-2 ring-green-200'])
```

### Sparkline chart

```php
->chart(array $data)   // pole numerických datových bodů pro SVG sparkline
```

Čtyři statistiky, každá se sparklinem o osmi bodech:

```php
StatsOverviewWidget::make()
    ->columns(4)
    ->stats([
        Stat::make('Monthly revenue', '$48,320')
            ->description('12.4% vs last month')
            ->color('success')
            ->icon('banknotes')
            ->chart([18, 22, 19, 27, 24, 31, 29, 38]), // [tl! focus]
        Stat::make('Active users', '8,294')
            ->description('6.1% growth')
            ->color('primary')
            ->icon('users')
            ->chart([30, 34, 33, 40, 44, 42, 49, 55]), // [tl! focus]
        Stat::make('Open tickets', '47')
            ->description('9 awaiting reply')
            ->descriptionIcon('clock')
            ->color('warning')
            ->icon('inbox-arrow-down')
            ->chart([12, 9, 14, 11, 16, 13, 10, 8]), // [tl! focus]
        Stat::make('Churn rate', '1.8%')
            ->description('0.3% lower than last month')
            ->color('danger')
            ->icon('heart')
            ->chart([5, 4, 6, 5, 4, 3, 4, 3]), // [tl! focus]
    ])
```

<!-- preview: widgets-overview -->

### Stat API

```php
Stat::make(string $label, string $value)
->description(?string $description)       // sekundární text
->descriptionIcon(?string $icon)          // ikona vedle popisu
->color(?string $color)                   // libovolný klíč barvy palety (např. 'success', 'danger', 'primary')
->icon(?string $icon)                     // ikona stat karty
->chart(array $data)                      // sparkline datové body (int|float)
->extraAttributes(array|Closure $attrs)   // HTML atributy na kartě statistiky; `class` se sloučí [tl! focus]
->getLabel(): string
->getValue(): string
->getDescription(): ?string
->getDescriptionIcon(): ?string
->getColor(): ?string
->getIcon(): ?string
->getChart(): ?array
->hasChart(): bool
```

---

## Související

- [Widgety](index.md) — co mají všechny widgety společné
- [Grafy](charts.md) — když na tvaru záleží víc než na čísle
- [Barvy](../foundation/colors.md) — slovník, kterým mluví barva statistiky
- [Dashboardy](dashboards.md) — umístění řady statistik mezi ostatní widgety
