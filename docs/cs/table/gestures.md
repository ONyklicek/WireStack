---
order: 48
summary: Ovládejte tabulku klávesnicí, vybírejte řádky tažením a používejte kontextovou nabídku i úchyt pro vyplnění. Každou funkci lze zapnout zvlášť.
---

# Vrstva gest

Tabulka wire-table podporuje ovládání známé z desktopových aplikací: šipkami lze
procházet řádky, klávesou `Shift` rozšířit výběr, tažením přes sloupec
zaškrtávacích polí vybrat více řádků, pravým tlačítkem otevřít nabídku řádku,
klávesou `?` zobrazit klávesové zkratky a úchytem pro vyplnění zkopírovat
hodnotu do dalších buněk.

Toto ovládání se hodí zejména pro interní administraci. U veřejných výpisů může
být rušivé, proto je ve výchozím stavu vypnuté.

Je to proto jeden vypínač a tabulka začíná na té tiché straně:

```php
->gestures()
```

Tohle je ta desktopová tabulka. Bez toho dostanete obyčejnou webovou — tu, kterou
většina stránek chce.

## Co tabulka dostane, když si neřekne

**Ovládání řádků je ve výchozím stavu vypnuté.** Jednotlivé funkce aktivujete
pouze tehdy, když je vaše tabulka potřebuje. Tím zůstane běžné ovládání pro
návštěvníky jednoduché:

- **Klávesová navigace** dá řádky do pořadí tabulátoru, označí aktivní řádek
  a začne odpovídat na šipky a `mod`+klávesu.
- **Označování tažením** promění stisk v checkboxovém sloupci na blokový výběr —
  gesto, které lidé najdou omylem dřív než schválně.
- **Rozsahový výběr** přepisuje význam modifikovaného kliku: `Shift`+klik přestane
  být klikem a stane se z něj „všechno mezi tímhle a posledním“. Ve správci
  souborů správně, v seznamu článků překvapivě.

Tabulka se `selectable()` proto začíná jako zaškrtávátka a nic víc a delegovaný
Alpine controller se ani nevykreslí. Co zůstává povolené, stejně potřebuje
vlastní pozvánku: kontextové menu potřebuje navázané akce, fill handle potřebuje
`->fillHandle()` a nápověda `?` potřebuje klávesovou vrstvu, kterou tenhle default
nechává vypnutou.

```php
// Obyčejný výpis. Checkboxy fungují a nic jiného:
// žádné šipky, žádné označování tažením, žádný modifikovaný klik s jiným významem.
Table::make()->selectable()

// Ta samá tabulka jako aplikace.
Table::make()->gestures()->selectable()
```

Když chcete jít opačným směrem — žádné kontextové menu, žádné rozsahy, žádný fill
handle, vůbec nic — řekněte si o to:

```php
->gestures(false)
```

## Co se počítá jako gesto

Šest schopností, každá zvlášť přepínatelná. „Výchozí“ je to, co dostane tabulka,
která `gestures()` nikdy nezavolá:

| Schopnost | Výchozí | Co pokrývá |
|-----------|---------|------------|
| `keyboard` | **vyp** | Navigaci v mřížce: putovní `tabindex`, šipky, `Home`/`End`, `PageUp`/`PageDown`, `Enter` / `Shift`+`Enter` pro primární a sekundární record action, `Space` pro přepnutí výběru a každou vlastní `keyboardShortcut()` / `onKey()` proti aktivnímu řádku. Zároveň je to to, co z tabulky dělá ARIA `grid`. |
| `rangeSelection` | **vyp** | `Shift`+klik, `mod`+klik a `mod`+`Shift`+klik na řádek, plus `Shift`+šipka, `Shift`+`Home` a `Shift`+`End` z klávesnice. |
| `dragSelect` | **vyp** | Označování tažením: stisknout v checkboxovém sloupci a táhnout přes blok řádků. |
| `contextMenu` | zap | Kontextové menu řádku pod pravým tlačítkem, plněné libovolnou `onContextMenu()` record action. |
| `shortcutHelp` | zap¹ | Nápovědu zkratek pod `?`. |
| `fillHandle` | zap² | Fill handle nad editovatelnými buňkami ve stylu Excelu. |

