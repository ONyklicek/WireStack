---
order: 40
summary: Akce nad záznamem, hromadné a v liště — co která dostane a co smí otevřít.
---

# Akce tabulky

Akce používejte pro operace na úrovni záznamu, hromadné operace a příkazy toolbaru.

## Typy akcí

| Typ | Použití pro |
|------|---------|
| Řádkové akce | Jeden záznam po druhém |
| Hromadné akce | Aktuálně vybrané záznamy |
| Hlavičkové akce | Globální příkazy tabulky |
| Skupiny akcí | Kompaktní rozbalovací nabídky pro více řádkových akcí |

## Řádkové akce

```php
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Actions\DeleteAction;

->actions([
    Action::make('edit')
        ->label('Edit')
        ->icon('pencil')
        ->url(fn (User $record) => route('users.edit', $record)),

    DeleteAction::make()->action(fn ($record) => $record->delete()),
])
```

Řádkovou akci použijte, když uživatel pracuje s jedním záznamem a záměr je z kontextu řádku zřejmý.

### Vykonat PHP logiku

```php
Action::make('activate')
    ->label('Activate')
    ->color('success')
    ->action(function (User $record) {
        $record->update(['active' => true]);
    })
```

### Otevřít URL

```php
Action::make('view')
    ->icon('eye')
    ->url(fn (User $record) => route('users.show', $record), openInNewTab: true)
```

### Akce jen s ikonou

```php
Action::make('edit')
    ->icon('pencil')
    ->iconButton()
    ->tooltip('Edit')
```

## Hromadné akce

Hromadné akce se objeví, když má tabulka vybíratelné řádky.

```php
use NyonCode\WireCore\Actions\BulkAction;
use NyonCode\WireCore\Actions\DeleteBulkAction;

->selectable()
->bulkActions([
    BulkAction::make('activate')
        ->label('Activate')
        ->icon('check')
        ->color('success')
        ->action(fn ($records) => $records->each->update(['is_active' => true])),

    BulkAction::make('export')
        ->label('Export selected')
        ->icon('outline:arrow-down-tray')
        ->color('gray')
        ->action(fn ($records) => $this->exportUsers($records)),

    DeleteBulkAction::make()->action(fn ($records) => $records->each->delete()), // [tl! focus]
])
```

<!-- preview: table-selection -->

Hromadné akce používejte pro destruktivní nebo opakující se operace, které by se neměly opakovat řádek po řádku.

### Výběr přes hranici stránky

Výběr má dvě podoby a ta druhá je to, co vůbec umožní hromadnou akci nad celou
vyfiltrovanou množinou:

- **klíče** — explicitní sada klíčů záznamů, záměrně nezávislá na filtrech a
  řazení. Výběr stránky se **přidává**, takže stránkování nikdy nezahodí práci.
- **vše odpovídající** — všechno, co odpovídá *aktuálnímu filtru*, uložené jako
  režim, ne jako seznam. Odškrtnutí jednoho řádku ze 128 000 uloží jednu výjimku,
  ne 127 999 klíčů, a seznam celé množiny se nikdy nedostane do prohlížeče.

Lišta výběru vždy ukazuje, která z podob je aktivní, a nabízí cestu k té druhé:

```text
[3] vybrané záznamy                                     [Export] [Smazat] [×]
Vybráno 3.  Vybrat všech 1 284
```

Když je vybraná celá vyfiltrovaná množina, stejný řádek nabídne **Jen tuto
stránku** zpět.

**Změna filtru nebo hledání shodí „vše odpovídající“ zpět na explicitní výběr.**
„Všechno“ je definované filtrem, který byl na obrazovce; zúžit ho a nechat výběr
stát by tiše předefinovalo, čeho se příští hromadná akce dotkne. Řazení a
stránkování s ním nehýbou — ani jedno množinu nemění.

### Hromadné akce nad velkými výběry

