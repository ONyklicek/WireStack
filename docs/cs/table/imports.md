---
order: 52
summary: "CSV načtené zpět do modelu: hlavičky namapované, buňky přetypované a zvalidované po sloupcích a chyby posbírané místo fatálních."
---

# Importy tabulky

Wire Table umí importovat řádky z nahraného CSV souboru do modelu tabulky — zrcadlo [Exportů](exports.md). Sloupce mapují hlavičky souboru na atributy modelu, každá buňka se přetypuje a zvaliduje podle svého sloupce a selhání validace po řádcích se sbírají místo přerušení běhu.

## Deklarace importéru

Připojte `ImportAction` s konfigurací `TableImport` do hlavičkových akcí tabulky:

```php
use NyonCode\WireTable\Import\ImportAction;
use NyonCode\WireTable\Import\ImportColumn;
use NyonCode\WireTable\Import\TableImport;

public function table(Table $table): Table
{
    return $table
        ->model(Contact::class)
        ->columns([...])
        ->headerActions([
            ImportAction::makeImport() // [tl! focus:start]
                ->importConfig(
                    TableImport::make()
                        ->model(Contact::class)
                        ->columns([
                            ImportColumn::make('name')
                                ->requiredMapping()
                                ->rules(['required']),
                            ImportColumn::make('email')
                                ->rules(['nullable', 'email'])
                                ->guess(['e-mail', 'mail']),
                            ImportColumn::make('age')
                                ->castStateUsing(fn ($value) => (int) $value),
                        ])
                ), // [tl! focus:end]
        ]);
}
```

## Spuštění importu

Hostitelský seam je `WithTable::importTable(string $filePath): ImportResult`. Aplikace k němu zapojí UI nahrání souboru — typicky Livewire upload, jehož reálná cesta dočasného souboru se předá dovnitř:

```php
use Livewire\WithFileUploads;

class Contacts extends Component
{
    use WithTable;
    use WithFileUploads;

    public $importFile = null;

    public function runImport(): void
    {
        $this->validate(['importFile' => 'required|file|mimes:csv,txt']);

        $result = $this->importTable($this->importFile->getRealPath());

        // např. notifikace: "{$result->getImported()} imported, {$result->getFailedCount()} skipped"
    }
}
```

`importTable()` vyresolvuje konfiguraci `ImportAction` z hlavičkových akcí tabulky (zrcadlí `exportTable()`) a invaliduje cachované záznamy, takže další render ukáže nové řádky.