`mod` je `Ctrl` na Windows a `⌘` na macOS.

¹ Povolená, ale čte klávesovou vrstvu — s výchozím nastavením se tedy neotevře.
² Povolený, ale tabulka si o něj pořád musí říct přes `->fillHandle()`.

S výchozím nastavením tedy tabulka nabízí jen gesta, která sama deklarovala:
kontextové menu, pokud je na něj navázaná akce, a fill handle, pokud si o něj
řekla.

## Kombinování

Předejte closure. Dostane gesta téhle tabulky a nastaví je na místě — návratová
hodnota se ignoruje, takže funguje jak fluent řetězec, tak víceřádkové tělo.

```php
->gestures(fn (TableGestures $g) => $g
    ->keyboard()          // šipky, Enter, zkratky …
    ->dragSelect(false))  // … ale pořád žádné označování tažením
```

Každý setter bere `bool`, takže `->contextMenu(false)` se čte stejně dobře jako
`->contextMenu()`.

Můžete taky předat hotovou sadu, což se hodí, když má víc tabulek sdílet jeden
domácí styl:

```php
use NyonCode\WireTable\Support\TableGestures;

$readOnly = TableGestures::none()->contextMenu();

// …a pak v každé tabulce:
->gestures($readOnly)
```

`TableGestures::defaults()`, `TableGestures::all()` a `TableGestures::none()` jsou
tři výchozí body: dodávaný default, všechno, nic.

## Povolení není zapnutí

Každá schopnost je **povolení**, nikdy spouštěč. Zapnout ji neznamená vyrobit to,
co řídí:

- `dragSelect` a `rangeSelection` pořád potřebují `->selectable()` (nebo
  `->bulkActions()`, které ho implikují) — rozsah musí mít v čem růst.
- `fillHandle` pořád potřebuje `->fillHandle()` na tabulce a editovatelné sloupce.
- `shortcutHelp` pořád potřebuje klávesovou vrstvu, protože právě ta na klávesu
  poslouchá.

Takže `->gestures(fn ($g) => $g->dragSelect())` na tabulce bez `selectable()`
nezmění nic. Je to záměr: vrstva gest rozhoduje, co tabulka *smí*, a zbytek API
tabulky rozhoduje, co *má*.

## `keyboard()` má tři stavy

Ostatních pět schopností jsou prosté booleany. `keyboard` je třístavová, protože
„zapnuto“ tu musí znamenat dvě různé věci:

| Hodnota | Význam |
|---------|--------|
| `false` (výchozí) | Vypnuto |
| `null` | Rozhoduje tabulka — zapnuto pro tabulku s record actions nebo pro selectable. Tohle nastaví `gestures()` |
| `true` | Zapnout natvrdo, i pro tabulku, která nemá ani jedno |

`gestures()` nechává klávesnici na `null` místo aby ji zapínalo natvrdo: tabulka
bez record actions a bez výběru nemá pro šipky co dělat a putovní tabindex nad
netečnými řádky je horší než žádný:

```php
Table::make()->gestures()                                          // není grid
Table::make()->gestures()->selectable()                            // je grid
Table::make()->gestures(fn (TableGestures $g) => $g->keyboard(true))   // grid tak jako tak
```

## Co vrstva neřídí

**Výslovně deklarovaná record action funguje dál.** Vazba jako

```php
->recordAction(RecordAction::make(Action::make('view'))->onClick())
```

je vědomé rozhodnutí o téhle tabulce, ne implicitní afordance, kterou si tabulka
zapnula sama — takže `gestures(false)` přežije. Vrstva gest řídí jen to, co by si
tabulka jinak zapnula sama od sebe.

Jedinou výjimkou je `->onKey()`, které potřebuje klávesovou vrstvu, aby měla čím
poslouchat. S vypnutou `keyboard` nemá vazba `onKey()` odkud vystřelit.

