---
order: 20
summary: Pravidla na třech úrovních — pole, formulář a pipeline — a která z nich vyhrají, když se neshodnou.
---

# Validace formulářů

Wire Forms poskytuje validaci na třech úrovních: pravidla na úrovni pole, pravidla na úrovni formuláře a programová validace přes Core ValidationPipeline.

---

## Pravidla na úrovni pole

Každé pole deklaruje svá vlastní validační pravidla:

```php
TextInput::make('name')
    ->required()
    ->maxLength(255)
    ->rules(['string', 'regex:/^[a-zA-Z\s]+$/']);

TextInput::make('email')      // [tl! focus:start]
    ->email()
    ->required()
    ->unique();                // [tl! focus:end]

TextInput::make('age')
    ->numeric()
    ->rules(['integer', 'min:18', 'max:120']);

Select::make('role')
    ->required()
    ->rules('in:admin,editor,viewer');
```

### Typové helpery nejsou validace

`->email()`, `->numeric()`, `->integer()`, `->url()` a `->tel()` jsou *typové*
presety: nastaví HTML input typ a inputmode, což vybere klávesnici na telefonu a
nechá prohlížeč nabídnout vlastní nápovědu. `->maxLength()` a `->minLength()`
vykreslí atributy `maxlength` / `minlength`. Žádný z nich nepřidává Laravel
pravidlo a žádný nepřežije request, který nepřišel z vašeho formuláře — serveru
se musí zvlášť říct, co přijme:

| Metoda | Co doopravdy dělá | Pravidlo, které dopsat |
|--------|-------------------|------------------------|
| `->email()` | `type=email`, `inputmode=email` | `->rules(['email'])` |
| `->numeric()` | `type=number`, `inputmode=decimal` | `->rules(['numeric'])` |
| `->integer()` | `type=number`, `inputmode=numeric`, `step=1` | `->rules(['integer'])` |
| `->url()` | `type=url` | `->rules(['url'])` |
| `->tel()` | `type=tel` | `->rules(['regex:…'])`, nebo použijte [PhoneInput](fields/phone-input.md) |
| `->maxLength(255)` | `maxlength="255"` | `->rules(['max:255'])` |
| `->minLength(3)` | `minlength="3"` | `->rules(['min:3'])` |

