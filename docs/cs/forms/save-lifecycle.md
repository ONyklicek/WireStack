---
order: 30
summary: Devět kroků mezi `save()` a uloženým záznamem a hook, který sedí u každého z nich.
---

# Životní cyklus ukládání

Metoda `Form::save()` vykonává striktní 9-krokovou pipeline. Každý krok je jasně definovaný s hooky pro přizpůsobení.

Tato stránka popisuje, co se stane při uložení formuláře.

---

## Přehled pipeline

```
Form::save()
│
├── 1. VALIDACE
│   ├── Posbírat pravidla z polí, která uživatel vidí (skrytá se přeskočí)
│   ├── Sloučit pravidla na úrovni formuláře
│   ├── Projít přes ValidationPipeline
│   ├── Při selhání vyhodit ValidationException ← STOP
│   └── Zahodit, co uživatel nemohl upravit: skryté, disabled, read-only
│
├── 2. MUTACE
│   ├── mutateDataBeforeSave(Closure $fn)
│   │   Transformovat zvalidovaná data před perzistencí
│   └── Vlastní dehydratace každého pole, pak jeho dehydrateStateUsing(Closure $fn)
│
├── 3. PLUGIN HOOK: form.saving
│   └── Pluginy mohou prohlédnout nebo upravit $data
│
├── 4. BEFORE SAVE
│   └── beforeSave(Closure $fn)
│       Void hook — side efekty, externí volání
│
├── 5–7 běží v JEDNÉ DATABÁZOVÉ TRANSAKCI (při selhání se uložené soubory smažou)
│
├── 5. PERZISTENCE
│   ├── Zahodit, co není sloupec: dehydrated(false), relace, morph dvojice
│   ├── Výchozí: Model::create($data) nebo $model->update($data)
│   └── Vlastní: using(Closure $fn)
│
├── 6. ULOŽENÍ RELACÍ
│   └── RelationshipSaveHandler kaskáduje Repeater data do relací modelu
│
├── 7. AFTER SAVE
│   └── afterSave(Closure $fn)
│       Void hook — side efekty, vyčištění cache, události
│
├── 8. PLUGIN HOOK: form.saved
│   └── Pluginy pozorují uložený $record
│
└── 9. NOTIFIKACE
    ├── Odeslat úspěšnou notifikaci přes Notifications modul
    └── Přeskočit při disableSuccessNotification()
```

---

## Krok 1: Validace

Posbírá pravidla ze všech field komponent a zvaliduje aktuální stav.

```php
// Automatické v save()
// Lze také zavolat samostatně:
$data = $form->validate();
```

Pokud validace selže, vyhodí se `Illuminate\Validation\ValidationException`. Kroky 2-9 se úplně přeskočí.

Detaily o pravidlech polí, vlastních zprávách a ValidationPipeline viz [Validace](validation.md).

---

## Krok 2: Mutace dat

Transformujte zvalidovaná data, než se dostanou k modelu:

```php
$form->mutateDataBeforeSave(function (array $data): array {
    // Slugify titulku
    $data['slug'] = Str::slug($data['title']);

    // Odstranit dočasná pole
    unset($data['agree_to_terms']);

    // Zašifrovat citlivá data
    $data['ssn'] = encrypt($data['ssn']);

    return $data; // MUSÍ vrátit pole
});
```

Closura dostane pole zvalidovaných dat a **musí** vrátit upravené pole.

### Více mutací

```php
$form
    ->mutateDataBeforeSave(fn (array $data) => array_merge($data, [
        'updated_by' => auth()->id(),
    ]));
```

---

## Opačný směr: form.filling

Tahle stránka je cesta *ven*. Cesta dovnitř má svůj vlastní hook: `Form::fill()`
dispatchuje [`form.filling`](../core/plugins/hooks.md), takže nainstalovaný
balíček může změnit, s čím pole přijde — protějšek kroku `form.saving` níže.