Samotný výběr zůstává taky nedotčený. I s vypnutými gesty fungují checkboxy, oba
ovladače „vybrat vše“ i bulk bar přesně jako dřív — přijdete o zkratky k nim, ne
o funkci. Buňka výběru pak na modifikovaný klik reaguje přepnutím, protože
s vypnutými rozsahy by na něj nereagoval nikdo jiný.

## Označení aktivního řádku

Řádky nesou marker aktivního řádku tehdy, když nějaké gesto potřebuje odkud růst
— tedy když tabulka používá grid semantiku, rozsahový výběr nebo označování
tažením.

Tabulka, které zbyla jen deklarovaná klik akce, neoznačuje nic. Klik tam otevře
záznam a jde se dál; zvýrazněný řádek, který po něm zůstane, by byl aplikační
afordance na stránce, která o žádnou nežádala.

Níže byly řádky zaškrtnuty přes Shift+↓ a pravé tlačítko otevřelo menu aktivního řádku — značku nese ten orámovaný:

```php
return $table
    ->gestures()                                                  // [tl! focus]
    ->model(GestureRow::class)
    ->columns([
        TextColumn::make('name')->label('Name')->searchable()->sortable(),
        BadgeColumn::make('status')
            ->label('Status')
            ->colors([
                'new' => 'info',
                'active' => 'success',
                'paused' => 'warning',
                'archived' => 'gray',
            ]),
        TextColumn::make('amount')->label('Amount')->sortable(),
    ])
    ->searchable()
    ->selectable()
    ->bulkActions([
        BulkAction::make('activate')->label('Activate')->icon('check')->color('success'),
        BulkAction::make('archive')->label('Archive')->icon('outline:archive-box')->color('warning'),
        BulkAction::make('export')->label('Export selected')->icon('outline:arrow-down-tray')->color('gray'),
        DeleteBulkAction::make()->action(fn ($records) => $records->each->delete()),
    ])
    ->defaultSort('name')
    ->paginated(false)
    ->recordActions([
        RecordAction::make(
            Action::make('open')->label('Open')->icon('outline:eye')
                ->url(fn (GestureRow $record) => route('rows.show', $record))
        )->onDoubleClick(),                                           // [tl! focus]
        RecordAction::make(
            Action::make('archive-one')->label('Archive')->icon('outline:archive-box')->color('danger')
                ->requiresConfirmation()
                ->action(fn (GestureRow $record) => $record->update(['status' => 'archived']))
        )->onKey('Delete'),                                           // [tl! focus]
        RecordAction::make(
            Action::make('duplicate')->label('Duplicate')->icon('outline:document-duplicate')
                ->action(fn (GestureRow $record) => $record->replicate()->save())
        )->onContextMenu(),                                           // [tl! focus]
    ]);
```

<!-- preview: landing-gestures -->

## Výchozí nastavení pro celý projekt

Nastavte jednou pro všechny tabulky:

```php
// config/wire-table.php
'defaults' => [
    'gestures' => true,
],
```

`null` (nebo chybějící klíč) ponechá dodávaný default popsaný výše, `true` povolí
všechno všem tabulkám — back office si vrstvu zapne jednou tady místo u každé
tabulky — `false` nepovolí nic a mapa kombinuje:

```php
'gestures' => ['keyboard' => true, 'drag_select' => false],
```

Klíče schopností se párují volně — `drag_select`, `drag-select`, `dragSelect`
i `dragselect` jsou tentýž klíč. **Neznámý** klíč vyhodí
`TableConfigurationException`, místo aby tiše nedělal nic: překlep v povolení je
přesně ten druh chyby, která se projeví až za půl roku jako „proč tohle
nefunguje“.

Per-table `->gestures(...)` vždy přebije výchozí hodnotu z configu.

## Vypnuto je i na serveru

Vypnutí schopnosti není věc toho, že klient ignoruje eventy. Jde s tím i markup
a endpointy:

