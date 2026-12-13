---
order: 80
summary: Knihovna souborů — nahrání vytvoří záznam, smazání záznamu smaže soubor a náhledy jdou z disku, na kterém soubor leží.
---

# Modul médií

Nahrát, najít, smazat. Záznam a soubor jsou jedna věc: smazání záznamu smaže
soubor, protože knihovna, která po sobě nechává sirotky, zaplní disk, na který se
nikdo nedívá.

```bash
composer require nyoncode/wire-module-media
php artisan wire-module-media:install
php artisan migrate
php artisan storage:link
```

## Jak to funguje

**Disk je uložený u každého záznamu.** Je součástí adresy souboru — stejná cesta
znamená jiný soubor na `public` a na `s3` — takže změna nastaveného disku přesune
nová nahrání a stará nechá čitelná.

**Metadata se čtou z disku, ne z prohlížeče.** Mime typ a velikost jsou to, čím
uložený soubor doopravdy je; co o sobě nahrání tvrdilo, je tvrzení.

**Záznam se ukládá spolu s formulářem** pomocí `using()`. Při rozšiřování
formuláře je důležité počítat s tím, že souborová pole se převedou do uložené
podoby **až po** `mutateDataBeforeSave()`. Kód, který čte `path` dříve, proto
získá cestu k dočasnému nahrání, nikoli k uloženému souboru.

