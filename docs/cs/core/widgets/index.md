---
order: 10
summary: "Co mají všechny widgety společné — základní třídu, polling, autorizaci a kompletní API — a po kterém typu sáhnout."
---

# Widgety

Widget je jeden panel dashboardu: číslo, graf, malá tabulka nebo vlastní pohled.
Jsou to obyčejné PHP objekty vykreslující se do HTML, které hostitelská komponenta
skládá do responzivní mřížky — takže widget nic neví o stránce, na které je, a
stránka nic neví o tom, co widget kreslí.

Každý widget sdílí stejný fluent builder, takže nadpis, viditelnost, autorizace, column span, polling, filtry a odklad fungují identicky napříč všemi typy.

## Typy widgetů přehledně

| Widget | Třída | Nejlepší pro |
| --- | --- | --- |
| **Stats overview** | `StatsOverviewWidget` | KPI, počítadla a souhrnné metriky s volitelnými sparkliny |
| **Chart** | `ChartWidget` | Line, bar, pie a doughnut charty poháněné Chart.js |
| **Chart presety** | `LineChartWidget` / `PieChartWidget` / `DoughnutChartWidget` | Deklarativní `ChartWidget` presety (pie/doughnut ukazují legendu ve výchozím stavu) |
| **Bar chart** | `BarChartWidget` | Čistě CSS vertikální/horizontální sloupce (finance, systém) — bez JavaScriptu |
| **Progress** | `ProgressWidget` | Čistě CSS řádky výplně proti dráze — jak daleko je číslo ke svému cíli |
| **List** | `ListWidget` | Čistě CSS feed posledních záznamů nebo událostí, každý volitelně odkaz |
| **Table** | `TableWidget` (ve `wire-table`) | Pár řádků tabulky uvnitř dashboardové karty — bez toolbaru a stránkování |
| **Custom** | `CustomWidget` | Jakýkoli Blade pohled vykreslený jako widget |

