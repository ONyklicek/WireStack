---
summary: Rozbalovací seznam nad statickými nebo dotazovanými možnostmi, s hledáním na serveru, vícenásobným výběrem a založením nové položky.
---

# Select

Rozbalovací seznam se statickými nebo dynamickými možnostmi, hledáním a vícenásobným výběrem.

```php
use NyonCode\WireForms\Components\Select;
```

> **Mobil.** Rozbalovací/hledací panel se otevře jako bottom sheet pod
> nakonfigurovaným breakpointem (searchable selecty zůstanou plovoucím panelem ve výchozím stavu,
> aby vyhledávací pole zůstalo použitelné). Přepište u jednotlivých polí pomocí `->sheetOnMobile()` /
> `->mobileBreakpoint('md')` — viz [mobilní prezentace](../../start/configuration.md#mobil).

## Základní použití

```php
Select::make('role')
    ->label('Workspace role')
    ->helperText('Controls what this member can access.')
    ->options([
        'admin' => 'Administrator',
        'manager' => 'Manager',
        'editor' => 'Editor',
        'viewer' => 'Viewer',
    ])
```

<!-- preview: field-select -->

## Dynamické možnosti

```php
Select::make('category_id')
    ->options(fn () => Category::pluck('name', 'id')->toArray())
    ->placeholder('Choose category')
```

<a id="enum-options"></a>
## Možnosti z enumu

Předejte třídu PHP enumu přímo místo pole — case se rozvinou na
mapu `value => label`. Klíč je backing hodnota (nebo název case pro unit enumy)
a popisek pochází z `getLabel()` enumu, když implementuje kontrakt
`Foundation\Contracts\Enum\HasLabel`, s fallbackem na headline z názvu case.

```php
use NyonCode\WireCore\Foundation\Contracts\Enum\HasLabel;

enum Status: string implements HasLabel
{
    case Draft = 'draft';
    case Published = 'published';

    public function getLabel(): ?string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Published => 'Published',
        };
    }
}

Select::make('status')->options(Status::class)
// → ['draft' => 'Draft', 'published' => 'Published']
```

Enum bez `HasLabel` stále funguje — z názvu case se udělá headline pro popisek
(`LowPriority` → `Low Priority`). Closura vracející třídu enumu se rozvine také.

**Automatická validace.** `Select` (nebo [`Radio`](radio.md), [`CheckboxList`](checkbox-list.md))
přijme jen hodnotu, kterou nabízí, aniž byste seznam museli uvádět znovu — podvržený požadavek
neuloží hodnotu, kterou pole nikdy neukázalo. Jak se kontroluje který druh seznamu možností
a jak kontrolu vypnout, viz [Validace](#validace).

> Stejná zkratka `->options(Enum::class)` funguje na [`Radio`](radio.md),
> [`CheckboxList`](checkbox-list.md), table `SelectColumn` a table
> [`SelectFilter`](../../table/filters/index.md).

<a id="searchable"></a>
## Zrušení výběru

Zvolení prázdné (placeholder) položky uloží **null**, ne prázdný řetězec — což
je podstatné hlavně u sloupce castovaného na enum, kde `''` není platná hodnota
a cast by při ukládání vyhodil chybu:

```php
Select::make('status')
    ->options(Status::class)      // sloupec castovaný na enum
    ->placeholder('Bez stavu')    // zvolením se uloží null
```

Vícenásobný výběr to nemění: jeho prázdný stav je `[]`, což cast na pole uloží
tak, jak je.

## Vyhledávatelné

```php
Select::make('user_id')
    ->options(fn () => User::pluck('name', 'id')->toArray())
    ->searchable()
    ->noSearchResultsMessage('No users found')
    ->searchPrompt('Type to search...')
    ->loadingMessage('Loading...')
```

Hledání čte u každé možnosti její popisek, její [popis](#popisy) i nadpis její
[skupiny](#seskupene-moznosti), slovo po slově, bez ohledu na velikost písmen a
diakritiku: `users` nechá celou skupinu Users a `users impersonate` jediný řádek
v ní. [Remote hledání](#remote-hledani) odpovídá jen váš callback.

## Seskupené možnosti

Položka `options()`, jejíž hodnota je sama mapa, je skupina: klíč je nadpis a
její položky jsou možnosti pod ním.

```php
Select::make('permissions')
    ->multiple()
    ->searchable()
    ->options([
        'Invoices' => ['invoices.view' => 'View invoices', 'invoices.create' => 'Create invoices'],
        'Users'    => ['users.view' => 'View users', 'users.impersonate' => 'Impersonate'],
    ])
```

Combobox vykreslí každý nadpis nad jeho možnostmi a klávesnice ho přeskočí.
Dotykový seznam na telefonu kreslí tytéž nadpisy a nativní `<select>` prohlížeče
`<optgroup>`. Seskupená možnost se nabízí a validuje stejně jako neseskupená;
`getOptions()` vrátí všechny možnosti v jedné ploché mapě. Stejný tvar čte
[`CheckboxList`](checkbox-list.md#seskupene-moznosti).

Možnosti bez skupiny dejte před skupiny: ta za skupinou se vykreslí pod jejím
nadpisem.

## Popisy

```php
Select::make('permissions')
    ->multiple()
    ->options([...])
    ->descriptions([
        'users.impersonate' => 'Sign in as another user.',
    ])
```

`descriptions()` bere mapu `value => text`, nebo Closure, která ji vrátí, a dá
text pod popisek možnosti v comboboxu a v dotykovém seznamu. Nativní `<select>`
prohlížeče na něj nemá místo a ukáže jen popisky. Je to stejná metoda jako u
[`Radio`](radio.md#popisy) a [`CheckboxList`](checkbox-list.md).

[Remote hledání](#remote-hledani) nekreslí nadpisy ani popisy: jeho seznam je
to, co callback odpověděl na hledaný výraz.

## Remote hledání

Místo filtrování přednačteného seznamu v prohlížeči resolvujte shody na
serveru, jak uživatel píše:

```php
Select::make('author_id')
    ->getSearchResultsUsing(fn (string $search) =>
        User::where('name', 'like', "%{$search}%")->limit(50)->pluck('name', 'id')->all()
    )
    ->getOptionLabelUsing(fn ($value) => User::find($value)?->name)
```

- `getSearchResultsUsing()` implikuje `searchable()` a vrací mapu `value => label`.
- `getOptionLabelUsing()` (single) / `getOptionLabelsUsing()` (multiple) resolvují
  popisek nebo popisky pro aktuální výběr, takže trigger zůstane čitelný i když
  vybraná možnost nebyla nikdy přednačtená.
- `preload()` pošle možnosti už s renderem místo čekání na první stisk klávesy.
  S vlastním search callbackem to znamená spustit ho s prázdným výrazem: tento
  základ je seznamem, dokud se nic nepíše — callback tedy může na prázdný výraz
  odpovědět užším výběrem (nejpoužívanější, nejnovější) — a napsaný výraz vypíše
  jen shody ze serveru, nikdy nad nimi ten základ. ([`BelongsToSelect`](belongs-to-select.md),
  který hledá sám, místo toho pošle celý svůj zúžený seznam.) Zpětně ho přečtete
  přes `isPreloaded()`.

Hostitel musí vystavit search endpoint — jakákoli `WithForms` komponenta nebo table
action modal to dělá. [`BelongsToSelect`](belongs-to-select.md) dostane remote hledání
řízené relací automaticky.

Endpoint odpoví jen pro select, který uživatel vidí a smí upravit, a jen pro ten,
který opravdu hledá na serveru — skrytý, disabled, přednačtený nebo nativní select
žádné hledání neobslouží.

Server nikdy neviděl celý seznam, takže se při odeslání zeptá callbacku popisku:
hodnota, kterou `getOptionLabelUsing()` (nebo u `multiple()` `getOptionLabelsUsing()`)
převede na popisek, je platná; hodnota, pro kterou vrátí `null`, ne. Zužte ten
callback stejně jako hledání a klíč z jiného tenantu validací neprojde. Remote
select **bez** callbacku popisku nemůže ověřit nic, co nevypsal, takže takovou
hodnotu odmítne; přidejte callback, nebo kontrolu vypněte přes `allowAnyValue()`.
[`BelongsToSelect`](belongs-to-select.md) místo toho kontroluje svůj zúžený dotaz
na relaci a nepotřebuje ani jedno.

<a id="create--edit-options"></a>
## Vytvoření a úprava možností

Nechte uživatele vytvořit novou možnost — nebo upravit vybranou — z modalu bez
opuštění formuláře:

```php
Select::make('category_id')
    ->options(fn () => Category::pluck('name', 'id')->all())
    ->createOptionForm([
        TextInput::make('name')->required(),
    ])
    ->createOptionUsing(fn (array $data) => Category::create($data)->getKey())
    ->editOptionForm([
        TextInput::make('name')->required(),
    ])
    ->fillEditOptionUsing(fn ($value) => Category::query()->visibleTo(auth()->user())->findOrFail($value)->only('name'))
    ->updateOptionUsing(fn ($value, array $data) => Category::query()->visibleTo(auth()->user())->findOrFail($value)->update($data))
```

Možnost načítejte a zapisujte přes stejný scope, ze kterého pocházejí možnosti
(tady scope `visibleTo()` na modelu), ne přes holé `find()`: vybraná hodnota se
vrací z prohlížeče.

Prvek „+ Create“ (a pro vybranou hodnotu „Edit“) se objeví v patičce panelu comboboxu
a otevře izolovaný modal. Validace drží modal otevřený s
chybami; při úspěchu se nová hodnota vybere (přidá u multi-selectu).

- `createOptionUsing()` vrací hodnotu nové možnosti — skalární klíč nebo model,
  jehož klíč se použije. Tato hodnota při odeslání projde validací, i když ji
  seznam možností neobsahuje: hostitel si na serveru pamatuje, které hodnoty
  vytvořil jeho modal možnosti.
- Editace cílí na jedinou vybranou možnost, takže není dostupná na `multiple()`.
- Funguje v samostatných `WithForms` komponentách **i** uvnitř table action modalů.
- Aby nově vytvořená hodnota vykreslila popisek, spárujte s `getOptionLabelUsing()`
  nebo přednačteným seznamem možností.
- Vytvořená/upravená možnost se okamžitě sloučí do otevřeného comboboxu (hostitel
  odesílá browser události `select-option-created` / `select-option-updated`) — žádné
  obnovení stránky není potřeba.
- `createOptionUsing()` dostane `$data` omezená na to, co formulář možnosti
  zapisuje — klíče, které jeho pole deklarují, bez čehokoli skrytého, disabled
  nebo read-only a s `->default()` zamčeného pole — takže do `Category::create($data)`
  se nedostane klíč, na který se formulář nikdy neptal.
- Žádný z modalů se neotevře pro select, který uživatel nevidí nebo nesmí
  upravit: co modal uloží, skončí jako hodnota pole.
- *Edit* se otevře a `updateOptionUsing()` proběhne jen pro vybranou hodnotu,
  kterou select nabízí — stejná kontrola, jakou dělá jeho validace — takže klíč
  dopsaný do požadavku nedosáhne na žádný z callbacků. `updateOptionUsing()`
  dostane `$data` omezená na to, co formulář úpravy deklaruje a uživatel mohl změnit.

### Plnohodnotný formulář, ne seznam polí

Schéma možnosti je běžné formulářové schéma a namountovaný formulář možnosti je
plnohodnotný formulář hostitele, takže věci, které potřebují, aby hostitel našel
pole podle state path, uvnitř něj fungují stejně jako kdekoli jinde:

```php
Select::make('category_id')
    ->createOptionForm([
        Wizard::make('category')->schema([                       // [tl! focus:start]
            Step::make('Základ')->schema([
                TextInput::make('name')->required(),
            ]),
            Step::make('Zařazení')->schema([
                Select::make('parent_id')
                    ->getSearchResultsUsing(fn (string $search) =>
                        Category::where('name', 'like', "%{$search}%")->pluck('name', 'id')->all()
                    ),
            ]),
        ]),                                                      // [tl! focus:end]
    ])
    ->createOptionUsing(fn (array $data) => Category::create($data)->getKey())
```

- [`Wizard`](../../core/schema/layout/wizard.md) gatuje jednotlivé kroky: „Next“
  validuje jen pole daného kroku a při neúspěchu zůstane stát, přičemž chyby
  přistanou v bagu možnosti (`createOptionFormData.*`), kde je modal už zobrazuje.
- Vnořený `Select` dosáhne na endpoint remote searche a field actions
  (`suffixAction()`, `hintAction()`, `Button`) se resolvnou a proběhnou.
- Otevření *druhého* modalu možnosti zevnitř formuláře možnosti je odmítnuto, ne vnořeno:
  na každý druh je jedna mounted path a jeden data bag, takže vyhovět by znamenalo
  zahodit rozepsaný formulář.

Přidejte wizardu [`navigation(false)`](../../core/schema/layout/wizard.md#predani-navigace-jinam)
a **patička modalu převezme jeho navigaci** — Back a Next vedle Cancel, s tlačítkem
odeslání, které se objeví až na posledním kroku, místo druhého navigačního řádku
uvnitř panelu. Wizard pojmenujte, když můžou být oba modaly možnosti otevřené naráz:
patička a wizard se najdou právě podle toho názvu.

### Konfigurace modalu možnosti

Ani jeden modal možnosti není zvláštní případ: oba se konfigurují přes stejný objekt
`Modal`, jaký používají action modaly, takže nadpis, popis, ikona, šířka, chování
při zavírání, sticky chrome i popisky obou tlačítek žijí na jednom místě.

```php
use NyonCode\WireCore\Modals\Modal;

Select::make('category_id')
    ->options(fn () => Category::pluck('name', 'id')->all())
    ->createOptionForm([TextInput::make('name')->required()])
    ->createOptionUsing(fn (array $data) => Category::create($data)->getKey())
    ->createOptionModal(fn (Modal $modal) => $modal   // [tl! focus:start]
        ->heading('Nová kategorie')
        ->description('Bude vybratelná, jakmile ji uložíte.')
        ->icon('outline:folder-plus')
        ->width('2xl')
        ->closeOnClickAway(false)
        ->stickyFooter()
        ->submitLabel('Vytvořit kategorii')
        ->cancelLabel('Zahodit'))                     // [tl! focus:end]
    ->editOptionModal(fn (Modal $modal) => $modal->width('xl'))
```

Callback konfiguruje modal na místě; vrácený `Modal` ho nahradí celý. Běží při
definici schématu, ne jednou za render, takže text závislý na stavu jde přes
closure podporu samotného configu — `$modal->heading(fn (Select $field) => …)`,
vyhodnocenou s polem jako kontextem.

`createOptionModalHeading()` / `createOptionModalWidth()` a jejich `editOption…`
dvojčata zůstávají jako zkratky a zapisují do téhož objektu, takže se dva způsoby
nastavení nadpisu nemůžou rozejít. Šířka bere case `ModalWidth` nebo jeho token
(`sm`…`7xl`, `full`); neznámý token spadne na `md` a nenakonfigurovaný modal
následuje `wire-core.modals.default_width` jako každý jiný modal.

`id` modalu, `wire:model` a zavírací akce konfigurovatelné záměrně **nejsou**.
Klíčují teleport, podle kterého Livewire morfuje, a oba modaly možnosti můžou být
namountované najednou — `id` nastavené volajícím by nechalo jejich obsah prohodit.

## Reaktivita

Combobox se váže deferred ve výchozím stavu. Přidejte `live()`, když na výběr reagují jiná pole
— `afterStateUpdated()`, `visibleWhen()` souseda nebo `Form::live()` —
aby se výběr možnosti synchronizoval na server při kliknutí místo čekání na další
roundtrip:

```php
Select::make('type')
    ->options([...])
    ->live()
    ->afterStateUpdated(fn ($state, $set) => $set('label', ucfirst((string) $state)))
```

## Multi-select

```php
Select::make('tags')
    ->multiple()
    ->maxItems(5)
    ->minItems(1)
    ->options(['laravel' => 'Laravel', 'livewire' => 'Livewire', 'alpine' => 'Alpine.js', 'tailwind' => 'Tailwind CSS'])
```

<!-- preview: field-select-multiple -->

Každá vybraná položka se kontroluje proti tomu, co select nabízí: pravidlo se
připojí na každou položku (`tags.*`), takže hodnota, kterou select nikdy nenabídl,
neprojde validací místo toho, aby se uložila. `minItems()` / `maxItems()` se
vynucují i na serveru — `array`, `min:` a `max:` na vlastním klíči pole. Viz
[Výběrová pole se drží svých možností](../validation.md#vyberova-pole-se-drzi-svych-moznosti).

## Relace

Select nad relací je [`BelongsToSelect`](belongs-to-select.md):

```php
use NyonCode\WireForms\Components\BelongsToSelect;

BelongsToSelect::make('author_id')
    ->relationship('author', 'name')
    ->searchable()
```

Možnosti načítá z relace a každou ukládanou hodnotu — u `multiple()` každou
položku — kontroluje proti svému zúženému dotazu na možnosti. Obyčejný `Select`
`relationship()` nikdy nečetl: jeho zavolání tam vyvolá deprecation notice a ve
verzi 3.0 bude ze `Select` odstraněno.

## Nativní vs vlastní

Každý `Select` se ve výchozím stavu vykresluje přes vlastní combobox, takže searchable a
non-searchable selecty sdílejí jeden design — [`searchable()`](#vyhledavatelne) jen přidá
in-panel search input. Použijte `native()` pro nativní
`<select>` element prohlížeče.

```php
Select::make('country')
    ->searchable()      // combobox se search inputem
    ->native()          // vynutit nativní <select> prohlížeče
```

### Nativní jen na telefonu

Některé selecty jsou jako combobox na desktopu v pořádku a na telefonu dřina —
dlouhý seznam v 360px širokém sheetu, multi-select, kterým se musíte proscrollovat.
`nativeOnMobile()` ponechá combobox od [mobilního breakpointu](../../start/configuration.md#mobil)
pole výš a obrazovku pod ním předá `<select>` prohlížeče, který telefon otevře
jako vlastní kolečko nebo seznam přes celou obrazovku.

```php
Select::make('country')
    ->options(Country::pluck('name', 'code')->toArray())
    ->searchable()
    ->nativeOnMobile()          // telefon: nativní <select>; tablet/desktop: combobox
    ->mobileBreakpoint('md')    // dělení se řídí breakpointem sheetu
```

Jak se to vyhodnotí:

- V markupu jsou oba prvky, navázané na stejný stav, a CSS na breakpointu ukáže
  jeden z nich. V prohlížeči se nic nerozhoduje, takže nic neprobliká a první
  vykreslení se neliší od aktualizace z Livewire.
- `<label>` míří na combobox; nativní dvojče dostane vlastní id (`{id}-native`) a
  pojmenuje se přes `aria-label`. `required()` se na obou polovinách změní na
  `aria-required`, protože povinný prvek, který styly skryjí, by na druhé
  velikosti obrazovky zablokoval odeslání formuláře.
- Bottom sheet, kterým by se combobox na telefonu stal, se nevykreslí — tu
  obrazovku vlastní nativní prvek.
- `native()` vyhrává nad `nativeOnMobile()`. Select, který na comboboxu závisí,
  si ho ponechá na každé obrazovce: vzdálené hledání (`getSearchResultsUsing()`
  nebo relace bez preloadu) a `createOptionForm()` / `editOptionForm()`, jejichž
  tlačítka žijí v panelu comboboxu. Select s `multiple()` je nativní také —
  vlastní zaškrtávací seznam telefonu.
- Prázdný jednoduchý select začíná prázdným řádkem, takže prvek nikdy neukazuje
  první možnost, když je hodnota null. U nepovinného pole je řádek skutečnou
  volbou — tak telefon hodnotu vymaže — popsaný placeholderem nebo `—`; u
  povinného je neaktivní a skrytý. Pod `sm` má prvek 16 px, protože iOS Safari
  přiblíží stránku ke každému menšímu prvku, jakmile na něj uživatel klepne.
- Výchozí hodnota pro celou aplikaci je `wire-core.mobile.native`
  (`WIRE_MOBILE_NATIVE`). Explicitní `native(false)` z ní pole vyřadí;
  `nativeOnMobile(false)` udělá totéž, aniž by sahalo na `native()`.

Zakázané možnosti (`disabledOptions()`) i pořadí možností jsou v obou prvcích stejné.

### Dotykový seznam na telefonu

`touchOnMobile()` ponechá combobox od mobilního breakpointu pole výš a pod ním
otevře seznam dělaný pro palec: bottom sheet s 48px řádky, 16px písmem (iOS
nezoomuje), hledáním připnutým nahoře a úchytem, kterým se zavře tažením dolů.

```php
BelongsToSelect::make('customer_id')
    ->relationship('customer', 'name')
    ->searchable()
    ->touchOnMobile()           // telefon: dotykový seznam; desktop: combobox
```

- Je to tentýž combobox, jen nakreslený pro telefon: vzdálené hledání,
  `createOptionForm()` / `editOptionForm()`, zakázané možnosti i pořadí možností
  fungují — všechno, co nativní `<select>` zahodí.
- Seznam s hledáním zabere celou výšku, aby neskákal, když ho hledání zúží;
  krátký seznam je vysoký jen jako jeho řádky.
- Jednoduchý výběr sheet zavře. Select s `multiple()` zaškrtává, počet ukazuje
  v hlavičce a zavře se tlačítkem **Hotovo**; **Zrušit výběr** ho vyprázdní.
- Hledání se po otevření nezaostří, takže nevyjede klávesnice přes seznam, který
  jste chtěli jen proscrollovat.
- `native()` nad ním vyhrává; on vyhrává nad `nativeOnMobile()`. Výchozí hodnota
  pro celou aplikaci je `wire-core.mobile.touch`.

## Boolean select

```php
Select::make('active')
    ->boolean()                                         // Možnosti Ano/Ne

Select::make('newsletter')
    ->boolean(trueLabel: 'Odebírá', falseLabel: 'Neodebírá')
```

Možnosti jsou `1` a `0` a validací projdou jen ony. Signatura je stejná na
[`Radio`](radio.md#boolean): `boolean(bool $condition = true, ?string $trueLabel = null, ?string $falseLabel = null)`.

## Zakázané možnosti

Vykreslit konkrétní možnosti jako nevybíratelné — a při odeslání je odmítnout:

```php
Select::make('status')
    ->options([
        'draft'     => 'Draft',
        'review'    => 'In Review',
        'published' => 'Published',
        'archived'  => 'Archived',
    ])
    ->disabledOptions(['archived'])
```

Dynamicky zakázané možnosti:

```php
Select::make('tier')
    ->options(Plan::pluck('name', 'id')->toArray())
    ->disabledOptions(fn () => Plan::unavailable()->pluck('id')->toArray())
```

Zakázaná možnost neprojde validací stejně jako hodnota, kterou select nikdy
nenabídl — s jednou výjimkou: záznam, který ji už má, si ji ponechá. Úprava
záznamu, jehož tarif mezitím přestal být dostupný, tak neselže na poli, na které
uživatel nesáhl. `disabledOptions()` je stejná metoda na [`Radio`](radio.md) a
[`CheckboxList`](checkbox-list.md).

## Validace

Výběrové pole přijme, co nabízí, a nic jiného. Jak to pozná, záleží na tom,
odkud možnosti pocházejí; kontroluje se v tomto pořadí:

1. **Vaše vlastní pravidlo na sadu hodnot vyhrává.** `in:` / `Rule::in()` / `Rule::enum()`
   v `rules()` nahradí to implicitní.
2. **`allowAnyValue()`** implicitní pravidlo zahodí — pro seznam, který je
   návrhem, ne uzavřenou sadou.
3. **Pevné pole nebo třída enumu** se stane `Rule::in()` s těmito klíči.
4. **Na cokoli jiného se pole ptá až při validaci**, se stejným stavem, jaký vidí
   render: možnosti z closure se vyhodnotí znovu (`$get()` závislého selectu čte
   aktuální hodnotu rodiče), remote select nebo select s vytvořením možnosti se
   ptá svého callbacku popisku a hodnot, které vytvořil jeho modal, a zakázaná
   možnost se odmítne.
5. **Aktuální hodnota záznamu projde vždy**, takže ponechání uložené hodnoty při
   úpravě nikdy neselže.

Nepovinné pole dostane k pravidlu `nullable`, takže i jeho vymazání projde
validací. Select s `multiple()` nese pravidlo na každé položce a k tomu počet položek.

```php
Select::make('city_id')
    ->options(fn (callable $get) => City::where('country_id', $get('country_id'))->pluck('name', 'id')->all())
    // město z jiné země neprojde, protože closure se při odeslání spustí znovu

Select::make('keywords')
    ->multiple()
    ->getSearchResultsUsing(fn (string $search) => Keyword::search($search)->pluck('name', 'name')->all())
    ->allowAnyValue()   // volný vstup: cokoli napsaného je v pořádku
```

## Metody

| Metoda | Typ | Popis |
|--------|------|-------------|
| `options(array\|string\|Closure)` | array | Statické, dynamické nebo enum-class možnosti (`value => label`); vnořená mapa je skupina |
| `searchable()` | bool | Zapnout hledání v možnostech |
| `multiple()` | bool | Povolit více výběrů |
| `native(bool $native = true)` | bool | Použít nativní `<select>` prohlížeče místo comboboxu (výchozí: `false`) |
| `touchOnMobile(bool $condition = true)` | bool | Dotykový seznam přes celou výšku pod mobilním breakpointem, nad ním combobox (výchozí: `wire-core.mobile.touch`, `false`) |
| `nativeOnMobile(bool $condition = true)` | bool | Nativní `<select>` prohlížeče jen pod mobilním breakpointem, nad ním combobox (výchozí: `wire-core.mobile.native`, `false`) |
| `maxItems(int\|null)` | int | Maximum vybraných položek (multi-select), vynucené na serveru |
| `minItems(int\|null)` | int | Minimum vybraných položek (multi-select), vynucené na serveru |
| `disabledOptions(array\|Closure)` | array | Klíče možností vykreslené jako zakázané a odmítnuté při odeslání |
| `descriptions(array\|Closure)` | array | Řádek textu pod každou možností (`value => text`) |
| `noSearchResultsMessage(string\|null)` | string | Zpráva, když hledání nic nenajde |
| `loadingMessage(string\|null)` | string | Zpráva během načítání možností |
| `searchPrompt(string\|null)` | string | Prompt zobrazený v hledacím boxu |
| `boolean(bool $condition = true, ?string $trueLabel = null, ?string $falseLabel = null)` | — | Zkratka pro možnosti Ano/Ne (`1` / `0`) |
| `allowAnyValue(bool $condition = true)` | bool | Přijmout jakoukoli odeslanou hodnotu, nejen nabízenou (výchozí: `false`) |
| `relationship(?string, ?string)` | — | Na obyčejném `Select` deprecated — použijte [`BelongsToSelect`](belongs-to-select.md) |
| `getSearchResultsUsing(Closure)` | — | Remote hledání: resolvovat shody na serveru (implikuje `searchable()`) |
| `getOptionLabelUsing(Closure)` / `getOptionLabelsUsing(Closure)` | — | Resolvovat popisek nebo popisky pro aktuální výběr |
| `preload(bool $condition = true)` | bool | Poslat možnosti už s renderem (zpětně čitelné přes `isPreloaded()`) |
| `createOptionForm(array\|Closure)` / `createOptionUsing(?Closure)` | — | Vytvořit novou možnost z modalu |
| `editOptionForm(array\|Closure)` / `fillEditOptionUsing(Closure)` / `updateOptionUsing(Closure)` | — | Upravit vybranou možnost z modalu |
| `createOptionModal(Closure)` / `editOptionModal(Closure)` | — | Konfigurace modalu možnosti přes kanonický objekt `Modal` |
| `createOptionModalHeading(string)` / `editOptionModalHeading(string)` | string | Nadpisy modalu (zkratka) |
| `createOptionModalWidth(string\|ModalWidth\|null)` / `editOptionModalWidth(string\|ModalWidth\|null)` | string | Šířky modalu (`sm`…`7xl`, `full`; výchozí `md`) (zkratka) |
| `placeholder(string\|Closure)` | string | Popisek prázdné možnosti |
| `disabled(bool\|Closure)` | bool | Znepřístupnit select |
| `required()` | — | Označit jako povinné |
| `live()` | — | Spustit Livewire update při změně |

Popisek, hint, tooltip a další sdílené metody viz [Společné API pole](index.md#spolecne-api-pole).