```php
$manager->hook(Hook::FormFilling, function (FormFillingPayload $payload) {
    $payload->data['currency'] ??= auth()->user()->currency;   // [tl! focus]

    return $payload;
}, for: Invoice::class);
```

Vědomě se **nedispatchuje** z `getInitialState()`: to odpovídá na otázku, co
potřebuje ovládací prvek, než se cokoli naváže, a edit stránka volá obojí — hook
na obou by se spustil dvakrát na stránku.

---

## Krok 3: Plugin hook — form.saving

Vystřelí automaticky, když jsou registrované pluginy přes `PluginManager`. Pluginy mohou prohlédnout nebo upravit `$data` před perzistencí. Uživatelský kód s tímto krokem přímo neinteraguje.

---

## Krok 4: Before save

Void hook, který běží po mutaci, ale před perzistencí:

```php
$form->beforeSave(function (array $data): void {
    // Ověřit dostupnost externí služby
    if (! ExternalApi::isAvailable()) {
        throw new \RuntimeException('External service is down');
    }

    // Odeslat pre-save událost
    event(new UserSaving($data));
});
```

Closura dostane zmutovaná data, ale **nevrací** je.

Pokud tento hook vyhodí výjimku, perzistence (krok 5) se přeskočí.

---

## Krok 5: Perzistence

### Výchozí chování

Logika perzistence závisí na režimu modelu:

```php
// Create mód — model je řetězec třídy
$form->model(User::class);
// → User::create($data)

// Edit mód — model je instance
$form->model($user);
// → $user->update($data)
```

<a id="custom-persistence"></a>
### Co se zapíše do záznamu

Mezi zvalidovanými daty a zápisem každé pole říká, jestli je jeho hodnota vůbec
sloupec a jaká ta hodnota má být. Dva háčky, oba na libovolném poli:

```php
TextInput::make('password_confirmation')->dehydrated(false);
TextInput::make('password')->dehydrateStateUsing(fn (string $state) => Hash::make($state));
```

- **`dehydrated(false)`** nechá klíč mimo zápis. Pole s pravidlem a bez sloupce
  za sebou — potvrzení hesla, přepínač „stejné jako fakturační adresa“, hodnota,
  která jen řídí sousední pole — by se jinak nastavilo jako atribut a selhalo na
  chybějícím sloupci.
- **`dehydrateStateUsing()`** nahradí hodnotu na cestě ven. Dostane `$state` a
  záznam (`null` v režimu vytváření).

Pořadí je pevné a záleží na něm: nejdřív hodnotu tvaruje typ pole — `FileUpload`
přesune dočasný upload do trvalého úložiště, `DateTimePicker` aplikuje svůj
formát a časovou zónu — a vaše callback pak vidí ten výsledek, ne surovou
hodnotu z prohlížeče. Oba háčky platí i pro pole uvnitř `Repeateru`, pro každou
položku.

Podmínka může být Closure nad živým stavem sousedních polí, vyhodnocená při
uložení:

```php
Toggle::make('has_nickname'),
TextInput::make('nickname')->dehydrated(fn (callable $get) => (bool) $get('has_nickname')),
```

Některá pole si na tuhle otázku odpovídají sama, protože jejich název od začátku
není sloupec: `Repeater` nebo `Tags` navázané přes `->relationship()` a
`MorphToSelect` (jehož hodnotou je dvojice `{name}_type` / `{name}_id`). Z
rodičovského zápisu vypadnou a jdou vlastní cestou — není co nastavovat. Dvojice
`MorphToSelect` se po cestě kontroluje: typ, který pole nedeklaruje, nebo záznam,
který scoped dotaz daného typu nevrátí, uložení shodí validační chybou místo
zápisu.

Všechno vypadává **až u zápisu**. `mutateDataBeforeSave()`, hook `form.saving`
i `beforeSave()` pořád vidí kompletní pole dat a stejně tak kaskáda relací
v kroku 6. Jedinou výjimkou je pole, které uživatel nemohl upravit, viz níže: jeho
hodnota z prohlížeče se tak daleko vůbec nedostane.