> Míchejte typy widgetů volně uvnitř jednoho `WithWidgets` dashboardu — každý widget řídí svůj vlastní column span, viditelnost a interval obnovení. Viz [Dashboard layout](dashboards.md#dashboard-layout-withwidgets).

Přehled statistik nad spojnicovým grafem — každý widget je `Htmlable`, takže ho pohled může rovnou vypsat:

```php
use NyonCode\WireCore\Widgets\ChartWidget;
use NyonCode\WireCore\Widgets\Stat;
use NyonCode\WireCore\Widgets\StatsOverviewWidget;

$stats = StatsOverviewWidget::make() // [tl! focus]
    ->columns(4)
    ->stats([
        Stat::make('Monthly revenue', '$48,320')
            ->description('12.4% vs last month')
            ->color('success')
            ->icon('banknotes')
            ->chart([18, 22, 19, 27, 24, 31, 29, 38]),
        Stat::make('Active users', '8,294')
            ->description('6.1% growth')
            ->color('primary')
            ->icon('users')
            ->chart([30, 34, 33, 40, 44, 42, 49, 55]),
        Stat::make('Open tickets', '47')
            ->description('9 awaiting reply')
            ->descriptionIcon('clock')
            ->color('warning')
            ->icon('inbox-arrow-down')
            ->chart([12, 9, 14, 11, 16, 13, 10, 8]),
        Stat::make('Churn rate', '1.8%')
            ->description('0.3% lower than last month')
            ->color('danger')
            ->icon('heart')
            ->chart([5, 4, 6, 5, 4, 3, 4, 3]),
    ]);

$revenue = ChartWidget::make() // [tl! focus]
    ->heading('Revenue over time')
    ->description('Booked vs. target, last six months')
    ->type('line')
    ->labels(['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun'])
    ->datasets([
        [
            'label' => 'Revenue',
            'data' => [21000, 28500, 26200, 35400, 41800, 48320],
            'borderColor' => '#3b82f6',
            'backgroundColor' => 'rgba(59, 130, 246, 0.12)',
            'fill' => true,
            'tension' => 0.4,
            'borderWidth' => 3,
            'pointRadius' => 4,
            'pointBackgroundColor' => '#3b82f6',
        ],
        [
            'label' => 'Target',
            'data' => [25000, 27000, 29000, 33000, 38000, 44000],
            'borderColor' => '#cbd5e1',
            'borderDash' => [6, 6],
            'borderWidth' => 2,
            'pointRadius' => 0,
            'tension' => 0.4,
            'fill' => false,
        ],
    ]);
```

```blade
{{ $stats }}
{{ $revenue }}
```

<!-- preview: widgets-overview -->

## Widget Base

Všechny widgety rozšiřují `NyonCode\WireCore\Widgets\Widget` — abstraktní třídu implementující `Htmlable`.

```php
use NyonCode\WireCore\Widgets\Widget;
```

Každý widget podporuje:

```php
->heading(string|Closure|null $heading)          // titulek widgetu
->description(string|Closure|null $description)  // podtitulek
->columnSpan(int|string $span)       // column span gridu (1-12, 'full')
->extraAttributes(array|Closure $attrs) // HTML atributy na kartě widgetu; `class` se sloučí
->hidden(bool|Closure $hidden)       // řízení viditelnosti
->visible(bool|Closure $visible)     // řízení viditelnosti
->permission(string $permission)     // autorizace přes Gate
->authorize(string $ability)         // autorizace přes Gate ability
->authorizeUsing(Closure $callback)  // vlastní autorizační callback
->filter(array $options, ?string $default = null)  // select, který řeší server
->lazy(bool $condition = true)       // odložit první render
->headerActions(array $actions)      // tlačítka v hlavičce widgetu
```

Widgety se vykreslují přes Blade pohledy a podporují `toHtml()` / `__toString()` pro přímý výstup.

`extraAttributes()` míří na nejvnější element widgetu — kartu s rámečkem a stínem
— u každého vestavěného widgetu včetně tabulkového. `class` se přidá k vlastním
třídám karty, nenahradí je; `true` zapíše holý atribut a `false` nebo `null` ho
vynechá. Položky uvnitř widgetu (`Stat`, `ListItem`, `ProgressItem`, `ChartItem`)
přijímají vlastní `extraAttributes()` stejně, na elementu, který každou z nich kreslí:

```php
StatsOverviewWidget::make()
    ->extraAttributes(['class' => 'ring-1 ring-primary-200', 'data-widget' => 'kpis'])
    ->stats([
        Stat::make('Revenue', '$12,430')->extraAttributes(['data-kpi' => 'revenue']),
    ]);
```

---

## Polling

Všechny widgety podporují automatické obnovení přes Livewire polling.

```php
use NyonCode\WireCore\Widgets\Concerns\HasPolling;
```

### Použití

```php
StatsOverviewWidget::make()
    ->poll('30s')
    ->stats([...])

ChartWidget::make()
    ->poll('60s')
    ->pollOnlyVisible()            // pozastavit polling, když je widget mimo obrazovku
```

### Polling API

```php
->poll(?string $interval = '5s')           // '5s', '10s', '30s', '60s', atd.
->getPollingInterval(): ?string
->isPolling(): bool
->pollOnlyVisible(bool $only = true)       // pollovat jen když viditelné ve viewportu
->isPollingOnlyVisible(): bool
->getPollingDirective(): ?string           // vrací řetězec wire:poll direktivy
```

`poll()` a `pollOnlyVisible()` jsou stejná jména, jaká používá tabulka. Starší `pollingInterval()` a
`pollingOnlyVisible()` dál fungují, vyvolají upozornění na zastarání a ve 3.0 zmizí.

> **Polling je ve výchozím stavu vědomý si viditelnosti.** `pollOnlyVisible` je výchozí `true`, takže widgety používají `wire:poll.visible` a pozastavují requesty, když jsou vyscrollovány mimo dohled. Zavolejte `->pollOnlyVisible(false)` pro udržení obnovování mimo obrazovku.

<a id="a-tick-refreshes-the-widget-not-the-dashboard"></a>
### Tik obnoví widget, ne celý dashboard

Holé `wire:poll` je `$refresh` — Livewire vykreslí celou komponentu. Na dashboardu
to znamená, že jeden pollující widget překreslí každý další widget vedle sebe
i případnou tabulku na stránce: naměřeno na mřížce dvanácti widgetů **6,5 ms
a 57 219 B**, aby se doručilo 3 940 B jednoho widgetu.

Tik proto widget pojmenuje. Každý widget nese klíč a mřížka ten pollující ukotví:

```blade
<div wire:poll.30s.visible="refreshWidget('w1')">   {{-- [tl! focus] --}}
    <div wire:partial="widget-w1"> … </div>         {{-- [tl! focus] --}}
</div>
```

`WithWidgets::refreshWidget()` vykreslí jen ten widget a odpověď nese pouze jeho
markup. Není co nastavovat — takhle se pollující widget prostě chová.

Klíče se odvozují z pozice widgetu v `getWidgets()`, takže skrytí jednoho
widgetu ostatní nepřečísluje. Tam, kde se pořadí deklarace bude nejspíš měnit,
si klíč pojmenujte sami:

```php
StatsOverviewWidget::make()
    ->key('revenue')               // [tl! focus]
    ->poll('30s')
    ->stats([...])
```

Pokud klíč při dalším requestu nic nepojmenuje — widget byl skryt, přestal
pollovat nebo zmizel — tik se vrátí k plnému renderu, místo aby odpověděl půlkou
stránky.

> **Mřížka dodá bundle z wire-core, když nějaký widget polluje.** Kotva je jen
> atribut; kód, který oblast aplikuje, je v `wire-core-dropdown.js`. Dashboard bez
> rozbalovací nabídky, modalu nebo tabulky nemá jiný důvod ho načíst, takže si o něj mřížka
> řekne — jinak by odpověď dorazila a na stránce by se nezměnilo nic.

---

<a id="filters"></a>

## Filtry

Widget může nést select, který zúží, co ukazuje — a výběr se řeší **na serveru**,
což je jediné místo, kde to jde, protože closure, která z klíče filtru dělá data,
je PHP.

```php
ListWidget::make()
    ->heading('Recent orders')
    ->filter(['week' => 'This week', 'month' => 'This month'], 'week')   // [tl! focus]
    ->items(fn (?string $filter) => $this->orders($filter))              // [tl! focus]
```

`filter()` je na základní třídě widgetu, takže ho má každý typ: datasety grafu,
položky seznamu i řádky progress nástěnky berou stejný tvar closure.

### Jak round trip funguje

Select zavolá `filterWidget()` na hostitelské komponentě. Hostitel si volbu
zapíše proti klíči widgetu, před renderem ji do widgetu vrátí a odpoví **jen
markupem toho jednoho widgetu** — stejnou `wire:partial` oblastí, jakou používá
tik pollingu:

```blade
<select wire:change="filterWidget('w0', $event.target.value)">   {{-- [tl! focus] --}}
    <option value="week" selected>This week</option>
    <option value="month">This month</option>
</select>
```

Tři důsledky, které stojí za to znát:

- **Výběr přežije.** Žije na hostiteli (`$widgetFilters`), ne na widgetu — widget
  se z deklarace staví znovu při každém requestu a nemůže si pamatovat nic.
- **Widget odpovídá jen za volby, které vyjmenoval.** Klíč i hodnota cestují v
  requestu, takže hodnota, kterou widget nikdy nenabídl, se ignoruje, místo aby
  skončila ve vašem `match`.
- **Widget bez filtru spadne zpět na plný render**, jako každé volání, které
  nezařadilo žádnou oblast.

> **Dřív to nedělalo nic.** Před 2.0 žil filtr jen na `ChartWidget` a řešil se v
> prohlížeči: Alpine `updateChart()` přiřadil `this.labels` a `this.datasets`
> zpátky na graf, se kterým byl sestaven, takže změna výběru překreslila
> identický graf a closure na datasety nikdy neběžela s ničím jiným než se svou
> výchozí hodnotou.

---

<a id="deferred-rendering"></a>

## Odložené vykreslení

Widget, jehož číslo stojí dotaz, na který nemá zbytek stránky čekat, může nejdřív
nakreslit placeholder a načíst se až potom:

```php
StatsOverviewWidget::make()
    ->heading('Lifetime revenue')
    ->lazy()                       // [tl! focus]
    ->stats([Stat::make('Revenue', $this->lifetimeRevenue())])
```

Mřížka vykreslí skeleton kartu o velikosti widgetu, `wire:init` zavolá na
hostiteli `loadWidget()` a odpověď nese markup toho jednoho widgetu jako
`wire:partial` oblast. Stránka je interaktivní dřív, než se číslo vrátí.

**Po načtení zůstane widget načtený.** Hostitel si zapamatuje, které widgety už
načetl. Při dalším automatickém obnovení, změně filtru nebo novém vykreslení tak
zobrazí skutečný widget, nikoli znovu jeho zástupnou podobu.

**Místo indikátoru načítání se zobrazí karta** — mřížka už má určené rozložení
a příliš nízká zástupná karta by při načtení widgetu způsobila poskočení stránky.
Nadpis se zobrazí hned, protože ho server zná předem. Zástupné pruhy navíc
pomocí `aria-busy` a živé oblasti oznamují, že se obsah načítá.

> **Odložené vykreslení použijte až jako poslední možnost.** Framework se snaží
> vykreslovat obsah rychle, místo aby jeho zobrazení odkládal: HTML připravené
> předem zachová celý DOM, nezpomalí otevření stránky a nevyžaduje další
> vykreslení v prohlížeči. `lazy()` se hodí pro widget, který se načítá pomalu,
> ne pouze pro widget s velkým obsahem.

---

<a id="writing-your-own-widget"></a>

## Vlastní widget

Dva soubory — třída, která řeší stav, a Blade pohled, který ho kreslí — a
generátor napíše oba:

```bash
php artisan make:wire-widget Revenue
```

```text
app/Widgets/RevenueWidget.php
resources/views/widgets/revenue.blade.php
```

Třída rozšiřuje `Widget`, pojmenuje pohled ve `viewName()` a předá mu data z
`getViewData()`; `$widget` je uvnitř pohledu vždy v rozsahu. Všechno z této
stránky — polling, filtry, odklad, column span, autorizace — na něm funguje bez
jediného dalšího řádku.

```php
namespace App\Widgets;

use App\Models\Invoice;
use NyonCode\WireCore\Widgets\Widget;

class RevenueWidget extends Widget
{
    protected function viewName(): string      // [tl! focus]
    {
        return 'widgets.revenue';              // [tl! focus]
    }

    protected function getViewData(): array    // [tl! focus:start]
    {
        return [
            'value' => Invoice::whereMonth('paid_at', now()->month)->sum('total'),
        ];
    }                                          // [tl! focus:end]
}
```

Existující pohled se nikdy nepřepíše — opětovné spuštění generátoru bývá o tom
dostat zpátky třídu, a nahradit markup, který někdo napsal, není obchod, který
si generátor smí dovolit. Třídu přepíšete přepínačem `--force`.

Obě šablony jsou publikovatelné, takže aplikace může změnit, co generátor
vyrábí:

```bash
php artisan vendor:publish --tag=wire-core::stubs
```

Skončí v `stubs/wire-core/`, jmenně oddělené podle balíčku, aby si dva balíčky se
`stubs/dashboard.stub` nepřepsaly navzájem — a generátor je čte odtamtud.
(`stubs/` se zkouší jako druhé, kvůli souboru položenému tam ručně.)

Pro widget, který je jen Blade pohled bez vlastního stavu, sáhněte raději po
[`CustomWidget`](custom.md) — tam není co psát.

---

<a id="header-actions"></a>

## Akce v hlavičce

Widget může nést tlačítka ve své hlavičce — obnovit číslo, exportovat řádky,
označit frontu jako přečtenou:

```php
use NyonCode\WireCore\Actions\Action;

StatsOverviewWidget::make()
    ->heading('Open tickets')
    ->headerActions([                                              // [tl! focus:start]
        Action::make('refresh')
            ->label('Refresh')
            ->icon('outline:arrow-path')
            ->action(fn () => $this->recount()),
        Action::make('report')->label('Full report')->url(route('tickets.report')),
    ])                                                             // [tl! focus:end]
    ->stats([Stat::make('Waiting', $this->waiting())])
```

`headerActions()` je stejný slovník, jaký používá hlavička schema sekce a
infolist entry — jeden vlastník, `Foundation\Concerns\HasActions` — takže akce
napsaná pro jednu z těch ploch tu funguje beze změny. Kreslí je každý typ
widgetu, každý ve své hlavičce.

### Co widgetová akce je a co není

Spustí svůj **callback** na serveru a widget se pak překreslí — ta jedna oblast,
jako u tiku pollingu. Není to *životní cyklus* akce:

| Funguje | Nefunguje |
| --- | --- |
| `->action(fn () => …)` | `->requiresConfirmation()` |
| `->url(…)`, `->openUrlInNewTab()` | `->form([...])`, `->slideOver()`, `->modal()` |
| `->label()`, `->icon()`, `->color()`, `->tooltip()` | `->wizard()` |
| `->hidden()` / `->visible()` | mountování a cokoli, co se vrací do namountované akce |

Akce, která svůj vlastní widget *odstraní* — tlačítko „Dismiss“, jehož callback
překlopí to, co čte `visible()` widgetu — se zodpoví plným renderem. Partial umí
element nahradit, ne smazat.

Je to stejný obchod, jaký uzavírají akce infolist entry, a ze stejného důvodu:
widget se z deklarace staví znovu při každém requestu, takže tlačítko nese
*jméno*, ne closure, a není do čeho se vracet. Akce, která se musí nejdřív
zeptat, patří na stránku — hostitel skládající `WithActions` vlastní modal host —
nebo dovnitř [`CustomWidget`](custom.md), jehož pohled vykreslí
`<x-wire-actions::button>`.

### Jak se vůbec dostane k Action

Stojí za jeden odstavec, protože je to vrstvové pravidlo frameworku v malém.
`Widgets` a `Actions` jsou sourozenecké moduly a ani jeden nesmí importovat ten
druhý, takže nic v hostiteli widgetů neví, co je `Action`: widget najde akci
podle jména a odpoví kontraktem `Foundation\Contracts\ActionContract`, a
`Foundation\Contracts\RunsComponentActions` — registrovaný v kontejneru,
implementovaný na straně Actions — je to, co callback spustí. Widget v balíčku,
který modul Actions nevyžaduje, se pořád zkompiluje; jeho tlačítka jen nemají co
spouštět.

---

<a id="customisable-dashboards"></a>

## Přizpůsobitelné dashboardy

Dashboard může nechat každého uživatele rozhodnout, které widgety na něm jsou, v
jakém pořadí a jak velké. **Ve výchozím stavu je to vypnuté** a dashboard, který
nic neřekne, se chová přesně jako dnes — žádné úložiště se nečte a layoutem je
deklarace.

```php
class SalesDashboard extends Dashboard
{
    public function customisable(): bool   // [tl! focus]
    {
        return true;                       // [tl! focus]
    }

    public function widgets(): array
    {
        return [/* … */];
    }
}
```

Layout se ukládá podle `(klíč dashboardu, uživatel)` přes totéž
[úložiště preferencí](../../table/advanced.md#prepinani-sloupcu), jaké používá
rozložení sloupců tabulky — konfiguruje se ale zvlášť, pod `wire-core.preferences`,
protože jestli layout dashboardu stojí za řádek v databázi je vlastní otázka. Bez
nakonfigurovaného driveru dashboard dál funguje, jen si nic nepamatuje.

### Co se ukládá

Seřazený seznam toho, co je *umístěné*, každá položka se šířkou a výškou:

```php
['widgets' => [
    ['key' => 'revenue', 'w' => 2, 'h' => 1],
    ['key' => 'orders',  'w' => 1, 'h' => 2],
]]
```

Pozice plyne z pořadí a velikost ze dvou čísel; výsledek poskládá CSS Grid.
Žádné souřadnice, takže není co kolidovat ani jakou díru přeskládávat — a taky
není jak widget přibít na konkrétní buňku. `w` je rozpon sloupců (1–4), `h`
rozpon řádků (1–6).

### Pravidla, která stojí za to znát

- **Seznam je to, co je umístěné.** Deklarovaný widget, jehož klíč v něm není,
  na dashboardu není — je k dispozici k vrácení. Jedno pravidlo dělá dvě práce
  místo příznaku `hidden` vedle pořadí, který by s ním mohl nesouhlasit.
- **Prázdný seznam není totéž co žádný layout.** Nic uloženého znamená, že
  rozhoduje [výchozí rozložení](#kde-zacina-vychozi-rozlozeni) dashboardu —
  a bez něj deklarace — to musí vidět uživatel, který se dashboardu nikdy
  nedotkl. Uložený prázdný seznam znamená, že někdo všechno sundal, a má na
  prázdný dashboard nárok.
- **Layout je preference, nikdy oprávnění.** Widget, který layout umístí a
  `visible()` nebo `permission()` skryje, zůstane skrytý.
- **Klíč, který deklarace už nemá, se zahodí.** Layout nedokáže vykouzlit zpátky
  widget, který vlastník dashboardu přejmenoval nebo odebral.
- **Bag přichází z requestu**, takže velikost mimo mřížku se ořízne a klíč
  uvedený dvakrát se umístí jednou, na své první pozici.

### Aby výška něco znamenala, musí být řádek

Dlaždice s `row-span-2` potřebuje řádky známé výšky, takže mřížka, která takovou
dlaždici má, dostane výchozí výšku řádku a dlaždice si scrollují vlastní obsah
místo aby řádek natahovaly. Mřížka, kde nic řádky nepřesahuje, tu výchozí výšku
nikdy nedostane — karta je tam pořád vysoká podle obsahu, přesně jako dřív.

### Kde začíná: výchozí rozložení

Dashboard, který nabízí katalog widgetů, by neměl nováčkovi postavit před oči
celý katalog. `defaultLayout()` říká, které widgety člověk uvidí, než si cokoli
uspořádá; každý další deklarovaný widget začíná v zásobníku.

```php
use NyonCode\WireCore\Widgets\Dashboard;

final class ProductionDashboard extends Dashboard
{
    public function customisable(): bool
    {
        return true;
    }

    public function defaultLayout(): ?array                                // [tl! focus:start]
    {
        return auth()->user()?->hasRole('technician')
            ? ['queue' => 'L', 'kpi']                                      // zkušebna pracuje ze své fronty
            : ['kpi' => 'L', 'attention' => [2, 1], 'queue' => 'M'];
    }                                                                      // [tl! focus:end]

    public function widgets(): array
    {
        return [/* kpi, attention, queue, money, … — každý s vlastním key() */];
    }
}
```

Pořadí je pevné: **vyhrává rozložení, které si uživatel uložil**; bez něj se
umístí výchozí rozložení; bez výchozího všechno, co je deklarované. „Obnovit“
zapomene uložené rozložení, takže se vrátí k výchozímu, ne k celé deklaraci —
a protože výchozí rozložení je skutečné umístění, widgety, které vynechává, jsou
v zásobníku hned při prvním otevření úprav.

Zápis jsou klíče v pořadí, každý volitelně s velikostí:

- holý klíč dostane svou první nabízenou velikost, jako by přišel ze zásobníku;
- `klíč => [šířka, výška]` se přichytí k nejbližší velikosti, kterou widget na
  téhle mřížce nabízí, takže výchozí rozložení nedá widgetu velikost, kterou
  jeho deklarace odmítá;
- `klíč => 'L'` jmenuje jednu z [pojmenovaných velikostí](#zasobnik) widgetu;
  jméno, které nedeklaruje, spadne na velikost při přidání.

Klíč, který dashboard nedeklaruje, se zahodí — stejné pravidlo jako u uloženého
rozložení. `defaultLayout()` se ptá při každém vykreslení, takže smí záviset na
tom, kdo se dívá — kvůli tomu je to metoda, ne konstanta. Ručně psaný hostitel
odpovídá na tutéž otázku chráněnou `defaultWidgetLayout()` a
`hasStoredWidgetLayout()` řekne, na které z obou se uživatel dívá: hotové
ovládání nabízí „Obnovit“ jen tehdy, když má uživatel co zapomenout.

### Jak se přeskládá

Úpravy jsou **režim**, ne trvalá sada úchytů. `Upravit` odhalí úchyty a
stepper­y velikosti; `Uložit` uspořádání zachová, `Zrušit` ho zahodí, `Zpět na
výchozí` layout úplně zapomene a vrátí to, co dashboard deklaruje.

Metody dává hostitelský trait; chrome kolem mřížky je vaše, protože patří
tomu, kdo dashboard vykresluje, ne mřížce:

```blade
@if($editingWidgets)
    <button wire:click="saveWidgetLayout">Save layout</button>       {{-- [tl! focus] --}}
    <button wire:click="cancelEditingWidgets">Cancel</button>        {{-- [tl! focus] --}}
    <button wire:click="resetWidgetLayout">Reset to default</button> {{-- [tl! focus] --}}
@else
    <button wire:click="startEditingWidgets">Customise</button>      {{-- [tl! focus] --}}
@endif

@include('wire-core::widgets.widget-grid', [
    'widgets' => $this->getVisibleWidgets(),
    'columns' => 2,
    'editing' => $editingWidgets,
])
```

**Dokud nedáte Uložit, nic se nezapíše.** Uspořádání žije po dobu režimu v draftu
na komponentě — a právě to dává `Zrušit` co zahodit. Živý drag by zapisoval při
každém puštění, takže náhodné chycení by přepsalo layout, se kterým byl někdo
spokojený, a nešlo by to vzít zpět.

**Drag nestojí žádný JavaScript.** Je to `x-sort`, vlastní Alpine plugin
Livewiru, který si s sebou nese SortableJS i ducha při tažení. Dlaždici umísťuje
server: puštění nahlásí „tenhle klíč, tahle pozice“, draft se přeskládá a mřížka
se překreslí. Buňky nesou `wire:key`, takže je morph páruje podle klíče, ne
podle pozice, a puštěné DOM se s odpovědí nemůže rozejít.

**Změna velikosti jsou steppery, ne tažení za roh.** Rozpon je 1–4 sloupce a 1–6
řádků, takže dosažitelných velikostí je jedenáct a tlačítko říká, kterou dostanete.
Widget, který [své velikosti pojmenuje](#zasobnik), dostane místo nich ta jména —
`S`, `M`, `L` — protože tři velikosti jsou tři volby a stepper by k nim uživatele
vedl po jednom sloupci, aniž by řekl, kde cesta končí.

**Widget dopadne tam, kde je obrys.** Během tažení nechává SortableJS kopii
dlaždice tam, kam by dopadla; mřížka ji kreslí jako cíl — čárkovaný obrys přes
zesvětlenou dlaždici — takže čtenář vidí, kam widget půjde, ještě než ho pustí.
Je to třída na buňce (`sortable-ghost`), takže ani tohle nestojí žádný
JavaScript.

### Ukládání průběžně

Uložit a Zrušit existují proto, aby náhodné tažení nepřepsalo rozložení.
Dashboard, který je pracovním nástrojem — otevřený celé dopoledne, přeskládaný
mimochodem — má opačný problém: zapomenuté Uložit ztratí víc než náhodné
tažení a „Obnovit“ stačí jako zpět. `autosave()` ukládá každou změnu hned:

```php
public function autosave(): bool
{
    return true;   // každý přesun, změna velikosti, přidání i odebrání se uloží hned
}
```

Režim zůstává — úchyty a zásobník se objeví jen při úpravách — ale končí
tlačítkem **Hotovo** místo Uložit a Zrušit, protože už není co zahodit. Ručně
psaný hostitel odpovídá metodou `autosavesWidgetLayout()`.

### API režimu úprav

```php
->startEditingWidgets(): void      // otevřít režim, z aktuálního uspořádání
->saveWidgetLayout(): void         // zachovat ho
->cancelEditingWidgets(): void     // zahodit draft
->resetWidgetLayout(): void        // zapomenout layout; zpět na deklaraci
->moveWidget(string $key, int $position): void
->resizeWidget(string $key, int $width, int $height): void
public bool $editingWidgets
public array $widgetLayoutDraft
```

Na dashboardu, který se nepřihlásil, všechny nedělají nic — jsou to veřejné
Livewire metody, takže je prohlížeč může zavolat, kdy se mu zachce.

Co ručně psaný hostitel `WithWidgets` přepisuje, aby odpověděl na otázky, na
které `Dashboard` odpovídá metodami `defaultLayout()`, `autosave()` a
`maxWidgets()`:

```php
protected function defaultWidgetLayout(): ?array   // zápis výchozího rozložení, nebo null pro deklaraci
protected function autosavesWidgetLayout(): bool   // výchozí false — Uložit a Zrušit
protected function maxWidgets(): ?int              // výchozí null — bez limitu
public function hasStoredWidgetLayout(): bool      // uživatel má vlastní rozložení
public function widgetLimitReached(): bool         // umístěno tolik, kolik maxWidgets() dovolí
```

### Zásobník

Widgety, které si uživatel může dát na dashboard, ale nemá je tam. Objeví se s
režimem úprav a je s mřížkou **jeden drag** — vytažená dlaždice se vrátí do
zásobníku, vtažená přistane na dashboardu. Tlačítka dělají totéž pro toho, kdo
ukazovací zařízení nepoužívá.

```php
StatsOverviewWidget::make()
    ->key('revenue')
    ->heading('Revenue')
    ->group('Money')            // [tl! focus]
    ->sizes([[2, 1], [4, 2]])   // [tl! focus]
    ->stats([Stat::make('Total', $this->revenue())])
```

**`group()` je nadpis v zásobníku a nic víc.** Na dashboardu samotném nic
neseskupuje — tam rozhoduje uživatelovo pořadí. Widgety bez skupiny jdou první,
v jednom prostém běhu: jedna skupina je nadpis nad vším, což je nadpis, který nic
neříká.

**`sizes()` zúží velikosti, ve kterých se widget nabízí**, jako dvojice
`[šířka, výška]`. Řádek se sparklinou není dlaždice 1×1 a jediné číslo není 4×6 —
a nechat to uživatele zjistit tažením je horší než mu to nenabídnout. První
dvojice je velikost, se kterou widget přistane. Bez deklarace zůstává celá
mřížka: 1–4 sloupce a 1–6 řádků.

Dvojice jsou *nabídka*, ne slib o úložišti: layout, který dorazí s velikostí
mimo ně, se pořád jen ořízne na mřížku, protože uložený layout může přežít
deklaraci, která ho utvářela.

**Steppery jsou ta nabídka, vykreslená.** Tlačítka šířky procházejí nabídnuté
šířky — s výškou, ve které se ta šířka nabízí, takže z deklarace `[[2, 1], [4, 2]]`
jsou dosažitelné obě dvojice — a tlačítka výšky procházejí výšky nabídnuté
v aktuální šířce, takže tlačítko výšky nikdy neposune dlaždici do stran. Tlačítko,
které už nemá kam, se vykreslí zakázané; je to jediné místo, kde uživatel nabídku
vidí.

**Šířku navíc omezují `columns()` samotného dashboardu.** Dlaždice širší než její
mřížka se neořízne: CSS Grid chybějící sloupec *přidá* a všechny ostatní dlaždice
na dashboardu se zmáčknou do zbytku. Tříslupcový dashboard proto čtvrtý sloupec
nenabídne a cokoli pošle prohlížeč se na cestě dovnitř přichytí na tutéž odpověď —
jeden vlastník, `Widgets\Support\WidgetSizeOffer`, pro obě meze i pro tlačítka.

**„Odebraný“ a „dostupný“ je týž stav.** Nikde se nezaznamenává, že byl widget
sundán — prostě už není v layoutu, a to ho vrací do zásobníku. Jedno pravidlo
dělá dvě práce, takže si nemohou odporovat.

Widget, který skrývá politika, se nikdy nenabídne: zásobník s něčím, co po
přidání zmizí, je horší než zásobník, který to nenabízí.

**Zásobník říká, co widget ukazuje.** Jeho `description()` se kreslí pod
nadpisem — v zásobníku se člověk rozhoduje, co si na dashboard dá, a samotný
nadpis mu to málokdy řekne. **Velikosti lze pojmenovat** klíči u dvojic:

```php
StatsOverviewWidget::make()
    ->key('queue')
    ->heading('Fronta zkušebny')
    ->description('Kusy čekající na zkušebnu, nejstarší první.')          // [tl! focus]
    ->sizes(['S' => [1, 1], 'M' => [2, 1], 'L' => [4, 1]])            // [tl! focus]
    ->stats([Stat::make('Čeká', $this->waiting())])
```

Editor pak místo stepperů kreslí `S M L`. Jména platí buď pro všechny, nebo pro
žádnou — jedna nepojmenovaná dvojice ponechá steppery — a každé tlačítko říká
velikost tak, jak je *na téhle mřížce*: na dvousloupcovém dashboardu jsou `M`
a `L` stejné a vyhraje první jméno, stejně jako první dvojice.

**Limit se řekne v zásobníku.** `maxWidgets()` na dashboardu (nebo hostiteli)
odmítne widget nad limit na serveru; zásobník pak ukáže proč a schová tlačítka
pro přidání, místo aby nabízel kliknutí, které nic neudělá. Omezuje to, co
uživatel přidává — výchozí nebo uložené rozložení z doby před limitem zůstane,
jak je.

### API zásobníku

```php
->group(?string $group)                    // nadpis v zásobníku, pod kterým se widget nabízí
->sizes(array $sizes)                      // [[w, h], …] nebo ['S' => [w, h], …] — pojmenované velikosti jsou tlačítka
->getGroup(): ?string
->getSizes(): array
->getSizeLabel(int $width, int $height): ?string   // jméno deklarované velikosti
->hasNamedSizes(): bool                    // každá nabízená velikost má jméno
->getDefaultSize(): array                  // první nabídnutá dvojice, nebo [1, 1]
```

na hostiteli:

```php
->placeWidget(string $key, int $position): void   // přidat, nebo přesunout, když už tam je
->removeWidget(string $key): void
->getAvailableWidgets(): array                    // skupina => widgety, pro zásobník
->widgetLimitReached(): bool                      // zásobník pak nenabízí tlačítka pro přidání
->widgetGridData(?int $columns = null): array     // všechno, co view mřížky potřebuje
```

`widgetGridData()` je jedno volání místo pěti klíčů k poskládání, protože čtyři z
nich se spolu musí shodnout: mřížka bez `available` nakreslí prázdný zásobník a
mřížka bez `trayGroup` dá zásobník a mřížku do různých drag skupin, takže mezi
nimi dlaždice nepřejde. Ani jedno není nikde chyba.

```php
public function render()
{
    return view('wire-core::widgets.widget-grid', $this->widgetGridData(2));
}
```

### Co smí měnit prohlížeč

Hostitel drží čtyři veřejné vlastnosti, protože drag dělá round tripy a widget
si přes ně nic nepamatuje: rozpracovaný draft, jestli je editor otevřený, výběr
filtru u každého widgetu a které odložené widgety už se načetly. **Všechny čtyři
jsou `#[Locked]`** — každá změna má metodu a metoda je místo, kde se klíč
kontroluje proti deklaraci a velikost proti mřížce:

```php
moveWidget() placeWidget() resizeWidget() removeWidget()   // uspořádání
startEditingWidgets() saveWidgetLayout() cancelEditingWidgets() resetWidgetLayout()
filterWidget() loadWidget() callWidgetAction() refreshWidget()
```

Ukládání navíc zúží zapisované na klíče, které dashboard deklaruje — což zároveň
uklidí uložené rozložení po starší deklaraci: přejmenovaný widget se přestane
vozit s sebou při prvním uložení.

### Víc než jedno rozložení

`savedLayouts()` je druhá půlka opt-inu a je oddělená proto, že ta přání jsou
dvě: `customisable()` říká „tohle si smíš přeskládat", tohle říká „smíš si držet
víc uspořádání".

```php
class SalesDashboard extends Dashboard
{
    public function customisable(): bool { return true; }
    public function savedLayouts(): bool { return true; }   // [tl! focus]
}
```

Jede po tomtéž úložišti — uložené rozložení **je** rozložení tohohle dashboardu
pod jménem, což je dimenze `view`, kterou store nese od doby, kdy patřil
tabulce. Ovládání dostane „Uložit jako…" vedle Upravit a přepínač ve chvíli, kdy
je mezi čím přepínat.

| Metoda | Co dělá |
| --- | --- |
| `saveWidgetLayoutAs(string $name)` | Uloží uspořádání na obrazovce pod jménem, stejnojmenné přepíše |
| `applyWidgetLayout(string $name)` | Vrátí uložené uspořádání na dashboard |
| `deleteWidgetLayout(string $name)` | Zapomene ho; rozložení na obrazovce zůstane |
| `getWidgetLayoutNames(): array` | Jména, která si uživatel uložil, pro vlastní přepínač |

**Použití je kopie, ne ukazatel.** Uložené uspořádání se zapíše na aktuální
rozložení, takže si nikdo nemusí pamatovat, které jméno je zrovna v používání, a
odpověď přežije reload bez druhého kusu uloženého stavu, který by mohl tomu
prvnímu odporovat. Výběr jména je sloveso, ne režim, ve kterém pak jste.

Uložení při otevřeném editoru bere **draft** — to, na co se uživatel dívá. Na
dashboardu, který nikdo nepřeskládal, se uloží to, co ukazuje mřížka: jméno nad
„deklarací" by nevracelo nic.

### Hotové ovládání

Metody si můžete volat, odkud chcete — ale běžný případ je hotový:

```blade
@include('wire-core::widgets.partials.widget-layout-controls')
@include('wire-core::widgets.widget-grid')
```

Obojí na dashboardu, který nikdo přeskládat nesmí, nevykreslí nic, takže je
bezpečné je includovat bez podmínky a není co držet v souladu. `DashboardPage` ve
wire-panels už oboje includuje, takže deklarovaný dashboard s `customisable()` je
přeskládatelný bez jediného vlastního view.

Samostatný balíček na to není. Úložiště je wire-core, stránka wire-panels a
widgety patří aplikaci — modul by nevlastnil nic, a „volitelné“ už znamená
`customisable()` a konfigurace driveru.

### Co je potřeba, aby to celé fungovalo

```php
// config/wire-core.php — nebo to nech být a layouty budou žít jen po dobu stránky
'preferences' => ['default' => 'database'],
```

```bash
php artisan vendor:publish --tag="wire-core::migrations"   # pro database driver
php artisan migrate
```

```php
class SalesDashboard extends Dashboard
{
    public function customisable(): bool { return true; }

    public function widgets(): array
    {
        return [
            StatsOverviewWidget::make()->key('revenue')->heading('Revenue')  // [tl! focus]
                ->group('Money')->sizes([[2, 1], [4, 2]])                    // [tl! focus]
                ->stats([Stat::make('Total', $this->revenue())]),
        ];
    }
}
```

Každý widget na přizpůsobitelném dashboardu potřebuje vlastní `key()`. Bez něj se
klíč odvodí z *pozice* widgetu, a uložený layout adresuje widgety podle klíče —
takže vložení widgetu navrch deklarace by způsobilo, že každý uložený layout
popisuje jiné widgety než včera, a stránka se přitom vykreslí. Přizpůsobitelný
dashboard to raději odmítne.

---

<a id="dashboard-layout-withwidgets"></a>

## Autorizace

Widgety dědí autorizaci z `HasVisibility`, který používá trait `HasAuthorization`. Detaily viz [Autorizace](#autorizace).

```php
StatsOverviewWidget::make()
    ->permission('view-dashboard-stats')
    ->stats([...])

ChartWidget::make()
    ->authorize('view-revenue-chart')
    ->heading('Revenue')

CustomWidget::make()
    ->authorizeUsing(fn ($user) => $user->hasRole('manager'))
    ->view('dashboard.manager-panel')
```

Neautorizované widgety jsou automaticky vyloučeny z `getVisibleWidgets()`.

---

<a id="widget-api-reference"></a>

## Reference Widget API

### Widget (základní třída)

```php
Widget::make(): static                              // statická factory
->heading(string|Closure|null $heading): static
->getHeading(): ?string
->description(string|Closure|null $description): static
->getDescription(): ?string
->key(string $key): static
->getKey(): ?string
->usesPartialAnchor(): bool                         // true, když ho cílí tik, načtení nebo filtr
->render(): View
->toHtml(): string
```

Zděděné z traitů:

```php
->columnSpan(int|string $span): static       // HasColumnSpan
->getColumnSpan(): int|string

->rowSpan(?int $span): static           // HasRowSpan — 1–6, null je jeden řádek podle obsahu
->getRowSpan(): ?int
->spansRows(): bool

->group(?string $group): static             // nadpis v zásobníku, pod kterým se nabízí
->sizes(array $sizes): static               // [[w, h], …] nebo ['S' => [w, h], …] — velikosti, které smí mít
->getGroup(): ?string
->getSizes(): array
->getSizeLabel(int $width, int $height): ?string
->hasNamedSizes(): bool
->getDefaultSize(): array

->ignoresDashboardFilters(bool $ignores = true): static   // CanIgnoreDashboardFilters
->isIgnoringDashboardFilters(): bool

->extraAttributes(array|Closure $attrs): static // HasExtraAttributes — na kartě, `class` se sloučí
->getExtraAttributes(): array

->poll(?string $interval = '5s'): static // HasPolling
->pollOnlyVisible(bool $only = true): static

->lazy(bool $condition = true): static       // CanBeLazy
->isLazy(): bool

->filter(array $options, ?string $default = null): static   // HasWidgetFilter
->activeFilter(?string $filter): static
->applyFilter(?string $filter): static       // ignoruje klíč, který widget nenabízí
->getFilterOptions(): ?array
->getActiveFilter(): ?string
->hasFilter(): bool

->items(array|Closure $items): static        // HasWidgetItems — fn (?string $filter): array
->emptyState(?string $message): static
->getItems(): array
->hasItems(): bool
->getEmptyState(): string

->headerActions(array $actions): static      // HasActions — array<ActionContract>
->actions(array $actions): static            // tentýž seznam pod kanonickým jménem
->action(ActionContract $action): static     // přidat jednu
->getActions(): array                        // viditelné, v pořadí deklarace
->hasActions(): bool
->getFieldAction(string $name): ?ActionContract
->getRenderableActions(): array          // ty, které mají kam odeslat — stačí klíč
->hasRenderableActions(): bool
->getActionExpression(ActionContract $action): ?string

->hidden(bool|Closure $hidden): static       // HasVisibility + HasAuthorization
->visible(bool|Closure $visible): static
->permission(?string $permission): static
->authorize(?string $ability): static
->authorizeUsing(?Closure $callback): static
->isVisible(): bool
->isAuthorized(): bool
```

## Blade komponenty

```blade
<x-wire::widget-grid :widgets="$widgets" :columns="2" />
```

Pohledy, které jednotlivé widgety vykreslují, publikovatelné přes
`vendor:publish --tag=wire-core::views`:

```text
wire-core::widgets.stats-overview
wire-core::widgets.chart
wire-core::widgets.bar-chart
wire-core::widgets.bar-chart.vertical-finance
wire-core::widgets.bar-chart.vertical-system
wire-core::widgets.bar-chart.horizontal-system
wire-core::widgets.progress
wire-core::widgets.list
wire-core::widgets.custom
wire-core::widgets.widget-grid
wire-core::widgets.widget-cell
wire-core::widgets.partials.widget-header
wire-core::widgets.partials.widget-filter
wire-core::widgets.partials.widget-actions
wire-core::widgets.partials.widget-placeholder
wire-core::widgets.partials.list-item
```

## V této sekci

| Stránka | Co pokrývá |
| --- | --- |
| [Statistiky](stats.md) | `StatsOverviewWidget` a hodnotový objekt `Stat` — čísla s trendem |
| [Grafy](charts.md) | `ChartWidget`, `BarChartWidget` a `ChartItem` |
| [Progress](progress.md) | `ProgressWidget` a hodnotový objekt `ProgressItem` — výplň proti cíli |
| [Seznamy](list.md) | `ListWidget` a hodnotový objekt `ListItem` — krátký feed záznamů nebo událostí |
| [Tabulky a vlastní pohledy](custom.md) | `TableWidget` a `CustomWidget` |
| [Dashboardy](dashboards.md) | Skládání widgetů na komponentě a deklarace dashboardu jako vlastníka |

## Související

- [Panely: Stránky](../../panels/pages.md) — `DashboardPage`, stránka, která deklarovaný dashboard vykreslí
- [Akce](../actions/index.md) — tlačítka, která widget může nést
- [Autorizace](../../start/authorization.md) — gate, na kterou se ptá viditelnost widgetu
- [Tabulky](../../table/overview.md) — co vkládá tabulkový widget