- Delegované Alpine controllery se nevykreslí. Tabulka, které zbylo jen vypnutí
  gest, nemontuje controller vůbec a jejich bundly nepřikládá. (S `@wireStackScripts`
  v layoutu jsou bundly v dokumentu tak jako tak — ale nic je nemontuje, takže
  stojí jeden cachovaný request a žádné chování.)
- Tabulka přestane být ARIA `grid`: žádné `role="grid"`, `role="row"`, žádný
  putovní `tabindex`.
- Řádky nejsou fokusovatelné, takže klik nikomu nesebere fokus.
- Fill endpoint odmítá. Vypnutý `fillHandle` zavře `fillTableCells` na serveru,
  ne jen úchyt v UI.
- Legenda zkratek zahodí řádky, které už neplatí — s vypnutými rozsahy se
  `Shift`+šipka v nápovědě `?` neobjeví, protože nefunguje.

To poslední je obecné pravidlo: legenda se generuje z toho, co tabulka opravdu
dělá, takže se nemůže rozejít se skutečností.

## Na telefonu jsou z gest tlačítka

Tabulka řízená gesty je desktopová myšlenka. Na telefonu není dvojklik, není
pravý klik a není hover, kterým by se jeden nebo druhý dal objevit — takže
record action, která je na desktopu jen chováním, by na skládané mobilní kartě
byla **nedosažitelná**.

Vykreslí se tam proto jako obyčejné tlačítko, a jen tam:

```php
->recordAction(RecordAction::make(Action::make('open'))->onDoubleClick())
```

| Povrch | Co uživatel dostane |
|--------|---------------------|
| Desktop | Gesto dvojkliku. Žádný sloupec, žádné tlačítko. |
| Mobilní karta | Tlačítko `Open`. |

Fallback si dává pozor, aby nic nezdvojil:

- Akce už přítomné v `->actions()` si drží pořadí a record actions se přidají za ně.
- `recordAction('edit')`, které jen *odkazuje* na akci deklarovanou v
  `->actions()`, ukáže jedno tlačítko — ne totéž dvakrát.
- Akce povýšená do sloupce přes `->alsoInRowActions()` už tlačítkem je, takže se
  nechá být.
- Fallbacková tlačítka se počítají do `->collapseActionsOnMobile()`, takže karta
  tiše nepřeroste práh, který jste nastavili.

Když má karta zůstat čistá, vypněte to:

```php
->recordActionButtonsOnMobile(false)
```

## Na tabletu zůstanou gesta, prstem

Tablet je dost široký na desktopovou tabulku, takže nedostane skládanou kartu
ani její tlačítka — řádek si drží svá gesta. Prst zachová, co které znamená:

| Myš | Prst |
|-----|------|
| Klik | Klepnutí |
| Dvojklik | Dvojité klepnutí — počítá ho tabulka, takže ho Safari nepoužije na zoom |
| Pravé tlačítko | Dlouhé podržení (půl sekundy, bez pohybu) |

Menu, které prst otevře, je kontextové menu řádku **plus** každá record action,
která je jen chováním a v menu ještě není — vazby na dvojklik a klávesy, na které
prst jinak nedosáhne. A protože dlouhé podržení nikdo neuhodne, tabulka se
sloupcem akcí v něm na dotykové obrazovce ukáže i `⋯`, které otevře totéž menu:

```php
->actions([EditAction::make()])
->recordAction(RecordAction::make(Action::make('open'))->onDoubleClick())   // [tl! focus]
->recordAction(RecordAction::make(Action::make('archive'))->onKey('Delete'))  // [tl! focus]
```

| Ukazatel | Co uživatel dostane |
|----------|---------------------|
| Myš | Dvojklik otevře, `Delete` archivuje. Žádné `⋯`. |
| Prst | Dvojité klepnutí otevře; dlouhé podržení nebo `⋯` nabídne `Open` a `Archive`. |

`⋯` se ukáže všude, kde řádek vůbec nějaké menu má — tabulka, jejíž gesta už
v kontextovém menu jsou, nepřidá žádnou položku a tlačítko přesto potřebuje,
protože pravé tlačítko má jen myš.