Callback akce dostává `Collection`, což je problém, když je výběr dotaz nad
statisíci řádky. Z toho plynou dvě věci.

`Table::bulkMaxRecords()` omezuje, kolik smí jedna akce načíst (výchozí 1 000).
Nad limit se akce odmítne a řekne to, místo aby umřela v půlce:

```php
$table->bulkMaxRecords(5000)   // zvýšit
$table->bulkMaxRecords(null)   // zrušit úplně — viz níž
```

Akce, která musí zvládnout jakoukoli velikost, ať výběr projde místo aby ho
přijala. `eachSelectedRecord()` prochází dotaz po dávkách a nikdy nedrží víc než
jednu dávku v paměti:

```php
BulkAction::make('archive')
    ->action(fn () => $this->eachSelectedRecord(
        fn (Invoice $invoice) => $invoice->archive(),
        chunk: 500,
    ))
```

`selectedRecordsQuery()` vrátí tentýž výběr jako query builder — pro hromadný
update nebo export, který streamuje.

**Bez limitu se pro callback, který o záznamy nežádá, nic nenačítá.** Hromadná
akce pod `bulkMaxRecords(null)`, jejíž callback ani hooky nejmenují `$records` —
tvar s `eachSelectedRecord()` výše — dostane výběr jako `LazyCollection` nad
jeho klíči, vypsanými jednou při spuštění, místo aby se předem načetl každý
model pro nikoho. Callback, který `$records` jmenuje, dostane kolekci jako dřív.
Hromadná akce **ve frontě** tento limit nemá: veze klíče — nejvýš
`wire-core.actions.queue.max_keys`, výchozí 10 000 — a její worker je čte po
dávkách — viz [Běh na frontě](../core/actions/lifecycle.md#beh-na-fronte).

### Vrácení smazání — `undoable()`

`->undoable(int $seconds = 10)` na řádkové nebo hromadné akci změní oznámení
o úspěchu na *Smazány 2 záznamy · Zpět* na zadaný počet sekund.

**Jak to funguje.** Po doběhnutí akce se tabulka podívá na záznamy, které akce
dostala, a ponechá si ty, které akce nechala **soft-deleted**. Model bez
`SoftDeletes`, nebo záznam smazaný natrvalo, nemá co obnovit, a tak odejde
obyčejné oznámení. Klíče nikdy necestují do prohlížeče: leží v cache pod
náhodným tokenem po dobu okna pro vrácení, svázané s touto instancí tabulky a
tímto uživatelem, a tlačítko v toastu nese jen token. *Zpět* obnoví každý záznam
— a kde má model policy `restore`, zeptá se jí — a tabulku obnoví. Token platí
jednou.

```php
->columns([
    TextColumn::make('title')->label('Document'),
    TagsColumn::make('tags')->label('Tags'),
])
->bulkActions([
    DeleteBulkAction::make()
        ->undoable() // [tl! focus]
        ->action(fn ($records) => $records->each->delete()),
])
```

<!-- preview: table-undoable-delete -->

### Úprava mnoha záznamů najednou — `BulkEditAction`

„Přesuň těchto 40 faktur do Zaplaceno“, „přiřaď tyhle tikety Evě“: jedna akce,
která na každém vybraném záznamu nastaví pole na stejnou hodnotu.

**Jak to funguje.** Každé pole, které uvedete, se vykreslí za přepínačem —
*Změnit Stav* — a zapíšou se jen pole se zapnutým přepínačem. Hromadná úprava,
která by zapsala každé zobrazené pole, by vymazala všechno, co chtěl uživatel
nechat být. Klíč, který formulář pošle a vy jste ho neuvedli, se ignoruje, stejně
jako zakázané pole, a hodnoty se před zápisem ověří pravidly každého pole a — u
selectu — jeho množinou voleb. Uvedené pole se zapíše jen tehdy, když by ho
zapsalo i uložení formuláře: skryté (vlastní `visible()` / `hidden()` platí vedle
přepínače dál), disabled, read-only nebo `dehydrated(false)` se nezapíše, ať
request zapnul cokoli. Poslední slovo má i model: záznam, jehož `$fillable` /
`$guarded` změněný atribut odmítne, se přeskočí a započítá, nikdy se potichu
nezapíše napůl. Záznamy se ukládají jeden po druhém přes Eloquent, takže casty,
observery, auditní stopa i `optimisticLock()` vidí obyčejné uložení. Když má model policy
s metodou `update`, záznam, který odmítne, se přeskočí a započítá, nikdy nezapíše;
bez takové policy se zapíše každý vybraný záznam. Ještě předtím tabulka vynechá,
co odmítá sama: záznam, který `rowInactive()` zamyká pro editaci, a záznam, který
odmítne její `authorize()` / `authorizeUpdate()` (viz
[Hromadné akce běží po záznamech](#hromadne-akce-bezi-po-zaznamech)). Když se tabulka
na `update` ptá sama, zápis se řídí její odpovědí: `authorizeUpdate()`, které
záznam povolí, ho zapíše i tam, kde by ho policy odmítla. Oznámení o úspěchu řekne, kolik
se změnilo a kolik zůstalo beze změny. Výběr je omezená kolekce tabulky
(`bulkMaxRecords()` výše).

```php
use NyonCode\WireForms\Components\Select;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireTable\Actions\BulkEditAction;

->bulkActions([
    BulkEditAction::make()->fields([ // [tl! focus:start]
        Select::make('status')->options(['open' => 'Otevřený', 'closed' => 'Uzavřený']),
        TextInput::make('assignee'),
    ]), // [tl! focus:end]
])
```

```php
BulkEditAction::make(string $name = 'bulkEdit')
->fields(array $fields)                    // list<Field> — každé za vlastním přepínačem „Změnit …“
->getEditableFields(): array               // pole tak, jak byla zadána
->getFormSchema(): array                   // přepínače a pole, které modal kreslí, v pořadí
->changesFrom(array $data): array          // atributy, které odeslaný formulář chce změnit
->applyTo(Collection $records, array $data): array // zapíše je; ['updated' => int, 'skipped' => int]
```

Všechny ostatní metody hromadné akce (`label()`, `icon()`, `visible()`,
`deselectRecordsAfterCompletion()` …) fungují jako u `BulkAction`.

### Lišta hromadných akcí na telefonu

Lišta hromadných akcí stojí na každé šířce nad řádky. Pod `sm` ji jde místo
toho připnout ke spodnímu okraji obrazovky, kde je palec a kde zůstává na dosah
i při posouvání dlouhého seznamu:

```php
->bulkBarAtBottomOnMobile()       // tato tabulka
```

```php
// config/wire-table.php — všechny tabulky
'defaults' => [
    'bulk_bar_at_bottom_on_mobile' => true,
],
```

Připnutá lišta leží přes řádky, takže s několika akcemi umí zakrýt velkou část
malé obrazovky. Dopadne také na všechno, co aplikace sama drží u spodního
okraje. Layout s vlastní spodní navigací ji nad ni zvedne jednou CSS
proměnnou:

```css
body:has(.app-bottom-nav) {
    --wire-table-bulk-bar-offset: calc(4.5rem + env(safe-area-inset-bottom));
}
```

`->bulkBarAtBottomOnMobile(false)` nechá jednu tabulku nad řádky, i když
konfigurace připíná ostatní.

### Řazení na telefonu

Skládané karty skrývají hlavičkový řádek a s ním všechna tlačítka řazení. Pod
breakpointem stohování se proto v liště vykreslí ovládání řazení: vypíše
řaditelné sloupce a aktivní pojmenuje přímo na spouštěči. Na malých obrazovkách
se otevře jako bottom sheet. Není co nastavovat — objeví se vždy, když se potká
`stackedOnMobile()` s aspoň jedním řaditelným sloupcem.

## Hlavičkové akce

Hlavičkové akce žijí nad tabulkou a nejsou vázané na konkrétní záznam.

```php
use NyonCode\WireCore\Actions\HeaderAction;

->headerActions([
    HeaderAction::make('invite')
        ->label('Invite user')
        ->icon('plus')
        ->color('primary')
        ->form([/* … see Form Actions below */]),

    HeaderAction::make('timeReport')->label('Time report')->icon('outline:clock')->color('primary')       // [tl! focus:start]
        ->action(fn () => $this->timeReport()),
    HeaderAction::make('pieceReport')->label('Piecework report')->icon('outline:wrench-screwdriver')->color('primary')
        ->action(fn () => $this->pieceworkReport()),
    HeaderAction::make('doctor')->label('Doctor')->icon('outline:heart')->color('danger')
        ->action(fn () => $this->logAbsence('doctor')),
    HeaderAction::make('vacation')->label('Vacation')->icon('outline:sun')->color('success')
        ->action(fn () => $this->logAbsence('vacation')),
    HeaderAction::make('sick')->label('Sick leave')->icon('outline:face-frown')->color('purple')
        ->action(fn () => $this->logAbsence('sick')),                                                    // [tl! focus:end]
])
->collapseHeaderActionsOnMobile()
```

<!-- preview: table-header-actions-many -->

Hlavičková a hromadná tlačítka berou základ, velikost i barvu ze samotné akce
(`->size()`), na stejné škále jako každé jiné tlačítko, takže toolbarové tlačítko
se `size('sm')` odpovídá tlačítku se `size('sm')` kdekoli jinde. Dřív měla
vlastní škálu, takže hlavičkové nebo hromadné tlačítko bez velikosti může vyjít
o kousek větší nebo menší než předtím.

## Potvrzovací modaly

Vyžadujte potvrzení pro destruktivní nebo vysoce dopadové akce.

```php
Action::make('delete')
    ->color('danger')
    ->requiresConfirmation()
    ->modalHeading('Delete user')
    ->modalDescription('This action cannot be undone.')
    ->action(fn (User $record) => $record->delete())
```

## Akce s formulářem

Připojte k akci schéma Wire Formu, když uživatel musí před vykonáním poskytnout vstup.

```php
use NyonCode\WireForms\Components\Select;
use NyonCode\WireForms\Components\TextInput;

Action::make('edit')
    ->form([
        TextInput::make('name')->required(),
        Select::make('role')
            ->options([
                'admin' => 'Admin',
                'editor' => 'Editor',
                'viewer' => 'Viewer',
            ])
            ->required(),
    ])
    ->fillFormUsing(fn (User $record) => [
        'name' => $record->name,
        'role' => $record->role,
    ])
    ->action(function (User $record, array $data) {
        $record->update($data);
    })
```

Kompletní API formuláře viz [Přehled formulářů](../forms/overview.md) a [Pole formulářů](../forms/fields/index.md).

Akce v hlavičce přijímá formulář stejně — tady otevřené *Invite user* z nástrojové lišty:

```php
use NyonCode\WireCore\Actions\HeaderAction;
use NyonCode\WireForms\Components\Select;
use NyonCode\WireForms\Components\Textarea;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireForms\Components\Toggle;

->headerActions([
    HeaderAction::make('invite')
        ->label('Invite user')
        ->icon('plus')
        ->color('primary')
        ->modalHeading('Invite user')
        ->modalDescription('Send an invitation with a role and a personal note.')
        ->form([                                                     // [tl! focus:start]
            TextInput::make('name')->label('Name')->required(),
            TextInput::make('email')->label('Email')->required(),
            Select::make('role')->label('Role')->options([
                'admin' => 'Administrator',
                'manager' => 'Manager',
                'editor' => 'Editor',
                'viewer' => 'Viewer',
            ]),
            Textarea::make('note')->label('Personal note')->rows(4),
            Toggle::make('send_copy')->label('Send me a copy'),
        ])                                                           // [tl! focus:end]
        ->action(fn (array $data) => $this->invite($data)),
])
```

<!-- preview: table-modal-form -->

### Odmítnutí zastaralého záznamu — `optimisticLock()`

Okno modalu je dlouhé: otevře se, uživatel si záznam přečte, píše, případně
odejde a odešle to až za chvíli. `optimisticLock()` akci odmítne, pokud se záznam
mezitím změnil.

```php
Action::make('approve')
    ->optimisticLock()
    ->form(fn () => [/* … */])
    ->action(fn (Invoice $record, array $data) => $record->approve($data))
```

Baseline se zachytí při otevření modalu a porovná při odeslání, přes stejnou
konvenci verzí (`RecordVersion`, `updated_at` modelu), jakou vždycky používá
[inline edit buňky](columns/editing.md#jak-funguji-inline-ulozeni) — jedna
odpověď na „pohnul se ten řádek?“, ne dvě, které se můžou rozejít. Když akci
odmítne, modal se zavře a vyskočí varování; nechat formulář otevřený by uživatele
vrátilo před hodnoty, které už neplatí, a nijak by to nepoznal.

Ve výchozím stavu je **vypnutý**, protože posunutý záznam znehodnotí jen akci,
která se podle přečteného rozhodovala. Schválení faktury, které se pod rukama
změnila částka, je ztracený zápis; smazání záznamu, který někdo přejmenoval,
není. Zapnout to všude by koupilo nový způsob, jak selhat, a nic víc.

## Viditelnost, stav a oprávnění

Všechny typy akcí podporují podmíněnou viditelnost a autorizaci.

```php
Action::make('approve')
    ->visible(fn (User $record) => $record->status === 'pending')
    ->disabled(fn (User $record) => $record->is_locked)
    ->permission('approve-users')
```

Udržujte UI poctivé: skryjte akce, které uživatelé nemají vidět, znepřístupněte akce, které vidí, ale zatím nemohou použít.

Server drží tentýž slib. Volání, které jmenuje skrytou, neautorizovanou nebo
zakázanou akci, nespustí nic, ať ho poslalo jakékoli tlačítko. Pár dalších věcí
platí bez ohledu na to, co prohlížeč pošle:

- **`$confirmed` se ignoruje.** `executeTableAction()`, `executeBulkAction()` a
  `executeHeaderAction()` argument `$confirmed` dál přijímají, ale kliknutí jím
  nepřeskočí hooky `before()` akce — kde žije halt a často i ochrana. Potvrzený
  průchod spouští jen odeslání vlastního modalu haltu. PHP, které ho musí spustit
  přímo, volá metodu `*WithData()` s `confirmed: true`.
- **Rozhodnutí modalu jsou zapečetěná.** Kterou akci rámec modalu spustí, nad
  kterým záznamem, s jakými pravidly haltu a výchozí verzí optimistického zámku,
  je stav serveru, který prohlížeč přepsat nemůže; smí zapsat jen pole formuláře a
  příznaky viditelnosti, na které je modal navázaný.
- **Metody jen pro PHP nejsou wire volání.** `executeTableActionWithData()` a
  ostatní vstupy `*WithData()`, `queueTableExport()`, `queueTableImport()`,
  `importTable()`, ladicí pomocníci a gettery dat (záznamy podle klíče, výběr,
  stránka, podřádky, souhrny) jsou označené `#[ServerOnly]`: vaše PHP je volá,
  prohlížeč dostane neznámou metodu. Napojte je na vlastní metodu místo
  `wire:click`. Viz
  [Co smí volat prohlížeč](../start/authorization.md#co-smi-volat-prohlizec).

### Hromadné akce běží po záznamech

Hromadná akce pracuje se záznamy, a tak se její autorizace ptá každého z nich.
Tlačítko se vykreslí bez otázky na jednotlivý záznam; když akce běží, zeptá se
postupně každého vybraného záznamu a odmítnuté vynechá:

- vlastní `authorize()`, `permission()` a `authorizeUsing()` akce, se záznamem —
  takže `->authorize('delete')` se ptá policy `delete` pro každý záznam, místo
  aby odmítla všechny, jako když se ptala na žádný. Callback `authorizeUsing()`,
  který bere jen uživatele, `fn (User $user)`, se ptá i předtím, než je nějaký
  záznam, takže tlačítko uživateli, kterého odmítne, dál skryje;
- pravidlo tabulky pro ability, kterou akce uplatňuje — `delete` u
  `DeleteBulkAction`, `update` u `BulkEditAction` — když se ho tabulka ptá
  ([Autorizace](../start/authorization.md#policies-tabulky));
- zámky neaktivních řádků — řádek, který nejde zaškrtnout, a u akce, která
  upravuje, řádek zamčený pro editaci ([Neaktivní záznamy](inactive-records.md)).

Callback dostane jen povolené záznamy. Uživatel se dozví, kolik jich bylo
vynecháno, a běh, ve kterém žádný nezbude, je odmítnut se zprávou, místo aby
běžel nad ničím. Hromadná akce ve frontě nese jen klíče povolených záznamů.

```php
BulkAction::make('purge')
    ->authorize('delete')   // policy delete, pro každý vybraný záznam
    ->action(fn (Collection $records) => $records->each->delete());
```

## Skupiny akcí

Skupiny akcí použijte, když máte pro jeden řádek příliš mnoho řádkových akcí.

```php
use NyonCode\WireCore\Actions\ActionGroup;

->actions([
    ActionGroup::make([                                               // [tl! focus]
        Action::make('view')->label('View')->icon('outline:eye')
            ->url(fn (User $record) => route('users.show', $record)),
        Action::make('edit')->label('Edit')->icon('pencil')->color('primary')
            ->url(fn (User $record) => route('users.edit', $record)),
        Action::make('duplicate')->label('Duplicate')->icon('outline:document-duplicate')
            ->action(fn (User $record) => $record->replicate()->save()),
        DeleteAction::make()->action(fn ($record) => $record->delete()),
    ]),
])
```

<!-- preview: table-actions-group -->

## Jak sloupec udržet v zorném poli

Tabulka dost široká na vodorovný scroll odsune ze zorného pole nejdřív sloupec
akcí — protože ten stojí na konci řádku. `stickyActions()` ho připne k hraně
tabulky, takže tlačítka zůstanou dosažitelná, ať je čtenář odscrollovaný jakkoli
daleko:

```php
use Livewire\Component;
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Actions\DeleteAction;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Table;

class ListInvoices extends Component
{
    use WithTable;

    public function table(Table $table): Table
    {
        return $table
            ->model(Invoice::class)
            ->columns([
                TextColumn::make('number')->sortable(),
                TextColumn::make('customer.name')->label('Zákazník'),
                TextColumn::make('issued_at')->date(),
                TextColumn::make('due_at')->date(),
                TextColumn::make('total')->money('CZK'),
            ])
            ->actions([
                Action::make('edit')->icon('pencil')->url(fn (Invoice $record) => route('invoices.edit', $record)),
                DeleteAction::make()->action(fn ($record) => $record->delete()),
            ])
            ->striped()
            ->stickyActions(); // [tl! focus]
    }
}
```

Připnutý sloupec se řídí `actionsPosition()`, místo aby si bral vlastní hranu, a
nese si s sebou zebrování, hover i výběr řádku — mechanismus za tím a jediný
případ, který nepokrývá, jsou v [Přehledu tabulek](overview.md#akce).

## Související dokumentace

- [Přehled tabulek](overview.md)
- [Sloupce](columns/index.md)
- [Filtry](filters/index.md)
- [Notifikace](notifications.md)