<a id="fields-the-user-could-not-edit"></a>
### Pole, která uživatel nemohl upravit

Každá hodnota, kterou uložení čte, přišla zpátky z prohlížeče, a prohlížeč umí
poslat hodnotu pro jakýkoli klíč — disabled input, read-only input, pole, které
mu nikdy nebylo ukázáno. Vykreslit pole jako disabled nebo ho na stránce
vynechat je slib daný v markupu; uložení je místo, kde ho server dodrží. Hned po
validaci, před krokem 2, formulář roztřídí pole podle toho, co s nimi uživatel
mohl dělat:

| Pole je | Validuje se | Zapíše se |
|---------|-------------|-----------|
| Zobrazené a upravitelné | ano | hodnota z prohlížeče |
| Skryté — `hidden()`, `visible(false)`, `visibleWhen()`, které neplatí, nebo skrytý layout kolem něj | ne | nic; záznam si ponechá svou hodnotu |
| Disabled nebo `readOnly()` — samo, přes disabled layout nebo disabled formulář | ano | při úpravě nic, záznam si ponechá svou hodnotu; při vytvoření vlastní `->default()` pole |
| Disabled nebo read-only s explicitním `->dehydrated()` | ano | hodnota z prohlížeče |

Podvržený request tak už nenastaví sloupec, který formulář jen zobrazuje — ani
takový, který je v `$guarded` modelu, protože uložení nastavuje atributy jeden po
druhém.

**Allow-list tvoří pole formuláře, ne `$fillable`.** K záznamu dojdou validovaná
data a validace vrací jen klíče, které nějaké pole deklaruje: klíč, který do stavu
přidá prohlížeč (`data.is_admin`), se nikdy nezapíše, ať model nechává fillable
cokoli. `$fillable` / `$guarded` modelu se proto neptá — deklarované pole se
zapíše i u modelu bez jakéhokoli `$fillable`. Ochrana proti mass assignmentu hlídá
pole requestu předané do `fill()`; formulář request modelu nikdy nepředává. Co
přidá váš vlastní serverový kód — `mutateDataBeforeSave()`, hook `form.saving` —
je vaše a zapíše se tak, jak je. Modal panelové `ManagePage` se řídí stejným
pravidlem. `BulkEditAction` zapisuje stejná pole jako formulář a navíc se ptá
modelu: záznam, který změněný atribut chrání, se přeskočí a započítá.

**Hodnota nastavená na serveru potřebuje `->dehydrated()`.** Disabled pole, které
sousední pole plní přes `$set` (spočtený součet, slug, dohledaná cena), je přesně
to, co tohle pravidlo zahodí. Řekněte, že zapsat ji je vaše věc:

```php
TextInput::make('total')
    ->disabled()
    ->dehydrated(); // zapíše se, i když je disabled — a prohlížeč ji může změnit taky
```

Je to vědomý obchod: pole se pořád kreslí jako disabled, ale jeho hodnota přijde
z prohlížeče jako u každého jiného. Validujte ji stejně jako u upravitelného
pole — nebo ji spočtěte znovu v `mutateDataBeforeSave()` a pole nechte bez
dehydratace. `Repeater` má stejnou volbu; bez ní se řádky disabled repeateru
z prohlížeče nepřebírají.

Několik dalších důsledků stejného pravidla:

- **`Hidden` je výjimka.** Z principu se nikdy nezobrazuje, jeho hodnota se plní
  a zapisuje záměrně a jeho pravidla jsou to jediné, co stojí mezi záznamem a
  tím, co přišlo zpátky. Validuje se a zapisuje jako dřív.
- **`disabled()` layoutu se propisuje dovnitř.** `Section::make('Billing')->disabled()`
  vypne každé pole uvnitř (sekce vlastní input nemá) a disabled `Repeater` vypne
  inputy každého řádku.