Nic se nedeklaruje: je to fallback z telefonu, jen dosažený jinak, takže platí
stejná pravidla — akce už v `->actions()` nebo povýšená přes
`->alsoInRowActions()` se neuvede dvakrát, `->recordActionButtonsOnMobile(false)`
to vypne, a stejně tak `contextMenu(false)`, protože dlouhé podržení zastupuje
pravé tlačítko. `⋯` se ukáže jen tam, kde platí `(pointer: coarse)`; myš ho ani
přidané položky nikdy neuvidí.

## Menu řádků na dlouhých stránkách

Kontextové menu každého řádku je samostatný panel. Ve výchozím stavu ho každý
řádek kreslí jako `x-teleport` šablonu a Alpine je všechny naklonuje do
`<body>` a spustí hned při startu stránky — dřív, než kdokoli na cokoli klikl
pravým tlačítkem. Na stránce s 25 řádky to není znát. Na stránce s 500 řádky je
to 500 živých panelů a jejich posluchačů postavených při startu, které každé
řazení nebo změna stránky zboří a postaví znovu.

`lazyRowMenus()` tu práci odloží na chvíli, kdy se menu opravdu použije:

```php
->lazyRowMenus()
```

Řádek pak nese úplně stejný markup panelu v inertní
`<template data-record-menu-template>`. Při startu stránky ho nic nečte. Když se
menu řádku poprvé otevře — pravým klikem, dlouhým podržením, přes `⋯` nebo
`Shift`+`F10` — controller record akcí naklonuje panel do `<body>` stejnými
kroky, jaké dělá `x-teleport`, takže položky, jejich volání, potvrzení,
klávesnice i dotykové položky jsou přesně takové jako bez něj. Připojený panel
pak zůstane, dokud jeho řádek neodejde ze stránky, stejně jako teleportovaný.
Překreslení otevřené menu aktualizuje na místě.

Co za to dáte a proč to není výchozí:

- **Menu, které se ještě neotevřelo, není v DOM.** Prohlížečový test, skript
  nebo rozšíření, které hledá `[data-record-menu]` dřív, než menu otevře,
  nenajde nic. Nejdřív menu otevřete, nebo hledejte šablonu řádku.
- **První otevření menu každého řádku udělá víc práce.** Panel musí nejdřív
  naklonovat a spustit, a teprve pak ukázat — cenu, kterou výchozí stav platí
  za každý řádek předem. Každé další otevření menu téhož řádku stojí tolik co
  vždy.

Na oplátku stránka startuje rychleji: na stránce se 40 sloupci a 500 řádky
klesne start Alpine zhruba o pětinu (z 2,2 s na 1,7 s v desktopovém Chrome),
o 500 panelů, 1 000 posluchačů a 3,5 MB haldy méně, a překreslení po řazení
udělá o čtvrtinu méně změn v DOM. Sáhněte po tom na
dlouhých stránkách s menu řádků; kde jsou stránky krátké, nechte to vypnuté.

```php
use App\Models\Invoice;
use Livewire\Component;
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Table;

class ListInvoices extends Component
{
    use WithTable;

    public function table(Table $table): Table
    {
        return $table
            ->model(Invoice::class)
            ->perPage(500)
            ->gestures()
            ->lazyRowMenus() // [tl! focus]
            ->recordAction(Action::make('edit')->label('Upravit')->onContextMenu())
            ->recordAction(Action::make('duplicate')->label('Duplikovat')->onContextMenu());
    }
}
```

Přepínač patří tabulce, není to povolení gesta: `contextMenu(false)` menu
pořád odstraní úplně a `lazyRowMenus()` rozhoduje jen o tom, kdy se menu, které
existuje, vloží do stránky.

## Přehled API

Všechno, co vrstva nabízí, na jednom místě.

### Na tabulce