**Z editace obrázku vzniká ve výchozím případě nový soubor.** Přepsat bajty pod
cestou, na kterou už míří jiné záznamy, je způsob, jak knihovna tiše změní, co
ukazuje publikovaná stránka — takže obvyklý výsledek editoru je nový záznam a ten
druhý je za varováním, které pojmenuje, co rozbije. Viz
[Editace obrázku](#editace-obrazku).

## Konfigurace

```php
// config/wire-module-media.php
'disk' => 'public',                 // ukládá se i na každý řádek: změna přesune jen nové uploady [tl! focus]
'directory' => 'media',
'table' => 'wire_media',
'folders_table' => 'wire_media_folders',

'accepts' => [],                    // MIME typy nebo přípony; prázdné přijme vše, co pustí vaše pravidla [tl! focus:start]
'refuses' => ['html', 'svg', 'js', 'php', 'text/html', /* … */], // odmítne se, ať `accepts` říká cokoli
'max_size' => 10240,                // v kilobajtech, v jednotce pravidel Laravelu [tl! focus:end]

'route' => [
    'enabled' => true,              // jediná cesta, kterou se soubory z neveřejného disku dostanou do prohlížeče
    'prefix' => 'wire-media',
    'middleware' => ['web', 'auth'],
    'automatic' => true,            // umístí skupinu rout `media`, dokud to neudělá aplikace
],

'thumbnails' => [
    'enabled' => true,
    'width' => 400,                 // dlaždice: nejdelší hrana, nikdy se nezvětšuje
    'sizes' => ['row' => 96, 'preview' => 1200], // i výřez: 'card' => ['width' => 800, 'height' => 450]
    'avif' => false,                // AVIF kopie vedle každé WebP, kde ji server umí zakódovat
    'directory' => 'thumbnails',
    'queue' => false,               // true, nebo jméno fronty, tam kde skutečně běží worker
    'visibility' => null,           // null: každá kopie stejně neveřejná jako její originál
    'responsive' => [
        'widths' => [],             // např. [320, 640, 1280, 1920]: srcset v šířkách; prázdné nevyrobí nic
        'conversions' => [],        // vlastní seznam jedné velikosti: ['preview' => [480, 960, 1440]]
    ],
],

'urls' => [
    'temporary' => false,           // podepsaná adresa rovnou na neveřejný disk, který ji umí podepsat
    'expiry' => 60,                 // minuty; adresa platí jednu až dvě takové doby
],

'tenancy' => 'auto',                // čte se jen se zapnutou tenancy ve wire-core; viz Tenancy níže

'navigation' => [
    'group' => 'content',
    'label' => null,                // null použije vlastní nadpis skupiny modulu
    'icon' => 'outline:photo',
    'sort' => 80,
],
```

Každý blok má níž vlastní sekci: [Neveřejné soubory a kdo je smí
vidět](#neverejne-soubory-a-kdo-je-smi-videt) pro routu, [Tenancy](#tenancy) pro
`tenancy`, [Náhledy](#nahledy) pro velikosti a frontu, [Výřez kolem
ohniska](#vyrez-kolem-ohniska) pro velikost s pevným poměrem stran, [AVIF vedle
WebP](#avif-vedle-webp) pro `avif`, [Responzivní
šířky](#responzivni-sirky) pro `responsive` a [Podepsané
adresy](#podepsane-adresy) pro `urls`. Tři klíče sekci nemají, protože k nim není víc než řádek
výš:

- **`accepts` a `max_size`** jsou vlastní pravidla knihovny pro upload. Prázdné
  `accepts` znamená, že knihovna neodmítne nic, co projde vaší validací — což se
  hodí u neveřejné knihovny a je to špatná výchozí hodnota u té, kam nahrává
  kdokoli.
- **`refuses`** se odmítne, ať `accepts` říká cokoli: typy, které prohlížeč
  spustí, místo aby je zobrazil, mezi nimi `html`, `htm`, `xhtml`, `mht`, `svg`, `svgz`,
  `xml`, `xsl`, `js`, `mjs`, `php`, `phtml`, `phar` a jejich MIME typy. Na
  výchozím disku `public` se uložený soubor podává z vlastního originu aplikace,
  takže HTML stránka nebo SVG se skriptem by běžely se session každého, kdo jejich
  odkaz otevře. Položka se čte jako u `accepts` — MIME typ, když obsahuje lomítko,
  jinak přípona — a porovnává se se jménem, se kterým soubor přišel, s typem,
  který tvrdil prohlížeč, **i** s typem, kterým se ukážou jeho bajty, takže
  stránka přejmenovaná na `photo.png` se odmítne také. Odmítnutý upload selže se
  zprávou `wire-module-media::messages.refused_type` a soubor, který pole
  formuláře v tom požadavku už uložilo, se smaže, místo aby zůstal na disku.
  Cesta se nikdy nesmaže jen proto, že ji uvedl stav formuláře: stránka
  vytvoření bere jen čerstvě nahraný soubor a cestu napsanou klientem odmítne. Seznam vyprázdněte
  jen u knihovny, která soubory podává z jiného originu nebo jen přes routu ke
  stažení.
- **`table` a `folders_table`** pojmenovávají, kde leží řádky — pro aplikaci,
  která už tabulku `media` měla, když tahle přišla.

Texty jsou publikovatelný překladový soubor a markup publikovatelný pohled —
`wire-module-media::translations` a `…::views`; co to stojí, říká
[Vzhled → Lokalizace](../start/theming.md#lokalizace) a
[Přepis pohledů](../start/theming.md#prepis-pohledu).

## Složky

Složka je **záznam, ne adresář**. Když soubor zařadíte jinam, na disku se nehne
nic — a je to záměrná výměna: přesun bajtů by změnil URL souboru, na který už
odkazuje publikovaná stránka, a uklizený bucket za rozbitý obrázek na živé
stránce nestojí. Rozložení na disku zůstává takové, jaké říká `directory`; strom
je to, co vám knihovna ukazuje.

```php
use NyonCode\WireModuleMedia\Models\MediaFolder;

$brand = MediaFolder::createIn(null, 'Brand');       // [tl! focus:3]
$logos = MediaFolder::createIn($brand, 'Logos');

$logos->moveTo(null);                                 // zpátky do kořene
```

Každá složka si ukládá **celou cestu**, místo aby procházela rodiče: drobečková
navigace se kreslí na každé obrazovce knihovny a procházení je jeden dotaz na
úroveň. Přejmenování nebo přesun složky přepíše cesty pod ní — to je cena té
volby a důvod, proč jsou tyhle dvě operace jediné, které sahají na víc než jeden
řádek.

Každé odmítnutí přichází z modelu jako `MediaException` s větou, která říká, co
neudělá a proč:

| Odmítne | Protože |
| --- | --- |
| Dvě složky se stejným názvem vedle sebe | V drobečkové navigaci je nelze rozlišit |
| Přesun složky do sebe nebo do své podsložky | Do té větve by se už nešlo dostat |
| Smazání složky, ve které ještě něco je | Smazání složky nesmí být způsob, jak přijít o soubory bez zeptání |

Obrazovka je odchytí a ukáže notifikaci. Žádné z nich znovu nekontroluje — právě
proto dostane konzolový příkaz i váš vlastní kód stejnou odpověď jako obrazovka.

## Obrazovka knihovny

Úvodní stránka je správce souborů, ne tabulka: vlevo strom složek, vpravo mřížka
nebo seznam a drobečková navigace, po které se dá vyjít ven.

- **Přetáhněte soubory z plochy** kamkoli do pravého panelu a nahrají se do
  složky, na kterou se právě díváte. **Nahrát celou složku** umí tlačítko vedle
  Nahrát — soubory se založí do složky, na kterou se díváte, protože složka je
  tady záznam a vyrobit jich potichu čtyři podle adresáře, který někdo náhodou
  přetáhl, není rozhodnutí, které má tahle obrazovka dělat.
- **Zásobník** hlásí každý soubor dávky: uloženo, už tu bylo — s odkazem na
  záznam, který si knihovna nechala — nebo odmítnuto, i s důvodem. Přežije
  otevření jiné složky, což je přesně to, co člověk dělá, když dlouhá dávka ještě
  běží. „3 se nepodařilo“ v toastu je věta, kvůli které si ty tři musí najít sám.
- **Přetáhněte dlaždici na složku** a založí se tam; složku na složku a přesune
  se celá větev. Dlaždice, která je **součástí výběru, táhne celý výběr**. Sbalená
  větev, nad kterou při tažení chvíli podržíte kurzor, se sama rozbalí a **každý
  stupeň drobečkové navigace je cíl pro puštění** — tak se soubor vrátí o úroveň
  výš, aniž byste jeho složku hledali ve stromu.
- **`⌘X` a `⌘V`** dělají totéž bez myši: vyjmout výběr, otevřít složku, vložit.
  Tažení přes třicet složek hluboký strom není gesto, které zvládne každý, a na
  dotykové obrazovce to není gesto vůbec.
- **Strom se skládá**, pamatuje si, co jste nechali otevřené, a u každé složky
  nese počet souborů z jednoho seskupeného dotazu.
- **Výběr** zaškrtávátky pro hromadný přesun nebo smazání. Lišta, která se
  objeví, zůstává dole a mřížka se posouvá pod ní: výběr vzniká scrollováním
  a lišta nahoře je lišta, ke které se musíte vracet. Mazání jde schválně po
  jednom — hromadné by nespustilo modelovou událost, která maže soubor, a bajty
  by zůstaly bez záznamu, který na ně ukazuje.
- **Seznam je seznam**: řaditelné hlavičky přes název, druh, velikost, rozměry,
  složku a datum nahrání. Hlavičky nastavují tentýž `sort`, který používá lišta
  i URL, takže seřazený pohled je pořád něco, co jde někomu poslat — a čtyři
  slova, která tam bývala, dál fungují v odkazu, který si někdo uložil.
- **Přejmenování** mění, pod čím je soubor *veden*, nikdy kde je uložený.
- **Ohnisko** obrázku nastavíte v jeho panelu detailu: klikněte na místo, které
  má zůstat vidět, posuňte ho šipkami, nebo napište dvě čísla. Výběr nabízí totéž
  přes tlačítko s hledáčkem na každém obrázku — viz [Výřez kolem
  ohniska](#vyrez-kolem-ohniska).
- **Hledání prochází celou knihovnu**, ne otevřenou složku. Hledat jen tam, kde
  zrovna stojíte, je způsob, jak soubor, který si nikdo nepamatuje založit,
  zůstane ztracený.

<!-- preview: landing-media -->

## Neveřejné soubory a kdo je smí vidět

Disk, který aplikace **publikuje** — tedy má `url` ve svém záznamu ve
`filesystems.disks` — odpoví vlastní adresou a prohlížeč si soubor stáhne přímo.
To je nejrychlejší možná varianta a nic z tohohle na ni nesahá.

Disk, který nepublikujete, takovou adresu nemá a knihovna dřív odpověděla
`null`: prázdné dlaždice, chybějící odkaz ke stažení, nikde vysvětlení. Takové
soubory teď proudí přes vlastní route modulu.

```php
'route' => [ // [tl! focus:4]
    'enabled' => true,
    'prefix' => 'wire-media',
    'middleware' => ['web', 'auth'],
    'automatic' => true,
],
```

**Routa je skupina, kterou umisťuje vaše aplikace**, jako každá skupina rout
frameworku — žádný service provider ji neregistruje. `php artisan wire:install`
ji zapíše do `routes/web.php` v kroku *Media routes*, pod prefixem a middlewarem,
které dnes jmenuje konfigurace, takže URL zůstanou, jaké byly:

```php
// routes/web.php
Route::middleware(['web', 'auth'])->prefix('wire-media')->group(function () {
    Route::wire('media');                 // `show` a `download`, pod pevnými jmény
});
```

Nebo ji pojmenujte jako položku `media` v `wire-core.routes.groups`, která
vychází z `wire-module-media.route.prefix` a `.middleware`. Jména rout jsou pevná
(`wire-media.show`, `wire-media.download`), protože se z nich skládá URL každého
souboru.

**Stráž jde se skupinou.** `Route::wire('media')` dá
`wire-module-media.route.middleware` bez `web` na obě routy sám, takže soubor
zůstane přesně tak soukromý, jak říká config, ať volání sedí kdekoli — ve skupině,
která zapomněla `auth`, i mimo všechny skupiny. Nastavte klíč na `['web']` a
soubory dostane každý s odkazem, nebo stráž odeberte tam, kde skupinu umisťujete,
přes `without_middleware: ['auth']` ([vlastní stráž skupiny](../panels/routing.md#vlastni-straz-skupiny)).
Prefix se takhle nenese: holé volání odpovídá na `/{media}`, takže `prefix()`
kolem něj nechte.

**`automatic` udrží aktualizovanou aplikaci v chodu.** Každá instalace z doby
před touto skupinou měla routu, aniž by o ni žádala, a v den, kdy by zmizela, by
přišla o URL každého neveřejného souboru. Dokud je tedy `route.automatic`
(`WIRE_MEDIA_ROUTE_AUTOMATIC`) zapnuté — výchozí stav —, aplikace, jejíž soubor
rout `media` neumisťuje a jejíž konfigurace ji nejmenuje, ji dostane umístěnou na
stejné adrese a pod stejnými jmény. Umístit skupinu sami nebo ji pojmenovat ve
`wire-core.routes.groups` (i jako `false`) to vypne; stejně tak nastavení na
`false`.

**„Publikovaný“ znamená klíč `url` na disku, ne to, co říká `Storage::url()`.**
Laravel odpoví `/storage/{path}` pro *jakýkoli* lokální disk, ať ta adresa vede
kamkoli — je to pohodlí pro disk `public` a chybný odhad pro každý jiný. Věřit
tomu je způsob, jak se neveřejná smlouva ocitne na stránce odkazovaná, jako by
byla veřejná.

Když route vypnete, nepublikovaný disk zase odpoví `null`, a to schválně: rozbitý
obrázek je lepší odpověď než veřejné URL k souboru, který měl zůstat neveřejný.

**Routa se kešuje podle verze.** Každá adresa, kterou knihovna sestaví, nese verzi
záznamu (`?v=…`) a bajty pod jednou verzí se nikdy nemění — přepis posune verzi,
a tím i adresu. Požadavek na aktuální verzi dostane
`Cache-Control: private, max-age=31536000, immutable`; požadavek bez ní, nebo na
verzi, která se už posunula, si ponechá hodinu jako vždy. Obě odpovědi nesou
`ETag` a `Last-Modified` a prohlížeč, který kopii už má, dostane `304`, aniž by
se z disku přečetl jediný bajt. Všude `private`, protože sdílená cache, která by
soubor držela, by obešla kontrolu policy.

### Podepsané adresy

Streamovat každý obrázek neveřejné knihovny na S3 přes aplikaci je jeden
požadavek na obrázek. Kde disk umí adresu podepsat sám — S3, nebo lokální disk,
který své soubory servíruje — může knihovna rozdávat rovnou ji:

```php
'urls' => [ // [tl! focus:3]
    'temporary' => true,    // WIRE_MEDIA_TEMPORARY_URLS
    'expiry' => 60,         // WIRE_MEDIA_TEMPORARY_URL_EXPIRY, minuty
],
```

`url()`, `previewUrl()` a `widthSrcset()` pak odpovídají v tomto pořadí:

1. **Publikovaný disk** (s klíčem `url`) — jeho vlastní adresa, jako dřív.
2. **Podepsaná adresa**, když je `temporary` zapnuté, disk ji umí podepsat a
   soubor se tu smí vydat: patří aktuálnímu tenantovi (viz [Tenancy](#tenancy))
   a policy Media povolí `view`. Podepsaná adresa platí pro každého, kdo ji má,
   dokud nevyprší, takže se vydá jen tam, kde by routa soubor stejně poslala.
3. **Routa** pro všechno ostatní — disk, který podepisovat neumí, soubor jiného
   tenanta, ať byl načtený jakkoli, konzole nebo worker bez tenanta — a ta se na
   policy i tenanta ptá znovu při každém stažení.

Platnost se zaokrouhluje na okno `expiry` minut a trvá jedno až dvě, takže stejný
soubor chvíli odpovídá stejnou adresou: adresa, která se mění s každým
vykreslením, by byl obrázek, který žádný prohlížeč nenakešuje. Na S3 nese adresa
navíc `ResponseCacheControl: private, max-age=…`, takže bucket odpoví stejným
pokynem.

### Policy

Zaregistrujte ji a platí všude naráz — na obrazovce, ve výběru i na route, která
soubor streamuje:

```php
Gate::policy(NyonCode\WireModuleMedia\Models\Media::class, MediaPolicy::class);
```

Schopnosti jsou Laravelovy vlastní: `viewAny`, `view`, `create`, `update`,
`delete`. Každá měnící metoda správce se ptá dřív, než něco udělá — ne že by view
schovalo tlačítko. Livewire metoda je veřejný endpoint a schované tlačítko není
kontrola.

**Otázka s sebou nese soubor.** `view`, `update`, `delete` i `replace` se ptají
na konkrétní záznam, takže obvyklý tvar policy nad médii funguje:

```php
public function delete(User $user, Media $media): bool
{
    return $media->uploaded_by === $user->id;
}
```

`viewAny` a `create` se ptají na třídu, protože záznam, na který by se dalo
ptát, ještě není. Výběru se ptá po řádcích: smazání deseti souborů, kde policy
tři odmítne, smaže zbylých sedm a jednou to řekne. Totéž platí pro to, co se
jen *ukazuje*: panel detailu i pole pro přejmenování se ptají `view` dřív, než
ukážou jméno souboru (a panel se ptá znovu při každém vykreslení, protože zůstává
otevřený, zatímco se odpověď může změnit), výběr se ptá `view` u každého souboru
dřív, než vrátí jeho URL, a klíče otevřeného panelu i přejmenovávaného souboru
jsou zamčené, takže je prohlížeč nemůže namířit na jiný řádek.

**Výběr souboru není knihovna.** Modal s výběrem se renderuje na každé stránce
panelu, aby ho pole formuláře mohlo otevřít — což znamená, že i jeho metody jsou
z každé stránky dosažitelné. `update`, `delete` a `replace` odmítá rovnou, ať
policy říká cokoli. `create` zůstává otevřený: přinést soubor, pro který si
člověk přišel, je přesně to, k čemu je.

**Bez zaregistrované policy se neodmítá nic.** Laravelova brána zamítá schopnost,
kterou nikdo nedefinoval, takže ptát se jí bezpodmínečně by při upgradu zamklo
každou existující knihovnu před jejími vlastními soubory. Nenapsat policy je
způsob, jak aplikace říká „tohle není řízené oprávněními“, a bere se to vážně.

## Tenancy

Se zapnutou [tenancy](../start/authorization.md#multi-tenancy) patří každý
soubor a každá složka firmě, ve které vznikly. Ve vaší aplikaci se kvůli tomu nic
nepíše: vlastní modely modulu používají `BelongsToTenant`, takže scope je ten
z wire-core, stejný jako u vašich vlastních modelů vlastněných tenantem.

**Co pokrývá.** Každá cesta do knihovny odpovídá jen za aktuálního tenanta,
protože každá z nich je eloquentí dotaz nad těmito modely:

- obrazovka knihovny, její hledání, strom složek a každá akce, která bere klíč
  souboru — otevření, editace, přejmenování, přesun, smazání;
- picker a to, co `MediaField` vykreslí a uloží;
- deduplikace při uploadu: stejné bajty nahrané ve dvou firmách jsou dva řádky,
  nikdy se nevrátí řádek té druhé firmy;
- `HasMedia` — `attachMedia()` a `syncMedia()` přeskočí klíč, který aktuální
  tenant nevidí, včetně klíče zapsaného do rich textu jako `data-media-id`, takže
  záznam se nikdy neobjeví mezi použitími souboru jiné firmy;
- nový soubor nebo složka se přiřadí aktuálnímu tenantovi. Se zapnutou tenancy
  a bez vstoupeného tenanta jeho vytvoření vyhodí výjimku, místo aby uložilo
  řádek, který by pak každý scopovaný dotaz skryl;
- dvě firmy mohou mít každá svou složku *Faktury*.

**Routa souborů leží mimo tenantovou zónu** — `/wire-media/{media}` není pod
`/app/{tenant}` — takže nespoléhá jen na scope. Uvnitř tenanta (požadavek, na
který odpoví váš resolver, nebo zóna, do které je routa umístěná) jde o obyčejné
scopované vyhledání. Mimo něj najde soubor v jeho vlastní firmě a pošle ho —
originál, stažení nebo pojmenovaný náhled — jen tomu, koho do té firmy pustí
`HasTenants::canAccessTenant()`, a to uvnitř té firmy, takže i policy médií se
ptá tam. Kdokoli jiný, soubor zatím nepřiřazený žádné firmě i firma, která už
neexistuje, dostanou stejné **404**, tutéž odpověď, jakou dává tenantová zóna,
takže routa neprozradí, které soubory existují. URL se nemění.

**Fronta a konzole.** Náhled vyráběný ve frontě běží ve firmě, ve které proběhl
upload — práce ve frontě si tenanta nese s sebou, a stejně tak každý job, který
`wire-module-media:thumbnails --queue` odešle zevnitř průchodu nějakou firmou.
[Podepsaná adresa](#podepsane-adresy) se vydá jen pro soubor aktuální firmy;
každý jiný dostane routu, která kontroluje znovu. Oba příkazy běží bez tenanta,
kde je scopovaná knihovna prázdná, takže se zapnutou tenancy vstoupí postupně do
každé firmy, nebo jen do vyjmenovaných:

```bash
php artisan wire-module-media:thumbnails                    # každá firma
php artisan wire-module-media:thumbnails --tenant=acme      # klíč nebo route key, lze opakovat
php artisan wire-module-media:usage --model="App\Models\Post" --tenant=acme
```

`usage` porovná každý záznam s knihovnou jeho vlastní firmy a synchronizuje ho
jen v průchodu té firmy, takže model, který prochází, musí říct, komu záznam
patří: model s `BelongsToTenant` se čte přes svůj scope, jakýkoli jiný se filtruje
podle sloupce tenanta a model bez obojího se odmítne, místo aby se postupně
propojil se soubory všech firem.

**Přepínač.** `tenancy` se čte jen se zapnutým `wire-core.tenancy.enabled`;
aplikace bez tenancy se k němu vůbec nedostane, nečte žádný sloupec a na nic se
neptá schématu.

| `WIRE_MEDIA_TENANCY` | Se zapnutou tenancy |
| --- | --- |
| `auto` (výchozí) | Scopuje, jakmile je sloupec tenanta zmigrovaný; do té doby knihovna funguje jako dřív |
| `true` | Scopuje vždy — chybějící sloupec je chyba, ne sdílená knihovna |
| `false` | Jedna knihovna sdílená všemi firmami |

**Upgrade aplikace, která už tenancy zapnutou má.** Publikujte novou migraci
(`php artisan vendor:publish --tag=wire-module-media-migrations`) a spusťte
`php artisan migrate`. Přidá do obou tabulek médií nullable `tenant_id` — pod jménem z
`wire-core.tenancy.column` a typem klíče vašeho modelu tenanta — a cestu složky
udělá unikátní v rámci firmy. Od té chvíle `auto` scopuje a soubory, které už
v knihovně jsou a žádnou firmu nemají, jsou skryté před všemi firmami, dokud
nějakou nedostanou — fail-safe, nikdy „vidí všichni“. Přidělí ji jeden příkaz:

```bash
php artisan wire-module-media:assign-tenant --dry-run        # plán jako tabulka; nic nezapíše
php artisan wire-module-media:assign-tenant                  # jen podle použití
php artisan wire-module-media:assign-tenant --tenant=acme    # a zbytek firmě acme (klíč nebo route key)
```

- **Nejdřív rozhoduje použití.** Soubor připojený k záznamům — přes
  `MediaField`, `HasMedia` nebo jako obrázek vložený do rich textu, tedy vazby,
  které počítá [Kde je soubor použitý](#kde-je-soubor-pouzity) — jehož záznamy
  patří všechny jedné firmě, dostane tuhle firmu, ať `--tenant` říká cokoli.
  Firma záznamu je jeho sloupec tenanta, čtený přes scope `BelongsToTenant`
  nebo přímo ze sloupce. Záznam modelu bez toho sloupce, záznam s prázdným
  sloupcem a vazba na záznam, který už neexistuje, do toho nemluví.
- **`--tenant` přidělí zbytek** — v knihovně, kde není nic připojené, všechny
  řádky. Bez něj se tyhle řádky vypíšou a zůstanou, jak jsou.
- **Soubor, který používají záznamy několika firem, se nepřidělí nikdy**, s
  `--tenant` i bez něj: každá odpověď by ho skryla před záznamy té druhé firmy.
  Každý se vypíše i s firmami, které ho používají. Dejte každé firmě vlastní
  kopii — nahrajte soubor znovu v každé z nich a navažte na ni záznamy té
  firmy — nebo rozhodněte sami:
  `Media::acrossAllTenants()->whereKey($id)->update(['tenant_id' => …])`.
- **Složka jde za svými soubory.** Firmu dostane, když ji mají všechny soubory
  v ní a ve všech složkách pod ní, včetně toho, co přidělí tenhle běh. Složka se
  soubory několika firem, nebo se souborem, který firmu ještě nemá, se vypíše a
  zůstane. Prázdná složka jde za svým rodičem, v kořeni dostane `--tenant`.
  Složka pod složkou jiné firmy a druhá složka na cestě, kterou firma už má —
  unikátní index v rámci firmy — se vypíšou, místo aby na indexu spadly.

Čtou se jen řádky bez firmy, takže druhý běh nezmění nic, co už udělal ten
první. Čte po dávkách, každou dávku zapíše v jedné transakci, mimo scope, a
`updated_at` — verzi v každé URL souboru — nechá být. Když je tenancy vypnutá
nebo je knihovna sdílená, odmítne se spustit.

Aplikace, jejíž knihovna má být sdílená, nastaví `WIRE_MEDIA_TENANCY=false`
před migrací a nechá ji, jak byla.

**Mimo zónu tenanta.** Knihovna oddělená po tenantech, otevřená tam, kde žádný
tenant není aktuální — v admin zóně, když tenanti žijí ve vlastní zóně — nemá co
ukázat ani kam uložit nový soubor. Obrazovka knihovny i picker to řeknou, místo
aby vykreslily prázdnou knihovnu: knihovna patří tenantovi, na téhle stránce
žádný není, a dvě cesty ven — otevřít ji v zóně tenanta, nebo nastavit
`WIRE_MEDIA_TENANCY=false` pro jednu knihovnu sdílenou všemi tenanty.
`MediaField` ukáže totéž upozornění místo svého tlačítka (`isMissingTenant()`).
Nahrání tam — drop zóna, picker, stránka vytvoření — se odmítne stejně jako
soubor nepovoleného typu, hláškou `wire-module-media::messages.no_tenant_upload`
(pod klíčem `file`, na stránce vytvoření pod jejím polem), dřív než se cokoli
uloží; nikdy to není 500, kterou by vyhodilo přiřazení tenanta. Routa souborů se nemění: mimo
firmu souboru odpoví 404. Upozornění nesou hook jména `media-no-tenant` a
`media-field-no-tenant`.

## Náhledy

Mřížka dřív načítala originály: sto souborů znamenalo sto fotek v plné velikosti,
které prohlížeč zmenšil až potom, co zaplatil za každý bajt. Nahraný soubor teď
dostane zmenšenou kopii — jeden WebP, nejdelší hrana ve výchozím stavu 400 px — a
mřížka, výběr i pole médií ukazují ji. Detail a odkaz ke stažení míří dál na
originál, kterého se nikdo nedotkne.

```php
'thumbnails' => [
    'enabled' => true,
    'width' => 400,       // dlaždice: nejdelší hrana, poměr se zachová, malé se nezvětšují
    'directory' => 'thumbnails',

    'sizes' => [          // [tl! focus:3]
        'row' => 96,
        'preview' => 1200,
    ],
],
```

**Jeden soubor se používá ve třech zobrazeních.** Náhled v seznamu široký
32 pixelů, dlaždice v mřížce i náhled v detailu dříve načítaly stejný WebP široký
400 pixelů. Dvě z těchto zobrazení proto stahovala data, která nevyužila. Každé
zobrazení nyní načítá potřebnou velikost a displej s vysokou hustotou pixelů
získá přes `srcset` o jednu větší variantu. Atribut `sizes` odhaduje šířku, kterou
obrázek zabere v rozvržení stránky; model tuto šířku nezná.

`width` pořád pojmenovává **dlaždici** a `thumb_path` ji pořád drží. Knihovna po
upgradu vykresluje přesně jako předtím a ostatní velikosti získá s nahrávanými
soubory — nebo naráz:

```bash
php artisan wire-module-media:thumbnails --force              # udělat všechno znovu
php artisan wire-module-media:thumbnails --size=preview       # [tl! focus]
```

`--size` doplní jedno jméno, které do konfigurace přibylo později, a kopie, které
už existují, nechá být. Velikost, která nikdy nevznikla, spadne zpátky na
dlaždici a pak na originál: chybějící varianta není nikdy rozbitý obrázek.

**Neveřejný disk je dostane taky.** Vlastní adresu nemá, takže streamovaná route
bere velikost jako parametr — bez toho zůstala mřížka sta neveřejných fotek stem
fotek v plné velikosti, což je přesně to, čemu mají náhledy bránit, jen se to dělo
těm, kdo je potřebují nejvíc.

**Každá dlaždice je vybarvená dřív, než dorazí obrázek.** Vytvořit kopie je
zmenšení a zmenšení na jeden pixel je při tom zadarmo — takže si záznam uloží
průměrnou barvu obrázku jako `#rrggbb` a mřížka má svůj tvar a hrubé barvy hned,
místo aby se čtyřicetkrát přelila, jak obrázky dobíhají. Uložené `width` a
`height` jdou z téhož důvodu na každý `<img>`.

**Náhled je pohodlí, takže kvůli němu nesmí spadnout nahrávání.** PDF nemá
pixely, SVG rastrovou kopii nepotřebuje, GIF by přišel o animaci a server může být
postavený bez GD. Každý z těch případů nechá `thumb_path` prázdný a
`previewUrl()` se vrátí k originálu — takže žádný view nepotřebuje druhou větev a
žádné nahrání se kvůli tomu neodmítne. Disk, který selže při zápisu kopií, se
nahlásí a bere stejně; soubor později dokončí doplňovací příkaz níže.

Mezi puštěním fotky a tím, že ji uvidíte, býval spinner — v lepším případě jeden
round trip, a delší, když se náhled vyrábí na frontě. Prohlížeč ty bajty už má,
takže se dlaždice objeví **okamžitě**, vykreslená přímo ze souboru přes object
URL, a s ukazatelem, který se hýbe. Uložený soubor ji vystřídá, jakmile dorazí, a
object URL se uvolní — každé z nich drží celý soubor v paměti, dokud se tak
nestane, a knihovna je přesně to místo, kam někdo pustí čtyřicet fotek naráz.

Když se náhledy dělají na frontě, obrazovka se sama obnovuje, dokud ty na ní
nedorazí, a pak přestane. Ptá se jen tehdy, když se odpověď může změnit: náhledy
zapnuté, dělané na frontě a soubor nahraný v posledních pár minutách. PNG, které
GD odmítlo před dvěma měsíci, zůstane bez náhledu navždy — a obrazovka nechaná
otevřená na té složce by se na něj jinak ptala každé tři vteřiny, dokud by někdo
nezavřel záložku.

Soubory, které přišly dřív, než náhledy existovaly, se doženou na požádání:

```bash
php artisan wire-module-media:thumbnails          # [tl! focus:2]
php artisan wire-module-media:thumbnails --force  # po změně šířky
```

Jede po dávkách a hlásí dvě čísla: kolik náhledů vyrobil a na kolik souborů se
podíval. Rozdíl není chyba k prošetření — to jsou ta PDF.

**Dá se spustit znovu i zastavit v půlce.** Každý soubor se buď dokončí, nebo
zůstane, jak byl: nejdřív se zapíšou kopie, každý zápis přepisuje a záznam se
aktualizuje až nakonec a jmenuje jen kopie, které existují. Běh bez `--force` u
souboru, který má všechno, nečte nic, takže opakovaný běh přes padesát tisíc
souborů je levný. Soubory, jejichž disk selhal — bucket, který nestihl odpovědět —
se spočítají, příkaz skončí chybou, aby si toho plánovač všiml, a tentýž příkaz
je napodruhé dokončí. `--queue` místo toho předá každý soubor frontě; tam selhávající
disk job uvolní a zkusí znovu (tři pokusy, třicet vteřin od sebe), než to vzdá
stejně tiše jako nahrávání.

```bash
php artisan wire-module-media:thumbnails --queue                  # jeden job na soubor, v jeho vlastním tenantovi
```

### Na S3 a každém jiném disku

Kopie vznikají stejně na každém disku Flysystemu. Originál se přečte streamem
disku do dočasného souboru, tam se zmenší a každá kopie se zapíše zpátky přes
disk — s typem obsahu `image/webp`, protože bucket nic neodhadne, a s viditelností
originálu, protože náhled neveřejného souboru je stejně neveřejný jako soubor.
Nic se disku neptá na lokální cestu; lokální disk se čte na místě jen proto, že
jeho adaptér je jediný případ, kdy je cesta zaručeně soubor. Dočasný adresář se
smaže, ať práce uspěje, nebo vyhodí výjimku.

```php
'thumbnails' => [
    'visibility' => null,   // [tl! focus] null: podle originálu; 'public' nebo 'private' ji vynutí
],
```

Bucket s vypnutými ACL neumí říct, jakou viditelnost originál má, a pak každá
kopie dostane výchozí hodnotu disku.

Stejně se čtou i fakta o nahraném souboru. Nové nahrání se zahashuje a změří z
vlastního dočasného souboru — tytéž bajty, bez cesty do bucketu a zpátky — a
soubor, který uložila stránka pro vytvoření, se přečte streamem, takže detekce
duplicit, uložené rozměry i průměrná barva fungují na S3 přesně jako na `public`.

### Responzivní šířky

Pojmenované velikosti obsluhují vlastní obrazovky knihovny, které přesně vědí, jak
velký obrázek kreslí. Vaše vlastní stránka to často neví: hero, které na telefonu
zabere celou šířku okna a na desktopu polovinu. Pro takový případ umí knihovna
vyrobit **šířky** a nabídnout je jako `srcset` v šířkových deskriptorech, ze
kterých prohlížeč vybírá podle `sizes`, které mu dáte:

```php
'thumbnails' => [
    'responsive' => [
        'widths' => [320, 640, 960, 1280, 1920], // [tl! focus:start]
        'conversions' => [
            'preview' => [480, 960, 1440],       // tahle velikost nabízí vlastní seznam
        ],                                       // [tl! focus:end]
    ],
],
```

`widths` (`WIRE_MEDIA_WIDTHS`, oddělené čárkou) se vyrobí z každého obrázku;
`conversions` dá jedné pojmenované velikosti vlastní seznam, který
`$media->widthSrcset('preview')` nabídne místo globálního. Každá šířka se vyrobí
jednou, ať ji jmenuje kterýkoli seznam.

**Nikdy se nezvětšuje.** Šířka, kterou obrázek nemá, se ořízne na jeho vlastní:
obrázek široký 1000 pixelů, po kterém se chce `[640, 1280, 1920]`, se vyrobí v 640
a 1000, takže největší obrazovka pořád dostane každý pixel, který existuje, a
žádný se nevymýšlí. Deskriptor je skutečná šířka kopie — obrázek na výšku se
zmenšuje podle šířky, ne podle nejdelší hrany.

**Ve výchozím stavu prázdné a celé volitelné.** Bez šířek se nevyrobí nic,
`widthSrcset()` odpoví `null` a každý `srcset`, který knihovna vykreslí, zůstane
`1x`/`2x` jako vždy. Zapnutí potřebuje migraci, která přidá sloupec
`responsive_variants`, a pak doplnění pro soubory, které už v knihovně jsou:

```bash
php artisan migrate
php artisan wire-module-media:thumbnails --widths             # [tl! focus]
```

`--widths` doplní chybějící šířky a pojmenované velikosti nechá být; obyčejný běh
je doplní taky. Odeberte šířku ze seznamu a `--force` smaže její kopie, jakmile je
záznam přestane jmenovat.

```blade
<img
    src="{{ $media->previewUrl('preview') }}"
    srcset="{{ $media->widthSrcset('preview') }}"
    sizes="(min-width: 1024px) 50vw, 100vw"
    width="{{ $media->width }}"
    height="{{ $media->height }}"
    alt="{{ $media->altText() }}"
    loading="lazy"
>
```

Image entry, image column i `<x-wire::file-thumb>` berou stejnou dvojici fluentně
a šířkovému srcsetu dají `sizes` z `wire-core.images.sizes` (`100vw`), když žádné
neurčíte — viz [ImageColumn](../table/columns/image.md#responzivni-obrazky) a
[ImageEntry](../core/infolists/entries.md#imageentry). Používá to i vlastní
stránka souboru: její náhled nabízí šířky se `sizes="240px"`. Na neveřejném disku
jde každá šířka přes routu jako `?variant=640w`, nebo přes [podepsanou
adresu](#podepsane-adresy), kde jsou zapnuté.

| Metoda | Odpovídá |
| --- | --- |
| `widthSrcset(?string $size = null)` | `… 320w, … 640w, …` z vyrobených šířek, nebo `null` |
| `srcset(string $size)` | `… 1x, … 2x` — pojmenovaná velikost a ta o stupeň větší, jako dřív |
| `previewUrl(?string $size = null)` | jedna pojmenovaná velikost, nebo `640w` pro jednu šířku |

### Výřez kolem ohniska

Pojmenovaná velikost je nejdelší hrana: kopie si nechá poměr stran obrázku. Mřížka
karet, obrázek pro sdílení nebo hero pruh ale chtějí poměr pevný, a poměr
vyříznutý naslepo ze středu je způsob, jak portrét přijde o obličej. Velikost proto
může být **výřez** (box), vyříznutý kolem **ohniska** obrázku:

```php
'thumbnails' => [
    'sizes' => [
        'row' => 96,
        'preview' => 1200,
        'card' => ['width' => 800, 'height' => 450], // [tl! focus]
    ],
],
```

**Jak se výřez řeže.** Největší obdélník v poměru výřezu, který se do originálu
vejde, se posune tak, aby ohnisko leželo v jeho středu, a pak se vrátí zpátky do
obrázku všude, kde by ho střed vystrčil přes okraj — bod u horního okraje dá výřez
zarovnaný s horním okrajem, ne přesahující ven. Bod je tak v kopii vždy, a ve
středu pokaždé, když mu na to obrázek nechá místo. Výřez se pak zmenší na šířku
výřezu a nikdy se nezvětšuje: obrázek menší než výřez dá menší kopii ve stejném
poměru. Obrázek, kterému nikdo bod nenastavil, se řeže kolem středu. V pořadí
velikostí, ze kterého čte srcset `1x`/`2x`, se výřez počítá podle delší strany.

**Bod jsou dva zlomky**, `focal_x` vodorovně a `focal_y` svisle, `0` levý nebo
horní okraj a `1` pravý nebo dolní — takže znamená totéž na originálu i na každé
jeho kopii, ať se kreslí v jakékoli velikosti. Nastavuje se v panelu detailu
knihovny, ve výběru přes tlačítko s hledáčkem na každém obrázku — ve chvíli, kdy
někdo vybírá hero obrázek, ví, co z něj musí ořez přežít — nebo v kódu:

```php
use NyonCode\WireModuleMedia\ValueObjects\FocalPoint;

$media->setFocalPoint(new FocalPoint(0.3, 0.25)); // [tl! focus]
$media->setFocalPoint(null);                      // zapomenout: výřezy se vrátí na střed
```

**Uložení bodu přegeneruje výřezy, a jen je** — hned, nebo ve frontě tam, kde se
náhledy dělají ve frontě, včetně AVIF dvojčat. Originál, jeho adresa a každá
zmenšená kopie zůstanou přesně takové, jaké byly. Souřadnice mimo 0–1 se odmítne:
z kódu jako `FocalPointException`, `InvalidArgumentException` se jménem osy; na
obrazovce jako chyba validace pod čísly. Půl bodu — `x` bez `y` — obrazovka
odmítne a ze sloupců se čte jako žádný bod.

**Výběr ho nastavit smí, a nic jiného.** Výběr odmítá každou změnu toho, co už v
knihovně je, protože sedí na každé stránce panelu. Ohnisko je jediná výjimka:
nemění žádný bajt originálu ani žádnou adresu a posunutí zpátky ho vrátí. Pořád
je to `update` policy na tom souboru, ptaný pro ten soubor.

**Mimo výřez bod platí taky.** `$media->objectPosition()` odpoví `30% 25%` a
[pomocník `<picture>`](#obrazek-na-vlastni-strance) ho dá na `<img>` — takže
obrázek kreslený s `object-fit: cover` v boxu jakéhokoli tvaru drží bod na očích,
ať prohlížeč vybral kteroukoli kopii. Předá ho i výběr z knihovny: každý soubor v
odpovědi `wire-media-picker:picked` nese `focal` (`{x, y}` nebo `null`) a
`objectPosition`.

Bod žije ve dvou sloupcích s povoleným null, takže před prvním nastavením spusťte
migraci, a výřez přidaný do konfigurace později doplňte přes `--size`:

```bash
php artisan migrate
php artisan wire-module-media:thumbnails --size=card          # [tl! focus]
```

Thumbnailer navázaný místo GD, který řezat neumí, udělá pro výřez obyčejnou
zmenšenou kopii — viz [Když nechcete GD](#kdyz-nechcete-gd).

### AVIF vedle WebP

```php
'thumbnails' => [
    'avif' => env('WIRE_MEDIA_AVIF', false), // [tl! focus]
],
```

Zapnuté dá každé kopii, kterou knihovna vyrobí — každé pojmenované velikosti,
každému výřezu, každé šířce — **AVIF dvojče** vedle té WebP: stejnou cestu
končící na `.avif`, vedenou v `avif_variants` řádku pod stejným klíčem (`tile`,
`card`, `640w`). AVIF je pro stejný obrázek menší soubor a pomocník `<picture>` ho
nabízí jako první prohlížečům, které ho berou; každý jiný prohlížeč dostane WebP
`<img>`.

**Ve výchozím stavu vypnuté, a schválně.** AVIF se kóduje několikrát pomaleji než
WebP a ta cena se platí při každém uploadu a každém doplňování. Upgrade tu práci
nesmí potichu znásobit, takže přepínač je na vás — a dokud je vypnutý, nic se
nevyrobí, do nového sloupce se nikdy nezapisuje a každá stránka se vykreslí
přesně jako dřív.

**Kde ho server zakódovat neumí, přeskočí se — a řekne se to jednou.** GD píše
AVIF jen tam, kde bylo PHP sestavené s libavif (`gd_info()['AVIF Support']`).
Když se AVIF chce na serveru bez něj, knihovna vyrobí WebP kopie přesně jako
jindy a zapíše **jedno varování na proces**, které říká proč. Na proces, takže
pod Octane nebo ve workeru fronty je to jednou na worker, ne jednou na upload:
dost často, aby si toho někdo všiml, nikdy tolik, aby to zasypalo log. Thumbnailer
navázaný místo GD píše AVIF, jen když řekne, že to umí, přes `EncodesAvif`.

Zapnout ho knihovně, která už náhledy má, znamená migraci a doplnění, které
doplní chybějící dvojčata a nic jiného nepřegeneruje:

```bash
php artisan migrate
php artisan wire-module-media:thumbnails                       # [tl! focus]
```

Kopie přegenerovaná s vypnutým AVIF o své dvojče přijde, takže `--force` po
vypnutí je z disku uklidí. Na neveřejném disku jde dvojče přes routu jako
`?variant=tile.avif` a podává se jako `image/avif`.

### Obrázek na vlastní stránce

`$media->picture()` nakreslí soubor tak, jak by ho knihovna chtěla mít
nakreslený, a vrací `Htmlable`, takže ho Blade rovnou vypíše:

```blade
{{ $post->cover->picture('card')
    ->sizes('(min-width: 1024px) 33vw, 100vw')
    ->class('aspect-video w-full rounded-xl object-cover')
    ->alt($post->title) }}
```

Co vyjde, v tomhle pořadí:

1. **`<source type="image/avif">`** — jen tam, kde AVIF dvojčata existují, a ve
   stejném tvaru jako srcset vedle: šířky tam, kde `<img>` nabízí šířky, se
   stejným `sizes`; jinak velikost v `1x` a další větší v `2x`; samotná velikost,
   když další není.
2. **`<img>`** — `src` je `previewUrl($size)`; `srcset` je `widthSrcset($size)`
   tam, kde se šířky vyrobily, jinak `srcset($size)`; `sizes` jen vedle šířek, a
   když žádné neuvedete, `wire-core.images.sizes`. Pak uložené `width` a `height`,
   průměrná barva jako pozadí, dokud se soubor načítá, a ohnisko jako
   `object-position`.

Prohlížeč vezme první zdroj, jehož typu rozumí, proto jde AVIF první; ten, který
mu nerozumí, ho nikdy nestáhne. Soubor bez adresy nevykreslí vůbec nic. Markup je
publikovatelný pohled `wire-module-media::picture` a `<picture>` nese hook
`media-picture`.

```php
$media->picture(?string $size = null): MediaPicture
    ->size(?string $size)          // pojmenovaná velikost, výřez, nebo null pro dlaždici
    ->sizes(?string $sizes)        // pro srcset v šířkách — výchozí wire-core.images.sizes
    ->alt(?string $alt)            // výchozí $media->altText()
    ->class(?string $class)        // na <img>
    ->eager(bool $eager = true)    // loading="eager" pro obrázek nahoře na stránce — výchozí lazy

$media->avifSrcset(?string $size = null): ?string
$media->focalPoint(): ?FocalPoint
$media->setFocalPoint(?FocalPoint $point): Media
$media->objectPosition(): ?string  // '30% 25%', nebo null, kde bod nikdo nenastavil
```

### Když nechcete GD

GD je navázané ve výchozím stavu, protože ho většina PHP buildů má. Aplikace s
Imagickem, Interventionem nebo se zmenšovací CDN vymění jednu vazbu:

```php
$this->app->bind( // [tl! focus:4]
    NyonCode\WireModuleMedia\Contracts\MakesThumbnails::class,
    ImagickThumbnailer::class,
);
```

Kontrakt má dvě metody — `supports()` a `make()` — a platí pro ně stejné
pravidlo: odpovědět false, nikdy nevyhazovat výjimku.

Dvě další schopnosti jsou samostatné kontrakty, takže thumbnailer napsaný před
nimi se dál zkompiluje a dál funguje. `CropsThumbnails::crop()` vyřízne z
originálu výřez; bez něj se výřez vyrobí jako obyčejná zmenšená kopie, kterou
`object-fit: cover` a `object-position` z ohniska pořád zarámují. A
`EncodesAvif::supportsAvif()` říká, jestli `make()` a `crop()` zapíšou AVIF do
cíle končícího na `.avif`; bez něj se žádné AVIF nevyrobí. GD implementuje obojí.

## Editace obrázku

Ořez, srovnání, zmenšení. Obrázek se otevře z jeho panelu a všechno se děje
v canvasu v prohlížeči — stejným kódem, kterým souborové pole zmenšuje fotku
z mobilu, rozšířeným o rotaci, volný ořez a stupňovité zmenšování. Ne druhou
kopií.

**V prohlížeči, a je to rozhodnutí.** Serverový editor by kvůli každé úpravě
stahoval originál a nahrával každý její náhled — na S3, konfiguraci, na které
velká knihovna nejspíš běží, jeden round trip na kliknutí. Prohlížeč přečte URL
jednou a tu má každý disk.

Uložení má **dva výsledky a dvě tlačítka**, nikdy ne checkbox, který mění, co
dělá jedno tlačítko:

| Tlačítko | Co udělá |
| --- | --- |
| Uložit jako nový soubor | Nový záznam, `derived_from_id` ukazuje na originál, ve stejné složce, s alt textem originálu. Originál zůstane beze změny |
| Nahradit originál | Stejný záznam, stejná cesta, nové bajty |

Panel ukazuje obě strany té vazby — z čeho byl soubor vyříznutý i co bylo
vyříznuto z něj — takže se ořez dá vystopovat zpátky, a ne jen podle názvu, který
někdo napsal. **Smazání originálu jeho ořezy nesmaže**; přijdou jen o ukazatel a
zůstanou.

### Přepis a co stojí

Přepis změní všechna použití souboru naráz, včetně těch, která knihovna
[nevidí](#kde-je-soubor-pouzity). Editor proto řekne, co se chystá rozbít — podle
počtu známých použití — a rovnou dodá, že to číslo je spodní hranice. **Vrátit to
nejde.**

Bajty se zapíšou **schválně na stejnou cestu**. Přesunout je by změnilo URL
souboru, na který už publikovaná stránka odkazuje — a to je přesně ten druh
použití, před kterým nejde varovat — takže zachovaná cesta je to, co dělá přepis
bezpečným pro použití, která nikdo nevyjmenuje. Stejná adresa s jiným obsahem je
to, co prohlížeč i CDN pokazí, takže `url()` nese `updated_at` záznamu:

```
/storage/media/2026/hero.jpg?v=1788766728
```

Všechno, co záznam o souboru tvrdí, se pak načte znovu z disku — velikost,
rozměry, kontrolní součet — a náhled se udělá znovu. Záznam, jehož kontrolní
součet pořád popisuje staré bajty, lže jako první detekci duplicit.

Přepis se ptá policy na vlastní oprávnění:

```php
public function replace(User $user, Media $media): bool
{
    return $user->isAdmin();
}
```

Policy, která `replace` nedefinuje, dostane otázku na `update`, takže knihovna
napsaná dřív, než editor vznikl, funguje přesně jako předtím.

## Práce s knihovnou odjinud

Modul médií, který je jen obrazovka, je jen obrazovka. Soubory dávají smysl ve
chvíli, kdy článek, produkt i rich text editor můžou ukazovat na **stejný
záznam** — jeden soubor, jedno URL, jeden popis, měněný jednou.

### Připojení souborů k jakémukoli záznamu

```php
use NyonCode\WireModuleMedia\Concerns\HasMedia;

class Post extends Model // [tl! focus:3]
{
    use HasMedia;
}

$post->attachMedia($cover, 'cover');   // pojmenovaná kolekce
$post->media('gallery');               // co je v ní
$post->syncMedia([$b, $a], 'gallery'); // přesně tyhle, v tomhle pořadí
```

Vazba je řádek ve `wire_mediables`, nikdy sloupec ve vaší tabulce — díky tomu
můžou dva záznamy sdílet jeden soubor, místo aby si každý držel vlastní cestu.
Kolekce (`cover`, `gallery`, `attachments`) jsou pojmenované sady, takže jeden
záznam unese hlavní obrázek i seznam příloh, aniž by o sobě věděly.

Odpojení zruší vazbu a soubor nechá být. Smazání *souboru* vezme vazby s sebou —
vazba na soubor, který už neexistuje, je rozbitý obrázek na stránce, o které si
nikdo nepamatuje, že ji publikoval.

### Záznamy s klíčem ULID nebo UUID

`wire_mediables.mediable_id` je velké celé číslo bez znaménka, které unese
autoinkrementovaný klíč a nic jiného. Model s `HasUlids` nebo `HasUuids` nemá kam
zapsat vazbu: MySQL i PostgreSQL insert odmítnou. Když máte model s takovým
klíčem, publikujte migraci, která sloupec rozšíří, a spusťte ji:

```bash
php artisan vendor:publish --tag="wire-module-media::string-morph-keys"
php artisan migrate
```

Změní sloupec na řetězec o 36 znacích: vejde se do něj UUID, ULID (26) i každý
celočíselný klíč, který už v tabulce je, takže stávající vazby fungují dál a
modely s číselným klíčem připojují soubory stejně jako dřív. Morph index i
unikátní index „jeden soubor jednou v kolekci“ na sloupci zůstanou. Migrace
není součástí `wire-module-media:install` a dokud ji nespustíte, nic se nemění:
úprava sloupce v tabulce, která může mít miliony řádků, je rozhodnutí aplikace a
dělá se jednou. Druhé publikování přepíše stejný soubor místo přidání dalšího a
spuštění nad sloupcem, který už řetězce drží, nic neudělá.

```php
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use NyonCode\WireModuleMedia\Concerns\HasMedia;

class Invoice extends Model
{
    use HasMedia;
    use HasUlids;
}

$invoice->attachMedia($scan, 'attachments');
Invoice::query()->with('allMedia')->whereHas('allMedia')->get();
```

Klíč záznamu se se sloupcem porovnává vždy jako řetězec, takže jeden model
funguje s oběma podobami sloupce na každé podporované databázi. Join, který staví
`whereHas()`, převede klíč záznamu na řetězec, jakmile sloupec drží řetězce —
PostgreSQL odmítne porovnat číslo nebo nativní `uuid` s textem — a na to se
schématu ptá jednou za proces. Po migraci restartujte queue workery a dlouho
běžící servery, aby se zeptaly znovu.

Rollback vrátí celočíselný sloupec a odmítne, dokud nějaká vazba ukazuje na klíč,
který není číslo: nejdřív u takových záznamů soubory odpojte, protože ULID
oříznutý do celočíselného sloupce je vazba, kterou už nikdo neobnoví.

### Kde je soubor použitý

`wire_mediables` je úplný záznam jednoho druhu použití. Připojení přes pole zapíše
řádek s vazbou a takový řádek se dá dohledat oběma směry.

Rich text editor žádný takový řádek nezapisoval. Uložil `<img src="…">` a nic
víc, takže fotka ve dvanácti článcích hlásila **nula** použití — a potvrzení před
každým smazáním stálo na té nule. Varování, které o souboru z titulní strany
tvrdí „nic ho nepoužívá“, není slabé varování; je to falešné „čisto“.

Editor si teď id nechává a model řekne, které jeho atributy nesou psaný obsah:

```php
use NyonCode\WireModuleMedia\Concerns\HasMedia;
use NyonCode\WireModuleMedia\Concerns\SyncsMediaUsage;

class Post extends Model
{
    use HasMedia;          // [tl! focus:4]
    use SyncsMediaUsage;

    protected array $mediaContent = ['body', 'perex'];
}
```

Při uložení se id z těch atributů přečtou a **sesynchronizují** — ne přidají — do
`wire_mediables` pod rezervovanou kolekci `__content`. Obrázek vyhozený z článku
si vazbu odnese s sebou, jinak počet, který jen roste, přestane cokoli znamenat
při prvním přepsání článku.

Je to stejná tabulka, do které zapisuje pole, takže „kde je tenhle soubor“ je
jeden dotaz a jeden model uvažování. Rezervovaný název je s podtržítky, aby se
nikdy nesrazil s vaší vlastní kolekcí, a `media('gallery')` nikdy nevrátí použití
z obsahu.

**To číslo je spodní hranice a každá obrazovka to říká.** URL ručně vloženou do
Blade šablony, seederu nebo e-mailové šablony tohle nevidí a nikdy neuvidí. Se
spodní hranicí se dá pracovat — „určitě se používá, možná víc“ — kdežto číslo
tvářící se jako úplné by se zneužilo přesně ve chvíli, kdy by na tom záleželo.

Panel souboru vypíše použití, o kterých ví, a prokliká na záznam tam, kde pro
jeho model existuje resource. Mazání **varuje** s tím počtem a neodmítá: vyřadit
soubor, jehož starý článek klidně může skončit s rozbitým obrázkem, je legitimní
přání, a odmítnutí by z knihovny udělalo něco, co nejde uklidit.

Články, které v databázi už jsou, žádné id nenesou, takže se jednorázově spárují
podle URL:

```bash
php artisan wire-module-media:usage --model="App\Models\Post"           # [tl! focus:2]
php artisan wire-module-media:usage --model="App\Models\Post" --dry-run
```

Nahlásí, kolik vazeb zapsal a napříč kolika záznamy, a kolik záznamů ukazovalo na
něco, co knihovna nemá. Ten rozdíl není chyba k vyšetřování — to jsou obrázky,
které v téhle knihovně nikdy nebyly.

### Pole do libovolného formuláře

```php
use NyonCode\WireModuleMedia\Forms\MediaField;

MediaField::make('cover'), // [tl! focus:5]

MediaField::make('gallery')
    ->multiple()
    ->collection('gallery')
    ->accepts('image/'),
```

**Ukládá se samo.** Název pole je kolekce, ne sloupec, takže implementuje
`SavesAfterRecord`: jeho hodnota se z dat vyjme před zápisem záznamu a zapíše se
do pivotu potom, až má záznam klíč. Model potřebuje `HasMedia` a nic dalšího —
žádný sloupec, žádnou migraci, žádnou `afterSave` closure, na kterou se
zapomíná.

### Rich text editor

`TiptapEditor::make('body')->withImages()` se dřív ptal na URL. S nainstalovaným
modulem médií jeho tlačítko pro obrázek otevře knihovnu a alternativní text se
vrátí spolu se souborem.

Nic se kvůli tomu nenastavuje a ani nemohlo: `wire-forms` je pod tímhle balíčkem
a nikdy ho nesmí vyžadovat. Editor tedy práci *nabídne* jako zrušitelnou DOM
událost a ten, kdo ji obslouží, si ji nárokuje:

```js
const request = new CustomEvent('wire-media-picker:open', { // [tl! focus:6]
    cancelable: true,
    detail: { token: 'neco-unikatniho', multiple: false, accepts: 'image/' },
});

window.dispatchEvent(request);

if (! request.defaultPrevented) { /* nikdo neposlouchá — udělejte, co jste dělali dřív */ }
```

Odpověď přijde na `wire-media-picker:picked` i s tokenem, se kterým se otevíralo,
takže si dva výběry na jedné stránce nemůžou zkřížit odpovědi. Váš vlastní kód
může knihovnu otevřít stejně.

### Odkud se bere modal

Výběr musí být na každé stránce a shell, který každou stránku vykresluje
(`wire-admin`), je *nad* tímhle modulem a nikdy o něm neslyšel. Modul si tedy
zaregistruje view a shell vykreslí, co je zaregistrované:

```php
app(NyonCode\WireCore\Foundation\View\PageChrome::class)
    ->add('wire-module-media::picker-modal');
```

Aplikace, která si kreslí vlastní layout místo shellu, si přidá stejný cyklus, a
ta, která nekreslí ani jedno, prostě výběr nemá — tlačítko to řekne, místo aby se
stránka rozbila.

### Jeden soubor, jednou

Knihovna odmítne druhou kopii souboru, který už má. sha-256 uložených bajtů se
porovná s tím, co v knihovně je, a nahrání souboru, který tam už je, vrátí
existující záznam a kopii, kterou právě vytvořilo, smaže. Stejná fotka nahraná ze
tří obrazovek má být jeden záznam s jedním URL a jedním popisem, jinak se každé
její použití rozejde.

**Počítá se jen záznam, který nahrávající smí vidět.** Shoda se hledá v celé
knihovně, ale ne za hranou policy: vrátit záznam, na který uživatel nemá `view`,
by mu v odpověď na nahrání stejných bajtů prozradilo jeho klíč, jméno i URL.
Kopie, kterou vidět nesmí, se stane novým záznamem jeho vlastním.

Kontrolní součty se počítají na každém disku. Nové nahrání se zahashuje z
vlastního dočasného souboru, takže S3 nestojí nic navíc; soubor, který už uložila
stránka pro vytvoření, se jednou přečte zpátky streamem disku.

## Co dostanete

| Obrazovka | Poznámky |
| --- | --- |
| Média | Správce souborů: strom složek, mřížka nebo seznam, drobečky, hledání přes celou knihovnu |
| Nahrání | Přetáhněte soubory na plochu, nebo je vyberte — disk, adresář, povolené typy a limit jsou z configu |
| Jeden soubor | Jen ke čtení, v hlavičce název souboru: náhled ve velikosti, ve které je něco vidět, pak co soubor je (typ, velikost, rozměry, složka, datum nahrání), co k němu někdo napsal (alt text a titulek) a — sbalené — disk a cesta, kde leží. Otevřít a Stáhnout jsou v hlavičce náhledu, jako odkazy: neveřejný disk jde přes streamovanou routu modulu a soubor, který nemá adresu vůbec, nenabídne ani jedno |

## Související

- [Nahrávání souborů](../forms/fields/file-upload.md) — pole, které se tu používá
- [Moduly](../panels/modules.md) — jak balíček dodává takovou oblast
