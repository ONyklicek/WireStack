---
order: 50
summary: Aktuální dotaz jako CSV, Excel nebo PDF — hledání, filtry, řazení i viditelné sloupce přesně tak, jak jsou vidět.
---

# Exporty tabulky

Wire Table umí exportovat aktuální dotaz tabulky jako CSV, Excel nebo PDF. Exporty používají aktuální hledání, filtry, řazení a viditelné sloupce.

## Základní tlačítka exportu

Přidejte tlačítka nebo položky menu, které volají `exportTable()` z Livewire komponenty používající `WithTable`.
Tabulka na ně odpoví, jen když export nabízí: deklaruje `ExportAction` (níže),
nebo pro vlastní tlačítka řekne `->exportable()` —
[Kdo smí exportovat](#kdo-smi-exportovat).

```blade
<button type="button" wire:click="exportTable('csv')">
    Export CSV
</button>

<button type="button" wire:click="exportTable('xlsx')">
    Export Excel
</button>

<button type="button" wire:click="exportTable('pdf')">
    Export PDF
</button>
```

Podporované hodnoty formátu:

| Hodnota | Typ souboru |
|-------|-----------|
| `csv` | CSV |
| `xlsx` | Excel |
| `pdf` | PDF |

## Konfigurace výchozích hodnot exportu

Použijte `ExportAction` v `headerActions()`, když chcete definovat konfiguraci exportu v definici tabulky.

```php
use NyonCode\WireTable\Export\ExportAction;
use NyonCode\WireTable\Export\ExportFormat;
use NyonCode\WireTable\Export\TableExport;

public function table(Table $table): Table
{
    return $table
        ->model(User::class)
        ->columns([
            TextColumn::make('name')->label('Name')->searchable()->sortable(),
            TextColumn::make('email')->label('Email')->searchable(),
            TextColumn::make('role')->label('Role'),
        ])
        ->headerActions([
            ExportAction::makeExport()
                ->formats([ExportFormat::Csv, ExportFormat::Excel])
                ->exportConfig(
                    TableExport::make()
                        ->fileName('users')
                        ->delimiter(';')
                        ->withHeadings()
                ),
        ]);
}
```

Akce je zároveň tlačítkem. Kliknutí otevře modal, který se zeptá na jeden z
jejích `formats()` (první je předvybraný), a stáhne soubor přes `exportTable()`
— tlačítko v liště a ručně zapojené `wire:click="exportTable('csv')"` tak
vyrobí stejný soubor a podléhají stejným kontrolám. S
`requiresConfirmation(false)` kliknutí modal přeskočí a rovnou stáhne první
formát, což export s jediným formátem obvykle chce:

```php
ExportAction::makeExport()
    ->formats([ExportFormat::Csv])
    ->requiresConfirmation(false), // jeden formát, není na co se ptát
```

<!-- preview: table-export-defaults -->

První `ExportAction` na tabulce poskytuje výchozí nastavení exportu pro každou
cestu ke stažení, včetně vašich vlastních tlačítek. Patří do `headerActions()`
tabulky: kliknutá na komponentě bez tabulky — třeba v hlavičce stránky — vyhodí
`ExportException`, místo aby nic neudělala.

### Kdo smí exportovat

`exportTable()` je metoda, kterou volá prohlížeč, takže kontroluje argument
prohlížeče, ne tlačítko, které jste vykreslili. Když tabulka deklaruje
`ExportAction`, je branou ona: formát musí být jedním z jejích `formats()` a akce
musí být pro aktuálního uživatele viditelná, autorizovaná a ne zakázaná. Formát,
který akce nenabízí, odpoví **403**; hodnota, která žádným formátem není
(`exportTable('json')`), odpoví **400**.

**Tabulka bez `ExportAction` export odmítne (403)**, pokud neřekne jinak přes
`Table::exportable()`. Dřív odpověděla na `$wire.exportTable('csv')` z konzole
prohlížeče každá tabulka, ať export ukazovala, nebo ne. Tabulka s vlastními
tlačítky se přihlásí, povolené jsou pak všechny formáty — podmínku proto dejte
sem, ne na tlačítko v Blade, které prohlížeč může obejít:

```php
$table->exportable(fn () => auth()->user()->can('export', Order::class));
```

Export spuštěný z vlastní akce prochází stejnou branou; místo toho deklarujte
`ExportAction` s oprávněním (`ExportAction::makeExport()->permission('orders.export')`).

### Co se vrátí a kolik

Přímé volání nic nevykreslí: odpovědí je soubor, nikdy znovu tabulka.

**Soubor se streamuje z vlastní routy.** Livewire metoda umí prohlížeči předat
soubor jen uvnitř své JSON odpovědi, zakódovaný v base64 — 35–52 MB za jeden
export velké tabulky, dekódovaných na hlavním vlákně. Když je skupina rout
`exports` umístěná, `exportTable()` odpoví přesměrováním na jednorázový odkaz
(náhodný token, platný pět minut, pro uživatele, který o export požádal) a soubor
se odtud streamuje, zapisovaný tak, jak se čte; tabulka se postaví znovu ze své
třídy, stavu, ve kterém byl export vyžádán, a vlastností z `mount()`, a znovu se
zeptá, zda tento uživatel smí exportovat. Skupina se umístí sama, dokud je
zapnuté `wire-table.export.route.automatic` (prefix `wire-exports`, middleware
`web`); umístěte ji sami přes `Route::wire('exports')`, nebo ji vypněte a soubor
pojede v odpovědi jako dřív.

**Jedno stažení zapíše nejvýš `wire-table.export.max_rows` řádků** (10 000;
`null` limit zruší). Větší export se zařadí do fronty — soubor skončí na disku a
notifikace řekne kde, viz [Export na frontě](#export-na-fronte) — a uživatel se
to dozví; z hostitele, kterého worker nedokáže postavit znovu (jeho `mount()`
bere parametry), se odmítne s počtem a limitem. 100 000 řádků trvalo v požadavku
60 s a za časovým limitem PHP se soubor po odpovědi `200` usekl uprostřed řádku.

## Exportované sloupce

Ve výchozím stavu exporty zahrnují sloupce tabulky viditelné aktuálnímu uživateli. Sloupce skryté uživatelem se přeskočí.

Pro export vlastní sady sloupců:

```php
TableExport::make()
    ->columns([
        TextColumn::make('name')->label('Name'),
        TextColumn::make('email')->label('Email'),
    ]);
```

Popisky sloupců se použijí jako hlavičky, když jsou hlavičky zapnuté.

Sloupec, který se na některých řádcích skrývá (`->visibleForRecord()`), exportuje
tyto buňky **prázdné** v CSV, Excelu i PDF, stejně jako je tabulka nechává prázdné
na obrazovce. Hodnota se pro záznam, který sloupec odmítá, vůbec nečte, takže
redakce po záznamech platí i v souboru.

## Exportovaný dotaz

`exportTable()` vychází z aktuálního filtrovaného a seřazeného dotazu tabulky, bez stránkování.

Řádky se čtou po dávkách a seřazený dotaz se čte ve dvou krocích: nejdřív jeho
klíče v pořadí tabulky, potom tyto klíče dávku po dávce. Stránkování dotazu
seřazeného podle jména přes `chunkById()` řádky bez chyby přeskakuje a opakuje,
takže soubor teď drží řazení, které uživatel viděl, a každý řádek v něm je jednou.
Neseřazený dotaz se dál čte podle klíče. Stejně čte i `Table::chunk()` a hromadná
akce nad výběrem všech odpovídajících.

Pro přidání omezení jen pro export:

```php
TableExport::make()
    ->fileName('active-users')
    ->modifyQueryUsing(fn ($query) => $query->where('active', true));
```

Pro export úplně samostatného dotazu použijte `TableExport` přímo:

```php
return TableExport::make()
    ->fileName('inactive-users')
    ->query(User::query()->where('active', false))
    ->columns([
        TextColumn::make('name'),
        TextColumn::make('email'),
    ])
    ->download();
```

## Exportované souhrny

Sloupce se [souhrny v rozsahu `query`](summaries.md) připojí své součty za datové
řádky — stejné celkové součty, jaké patička zobrazuje pro celou filtrovanou
sadu, v každém formátu (CSV, Excel, PDF). Buňky se vykreslí jako `Label: hodnota`
ve sloupci, kam patří; sloupec s několika souhrny vyprodukuje několik řádků:

```text
Number,Total
ORD-1,100
ORD-2,250
,"Grand total: 350 Kč"
,"Average: 175 Kč"
```

Součty přicházejí z jednoho agregačního dotazu pro všechny sloupce se souhrny —
z dávky, kterou používá patička — ne z jednoho dotazu na každý souhrn každého
sloupce.

Souhrny v rozsahu `page`/`selection` popisují přechodný stav UI a nikdy se
neexportují. Pro export holých dat bez součtů:

```php
TableExport::make()
    ->withSummaries(false);
```

Rollup sloupce (`->sums()`, `->counts()`, …) exportují své hodnoty za každý řádek
i celkové součty. Při exportu **vlastního dotazu** s rollup sloupci musí dotaz
obsahovat odpovídající `withSum`/`withCount` — stejný požadavek jako u samotné
tabulky. Celkové součty podřádků a [mezisoučty skupin](grouping.md) jsou jen
v patičce a do exportů se nezahrnují.

## Volby CSV

```php
TableExport::make()
    ->fileName('users')
    ->delimiter(';')
    ->enclosure('"')
    ->withHeadings();
```

Pro odstranění řádku hlaviček:

```php
TableExport::make()
    ->withHeadings(false);
```

## Excel export

Excel export používá formát `xlsx`.

```blade
<button type="button" wire:click="exportTable('xlsx')">
    Export Excel
</button>
```

Nainstalujte OpenSpout, když vaše aplikace potřebuje skutečné XLSX soubory:

```bash
composer require openspout/openspout
```

Pokud OpenSpout není nainstalován, Wire spadne zpět na CSV výstup.

## PDF export

PDF export používá formát `pdf`.

```php
TableExport::make()
    ->fileName('users')
    ->orientation('landscape')
    ->paperSize('A4')
    ->pdfView('exports.users');
```

Nainstalujte Laravel DomPDF, když vaše aplikace potřebuje PDF soubory:

```bash
composer require barryvdh/laravel-dompdf
```

Pokud DomPDF není nainstalován, Wire spadne zpět na CSV výstup.

**PDF má limit velikosti, CSV a tabulky ne.** Layout PDF potřebuje všechny řádky
najednou, takže na rozdíl od zapisovačů CSV a tabulek nemůže streamovat. Řádky se
čtou po dávkách po 500 a drží se jako text, ne jako modely. Nad
`wire-table.export.pdf_max_rows` (výchozí 5000, `WIRE_TABLE_PDF_MAX_ROWS`) export
vyhodí `ExportException::tooManyRowsForPdf()` a nastavení pojmenuje, místo aby
v půlce vyčerpal paměť. Máte-li paměť, limit zvyšte, nebo pro velké sady nabídněte
CSV.

## Data PDF pohledu

Při použití vlastního PDF pohledu ho navrhněte jako běžnou Blade export šablonu. Exportér předá pohledu `headings`, `rows`, `columns` a `summaryRows` (předformátované řádky součtů, prázdné když jsou souhrny vypnuté).

```blade
{{-- resources/views/exports/users.blade.php --}}
<table>
    @if (! empty($headings))
        <thead>
            <tr>
                @foreach ($headings as $heading)
                    <th>{{ $heading }}</th>
                @endforeach
            </tr>
        </thead>
    @endif

    <tbody>
        @foreach ($rows as $row)
            <tr>
                @foreach ($row as $value)
                    <td>{{ $value }}</td>
                @endforeach
            </tr>
        @endforeach
    </tbody>

    @if (! empty($summaryRows))
        <tfoot>
            @foreach ($summaryRows as $summaryRow)
                <tr>
                    @foreach ($summaryRow as $value)
                        <td>{{ $value }}</td>
                    @endforeach
                </tr>
            @endforeach
        </tfoot>
    @endif
</table>
```

## Export na frontě

Download je response a job žádnou nevrací. Export na frontě je proto jiné
**doručení**, ne totéž přesunuté jinam: zapíše soubor na disk a uživateli řekne,
kde je.

```php
public function exportInBackground(): void
{
    $this->queueTableExport('csv', 's3', 'exports/orders'); // [tl! focus]
}
```

Uživatel dostane „export se připravuje“ hned a druhou notifikaci se jménem
souboru, až worker doběhne — přesně proto existuje
[databázový driver notifikací](../core/notifications/index.md): než velký export
skončí, není už kam blikat, žádný request nezbyl.

**Stav cestuje s jobem.** Bez toho by worker namountoval čerstvou komponentu a
vyexportoval celou tabulku, takže kdo si ji vyfiltroval na dvacet řádků, dostane
všech deset tisíc — v souboru natolik věrohodném, že to nikdo nezkontroluje.

```php
$this->queueTableExport(
    format: 'xlsx',
    disk: 's3',              // null použije filesystems.default
    directory: 'exports',    // [tl! focus]
);
```

Job veze **třídu komponenty a formát**, nikdy dotaz: dotaz jsou closury a
builder a ani jedno serializaci nepřežije. Hostitel se postaví znovu a je
požádán o svůj filtrovaný dotaz, takže soubor odpovídá datům v okamžiku běhu
jobu, ne v okamžiku kliknutí.

**Job běží jako uživatel, který o něj požádal.** Na workeru není nikdo
přihlášený, takže dotaz omezený přes `auth()` — tým uživatele, globální scope,
policy v `authorize()` — by odpovídal za nikoho a export spuštěný jako nikdo čte
to, co vrátí dotaz anonymního návštěvníka. Job veze klíč a guard uživatele,
přihlásí ho na dobu běhu bez session a odhlásí ho, ať skončí jakkoli, takže další
job na workeru už neběží jako on. Když účet mezitím zmizel, export se odmítne
výjimkou `ExportException`, místo aby běžel jako nikdo.

Než worker zapíše první řádek, znovu se zeptá, zda uživatel smí exportovat v tomto
formátu, a pokud ne, odmítne to s oznámením. Job se zkouší jednou, s limitem
`wire-core.actions.queue.timeout`, ve frontě je šifrovaný (stav, který veze,
obsahuje, co uživatel hledal) a `failed()` uživateli řekne, že selhal. Jeho
oznámení se uloží pro zvonek, když by je nastavený driver předal stránce, kterou
nikdo nevykresluje.

`queueTableExport()` se kontroluje v requestu, kde se to uživatel ještě dozví:

- Formát se drží `ExportAction` stejně jako u `exportTable()`
  ([Kdo smí exportovat](#kdo-smi-exportovat)); odmítnutý nezařadí nic.
- **Hostitele, jehož `mount()` bere parametry, nelze zařadit do fronty.** Worker
  třídu sestaví bez ničeho, takže stránka omezená tím, co dostala — tým,
  rodičovský záznam, vlastník relation manageru — by se vyexportovala nad jiným
  rozsahem, nebo nad žádným. Při zařazení vyhodí `ExportException`. Tam použijte
  `exportTable()`, nebo řaďte z hostitele, který k mountu nic nepotřebuje. Rozsah
  nastavený jinak (vlastnost plněná z URL, hodnota ze session čtená v `table()`)
  tahle kontrola nevidí; takový hostitel do fronty řadit nesmí také.

**Každý běh zapisuje do vlastní složky** pod `directory`, pojmenované ULID. Dva
exporty jedné tabulky sdílejí jméno souboru a druhý už nepřepíše soubor, na který
ukazuje notifikace toho prvního.

Každý exportér zapisuje jednou metodou, `writeTo(string $path, ...)`, kde
`php://output` je cesta jako každá jiná — download a soubor na disku jsou proto
tytéž řádky, tytéž sloupce a tytéž souhrny. Vlastní exportér ji musí
implementovat:

```php
class JsonExporter implements Exporter
{
    public function writeTo(string $path, Builder $query, array $columns, array $summaryRows = []): void // [tl! focus]
    {
        // ...
    }

    public function extension(): string // [tl! focus]
    {
        return 'json';
    }

    public function export(Builder $query, array $columns, string $fileName, array $summaryRows = []): StreamedResponse
    {
        return response()->streamDownload(
            fn () => $this->writeTo('php://output', $query, $columns, $summaryRows), // [tl! focus]
            $fileName,
        );
    }
}
```

Exportér si příponu pojmenuje sám, protože formát není vždycky to, co se
opravdu zapíše: `ExcelExporter` bez OpenSpout degraduje na CSV a uložený
soubor jménem `.xlsx` s CSV uvnitř je lež, která vyplave až mnohem později, když
ho někdo konečně otevře. Download se přejmenovává ze stejného důvodu.

**Cesta, do které se zapsat nedá, vyhodí výjimku.** `writeTo()` na špatnou cestu
odpoví `RuntimeException` s jejím jménem, a stejně tak `store()`, když soubor,
který právě zapsal, není čím přečíst zpátky:

```php
try {
    $path = TableExport::make()->format(ExportFormat::Excel)->store(disk: 's3'); // [tl! focus]
} catch (RuntimeException $e) {
    // "Could not open [/var/exports/orders.xlsx] to write the export to."
    report($e); // [tl! focus]
}
```

Vlastní exportér má dělat totéž. Alternativou je nulabajtový soubor pod správným
jménem a notifikace, že je export hotový — export na frontě nemá odpověď, kterou
by si uživatel přečetl, takže „nezapsalo se nic“ a „zapsal se soubor“ jsou pro
něj nerozlišitelné, pokud se selhání nevyhodí.

## Úprava exportu, který nevlastníte

Tabulka z nainstalovaného [modulu](../panels/modules.md) deklaruje svůj vlastní
export a aplikace ho zúží přes
[hook `export.configuring`](../core/plugins/hooks.md), místo aby tu třídu
nahradila:

```php
$manager->hook(Hook::ExportConfiguring, function (ExportConfiguringPayload $payload) {
    $payload->query->whereNotNull('approved_at');                                 // [tl! focus]
    $payload->columns = array_filter($payload->columns, fn ($c) => $c->getName() !== 'cost'); // [tl! focus]

    return $payload;
}, for: 'invoices');
```

Běží uvnitř `buildTableExport()`, které volá `exportTable()` i
`queueTableExport()`, takže stažení a zařazený soubor zůstanou jedním exportem, ne
dvěma, které se dnes náhodou shodují. Viditelnost sloupců už je aplikovaná, takže
callback dostane to, co by soubor obsahoval — ne všechno, co tabulka deklaruje.

## Související dokumentace

| Dokument | Co pokrývá |
|----------|----------------|
| [Přehled tabulek](overview.md) | Nastavení a stav tabulky |
| [Sloupce](columns/index.md) | Popisky sloupců, viditelnost a formátování |
| [Filtry](filters/index.md) | Filtrované dotazy použité exportem |
| [Souhrny](summaries.md) | Součty připojené k exportům |
| [Autorizace](../start/authorization.md) | Omezení akcí exportu podle uživatele |