| Volání | Co dělá |
|--------|---------|
| `->gestures()` | Povolí všechny schopnosti. Klávesnice zůstane na „rozhodne tabulka“ |
| `->gestures(false)` | Nepovolí vůbec nic |
| `->gestures(fn (TableGestures $g) => …)` | Nastaví schopnosti téhle tabulky na místě |
| `->gestures(TableGestures $set)` | Převezme hotovou sadu |
| `->recordActionButtonsOnMobile(bool)` | Jestli se behavior-only record actions renderují na kartě jako tlačítka (výchozí `true`) |
| `->lazyRowMenus(bool $condition = true)` | Menu každého řádku se vloží do stránky až při prvním otevření, ne při startu (výchozí vypnuto) |

Čtecí metody, hodí se ve vlastní view nebo v testu:

| Volání | Odpovídá na |
|--------|-------------|
| `getGestures(): TableGestures` | Syrová povolení, ještě bez předpokladů |
| `usesGridSemantics(): bool` | Je tohle ARIA grid? Jediný vlastník toho rozhodnutí |
| `keyboardNavEnabled(): bool` | Alias předchozího, čte ho view |
| `usesRangeSelection(): bool` | Fungují `Shift`/`mod` kliky a `Shift`+šipky jako rozsah? |
| `usesDragSelect(): bool` | Označuje tažení po checkboxovém sloupci? |
| `usesShortcutHelp(): bool` | Otevře `?` legendu? |
| `usesActiveRowMarker(): bool` | Nesou řádky marker aktivního řádku? |
| `mountsRecordActionController(): bool` | Vykresluje se vůbec delegovaný Alpine controller? |
| `getGestureConfig(): array` | `['sweep' => bool, 'ranges' => bool]` — co konzumuje klientský controller |
| `getTableRole(): ?string` | `'grid'`, nebo `null` |
| `hasRowContextMenu(): bool` | Je tu kontextové menu (včetně povolení)? |
| `usesLazyRowMenus(): bool` | Připojuje se menu řádku až při prvním otevření? |
| `isFillHandleEnabled(): bool` | Nabízí se fill handle (včetně povolení)? |

### Na `TableGestures`

```php
use NyonCode\WireTable\Support\TableGestures;
```

| Volání | Význam |
|--------|--------|
| `TableGestures::defaults()` | Dodávaný default: klávesnice a tažení vypnuté, zbytek povolený |
| `TableGestures::all()` | Všechno povolené; klávesnice zůstává na `null` |
| `TableGestures::none()` | Nepovolené nic |
| `TableGestures::fromConfig($value)` | Sestavení z config hodnoty (`null` / `bool` / mapa) |
| `->keyboard(?bool)`, `->rangeSelection(bool)`, `->dragSelect(bool)`, `->contextMenu(bool)`, `->shortcutHelp(bool)`, `->fillHandle(bool)` | Settery; každý vrací `$this` |
| `->allowsKeyboard(): ?bool` a `->allows*(): bool` | Povolení *před* předpoklady konkrétní tabulky |
| `->toArray(): array` | Všech šest jako data |

Povolení a výsledek jsou dvě různé otázky: `allowsDragSelect()` říká, že tabulka
označovat tažením smí, `usesDragSelect()` říká, že to opravdu dělá (k tomu
potřebuje ještě `selectable()`).

## Recepty

**Veřejný výpis.** Nedělejte nic:

```php
$table->model(Post::class)->columns([...]);
```

**Back-office grid.** Jedno volání, nebo `'gestures' => true` v configu pro celý
projekt:

```php
$table->gestures()->selectable()->bulkActions([DeleteBulkAction::make()->action(fn ($records) => $records->each->delete())]);
```

**Klik na řádek ho otevře, jinak tichá tabulka.** Deklarovaná record action stojí
mimo vrstvu, takže tady `gestures()` netřeba:

```php
$table->recordAction(RecordAction::make(Action::make('view'))->onClick());
```

**Klávesnici ano, tažení ne.** Pro dlouhé seznamy, kde by nechtěné tažení vybralo
sto řádků:

