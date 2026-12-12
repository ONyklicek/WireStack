---
title: MCP Server a nástroje
order: 30
summary: MCP server wire-boost a nástroje, které vystavuje AI agentům.
---

# MCP Server a nástroje

Wire Boost poskytuje [MCP](https://modelcontextprotocol.io/) server postavený na
[Laravel MCP](https://github.com/laravel/mcp). Je registrován pod lokálním handle `wire-boost`
a spouští se pomocí:

```bash
php artisan wire-boost:mcp
```

Agenti ho obvykle spustí za vás z konfigurace zapsané [`wire-boost:install`](installation.md).

## WireStack nástroje

Tyto jsou důvodem, proč používat Wire Boost — nechají agenta prozkoumat vaše skutečné wire komponenty a
slovník komponent.

| Nástroj | Popis |
|------|-------------|
| `application-info` | Verze PHP / Laravel / Livewire, nainstalované verze wire balíčků — stack, volitelné vrstvy panels a admin i hotové moduly — doprovodné balíčky, podle kterých modul zapíná povrchy (Fortify, `laravel/passkeys`, permission balíček), a klíčový efektivní config. |
| `list-wire-components` | Objevit app Livewire komponenty, které staví wire tabulku, formulář nebo infolist. |
| `describe-table` | Vyresolvovat sloupce tabulky, filtry, header/row/bulk akce, výchozí řazení a searchability. |
| `describe-form` | Vyresolvovat zploštělé schéma polí formuláře (název, popisek, typ, obalující layout). |
| `describe-infolist` | Vyresolvovat schéma entries infolistu. |
| `describe-resource` | Vypíše zaregistrované resource — klíč, model, popisky, které povrchy který deklaruje, a jeho položku v navigaci. |
| `describe-module` | Vypíše doménové moduly — id, závislosti a resource, dashboardy a navigační skupinu, které každý deklaruje. |
| `describe-hooks` | Vypíše registrované hook listenery v pořadí, v jakém je dispatch spustí — prioritu, scope `for:`, vlastnický plugin, request scope, dispatcher a callback (`Closure@soubor:řádek` nebo `Třída::metoda`) a politiku chyb každého hooku (`propagate` nebo `isolate`). S `hook` jeden hook; bez něj každý hook s listenerem a názvy, které framework dodává. |
| `validate-wire-component` | Postavit komponentu — tabulku, formulář, infolist nebo stránku s akcemi — a nahlásit neznámé barvy, neregistrované ikony, názvy, které model neumí vyresolvovat, a chyby uvnitř modálního formuláře každé akce. |
| `list-component-types` | Vypsat vestavěné typy kategorie: `columns`, `filters`, `fields`, `actions`, `infolist-entries`, `panel-entries`, `widgets`, `modals`, `layouts`. |
| `describe-component-api` | Vypsat veřejné fluent API typu komponenty — signatury, výchozí hodnoty a hodnoty, které každý parametr přijímá (FQCN nebo krátký název jako `badge-column`). |
| `list-icons` | Názvy ikon registrované ve wire `IconManager` (pro `->icon()`). |
| `wire-config` | Efektivní `wire-*` konfigurace nebo jeden tečkovaný klíč. |
| `search-wire-docs` | Prohledat kompletní wireStack dokumentaci a vrátit nejrelevantnější **sekce**. |
| `fetch-wire-doc` | Přečíst celou sekci dokumentace (nebo osnovu dokumentu) podle id. |

### Příklad

Požádání agenta o přidání status sloupce do tabulky obvykle jde takto:

1. `list-component-types` s `category: columns` → vidí, že `badge-column` existuje.
2. `describe-component-api` s `class: badge-column` → naučí se `->color()` a barvy, které přijímá.
3. `describe-table` na vaší komponentě → spáruje existující konvence sloupců.
4. Napíše `BadgeColumn::make('status')->color(...)`.
5. `validate-wire-component` na vaší komponentě → ověří, že barva, ikona i atribut existují.

## Vyhledávání v dokumentaci

V balíčku je přibalená **kompletní anglická dokumentace** — ne její shrnutí — takže nástroje fungují ve
vaší aplikaci bez přístupu k síti i bez naklonovaného wire repozitáře.

`search-wire-docs` ji indexuje po **sekcích**, ne po souborech, a řadí přes BM25 plus bonus za termy, které
sedí na nadpis sekce nebo titulek dokumentu. Výsledek nese `id`, `breadcrumb`
(`BadgeColumn > Badge Colors`), vlastnící `package` a úryvek:

```json
{
  "id": "docs/table/columns/badge.md#badge-colors",
  "breadcrumb": "BadgeColumn > Badge Colors",
  "package": "wire-table",
  "score": 25.13,
  "snippet": "Set the pill colour with the color helper."
}
```

To `id` předejte do `fetch-wire-doc` a přečtete si celou sekci. Předání id dokumentu
(`docs/table/columns/badge.md`) vrátí místo toho jeho osnovu — celé stránky mají desítky kilobajtů, takže
osnova plus cílené dotažení sekcí je levnější a přesnější. `full: true` vrátí celou stránku.

Filtrovat podle balíčku lze přes `package: wire-table` (prefix `wire-` je volitelný). Přijímané hodnoty jsou
`wire-core`, `wire-forms`, `wire-table`, `wire-sortable`, `wire-panels`, `wire-admin`, `wire-modules` a
`wire-boost` — `wire-modules` pokrývá všech šest hotových modulů najednou, protože `docs/modules/` je místo,
kde je dokumentovaný každý z nich, a žádný balíček ten adresář nevlastní sám. Vlastní Markdown
přidáte do indexu přes `wire-boost.docs.paths`; viz [Konfigurace](../start/configuration.md).

## Validace

`validate-wire-component` existuje proto, že tři nejčastější chyby v generovaném wire kódu **nevyhodí
výjimku**, takže test, který ověřuje jen že se komponenta vyrenderuje, zůstane zelený:

| Chyba | Co se reálně stane |
|-------|-----------------------|
| `->color('bleu')` | `Color::resolve()` spadne zpět na šedou — badge se prostě vyrenderuje šedě. |
| `->icon('heroicon-nope')` | Na místě ikony se nevyrenderuje nic. |
| `TextColumn::make('titel')` | Buňka se vyrenderuje prázdná. |

Nástroj komponentu postaví a pak ji ověří proti kanonickým slovníkům — `Color` enum, registrované názvy
z `IconManager` a skutečné atributy modelu (sloupce, casty, `$appends`, accessory a relační cesty). Každý
nález pojmenuje cíl a navrhne, co jste nejspíš mysleli:

```json
{
  "severity": "warning",
  "rule": "unknown-attribute",
  "target": "columns.titel",
  "message": "[posts] has no attribute [titel]; it will render blank.",
  "suggestions": ["title"]
}
```

Kontrola atributů potřebuje dostupnou databázovou tabulku; bez ní se přeskočí (a nahlásí se to), místo aby
se hádalo. Sloupce, které si počítají hodnotu samy přes `->state()`, se nehlásí nikdy.

U agregačního sloupce se kontroluje **relace**, ne jeho název. `TextColumn::make('clients_count')->counts('clients')`
nese jméno atributu, do kterého Eloquent zapíše počet, a ten žádný model nedeklaruje. Nástroj se proto
ptá, jestli je `clients` relace. Když není, nález je `unknown-relation`, a to jako chyba, protože dotaz
při načítání agregace spadne.

### Formuláře akcí

Modální formulář akce se sestaví teprve po kliknutí, takže chyba v něm projde každým testem vykreslení.
Nástroj sestaví každý z nich tak, jak by to udělalo okno: řádkovou, hromadnou i hlavičkovou akci
tabulky, hlavičkové akce stránky, vlastní `actions()` komponenty, každou akci uvnitř `ActionGroup` a
každý krok průvodce. U každého pole pak zkontroluje ikonu a barvu. Nálezy míří až na konkrétní pole a
`actionForms` udává, kolik polí který formulář měl:

```json
{
  "kind": "actions",
  "actionForms": { "pageHeaderActions.publish": 2, "pageActions.onboard": 3 },
  "diagnostics": [
    {
      "severity": "error",
      "rule": "unknown-color",
      "target": "pageActions.onboard.form.plan",
      "message": "Color [blu] is not a wire color; it will silently render as gray.",
      "suggestions": ["blue"]
    }
  ]
}
```

Stránka bez `table()`, `form()` a `infolist()` se kontroluje jen přes své akce (`kind: actions`).

Každý formulář se sestaví proti tomu, co by mu předal jeho hostitel. Řádková akce dostane řádek tabulky a
hromadná akce výběr s tímto řádkem. Hlavičková akce tabulky nedostane žádný záznam a akce stránky dostanou
záznam stránky. `form(fn (Post $record) => …)` se tak sestaví stejně jako po kliknutí. Když formulář vyhodí
výjimku a záznam, který čeká, nebyl k dispozici, protože je tabulka prázdná nebo stránka nemá `record`, je
nálezem varování `needs-record`, ne chyba. O formuláři není známo, že je rozbitý, jen ho tu nešlo sestavit.

Každý builder i každý formulář akce se sestavuje zvlášť. Když některý z nich vyhodí výjimku, třeba
formulář, který při sestavení volá službu, výsledkem je nález `build-failed` u daného cíle (`form()`,
`pageActions.dns.form`). Všechno ostatní se zkontroluje dál.

### Stránky záznamu a jedna akce

Dva volitelné argumenty zužují, co se sestavuje:

| Argument | Účinek |
|----------|--------|
| `record` | Klíč záznamu, který se nastaví do veřejné vlastnosti `$record` komponenty dřív, než se cokoli sestaví, stejně jako to udělá mount stránky pro zobrazení nebo úpravu. Bez něj stránka záznamu skončí jako `build-failed` s hláškou „mounted without a record“. Tentýž záznam dostanou i formuláře akcí, které na něm závisí (`form(fn ($record) => …)`). |
| `action` | Zkontrolovat jen tuto akci: její ikonu, barvu a modální formulář. Název, který nic neodpovídá, je chyba `unknown-action` s návrhem nejbližšího názvu. |

```json
{ "component": "App\\Livewire\\Servers\\ViewServer", "record": "42", "action": "deploy" }
```

## Obecné nástroje (parita s Laravel Boost)

| Nástroj | Popis |
|------|-------------|
| `database-schema` | Tabulky a sloupce, volitelně pro jednu tabulku nebo connection. |
| `database-connections` | Nakonfigurované connections a výchozí. |
| `database-query` | Vykonat `SELECT`, který databáze sama drží jen pro čtení (ve výchozím stavu vypnuto). |
| `last-error` | Nejnovější chyba z log souboru. |
| `read-log-entries` | Posledních N řádků logu. |
| `get-absolute-url` | Převést relativní cestu na absolutní URL. |
| `list-artisan-commands` | Dostupné Artisan příkazy a popisy. |
| `list-routes` | Routy aplikace s metodami, URI, názvem a akcí. |
| `tinker` | Vyhodnotit PHP v kontextu aplikace (ve výchozím stavu vypnuto; jen v lokální aplikaci). |
| `browser-logs` | Nedávné záznamy browser konzole z nakonfigurovaného log souboru. |

## Bezpečnost

`database-query` a `tinker` vykonávají kód nebo čtou libovolná data, takže jsou **ve výchozím stavu vypnuté**.
Zapněte je explicitně:

```dotenv
WIRE_BOOST_DATABASE_QUERY=true
WIRE_BOOST_TINKER=true
```

**`database-query` je jen pro čtení v databázi, ne jen podle kontroly klíčových
slov.** Odmítnout všechno, co nezačíná jako `SELECT`, je první linie a nic víc:
zapisovat umí funkce, kterou `SELECT` zavolá, a také `INTO OUTFILE` nebo
`setval()`. Dotaz proto běží v transakci jen pro čtení, která se vždy vrátí zpět
— PostgreSQL a MySQL/MariaDB prohlásí za read-only transakci, SQLite connection
(`PRAGMA query_only`, potom vrácené, jak bylo) — a jakýkoli jiný driver dostane
aspoň rollback.

**`tinker` běží jen v lokální aplikaci.** `.env`, který ho zapne, cestuje — na
staging, do produkce — a tam by nástroj předal stroj tomu, kdo sedí na druhém
konci MCP spojení. I s `WIRE_BOOST_TINKER=true` proto odpoví chybou, pokud není
`APP_ENV=local`, dokud to aplikace výslovně neřekne jinak:

```dotenv
WIRE_BOOST_TINKER_OUTSIDE_LOCAL=true   # wire-boost.tools.tinker_outside_local
```

Kompletní referenci `wire-boost` configu viz [Konfigurace](../start/configuration.md).