- **Skrytý nebo disabled relační repeater nechá své řádky být.** Dřív se
  synchronizoval na cokoli, co přišlo zpátky, takže prázdné pole smazalo všechny
  podřízené řádky. Zobrazený upravitelný repeater, který uživatel vyprázdnil,
  je smaže pořád.
- **Nový záznam dostane výchozí hodnoty, které formulář ukázal.** `->default()`
  zamčeného pole se čte ze schématu, ne ze stavu, který ho nesl.

`Form::writableData()` uplatní stejné pravidlo mimo `save()`, pro akci, která data
formuláře zapisuje sama. Jsou-li data pro nový záznam, předejte `creating: true`,
aby zamčené pole dostalo svou výchozí hodnotu místo toho, aby vypadlo:

```php
Action::make('create')
    ->form(fn (): Form => $this->orderForm())
    ->action(fn (array $data) => Order::query()->create(
        $this->orderForm()->writableData($data, creating: true),
    ));
```

### Stejné transformace v action modalu

Stav formuláře odchází dvěma dveřmi. `save()` ho zapíše do záznamu;
[akce](../core/actions/index.md) s `->form()` ho místo toho předá callbacku:

```php
Action::make('publish')
    ->form([
        Select::make('status')->options(Status::class)->placeholder('None'),
        TextInput::make('price')->numeric(),
        DateTimePicker::make('published_at'),
    ])
    ->action(fn (array $data) => $record->update($data)); // [tl! focus]
```

Obojí dveře aplikují stejnou dehydrataci, takže `$data` tady drží přesně to, co
by zapsalo uložení: `null` za vymazaný select i vyprázdněné číselné pole, storage
formát a časovou zónu u data, uloženou cestu u uploadu a nakonec váš vlastní
`dehydrateStateUsing()`. Kroky wizardu sdílejí jeden data bag a dehydratuje se
každý z nich — ne jen ten, který je při odeslání na obrazovce.

Proběhne to jednou, v místě předání, a až po validaci. Živý stav, na který je
modal navázaný, si drží syrovou hodnotu — pole se pod otevřeným modalem nehne a
opakované odeslání dehydratuje ze stejného výchozího bodu, ne z už
transformovaného.

