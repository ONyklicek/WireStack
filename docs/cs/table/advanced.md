---
order: 80
summary: "Polling, výkon a ladění: co tabulka stojí na jedno vykreslení a přepínače, které to mění."
---

# Pokročilé funkce

---

## Obsah

1. [Podřádky (rozbalitelné řádky)](#podradky-rozbalitelne-radky)
2. [Souhrnná patička (agregáty)](#souhrnna-paticka-agregaty)
3. [Polling (automatické obnovení)](#polling-automaticke-obnoveni)
4. [Lazy loading](#lazy-loading)
5. [Optimalizace výkonu](#optimalizace-vykonu)
6. [Debugging dotazů](#debugging-dotazu)
7. [SQL debug](#sql-debug)
8. [Layout](#layout)
9. [Přepínání sloupců](#prepinani-sloupcu)
10. [Uložené pohledy](#ulozene-pohledy)
11. [Kontextové menu řádku](#kontextove-menu-radku)
12. [Notifikace pro jednotlivé tabulky](#notifikace-pro-jednotlive-tabulky)
13. [Perzistence stavu v URL](#perzistence-stavu-v-url)
14. [Selektory pro browser testy](#selektory-pro-browser-testy)
15. [Vlastní pohledy](#vlastni-pohledy)

---

<a id="sub-rows-expandable-rows"></a>
## Podřádky (rozbalitelné řádky)

Trait `HasSubRows` zapíná rozbalitelné dětské řádky pro hierarchická data — objednávky → položky, kategorie → produkty, oddělení → zaměstnanci.

### Základní podřádky

```php
use NyonCode\WireTable\Table;
use NyonCode\WireTable\Columns\TextColumn;

$table
    ->model(Order::class)
    ->columns([
        TextColumn::make('number')->searchable()->sortable(),
        TextColumn::make('customer.name')->searchable(),
        TextColumn::make('total')->money('CZK')->sortable(),
        BadgeColumn::make('status')->colors([...]),
    ])
    ->subRows('items')
    ->subRowColumns([
        TextColumn::make('product.name'),
        TextColumn::make('quantity')->alignRight(),
        TextColumn::make('unit_price')->money('CZK'),
        TextColumn::make('subtotal')->money('CZK')->weight('bold'),
    ])
```

Uživatelé vidí vlevo ikonu šipky. Kliknutím se řádek rozbalí a zobrazí dětské řádky pod ním.

### Výchozí stav rozbalení

`subRowsDefaultExpanded()` určuje, kde řádky *začínají*; master chevron v hlavičce
sloupce s chevrony tento výchozí stav mění za běhu a volba přežije stránkování:

```php
$table->subRowsDefaultExpanded()
```

`flattenSubRows()` a `toggleFlattenMode()` byly názvy z 1.x pro totéž a ve 2.0
byly odstraněny — flatten režim nikdy nic nezploštil, jen otevřel všechny řádky.

### Relace podřádků s eager loadingem

`->subRows()` přijímá tečkovou notaci pro relace načtené eager loadem:

```php
$table->subRows('items.product')
```

### Nezávislé filtrování podřádků

```php
$table->subRowsFilterable()
```

Když je zapnuto, tabulka vykreslí samostatné ovládání filtrů pro podřádky vedle hlavních filtrů.

### Vlastní pohled podřádku

Místo sloupců podřádku vykreslete úplně vlastní Blade pohled:

```php
$table->subRowView('components.order-items-detail')
```

```blade
{{-- resources/views/components/order-items-detail.blade.php --}}
<div class="p-4 bg-gray-50">
    <table class="w-full text-sm">
        @foreach($record->items as $item)
            <tr>
                <td>{{ $item->product->name }}</td>
                <td class="text-right">{{ $item->quantity }}×</td>
                <td class="text-right font-bold">
                    {{ number_format($item->subtotal, 2) }} {{ $currency }}
                </td>
            </tr>
        @endforeach
        @if($showTotals)
            <tr class="border-t font-bold">
                <td colspan="2">Total</td>
                <td class="text-right">{{ number_format($record->total, 2) }} {{ $currency }}</td>
            </tr>
        @endif
    </table>
</div>
```

### Livewire stav podřádků

| Vlastnost | Typ | Popis |
|----------|------|-------------|
| `$expandedRows` | `array` | Klíče rozbalených rodičovských záznamů |
| `$flattenMode` | `bool\|null` | Výchozí stav rozbalení — stavová cesta je `rows.expandAll` |

### API podřádků

```php
->subRows(string $relation)              // název Eloquent relace (tečková notace podporována)
->subRowColumns(array $columns)          // Column[] pro podřádky
->subRowView(string $view)              // vlastní Blade pohled (nahrazuje sloupce)
->subRowsFilterable(bool $filterable = true)
->subRowsDefaultExpanded(bool $expanded = true)
->subRowsExpandable(bool $expandable = true)
->subRowsLimit(?int $limit)             // max podřádků před "zobrazit více"
->subRowsToggleLabel(?string $label)
->hasSubRows(): bool
->getSubRowColumns(): array
```

---

<a id="summary-footer-aggregates"></a>
<a id="summary-footer"></a>
## Souhrnná patička (agregáty)

Concern `CanBeSummarized` přidává agregátní řádky patičky — sum, avg, count, min, max, range.

### Souhrn na úrovni sloupce

```php
TextColumn::make('amount')
    ->money('CZK')
    ->summarize('sum', 'Total')

TextColumn::make('price')
    ->money('CZK')
    ->summarize('avg', 'Average')

TextColumn::make('id')
    ->summarize('count', 'Records')

TextColumn::make('rating')
    ->numeric(decimalPlaces: 1)
    ->summarize('min', 'Lowest')

TextColumn::make('score')
    ->numeric()
    ->summarize('max', 'Highest')

TextColumn::make('salary')
    ->money('CZK')
    ->summarize('range')          // ukáže "min - max"
```

### Souhrn na úrovni tabulky

```php
$table
    ->summarizeSum('amount', 'Total Amount')
    ->summarizeAvg('price', 'Avg Price')
    ->summarizeCount('id', 'Total Records')
    ->summarizeMin('rating', 'Min Rating')
    ->summarizeMax('score', 'Max Score')
    ->summarizeRange('salary', 'Salary Range')
```

### Rozsahy souhrnů

Argument `scope` (3. parametr `summarize()`) vybírá, které řádky se agregují.
Výchozí je `'query'` (všechny filtrované řádky, přes DB agregát).
Předejte `'page'` pro agregaci jen aktuální stránky v paměti. Sloupec může nést
více než jeden souhrn:

```php
TextColumn::make('amount')
    ->money('CZK')
    ->summarize('sum', 'Page Total', scope: 'page')    // jen aktuální stránka
    ->summarize('sum', 'Grand Total', scope: 'query')  // všechny filtrované řádky (výchozí)
```

Rozsahy: `'query'` (všechny filtrované), `'page'` (aktuální stránka), `'selection'`
(vybrané řádky), `'subRows'`.

### Vlastní formátování souhrnů

Předejte closuru `format` do `summarize()`, nebo použijte `summaryDecimals()` pro
numerické formátování:

```php
TextColumn::make('revenue')
    ->summarize('sum', format: fn (float $value) => number_format($value, 0, ',', ' ') . ' CZK')

TextColumn::make('total')
    ->summarize('sum')
    ->summaryDecimals(2)                 // → "1 234,50"
```

### Jak to funguje

1. **Rozsah page**: po načtení výsledků `CanBeSummarized` projde Collection a spočítá
   agregát v PHP.
2. **Rozsah query**: SQL-nativní souhrny všech sloupců (sum, avg, count, min,
   max, range) běží jako **jeden** agregační dotaz nad filtrovaným (ale
   nestránkovaným) datasetem; closure, omezení `when()` nebo sloupec přes relaci
   běží zvlášť.
3. **Jedno čtení množiny**: na stránkované tabulce je počet řádků pro stránkování
   průchod týmiž řádky, takže ho render přečte ve stejném dotazu jako součty —
   `COUNT(*)` vedle `SUM` — a „všechny odpovídající řádky“ ve výběru berou počet
   odtud také. Filtr, hledání ani zápis se nikdy neodpoví počtem nebo součtem
   přečteným před nimi. Dotaz, jehož `COUNT(*)` není počet pro stránkování —
   s `GROUP BY`, `HAVING`, `DISTINCT` nebo `UNION` — počítá zvlášť, jako vždy.

### API souhrnů

Tyto metody žijí na **sloupci** (`CanBeSummarized`); kompletní typované API,
včetně zkratek a podmíněné agregace, popisují
[Souhrny](summaries.md).

---

<a id="polling-auto-refresh"></a>
## Polling (automatické obnovení)

Wire Table podporuje dva režimy pollingu: **na úrovni tabulky** (obnoví celou tabulku) a **na úrovni řádku/sloupce** (obnoví konkrétní buňky přes `PollColumn`).

### Polling na úrovni tabulky

```php
$table->poll('5s')                       // obnovit každých 5 sekund
```

Podporované intervaly: `'1s'`, `'2s'`, `'3s'`, `'5s'`, `'10s'`, `'15s'`, `'30s'`, `'60s'`.

### Keep alive (záložky na pozadí)

```php
$table->poll('5s')->pollKeepAlive()
```

Ve výchozím stavu Livewire zastaví polling, když je záložka prohlížeče skrytá. `pollKeepAlive()` to přepíše.

### Jen viditelné (viewport)

```php
$table->poll('5s')->pollOnlyVisible()
```

Pollovat jen když je element tabulky ve viewportu (používá IntersectionObserver).

### Podmíněný polling

```php
$table->poll('5s')
      ->pollWhen(fn () => Job::where('status', 'running')->exists())
```

Polling se spouští/zastavuje podle podmínky. Kontrolováno při každém intervalu.

### Vlastní poll metoda

```php
$table->poll('10s')->pollMethod('refreshData')
```

Místo plného re-renderu volá konkrétní Livewire metodu.

### Detekce změn (přeskočit nezměněné rendery)

```php
$table->poll('5s')->pollChangeDetection()
```

Každý poll normálně znovu spustí celý dotaz, souhrny a DOM morph, i když se nic
nezměnilo. Se zapnutou detekcí změn se mezi polly porovná levný checksum
(`COUNT(*)` + `MAX(updated_at)` filtrovaného dotazu, jeden SQL dotaz) — nezměněný
checksum přeskočí render úplně.

Modely bez timestampů spadnou zpět na vždy renderovat. Když rodičovské timestampy
nezachycují relevantní změny (např. rollup součty nad dětskými řádky), poskytněte
vlastní checksum:

```php
$table->poll('5s')
      ->pollChangeDetection(fn ($query) => (string) $query->max('synced_at'))
```

Closura dostane filtrovaný dotaz (bez řazení) a musí vrátit řetězec, který se
změní vždy, když je potřeba re-render.

Přeskočení renderu je vždy podmíněné tím, že požadavek nezměnil nic, co tabulka
zobrazuje. Livewire slučuje vše, co je pro jednu komponentu ve frontě, do jednoho
požadavku — takže poll tick (nebo uložení inline buňky, které render přeskakuje z
vlastního důvodu) může dorazit společně s tím, jak uživatel mění velikost stránky,
hledání, filtr nebo řazení. V takovém požadavku vyhrává změna a tabulka se
vyrenderuje; přeskočení by nechalo v prohlížeči starý pohled až do další akce
uživatele.

### Tick obnovuje data, ne stránku

Tick odpoví řádky a ničím kolem nich: změněnými řádky s
[řádkovými partials](#radkove-partials), ničím, když se nic nepohnulo, a jinak datovou
oblastí — tabulkou, kartami na mobilu a patičkou se stránkováním — jako jedním
islandem. Toolbar, panely filtrů, modaly a každý plovoucí panel z nich otevřený
(date picker, select, dropdown, kontextové menu řádku) zůstanou přesně tak, jak je
uživatel má.

Dokud je otevřený modal akce, tick neodešle vůbec nic a řádky se doženou prvním
tickem po jeho zavření. Tick, který sdílí požadavek s něčím jiným — polem
vyplněným v tom modalu, změnou velikosti stránky — se vyrenderuje tak, jak tu
druhou změnu potřebuje, protože Livewire o přeskočení rozhoduje až po posledním
volání v požadavku.

Klíče stránky a počet pro výběr cestují s oblastí, takže „vybrat stránku“
a „vybrat všech N“ sledují i tick, který řádky přidal nebo ubral.

---

## Živé tabulky (více uživatelů)

`live()` je polling a detekce změn zapnuté společně, pro případ, kvůli kterému
existují: nad stejnými záznamy sedí víc lidí a každý čeká, že uvidí, co dělají
ostatní.

```php
$table->live()                  // každých 5 s, render jen když se něco pohnulo
$table->live('2s')
$table->live(broadcast: true)   // …a okamžitě, kde je nastavené Echo
```

`live()` je přesně `->poll($interval)->pollChangeDetection()`, takže platí vše ze
sekce výše. Navíc přidává **write generation**: čítač sdílený napříč procesy a
scopovaný podle modelu, který posune každý zápis přes tabulku. Bez něj je detekce
změn slepá vůči zápisu, který dopadne do stejné sekundy jako předchozí checksum —
`updated_at` se ukládá po sekundách, takže takový edit je nerozeznatelný od
žádného, a další tick porovnává proti téže sekundě. Nezobrazil by se pozdě;
nezobrazil by se vůbec. Čítač zároveň naráz zneplatní každý cachovaný řez
tabulky, díky čemuž jde [cachování dotazů](#cachovani-dotazu) a živá tabulka
kombinovat.

### Push místo čekání — `broadcast: true`

`live(broadcast: true)` navíc při každém zápisu přes tabulku vypustí
`TableRecordsChanged` a stránka se na něj přihlásí. Zápis se pak k ostatním
relacím dostane hned po commitu, ne až na jejich dalším ticku.

Událost **nenese žádná data** — je to pobídka „přečti si to znovu“, ne payload
k aplikaci. Každý klient se obnoví přes vlastní komponentu, takže se serverově
znovu vyhodnotí jeho autorizace, filtry, řazení i stránka, přesně jako u pollingu.
Na kanálu tím pádem není nic, co by stálo za odposlech: jméno scopu a nic víc.

**Žádný broadcaster není závislost tohohle balíčku a žádný není zvýhodněný.**
`TableRecordsChanged` je obyčejná laravelí broadcast událost se jmény kanálů jako
stringy a klientská půlka nevolá nic než `window.Echo.private()` a
`window.Echo.leave()`. Takže broadcaster, který Echo ve vaší aplikaci řídí — Pusher,
Ably, Reverb — by to měl přenést bez jakékoli změny tady, nastavený přesně tak,
jak už broadcasting v aplikaci nastavený máte.

Stojí za to oddělit, co je *ověřené*, od toho, co z toho *plyne*: jediný
broadcaster, proti kterému tahle cesta opravdu běžela, je Reverb — driverem
`workbench/scripts/verify-live-broadcast-real.mjs`, který si to potřebné doinstaluje
na vyžádání a **není** součástí CI ani sweepu driverů: žádný broadcaster není
závislost tohohle repozitáře, v žádné sekci žádného manifestu, takže se driver
přeskočí, dokud si to někdo vědomě nepostaví. Že bude fungovat Pusher nebo Ably se
čeká proto, že se balíček dotýká jen těch dvou Echo metod výše — což hlídá
`BroadcasterAgnosticTest` — ne proto, že by to někdo viděl na vlastní oči.

Událost je `ShouldBroadcastNow`, takže **nejde přes frontu**. Zařazený broadcast
by v běžné situaci „fronta nastavená, worker neběží“ zmizel úplně — a *tiše*,
protože polling to zakryje a tabulka se stejně o chvíli později obnoví. Cena za
odeslání inline řečeno na rovinu: zápis čeká na HTTP volání broadcasteru, než
odpoví. Proti lokálnímu Reverbu je to pod milisekundu; proti vzdálenému
broadcasteru, který má špatný den, se to připočte ke každému zápisu — a tabulka,
která si to nemůže dovolit, ať `broadcast` nechá vypnutý a spolehne se na interval.

Vyžaduje to Echo-kompatibilního klienta a broadcast připojení v aplikaci. Obojí
patří aplikaci, ne tomuhle balíčku, a **každé selhání je neškodné**: žádné Echo na
stránce, nenastavené připojení, odmítnutá autorizace kanálu, spadlý socket —
tabulka spadne zpátky na svůj interval. Uživatel dostane pomalejší tabulku, nikdy
ne zastaralou.

**Všechny živé tabulky autorizujete jedním callbackem**, ne řádkem na model:

```php
// routes/channels.php
use NyonCode\WireTable\Support\LiveChannel;

LiveChannel::authorize(fn ($user, string $model) => $user->can('viewAny', $model));
```

Callback dostane **jméno třídy**, ke které kanál patří, už dekódované — drátový
tvar se z balíčku nikdy nedostane ven. Když mají různé tabulky různá pravidla,
větvi podle `$model`; `false` odmítne, jako u každého channel callbacku.

Právě proto drží kanál třídu v jediném segmentu (`wire-table.App-Models-Invoice`,
`-` místo `\`): Laravel kompiluje `{placeholder}` na `([^.]+)`, takže tečkované
jméno třídy by wildcard nechytil vůbec a každý model by potřeboval vlastní ručně
psaný `Broadcast::channel()`. Stojí za to na tom trvat, protože překlep v něm nic
nevyhodí — subscribe se odmítne, push přestane chodit, polling to zakryje, a
broadcastová půlka je mrtvá, zatímco tabulka vypadá v pořádku.

`LiveChannel::for(Invoice::class)` vrátí jméno, když ho potřebujete přímo.

**Pauza pollingu pauzuje i push.** Listener sedí na pollovacím wrapperu, takže
tlačítko Stop — i podmínka `pollWhen()`, která zrovna neplatí — vezmou broadcast
s sebou. U Stopu je to záměr: „přestaň mi tou tabulkou hýbat“ má znamenat obojí.
U `pollWhen()` je dobré o tom vědět, protože ta podmínka je o ceně pollingu, ne
o tom, že updaty nechcete: tabulka, která ji kombinuje s `broadcast: true`,
dokud podmínka neplatí, push nedostane. Když má push přežít, `pollWhen()`
nepoužívejte.

**Balíček za vás neautorizuje.** Neregistruje žádný kanál a nevolá žádnou
policy sám — kdo smí poslouchat, je rozhodnutí aplikace, řečené tam, kde to
Laravel čeká. Co dělá místo toho: odmítá o vynechání mlčet. Subscribe, který
server odmítne, se ohlásí do konzole i s voláním, které to spraví. Je to jediné
selhání, o kterém stojí za to křičet, protože vypadá přesně jako úspěch —
tabulka se dál obnovuje na intervalu, takže nic nevypadá rozbitě, zatímco
broadcastová půlka je mrtvá.

Dávka zápisů — fill přes padesát řádků, hromadná akce — je jeden broadcast na
záznam; klient je slije do jednoho přečtení. Přečtení se také odloží, dokud má
některá vlastní buňka rozepsaný zápis, protože odpověď by dorazila ve stavu před
ním a buňka by ji stejně právem ignorovala.

```php
->live(string $interval = '5s', bool $broadcast = false)
```

### Polling řádku/sloupce

Použijte `PollColumn` pro živé aktualizace jednotlivých buněk bez obnovování celé tabulky:

```php
PollColumn::make('job_status')
    ->interval('3s')
    ->stateDisplays([...])
    ->stopWhen(fn ($state) => $state === 'completed')
    ->rowLevelPolling()
```

Kompletní API PollColumn viz [Sloupce — PollColumn](columns/poll.md).

### API pollingu

```php
->poll(string|Closure $interval)         // řetězec intervalu nebo Closure vracející ?string
->pollKeepAlive(bool $keepAlive = true)
->pollOnlyVisible(bool $onlyVisible = true)
->pollWhen(Closure $condition)           // fn() => bool
->pollMethod(string $method)             // název Livewire metody
->pollChangeDetection(bool|Closure $detector = true) // přeskočit render při nezměněných datech
```

---

<a id="lazy-loading"></a>
## Lazy loading

Odkládá počáteční render tabulky pro rychlejší načtení stránky. Tabulka se načte asynchronně poté, co je stránka viditelná.

```php
$table->lazy()
```

### Vlastní placeholder

```php
$table->lazy()
      ->lazyPlaceholder(
          '<div class="flex items-center justify-center p-16 text-gray-400">
              <svg class="w-8 h-8 animate-spin" ...>...</svg>
              <span class="ml-3">Loading table...</span>
          </div>'
      )
```

### Jak to funguje

1. Stránka se vykreslí okamžitě s placeholder HTML
2. Livewire odešle async volání pro načtení obsahu tabulky
3. Placeholder je nahrazen plně vykreslenou tabulkou
4. Následné interakce (řazení, filtrování, stránkování) jsou normální Livewire volání

`lazy()` odkládá i JavaScript, nejen dotaz a markup. Alpine bundly tabulky jdou
až s odloženým renderem a je to bezpečné ze dvou důvodů: Livewire nové `@assets`
z odpovědi načte a spustí **do konce**, teprve pak markup zamorfuje dovnitř — a
každý wireStack bundle registruje své Alpine komponenty bezpodmínečně, ne až
z listeneru na `alpine:init`. Ten proběhne přesně jednou, když Alpine nabootuje,
takže bundle, který dorazí později, by se jinak přihlásil k eventu, jenž už
nikdy nenastane, a nezaregistroval by nic. Factory tedy existuje dřív, než se
odložená tabulka inicializuje.

Vlastní `lazyPlaceholder()` mění jen viditelný skeleton — na to, co se načte,
nemá vliv. A pokud váš layout nese
[`@wireStackScripts`](../start/getting-started.md#javascriptove-assety), jsou sdílené
controllery v dokumentu už od prvního vykreslení, což je přesně to, co chcete
v aplikaci navigující přes `wire:navigate`.

### Kdy použít

- Dashboardové stránky s více tabulkami — načtěte každou lazy
- Tabulky se složitými dotazy — neblokujte počáteční vykreslení
- Tabulky pod foldem — načtěte jen když se k nim scrolluje (kombinujte s `pollOnlyVisible`)

---

<a id="performance-optimization"></a>
## Optimalizace výkonu

### Jednoduché stránkování

Eliminuje `COUNT(*)` dotaz:

```php
$table->simplePagination()
```

Kompromisy:
- Žádný text „Showing X of Y“
- Žádné odkazy na čísla stránek (jen Předchozí / Další)
- Ušetří jeden dotaz při načtení stránky u velkých tabulek

### Kurzorové stránkování

Stránkování bez offsetu, v konstantním čase:

```php
$table->cursorPagination()
```

Požadavky:
- Tabulka musí mít unikátní, řaditelný sloupec (obvykle `id` nebo `created_at`)
- Musí být nastaveno výchozí řazení

Kompromisy:
- Žádný náhodný přístup na stránku (jen Předchozí / Další)
- URL kurzory jsou neprůhledné řetězce
- Nelze kombinovat s operacemi `count()`

Nejlepší pro: real-time datové feedy, infinite scroll UI, tabulky > 1M řádků.

### Řádkové partials

Zápis normálně překreslí celou tabulku. `rowPartials()` způsobí, že odpoví
**oblastmi, kterými pohnul** — řádkem a tím, čeho se jeho změna dotkla.

```php
$table->rowPartials()
```

Na stránce s 25 sloupci a 20 řádky, z toho deseti editovatelnými, stojí uložení
buňky **49,3 ms a 556 kB** při běžném renderu a **3,2 ms a 26 kB** jako jeden
řádek.

#### Jak to funguje

Každý řádek je ukotvený obyčejným HTML atributem — `wire:partial="row-42"` —
takže tabulka o 200 řádcích zaplatí 200 atributů a nic víc: žádná registrace,
žádný růst snapshotu. Po úspěšném zápisu server vyrenderuje ten řádek samostatně,
pošle ho jako efekt a prohlížeč ho vmorfuje do jeho kotvy. Nic dalšího na stránce
se nerenderuje, neposílá ani nemorfuje.

Editovatelná buňka míří svým zápisem na datovou oblast tabulky, tedy na tu část
stránky, kterou běžný zápis překreslí. Se zapnutými řádkovými partials server
odpoví oblastmi níže a datovou oblast do odpovědi nedá. Kde to nejde — zápis
záznam ze stránky odstranil — je odpovědí datová oblast, přesně jako bez přepínače.

Řádek nikdy není celá odpověď, takže zápis zařadí všechno, čím jeho změna pohnula:

| co se pohnulo | kdy |
|---|---|
| řádek | vždy |
| **karta** téhož záznamu | u tabulky se `stackedOnMobile()` — týž záznam vykreslený znovu pro šířku, která tabulku schová |
| **totály**, obě patičky | když má některý sloupec summary — totál se počítá přes celou filtrovanou množinu, takže s ním pohne každý zápis |
| **mezisoučtové** řádky skupiny | u seskupené tabulky se souhrny skupin |

#### Co za to platíte

Řádek překreslený samostatně **si drží svou pozici**. Editace, která by záznam
pod aktuálním řazením posunula, ho nechá na místě až do dalšího plného renderu.
To je celá ta výměna a proto je přepínač dobrovolný: na široké editovatelné
mřížce, kde je editace ta práce, je to ta správná volba.

Co uložení ukáže, případ po případu:

| po uložení | s řádkovými partials |
|---|---|
| editovaný řádek | překreslený tam, kde stojí: každá buňka, jeho akce, jeho neaktivní stav |
| nová hodnota, která by řádek pod řazením posunula | řádek zůstane na místě až do dalšího plného renderu — řazení, filtru, změny stránky, znovunačtení — a je vykreslený pro to místo: jeho pruh, ARIA index řádku i zastávka tabulátoru klávesnicové mřížky patří řádku, jako který tam stojí |
| nová hodnota, která záznam ze stránky odstraní — mimo filtr, nebo pod řazením za konec stránky | překreslí se datová oblast jako bez přepínače a řádek zmizí |
| totály | překreslené spolu s řádkem, takže totál přes editovaný sloupec je aktuální |
| hodnota, kterou sloupec odmítne | chyba se ukáže v buňce a nic se nerenderuje ani neposílá |
| několik uložení, i když je prohlížeč pošle jedním požadavkem | každé odpoví vlastním řádkem |
| jiný řádek, který změnil listener nebo observer | ukáže se při dalším plném renderu |

Jeden zápis si plný render pořád vezme, a je to vlastnost zápisu, ne tabulky:
**editace sloupce, podle kterého tabulka seskupuje**, přesune záznam do jiné
skupiny. To je změna tvaru stránky, ne obsahu řádku, a žádná sada oblastí ji
nepopíše.

#### S markupem přidaným v prohlížeči

Partial morphuje vlastní applier Wiru, ne morph Livewiru — takže cokoli, co do
řádku přidal prohlížeč a server o tom neví, se musí potom vrátit, jinak to zanikne.
Wire po každé dávce vyšle na `document` událost `wire:partials-applied` s elementy,
které nahradil, a jeho vlastní balíčky ji poslouchají: wire-sortable vrací buňku
s úchytem pro tažení, kterou přidává ke každému řádku a která jinak zmizela při
prvním inline uložení v režimu přeskládávání.

Pokud si řádky zdobíte vlastním JavaScriptem, poslouchejte tutéž událost:

```js
document.addEventListener('wire:partials-applied', ({ detail }) => {
    detail.elements.forEach((row) => decorate(row))   // [tl! focus]
})
```

Je to oznámení, ne hook, a to záměrně: posluchač opraví, co vlastní, ale zápis
zrušit nemůže. `morph.updating` z Livewiru by strážci psanému pro render celé
tabulky dovolil `skip()`nout právě tu buňku, kvůli které partial vznikl.

#### S pollingem

Kde je zapnuté `poll()` nebo `live()`, slouží tytéž kotvy i pro čtení.
`refreshTable()` porovná každý řádek stránky proti hashi záznamu, který naposledy
poslal, a odpoví řádky, které se pohnuly:

- **nic se nepohnulo** → neodešle se vůbec nic, ani markup;
- **pohnul se řádek** → ten řádek (a jeho karta a totály);
- **pohnul se tvar stránky** — řádek přibyl, zmizel nebo se posunul pod řazením →
  datová oblast, nikdy toolbar ani modaly kolem ní.

Tohle je případ, kvůli kterému ta funkce existuje: víc lidí edituje jednu tabulku
a zápis kolegy má překreslit jeho řádek a nechat na pokoji to, co máte
rozepsané ve své vlastní buňce.

Které řádky se změnily se zjišťuje **na serveru, z vaší vlastní stránky**.
Záměrně se to nepřenáší broadcastem: kanál je scopovaný na třídu modelu, ne na
diváka, takže klíče záznamů na něm by každému posluchači prozradily, které
záznamy existují a mění se — včetně těch, které by jeho vlastní dotaz nikdy
nevrátil.

Porovnává se hash vlastních atributů záznamu, takže to sdílí slepé místo
[detekce změn](#detekce-zmen-preskocit-nezmenene-rendery): změna, která se
rodičovského řádku nedotkne — souhrn z podřízené tabulky, počítaný sloupec — je
pro ni neviditelná. Řekněte si o ni closure v `pollChangeDetection()`.

#### S výběrem

Na tabulce se [souhrny](#souhrnna-paticka-agregaty) je zaškrtnutí řádku cesta
na server: přepínač rozsahu v patičce dostane volbu „výběr“ a součty výběru se
pohnou. Bez přepínače server na takové zaškrtnutí odpoví celou tabulkou; s ním
je odpovědí **jen patička** — obě patičky, tabulky i karet na tabulce se
`stackedOnMobile()`. Checkbox, podbarvení řádku a lišta hromadných akcí patří
prohlížeči a server nikdy nepotřebovaly.

Na 500řádkové stránce tabulky o 60 000 záznamech s pěti sčítanými sloupci stojí
zaškrtnutí **2,4 s a 21 MB** jako plný render a **136 ms a 13 kB** jako patička.

| změna výběru | s řádkovými partials |
|---|---|
| zaškrtnutí nebo odškrtnutí řádku, výběr stránky, všeho, co odpovídá filtru, zpět na stránku, zrušení výběru | patičky |
| zaškrtnutí, které jede v jednom požadavku s hledáním, filtrem, řazením nebo změnou stránky | plný render, jako bez přepínače |
| tabulka bez souhrnů | nic, co server kreslí, na výběru nezávisí; požadavek nenese žádné zaškrtnutí, na které by se odpovídalo |

#### S akcemi

Akce řádku, modal řádku i hromadná akce odpoví stejně: **řádky, na kterých
pracovaly** — a jejich karty, mezisoučty jejich skupin a součty — místo celé
tabulky, a modalem, pokud nějaký zavřely.

Na téže 500řádkové stránce stojí odeslání modalu řádku **2,1 s a 21 MB** jako
plný render a **251 ms a 52 kB** jako řádek, součty a modal.

Stránka se přečte před akcí a znovu po ní a řádky jsou odpovědí jen tehdy, když
se na stránce nic jiného nepohnulo:

| po akci | s řádkovými partials |
|---|---|
| akce řádku, odeslaný modal řádku | ten řádek, jeho karta, mezisoučet jeho skupiny, součty — a zavřený modal |
| hromadná akce, potvrzená i nepotvrzená | vybrané řádky na této stránce a co pohnou; řádky mimo stránku se projeví v součtech |
| řádek vytvořený, smazaný, posunutý pod řazením nebo do jiné skupiny; změnil se celkový počet nebo stránka | plný render — nebo datová oblast, když na ni tlačítko mířilo — jako bez přepínače |
| akce změnila filtr, hledání, řazení nebo vlastnost stránky | plný render |
| akce hlavičky | plný render: nejmenuje žádné řádky |
| tabulka, jejíž filtry počítají své volby | plný render: počty leží mimo všechny řádky |
| jiný řádek, který změnil listener nebo observer | ukáže se při příštím plném renderu |

#### Příklad

```php
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Columns\TextInputColumn;
use NyonCode\WireTable\Table;

class InvoiceLines extends Component
{
    use WithTable;

    public function table(Table $table): Table
    {
        return $table
            ->model(InvoiceLine::class)
            ->live()                                    // [tl! focus]
            ->rowPartials()                             // [tl! focus]
            ->columns([
                TextColumn::make('sku'),
                TextInputColumn::make('quantity'),
                TextInputColumn::make('unit_price'),
                TextColumn::make('total')->summarizeSum(),
            ]);
    }
}
```

Editace množství pošle zpět ten řádek a totál v patičce. Kolegova editace na jiném
řádku dorazí na dalším ticku jako ten jeden řádek.

#### Row Partials API

```php
// Odpovědět na zápis oblastmi, kterými pohnul, místo celou tabulkou
->rowPartials(bool $condition = true): static

// Jestli je to zapnuté — poctivá odpověď, a to, na co se ptají views
->usesRowPartials(): bool
```

### Jen viditelná polovina

Tabulka naskládaná na mobilu je dvojí vykreslení každého záznamu — `<table>` a
karta ke každému — a jedno z nich skryje CSS. Na stránce s 50 řádky, šesti
sloupci a dvěma akcemi řádku je to 891 kB markupu, z nichž prohlížeč na desktopu
ukáže 478 kB a na telefonu 450 kB.

Skript tabulky (`wire-table-viewport.js`, pod 1 kB, přichází s tabulkou) zapíše
největší breakpoint, na který okno dosáhne, do cookie `wire_viewport`, a nese ji
každý další request — načtení stránky i Livewire update. Naskládaná tabulka pak
vykreslí jen polovinu, kterou ten prohlížeč ukazuje:

| request | vykreslí se |
|---|---|
| bez cookie — první návštěva, bot, test, vypnuté cookies | obě poloviny, rozhodne CSS — přesně jako dřív |
| okno na stohovacím breakpointu nebo nad ním | jen tabulka |
| pod ním | jen karty |

Nic se nenastavuje a obrazovka se nemění: posílá se ta polovina, která byla
vidět. Přechod přes breakpoint — změna velikosti okna, otočený tablet —
tabulku jednou překreslí na druhou polovinu. Stránka vykreslená podle zastaralé
cookie se opraví stejně, jakmile Livewire naběhne.

Stejnou odpověď sleduje každý zápis. Se zapnutými
[řádkovými partials](#radkove-partials) pošle uložení buňky `row-{key}` a desktopové
součty tam, kde je vidět tabulka, `card-{key}` a součty karet tam, kde jsou vidět
karty — nikdy polovinu, která v tom prohlížeči nemá kotvu.

Šetří se **markup a DOM**: polovina uzlů k parsování, morphování a držení
v paměti. Přenos se skoro nehne, protože druhá polovina byla tytéž řádky znovu
a komprimovala se téměř na nic — stránka výše má gzipem zhruba 13 kB tak i tak.

Cookie si balíček sám vyjme z šifrování (zapisuje ji prohlížeč) a rozhoduje jen
o tom, kterou polovinu vykreslit. Podvržená nebo neznámá hodnota se čte jako
žádná cookie.

Vypněte to tam, kde skrytou polovinu stejně něco čte — vlastní skript, který
dekoruje karty, zatímco je vidět tabulka:

```php
$table->stackedOnMobile()->renderVisibleLayoutOnly(false)
```

nebo pro všechny tabulky v `config/wire-table.php`:

```php
'defaults' => [
    'visible_layout_only' => false,
],
```

#### API jen viditelné poloviny

```php
// Posílat jen polovinu, kterou prohlížeč ukazuje (výchozí: wire-table.defaults.visible_layout_only)
->renderVisibleLayoutOnly(bool $only = true): static   // [tl! focus]

// Zda tabulka vůbec ořezává — naskládaná, ne list layout, a zapnuto
->rendersVisibleLayoutOnly(): bool

// 'table', 'cards', nebo null, když odpověď nese obě
->getClientLayout(): ?string

// Zda je každá polovina v této odpovědi
->emitsTable(): bool
->emitsCards(): bool
```

### Výkonový režim

Široká editovatelná mřížka se draho překresluje a přesun fokusu z jedné buňky na
další je překreslení. `performanceMode()` zařídí, že se při tom kroku překreslí
řádek, ve kterém se stal, a ne celá tabulka.

```php
$table->performanceMode()
```

Na mřížce s dvaceti editovatelnými buňkami v řádku trvá stisk `Tab` na další
buňku bez něj **1,2 s při 500 řádcích a 97 ms při 100**, s ním
**83 ms a 18 ms** — měřeno v headless Chrome od keydown do konce
snímku, který vyvolá, medián ze sedmi stisků.

#### Jak to funguje

Čas se netráví v JavaScriptu: `Tab` spustí pár milisekund skriptu. Tráví se v
prohlížeči. Vše uvnitř scrollovací oblasti tabulky se kreslí do jedné vrstvy, a
když se v ní posune focus ring, prohlížeč ji celou zaznamená znovu — každý input
na každém řádku — takže cena jednoho kroku roste se stránkou. CSS přechody buněk
ji násobí: barva rámečku, která se prolíná 150 ms, je několik snímků a každý z
nich je to překreslení znovu.

Režim mění dvě věci, obě v CSS a obě jen uvnitř tabulky:

- **Každý řádek těla se kreslí do vlastní vrstvy** — `will-change: opacity` na
  každém `<tr>`. Změna v řádku znovu zaznamená ten řádek.
- **Nic v tabulce nepřechází** — `transition: none` na tabulce a všem v ní.

`<table>` nese atribut `data-wire-performance-mode` a pravidla, která se na něj
váží, přicházejí s tabulkou jako `<style>`, vypsaný jednou na stránku a jen
tehdy, když ho některá tabulka na ní používá. Nic jiného se neliší: stejný
markup kolem atributu, stejný stav, stejné požadavky. Tabulka bez režimu
vykreslí bajt po bajtu totéž, co vykreslovala, než režim existoval.

Vrstva je záměrně `opacity`, ne známější `transform`. Transformovaný řádek se
stane containing blockem všeho, co je v něm pozicované, a se slitými rámečky
tabulky změnil, jak se pod připnutým sloupcem kreslí linky mezi řádky. Vrstva z
`opacity` nedělá ani jedno; v klidu tabulka ve výkonovém režimu vykreslí pixel
po pixelu totéž co bez něj.

Výchozí hodnota pro všechny tabulky je `config('wire-table.defaults.performance_mode')`,
`false`, dokud ji nenastavíte. `performanceMode()` na tabulce má přednost.

#### Co za to platíte

- **Žádné animace uvnitř tabulky.** Podbarvení při najetí myší, focus ring,
  jezdec přepínače a fajfka checkboxu se přepnou hned, místo aby najely. V klidu
  tabulka vypadá přesně jako bez režimu. Co se otevírá *ven* z tabulky —
  seznam selectu, dropdown řádku, kontextové menu, modal — se animuje dál,
  protože nic z toho uvnitř tabulky není.
- **Vrstva na řádek.** Prohlížeč rasterizuje jen vrstvy poblíž viewportu, ale
  eviduje každou: režim je pro stránku o 100–500 řádcích, ne důvod vykreslit
  5 000.
- **Řádek je stacking context.** Nic uvnitř řádku nejde pomocí `z-index`
  vykreslit přes další řádek. Vše, co framework z řádku nebo buňky otevírá, se
  nejdřív přesune ven z tabulky a není tím dotčeno; vlastní view sloupce, které
  nechává overlay přesahovat přes řádek pod sebou, musí udělat totéž
  (`x-teleport="body"`).
- **Pohyb, ne zápis.** Režim zlevní fokus, najetí myší a klávesnici. Co pošle
  zpět zápis, je věc [řádkových partials](#radkove-partials), a obojí se dá
  kombinovat.

#### Příklad

```php
use NyonCode\WireTable\Columns\SelectColumn;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Columns\TextInputColumn;
use NyonCode\WireTable\Table;

class InvoiceLines extends Component
{
    use WithTable;

    public function table(Table $table): Table
    {
        return $table
            ->model(InvoiceLine::class)
            ->gestures()
            ->fillHandle()
            ->rowPartials()
            ->performanceMode()                         // [tl! focus]
            ->perPage(250)
            ->columns([
                TextColumn::make('sku'),
                TextInputColumn::make('quantity')->numeric(),
                TextInputColumn::make('unit_price')->numeric(),
                SelectColumn::make('vat_rate')->options(['21' => '21 %', '12' => '12 %', '0' => '0 %']),
            ]);
    }
}
```

`Tab` prochází buňky a šipky řádky jako dřív, fill handle se táhne jako dřív a
uložení odpoví svým řádkem — jen nic mezi tím nečeká, až se znovu vykreslí celá
stránka.

#### API výkonového režimu

```php
// Vypnout přechody v tabulce a kreslit každý řádek těla do vlastní vrstvy
// (výchozí: wire-table.defaults.performance_mode, false)
->performanceMode(bool $condition = true): static

// Jestli je zapnutý — nastavení tabulky, jinak výchozí hodnota z configu
->usesPerformanceMode(): bool
```

### Štíhlé řádky

Livewire při startu dohledává komponentu každého prvku, který nese atribut
`wire:`, a to hledání cestou nahoru prochází na každé úrovni všechny dřívější
sourozence prvku. Tlačítko v řádku 400 projde 399 řádků před sebou, takže start
roste s druhou mocninou řádků: na stránce s 500 řádky, čtyřiceti sloupci
a tuctem akcí na řádek strávil Livewire startem 6,7 s.

`leanRows()` ty atributy z řádků odstraní:

```php
$table->leanRows()
```

#### Jak to funguje

Samotné `<tr>` řádku si nechá `wire:key` a s [řádkovými partials](#radkove-partials)
i kotvu `wire:partial` — morph potřebuje obojí — a stejně tak klíče buňky
výběru a kontextového menu. Tlačítko uvnitř už nenese své volání — nese to,
čeho se volání týká:

| klasicky | štíhle |
|---|---|
| `wire:click="executeTableAction('7', 'approve')"` | `data-wire-action="approve" data-wire-record="7" data-wire-seal="…"` |
| `wire:click="openActionModal('7', 'edit')" wire:island="action-modals"` | `data-wire-action="edit" data-wire-record="7" data-wire-seal="…" data-wire-modal` |
| `wire:navigate` na odkazu akce nebo záznamu | `x-navigate` |
| `wire:key="act-7-approve"` na každém tlačítku | — |

Posluchač kliknutí tabulky je přečte, najde komponentu, ke které řádek patří —
i přes teleportované menu — a udělá volání, které by udělal `wire:click`:
`openActionModal()` mířené na island modalu, když tlačítko modal otevírá, jinak
`executeTableAction()`, s kliknutým prvkem jako původcem. `x-navigate` je to, na
co se `wire:navigate` stejně váže. Odchází tytéž requesty; sloupec akcí, menu
skupiny akcí i kontextové a dotykové menu řádku se přepnou spolu, protože si
o jeden resolver říkají tabulce.

Metodu si posluchač volí sám, z té dvojice: název metody ani seznam argumentů
se ze stránky nikdy nečte. A jedná jen u prvku, který nese **pečeť** své
tabulky — hash session návštěvníka a id komponenty, klíčovaný klíčem
aplikace, který si tabulka při startu zaregistruje. Id je nové s každým
připojením, takže pečeť opsaná z dřívější stránky, i ve stejné session, na této
neplatí. HTML, které se na stránku dostane odjinud se stejnými atributy —
sloupec s `html()`, bohatý obsah uložený v záznamu — pečeť tabulky, která ho
vykresluje, nést nemůže a po kliknutí nedělá nic.

Za pečetí server odpoví na volání řádku štíhlé tabulky z prohlížeče jen pro
záznam na stránce, kterou právě ukazuje; vlastní kontroly každého záznamu —
viditelnost, oprávnění, zámek neaktivního řádku — platí i nadále. Volání, které
na serveru udělá váš vlastní kód, se to netýká.

Vzhled se nemění; markup ano, a proto je to vypnuté, dokud o to nepožádáte.

#### Co zůstává, jak bylo

Volání, které by posluchač nedokázal udělat přesně jako Livewire, si atributy
Livewire nechá, a to jen u té jedné akce:

- akce s `loadingIndicator()` — její spinner je `wire:loading`;
- akce s `debounce()` — modifikátor `wire:click`;
- akce na ploše bez záznamu.

Sloupců se to netýká: editovatelná buňka už teď startuje bez atributů Livewire
a `TextColumn` s `url()` si své `wire:navigate` nechává.

#### Příklad

```php
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Actions\ActionGroup;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Table;

class Orders extends Component
{
    use WithTable;

    public function table(Table $table): Table
    {
        return $table
            ->model(Order::class)
            ->leanRows()                                // [tl! focus]
            ->rowPartials()
            ->columns([
                TextColumn::make('number'),
                TextColumn::make('total'),
            ])
            ->actions([
                Action::make('approve')->action(fn (Order $order) => $order->approve()),
                ActionGroup::make([
                    Action::make('refund')->requiresConfirmation(),
                    Action::make('open')->url(fn (Order $order) => route('orders.show', $order)),
                ]),
            ]);
    }
}
```

Na stránce s 500 řádky a čtyřiceti sloupci klesl start Livewire z 6,7 s
zhruba na 4 s; každé kliknutí posílá totéž co předtím.

Pro všechny tabulky to zapnete v `config/wire-table.php`, nebo proměnnou
prostředí `WIRE_TABLE_LEAN_ROWS`:

```php
'defaults' => [
    'lean_rows' => true,
],
```

#### API štíhlých řádků

```php
// Řádky nesou svá volání jako data (výchozí: wire-table.defaults.lean_rows)
->leanRows(bool $condition = true): static

// Jestli je to zapnuté
->usesLeanRows(): bool
```

### Cachování dotazů

Cachovat výsledky dotazu na nakonfigurovaný TTL:

```php
$table->cacheQuery(ttl: 60)                    // 60 sekund, automaticky generovaný klíč
$table->cacheQuery(ttl: 300, key: 'users')     // 5 minut, vlastní klíč
```

Cache klíč má dvě části: **namespace** říká, o kterou tabulku jde, a **otisk
stavu** říká, o který její pohled. Namespace je ve výchozím stavu SQL dotazu
s bindingy, nebo to, co předáte jako `key:`. Otisk pokrývá hledání, filtry,
sloupcové filtry, řazení, počet na stránku a číslo stránky — a připojuje se ke
*každému* namespace. Vlastní `key:` tedy entries scopuje, nenahrazuje jejich
identitu. Pod `cursorPagination()` je číslem stránky kurzor, který tabulka drží
ve svém stavu; dřív se četl z parametru requestu, který nikdo nenastavuje, takže
každá kurzorová stránka cachované tabulky se servírovala jako první.

Je to podstatné, protože cachovaná tabulka servíruje stránkovaný *výřez*, ne
dotaz: `perPage` a stránka se aplikují uvnitř cachovaného callbacku, takže se do
SQL nikdy nedostanou, a vlastní klíč nic neví o řazení ani o aktivních
filtrech. Kdyby cokoli z toho v klíči chybělo, tabulka by na celý TTL zamrzla —
změna počtu na stránku by dál servírovala řádky nacachované pod stejným klíčem.

Pro scopování podle tenanta nebo uživatele buď předejte `key:`, nebo na
komponentě přepište `generateQueryCacheKey()`; otisk stavu se připojí tak jako
tak.

Používá `Cache::remember()` — funguje s jakýmkoli Laravel cache driverem.

### Chunkované hromadné zpracování

Zpracovat záznamy po dávkách pro paměťově efektivní hromadné operace:

```php
$table->chunk(500, function (Collection $records) {
    foreach ($records as $record) {
        $record->process();
    }
})
```

Interně používá `chunkById()` pro konzistentní pořadí.

### Srovnání výkonu

| Funkce | Dotazy | Nejlepší pro |
|---------|---------|----------|
| Standardní stránkování | 2 (count + select) | < 100k řádků |
| Jednoduché stránkování | 1 (select) | 100k – 1M řádků |
| Kurzorové stránkování | 1 (select) | > 1M řádků |
| Cache + standardní | 0-2 (cache hit/miss) | Často prohlížené, zřídka aktualizované |
| Lazy loading | Totéž jako výše (odloženo) | Rychlejší počáteční vykreslení |

---

<a id="query-debugging"></a>
## Debugging dotazů

Nejrychlejší z nich je `$table->dumpColumns()`: vypíše u každého sloupce název,
popisek, typ a příznaky sortable/searchable a **vrátí tabulku**, takže se dá
vložit doprostřed řetězu, aniž byste definici rozebírali.


### Inspekce QueryPlan

Získejte immutable `QueryPlan`, abyste přesně viděli, co engine udělá:

```php
$plan = $table->debugQueryPlan();

// Joiny
foreach ($plan->joins as $join) {
    echo "{$join->type} JOIN {$join->table} ON {$join->first} {$join->operator} {$join->second}\n";
}

// Eager loady
dump($plan->eagerLoads);     // ['author', 'tags', 'category']

// Agregáty
dump($plan->aggregates);      // [AggregateClause(relation: 'comments', function: 'count')]

// Filtry
dump($plan->filters);         // [FilterClause(column: 'role', operator: '=', value: 'admin')]

// Hledání
dump($plan->searchClauses);   // [SearchClause(columns: ['name','email'], term: 'john')]

// Řazení
dump($plan->sortClauses);     // [SortClause(column: 'name', direction: 'asc')]
```

### Raw SQL

```php
$sql = $table->toSql();
// "SELECT users.* FROM users LEFT JOIN departments ON ... WHERE ... ORDER BY ..."
```

### Metadata sloupců

```php
$info = $table->getColumnsInfo();
// Pole metadat sloupců: DB typ, nullable, schopnosti, cesty relací

$dbColumns = $table->getDatabaseColumns();
// ['id', 'name', 'email', 'role', 'created_at', ...]

$dbInfo = $table->getDatabaseColumnsInfo();
// ['name' => ['type' => 'varchar', 'nullable' => false, ...], ...]
```

---

<a id="sql-debug"></a>
## SQL debug

Trait `HasSqlDebug` (součást `WithTable`) poskytuje utility pro interpolaci SQL:

```php
// Získat raw SQL s dosazenými bindingy (jen pro debugging!)
$rawSql = $this->builderToSql($query);
// "SELECT * FROM users WHERE role = 'admin' AND created_at >= '2024-01-01'"

// Dosadit bindingy do prepared statementu
$interpolated = $this->interpolateSql($sql, $bindings);
```

**Varování**: Interpolované SQL je jen pro debugging. Nikdy ho nevykonávejte přímo — používejte parametrizované dotazy.

### Použití ve vývoji

```php
class UserTable extends Component
{
    use WithTable;

    public function debugQuery(): void
    {
        $table = $this->table(Table::make());
        $query = $this->buildTableQuery($table);

        logger()->debug('Table SQL', [
            'sql' => $this->builderToSql($query),
            'plan' => $table->debugQueryPlan(),
        ]);
    }
}
```

---

## Layout

### Seznam místo tabulky

Některé plochy nejsou tabulka nikdy: schránka, feed aktivity, knihovna médií.
Postavené jako tabulka se z ní vymlouvají sloupec po sloupci — složit tři sloupce
do jednoho, smazat sloupec se stavem, nahradit badge vahou, schovat akce —
a stejně vám zbude hlavička, kterou nejde vypnout.

```php
$table->layout('list')   // nebo TableLayout::List
```

Karty se vykreslí **v každé šířce** a žádná `<table>` do dokumentu nejde. To je
rozdíl proti `stackedOnMobile()` níž a je to celý rozdíl: stohování dá do
dokumentu dvě vykreslení každého záznamu a nechá vybrat CSS, protože tabulka,
která musí přežít telefon, potřebuje obě. Plocha, která tabulka nikdy není,
potřebuje jedno.

**Všechno kolem záznamů zůstává**, a proto je to layout, ne jiná stránka —
hledání, filtry, stránkování, výběr přeživší stránkování, hromadné akce nad ním,
exporty. Označit dvanáct tisíc notifikací přečtenými je výběr, který přežije
stránku, a nic ručně psaného pro každý modul zvlášť by ho nevypěstovalo.

Dvě věci se posunou, protože seznam nemá hlavičku: řazení se objeví jako vlastní
ovládání (stejné, jaké dostane stohovaná tabulka na telefonu) a tvar karty přijde
ze slovníku slotů, ne z pořadí sloupců.

```php
$table
    ->layout('list')                                        // [tl! focus]
    ->columns([
        TextColumn::make('subject')->mobileTitle(),         // [tl! focus:start]
        TextColumn::make('sender')->mobileSubtitle(),
        TextColumn::make('received_at')->since()->mobileMeta(), // [tl! focus:end]
    ])
    ->collapseActionsOnMobile(true, 1);   // slovesa řádku za jedním spouštěčem
```

Tři věci stojí za to vypnout spolu s tím, protože každá je ovládání, které dává
smysl jen nad mřížkou sloupců — a dohromady jsou to ony, kvůli kterým se stránka
hlásí jako tabulka, ať jsou záznamy nakreslené jakkoli:

```php
$table
    ->layout('list')
    ->selectable(false)             // žádný checkbox na kartě ani lišta „vybrat vše"
    ->perPageSelector(false)        // stránkování zůstane, `Show [10] records` zmizí
    ->columns([
        TextColumn::make('subject')->toggleable(false)->mobileTitle(),   // není co skrývat
    ]);
```

Seznam, který se má číst jako časová osa, říká *kdy* hlavičkami — sloupec na to
nemá:

```php
->listHeading(fn ($record) => match (true) {
    $record->created_at->isToday() => __('Dnes'),
    $record->created_at->isYesterday() => __('Včera'),
    default => __('Dříve'),
})
```

Sousední záznamy se stejnou odpovědí sdílejí jednu hlavičku, takže to počítá
s tím, že je seznam už seřazený tak, jak hlavičky běží. Jen kreslí — přeuspořádat
umí `groupBy()`, a ten potřebuje skutečný sloupec, podle kterého řadit.

Výběr je ten, nad kterým stojí za to přemýšlet, ne ho jen opsat: kupuje akci nad
řádky zaškrtnutými *na téhle stránce*, a hlavičková akce nad celou filtrovanou
množinou bývá silnější i tišší.

Tabulka uživatelů vykreslená jako seznam — bez řádku záhlaví, s řazením přesunutým do nástrojové lišty jako samostatný ovládací prvek:

```php
$table
    ->model(User::class)
    ->layout('list')                                    // [tl! focus:start]
    ->selectable(false)
    ->bulkActions([])
    ->collapseActionsOnMobile(threshold: 1)             // [tl! focus:end]
    ->columns([
        TextColumn::make('name')->label('Name')->searchable()->sortable(),
        TextColumn::make('email')->label('Email')->searchable()->sortable(),
        BadgeColumn::make('role')->label('Role')->colors([
            'admin' => 'primary',
            'manager' => 'info',
            'editor' => 'warning',
            'viewer' => 'gray',
        ]),
        BooleanColumn::make('is_active')->label('Active')->sortable(),
        TextColumn::make('created_at')->label('Created')->date('M j')->sortable(),
    ])
    ->filters([
        SelectFilter::make('role')->label('Role')->options([
            'admin' => 'Administrator',
            'manager' => 'Manager',
            'editor' => 'Editor',
            'viewer' => 'Viewer',
        ]),
    ])
    ->actions([
        Action::make('edit')->label(fn (User $record) => "Edit {$record->name}")->icon('pencil')->color('primary'),
        DeleteAction::make()->action(fn ($record) => $record->delete()),
    ])
    ->headerActions([
        HeaderAction::make('invite')->label('Invite user')->icon('plus')->color('primary'),
    ])
    ->defaultSort('created_at', 'desc')
    ->searchable()
    ->paginated(false);
```

<!-- preview: table-list -->

### Naskládané na mobilu

Pod breakpointem se sloupce naskládají svisle jako dvojice popisek–hodnota:

```php
$table->stackedOnMobile(true, 'md')   // 2. arg = breakpoint, pod kterým se skládá (výchozí 'md')
```

V naskládaném režimu:
- Každý řádek se stane kartou
- Každý sloupec se vykreslí jako `Label: Value`
- `visibleFrom()`/`hiddenFrom()` sloupce stále platí
- Odpověď nese jen tu polovinu, kterou prohlížeč ukazuje — tabulku, nebo karty —
  jakmile prohlížeč řekl, jak je široký. Viz
  [Jen viditelná polovina](#jen-viditelna-polovina).

Akce řádku se v hlavičce každé karty vykreslují vedle sebe. Když má řádek více
akcí, sbal je do jednoho rozbalovacího menu, aby hlavička zůstala přehledná:

```php
$table
    ->stackedOnMobile()
    ->collapseActionsOnMobile()   // jeden spouštěč "⋮" na kartu místo akcí vedle sebe
```

Sbalení se zapne, až když má řádek **3 a více** akcí; při méně je karta nechá
vedle sebe. Práh nastavíte druhým argumentem:

```php
->collapseActionsOnMobile(threshold: 2)   // sbalit od 2 akcí
->collapseActionsOnMobile(threshold: 1)   // sbalit vždy
```

Ovlivněny jsou pouze naskládané karty na mobilu — desktopová tabulka si ponechá
akční tlačítka vedle sebe. Případné existující `ActionGroup` se sloučí do jednoho
mobilního menu (oddělovače se při sloučení zahodí) a karta s jedinou viditelnou
akcí ji stále zobrazí přímo. Menu přebírá nastavení tabulky `sheetOnMobile()` /
`mobileBreakpoint()` (na malých obrazovkách se ve výchozím stavu chová jako
spodní sheet).

### Akce hlavičky na telefonu

Toolbar má stejný problém s teteskem o patro výš: už v něm sedí vyhledávací pole,
spouštěč filtrů a menu zobrazení, a dvě popsaná tlačítka hlavičky („Nová
faktura“, „Import CSV“) celý řádek na šířce telefonu zalomí.
`collapseHeaderActionsOnMobile()` je sbalí do jednoho menu:

```php
$table->collapseHeaderActionsOnMobile()   // jeden spouštěč "Akce ▾" místo tlačítek
```

Na rozdíl od `collapseActionsOnMobile()` k tomu není potřeba `stackedOnMobile()`
— toolbar je na každé šířce tentýž, takže sbalení je čistě přepínač podle šířky.
Přepíná se na **`mobileBreakpoint()`** tabulky (výchozí `sm`, tedy pod 640 px),
ne na breakpointu skládání:

```php
$table
    ->mobileBreakpoint('md')              // sbalit až pod 768 px
    ->collapseHeaderActionsOnMobile()
```

Sbalí se od **2** spustitelných akcí hlavičky výš — jedno tlačítko ještě není
tlačenice a toolbar se sbaluje dřív než akce řádku v kartě, protože sdílí řádek
s vyhledávacím polem. Práh nastavíte stejně:

```php
->collapseHeaderActionsOnMobile(threshold: 3)   // dvě tlačítka nechat vedle sebe, sbalit od tří
->collapseHeaderActionsOnMobile(threshold: 1)   // sbalit vždy
```

Spouštěč je **pojmenovaný** — „Akce“ (`wire-table::messages.actions_label`)
v barvě značky. Akce hlavičky bývají vstupem do stránky („Nová faktura“) a holé
„⋮“ se čte jako „něco navíc“, ne jako místo, kde začít — na telefonu ho nikdo
nenajde. Napište, co za ním je, nebo si nechte původní spouštěč jen s ikonou tam,
kde akce opravdu vedlejší jsou:

```php
->collapseHeaderActionsOnMobile(label: 'Nový výkaz', icon: 'plus')   // "+ Nový výkaz ▾"
->collapseHeaderActionsOnMobile(label: false)                        // jen ikona "⋮", jako dřív
```

Počítají se jen akce, které smí uživatel spustit, takže tabulka, jejíž druhá akce
je zahrazená autorizací, si první nechá jako běžné tlačítko. Menu je kanonická
`ActionGroup` — přebírá `sheetOnMobile()` / `mobileBreakpoint()`, takže se na
telefonu ve výchozím stavu otevře jako spodní sheet, a když jeho podmínky přežije
jediná akce, sbalí se rovnou na její tlačítko.

Obě poloviny leží v dokumentu na každé šířce (co je vidět, rozhoduje CSS), takže
se sbalená kopie vykreslí **bez** `keyboardShortcut()` jednotlivých akcí:
vykreslená zkratka je posluchač na *okně* a druhá registrace by na jeden stisk
spustila akci dvakrát. Viditelné desktopové tlačítko si ji ponechá.

```php
class ListInvoices extends Component
{
    use WithTable;

    public function table(Table $table): Table
    {
        return $table
            ->model(Invoice::class)
            ->columns([
                TextColumn::make('number'),
                TextColumn::make('total')->money('CZK'),
            ])
            ->headerActions([
                HeaderAction::make('create')          // [tl! focus:start]
                    ->label('Nová faktura')
                    ->icon('plus')
                    ->keyboardShortcut('c')           // jen desktop — viz výše
                    ->url(route('invoices.create')),

                HeaderAction::make('import')
                    ->label('Import CSV')
                    ->icon('arrow-up-tray')
                    ->action(fn () => $this->importInvoices()),
            ])
            ->collapseHeaderActionsOnMobile();        // [tl! focus:end]
    }
}
```

### Anatomie karty

Karta je záznam, ne přestrojené pořadí sloupců. Hierarchii nesou čtyři pojmenované
sloty — co to je, čí to je, za kolik — a zbytek spadne do mřížky popisek/hodnota
pod nimi:

```text
┌──────────────────────────────────────────────┐
│ INV-1001                        9 350 Kč  ⋮  │  titulek · metrika · akce
│ Northwind Traders                            │  podřádek
│ [ zaplaceno ]                                │  meta
│ ─────────────────────────────────────────    │
│ POZNÁMKA        REFERENCE                    │  všechno ostatní
│ První objednávka 2026/114                    │
└──────────────────────────────────────────────┘
```

Deklarovat kvůli tomu nemusíte nic: sloty se odvodí ze sloupců, které už máte.

| Slot | Odvozeno z |
| ---- | ---------- |
| `title` | první viditelný sloupec |
| `metric` | poslední sloupec zarovnaný vpravo — tedy to, co dělá `money()` a `numeric()` |
| `meta` | badge sloupce |
| `subtitle` | první sloupec, který si nevzal jiný slot |
| mřížka detailů | všechno zbylé |

Když odvození hádá špatně, řekněte to — buď u sloupce:

```php
TextColumn::make('total')->money()->mobileMetric(),
BadgeColumn::make('status')->mobileMeta(),
TextColumn::make('reference')->mobileDetail(),   // ať zůstane mimo hlavičku
```

…nebo pro celou tabulku, což přebije odvození i deklarace u sloupců:

```php
use NyonCode\WireTable\Support\MobileCardConfig;

$table->mobileCard(fn (MobileCardConfig $card) => $card
    ->title('number')
    ->subtitle('customer')
    ->metric('total')
    ->meta(['status', 'due_at']));
```

Metrika sedí vpravo na řádku s titulkem v tabulárních číslicích, takže se sloupec
částek dá porovnávat po pravé hraně místo čtení karta po kartě.

### Podřádky na kartě

Rozbalené děti se vykreslí jako seznam, ne jako vnořená tabulka z desktopu: název
vlevo, jeho částka na stejné pravé hraně jako metrika karty, doplňující detail pod
tím.

```text
│ 3 položky                                 ⌄  │
│ ──────────────────────────────────────────── │
│ 27" monitor                    5 600 Kč   ⋮  │
│ Jednotka: 5 600 Kč                           │
│ Mechanická klávesnice          2 400 Kč   ⋮  │
│ Jednotka: 1 200 Kč                           │
│ Mezisoučet                     9 350 Kč      │
```

Mezisoučty za rodiče, tlačítko „Zobrazit dalších N“ i akce dětí tady fungují —
dřív to uměl jen desktop, zatímco karta slila všechny děti do jedné nerozlišitelné
mřížky.

Akce dětí se vždy sbalí pod jeden spouštěč `⋮`, ať `collapseActionsOnMobile()`
říká cokoli: řádek dítěte je užší než karta, která ho drží, a dvě tlačítka s
popiskem tam rozdrtí název položky na tři tečky.

Sbalený přepínač uvádí počet dětí (`3 položky`), když je číslo už v paměti, a
jinak se vrátí k `Detail` — sbalený řádek nemá děti načtené eager loadem, takže spočítat
je by stálo jeden dotaz na kartu. Přidejte do základního dotazu `->withCount('items')`
a každá karta svůj počet uvede zadarmo.

### Součty na kartě

Desktopové součty bydlí v `<tfoot>` tabulky, kterou skládané karty skrývají —
stohovaná tabulka tedy neukazovala žádné součty, což je v účetní tabulce zrovna
to číslo, kvůli kterému tam uživatel je. Nově se vykreslí pod kartami jako řádky
popisek/hodnota, na stejné pravé hraně jako metrika každé karty, se stejným
přepínačem rozsahu *Vše / Tato stránka / Výběr*, jaký má desktopová patička:

```text
│ INV-1003                          8 450 Kč │
├────────────────────────────────────────────┤
│ Zobrazeno:            [ Vše ][Tato stránka]│
│ Celkem položek · Položky                  7 │
│ Celkem · Celkem                  35 900 Kč  │
│ Průměr · Celkem                  11 967 Kč  │
```

Není co nastavovat — sloupec se `summarize*()` dostane svůj součet sem stejně
jako do patičky tabulky, a celkové součty podřádků jdou stejnou cestou.

### Breakpointy sloupců

```php
// Viditelné od md nahoru (skryté na mobilu)
TextColumn::make('email')->visibleFrom('md')

// Skryté od lg nahoru (viditelné jen na mobilu/tabletu)
TextColumn::make('phone')->hiddenFrom('lg')

// Zkratky
TextColumn::make('address')->onlyOnDesktop()       // ≥md
TextColumn::make('avatar')->onlyOnMobile()          // <md
TextColumn::make('subtitle')->onlyOnTabletAndUp()   // ≥sm
TextColumn::make('metadata')->onlyOnLargeScreens()  // ≥lg
```

### Mobilní zobrazení jednotlivých záznamů

```php
TextColumn::make('user')
    ->mobileDisplayUsing(fn ($state, $record) => $record->name)
    ->desktopDisplayUsing(fn ($state, $record) => "{$record->name} ({$record->email})")
```

Closure varianty dodává **obsah** buňky, přesně jako `displayUsing()`. Všechno
ostatní, co sloupec deklaruje — odkaz na záznam, ikona, velikost a řez,
kopírovací tlačítko, popisek — ho pořád obaluje, takže sloupec o svoje
affordance na jedné šířce nepřijde:

```php
TextColumn::make('user')
    ->actionUrl(fn ($record) => route('users.show', $record))   // [tl! focus]
    ->copyable()                                                // [tl! focus]
    ->mobileDisplayUsing(fn ($state, $record) => $record->name)  // pořád odkaz, pořád kopírovatelné
```

Deklarovat jen jednu variantu je v pořádku: druhá šířka spadne na
`displayUsing()`, pokud existuje, jinak na naformátovaný stav. Když se obě šířky
vykreslí stejně, buňka se vypíše jednou, bez breakpointových obalů.

---

<a id="column-toggling"></a>
## Přepínání sloupců

Uživatelé mohou zobrazit/skrýt přepínatelné sloupce přes rozbalovací nabídku výběru sloupců:

```php
// Označit konkrétní sloupce jako přepínatelné
TextColumn::make('phone')
    ->toggleable(isToggledHiddenByDefault: true) // uživatel ho může zobrazit; začíná skrytý

TextColumn::make('notes')
    ->toggleable()
    ->visibleFrom('lg')             // výchozí viditelné od lg, ale uživatel může přepsat
```

`toggleable()->hidden()` znamená pořád totéž a vyvolá upozornění na zastarání; ve 3.0 zmizí. Samotné
`hidden()` bez `toggleable()` sloupec z tabulky vyjme úplně — viz
[viditelnost](columns/index.md#viditelnost-a-prepinatelnost).

Ve výchozím stavu množina zobrazených/skrytých sloupců žije jen po dobu života
komponenty (po úplném reloadu stránky se resetuje).

### Zapamatování rozvržení pro každého uživatele

Zavolejte `rememberColumns()` se stabilním klíčem — tabulka při mountu načte uložené
rozvržení aktuálního uživatele a při každém přepnutí sloupce ho uloží, takže si
každý uživatel drží vlastní uspořádání sloupců i po reloadu. V přepínači se
objeví tlačítko „Obnovit sloupce“ pro návrat na výchozí nastavení.

```php
$table
    ->columns([
        TextColumn::make('name'),
        TextColumn::make('email')->toggleable(),
        TextColumn::make('phone')->toggleable(isToggledHiddenByDefault: true),
    ])
    ->rememberColumns('users-index'); // stabilní, unikátní pro tabulku
```

Preference driver scopuje na `auth()->user()`, takže **jeden klíč slouží všem
uživatelům** — funguje pro libovolný počet tabulek (různé klíče) i uživatelů.
Uložený sloupec, který už neexistuje (přejmenovaný/odebraný), je při načtení
ignorován.

**Kam se ukládá** řídí driver zvolený v `config('wire-table.preferences')`:

| Driver     | Persistence                                     | Nastavení |
|------------|-------------------------------------------------|-----------|
| `null`     | Neukládá se (výchozí)                            | — |
| `session`  | Session uživatele                               | žádné |
| `database` | Řádek `wire_preferences` na (uživatel, plocha) | publish + migrace |

```php
// config/wire-table.php
'preferences' => [
    'default' => env('WIRE_TABLE_PREFERENCES_DRIVER', 'null'), // přihlášení uživatelé
    'guest'   => env('WIRE_TABLE_PREFERENCES_GUEST_DRIVER', 'session'), // návštěvníci
    // ...
],
```

Pro database driver publikujte a spusťte migraci — ta je ve **wire-core**, protože
úložiště je sdílené:

```bash
php artisan vendor:publish --tag="wire-core::migrations"
php artisan migrate
```

> **Úložiště se ve 2.0 přestěhovalo o patro níž.** Začalo tady jako
> `TablePreferenceDriver` a tabulka `table_preferences`, protože skryté sloupce
> tabulky byly první věc, kterou si někdo chtěl pamatovat. Layout dashboardu má
> ale přesně týž tvar — JSON bag podle plochy a uživatele — a widgety žijí ve
> `wire-core`, na kterém table závisí, takže se z widgetu na tohle úložiště
> nedalo dosáhnout. Teď je to
> `NyonCode\WireCore\Foundation\Preferences\Contracts\PreferenceDriver`,
> tabulka se jmenuje `wire_preferences` a sloupec `surface_key`. Na tom, jak se
> konfiguruje *tabulka*, se nezměnilo nic: `config('wire-table.preferences')`
> zůstává. Migrace existující instalaci tabulku přejmenuje, nenechá ji ležet.

Driver lze přepsat pro jednu tabulku (např. vynutit databázi i když je globální
výchozí `session`), nebo zapojit vlastní úložiště implementující
`PreferenceDriver`:

```php
$table
    ->rememberColumns('reports')
    ->preferenceDriver(app(DatabasePreferenceDriver::class));
```

---

<a id="saved-views"></a>
## Uložené pohledy

Uložený pohled **jsou preference téhle tabulky pod jménem** — a layout, na který
se uživatel právě dívá, je ten nepojmenovaný. Proto uložené pohledy nejsou druhé
úložiště: `savedViews()` jede po stejném driveru, pod stejným klíčem a se stejným
scopováním na uživatele jako `rememberColumns()` výše, jen s jednou dimenzí navíc.

```php
$table
    ->rememberColumns('orders-index')
    ->savedViews();                   // sdílí klíč, který právě dostal
```

Klíč předávejte jen tehdy, když tabulka chce uložené pohledy **bez** pamatování
aktuálního layoutu: `->savedViews('orders-index')`. Tabulka, která zavolá
`savedViews()` bez argumentu a nikdy nezavolala `rememberColumns()`, má uložené
pohledy **vypnuté** — potichu, protože alternativou je vymyslet klíč z názvu
třídy komponenty, a ten by se pohnul v den, kdy třídu někdo přejmenuje, a vzal
by s sebou všechny uložené pohledy.

### Co pohled nese

Pohled je seznam cest do stavu, ne snímek komponenty:

| Nese | Nenese |
| --- | --- |
| Sloupec a směr řazení | **Výběr** — výběr je o záznamech a jeho obnovení zaškrtne políčka, která uživatel nikdy nezaškrtl; uložený režim `all` by navíc znamenal „všechno, co filtr matchuje“ proti filtru, který se mezitím posunul |
| Velikost stránky | **Otevřený modal** — to je místo, kde uživatel stojí, ne layout |
| Hledaný výraz | **Kurzor** a rozbalení jednotlivých řádků — obojí pojmenovává záznamy, které už ve výsledku být nemusí |
| Filtry a filtry sloupců | Latch lazy loadingu, který patří jednomu requestu |
| Skryté sloupce | |
| Rozbalit vše, sbalené skupiny, filtry a řazení podřádků | |
| Rozsah souhrnů | |

Obnovení není slepý zápis zpátky. Množina skrytých sloupců se protne se sloupci,
které pořád existují a pořád jdou přepínat, takže rok starý pohled pojmenovávající
přejmenovaný sloupec neskryje nic místo toho, aby skryl špatný; a uloženou cestu,
kterou tahle verze frameworku nezná, ignoruje, místo aby ji nasadila do stavu.
Aplikace pohledu taky resetuje stránku — záznamy na obrazovce se změnily, takže
stránka, na které se pohled ukládal, není stránka tohohle pohledu.

### V UI

Přepínač žije **uvnitř existujícího menu nastavení pohledu**, vedle výběru
sloupců, ne ve vlastní rozbalovací nabídce: ovládací prvek už se jmenuje „nastavení
pohledu“ a druhý trigger by byly dvě místa, kde hledat jednu věc. Uložení se
zeptá na jméno; každý uložený pohled má řádek, který ho aplikuje, a ovládací
prvek, který ho smaže. Smazání pohledu se nikdy nedotkne layoutu, na kterém
uživatel stojí.

```php
use Livewire\Component;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Filters\SelectFilter;
use NyonCode\WireTable\Table;

class ListOrders extends Component
{
    use WithTable;

    public function table(Table $table): Table
    {
        return $table
            ->model(Order::class)
            ->searchable()
            ->columns([
                TextColumn::make('number')->sortable(),
                TextColumn::make('customer')->toggleable(),
                TextColumn::make('total')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->options([
                    'draft' => 'Draft',
                    'paid' => 'Paid',
                ]),
            ])
            ->rememberColumns('orders-index')   // [tl! focus:start]
            ->savedViews();                     // [tl! focus:end]
    }
}
```

Uživatel si pak vyfiltruje `paid`, seřadí podle částky, skryje dva sloupce a
uloží to jako „Unpaid this month“ — a příští týden dostane všechny čtyři věci
zpátky z menu.

### Úložiště a sdílení

Driver klíčuje pohled trojicí **(tabulka, uživatel, jméno pohledu)**. Pohledy
uživatele jsou jeho vlastní, stejně jako jeho layout sloupců. **Sdílený pohled** —
takový, který vidí každý, kdo tabulku používá — je tentýž řádek bez uživatele.

Sdílení zapne `->shareViews()`. Sdílené pohledy pak v menu vidí všichni, označené
ikonou skupiny a uvedené za jejich vlastními. Argument říká, kdo smí pohled
**zveřejnit** a znovu smazat:

```php
$table
    ->rememberColumns('orders-index')
    ->savedViews()
    ->shareViews('orders.share-views'); // [tl! focus]
```

`true` pustí každého přihlášeného, řetězec je oprávnění, na které se ptá Gate, a
closure dostane uživatele a odpoví. Kdo smí zveřejňovat, dostane druhé tlačítko,
*Uložit pro všechny*, a mazání u každého sdíleného pohledu; ostatní je mohou jen
použít. Každý endpoint to na serveru ověří znovu. Sdílení potřebuje úložiště, které
má „všechny“ — driver implementující `SharesViews`, což databázový driver dělá.
Nad session driverem je řádek bez uživatele aktuální session, takže sdílení zůstane
vypnuté. Nad úložištěm, které sdílí, host vlastní pohledy nemá: jeho řádek by byl
bez uživatele, a řádek bez uživatele *je* sdílený pohled.

Sdílený pohled jde také připravit bez UI, zápisem přes driver:

```php
app(DatabasePreferenceDriver::class)->save(
    'orders-index',
    null,                     // bez uživatele — vidí ho každý
    ['sort.column' => 'total', 'sort.direction' => 'desc'],
    'Biggest first',
);
```

Uložení pod jménem, které už existuje, ho nahradí místo duplikace, a prázdné
jméno odmítnou všechny tři endpointy — nepojmenovaný bag je živý layout, takže
přijmout `''` by znamenalo nechat „Uložit“ přepsat layout sám sebou a „Smazat“
ho zahodit.

### API uložených pohledů

```php
->savedViews(?string $key = null)     // null použije klíč z rememberColumns(); bez něj vypnuto
->getSavedViewsKey(): ?string         // null, když jsou uložené pohledy vypnuté
->shareViews(Closure|string|bool $who = true) // kdo smí zveřejňovat sdílené pohledy: kdokoli přihlášený, oprávnění, nebo fn ($user): bool; false vypne
->sharesViews(): bool                 // zda tabulka nabízí sdílené pohledy
->mayShareViews(mixed $user): bool    // zda je tento uživatel smí zveřejňovat a mazat
```

Endpointy komponenty, pro vlastní view nebo pro test:

```php
$this->saveTableView(string $name, bool $shared = false): void   // zachytí aktuální pohled pod jménem; shared: pro všechny
$this->applyTableView(string $name, bool $shared = false): void  // obnoví ho a resetuje stránku
$this->deleteTableView(string $name, bool $shared = false): void // smaže ho; živý layout zůstává
$this->getTableViews(): array                 // jména tohoto uživatele, pro přepínač
$this->getSharedTableViews(): array           // jména sdílená se všemi
$this->canShareTableViews(): bool             // zda je tento uživatel smí zveřejňovat a mazat
```

---

<a id="row-context-menu"></a>
## Kontextové menu řádku

Nechte pokročilé uživatele **kliknout pravým tlačítkem na řádek** a otevřít menu
akcí u kurzoru — zkratka vedle sloupce s akcemi. Akce menu se definují
**samostatně** navázáním každé z nich na trigger pravého tlačítka (nejsou to akce
z `->actions()` toolbaru), takže je menu explicitní, ne implicitní kopie tlačítek
řádku — pokud je chcete stejné, předejte stejné objekty. Používá stejný styl položek
jako rozbalovací action-group.

```php
$table
    ->columns([/* ... */])
    ->actions([EditAction::make()])            // toolbar řádku
    ->recordActions([                          // samostatné pravé menu
        ViewAction::make()->onContextMenu(),
        EditAction::make()->onContextMenu(),
        DeleteAction::make()->action(fn ($record) => $record->delete())->onContextMenu(),
    ]);
```

- Menu ukáže přesně **viditelné** akce menu (skryté/neautorizované se vynechají);
  řádek bez viditelné akce menu neukáže.
- Položky seskupíte `Action::divider()->onContextMenu()` mezi nimi. O oddělovačích
  se rozhoduje **pro každý řádek** stejně jako v rozbalovací action-group: kde jsou
  u záznamu skryté všechny položky na jedné straně oddělovače, zmizí i oddělovač,
  takže menu nikdy nezačíná ani nekončí čárou a dvě čáry za sebou neukáže.
- V jeden okamžik je otevřené **jen jedno** menu — kliknutí pravým na jiný řádek
  předchozí zavře.
- Je připnuté ke kurzoru a udrží se ve viewportu; zavře se kliknutím mimo,
  klávesou `Escape`, scrollem nebo po zvolení akce (ta se spustí normálně, např.
  otevře svůj modal).
- Jde o funkci pro **desktop ukazatel** — dotyková zařízení kontextové menu
  nemají, takže sloupec s akcemi zůstává hlavním ovládáním.

---

<a id="notifications-per-table"></a>
## Notifikace pro jednotlivé tabulky

Přepsat globální notifikační driver pro konkrétní tabulku:

```php
$table->notificationDriver('livewire')   // použít Livewire události pro tuto tabulku
```

Užitečné, když různé části vaší aplikace používají různá notifikační UI.

---

<a id="url-state-persistence"></a>
## Perzistence stavu v URL

Přetrvat stav tabulky (hledání, řazení, počet na stránku, filtry) v URL pro odkazy, které lze uložit do záložek a sdílet:

```php
public function table(Table $table): Table
{
    return $table
        ->model(User::class)
        ->queryString()
        ->columns([...])
        ->filters([...]);
}
```

URL pak vypadají takto:

```text
/users?search=john&sort=name&direction=desc&per_page=25&filter_role=admin
```

Sledované parametry:

| Parametr | Stav | Poznámky |
|---|---|---|
| `search` | globální hledání | jen když je tabulka searchable |
| `sort`, `direction` | stav řazení | přijímají se jen názvy řaditelných sloupců |
| `per_page` | velikost stránky | přijímají se jen hodnoty z `perPageOptions()` |
| `filter_{name}` | hodnota filtru | jeden parametr na filtr |
| `page` | aktuální stránka | zpracováno Livewire `WithPagination`; stránka za koncem se zakotví na poslední zaplněnou |

Vícepolní filtry se rozšíří na parametry se suffixem: `NumberRangeFilter`
se stane `filter_price_min` / `filter_price_max`, rozsahový `DateFilter`
se stane `filter_created_at_from` / `filter_created_at_to`. Filtry používající
`multiple()` přijímají pole syntax (`filter_status[]=active&filter_status[]=trial`).

Příchozí URL hodnoty se validují proti konfiguraci tabulky —
neznámé sloupce řazení, hodnoty počtu na stránku mimo `perPageOptions()` a
parametry pro neznámé nebo skryté filtry se ignorují. Stejná kontrola běží
i na živé `wire:model` cestě, takže podvržený Livewire payload si nemůže
vyžádat velikost stránky, kterou tabulka nenabízí.

### Více tabulek na stránku

Názvy parametrů jsou globální v rámci jedné URL. Když se na stejné stránce vykreslí dvě
tabulky s perzistencí v query stringu, dejte každé prefix:

```php
$table->queryString('orders_');   // ?orders_search=…&orders_filter_status=…
```

### Poznámky

- URL naplnění vyhrává nad hodnotami `defaultSort()` / filter `default()`.
- Filtry, jejichž názvy obsahují tečky (filtry relací jako `author.name`),
  nejsou sledovány v URL.
- URL se aktualizuje přes `history.replaceState`, takže psaní do vyhledávacího
  pole nezaplaví historii prohlížeče; parametry zase zmizí, když se stav vrátí
  na výchozí.

---

<a id="browser-testing-selectors"></a>
## Selektory pro browser testy

Každá interaktivní část tabulky nese stabilní `data-testid` (a přístupný
název/role tam, kde je ovládač jen ikona), takže [Pest v4 Browser
Testing](https://pestphp.com/docs/browser-testing) na ni umí cílit na
uživatelské úrovni bez křehkých CSS selektorů.

| Část | Selektor |
|------|----------|
| Vyhledávací pole | `data-testid="table-search"` (+ `aria-label`) |
| Trigger filtrů | `data-testid="table-filters-trigger"` |
| Reset filtrů | `data-testid="table-filter-reset"` |
| Chip filtru / odebrání | `data-testid="filter-chip-{název}"` / `filter-chip-remove-{název}` |
| Přepínač sloupců | `data-testid="table-column-toggle"` |
| Výběr počtu na stránku | `data-testid="table-per-page"` |
| Stránkování | `data-testid="table-page-prev"` / `table-page-next` / `table-page-{n}` |
| Řaditelná hlavička | `data-testid="table-sort-{sloupec}"` |
| Buňka filtru sloupce | `data-testid="table-filter-{sloupec}"` |
| Buňka těla | `data-testid="table-cell-{sloupec}"` (+ `data-column`) |
| Inline-edit buňka | `data-testid="table-editable-{sloupec}"` |
| Řádek | `data-testid="table-row"` + `data-row-key="{klíč}"` (mobilní karta: `table-card`) |
| Vybrat vše / řádek / karta | `data-testid="table-select-all"` / `table-row-select` / `table-card-select` (`role="checkbox"`, `aria-label`) |
| Rozbalení podřádku | `data-testid="table-row-expand"` (`aria-expanded`) |
| Akce řádku | `data-testid="action-{název}"` (+ `aria-label`) |
| Hlavička / bulk / menu akce | `data-testid="header-action-{název}"` / `bulk-action-{název}` / `menu-action-{název}` |
| Akce prázdného stavu | stejné testid jako její druh (`action-{název}` / `header-action-{název}`) — při `stackedOnMobile()` sedí **dvakrát**, jednou za každý layout, takže vybírejte ten viditelný |
| Bulk lišta / zrušit výběr | `data-testid="table-bulk-bar"` / `table-deselect"` |
| Ovládač filtru v panelu | `data-testid="filter-{name}"` (vstup uvnitř Select / Ternary / vlastního panelového filtru — odlišné od buňky hlavičky `table-filter-{column}`) |
| Trigger action group | `data-testid="action-group-trigger"` |
| Kopírovací tlačítko buňky | `data-testid="cell-copy"` |
| Buňka ButtonColumn | `data-testid="column-button"` |
| Přepínač pollingu | `data-testid="polling-toggle"` |
| Ovládače sub-řádků | `data-testid="subrows-master-toggle"` / `subrows-expand-all-rows` / `subrows-reset-filters` / `subrows-show-more` / `subrows-sort-{column}` |
| Přepínač rozsahu souhrnu | `data-testid="summary-scope-{value}"` |

Akce jdou cílit i přes viditelný popisek a volby filtru přes jejich text —
preferuj je pro nejvěrnější uživatelské asserce:

```php
it('filtruje uživatele podle role', function () {
    $page = visit('/users');

    $page->assertSee('Ann')->assertSee('Bob');

    // Otevři searchable Role filtr a vyber hodnotu (uživatelská úroveň).
    $page->click('@table-filter-role')       // data-testid
        ->fill('search', 'Man')
        ->click('Manager');

    $page->assertSee('Bob')->assertDontSee('Ann');
});

it('upraví první řádek přes jeho akci', function () {
    visit('/users')
        ->within('[data-row-key="1"]', fn ($row) => $row->click('@action-edit'))
        ->assertSee('Upravit uživatele');
});
```

Celá aktivní plocha — vyhledávání, řazení, filtry sloupců, výběr řádků, akce,
kontextové menu i přepínač sloupců — je takto dosažitelná.

**Mimo tabulku** platí stejná konvence napříč sdíleným UI, takže celý tok
(otevřít modal, vyplnit formulář, potvrdit) je plně mapovatelný:

Konvence názvů (aby šel odvodit jakýkoli hook): **každé** pole formuláře má
kontejner `form-field-{statePath}`; interaktivní typy navíc vystavují ovládač
`form-{typ}-{statePath}`, jehož podovládače přidávají `-{akce|hodnota|index}`.
Prosté text / number inputy mají jen kontejner (cil ho, nebo `<input>` uvnitř) —
žádný `form-text-{path}` hook neexistuje.

| Plocha | Selektor |
|--------|----------|
| Každé pole formuláře (kontejner) | `data-testid="form-field-{statePath}"` (+ `data-field`) |
| Toggle / checkbox / slider | `form-toggle-{path}`, `form-checkbox-{path}`, `form-slider-{path}` |
| Radio / checkbox-list volby | `form-radio-{path}-{value}`, `form-checklist-{path}-{value}` (+ `-select-all` / `-deselect-all` / `-search`) |
| Repeater / key-value | `form-repeater-{path}-add|remove-{i}|reorder-{i}`, `form-keyvalue-{path}-add|remove-{i}` |
| File / tags | `form-file-{path}-dropzone|remove-{i}`, `form-tags-{path}-remove-{i}` |
| Date-time picker | `form-datetime-{path}-trigger|prev-month|next-month|day-{d}|hours-up|hours-down|minutes-up|minutes-down|seconds-up|seconds-down|clear|done` |
| Color / rating / OTP | `form-color-{path}` (+ `-hex` / `-swatch-{barva}`), `form-rating-{path}-star-{n}`, `form-otp-{path}-{i}` |
| Editory (markdown/rich/tiptap) | `form-editor-{path}` (tělo) + `-{command|index}` toolbar tlačítka + `-write` / `-preview` taby |
| Field / affix / hint akce | `field-action-{path}-{name}` |
| Searchable select (formuláře + filtry) | `select-trigger` / `select-search` / `select-option-{value}` / `select-clear`; triggery akcí volby `form-select-{path}-create-option` / `-edit-option`; modaly pro vytvoření/úpravu možnosti: `select-create-save|cancel`, `select-edit-save|cancel` |
| MorphToSelect | `form-select-{path}-type` (typ morphu) / `form-select-{path}-record` (výběr záznamu) |
| Modal / slide-over / potvrzení | `modal-close`, `slide-over-close`, `modal-cancel` / `modal-submit`, `modal-back` / `modal-next`, `confirmation-confirm` / `confirmation-cancel`, `modal-footer-action-{name}` |
| Wizard / tabs / sekce / callout | `wizard-step-{i}` / `wizard-back` / `wizard-next`, `tab-{i}`, `section-toggle`, `callout-dismiss` |
| Toasty | `toast-dismiss`, `toast-action-{i}`, `toast-expand` |
| Akce infolistu | `infolist-action-{name}` |
| Sortable úchyt | `sortable-handle` (`role="button"`, `aria-label`) |

---

<a id="custom-views"></a>
## Vlastní pohledy

### Vlastní pohled tabulky

```php
$table->view('my-custom-table-view')
```

Wire Table resolvuje pohledy s podporou namespace. Výchozí pohledy můžete publikovat a přepsat:

```bash
php artisan vendor:publish --tag=wire-table::views
```

Publikováno do `resources/views/vendor/wire-table/`.

### Trait HasView

Trait `HasView` poskytuje logiku resolvování pohledů:

```php
// Resolvuje v pořadí:
// 1. Explicitní pohled nastavený přes ->view()
// 2. Pohled balíčku: wire-table::table
$table->getView();
```

---

## Kompletní příklad z reálného světa

```php
class OrderTable extends Component
{
    use WithTable;

    protected $queryString = [
        'tableSearch' => ['except' => '', 'as' => 'q'],
        'tableSortColumn' => ['except' => '', 'as' => 'sort'],
        'tableFilters' => ['except' => [], 'as' => 'f'],
    ];

    public function table(Table $table): Table
    {
        return $table
            ->model(Order::class)
            ->modifyQueryUsing(fn ($q) => $q->where('tenant_id', auth()->user()->tenant_id))
            ->columns([
                TextColumn::make('number')
                    ->fontFamily('mono')
                    ->searchable()
                    ->sortable()
                    ->copyable(),

                StackedColumn::make('customer')
                    ->avatar('customer.avatar_url')
                    ->primary('customer.name')
                    ->secondary('customer.email')
                    ->circular()
                    ->searchable()
                    ->searchColumns(['customer.name', 'customer.email']),

                TextColumn::make('items_count')
                    ->counts('items') // [tl! focus]
                    ->label('Items')
                    ->alignCenter()
                    ->sortable(),

                TextColumn::make('total')
                    ->money('CZK')
                    ->sortable()
                    ->alignRight()
                    ->weight('bold')
                    ->summarize('sum', 'Page Total', scope: 'page')
                    ->summarize('sum', 'Grand Total', scope: 'query'),

                BadgeColumn::make('status')
                    ->colors([
                        'draft' => 'gray',
                        'pending' => 'warning',
                        'processing' => 'info',
                        'shipped' => 'success',
                        'delivered' => 'primary',
                        'cancelled' => 'danger',
                    ])
                    ->icons([
                        'pending' => 'clock',
                        'processing' => 'refresh',
                        'shipped' => 'truck',
                        'delivered' => 'check',
                        'cancelled' => 'x',
                    ]),

                TextColumn::make('created_at')
                    ->dateTime('d.m.Y H:i')
                    ->sortable()
                    ->size('sm')
                    ->textColor('gray')
                    ->visibleFrom('lg'),

                PollColumn::make('shipping_status')
                    ->interval('30s')
                    ->badge()
                    ->colors(['success' => 'delivered', 'info' => 'in_transit', 'gray' => 'waiting'])
                    ->pollWhile(fn ($state) => $state === 'in_transit')
                    ->visibleFrom('md'),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options([
                        'pending' => 'Pending',
                        'processing' => 'Processing',
                        'shipped' => 'Shipped',
                        'delivered' => 'Delivered',
                        'cancelled' => 'Cancelled',
                    ])
                    ->multiple()
                    ->default(['pending', 'processing']),

                DateFilter::make('created_at')
                    ->range()
                    ->fromLabel('From')
                    ->toLabel('Until'),

                NumberRangeFilter::make('total')
                    ->min(0)->max(1000000)->step(100),

                TernaryFilter::make('has_invoice')
                    ->label('Invoice Generated')
                    ->query(fn (Builder $q, bool $value) => $value
                        ? $q->whereNotNull('invoice_id')
                        : $q->whereNull('invoice_id')),
            ])
            ->actions([
                Action::make('view')
                    ->icon('eye')
                    ->url(fn ($r) => route('orders.show', $r)),

                ActionGroup::make('more', [
                    Action::make('invoice')
                        ->icon('document')
                        ->visible(fn ($r) => $r->status !== 'draft')
                        ->action(fn ($r) => $r->generateInvoice()),
                    Action::make('duplicate')
                        ->icon('copy')
                        ->action(fn ($r) => $r->replicate()->save()),
                    Action::divider(),
                    Action::make('cancel')
                        ->icon('x')
                        ->color('danger')
                        ->visible(fn ($r) => ! in_array($r->status, ['delivered', 'cancelled']))
                        ->requiresConfirmation()
                        ->modalHeading('Cancel this order?')
                        ->action(fn ($r) => $r->cancel()),
                ]),
            ])
            ->bulkActions([
                BulkAction::make('export')
                    ->icon('download')
                    ->action(fn ($records) => $this->export($records)),
                DeleteBulkAction::make()->action(fn ($records) => $records->each->delete()),
            ])
            ->headerActions([
                HeaderAction::make('create')
                    ->label('New Order')
                    ->icon('plus')
                    ->url(route('orders.create')),
            ])
            ->subRows(fn ($record) => $record->items)
            ->subRowColumns([
                TextColumn::make('product.name'),
                TextColumn::make('quantity')->alignCenter(),
                TextColumn::make('unit_price')->money('CZK'),
                TextColumn::make('subtotal')->money('CZK')->weight('bold'),
            ])
            ->defaultSort('created_at', 'desc')
            ->searchable()
            ->paginated()
            ->perPage(25)
            ->perPageOptions([10, 25, 50, 100])
            ->selectable()
            ->striped()
            ->hoverable()
            ->stackedOnMobile()
            ->emptyState(
                heading: 'No orders found',
                description: 'Create your first order to get started.',
                icon: 'shopping-cart',
            )
            ->emptyStateActions([
                Action::make('createFirstOrder')
                    ->label('New Order')
                    ->icon('plus')
                    ->url(route('orders.create')),
            ]);
    }
}
```