```php
$table->gestures(fn (TableGestures $g) => $g->keyboard())->selectable();
```

**Domácí styl napříč tabulkami.** Sadu postavte jednou a předávejte ji:

```php
// app/Tables/Gestures.php
public static function backOffice(): TableGestures
{
    return TableGestures::all()->dragSelect(false);
}

// v každé tabulce
$table->gestures(Gestures::backOffice());
```

**Tabulka ve stránce s vlastní obsluhou klávesnice.** Nechte si myší půlku:

```php
$table->gestures(fn (TableGestures $g) => $g->rangeSelection()->dragSelect())->selectable();
```

**Rozsahy ano, tažení ne.** `Shift`+klik pro blok, bez tažení, které vybere
omylem:

```php
$table->gestures(fn (TableGestures $g) => $g->rangeSelection())->selectable();
```

## Když něco nefunguje

| Projev | Proč | Náprava |
|--------|------|---------|
| Šipky nic nedělají, řádky nejdou zaostřit | Klávesová vrstva je opt-in | `->gestures()` |
| `->gestures()` je tam a grid pořád ne | Šipky nemají co ovládat — žádné record actions, žádný výběr | Přidat `->selectable()`, nebo vynutit `->gestures(fn ($g) => $g->keyboard(true))` |
| `?` nic neotevře | Čte klávesovou vrstvu a prázdná legenda nevykreslí modal vůbec | Zapnout klávesnici; zkontrolovat `shortcutLegend()->isEmpty()` |
| Tažení po checkboxovém sloupci nic nevybere | `dragSelect` je defaultně vypnutý | `->gestures()`, nebo `->gestures(fn ($g) => $g->dragSelect())` |
| `Shift`+klik přepne jeden řádek místo rozsahu | `rangeSelection` je defaultně vypnutý | `->gestures()`, nebo `->gestures(fn ($g) => $g->rangeSelection())` |
| Pravý klik ukáže menu prohlížeče | Není na něj navázaná akce, nebo je `contextMenu` vypnuté | Navázat přes `->onContextMenu()`; zkontrolovat `hasRowContextMenu()` |
| Fill handle se neobjeví | Potřebuje `->fillHandle()` **a** povolení **a** editovatelný fillable sloupec | Zkontrolovat `isFillHandleEnabled()` a `Column::fillable()` |
| Vazba `->onKey()` nikdy nevystřelí | Klávesy čte klávesová vrstva | `->gestures()` |
| Record action je na telefonu nedosažitelná | Fallback byl vypnutý | `->recordActionButtonsOnMobile()` |
| Test nenajde `[data-record-menu]` před pravým klikem | Je zapnuté `lazyRowMenus()`: neotevřené menu je šablona, ne panel | Nejdřív menu otevřít, nebo zkontrolovat `usesLazyRowMenus()` |

## Jak vybrat

| Tabulka | Doporučení |
|---------|------------|
| Veřejný výpis, marketingová stránka | Nic dělat nemusíte — to je výchozí stav |
| Back-office výpis, operátoři na klávesnici | `->gestures()`, nebo `'gestures' => true` v configu |
| Veřejná stránka, kde nesmí ani pravý klik | `->gestures(false)` |
| Read-only report, pravý klik se pořád hodí | `TableGestures::none()->contextMenu()` |
| Dlouhý seznam, klávesnice se hodí, tažení je riskantní | `->gestures(fn ($g) => $g->keyboard())` |
| Vložená do stránky s vlastní obsluhou klávesnice | `->gestures(fn ($g) => $g->rangeSelection()->dragSelect())` |
| Výběr je důležitý, náhodné tažení ne | `->gestures(fn ($g) => $g->rangeSelection())` |
| Stovky řádků na stránku, každý s kontextovým menu | přidat `->lazyRowMenus()` |

## Viz také

- [Výběr řádků](selection.md) — co dělá které výběrové gesto
- [Record actions](record-actions.md) — navázání akce na gesto řádku
- [Pokročilé](advanced.md) — fill handle
