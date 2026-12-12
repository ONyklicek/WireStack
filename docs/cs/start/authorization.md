---
order: 40
summary: Každé odmítnutí jde přes laravelí Gate — na co se ho ptá tabulka, formulář, akce a stránka, a kdy.
---

# Autorizace

Wire používá Laravel Gate a policies. Autorizace tak zůstává kompatibilní s nativními Laravel policies, Spatie Permission a balíčky, které registrují abilities do Gate.

## Sdílená pravidla komponent

Sloupce, filtry, akce, pole a widgety mohou používat sdílené autorizační metody, když komponenta podporuje viditelnost nebo autorizaci.

```php
Action::make('approve')
    ->label('Approve')
    ->authorize('approve')
    ->action(fn (Order $record) => $record->approve());

TextColumn::make('internal_note')
    ->label('Internal note')
    ->permission('orders.internal-notes.view');

SelectFilter::make('department_id')
    ->authorizeUsing(fn (User $user) => $user->is_admin);
```

Pořadí vyhodnocení:

| Pravidlo | Chování |
|------|----------|
| Žádná autorizace nakonfigurovaná | Povoleno |
| Žádný přihlášený uživatel | Zamítnuto |
| `authorizeUsing()` | Vlastní callback má prioritu |
| `authorize()` | Kontroluje Laravel Gate ability |
| `permission()` | Kontroluje permission řetězec přes Gate |

### Autorizace po záznamech

Callback `authorizeUsing()` dostává přihlášeného uživatele a — kde ho povrch má — **záznam řádku**, takže autorizaci lze zúžit na jednotlivé záznamy:

```php
Action::make('approve')
    ->authorizeUsing(fn (User $user, $record) => $user->id === $record?->manager_id)
    ->action(fn (Order $record) => $record->approve());
```

Záznam je přítomný u **řádkových akcí**; je `null` u povrchů bez záznamu (strukturální viditelnost sloupce/filtru, pole, widgety), takže jednoargumentová closura `fn ($user) => …` zůstává platná všude.

Tohle řídí, zda celý sloupec/akce strukturálně **existuje** (vyhodnoceno jednou). Pro skrytí nebo redakci **jedné buňky na řádek** — např. zobrazit `salary` jen na záznamech, které uživatel smí vidět — použijte místo toho `visibleForRecord()` sloupce, který běží při renderu buňky se záznamem daného řádku:

```php
TextColumn::make('salary')
    ->visibleForRecord(fn ($record) => auth()->user()->can('viewSalary', $record));
```

## Policies tabulky

Zapněte kontroly policies na tabulce pomocí `authorize()`.

```php
use NyonCode\WireTable\Table;

public function table(Table $table): Table
{
    return $table
        ->model(Order::class)
        ->authorize()
        ->columns([
            // ...
        ]);
}
```

Tabulka se pak ptá policy modelu všude, kde se záznamem něco dělá — na
serveru a pokaždé; skryté tlačítko nikdy není jedinou ochranou:

| Kde | Policy ability | Co udělá zamítnutí |
|-----|----------------|--------------------|
| Inline editace, její živá validace, tažení fill handle | `update` | Editor se vykreslí jen pro čtení; podvržený zápis je odmítnut a tažení řádek přeskočí |
| Akce, která upravuje (`EditAction`) | `update` | Tlačítko se pro daný řádek nevykreslí; podvržené volání je odmítnuto |
| Akce, která maže (`DeleteAction`, `DeleteBulkAction`) | `delete` | Totéž; hromadná akce odmítnuté záznamy z běhu vynechá a řekne kolik |
| Akce, která zobrazuje (`ViewAction`) | `view` | Totéž |
| Akce, která vytváří | `create` | Tlačítko v hlavičce nebo v prázdném stavu se nevykreslí; podvržené volání je odmítnuto |
| `RestoreAction`, `ForceDeleteAction` a jejich hromadná dvojčata | `restore`, `forceDelete` | Totéž |

Selhává bezpečně: jakmile je `authorize()` zapnuté, model bez policy nebo
policy, která danou ability nedeklaruje, odmítá. Tabulka, která nikdy nezavolá
`authorize()` ani žádný přepis, se neptá na nic — přesně jako dřív.

Předpřipravené akce vědí, kterou ability uplatňují. Vlastní akce to řekne
pomocí `recordAbility()` a tabulka za ni odpoví stejně:

```php
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Actions\HeaderAction;

->actions([
    Action::make('archive')
        ->recordAbility('delete')   // ptá se jako delete tabulky [tl! focus]
        ->action(fn (Order $record) => $record->update(['archived_at' => now()])),
])
->headerActions([
    HeaderAction::make('new')
        ->recordAbility('create')   // ptá se jako create tabulky [tl! focus]
        ->url(route('orders.create')),
])
```

Policy rozhoduje, co smí uživatel se zobrazeným záznamem *udělat*, ne které
záznamy se zobrazí. `view` skryje akci zobrazení na řádku; řádek neodstraní.
Udržet řádky jiného tenanta mimo seznam je úkol dotazu — scope,
[tenant scope](#multi-tenancy) nebo `modifyQueryUsing()` — protože pravidlo
napsané v PHP nemůže zkrátit stránkovaný dotaz, aniž by lhalo o jeho počtu.

## Přepisy tabulky

Přepisy použijte, když tabulka potřebuje pravidla odlišná od policy modelu.

```php
return $table
    ->model(Order::class)
    ->authorize()
    ->authorizeCreate(fn () => auth()->user()?->can('create', Order::class) ?? false)
    ->authorizeUpdate(fn (Order $record) => ! $record->is_locked)
    ->authorizeDelete(fn (Order $record) => $record->status === 'draft')
    ->authorizeView(fn (Order $record) => $record->author_id === auth()->id());
```

Každý přepis přijímá boolean nebo closuru, odpovídá za svou ability místo
policy a funguje i bez `authorize()` — samotný přepis řídí jen tuto jednu
ability a ostatní tři nechává být.

## Inline editace

Editovatelné sloupce mohou pro inline editaci vyžadovat Gate ability. Ptá se
s právě zapisovaným záznamem, takže metoda policy odpovídá po řádcích:

```php
TextInputColumn::make('price')
    ->authorizeInline('update');   // OrderPolicy::update(User $user, Order $order)
```

Pokud uživatel kontrolou ability pro řádek neprojde, sloupec zůstane viditelný,
editor na tom řádku se vykreslí jen pro čtení a server odmítne zápis, jeho živou
validaci i tažení fill handle — u každého typu editovatelného sloupce (text input,
select, toggle, checkbox, prostý sloupec s `->editable()`). Buňka skrytá pro
záznam přes `visibleForRecord()` je odmítnuta stejně.

## Akce

Akce lze skrýt nebo zamítnout pomocí Gate abilities, permission řetězců nebo vlastních callbacků.

```php
Action::make('refund')
    ->label('Refund')
    ->authorize('refund')
    ->visible(fn (Order $record) => $record->is_paid)
    ->requiresConfirmation()
    ->action(fn (Order $record) => $record->refund());
```

Pro jednoduché permission řetězce:

```php
ExportAction::makeExport()
    ->permission('orders.export');
```

Tatáž pravidla rozhodují dvakrát: jednou při vykreslení tlačítka a znovu, když se
vrátí kliknutí, které akci jmenuje. Akce, kterou uživatel na záznamu spustit
nesmí, se pro něj nevykreslí, a request, který ji přesto jmenuje, je odmítnut —
prohlížeč umí poslat jakékoli jméno, takže skryté tlačítko nikdy není jedinou
ochranou. Platí to na každém povrchu, kde se akce objevuje: řádkové, hromadné a
hlavičkové akce, hlavičkové akce stránky, entry nebo hlavička sekce infolistu,
widget i tlačítka v patičce modalu. Akce s `disabled()` se vykreslí neaktivní a
při volání je odmítnuta. Vnořená akce — ve skupině akcí, nebo otevřená z modalu
jiné akce — je dosažitelná jen tam, kde je dosažitelný její rodič: připojit ji
podle jména neobejde autorizaci, viditelnost ani zakázaný stav rodiče.

## Formuláře

Formuláře mohou používat policies modelu pro create a update.

```php
use NyonCode\WireForms\Forms\Form;

public function form(Form $form): Form
{
    return $form
        ->model($this->user ?? User::class)
        ->authorize()
        ->schema([
            // ...
        ]);
}
```

Když je `authorize()` zapnuto:

| Stav formuláře | Policy ability |
|------------|----------------|
| Třída modelu nebo neuložený model | `create` |
| Existující instance modelu | `update` |

Při zamítnutí je formulář read-only a nelze ho uložit.

Pro vlastní pravidla formuláře:

```php
return $form
    ->model($this->user)
    ->authorizeUsing(fn (User $user) => $user->hasRole('editor'))
    ->schema([
        // ...
    ]);
```

### Pole, která uživatel nemohl upravit

Uložení vezme hodnotu pole z prohlížeče jen tehdy, když ji uživatel mohl upravit.
**Skryté** pole — skryté samo, přes `visibleWhen()`, nebo uvnitř skryté sekce — se
nevaliduje ani nezapíše. **Zakázané** nebo **read-only** pole si ponechá hodnotu
záznamu, u nového záznamu svůj `default()`. Vykreslit pole jako zakázané je slib
v markupu; tady ho drží server, takže podvržený request nenastaví sloupec, který
formulář jen zobrazuje.

Hodnotu, kterou na zamčené pole nastaví váš vlastní kód — třeba přes `$set` —,
uloží jen pole, které to řekne přes `->dehydrated()`. Tím se pole vrací do hry
i s hodnotou z prohlížeče, takže po něm sáhněte jen tam, kde by změna hodnoty
v prohlížeči nevadila:

```php
TextInput::make('total')
    ->readOnly()
    ->dehydrated();   // při uložení se zapíše, i když do něj uživatel psát nemůže
```

Celé pravidlo viz [Životní cyklus ukládání](../forms/save-lifecycle.md).

## Sortable

Sortable operace by měly být chráněné v hoocích vaší Livewire komponenty.

```php
public function beforeRowsReordered(array $orderedIds): void
{
    $this->authorize('reorder', Task::class);
}
```

Hooky životního cyklu viz [Sortable řazení řádků](../sortable/row-sorting.md).

## Stránky záznamů

Stránky záznamů panelu se při vstupu ptají policy modelu. Routa říká, kdo smí
otevřít *tento druh* stránky; jen policy říká, zda smí vidět nebo změnit *tento*
záznam, a seznam, který nabízí *Upravit* jen tam, kde to `update` dovolí,
nechrání nic, protože URL není seznam.

| Stránka | Policy ability | Kdy |
|------|----------------|-------|
| Stránka zobrazení | `view` | při mountu stránky |
| Stránka úprav | `update` | při mountu stránky a znovu při každém uložení |
| Stránka vytvoření | `create` | při mountu stránky a znovu při uložení |

Odmítnutí je 403. Model bez policy — nebo s policy, která danou ability
nedeklaruje — chrání jen jeho routa, jako dosud: policy napsaná pro *Smazat*
neříká nic o tom, kdo smí záznam otevřít.

```php
class InvoicePolicy
{
    public function view(User $user, Invoice $invoice): bool   // [tl! focus:start]
    {
        return $user->team_id === $invoice->team_id;
    }

    public function update(User $user, Invoice $invoice): bool
    {
        return $this->view($user, $invoice) && $invoice->paid_at === null;
    }                                                          // [tl! focus:end]

    // Žádné create(): stránku vytvoření dál chrání jen její routa.
}
```

Stránky vnořeného resource najdou svého rodiče přes stránku zobrazení (nebo
úprav) rodičovského resource — včetně jejího scope — a zeptají se rodičovské
policy `view`, takže `orders/17/lines` odmítne přesně tehdy, kdy `orders/17`.
Klíče záznamu a rodiče, pro které byla stránka otevřena, jsou zamčené: request
nemůže otevřenou stránku nasměrovat na jiný záznam.

Vlastní stránka přepíše dva hooky, které stránky záznamů používají —
`authorizeRecordAccess()`, volaný jakmile je jisté, že záznam existuje, a
`authorizeSave()`, volaný před uložením formuláře:

```php
class EditInvoice extends EditPage
{
    protected static ?string $resource = InvoiceResource::class;

    protected function authorizeSave(): void
    {
        parent::authorizeSave();                    // update z policy
        abort_if(Period::current()->isClosed(), 403); // a vlastní pravidlo
    }
}
```

Zbytek stránky záznamu viz [Panely: stránky](../panels/pages.md).

## Práce na frontě

Akce, export nebo import na frontě běží za uživatele, který je spustil. Job si
nese klíč a guard uživatele, přihlásí ho na dobu svého běhu bez session a znovu
ho odhlásí, ať skončí jakkoli — takže `authorize()`, policy i query scope, který
čte `auth()`, na workeru odpovídají za tohoto uživatele přesně jako v requestu.
Když uživatele už přihlásit nejde (účet zmizel), job je odmítnut, místo aby
běžel za nikoho. Viz [Běh na frontě](../core/actions/lifecycle.md#beh-na-fronte).

## Co smí volat prohlížeč

Livewire nechá prohlížeč zavolat **každou veřejnou metodu**, kterou komponenta
definuje, i každou veřejnou metodu traitů, které používá, a zapsat **každou
veřejnou vlastnost**, která není zamčená. Vše, na co stránka z prohlížeče
odpovídá, se proto kontroluje na serveru, a co je veřejné z jiného důvodu, je
zavřené:

- **`#[ServerOnly]`** označí veřejnou metodu, kterou smí volat PHP a prohlížeč ne.
  Wire volání na ni selže přesně jako volání neznámé metody. Označení drží i přes
  přepsání: podtřída nebo metoda třídy, která nahradí označenou metodu traitu,
  zůstane odmítnutá, přestože se PHP atributy nedědí.
- Vstupní body tabulky na straně PHP jsou označené: metody
  `execute*ActionWithData()`, kterým modaly předávají validovaná data,
  `queueTableExport()`, `queueTableImport()`, `importTable()`,
  `buildTableExport()`, ladicí pomocníci (`dumpTableQuery()`, `getTableSql()` …)
  a gettery dat (záznamy podle klíče, výběr, stránka, podřádky, souhrny).
  Označená je i `recordForKey()` stránky resource.
- Argument `$confirmed` metod `executeTableAction()`, `executeBulkAction()` a
  `executeHeaderAction()` se ignoruje: potvrzený průchod spouští jen vlastní
  odeslání modalu. PHP kód, který ho potřebuje, volá metody `*WithData()`.
- Co rozhodl server a prohlížeč jen nese — kterou akci modal spustí, na kterém
  záznamu, podle jakých pravidel — je zapečetěné a přepsaná kopie je odmítnuta.
  Klíče, pro které byla stránka otevřena (záznam, rodič, skupina nastavení,
  velikost stránky), jsou `#[Locked]`.

Vaše vlastní komponenta se řídí stejným pravidlem. Veřejná metoda, která existuje
kvůli jobu, testu nebo jiné třídě, je metoda, kterou prohlížeč může zavolat, takže
ji označte:

```php
use Livewire\Component;
use NyonCode\WireCore\Foundation\Attributes\ServerOnly;
use NyonCode\WireTable\Concerns\WithTable;

class ListInvoices extends Component
{
    use WithTable;

    public function markPaid(int $id): void       // wire:click="markPaid(5)"
    {
        $invoice = Invoice::findOrFail($id);
        $this->authorize('update', $invoice);
        $this->settle($invoice);
    }

    #[ServerOnly]                                  // [tl! focus:start]
    public function settle(Invoice $invoice): void // veřejná kvůli jobu a testu
    {
        $invoice->update(['paid_at' => now()]);
    }                                              // [tl! focus:end]
}
```

## Související dokumentace

| Dokument | Co pokrývá |
|----------|----------------|
| [Core Akce](../core/actions/index.md) | Řádkové, hromadné, hlavičkové akce a modální akce |
| [Přehled tabulek](../table/overview.md) | Nastavení tabulky a API na úrovni tabulky |
| [Přehled formulářů](../forms/overview.md) | Nastavení formuláře a chování ukládání |
| [Audit Log](../core/audit.md) | Záznam změn modelů po úspěšné autorizaci |

## Multi-tenancy

Ve výchozím stavu vypnutá — většina aplikací má jednoho tenanta a scopovat je by
byla `WHERE` klauzule koupená za nic. Jakmile je zapnutá, je **striktní**.

Multi-tenant aplikace jsou tři kusy a každý má vlastní stránku:

| Kus | Co dělá | Kde |
| --- | --- | --- |
| Tenantová zóna | Dá firmu do URL, ověří proti ní člověka, vstoupí do ní a přenese ji do každého odkazu | [Tenancy](../panels/tenancy.md) |
| Data | Omezí každý model vlastněný tenantem na firmu, do které se vstoupilo — řádky, nebo vlastní databáze | tato sekce |
| Firmy | Registrace firmy, její profil, pozvánky a správa členů | [Firmy](../modules/tenants.md) |

Zóna a data stačí; modul firem jsou obrazovky, které by si aplikace jinak psala
sama.

```php
// config/wire-core.php
'tenancy' => [
    'enabled' => true,
    'column' => 'tenant_id',
    'isolation' => 'column',   // or a class implementing IsolatesTenants
],
```

**Aktuální tenant je ten, do kterého se vstoupilo** (viz
[níže](#vstup-do-tenanta)), a když se nevstoupilo nikam, žádný tenant není — se
zapnutou tenancy to znamená prázdnou stránku. Aplikace bez tenanta v URL —
třeba každý člověk v právě jedné firmě — odpoví jinak: naváže vlastní resolver,
který výchozí úplně nahradí:

```php
use NyonCode\WireCore\Core\Tenancy\Contracts\TenantResolver;

app()->bind(TenantResolver::class, fn () => new class implements TenantResolver {
    public function resolve(): int|string|null
    {
        return auth()->user()?->tenant_id;
    }
});
```

Pak označ modely, které tenantovi patří:

```php
use NyonCode\WireCore\Core\Tenancy\Concerns\BelongsToTenant;

class Invoice extends Model
{
    use BelongsToTenant;   // [tl! focus]
}
```

Zapíná se pro každý model zvlášť, protože framework nemůže vědět, které z vašich tabulek tenant
vlastní, a hádat by znamenalo hádat, kdo co smí vidět. Vlastní tabulky modulu si
označuje modul sám: soubory a složky knihovny médií jsou tenantem vlastněné
právě takto ([Média § Tenancy](../modules/media.md#tenancy)).

### Vstup do tenanta

`CurrentTenant` drží tenanta, ve kterém se pracuje, a výchozí resolver ho čte —
takže vstoupit do tenanta stačí k tomu, aby ho následoval každý scopovaný model.
Pro request to udělá middleware tenantové zóny; job, příkaz, seeder nebo test to
udělá přes `runAs()`:

```php
use NyonCode\WireCore\Core\Tenancy\Tenancy;

app(Tenancy::class)->runAs($company, function (Company $company) {
    Invoice::query()->where('due_at', '<', now())->each->remind();   // [tl! focus]
});
```

`runAs()` obnoví, co bylo aktuální předtím — jiného tenanta, nebo žádného —, i když
callback vyhodí výjimku, a vnořená volání se rozbalí v pořadí. Držitel je
**scoped**: request pod Octane i job ve frontě začínají bez tenanta, takže ten,
kdo zapomene vstoupit, neuvidí žádné řádky, a ne řádky předchozího jobu.

**Práce ve frontě si nese svého tenanta.** Job zařazený uvnitř tenanta si do
payloadu zapíše třídu a klíč tenanta a worker do něj před `handle()` vstoupí —
takže notifikace, export nebo import spuštěný v Acme poběží v Acme, na workeru,
který o requestu nic neví. Job zařazený mimo tenanta běží mimo něj a podle
fail-safe nevidí žádné řádky. Job, jehož tenant byl mezitím smazán, **selže**,
místo aby běžel v žádném. Job `sync` běží uvnitř requestu a vlastní tenant
requestu se mu po doběhnutí vrátí.

Funguje i `runAs($company, fn () => SendReport::dispatch())`. `dispatch()` vrací
`PendingDispatch`, který job zařadí, až zanikne, a vrácený z callbacku by zanikl
až po opuštění tenanta — proto ho `runAs()` zahodí ještě uvnitř, job se zařadí
v tenantovi a volání vrátí null.

Jak se tenanti od sebe oddělují, říká `isolation`. `column` — jedna databáze,
sloupec tenanta — je výchozí a nepotřebuje nic kromě tenanta samotného; třída
implementující `IsolatesTenants` (`enter(Model $tenant)`, `leave()`) je způsob, jak
připojit jinou strategii, mezi nimi databázi pro každého tenanta.

### Databáze pro každého tenanta

Když smlouva žádá oddělení tenantů něčím víc než klauzulí `WHERE`, nastavte
`isolation` na `database`. Každý tenant má pak vlastní databázi a hranicí je
připojení, ne sloupec:

```php
// config/wire-core.php
'tenancy' => [
    'enabled' => true,
    'isolation' => 'database',                                   // [tl! focus:start]
    'model' => App\Models\Company::class,
    'database' => [
        'connection' => 'tenant',                 // definované v config/database.php
        'name' => 'tenant_{key}',                 // {key}, {slug}; u SQLite cesta k souboru
        'admin_connection' => null,               // kdo spouští CREATE DATABASE
        'migrations' => 'database/migrations/tenant',
    ],                                                           // [tl! focus:end]
],
```

Modely tenanta použijí `BelongsToTenantDatabase` místo `BelongsToTenant` — bez
sloupce a bez scope; čtou se přes připojení `tenant`, které vstup do tenanta
nasměruje na jeho databázi. Firmy, uživatelé a kdo kam patří zůstávají na
vlastním připojení aplikace.

```bash
php artisan wire:tenants:create acme globex        # vytvořit a zmigrovat
php artisan wire:tenants:create --all --no-migrate
php artisan wire:tenants:migrate                   # každý tenant
php artisan wire:tenants:migrate --tenant=acme --fresh --seed
```

Databáze se vytváří přes schema builder administrativního připojení — `CREATE
DATABASE` na MySQL a PostgreSQL, prázdný soubor na SQLite —, takže uživatel toho
připojení na to musí mít právo. Bez vstupu do tenanta připojení `tenant`
nejmenuje žádnou databázi a **první dotaz vyhodí výjimku**: stejný směr jako
prázdný výsledek scope u sloupce, jen hlasitěji. Všechno ostatní — `runAs()`,
tenantová zóna, joby ve frontě — funguje pod oběma stejně.

### Fail-safe

**Zapnutá tenancy bez resolvovaného tenanta vrací nic, nikdy vše.**

To je celý bezpečnostní příběh v jedné větě. Každý běžný stav vyrobí null
tenanta — před přihlášením, na queue workeru, v konzolovém příkazu — takže scope,
který by null četl jako „bez omezení“, by každému z nich podal všechny řádky.
Místo toho omezí na `0 = 1`.

Záměrně to není ani `where tenant_id is null`: řádek, který nikdo nevlastní, by
pak viděli **všichni**, což je tentýž únik v jiném kabátě.

### Co je scopované

**Globální scope, ne plugin hook** — a ta volba je pointa. Hook pokryje jednu
čtecí cestu, a jen když je zrovna navázaný plugin manager. Globální scope pokryje
každý dotaz, který Eloquent postaví:

| | Scopované |
| --- | --- |
| `Invoice::query()`, výpis tabulky, relace | ano |
| `Invoice::find($id)` ve vašem vlastním controlleru | ano |
| `->update()` a `->delete()` | ano |
| Frontovaný job resolvující záznamy podle klíče | ano |
| `Invoice::create()` | připíše se aktuálnímu tenantovi |

Create bez resolvovaného tenanta **vyhodí výjimku** místo zápisu řádku s null
tenantem — takový řádek by pak byl neviditelný pro každý scopovaný dotaz, takže
by uživatelova práce byla pryč a nikdo by to neřekl. Explicitně nastavený sloupec
se nechá být, kvůli seederu nebo záměrnému přesunu mezi tenanty.

Sloupec je kvalifikovaný, protože scopovaný model se běžně joinuje a joinovaná
tabulka mívá vlastní `tenant_id`.

### Čtení napříč tenanty

```php
Invoice::acrossAllTenants()->count();
```

Záměrně upovídané a snadno greppovatelné: admin report nebo konzolový příkaz má
reálnou potřebu a revize musí najít každé místo, které si ji nárokovalo.

### Zdroj, na který Eloquent nedosáhne

Non-Eloquent `DataSource` — `CollectionDataSource`, zdroj nad API — nestaví
žádný Eloquent dotaz, takže na něj globální scope nedosáhne. Obalte ho:

```php
use NyonCode\WireCore\Core\Tenancy\TenantScopedDataSource;

$source = new TenantScopedDataSource(new CollectionDataSource($rows), app(Tenancy::class));
```

Omezuje **plán**, ne řádky, které se vrátí — a právě proto je bezpečný na všech
metodách, ne jen na té, která řádky vrací: `count()` a `paginate()` odpovídá
zdroj, aniž by řádky vůbec vydal, a zdroj, který ten filtr neumí, ho hlasitě
odmítne (`UnsupportedQueryAspectException`) místo aby vrátil řádky, které nikdo
neomezil.

`resolveRecord()` bere klíč, ne plán, takže tam se záznam načte a zkontroluje —
bez toho se tenant dostane na cizí řádek tím, že si do URL napíše jeho id.

Fail-safe je tentýž, jaký má `TenantScope`: tenancy zapnutá a žádný tenant
rozpoznaný znamená **nic**. Vypnutá tenancy deleguje beze změny, takže obalení
zdroje jednotenantovou aplikaci nic nestojí.

Třetím argumentem předáte sloupec tam, kde si ho zdroj pojmenoval jinak než
konfigurace.
