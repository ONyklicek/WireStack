---
order: 30
summary: Každý config soubor, který tyhle balíčky publikují, o čem který klíč rozhoduje a co dostanete, když neřeknete nic.
---

# Konfigurace

Wire funguje po instalaci hned. Konfigurační soubory publikujte jen když potřebujete změnit výchozí hodnoty pro notifikace, formáty data, uploady, chování tabulky, chování sortable nebo audit logging.

## Publikování konfiguračních souborů

```bash
php artisan vendor:publish --tag=wire-core::config
php artisan vendor:publish --tag=wire-forms::config
php artisan vendor:publish --tag=wire-table::config
php artisan vendor:publish --tag=wire-sortable::config
php artisan vendor:publish --tag=wire-panels::config
php artisan vendor:publish --tag=wire-admin::config
php artisan vendor:publish --tag=wire-boost::config

# Jeden na každý nainstalovaný modul
php artisan vendor:publish --tag=wire-module-users::config
php artisan vendor:publish --tag=wire-module-auth::config
php artisan vendor:publish --tag=wire-module-settings::config
php artisan vendor:publish --tag=wire-module-notifications::config
php artisan vendor:publish --tag=wire-module-audit::config
php artisan vendor:publish --tag=wire-module-media::config
php artisan vendor:publish --tag=wire-module-tenants::config
```

Potřebujete jen tagy balíčků, které jste nainstalovali.

Instalátor každého modulu (`php artisan wire-module-users:install` a podobně)
publikuje jeho konfiguraci automaticky. Příkazy výše jsou určené aplikacím, které
si konfiguraci nastavují ručně.

## Proměnné prostředí

| Proměnná | Výchozí | Používá |
|----------|---------|---------|
| `WIRE_NAVIGATE` | `true` | Odkazy mezi stránkami aplikace jdou přes `wire:navigate` |
| `WIRE_NOTIFICATIONS_DRIVER` | `session` | Core notifikace |
| `WIRE_ACTIONS_QUEUE_TIMEOUT` | `900` | Kolik sekund smí akce ve frontě běžet na workeru |
| `WIRE_ACTIONS_QUEUE_CHUNK` | `500` | Kolik klíčů čte hromadná akce ve frontě jedním dotazem |
| `WIRE_ACTIONS_QUEUE_MAX_KEYS` | `10000` | Nejvíc klíčů, které hromadná akce ve frontě unese |
| `WIRE_AUDIT_ENABLED` | `true` | Core audit log |
| `WIRE_AUDIT_USER_MODEL` | `App\Models\User` | Core audit log |
| `WIRE_FORMS_UPLOAD_DISK` | `public` | Forms upload souborů |
| `WIRE_TABLE_PREFERENCES_DRIVER` | `null` | Driver preferencí tabulek pro přihlášené uživatele |
| `WIRE_TABLE_PREFERENCES_GUEST_DRIVER` | `session` | Driver preferencí tabulek pro hosty |
| `WIRE_MOBILE_SHEET` | `true` | Core mobilní bottom-sheety |
| `WIRE_MOBILE_BREAKPOINT` | `sm` | Breakpoint mobilního sheetu |
| `WIRE_MOBILE_NATIVE` | `false` | Nativní selecty a vstupy data/času prohlížeče pod mobilním breakpointem |
| `WIRE_MOBILE_TOUCH` | `false` | Dotykové prvky pod mobilním breakpointem: kolečka pro datum a čas, seznam přes celou výšku pro selecty |
| `WIRE_TOURS_DRIVER` | `session` | Kde se přihlášenému uživateli ukládá postup a dokončení průvodců |
| `WIRE_TOURS_GUEST_DRIVER` | `session` | Totéž pro hosta |
| `WIRE_TOURS_POSTPONE` | `3` | Kolikrát smí být welcome blok průvodce odbyt „Odložit“, než se ptát přestane |
| `WIRE_HOOKS_STRICT` | `null` (řídí se `APP_DEBUG`) | Typovaný hook listener se špatnou návratovou hodnotou vyhodí výjimku (`true`) nebo se zaloguje (`false`) |
| `WIRE_HOOKS_SLOW_LISTENER_MS` | `null` (vypnuto) | Zaloguje varování pro každý hook listener pomalejší než tolik milisekund |
| `WIRE_AUTH_CODE_LOGIN` | `false` | Přihlášení kódem z e-mailu, bez hesla |
| `WIRE_AUTH_CODE_SECOND_FACTOR` | `false` | Kód e-mailem po správném heslu |
| `WIRE_AUTH_CODE_VERIFY_EMAIL` | `false` | Potvrzení adresy kódem |
| `WIRE_AUTH_CODE_RESET_PASSWORD` | `false` | V e-mailu pro obnovu hesla přijde kód, ne odkaz |
| `WIRE_USERS_PASSKEYS` | `auto` | Karta s passkeys na profilu |
| `WIRE_IMAGE_SIZES` | `100vw` | `sizes` obrázku se šířkovým `srcset`, když ho povrch sám neurčí |