`importTable()` a `queueTableImport()` jsou jen pro PHP: prohlížeč je volat
nemůže, takže cesta, kterou pošle, se k importéru nedostane. Volejte je z vlastní
metody jako výše, až po validaci uploadu. Obě se nejdřív ptají `ImportAction` —
import, který odmítne `authorize()`, `permission()` nebo `visible()` akce,
neimportuje nic. Viz
[Co smí volat prohlížeč](../start/authorization.md#co-smi-volat-prohlizec).

## Mapování hlaviček

Sloupec se spáruje s hlavičkou souboru podle svého **popisku**, **názvu atributu** nebo libovolného aliasu z `guess()` — case-insensitive a otrimované. Mapování se vyresolvuje jednou z řádku hlaviček.

- `requiredMapping()` označí hlavičku, kterou soubor **musí** obsahovat; chybějící vyhodí `RuntimeException` před zpracováním jakéhokoli řádku.
- Nenamapované volitelné sloupce se pro každý řádek jednoduše přeskočí.

## Validace po řádcích

`rules()` validují každou namapovanou buňku. Selhávající řádek se přeskočí a zaznamená — běh pokračuje:

```php
$result = $this->importTable($path);

$result->getImported();     // uložené řádky
$result->getFailedCount();  // řádky přeskočené validací
$result->hasFailures();
$result->getFailures();     // [['row' => 3, 'errors' => ['The Email field must be…']], …]
```

## Aktualizovat nebo vytvořit

Párovat existující záznamy místo vždy vytvářet:

```php
TableImport::make()
    ->model(Contact::class)
    ->columns([...])
    ->updateExisting(['email'])   // updateOrCreate klíčované emailem
```

Každý atribut `updateExisting()` musí být krmen namapovaným sloupcem souboru — nenamapovaný párovací atribut nechá celý běh selhat předem (jinak by prázdná množina párovacích klíčů tiše přepsala nesouvisející záznamy).

## Vlastní perzistence

Převezměte perzistenci úplně pomocí `createUsing()` (`model()` není potřeba):

```php
TableImport::make()
    ->columns([...])
    ->createUsing(function (array $data) {
        Contact::firstOrNew(['email' => $data['email']])->fill($data)->save();
    })
```

## Volby CSV

```php
TableImport::make()
    ->delimiter(';')
    ->enclosure('"')
```

Importér zvládá UTF-8 BOM, prázdné řádky a řádky s méně/více buňkami, než má hlavička (chybějící buňky se stanou prázdnými řetězci, přebytečné se zahodí). CSV je jediný podporovaný formát (jako importér ve Filamentu).

## Metody

| Metoda | Na | Popis |
|--------|----|-------------|
| `model(string)` | `TableImport` | Cílový Eloquent model |
| `columns(array)` | `TableImport` | Seznam `ImportColumn` |
| `delimiter(string)` / `enclosure(string)` | `TableImport` | Volby parsování CSV |
| `updateExisting(array)` | `TableImport` | Párovací atributy `updateOrCreate` |
| `createUsing(Closure)` | `TableImport` | Vlastní handler perzistence po řádcích |
| `label(string\|Closure)` | `ImportColumn` | Popisek hlavičky (výchozí je headline z názvu) |
| `requiredMapping()` | `ImportColumn` | Soubor musí obsahovat tento sloupec |
| `rules(array)` | `ImportColumn` | Validační pravidla pro buňku |
| `castStateUsing(Closure)` | `ImportColumn` | Transformovat surovou hodnotu buňky |
| `guess(array)` | `ImportColumn` | Alternativní názvy hlaviček |
| `importTable(string)` | hostitel | Spustí import hned, z reálné cesty |
| `queueTableImport(string, ?string)` | hostitel | Spustí ho na workeru, z cesty na disku |

## Import na frontě

Import už předtím přijímal soubor a vracel výsledek. Přesun do fronty proto
nemění jeho základní chování. Úloha pouze zajistí tři věci, které nelze převzít
z původního požadavku: soubor dostupný i po skončení požadavku, místo pro uložení
výsledku a způsob, jak oznámit případné selhání.

```php
public function importInBackground(): void
{
    $path = $this->file->store('imports', 's3'); // [tl! focus]

    $this->queueTableImport($path, 's3'); // [tl! focus]
}
```

**Nahraný soubor nejdřív uložte a předejte to, co uložení vrátí.**
`queueTableImport()` bere **cestu na disku**, ne reálnou cestu dočasného uploadu:
worker může být klidně jiný stroj a dočasný soubor Livewire tam v tu chvíli
nebude.

Výsledek se zobrazí jako notifikace s počtem importovaných a odmítnutých řádků,
protože import spuštěný na pozadí nemá návratovou hodnotu. Pokud byly některé
řádky odmítnuty, import oznámí **varování**, nikoli úspěch. Uživatel tak vždy ví,
že část dat nebyla importována.

**Job běží jako uživatel, který ho spustil.** Autorizace `ImportAction` se
kontroluje před odesláním čehokoli a znovu na workeru, který uživatele přihlásí
na dobu běhu a na konci odhlásí — kontroly akce i scopy modelu tak odpovídají za
něj, ne za nikoho. Uživatel, kterého už nejde přihlásit, job položí výjimkou
`ImportException`. Stejně jako u exportu nelze do fronty zařadit hostitele, jehož
`mount()` bere parametry: worker by ho sestavil bez nich, a `queueTableImport()`
proto vyhodí výjimku.

**Chybějící soubor job položí.** Čtečka CSV bere nečitelnou cestu jako „žádné
řádky“, což je správně, když se uživatel dívá, a lež, když běží fronta:
„naimportováno 0 řádků, 0 chyb“ se nedá odlišit od prázdného souboru. Worker,
který upload nenajde, vyhodí `ImportException` a zkusí to znovu.

## Úprava importu, který nevlastníte

Tabulka z nainstalovaného [modulu](../panels/modules.md) deklaruje svoje vlastní
mapování a aplikace do něj přidá přes
[hook `import.configuring`](../core/plugins/hooks.md), místo aby tu třídu
nahradila:

```php
$manager->hook(Hook::ImportConfiguring, function (ImportConfiguringPayload $payload) {
    $payload->columns = [...$payload->columns, ImportColumn::make('imported_by')]; // [tl! focus]
    $payload->import->updateExisting(['email']);                                   // [tl! focus]

    return $payload;
}, for: 'users');
```

Běží **jednou na import, ať se doručí jakkoli** — zařazený import se vrací do
stejného `importTable()` — a **až po** autorizační kontrole `ImportAction`, takže
`$payload->path` je soubor, který akce už otevřít povolila. Proto je jen ke čtení.

## Související dokumentace

- [Exporty](exports.md)
- [Akce](actions.md)