Helpery, které pravidlem *jsou*: `->required()` (a `->requiredWith()`), který
předřadí `required`, a [`->unique()`](#unikatni-hodnoty). Některá pole navíc nesou
**implicitní** pravidla, která si přidají sama, protože jejich stav jinak
zkontrolovat nejde: [`MoneyInput`](fields/money-input.md) validuje částku za
formátovaným textem, [`PhoneInput`](fields/phone-input.md) číslo za předvolbou,
[`FileUpload`](fields/file-upload.md) nakonfigurované mime typy a velikosti a pole
s `options()` z enumu nebo pevného pole omezení `in:` nad vlastními klíči voleb
(pokud jste si žádné nedeklaroval).

> **Vyprázdněné číselné pole nepotřebuje pravidlo, aby bylo bezpečné.** `<input
> type=number>` po vymazání odešle `''` a `TextInput` z toho cestou k záznamu
> udělá `null`, místo aby do číselného sloupce zapsal prázdný řetězec. Viz
> [Prázdné hodnoty](fields/text-input.md#prazdne-hodnoty).

### Unikátní hodnoty

`unique()` sestaví laravelovské `Rule::unique()` z toho, co formulář už zná:
tabulku z navázaného modelu, sloupec z názvu pole a — v režimu editace —
vyloučí editovaný záznam z jeho vlastní kontroly.

```php
TextInput::make('email')->unique();                      // unique:users,email, ignoruje tohoto uživatele
TextInput::make('email')->unique(ignoreRecord: false);   // počítá se každý řádek, včetně tohoto
TextInput::make('tax_id')->unique(column: 'vat_number'); // pole, jehož název není sloupec
TextInput::make('name')->unique(table: 'companies');     // formulář bez ->model()
```

Pravidlo vzniká až při validaci, ne při deklaraci schématu. To je podstatné,
protože záznam předává formulářový runtime až poté, co vaše metoda `form()`
skončila — pravidlo vyhodnocené při deklaraci by neignorovalo nic právě na tom
formuláři, pro který bylo napsáno.

Kontrolu dále zúžíte přes `modifyRuleUsing`, které dostane pravidlo `Unique`:

```php
TextInput::make('email')
    ->unique(modifyRuleUsing: fn (Unique $rule) => $rule->where('team_id', $this->teamId));
```

Formulář bez `->model()` nemá z čeho tabulku odvodit, takže ji předejte: bez
jednoho i druhého vyhodí `unique()` výjimku `FormConfigurationException` s
názvem pole.

### Vlastní validační zprávy

```php
TextInput::make('name')
    ->required()
    ->validationMessages([
        'required' => 'Please enter a name.',
        'max' => 'Name is too long.',
    ]);
```

---

## Pravidla na úrovni formuláře

Přidejte pravidla na úrovni formuláře, která zahrnují více polí:

```php
Form::make()
    ->schema([
        TextInput::make('password')->password()->required()->rules(['confirmed']),
        TextInput::make('password_confirmation')->password()->required()->dehydrated(false),
    ])
    ->validationMessages([
        'password.confirmed' => 'Passwords do not match.',
    ]);
```

Potvrzovací pole má pravidlo, ale žádný sloupec za sebou, proto je označené
`dehydrated(false)`: účastní se validace a před zápisem záznamu vypadne. Bez
toho by uložení zkusilo nastavit na modelu atribut `password_confirmation` a
selhalo na chybějícím sloupci — viz
[Životní cyklus uložení](save-lifecycle.md#co-se-zapise-do-zaznamu).

---

## Programová validace

### validate()

Zvaliduje stav proti všem posbíraným pravidlům a vrátí zvalidovaná data:

```php
// V Livewire komponentě
public function save(): void
{
    $data = $this->form->validate();
    // $data obsahuje jen zvalidovaná pole
    // Při selhání vyhodí Illuminate\Validation\ValidationException
}
```

### getValidationRules()

Prohlédnout si posbíraná pravidla bez validace:

```php
$rules = $this->form->getValidationRules();
// ['name' => ['required', 'string', 'max:255'], 'email' => ['required', 'email'], ...]
```

---

## Validace v životním cyklu uložení

Při volání `$form->save()` proběhne validace automaticky jako první krok:

```
save()
├── 1. Validace ← všechna pravidla polí + formuláře
├── 2. mutateDataBeforeSave()
├── 3. Plugin hook: form.saving
├── 4. beforeSave()
├── 5. Perzistence (create/update)
├── 6. Uložení relací
├── 7. afterSave()
├── 8. Plugin hook: form.saved
└── 9. Úspěšná notifikace
```

Pokud validace selže, `save()` vyhodí `ValidationException` a kroky 2-9 se přeskočí.

---

## Samostatná validace (bez Livewire)

```php
$form = Form::make()
    ->schema([
        TextInput::make('name')->required(),
        TextInput::make('email')->email()->required(),
    ])
    ->state(['name' => '', 'email' => 'not-an-email']);

try {
    $data = $form->validate();
} catch (ValidationException $e) {
    $errors = $e->errors();
    // ['name' => ['The name field is required.'], 'email' => ['The email field must be a valid email address.']]
}
```

## Podmíněná pravidla

Pravidla mohou používat closury pro dynamickou validaci. Closura dostane reaktivní
accessory `$get` / `$set` pole, takže pravidla mohou záviset na živém stavu
sousedů. Closura může obalit celou sadu pravidel, nebo sedět uvnitř pole pravidel
jako jedna položka:

```php
TextInput::make('company_name')
    ->required(fn (callable $get) => $get('type') === 'business')
    ->rules(fn (callable $get) => $get('type') === 'business' ? ['min:2'] : []);

// Closury mohou být i jednotlivé položky v poli pravidel:
TextInput::make('slug')->rules([
    'string',
    fn (callable $get) => $get('type') === 'business' ? 'required' : 'nullable',
]);
```

Taková closura je *továrna* na pravidlo: vyhodnotí se a pravidlem je to, co
vrátí. Laravelí closure pravidlo — to, které přijímá `$fail` — se podle tohoto
parametru rozpozná a předá validátoru tak, jak je:

```php
TextInput::make('domain')->rules([
    function (string $attribute, mixed $value, Closure $fail) { // [tl! focus:start]
        if (! str_contains((string) $value, '.')) {
            $fail('Zadejte celou doménu.');
        }
    }, // [tl! focus:end]
]);
```

### Podmiňovací helpery

Fluent zkratky vyjadřují nejběžnější mezipolní podmínky bez psaní closury. Každá
porovnává živou hodnotu jiného pole; předání pole odpovídá „je jedno z“.

| Metoda | Chování |
|--------|----------|
| `->requiredIf('type', 'business')` | required, když se `type` rovná hodnotě (nebo je jednou z pole) |
| `->requiredUnless('type', 'individual')` | required, pokud se `type` nerovná hodnotě |
| `->requiredWith('company')` | required, když má `company` neprázdnou hodnotu |
| `->visibleWhen('type', 'business')` | zobrazeno jen když `type` odpovídá |
| `->hiddenWhen('type', 'individual')` | skryté když `type` odpovídá |
| `->disabledWhen('locked', true)` | disabled když `locked` odpovídá |

```php
Select::make('department')
    ->visibleWhen('type', 'business')
    ->requiredIf('type', 'business');
```

`visibleWhen` / `hiddenWhen` / `disabledWhen` jsou sdílené foundation helpery,
takže jsou dostupné i na sloupcích, filtrech a akcích. Na povrchu bez kontextu
živého stavu jsou no-op (nechají komponentu viditelnou/zapnutou).

Porovnání je striktní, ale zná tvary, které jedna hodnota cestou přes prohlížeč
nabere. `<select>` pošle zpátky `"5"` za možnost, kterou načetl jako `5`, takže
očekávaná hodnota se před porovnáním rozšíří:

- celé nebo desetinné číslo odpovídá i svému řetězci (`5` odpovídá `"5"`, `1.5`
  odpovídá `"1.5"`);
- číselný řetězec zapsaný kanonicky odpovídá i číslu (`"5"` odpovídá `5`);
- případ backed enumu odpovídá i své hodnotě a případ čistého enumu svému jménu.

Dál už zůstává striktní: `0` nikdy neodpovídá `false`, `''` nikdy neodpovídá
`null` a `"05"` nikdy neodpovídá `5`. Podmínka nad cizím klíčem tak platí stejně
před tím, než uživatel na select sáhne, i potom:

```php
Select::make('country_id')->options(Country::pluck('name', 'id')),
TextInput::make('vat_id')->requiredIf('country_id', 5),        // platí pro 5 i pro "5"
Select::make('plan')->options(Plan::class),
TextInput::make('seats')->visibleWhen('plan', Plan::Business), // platí pro případ i pro 'business'
```

Skrytá pole se během validace přeskočí, takže pravidlo `required` na poli, které
uživatel aktuálně nevidí, nikdy nezablokuje odeslání. Totéž platí pro každé pole
uvnitř skryté `Section`, `Fieldset` nebo záložky — a takové pole se ani
nezapíše. Disabled nebo read-only pole se validuje jako obvykle, ale ponechá si
hodnotu záznamu; viz [Pole, která uživatel nemohl upravit](save-lifecycle.md#pole-ktera-uzivatel-nemohl-upravit).

<a id="choice-fields-hold-to-their-options"></a>
### Výběrová pole se drží svých možností

`Select`, `Radio` nebo `CheckboxList` přijme jen hodnotu, kterou nabízí. Možnosti
známé předem — literální pole nebo třída enumu — se stanou implicitním pravidlem
`in:`; možnosti z Closure se při validaci formuláře vyhodnotí znovu, se stejným
stavem, jaký vidí render, a hodnota se kontroluje proti nim. Vícenásobný `Select`
a `CheckboxList` drží pole, takže se pravidlo připojí na každou položku (`tags.*`),
a seskupený `CheckboxList` počítá za možnosti i hodnoty svých skupin. Hodnota,
kterou pole nikdy nenabídlo, nebo taková, kterou vykresluje jako zakázanou
(`disabledOptions()`), neprojde validací s obvyklou hláškou `in`; nic se
nezapíše. Hodnota, kterou záznam už drží, projde vždy.

```php
Select::make('tags')
    ->multiple()
    ->options(['urgent' => 'Urgent', 'billing' => 'Billing']); // ['urgent', 'hacked'] neprojde na tags.1
```

Tam, kde pole smí legitimně držet hodnotu, kterou nevypsalo, se místo toho
ptá: `Select`, který hledá na serveru (`getSearchResultsUsing()`) nebo má
formulář pro vytvoření možnosti, přijme hodnotu, kterou jeho callback popisku
převede na popisek, nebo tu, kterou vytvořil jeho modal; `BelongsToSelect`
přijme řádek, který vrátí jeho zúžený dotaz na možnosti — viz
[BelongsToSelect](fields/belongs-to-select.md). Remote select bez callbacku
popisku nemůže ověřit hodnotu, kterou nikdy nevypsal, a odmítne ji.
`allowAnyValue()` je explicitní vypnutí a vaše vlastní pravidlo `in:` /
`Rule::in()` / `Rule::enum()` nahradí to implicitní. [Tags](fields/tags.md#co-se-prijme)
a [MorphToSelect](fields/morph-to-select.md#co-se-prijme) se drží své vlastní
konfigurace stejně.

<a id="rules-inside-repeater-rows"></a>
### Pravidla uvnitř řádků repeateru

Pravidla potomků repeateru se sestavují **pro každý řádek zvlášť, v tom řádku**.
Closure potomka, která čte sourozence — `options(fn ($get) => …$get('category')…)`,
`required(fn ($get) => …)`, `visible(fn ($get) => …)` — se vyhodnotí na vlastní
kopii pole v řádku, kde `$get('category')` je kategorie toho řádku, a výsledek se
připojí na konkrétní cestu řádku (`items.0.product`, `items.1.product`). Pravidla
vzatá jednou ze šablony pole a připojená na `items.*.product` dřív ty closures
vyhodnotila vůči žádnému řádku, takže platný produkt neprošel, nebo se řádek
kontroloval proti seznamu možností jiného řádku.

```php
Repeater::make('items')->schema([
    Select::make('category')->options(['fruit' => 'Ovoce', 'veg' => 'Zelenina']),
    Select::make('product')->options(fn ($get): array => match ($get('category')) { // kategorie tohoto řádku
        'fruit' => ['apple' => 'Jablko'],
        'veg' => ['carrot' => 'Mrkev'],
        default => [],
    }),
    TextInput::make('origin')->required()->visible(fn ($get): bool => $get('category') === 'veg'),
]),
```

I viditelnost se rozhoduje pro každý řádek: potomek skrytý v řádku — pole nebo
vnořený repeater — tam nemá žádná pravidla a uložení z prohlížeče nic nepřevezme,
přesně jako u skrytého pole formuláře. Každý klíč, pod kterým řádky přijdou,
dostane pravidla svého řádku, takže request si změnou klíčů řádků slabší pravidla
nevybere. Klíč musí být prostý segment cesty — index, který zapisuje sám
repeater, nebo písmena, číslice, `-` a `_` (UUID, kterým řádky naplnila
aplikace); řádky pod jiným klíčem (`a.b`, `*`) se odmítnou s chybou na repeateru,
protože takový klíč by v pravidle označoval jinou cestu než v datech. Řádky se
čtou z Livewire komponenty; formulář bez ní (`Form::make()` naplněný a validovaný
na serveru) nemá řádky odkud číst a použije pravidla šablony na wildcard cestě.
`Builder` si wildcard pravidla také ponechává — jeho řádky se liší blokem — za
stejnou kontrolou klíčů.

Repeater uvnitř řádku repeateru se validuje ve své vlastní hloubce. Jeho vlastní
pravidla (`minItems()`, `required()`) jsou klíčovaná jeho jménem uvnitř řádku a
pravidla jeho potomků o úroveň níž — `contacts.0.phones.1.number`, ne
`contacts.0.number`. Seznamové pole uvnitř řádku (vícenásobný select, checkbox
list) má pod sebou připojená i pravidla pro jednotlivé položky. Vnořené řádky se
stejně tak dehydratují, takže `FileUpload` ve vnořeném řádku se uloží jako ten
na nejvyšší úrovni.

---

## Live validace

Ve výchozím stavu formulář validuje jako celek při odeslání. Zapněte poli
per-field validaci během reaktivního roundtripu, aby se jeho chyba objevila (a
zmizela), jak uživatel interaguje, bez označení zbytku formuláře:

```php
TextInput::make('email')->email()->required()->validateLive();   // při každé změně
TextInput::make('name')->required()->validateOnBlur();           // když focus odejde
```

`validateLive()` zapne `live()` a `validateOnBlur()` zapne `live.blur` vazbu, takže
server vidí změnu a obnoví jen položku error bagu daného pole. Podmiňovací helpery
jako `requiredIf()` se ctí i live, protože čtou aktuální stav sousedů při každém
roundtripu. Live validace funguje i pro pole uvnitř `Repeater` položek — pole
každého řádku validuje proti své vlastní item path (např. `data.contacts.0.email`).

> Live validace kontroluje jedno pole po druhém. Pravidla, která porovnávají
> surové hodnoty sousedů přes řetězcovou syntax Laravelu (např.
> `required_if:other,value`), je nejlepší validovat při odeslání; pro reaktivní
> ekvivalent použijte `requiredIf()`.

---

## Zobrazení chyb

Validační chyby se automaticky navážou na Livewire error bag a zobrazí se vedle příslušných polí. Prefix state path se aplikuje automaticky:

```php
// Když statePath('data') a pole je TextInput::make('name')
// Klíč chyby: data.name
// Livewire zobrazí: @error('data.name')
```

V Blade není potřeba žádné manuální vykreslování chyb.