Totéž platí pro třetí dveře — [halt](../core/actions/lifecycle.md#halt-vykonavani), který
nese formulář: potvrzením se akce vykoná znovu a hodnoty, které halt posbíral,
dehydratují pole jeho vlastního formuláře. Klíče, které si halt přinesl z prvního
pokusu, zůstanou nedotčené — halt formuláři patří jen to, co sám deklaruje.

### Vlastní perzistence

Přepište výchozí pomocí `using()`:

```php
$form->using(function (array $data): mixed {
    // Vytvořit
    $user = User::create($data);
    $user->assignRole($data['role']);
    return $user;
});
```

Callback `using()` nahrazuje celou výchozí create/update logiku. Dostane `$data` (pole zmutovaných dat). Návratová hodnota se stane výsledkem `save()`.

**Relační repeatery a `using()`.** `$data` obsahuje hodnotu každého pole, **včetně relačních `Repeater` polí** (např. klíč `children` pro `Repeater::make('children')->relationship('children')`). Výchozí cesta perzistence tyto klíče před zápisem rodiče odstraní; `using()` ne. Takže:

- **Neprovádějte** hromadné přiřazení celého `$data` — `User::create($data)` by se pokusil zapsat `children` jako sloupec. Přiřaďte jen vlastní atributy rodiče.
- **Vraťte uložený `Model`** a kaskáda relací (krok 6) stále poběží a uloží za vás řádky repeateru do relace:

```php
$form->using(fn (array $data) => User::create(['name' => $data['name']]));
// → řádky children repeateru se nakaskádují na $user->children()
```

- Vraťte **cokoli jiného než `Model`** (id, DTO, výsledek příkazu) a kaskáda se přeskočí — váš callback vlastní perzistenci úplně, včetně relací.

### Žádný model

Pokud je nastaveno `model(null)` a není poskytnut callback `using()`, `save()` vyhodí `InvalidArgumentException`.

<a id="one-transaction"></a>
### Jedna transakce

Kroky 5 až 7 běží jako jeden celek. Záznam, jeho relační řádky, pole, která se
ukládají sama proti němu (například `Tags` navázané na relaci), a váš
`afterSave()` běží v jedné databázové transakci na vlastním spojení záznamu —
spojení modelu, nebo výchozím, když model není. Callback `using()` běží uvnitř
také.

Když cokoli uvnitř vyhodí výjimku, nic se necommitne: žádný upravený rodič s
neuloženými potomky, žádný nový záznam bez řádků, které k němu patří. Soubory,
které `FileUpload` pro toto uložení v kroku 2 uložil, se znovu smažou, protože na
ně žádný záznam nikdy nebude ukazovat; soubor ponechaný z dřívějšího uložení se
nedotkne. Cestu, kterou zvolil callback `storeFileUsing()`, uklízí ten callback.

Práce, kterou dáte do `afterSave()`, je tedy součástí uložení: vyhoďte tam výjimku
a záznam se vrátí s ní. Práce, která nemá držet transakci otevřenou — e-mail,
HTTP volání — patří až za návrat ze `save()`, do jobu ve frontě nebo za
`DB::afterCommit()`.

<a id="optimistic-locking"></a>
### Optimistic locking

Souběžné editace se mohou tiše navzájem přepsat: dva uživatelé otevřou stejný záznam, oba uloží a druhý zápis přepíše první. Zapněte kontrolu verze pomocí `optimisticLock()`:

```php
$form->model($order)->optimisticLock();          // výchozí sloupec 'updated_at'
$form->model($order)->optimisticLock('version'); // nebo libovolný integer/version sloupec
```

Když je zapnuto, hodnota lock sloupce se zachytí při naplnění formuláře ze záznamu a nese se přes Livewire round trip. Při uložení se **znovu načte aktuální databázová hodnota** — uvnitř transakce uložení, pod `lockForUpdate()`, takže dvě uložení téhož záznamu nemohou kontrolou projít obě; pokud už neodpovídá zachycené baseline — někdo jiný záznam mezitím uložil nebo smazal — uložení se přeruší s `NyonCode\WireForms\Forms\Runtime\StaleModelException` a konfliktní notifikací (`wire-forms::messages.stale`), přičemž novější data zůstanou nedotčená.

- Opt-in a zpětně kompatibilní — bez `optimisticLock()` se nic nemění.
- Běží jen v režimu **update** (existující model).
- Nastavte `->model($record)` **před** `->fill()`, aby se baseline mohla zachytit; pokud baseline chybí, kontrola selže open (uložení nezablokuje).
- **Úspěšné uložení se stává novou baseline.** Sloupec se po zápisu znovu přečte z databáze, takže stránka, která na záznamu zůstane — panelová stránka úprav ano — porovnává další uložení s tím, co zapsalo toto, ne s verzí, se kterou se otevřela. Dřív druhé uložení hlásilo uživatelovo vlastní první uložení jako konflikt.
- **V Livewire komponentě s `WithForms` je konflikt chyba formuláře, ne chyba serveru.** Uložení se vrátilo a odeslalo notifikaci; hook komponenty `exceptionWithForms()` pak dá `wire-forms::messages.stale` na state path formuláře (`data` na panelové stránce; u formuláře bez něj jméno formuláře, jinak `form`) a výjimku tam zastaví. Stránka si ponechá, co uživatel napsal, takže to jde před znovunačtením zkopírovat. V testu to ověříte přes `->assertHasErrors(['data'])`.
- Odchyťte `StaleModelException`, pokud chcete konflikt řešit sami (např. znovu načíst a znovu předložit formulář) — host, který ji odchytí, se k hooku nedostane:

```php
use NyonCode\WireForms\Forms\Runtime\StaleModelException;

try {
    $this->form->save();
} catch (StaleModelException $e) {
    // $e->model, $e->lockColumn — znovu načíst a nechat uživatele zkusit znovu
}
```

Zámek je vypnutý, dokud o něj formulář nepožádá — i na panelové stránce úprav — takže
dva lidé ukládající jeden záznam jinak zapisují „poslední vyhrává“. Zapněte ho ve
`form()` resource u každého záznamu, který lidé upravují současně (faktura, objednávka,
ceník). Bez přesného sloupce verze se výchozí `updated_at` porovnává na sekundu přesně, takže
dvě uložení během jedné sekundy nejdou rozlišit; tam, kde na tom záleží, dejte modelu
[`HasLockVersion`](../table/columns/editing.md#presne-verze-s-haslockversion) a
zamykejte na jeho sloupci — `->optimisticLock('lock_version')`. Řádky relačního
repeateru se porovnávají celým razítkem `RecordVersion`, které ho už obsahuje.

---

## Krok 6: Uložení relací

Po perzistenci modelu `RelationshipSaveHandler` nakaskáduje data Repeater polí do relací modelu. Tento krok běží jen když je výsledek perzistence instance Eloquent `Model` — což zahrnuje `Model` vrácený z vlastního callbacku `using()` (viz [Vlastní perzistence](#vlastni-perzistence)).

Uživatelský kód s tímto krokem přímo neinteraguje; řeší se automaticky pro Repeater pole s nakonfigurovaným `->relationship()`.

<a id="when-someone-else-changed-the-rows"></a>
### Když řádky mezitím změnil někdo jiný

Řádky téhož záznamu mohou mít otevřené dva lidé. Mezi naplněním tohoto formuláře
a jeho uložením mohl ten druhý řádek smazat, přidat nebo upravit. Z odeslaného
seznamu nejde poznat, které jeho mezery způsobil tento uživatel, proto si
formulář pamatuje, čím byl naplněn: když se plní z uloženého záznamu
(`->model($record)` před `->fill()`), klíče řádků každého relačního repeateru se
nesou ve stavu formuláře pod `_relationshipBaseline`, vedle lock sloupce. Při
uložení se uvnitř transakce uložení jednou načtou aktuální řádky relace pod
`lockForUpdate()` a odeslaný seznam se porovná s oběma:

- **Odeslaný řádek, jehož klíč relace už nemá, se odmítne.** Byl smazán po
  otevření formuláře — nebo klíč nikdy nepatřil tomuto záznamu — a jeho nové
  vytvoření by smazání potichu vrátilo. Uložení skončí `StaleModelException`
  (její `relation` jmenuje relaci repeateru, `lockColumn` sloupec klíče řádku).
  Nový řádek klíč nemá a vytvoří se jako dřív; `cloneable()` klíč z kopie
  odstraňuje právě proto. Klíč je int nebo neprázdný řetězec; žádný klíč je
  `null` nebo `''`; řádek s čímkoli jiným (`false`, pole, `' '`) se odmítne už při
  validaci, takže žádný krok uložení ho nemůže číst jako nový, zatímco jiný jako
  existující.
- **Odebrat jde jen řádky, kterými byl formulář naplněn.** Řádek, který mezitím
  přidal někdo jiný, v baseline není, a tak zůstane. Repeater nad `BelongsToMany`
  odpojuje stejně: `sync()` bez odpojování, pak `detach()` toho, co tento
  uživatel odebral.
- **S `optimisticLock()` se odmítne i upravený řádek.** Baseline pak drží i verzi
  každého řádku (`updated_at`, nebo vedle něj přesnou verzi z `HasLockVersion` —
  stejné razítko, jaké porovnává inline buňka tabulky), a řádek, který toto
  uložení zapisuje nebo odebírá, ji musí pořád nést. Bez zámku se řádek upravený
  jinde přepíše hodnotami tohoto formuláře, jako vždy.

Po úspěšném uložení formulář drží klíče řádků, které vytvořil, a baseline si
vezme znovu, takže stránka úprav, která zůstane otevřená, může uložit podruhé,
aniž by nové řádky vytvořila dvakrát. Formulář naplněný dřív, než dostal model,
baseline nemá; pak se odeslaný seznam bere jako celá relace a každý neuvedený
řádek se odebere, jako dřív.

```php
$form
    ->model($order)              // před fill(): baseline potřebuje záznam
    ->optimisticLock()           // objednávka i každý její řádek
    ->schema([
        Repeater::make('lines')->relationship('lines')->schema([
            TextInput::make('label')->required(),
        ]),
    ])
    ->fill(['lines' => $order->lines->map->only('id', 'label')->all()]);
```

---

## Krok 7: After save

Void hook, který běží po úspěšné perzistenci:

```php
$form->afterSave(function (mixed $record): void {
    // $record je vytvořený/aktualizovaný Model (nebo návratová hodnota using())
    Cache::forget("user:{$record->id}");

    // Odeslat událost
    event(new UserSaved($record));

    // Odeslat notifikaci
    $record->notify(new WelcomeNotification());
});
```

Dostane `$record` — návratovou hodnotu kroku perzistence (typicky instanci Modelu).

---

## Krok 8: Plugin hook — form.saved

Vystřelí po `afterSave`, aby pluginy mohly pozorovat uložený záznam. Uživatelský kód s tímto krokem přímo neinteraguje.

---

## Krok 9: Notifikace

Odešle úspěšnou notifikaci přes Notifications modul:

```php
// Vlastní zpráva
$form->successMessage('User saved successfully!');

// Vypnout úplně
$form->disableSuccessNotification();
```

Notifikace se odešle přes `NotificationManager` s aktivním driverem (session, Livewire, Flasher atd.).

Tento krok vystřelí jen když:
1. Notifications modul je dostupný (kontrola `app()->bound()`)
2. `disableSuccessNotification()` NEBYLO zavoláno
3. Uložení proběhlo bez výjimek

---

## Kompletní příklad

```php
class EditUser extends Component
{
    use WithForms;

    public User $user;
    public array $data = [];

    public function mount(User $user): void
    {
        $this->user = $user;
        $this->form->fill($user->toArray());
    }

    public function form(Form $form): Form
    {
        return $form
            ->statePath('data')
            ->model($this->user)
            ->schema([
                TextInput::make('name')->required()->maxLength(255),
                TextInput::make('email')->email()->required(),
                Select::make('role')
                    ->options(['admin' => 'Admin', 'editor' => 'Editor'])
                    ->required(),
                Toggle::make('active'),
            ])
            ->mutateDataBeforeSave(function (array $data): array { // [tl! focus:start]
                $data['updated_by'] = auth()->id();
                return $data;
            })
            ->beforeSave(function (array $data): void {
                Log::info('Updating user', ['id' => $this->user->id]);
            })
            ->afterSave(function (mixed $record): void {
                Cache::forget("user:{$record->id}");
                event(new UserUpdated($record));
            })
            ->successMessage('User updated.'); // [tl! focus:end]
    }

    public function save(): void
    {
        $this->form->save();
        $this->redirect(route('users.index'));
    }
}
```

---

## Ošetření chyb

| Výjimka | Kdy | Efekt |
|-----------|------|--------|
| `ValidationException` | Krok 1 selže | Kroky 2-9 přeskočeny, chyby zobrazeny v UI |
| Jakýkoli `Throwable` | Kroky 2-8 vyhodí | Pipeline se přeruší, žádná notifikace; co zapsaly kroky 5-7, se vrátí a soubory uložené pro toto uložení se smažou |
| `InvalidArgumentException` | Žádný model + žádný `using()` | Krok 5 selže |

Zápis už jednou transakcí je — viz [Jedna transakce](#jedna-transakce). Vlastní
transakce kolem `save()` funguje dál: Laravel ji vnoří jako savepoint a o tom, co
se commitne, rozhoduje ta vnější.