<a id="javascript-assets"></a>
## JavaScriptové assety

Není co konfigurovat ani co publikovat: každý balíček si své předsestavené bundly
zkopíruje do `public/vendor/<balíček>` a servíruje je jako statické soubory,
s cache-bustingem podle času poslední změny souboru. Jediné, o čem rozhoduje vaše
aplikace, je *kde* se vypíšou — dejte

```blade
@wireStackScripts
```

jednou do `<head>` layoutu a Alpine controllery všech nainstalovaných balíčků jsou
v úvodním dokumentu, což je přesně to, co je udrží funkční napříč `wire:navigate`
(včetně cesty cachovaného Zpět/Vpřed). Předáním jména balíčku —
`@wireStackScripts('wire-table')` — vypíšete jen bundly jednoho balíčku.

`php artisan vendor:publish --tag=laravel-assets --force` udělá tutéž kopii dopředu,
čímž ji sundá z prvního requestu po nasazení — užitečné, nikdy povinné. Konfigurační
klíč k tomu tak jako tak žádný není.

Podrobné vysvětlení v [Začínáme → JavaScriptové assety](getting-started.md#javascriptove-assety).

## Core

Konfigurace `wire-core` řídí sdílené chování UI.

```php
return [
    'navigate' => env('WIRE_NAVIGATE', true),

    'notifications' => [
        'default' => env('WIRE_NOTIFICATIONS_DRIVER', 'session'),
    ],

    'icons' => [
        'default_set' => 'default',
        'sets' => [
            'default' => \NyonCode\WireCore\Foundation\Icons\DefaultIconSet::class,
            // 'lucide' => App\Wire\Icons\LucideIconSet::class,   // => "lucide:home"
        ],
        'paths' => [
            // resource_path('icons'),                 // logo.svg => "logo"
            // 'brand' => resource_path('icons/brand'), // mark.svg => "brand-mark"
        ],
        'warn_missing' => env('WIRE_ICONS_WARN_MISSING', false),
    ],

    'colors' => [
        // Role, ne barvy: každá plocha následuje to, na co ukazují. // [tl! focus:start]
        'success' => 'emerald',
        'danger' => 'red',
        'warning' => 'amber',
        'info' => 'cyan',
    ],

    // 'normal' nebo 'compact' — viz Vzhled → Hustota.
    'density' => env('WIRE_DENSITY', 'normal'),

    // 'rounded' nebo 'sharp' — viz Vzhled → Tvar.
    'shape' => env('WIRE_SHAPE', 'rounded'), // [tl! focus:end]

    'plugins' => [
        // App\Wire\Plugins\ExamplePlugin::class,
    ],

    'modals' => [
        'default_width' => 'md',
        'slide_over_width' => 'md',
        'close_on_click_away' => true,
        'close_on_escape' => true,
    ],
];
```

### Navigace

`navigate` rozhoduje, jestli se odkaz z jedné stránky aplikace na jinou
otevře přes Livewire `wire:navigate` — tělo další stránky se stáhne a vymění,
takže layout, scroll sidebaru i už načtené assety zůstanou — nebo obyčejným
načtením celé stránky. Ve výchozím stavu je zapnutý.

Je to jeden přepínač pro všechny odkazy, které framework vykresluje: sidebar
a horní navigaci, drobečkovou navigaci, sub-navigaci záznamu, akce s `url()`
(tlačítka, položky menu, akce v hlavičce, akce v infolistu), `recordUrl()`
tabulky, sloupce s URL a odkazy `ButtonColumn`, list widget, zvonek
notifikací, karty boardu, uživatelské menu a redirect po uložení, smazání,
výběru výsledku hledání nebo kroku průvodce.

Každý odkaz se rozhoduje v tomto pořadí:

1. **Je to stránka této aplikace?** Cesta, nebo absolutní URL se stejným
   schématem, hostem a portem jako aplikace. Jiný web, odkaz `mailto:` nebo
   `tel:` a samotný `#fragment` se nenavigují nikdy, ať přepínač říká cokoli
   — Livewire nedokáže vyměnit stránku z jiného originu.
2. **Otevírá se v nové záložce?** Pak není co navigovat.
3. **Má odkaz vlastní volbu?** `->navigate(false)` nechá jeden odkaz načíst
   celou stránku i v aplikaci, která naviguje — stažení souboru nebo stránku
   s vlastním skriptem, který musí proběhnout při načtení. `->navigate()`
   naopak nechá jeden odkaz navigovat v aplikaci, která přepínač vypnula.
4. **Jinak přepínač.**

```php
// config/wire-core.php
'navigate' => env('WIRE_NAVIGATE', true),
```

```php
Action::make('export')
    ->url(fn (Order $record) => route('orders.export', $record))
    ->navigate(false), // [tl! focus]

TextColumn::make('customer.name')
    ->actionUrl(fn (Order $record) => route('customers.show', $record->customer))
    ->navigate(false), // [tl! focus]

$table->recordUrl(fn (Order $record) => route('orders.show', $record), navigate: false); // [tl! focus]
```

Vlastní Blade se ptá stejně, direktivou `@wireNavigate`:

```blade
<a href="{{ $url }}" @wireNavigate($url)>Objednávky</a>
<a href="{{ $url }}" @wireNavigate($url, false)>Stáhnout</a>
```

Vypíše `wire:navigate`, nebo nic. `<x-wire::menu-item>` má pro tutéž volbu
prop `:navigate`.

Dvě místa schválně načítají celou stránku: přepínač tenantů a přepínač týmů,
protože celý layout patří tenantovi nebo týmu, ze kterého se odchází.

### Notifikace

Vestavěné notifikační drivery jsou:

| Hodnota | Driver |
|-------|--------|
| `session` | Ukládá notifikace do session flash dat |
| `livewire` | Odesílá Livewire browser události |
| `flasher` | Používá Flasher, když ho aplikace má nainstalovaný |
| `null` | Vypne doručování |

```env
WIRE_NOTIFICATIONS_DRIVER=livewire
```

Příklady použití viz [Core Notifikace](../core/notifications/index.md).

### Hledání

```php
'search' => [
    'max_terms' => 16,
],
```

Kolik slov hledaného výrazu se prohledá. Každé slovo se stane klauzulí pro každý
prohledávaný sloupec, každá s vlastní vazbou, takže neomezený výraz je
neomezený dotaz — vložená stránka textu přesáhne, co databáze v jednom dotazu
přijme. Slova nad tento počet se ignorují. Vyhledávací pole si může nastavit
vlastní hodnotu přes `SearchConfig::maxTerms()`; žádná neklesne pod jedna.

### Ikony

| Klíč | Účel |
|-----|---------|
| `default_set` | Který klíč v `sets` je **neprefixovaná** základní sada (výchozí `'default'` = Heroicons). |
| `sets` | Zaregistrované sady ikon. Klíč výchozí sady je neprefixovaný; **každý další klíč je povinný prefix**, takže se jeho ikony adresují jako `prefix:name` (např. `lucide:home`). Registrace ne-výchozí sady bez řetězcového prefixu vyhodí chybu. |
| `paths` | Složky `.svg` souborů automaticky registrovaných jako holo-pojmenované ikony. Řetězcový klíč přidá pomlčkou spojený prefix názvu (`'brand' => …` → `brand-mark`). |
| `warn_missing` | Zaloguje varování (a vykreslí fallback), když je použit neznámý název ikony — hodí se na odchytávání překlepů ve vývoji. |

```php
'icons' => [
    'default_set' => 'default',
    'sets' => [
        'default' => DefaultIconSet::class,   // "pencil"      (Heroicons, 20×20 fill)
        'lucide'  => LucideIconSet::class,    // "lucide:home" (24×24 stroke)
    ],
    'paths' => [
        'brand' => resource_path('icons/brand'),
    ],
    'warn_missing' => env('WIRE_ICONS_WARN_MISSING', false),
],
```

Sady se používají společně s deterministickým, kolizím-odolným vyhodnocením.
Kompletní API, model `prefix:name`, vlastní sady a přístupnost viz
[Core → Foundation → Ikony](../core/foundation/icons.md#ikony).

### Akce ve frontě

`actions.queue` určuje, jak běží akce poslaná na worker přes `->queue()`.
Zkouší se jednou — hromadnou akci, která umřela v půlce, není bezpečné spustit
znovu — a zastaví se po `timeout` sekundách, které musí zůstat pod
`retry_after` spojení fronty. Hromadná akce čte své záznamy po `chunk` klíčích a unese nejvýš `max_keys`
klíčů — větší výběr se odmítne s počtem a limitem.
Viz [Běh na frontě](../core/actions/lifecycle.md#beh-na-fronte).

```php
'actions' => [
    'queue' => [
        'timeout' => (int) env('WIRE_ACTIONS_QUEUE_TIMEOUT', 900),
        'chunk' => (int) env('WIRE_ACTIONS_QUEUE_CHUNK', 500),
        'max_keys' => (int) env('WIRE_ACTIONS_QUEUE_MAX_KEYS', 10000),
    ],
],
```

### Pluginy

Zaregistrujte aplikační nebo balíčkové pluginy v poli `plugins`:

```php
'plugins' => [
    App\Wire\Plugins\TenantPlugin::class,
],
```

Pluginy implementující `HasConfiguration` mohou také číst sloučené volby z `wire-core.plugins.config.{pluginId}`:

```php
'plugins' => [
    App\Wire\Plugins\ExportPlugin::class,

    'config' => [
        'export' => [
            'format' => 'xlsx',
        ],
    ],
],
```

`hooks.strict` rozhoduje, co udělá typovaný hook listener, který vrátí něco jiného než svůj payload nebo `null`: `true` vyhodí `HookContractException` se jménem listeneru, `false` zaloguje varování a výchozí `null` se řídí `app.debug`. Viz [Hooky](../core/plugins/hooks.md#kdyz-callback-vrati-neco-jineho).

`hooks.isolate` vyjmenuje hooky, jejichž listenery se izolují: ten, který vyhodí výjimku, se nahlásí a přeskočí, místo aby shodil stránku — kromě doby, kdy je zapnutý `hooks.strict`. Každý nevyjmenovaný hook propaguje. `hooks.slow_listener_ms` zaloguje každý listener pomalejší než tolik milisekund; `null` neměří nic. Viz [Když listener vyhodí výjimku](../core/plugins/hooks.md#kdyz-listener-vyhodi-vyjimku).

```php
'hooks' => [
    'strict' => env('WIRE_HOOKS_STRICT'),
    'isolate' => [],                                                // např. ['admin.topbar.end']
    'slow_listener_ms' => env('WIRE_HOOKS_SLOW_LISTENER_MS'),
],
```

Třídy pluginů, životní cyklus, závislosti, makra, hooky, type registry, query pipes a konfiguraci pluginů viz [Core Pluginy](../core/plugins/index.md).

### Modaly

Hodnoty šířky modalu jsou size tokeny ve stylu Tailwindu jako `sm`, `md`, `lg`, `xl`, `2xl` nebo `full`.

```php
'modals' => [
    'default_width' => 'lg',
    'slide_over_width' => 'xl',
    'close_on_click_away' => false,
    'close_on_escape' => true,
    'mobile' => 'sheet', // 'sheet' | 'full-screen' | 'dialog'
],
```

Modální akce a slide-overy viz [Core Modaly](../core/modals.md).

<a id="mobile"></a>
### Mobil

Plovoucí panely (rozbalovací nabídky, menu skupin akcí, select/date/tag pickery, panely filtrů a přepínání sloupců tabulky) a mobilní varianty modalů se pod breakpointem zobrazí jako **bottom sheet**. Toto jsou globální výchozí hodnoty — každá komponenta je přepisuje u své instance.

```php
'mobile' => [
    // Zobrazit plovoucí panely jako bottom sheet na mobilu. false = klasický
    // plovoucí panel ukotvený k triggeru všude.
    'sheet' => env('WIRE_MOBILE_SHEET', true),

    // Breakpoint, pod kterým se panely stanou sheetem:
    //   'sm' (< 640px, telefony — výchozí)
    //   'md' (< 768px, včetně malých tabletů)
    //   'lg' (< 1024px, včetně tabletu na výšku)
    'breakpoint' => env('WIRE_MOBILE_BREAKPOINT', 'sm'),

    // Pod breakpointem vykreslit vlastní <select> / vstup data / času
    // prohlížeče místo vlastního prvku, všude, kde nějaký existuje.
    'native' => env('WIRE_MOBILE_NATIVE', false), // [tl! focus]

    // Pod breakpointem vykreslit prvek dělaný pro palec: kolečko pro datum a
    // čas, seznam přes celou výšku pro selecty. Vyhrává nad 'native'.
    'touch' => env('WIRE_MOBILE_TOUCH', false), // [tl! focus]
],
```

Přepisy u jednotlivých komponent (vyhrávají nad globálními výchozími):

```php
// Sheet zap/vyp
Select::make('role')->options([...])->sheetOnMobile(false);   // vynutit plovoucí
Select::make('country')->searchable()->sheetOnMobile();       // vynutit sheet i když searchable
$table->sheetOnMobile(false);                                 // panely filtrů + přepínání sloupců

// Breakpoint (sm | md | lg)
Select::make('role')->mobileBreakpoint('lg');                 // sheet až do 1024px
$table->mobileBreakpoint('md');
ActionGroup::make([...])->mobileBreakpoint('md');
Action::make('edit')->form([...])->slideOverOnMobile()->mobileBreakpoint('md');

// Nativní prvek prohlížeče pod breakpointem, vlastní nad ním
DateTimePicker::make('starts_at')->nativeOnMobile();          // vlastní kolečko data telefonu [tl! focus:start]
SelectFilter::make('status')->nativeOnMobile(false);          // ponechat combobox i při 'native' => true
Select::make('customer_id')->touchOnMobile();                 // dotykový seznam přes celou výšku, i s hledáním [tl! focus:end]
```

```blade
<x-wire::dropdown :sheet-on-mobile="false" :breakpoint="'md'">…</x-wire::dropdown>
```

Priorita: jednotlivá komponenta (`->sheetOnMobile()` / `->mobileBreakpoint()`) > searchable-auto-floating > globální konfigurace. Searchable selecty jsou defaultně plovoucí, aby vyhledávací pole zůstalo použitelné. Sheety automaticky přidávají safe-area padding, úchyt pro zavření tažením a focus trap.

`touch` i `native` mění prvek samotný, ne jeho panel, a pro všechny prvky platí
jedno pořadí přednosti: `->native()` (prvek prohlížeče všude) >
`->touchOnMobile()` / `touch` > `->nativeOnMobile()` / `native`. `touch` vykreslí
prvek dělaný pro palec — kolečko pro datum nebo čas, seznam v bottom sheetu
s 48px řádky, 16px písmem a hledáním nahoře pro select — a na rozdíl od prvku
prohlížeče si ponechá všechno, co pole umí: vzdálené hledání, vytvoření možnosti,
zakázané dny. Viz [dotykový seznam na telefonu](../forms/fields/select.md#dotykovy-seznam-na-telefonu)
a [dotykové kolečko na telefonu](../forms/fields/date-time-picker.md#dotykove-kolecko-na-telefonu).

`native` nemění panel prvku, ale prvek samotný. Každý select a picker, který má
protějšek v prohlížeči — `Select`, `BelongsToSelect`, `DateTimePicker`,
`TimePicker`, `SelectFilter`, `TernaryFilter` — vykreslí oba a CSS na stejném
breakpointu ukáže pod ním prvek prohlížeče a nad ním vlastní prvek, takže se pro
takové pole žádný sheet nekreslí. Prvek, který by přechodem o něco přišel, zůstává
vlastní na každé obrazovce — select se vzdáleným hledáním nebo s vytvářením či
úpravou možnosti; vše ostatní je nativní. Krok hodin se stane nativním
`<select>` slotů (u data a času vedle nativního data), protože iOS `step`
časového vstupu ignoruje, a meze pickerů hlídá server, protože kolečko telefonu
je ignoruje. Explicitní `->native(false)` pole
z globálního přepínače také vyřadí; `->nativeOnMobile()` ho vrátí zpět.

### Průvodci

Kde si [průvodce](../core/tours.md) pamatuje, co o kom ví: které průvodce
dokončil nebo přeskočil, ke kterému kroku došel v tom, který opustil v půlce, a
které si odložil. Je to úložiště preferencí s vlastním výchozím driverem, `session` místo `null`,
protože průvodce nad úložištěm, které zapomíná, by stejného člověka přerušoval
při každém načtení stránky.

```php
'tours' => [
    'postpone' => env('WIRE_TOURS_POSTPONE', 3),                 // „Odložit“, než se průvodce přestane ptát // [tl! focus]

    'preferences' => [
        'default' => env('WIRE_TOURS_DRIVER', 'session'),        // přihlášení uživatelé
        'guest' => env('WIRE_TOURS_GUEST_DRIVER', 'session'),    // hosté
        'drivers' => [
            'null' => NullPreferenceDriver::class,
            'session' => SessionPreferenceDriver::class,
            'database' => DatabasePreferenceDriver::class,       // „jednou provždy" — potřebuje migraci
        ],
    ],
],
```

`postpone` je počet, kolikrát smí být [welcome blok](../core/tour-welcome.md)
průvodce odbyt tlačítkem „Odložit“, než se průvodce zaznamená jako viděný a
přestane se ptát. Každé „Odložit“ ho položí na dobu dané session; nula tlačítko
odstraní a průvodce může číslo přepsat přes `->postpone(int $times)`.

Panel průvodce se pod `mobile.breakpoint` výše přichytí ke spodnímu okraji
obrazovky. Viz [Tour → Zapamatování](../core/tours.md#zapamatovani).

### Responzivní obrázky

```php
'images' => [
    'sizes' => env('WIRE_IMAGE_SIZES', '100vw'),
],
```

Obrázek, jehož `srcset` vyjmenovává šířky (`… 640w, … 1280w`), se vybírá podle
toho, jak široce se vykreslí, a to prohlížeč čte z `sizes`. Tuto hodnotu mu dá
image entry, image column i `<x-wire::file-thumb>`, když povrch žádnou neurčil;
`->sizes()` nebo `sizes=` má přednost. Hustotní srcset (`… 1x, … 2x`) ji nedostane
nikdy — vybírá ho obrazovka. Viz
[ImageColumn → Responzivní obrázky](../table/columns/image.md#responzivni-obrazky).

## Forms

Konfigurace `wire-forms` řídí výchozí hodnoty data a času, zápis částek a telefonních
čísel, uploady a toolbar rich editoru.

```php
return [
    'date_format' => 'd.m.Y',
    'time_format' => 'H:i',
    'datetime_format' => 'd.m.Y H:i',
    'first_day_of_week' => 1,

    'money' => [                                            // [tl! focus:start]
        'currency' => 'CZK',
        'decimal_separator' => ',',
        'thousands_separator' => ' ',
    ],

    'phone' => [
        'countries' => [],
        'default_country' => null,
    ],                                                      // [tl! focus:end]

    'file_upload' => [
        'disk' => env('WIRE_FORMS_UPLOAD_DISK', 'public'),
        'directory' => 'uploads',
    ],

    'rich_editor' => [
        'toolbar' => [
            'bold', 'italic', 'underline', 'strike',
            'h2', 'h3',
            'bulletList', 'orderedList',
            'link', 'blockquote', 'codeBlock',
            'undo', 'redo',
        ],
    ],
];
```

`money` říká, jak [MoneyInput](../forms/fields/money-input.md) zapíše částku, pokud pole neurčí jinak,
a `phone` je nabídka [PhoneInputu](../forms/fields/phone-input.md) — prázdný seznam `countries` nabídne
celou tabulku předvoleb a seznam je zároveň validací.

Pro přesun uploadů na jiný filesystem disk použijte `WIRE_FORMS_UPLOAD_DISK`:

```env
WIRE_FORMS_UPLOAD_DISK=s3
```

Volby specifické pro pole viz [Reference polí](../forms/fields/index.md).

## Tabulky

Konfigurace `wire-table` určuje výchozí chování tabulek v celém projektu,
nastavení textových polí upravovaných přímo v tabulce, ovladač notifikací
a způsob ukládání uživatelských voleb. Výslovné nastavení konkrétní tabulky má
před těmito výchozími hodnotami přednost.

Jde o nejdůležitější klíče:

```php
'defaults' => [
    'per_page' => 10,
    'per_page_options' => [10, 25, 50, 100],
    'searchable' => true,
    'sortable' => true,
    'hoverable' => true,
    'striped' => false,
    'performance_mode' => false,
    'gestures' => null,              // [tl! focus:start]
    'visible_layout_only' => true,
    'inactive_rows' => null,         // [tl! focus:end]
],

'text_input' => [
    'save_on_blur' => true,
    'save_on_enter' => true,
    'live_validation' => false,
    'live_debounce' => 500,
],

'notification_driver' => null,

'preferences' => [
    'default' => env('WIRE_TABLE_PREFERENCES_DRIVER', 'null'),
    'guest' => env('WIRE_TABLE_PREFERENCES_GUEST_DRIVER', 'session'),
],
```

`per_page` a `per_page_options` určují výchozí počet řádků na stránku a možnosti
ve voliči velikosti stránky. Klíče pro vyhledávání, řazení, zvýraznění při najetí
kurzorem a pruhování zapínají nebo vypínají příslušné funkce.

`gestures` přijímá `null`, `true`, `false` nebo mapu názvů funkcí na booleovské
hodnoty. `null` zachovává vestavěné výchozí chování; například navigace klávesnicí,
výběr rozsahu i výběr tažením zůstávají vypnuté, dokud je výslovně nezapnete. Volání
`gestures()` na konkrétní tabulce má přednost. Viz [Vrstva gest](../table/gestures.md).

`visible_layout_only` je ve výchozím stavu `true`. U tabulky používající
`stackedOnMobile()` server vykreslí pouze rozvržení určené cookie s informací o
šířce obrazovky; pokud cookie chybí, vykreslí obě rozvržení. Nastavte `false`,
pokud potřebuje klientský kód pracovat i se skrytým rozvržením. Viz
[Pokročilé funkce](../table/advanced.md).

`performance_mode` je ve výchozím stavu `false`. Nastavte `true`, aby se každá
tabulka vykreslovala ve výkonovém režimu: žádné přechody uvnitř tabulky a každý
řádek těla ve vlastní vrstvě, takže přesun fokusu na široké editovatelné mřížce
překreslí řádek místo celé tabulky. Volání `performanceMode()` na konkrétní
tabulce má přednost. Viz [Pokročilé funkce](../table/advanced.md#vykonovy-rezim).

`inactive_rows` určuje vzhled a oprávnění řádků označených metodou
`rowInactive()` v celém projektu. Hodnota `null` zachová vestavěné výchozí
chování; konfigurátor konkrétní tabulky může změnit jednotlivé volby. Viz
[Neaktivní záznamy](../table/inactive-records.md).

Hodnoty v `text_input` jsou výchozím nastavením pro `TextInputColumn`: ukládání
při opuštění pole nebo stisku Enter, průběžná validace a prodleva před její
aktualizací v milisekundách. Nastavení konkrétního sloupce má přednost.

Pokud `notification_driver` ponecháte jako `null`, tabulky použijí ovladač
nastavený v `wire-core.notifications.default`. Vlastní třídu ovladače zadejte
jen tehdy, když mají tabulky používat jiný způsob odesílání notifikací.

`preferences.default` vybírá úložiště pro přihlášené uživatele,
`preferences.guest` pro nepřihlášené návštěvníky. Ukládání zapnete pro konkrétní
tabulku metodou `rememberColumns('stable-key')`. Uloží se viditelnost sloupců
a volba, zda mají být podřádky rozbalené, nebo sbalené. Pojmenované uložené
pohledy používají stejné úložiště. Dostupné ovladače jsou `null` (bez ukládání),
`session` a `database`; jejich třídy najdete v `preferences.drivers`.
Databázový ovladač používá tabulku `wire_preferences` z `wire-core`; migraci
publikujte a spusťte příkazem
`php artisan vendor:publish --tag="wire-core::migrations"`. Viz
[Pokročilé funkce](../table/advanced.md).

Viz [Přehled tabulek](../table/overview.md), [Sloupce](../table/columns/index.md) a [Exporty](../table/exports.md).

## Sortable

Konfigurace `wire-sortable` řídí řazení řádků.

```php
return [
    'order_column' => 'sort_order',
    'sortablejs_cdn' => null,
    'animation' => 150,
    'reorder_limit' => 1000, // kolik řádků režim řazení načte nejvýš; 0 nebo null načte vše
    'user_model' => 'App\\Models\\User',
    'user_key_type' => 'id', // 'uuid' / 'ulid' pro neceločíselné klíče uživatele
];
```

`sortablejs_cdn` je ve výchozím stavu `null`, protože SortableJS je zkompilovaný přímo
do bundlu balíčku — řazení nepotřebuje žádný CDN request, takže funguje offline i pod
přísnou CSP. Nastavte ho jen tehdy, když **váš vlastní** kód potřebuje globální
`window.Sortable`: tag se pak načte *navíc* k bundlu, nikdy místo něj, a drag
controller používá zabundlovanou kopii tak jako tak.

Režim řazení zahodí stránkování, pokud si tabulka neřekne o `paginatedWhileReordering()`, takže `reorder_limit` omezuje, co načte: ve výchozím stavu prvních 1 000 řádků v pořadí sloupce pořadí. Přetažení jen prohodí pozice řádků, které přesunulo, takže řádků za limitem se nikdy nedotkne, a hledání a filtry zůstávají aktivní, aby šlo dosáhnout i na ně.

Nastavte `user_key_type` na `uuid` nebo `ulid` (před spuštěním migrace pořadí sloupců), když váš model uživatele používá neceločíselný primární klíč.

Viz [Instalace Sortable](../sortable/installation.md).

## Routy a panely

Routy každého balíčku jsou skupina — `panel` (stránky resource), `zones`,
`tenant-entry`, `exports` (streamované stažení exportu tabulky) a to, co
přinesou nainstalované moduly (`tenants`, `auth-codes`, `media`) —
a žádný provider žádnou neregistruje. Každou umisťuje aplikace:
voláním `Route::wire('panel')` v `routes/web.php` uvnitř vlastní skupiny, nebo
záznamem ve `wire-core.routes`, který zaregistruje jediný route soubor frameworku.

```php
// config/wire-core.php
'routes' => [
    'defaults' => [],                  // pod každým záznamem
    'groups' => [                      // [tl! focus:start]
        'admin' => ['uses' => 'panel', 'prefix' => 'admin', 'middleware' => ['web', 'auth', 'can:admin']],
        'business' => ['uses' => 'panel', 'prefix' => 'business', 'only' => ['orders']],
    ],                                 // [tl! focus:end]
    'authenticate_after' => [],        // vlastní přihlašovací middleware, spuštěný před stráží
],
```

Záznam bere atributy skupiny Laravelu (`prefix`, `domain`, `middleware`,
`without_middleware`, `as`, `where`, `namespace`, `scope_bindings`), `can`, vlastní
volby skupiny a `routes` pro jednotlivé routy. Záznam pojmenovaný jinak než jeho
skupina je zóna té skupiny. Ve výchozím stavu se neregistruje nic, panel začíná
od `['web', 'auth']` a `auth` si nechá, ať záznam jmenuje cokoli, a skupiny
z configu se matchují před `routes/web.php`. `authenticate_after` vyjmenuje
vlastní middleware, který někoho přihlašuje — viz
[vlastní přihlašovací middleware](../panels/routing.md#vlastni-prihlasovaci-middleware).

`wire-panels` si nechává jen to, kam vedou dvě adresy — `routes.zone_entry.primary`
a `.view` pro adresu nad zónami, `routes.tenant_entry.view` pro holou adresu
tenantové zóny:

```php
// config/wire-panels.php
'routes' => [
    'zone_entry' => ['primary' => null, 'view' => null],
    'tenant_entry' => ['view' => null],
],
```

Celou tabulku viz [Routování § Popis skupin v configu](../panels/routing.md#popis-skupin-v-configu),
zóny [Zóny](../panels/routing.md#zony).

## Boost

Konfigurace `wire-boost` řídí MCP server AI nástrojů. Dva nástroje spouštějící kód jsou ve výchozím stavu vypnuté.

```php
return [
    'server' => [
        'name' => 'WireStack Boost',
        'version' => '1.0.0',
    ],
    'tools' => [
        'database_query' => env('WIRE_BOOST_DATABASE_QUERY', false),
        'tinker' => env('WIRE_BOOST_TINKER', false),
        'tinker_outside_local' => env('WIRE_BOOST_TINKER_OUTSIDE_LOCAL', false), // [tl! focus]
        'browser_logs' => env('WIRE_BOOST_BROWSER_LOGS', true),
    ],
    'scan' => [
        'paths' => [app_path()], // kde list-wire-components hledá
    ],
    'docs' => [
        'paths' => [], // extra Markdown adresáře pro search-wire-docs
    ],
    'browser_logs' => [
        'path' => storage_path('wire-boost/browser.log'),
        'max_entries' => 50,
    ],
];
```

Zapněte `database-query` a `tinker` jen když důvěřujete agentovi připojujícímu se k serveru. `database-query` běží na úrovni databázového driveru jen pro čtení, ať příkaz říká cokoli. `tinker` běží jen v lokální aplikaci (`APP_ENV=local`), i když je zapnutý; `tinker_outside_local` ho pustí i kamkoli jinam. Viz
[MCP Server a nástroje](../boost/mcp-tools.md).

## Audit

Nastavení audit logu žije v `config/wire-core.php`:

```php
'audit' => [
    'enabled' => env('WIRE_AUDIT_ENABLED', true),
    'model' => \NyonCode\WireCore\Audit\AuditEntry::class,
    'user_model' => env('WIRE_AUDIT_USER_MODEL', 'App\\Models\\User'),
    'events' => null,
    'exclude_columns' => [
        'password',
        'remember_token',
    ],
    'retention_days' => null,
],
```

Nastavte `events` na pole, když chcete logovat jen vybrané typy událostí:

```php
'events' => ['created', 'updated', 'deleted'],
```

Nastavení, použití modelu a prořezávání viz [Audit Log](../core/audit.md).

## Admin

Shell publikuje jediný blok a je to brand — všechno ostatní kolem něj je markup,
který si napíšete (viz [Admin shell](../admin/overview.md)):

```php
// config/wire-admin.php
'brand' => [
    'name' => null,        // fallback je config('app.name')
    'logo' => null,        // široké menu — cesta pod public/, nebo URL
    'logo_dark' => null,   // tmavá varianta téhož
    'mark' => null,        // 64pixelová lišta — fallback je iniciála aplikace
    'height' => 28,        // vykreslená výška loga v pixelech
    'url' => null,         // kam brand odkazuje — výchozí je kořen panelu
],
```

Proč jsou podoby loga dvě a proč se volí dřív, než se stránka vykreslí:
[Branding a motiv](../admin/branding.md#logo-v-liste).

Menu má jeden vlastní přepínač, filtr nad sebou — co dělá a proč to není druhé
hledání: [Sidebar](../admin/sidebar.md#filtrovani-menu).

```php
// config/wire-admin.php
'layout' => [
    'navigation' => 'sidebar', // 'sidebar' | 'top' — viz Layout § Menu jako pruh
    'user' => 'topbar',        // 'topbar' | 'sidebar' — kde sedí menu účtu
    'rail_toggle' => 'topbar', // 'topbar' | 'sidebar' — kde sedí sbalovací tlačítko
],
'navigation' => [
    'filter' => 'auto',        // 'auto' | 'always' | 'never'
    'filter_threshold' => 12,  // 'auto' ho ukáže od tolika řádků výš
],
```

## Moduly

Každý hotový modul publikuje vlastní config a jeho klíče jsou popsané na stránce
modulu, ne tady — modul je celá oblast a jeho volby dávají smysl vedle obrazovek,
které mění:

| Soubor | Co konfiguruje | Stránka |
| --- | --- | --- |
| `wire-module-users.php` | Uživatelský model, resource, role a týmy, profilová obrazovka | [Uživatelé](../modules/users.md) |
| `wire-module-auth.php` | Které obrazovky auth modul registruje, jaké routy si bere a čtyři toky jednorázových kódů | [Přihlašování](../modules/auth.md) |
| `wire-module-settings.php` | Tabulka nastavení, její cache a skupiny, které obrazovka ukazuje | [Nastavení](../modules/settings.md) |
| `wire-module-notifications.php` | Zvoneček, jeho panel a tabulka uložených notifikací | [Notifikace](../modules/notifications.md) |
| `wire-module-audit.php` | Auditní obrazovka nad stopou, kterou zapisuje `wire-core` | [Audit](../modules/audit.md) |
| `wire-module-media.php` | Disky, konverze, povolené typy a picker | [Média](../modules/media.md) |
| `wire-module-tenants.php` | Model firmy, kdo ji smí zaregistrovat, pozvánky, rezervované slugy | [Firmy](../modules/tenants.md) |

## Zbytek `wire-core`

Čtyři klíče v `config/wire-core.php` jsou deklarace, ne nastavení, a každý je
popsaný tam, kde se vysvětluje věc, kterou deklaruje:

| Klíč | Co drží | Stránka |
| --- | --- | --- |
| `resources` | Třídy resourců, které aplikace registruje | [Resources → Registrace](../panels/resources.md#registrace) |
| `dashboards` | Třídy dashboardů, stejným způsobem | [Dashboardy](../core/widgets/dashboards.md) |
| `discover` | Adresáře, ve kterých hledat resource, dashboardy a stránky wire-panels — `'resources' => [namespace => adresář]`, vypnuté, dokud se nic nepojmenuje | [Resources](../panels/resources.md#jak-je-najit-samy) |
| `tenancy` | `enabled` a `column`, na který se aplikuje tenant scope | [Autorizace](authorization.md) |

`config/wire-table.php` obsahuje také nastavení `preferences`. Určuje úložiště
viditelnosti sloupců a volby rozbalení podřádků u tabulek, které ukládání zapnou,
a ovladač pro pojmenované pohledy (`null`, `session` nebo `database`). Klíč
`guest` určuje ovladač pro nepřihlášené návštěvníky. Viz
[Pokročilé funkce](../table/advanced.md).
