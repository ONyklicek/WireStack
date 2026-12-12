---
title: V3 — Sjednocené chování (viditelnost, vrstvy core, pojmenování)
date: 2026-11-14
scope: packages/core (Foundation/Concerns, Foundation/Contracts, Actions, Widgets), packages/table (Columns, Filters), packages/forms (HasOptions), docs + upgrade guide
status: PLÁN — nezahájeno. Zadání vlastníka 2026-11-14 („nedostatky zapsat jako plán pro v3, čímž sjednotíme chování")
origin: zbytek vlny D z 2.10.0 — co nešlo udělat bez BC breaku
parent: architecture/plans/v3-optional-admin-and-module-packages.md
---

# V3 — Sjednocené chování

Ve 2.10.0 se sjednotilo všechno, co šlo bez BC breaku (`HasContextualVisibility`
pro akce a filtry, `DatePreset` v core, `FilterOperator::dateLabel()`,
`HostsTableShell`). Tady je to, co bez breaku nejde. Každá položka mění buď
význam veřejné metody, nebo signaturu, kterou aplikace přepisují, a proto patří
do major verze.

Pravidlo pro celý plán: **jeden pojem = jedna metoda = jeden význam na všech
plochách.** Kde dnes stejné jméno znamená na dvou plochách dvě různé věci, v3
jednu z nich přejmenuje. Nenechá je žít vedle sebe.

---

## 1. Viditelnost: jeden model pro všechny plochy

### 1.1 Co je dnes (změřeno proti stromu 2026-11-14)

| Plocha | Vlastník | `visible()` / `hidden()` znamená | Closure dostane |
|---|---|---|---|
| pole formuláře, widget, položka a skupina navigace, tour | `Foundation\Concerns\HasVisibility` | vykreslit / nevykreslit | `$get` a spol. přes `evaluate()` |
| akce, filtr | `Foundation\Concerns\HasContextualVisibility` (od 2.10) | vykreslit / nevykreslit | záznam (akce), nic (filtr) |
| **sloupec tabulky** | `Foundation\Concerns\HasVisibility` | **výchozí stav v přepínači sloupců** — a jen u `toggleable()` sloupce | nic |
| buňka sloupce | `Column::visibleForRecord()` | vykreslit buňku pro daný záznam | záznam |

Tři zjištění, která plán zakládají:

1. **`Column::hidden()` se při vykreslení neuplatní.** `Column::canView()` vrací
   jen `isAuthorized()` (`packages/table/src/Columns/Column.php`) a `isVisible()`
   čte jen `WithTable` a `TableStateSchema` pro výchozí stav přepínače. Sloupec,
   který není `toggleable()`, se s `->hidden()` vykreslí. Vypadá to jako
   nastavené, ale nastavené to není. Je to přesně ten druh chyby, kvůli kterému
   `NavigationShape` a `ChromeSlot` odmítají neplatnou hodnotu.
2. **Stejné jméno, dva významy.** `->visible(false)` na poli formuláře pole
   nevykreslí. Na sloupci ho vykreslí, jen ho v přepínači ve výchozím stavu
   odškrtne. Kdo zná jednu plochu, chybuje na druhé.
3. **Dva traity pro jednu otázku.** `HasVisibility` (closure čte stav formuláře)
   a `HasContextualVisibility` (closure dostane záznam) se liší jen tím, *co*
   closure dostane. To je otázka `evaluate()` a jeho pojmenovaných argumentů, ne
   dvou implementací.

### 1.1a Hotovo ve 2.x (2.11)

Sloupcová část zjištění 1 a 2 je zavřená bez BC breaku pro dokumentovaný vzor:

- `Column::canView()` = oprávnění **a** pravidlo `visible()`/`hidden()`, vyhodnocené
  jednou bez záznamu (`Column::isFullyHidden()`), pokud sloupec **nevolal**
  `toggleable()`. Takový sloupec pro požadavek neexistuje: `Table::getColumns()` a
  `findColumn()` ho nevrací, takže zmizí z hlavičky, buněk, výběru sloupců, exportu,
  sumářů, hledání, řazení, sloupcových filtrů, `TableIntrospector`, řazení sloupců
  v sortable i z uloženého stavu. Celé deklarované pole dává `getDeclaredColumns()`.
- `toggleable(bool $toggleable = true, bool|Closure $isToggledHiddenByDefault = false)`
  s getterem `isToggledHiddenByDefault()`; `WithTable::resetColumns()` a
  `TableStateSchema` čtou ten. `toggleable()->hidden()` dál znamená „začíná skrytý"
  a vyvolá deprecation (ve 3.0 zmizí, pak `hidden()` znamená všude „neexistuje").
- `toggleColumn()` odmítne sloupec, který není přepínatelný nebo neprojde `canView()`.

Zbývá do v3: `toggleable()->hidden()` přestane být výchozím stavem přepínače
(jen `isToggledHiddenByDefault`), jeden trait viditelnosti (§ 1.2 odrážka 3) a
buňka přes `visible(fn ($record) => …)` (§ 1.2 odrážka 4). Pasti § 1.3 bod 2 a 3
jsou ve 2.x vyřešené (export a sumáře čtou `getColumns()`, uložený pohled sloupec
nevrátí); bod 1 platí dál pro buňkovou část.

### 1.2 Cíl

- **`visible()` / `hidden()` znamená všude „vykreslit / nevykreslit"**, sloupec
  nevyjímaje. `Column::canView()` = oprávnění **a** `isVisible()`.
- **Výchozí stav přepínače dostane vlastní jméno**: `toggleable(hiddenByDefault: true)`
  (tvar, který znají uživatelé Filamentu), čtené přes `isToggledHiddenByDefault()`.
  `WithTable` a `TableStateSchema` čtou to, ne `isVisible()`.
- **Jeden trait viditelnosti** ve `Foundation\Concerns`: `visible(bool|Closure)`,
  `hidden(bool|Closure)`, `isVisible(mixed $context = null)`, `isHidden(mixed $context = null)`.
  Closure se vyhodnotí přes `evaluate()` s kontextem jako pojmenovaným argumentem
  (`$record`, `$get`, `$state`…). Zůstává pravidlo z `HasContextualVisibility`:
  closure, která chce argument, který nikdo nemá, spadne na statickou hodnotu a
  nevyhodí chybu. `HasContextualVisibility` zanikne a jeho testy přejdou na
  společný trait.
- **Buňka sloupce přes stejné API**: `visible(fn (Model $record) => …)` se na
  sloupci vyhodnotí dvakrát. Strukturálně bez záznamu (hlavička, přepínač,
  export), kde closure se záznamem spadne na `true`, a pak pro každou buňku se
  záznamem. `visibleForRecord()` zůstane ve v3 jako alias s `@deprecated`,
  ve v4 zmizí.

### 1.3 Pasti

1. **Skeleton buňky.** `renderCellFast()` vyhodnocuje viditelnost na každém
   řádku. Closure na záznamu je per-row větev, ne tvar skeletonu. Hlídá to
   `TableRenderCountTest` a nesmí přibýt žádné vykreslení šablony na řádek.
2. **Export a sumáře** dnes respektují `canView()`. Jakmile `canView()` začne
   respektovat `hidden()`, zmizí skrytý sloupec i z exportu. To je správně, ale
   musí to být v upgrade guide jako změna chování.
3. **Uložené pohledy a URL** nesou stav přepínače. Sloupec, který je nově
   `hidden()`, se v uloženém pohledu nesmí znovu objevit. `ColumnLayout::pins()`
   a `widths()` už čtou tabulku „jak je deklarovaná teď", stav přepínače musí
   dělat totéž.

---

## 2. Vrstvy core: vyrovnat dluh v `ModuleLayersTest`

### 2.1 Co zbývá (`coreLayerDebt()`)

| Soubor | Hrany | Proč to ve 2.x nešlo |
|---|---|---|
| `Foundation/View/WidgetGrid.php` | → `Widgets` ×1 (docblock) | mřížka *widgetů* patří do modulu Widgets; přesun mění jméno Blade komponenty |
| `Actions/Concerns/HasModal.php` | → `Modals` ×4, `Infolists` ×1 | akce staví `Modal` / `SlideOver` / `Wizard` a infolist přímo |
| `Actions/Concerns/InteractsWithActions.php` | → `Modals` ×1, `Infolists` ×3, `Notifications` ×2 | `sendActionNotification(Notification $n)` přepisuje wire-table i aplikace, takže změna typu parametru je BC break |

### 2.2 Cíl

- **`Foundation\Contracts\ActionNotification`** (typ, zpráva, volitelně akce):
  implementuje ho `Notifications\Notification`. `sendActionNotification()` a
  `sendNotification()` berou kontrakt. Akce staví notifikaci přes továrnu
  rozhodnutou kontejnerem, takže `Actions` nepojmenuje `Notifications`. Je to
  stejný měkký šev, jaký dnes ukazuje `HasLifecycle::resolveNotificationManagerClass()`,
  jen typovaný.
- **`Foundation\Contracts\PresentsModal`** pro `Modal` / `SlideOver` / `Wizard`:
  `HasModal` drží jen konfiguraci (nadpis, šířka, kroky) a modal z ní staví
  továrna v modulu Modals.
- **Infolist v modalu akce** přes kontrakt `Foundation\Contracts\RendersRecordDetail`
  místo `Infolists\Infolist`. `InteractsWithActions` se ptá kontraktu,
  `RepeatableEntry` a `Entry` zná jen modul Infolists.
- **`WidgetGrid` přesunout do `Widgets/View`.** Alias `<x-wire::widget-grid>`
  zůstane, takže pro aplikaci se nic nemění, jen pro toho, kdo importuje třídu.
- Hotovo, až `coreLayerDebt()` vrátí `[]`. Test pak tu funkci smaže a
  zůstanou jen vědomé výjimky.

---

## 3. Pojmenování: jedno jméno, jeden význam

| Dnes | Problém | V3 |
|---|---|---|
| `Column::searchable()` = hledání tabulky sahá na sloupec; `SelectFilter::searchable()` a formulářový `Select::searchable()` = vyhledávací pole v nabídce; `SelectColumn::searchableOptions()` = vyhledávací pole v nabídce | jedno jméno, dva významy; sloupec si kvůli kolizi musel vzít třetí | `searchableOptions()` na **všech** select plochách (filtr, pole, sloupec); `searchable()` jen pro „hledání tabulky sahá sem". `SelectFilter::searchable()` a `Select::searchable()` jako `@deprecated` aliasy ve v3 |
| `Column::canView()`, `Filter::canView()`, `Action::canExecute($record)` | tři jména pro „smí se to ukázat / spustit" | `canView(mixed $context = null)` všude (oprávnění + viditelnost), `canExecute()` jen u akcí a jen pro „smí se spustit" |
| `Filter::isHidden()` (od 2.10 s kontextem), `Column::isHidden()` (bez kontextu, při vykreslení ignorováno) | viz § 1 | vyřeší společný trait z § 1.2 |

---

## 4. Validace voleb: jedno pravidlo pro všechny volby

Ve 2.10 dostal implicitní `in:` formulářový `Select` / `Radio` s volbami
z enumu **nebo pevného pole** a `SelectColumn` validuje vždy. Volby z closure
zůstaly bez omezení, protože jejich sada může záviset na stavu, který vlastník
nechtěl zmrazit. Rozhodnutí do v3:

- **Validovat i volby z closure** (vyhodnotí se ve chvíli validace se stejným
  stavem jako při vykreslení). Vlastník, který opravdu chce přijmout cokoli,
  napíše `->allowAnyValue()`. Výchozí stav je bezpečný a výjimka je slyšet.
- **Vícehodnotový select** dostane `array` + `*`-pravidlo `in:` místo dnešního
  „bez omezení".
- Tabulkový `SelectColumn`, formulářový `Select` a `BulkEditAction` pak čtou
  jedno pravidlo z jednoho místa (`HasOptions::optionRules()`), ne tři kopie.

Ve 2.x (2026-12-03) už dostal **vícehodnotový `Select` a `CheckboxList`**
s pevnými volbami `in:` na každou položku a `BelongsToSelect` kontrolu
příslušnosti k omezenému dotazu voleb (i při vzdáleném hledání).

Ve 2.11 (2026-12-04, větev `fix/choice-fields`) přibylo i zbylé: volby
z closure se validují (vyhodnotí se znovu při validaci), `allowAnyValue()`
existuje na `HasOptions`, vzdálené hledání ověřuje hodnotu přes
`getOptionLabelUsing()` / `getOptionLabelsUsing()`, `disabledOptions()` se
odmítají (kromě hodnoty, kterou už má záznam), `Tags` a `MorphToSelect` validují
jako pravidla a vícehodnotový `Select` hlídá `minItems()`/`maxItems()`. Pravidlo
má jednoho vlastníka (`HasOptions::optionMembershipRule()` +
`Validation\Rules\OfferedOption`). Zbývá jen napojit tabulkový `SelectColumn`
a `BulkEditAction` na stejného vlastníka.

### 4.1 Volby: co zbylo na v3 (audit 2026-12-04)

- **`Select` a `BelongsToSelect` jedno pole.** `Select::relationship()` je ve
  2.x `@deprecated` (na prostém `Select` se nikdy nečetlo). Ve v3 buď
  `relationship()` z prostého `Select` odstranit, nebo — lepší, Filament-like —
  udělat `Select` relačně schopným (logika `BelongsToSelect` do sdíleného
  conceru) a `BelongsToSelect` nechat jako alias.
- **`preload()` jedno chování.** Dnes: u vlastního `getSearchResultsUsing()`
  `preload()` jen nasází první výsledky a hledání zůstává na serveru; u
  `BelongsToSelect` bez callbacku pošle celý seznam a hledání přepne do
  prohlížeče. Ve v3 jedna sémantika („nasázet, hledat dál na serveru") a celý
  seznam jen přes `searchable(false)`.
- **Callbacky dotazu přes `evaluate()`.** `modifyOptionsQueryUsing()` se volá
  pozičně (`$callback($query)`), aby fungovaly closure s libovolným jménem
  parametru. Ve v3 přes `evaluate()` s `$query` a `$get` jako všude jinde.
- **`MorphToSelect\Type::getOptions()` načte celé tabulky** všech typů při
  vykreslení. Ve v3 vzdálené hledání per typ (stejný endpoint jako `Select`)
  a `preload()` per typ.
- **Validace vícehodnotového vzdáleného selectu volá `getOptionLabelsUsing()`
  jednou na položku** (pravidlo je per položka). Ve v3 jedno dávkové ověření
  celé hodnoty na klíči pole.
- **`MorphToSelect` uvnitř `Repeater`u** nedostává pravidla pro dvojici
  (`ProvidesCompanionValidationRules` čte jen `FormValidationResolver`, ne
  `Repeater::getItemValidationRules()`); uloží ji ale `columnsFromState()`.
- **`maxItems()` u vícehodnotového `Select`u v prohlížeči.** Kombobox (core
  `select-control`) limit nezná; server ho vynutí, UI nechá vybrat víc.
- **`Tags` délka položky** je pevně `Tags::MAX_TAG_LENGTH` (255). Ve v3
  konfigurovatelná (`maxItemLength()`), sdílená s `HasCharacterLimits`.

Zastaralé aliasy voleb jsou v tabulce § 11.1.

---|---|---|
| `BelongsToSelect::isPreload()` | `isPreloaded()` | `packages/forms/src/Components/BelongsToSelect.php` |
| `Select::relationship()` na prostém `Select` | `BelongsToSelect::relationship()` | `packages/forms/src/Components/Select.php` |
| callback `BelongsToSelect::createOptionUsing()` s parametrem jiného jména než `$data` (volaný pozičně) | `fn (array $data) => …` vyhodnocený přes `evaluate()` | `packages/forms/src/Components/BelongsToSelect.php::createOption()` |

---

## 4a. Formuláře: co ve 2.x zůstalo napůl kvůli zpětné kompatibilitě

Oprava zápisů z prohlížeče (2026-12-03) zavřela, co šlo bez změny signatur.
Tohle mění chování, na které se aplikace mohly spolehnout, a patří do upgrade
guide:

| Dnes (2.x po opravě) | Proč to není „hotové" | Ve v3 |
|---|---|---|
| `readOnly()` pole se ze stavu prohlížeče nezapisuje (jako `disabled()`) | aplikace, která `readOnly()` používala jen vizuálně a hodnotu ukládala, ji teď ztratí, dokud nepřidá `->dehydrated()` | zdokumentovat jako zamýšlené; `readOnly()` = nezapisuje se |
| `disabled()` / `readOnly()` pole s hodnotou nastavenou na serveru přes `$set` se uloží jen s explicitním `->dehydrated()` | dřív se zapsalo všechno, co prošlo validací | upgrade guide: „hodnotu z `$set` do zamčeného pole označ `->dehydrated()`" |
| callback `createOptionUsing()` dostává jen deklarovaná, zapisovatelná pole formuláře (zamčená s výchozí hodnotou) | dřív dostal surový stav modálu včetně klíčů navíc | upgrade guide |
| `disabled()` na layoutu (Section, Grid…) se propisuje do dětí; `Repeater::disabled()` zamyká vstupy řádků | u JSON repeateru se zamčení dětí uvnitř řádku zatím řeší jen tím, že se celý repeater nezapisuje — po jednotlivých dětech ne | ve v3 per-dítě zamčení i uvnitř řádku (`StateAccess` na úrovni řádku) |
| `removeUploadedFile` maže z disku jen soubor, který je v **uloženém** záznamu; bez záznamu nemaže nic | dřív smazal cokoli, co bylo ve stavu | upgrade guide; zvážit úklid osiřelých souborů jako samostatnou službu |
| klon řádku repeateru zahazuje klíč řádku (`getItemKeyName()`) | dřív klíč klonu poslal klient | beze změny, jen zdokumentovat |
| `ManagePage` (panels) při vytváření předává do create-option / create toku `writableData()` jen tam, kde to forms dělá samo | panels si to musí převzít | sjednotit: jedno místo, kde se z dat formuláře stane zápis |

---

## 4b. Přetypování stavu a další dluh z auditu core (2026-12-03)

### Jedna tabulka přetypování místo čtyř

Dnes převádí hodnotu podle castu čtyři místa a každé jinak:
`Core/State/StateSerializer`, `Core/State/StateHydrator`,
`Core/Hydration/ValueTransformer` (`transform` i `reverseTransform`) a
`Core/Hydration/CastResolver`. Nejviditelnější rozdíl: řetězec `'false'` je
v `StateHydrator` (`filter_var(FILTER_VALIDATE_BOOLEAN)`) `false`, v
`ValueTransformer` a `StateSerializer` (`(bool)`) `true`. Prázdný řetězec u
`int`/`float`/`decimal`/`date` už `ValueTransformer::reverseTransform` převádí na
`null` (2.x oprava), ostatní místa ne.

- **Cíl:** jeden `Foundation`-level převodník (`CastTable` nebo podobně) s jednou
  maticí cast → (do stavu, ze stavu), který všechna čtyři místa volají.
  `CastResolver` zůstává jen jako zdroj „jaký cast má atribut".
- **Proč až ve v3:** sjednocení mění výsledek pro existující data (`'false'`,
  `'0'`, `''`, neparsovatelné datum) a aplikace na dnešní chování mohou spoléhat.
  V upgrade guide tabulka „vstup → 2.x → 3.0" pro každý typ.

### Drobnosti, které čekají na BC okno

- `HasColor::$colorClassCache` je ve 2.x jen `@deprecated` a nikdo ho nečte —
  ve v3 smazat.
- `Core/Metadata/MetadataCache` nemá ve stromu žádného konzumenta; ve 2.x už
  `flush()` opravdu maže, ve v3 buď napojit (`ModelMetadata`), nebo smazat.
- `HasActions::getFieldAction()` vrací i akci, kterou uživatel nesmí spustit
  (`WidgetActionTest` to drží), a hostitel ji odmítá až při volání. Ve v3 má
  lookup filtrovat sám a odmítnutí na hostiteli zůstane jen jako druhá pojistka.
- Kontrakt `ClassifiesComponentActions` umí jen `isRunnable()`; vykreslení se
  ptá `canExecute()`/`isDisabled()` přímo na akci. Ve v3 přidat `isShown()`, aby
  „vykreslit" a „spustit" rozhodovalo jedno místo.
- Zpětné importy mimo pravidla vrstev (nejsou v `ModuleLayersTest`, protože
  míří do jiných balíčků): `Foundation/View/RichContent.php` → wire-forms,
  `Foundation/Routing/Zone.php` → wire-panels, `Foundation/Icons/WireIconSet.php` → wire-forms. Ve v3 kontrakt ve
  `Foundation/Contracts` a implementace v balíčku nahoře.
- Akce podřádku nese podřádek v klíči řádku: `SubRowKey::encode()` skládá
  `rodič~sub~dítě` a `SubRowKey::decode()` pozná podřádek jen podle toho, že
  klíč `~sub~` obsahuje. Řádek, jehož vlastní textový primární klíč `~sub~`
  obsahuje, se tak čte jako podřádek: `findRowAction()` hledá v
  `subRowActions()` a `resolveRowActionRecord()` volá `findSubRowRecord()`, akce
  míří na jiný záznam. Celočíselné, UUID ani ULID klíče to nepotkají, proto to
  ve 2.x zůstává. Ve v3 předávat podřádek samostatně (klíč rodiče a klíč dítěte
  jako dva argumenty volání akce a dvě pole rámce modalu), ne zakódovaný v
  jednom řetězci. Mění to volání z prohlížeče (`SubRowActionClickResolver`) i
  stav rámce, proto až v BC okně.
- Vlastní zdroj dat (`DataSource`) dostává od 2.x negace `!=`, `NOT LIKE` a
  `NOT IN` s významem „řádek bez hodnoty se ponechá" (`FilterOperator::toSourceClause()`),
  tedy jinak, než ta slova znamenají v SQL. Zdroj nad SQL, který operátor
  předá dál beze změny, řádky s NULL potichu zahodí; ve 2.x to říká jen
  kontrakt, dokumentace a CHANGELOG. Ve v3 dát negacím, které NULL ponechávají,
  vlastní jména (např. `NOT LIKE OR NULL`, `!= OR NULL`, `NOT IN OR NULL`),
  aby je zdroj, který je nezná, odmítl (`UnsupportedQueryAspectException`)
  místo vrácení špatných řádků. Mění to operátory, které dostávají už napsané
  zdroje aplikací, proto až v BC okně.
- `wire_mediables.mediable_id` vzniká přes `morphs()` jako `unsignedBigInteger`,
  takže záznam s klíčem ULID/UUID do něj vazbu nezapíše. Ve 2.x je to opt-in
  migrace pod vlastním tagem (`wire-module-media::string-morph-keys`, soubor
  `packages/module-media/database/optional/`), která sloupec změní na
  `string(36)`; `MediaLinks` (relace za `HasMedia::allMedia()`) váže klíč vždy
  jako řetězec a v joinu `whereHas()` přetypuje klíč vlastníka, jakmile sloupec
  drží řetězce (`MediableKeys`, dotaz na schéma jednou za proces). Ve v3 je
  řetězcový sloupec výchozí: `create_wire_mediables_table` použije
  `string('mediable_id', 36)` místo `morphs()` (index `mediable_type, mediable_id`
  zapsaný ručně), volitelná migrace zůstane jen pro instalace ze 2.x a
  `MediableKeys::areStrings()` se smí zjednodušit na „vždy přetypovat". Mění to
  schéma nových instalací a SQL, které aplikace nad tabulkou píšou, proto až
  v BC okně.

## 5. Pořadí

| # | Krok | Proč v tomhle pořadí |
|---|---|---|
| 1 | společný trait viditelnosti + `toggleable(hiddenByDefault:)` | zakládá § 3 (`canView` všude) |
| 2 | `Column::canView()` respektuje `hidden()`, `visibleForRecord` → alias | největší změna chování, ať je v upgrade guide první |
| 3 | pojmenování `searchableOptions()` / `canView()` s aliasy | čistě API, staví na kroku 1 |
| 4 | kontrakty core + přesun `WidgetGrid` | nezávislé, ale mění signatury, které aplikace přepisují |
| 5 | validace voleb z closure + `allowAnyValue()` | poslední: může odmítnout data, která dnes projdou |

## 6. Kritéria hotového

- `ModuleLayersTest::coreLayerDebt()` vrací `[]`.
- Nový architektonický test: každá plocha s `visible()` používá **jeden** trait
  a `HasContextualVisibility` neexistuje.
- `ColumnVisibilityTest`: `->hidden()` na nepřepínatelném sloupci ho nevykreslí
  (hlavička, buňka, export), `toggleable(hiddenByDefault: true)` ho vykreslí
  a jen odškrtne.
- `TableRenderCountTest` a `TablePayloadFuseTest` beze změny rozpočtů.
- Upgrade guide `docs/start/upgrading-to-3.md` (EN + CS strukturálně shodné):
  každý řádek tabulek § 1.1, § 2.1 a § 3 s tím, co přepsat. Žádný odkaz na
  ADR ani plán, ty jsou interní.
- Driver sweep zelený. Kde selektor počítal se sloupcem „skrytým jen
  v přepínači", přepíše se na `toggleable(hiddenByDefault:)`.

## 7. Co to vědomě nedělá

- **Nemění zóny, routing ani shell** — to jsou jiné v3 plány.
- **Neslučuje `CanBeDisabled` s viditelností.** „Vidět" a „smět použít" jsou dvě
  otázky (sloupec jde skrýt, ale ne zakázat) a tak to zůstane.
- **Neruší per-row stav buňky přes `disabled(fn ($record))`** — to je
  `InteractsWithRecordDisabledState` a funguje.

---

## 8. Bezpečné výchozí chování (z auditu 2026-12-03)

Audit 2026-12-03 našel díry, které mají jeden kořen: framework věří stavu
a voláním z prohlížeče. Livewire zpřístupní klientovi každou veřejnou metodu
komponenty i jejích traitů a dovolí mu přepsat každou veřejnou vlastnost bez
`#[Locked]`. Ve 2.x se díry opravují bez breaku: `#[ServerOnly]` na metodách,
`#[Locked]` na vlastnostech, kontroly opakované na serveru a test allowlistu
volatelných metod. V3 obrací výchozí stav, takže bezpečná je cesta, na kterou
nikdo nemusí myslet.

### 8.1 Volatelný povrch: allowlist místo denylistu

| Dnes (2.x) | V3 |
|---|---|
| Metody, které klient nesmí volat, nesou `#[ServerOnly]` (denylist); nová veřejná metoda je volatelná, dokud si jí někdo nevšimne | Metody frameworkových traitů (`WithTable`, `WithForms`, `WithActions`, `WithWidgets`, panel pages) jsou volatelné **jen** s `#[WireCallable]`. Guard odmítne vše ostatní. Test allowlistu zůstane jako kontrola |
| Ladicí metody na komponentě (`getTableRawSql`, `getTableSql`, `dump*`, `dd*`, `getTableDatabaseColumns*`) | Přesun do služby `TableDebugger`, která na komponentě nebude |
| Datové gettery jsou veřejné (`getRecord`, `resolveRecordsByKey`, `getTableRecords`, `getSelectedRecords`, `getSubRows`) | `protected`; kdo je potřebuje z PHP, jde přes `$component->table()` |
| Vstupy s ověřenými daty jsou veřejné (`executeTableActionWithData`, `executeHeaderActionWithData`, `executeBulkActionWithData`, `submitHaltModal(array $formData)`) | `protected`; testovací makra je volají přes vlastní šev |
| Stav modalu, haltu a mountovaných akcí žije ve veřejném stavu, který jde přes wire (`tableState.modal.*`, `mountedActions`, `mountedHalt`); 2.x ho uzamyká nebo drží serverovou kopii | Konfigurace modalu a haltu se do klienta vůbec neposílá. Klient dostane jen neprůhledný token, server si data drží sám (podepsaný snapshot nebo cache s klíčem komponenty) |

### 8.2 Autorizace zapnutá ve výchozím stavu

Konkrétní hodnoty, cíle a pasti pro panel a moduly rozpracovává § 10.

| Dnes | V3 |
|---|---|
| Edit/View/Create stránky resource se policy ptají jen tehdy, když nějaká existuje (2.x oprava); `Form::authorize()` je opt-in | Policy je povinná. Bez ní stránka odmítne přístup, pokud resource neřekne `->withoutAuthorization()` výslovně |
| Panel nemá bránu „smí do panelu“; `['web','auth']` pustí každého přihlášeného | `canAccessPanel()` na uživateli nebo gate `wire-panels.access`, default deny |
| `wire-module-audit`, `-settings`, `-media` mají `permission => null` (kdokoli přihlášený) | Výchozí oprávnění (`audit.view`, `settings.manage`, `media.viewAny`), installer je přidělí roli správce |
| `canReorder()`, `canMoveBoardCard()` vracejí `true` | Ptají se policy (`reorder`, `update`); bez policy jen s výslovným `->reorderable(authorize: false)` |
| `exportTable()` a `importTable()` jdou spustit i bez deklarované `ExportAction` / `ImportAction` | Export a import existují jen přes deklarovanou akci a dědí její `authorize` / `permission` |
| Impersonace: kdo má `users.impersonate`, může převzít kohokoli kromě super-admina | `canBeImpersonated()` na uživateli; default false pro každého, kdo má oprávnění, která impersonátor nemá |
| `wire:install` nabízí Fortify registraci a tenants mají `registration => anyone` | Obojí ve výchozím stavu vypnuté; zapnutí je vědomá volba v installeru |

### 8.3 Soubory a cesty

- **Media:** allowlist typů místo denylistu (2.x odmítá jen typy schopné
  spustit skript). Výchozí disk privátní, soubory se servírují přes controller
  s `Content-Disposition` a CSP. Veřejný disk je opt-in.
- **`FileUpload`:** stav pole přijme jen dočasný upload Livewire nebo referenci
  na soubor, který už na disku pole leží. Kompatibilní větev pro staré
  „zachraňování“ cest z 2.x zmizí.
- **`importTable(string $filePath)`** → `importTable(UploadedFile|StoredFile $file)`.
  Disk a cesta nikdy nepřijdou od klienta.
- **`queueTableExport($format, $disk, $path)`:** disk a cesta ze signatury
  zmizí. Rozhoduje konfigurace nebo `ExportAction`.

### 8.4 Routy jen jako route groups

Ve 2.x mají `wire-media.show` / `wire-media.download` route group `media`
(`Route::wire('media')`), kterou instalátor zapíše, a kvůli kompatibilitě se
navíc umisťují samy přes `wire-core.routes.groups` (`route.automatic`, viz
§ 10). Tiptap route ve wire-forms (`/wire-forms/tiptap/{file}`) dál registruje
service provider a route group zatím nemá. Ve v3: tiptap dostane route group
stejně jako media, `route.automatic` zmizí a zbude jen umístění, které aplikace
napíše přes `Route::wire()` nebo `wire-core.routes.groups`. Upgrade guide:
jeden řádek v `routes/web.php` na skupinu.

### 8.4a `Route::wire()` čte celé `defaults()`

Ve 2.x (2.12) dává `Route::wire()` na každou routu jen to, co skupina vyžaduje
(`GuardsRoutes::requiredMiddleware()` — `auth` panelu, `zones`, `tenant-entry`,
`tenants` a middleware `media` bez `web`), a to na obou cestách. Zbytek
`ProvidesRoutes::defaults()` — prefix, doména, ostatní middleware — čte jen cesta
přes config (`withDefaults()`). Holé `Route::wire('media')` proto sedí na
`/{media}` a `Route::wire('tenants')` na `/register`, vedle Fortify.

Ve v3: `Route::wire()` aplikuje celé `defaults()` (prefix, doménu, middleware)
jako nejspodnější vrstvu a skupina kolem volání i volby volání jdou přes ně —
stejné pořadí jako `defaults → wire-core.routes.defaults → záznam` na cestě přes
config, takže obě cesty dají pro stejnou skupinu stejnou routu. `GuardsRoutes`
zůstane: stráž se nepřebíjí vrstvou nad ní, jen `without_middleware`. Break:
volání v route souboru, které spoléhá na kořenovou adresu (bez prefixu), dostane
prefix skupiny; upgrade guide ukáže `prefix: ''`/`without_prefix` nebo vlastní
`Route::prefix()` jako cestu zpátky. Instalátory, které dnes píšou
`Route::prefix('tenants')->group(fn () => Route::wire('tenants'))`, můžou
prefix vynechat.

### 8.5 Fronta nese kontext

Kontrakt `Foundation\Contracts\RebuildsForQueue`: host řekne, jak se postaví
na workeru (mount parametry, vlastnický záznam relation manageru, tenant).
`RunActionJob`, `RunExportJob` a `RunImportJob` berou v konstruktoru
`QueuedInitiator` (uživatel, guard, tenant) a na workeru jednají jeho jménem.
`queued()` na hostu bez kontraktu vyhodí výjimku už při deklaraci, ne až po
dispatchi. Mění konstruktory jobů a to, co hosty musí implementovat.

### 8.6 Jeden vlastník převodu typů

Hodnotu dnes převádějí čtyři třídy: `Core/State/StateSerializer`,
`Core/State/StateHydrator`, `Core/Hydration/ValueTransformer`
a `Core/Hydration/CastResolver`. Každá to dělá jinak, například `'false'` je
v jedné `true` a v druhé `false`, `''` je `0`, `null` nebo `now()`. V3 je
sloučí do `Foundation\Casting\Caster` s jednou tabulkou. Mění výsledky
okrajových vstupů, a proto patří do major verze.

### 8.7 Kontrakty a mrtvé API

| Dnes | V3 |
|---|---|
| `EloquentRecord::getKey(): int\|string` (TypeError u neuloženého modelu), `ArrayRecord` vrací `''` (záznamy pak sdílejí klíč) | `getKey(): int\|string\|null`, oba stejně |
| `ArrayDotHelper` (kopie `StatePathResolver`), `Core/Metadata/MetadataCache` (bez uživatele), `HasColor::$colorClassCache` (nikdo nečte) | Odstranit |
| `ModalFooterAction` nemá `visible` / `disabled` / `authorize` (2.x doplní concerns) | Patička modalu je plnohodnotná `Action` se stejným povrchem |
| `HeaderAction` a `BulkAction` v core renderují view `wire-table::` | Přesun do wire-table (váže na § 2) |
| `disabled()` na layoutu (Section, Tabs, Repeater) | Zakázaný layout zakáže všechny potomky na serveru i v UI; dokumentovaný jeden model s `CanBeDisabled` |
| `Tags::relationship()` existuje, ale nic nedělá | Buď plná implementace (načtení + sync), nebo odstranit; nenechat API, které tiše nic nedělá |
| `ActionPipeline::pipe()` nahradí výchozí stages | `pipe()` přidává, `withStages()` nahrazuje — dvě jména pro dvě věci |
| Klávesová zkratka `mod+s` znamená jen Ctrl | `mod` = Cmd na macOS, Ctrl jinde (mění chování pro toho, kdo spoléhal na Ctrl) |

### 8.8 Pořadí a kritéria

Do tabulky § 5 patří za krok 5:

| # | Krok | Proč v tomhle pořadí |
|---|---|---|
| 6 | allowlist volatelných metod (§ 8.1) + stav modalu mimo wire | největší dopad na vlastní komponenty aplikací; nástroj na migraci: test allowlistu vypíše, co přidat |
| 7 | autorizace ve výchozím stavu (§ 8.2) | po kroku 6, aby se policy nedaly obejít voláním |
| 8 | soubory, routy, fronta (§ 8.3–8.5) | mění signatury a konfiguraci, upgrade guide po řádcích |
| 9 | převod typů a mrtvé API (§ 8.6–8.7) | nejmenší dopad, uzavírá |

Hotovo, až: test allowlistu běží pro všechny hosty a žádná metoda nemá
`#[ServerOnly]` (atribut zůstane jen jako alias), adversariální sada (každý
nález auditu 2026-12-03 jako `->set()` / `->call()` test) je zelená, upgrade
guide má řádek pro každou položku § 8.

---

## 9. Plocha volatelná z prohlížeče a hooky tabulky (audit 2026-12-03)

Ve 2.x se opravilo, co šlo bez změny signatur: PHP-only metody tabulky nesou
`#[ServerOnly]`, zápisy do `tableState.modal` mimo pole formuláře a zavírací
tlačítko se odmítají, buněčné zápisy hlídá jedna `CellEditPipeline::guardRecord()`.
Tři věci bez breaku nejdou:

1. **`table.configuring` mění sloupce jen pro dotaz.** Sloupec, který plugin
   přidá nebo odebere v `table.configuring`, se projeví v hledání, řazení
   a filtrech, ale `Table::findColumn()`, export a zápis buňky (`updateTableCell`,
   `fillTableCells`, `validateTableCell`) dál čtou složenou instanci. Plugin,
   který tam sloupec *odebere*, ho tedy z exportu ani z inline zápisu neodebere.
   Pro „sloupec všude" existuje `table.composing`. v3: `table.configuring`
   přestane přijímat sloupce (zůstanou filtry a dotaz), změna sloupců jen přes
   `table.composing`.
2. **`#[ServerOnly]` je denylist.** Guard od 2.x čte atribut i z rodičů a
   traitů, takže přepsání metody v podtřídě ji znovu neotevře. Pořád ale platí,
   že nová veřejná metoda je volatelná, dokud ji někdo neoznačí. v3: obrátit na
   allowlist (§ 8.1) — volatelné jsou jen metody označené jako akce prohlížeče.
   `WireCallableSurfaceTest` už oba seznamy drží.
3. **Celý `tableState` je jedna veřejná vlastnost.** Serverová část (rámce
   modalů, halt, verze záznamů) a klientská část (hledání, filtry, výběr) žijí
   v jednom poli a hranici drží `updatingTableState()` přes `ModalStateWrites`;
   zápis celé vlastnosti odmítne až `TypeError` z podpisu hooku. v3: serverovou
   část přesunout do samostatné `#[Locked]` vlastnosti a hranici dát typem,
   ne cestou.

Co se ve 2.x změnilo a aplikace to může pocítit (do upgrade guide 3.0 jako
„už od 2.x"): `executeTableActionWithData()`, `executeBulkActionWithData()`,
`executeHeaderActionWithData()`, `queueTableExport()`, `queueTableImport()`
a `importTable()` nejdou volat z prohlížeče; testovací makra
`callTableAction(..., data:)` a `callTableBulkAction(..., data:)` jdou přes
modal a `submitActionModal`.
Parametr `$confirmed` u `executeTableAction()`, `executeBulkAction()`
a `executeHeaderAction()` se ignoruje (potvrzený průchod přeskakuje `before()`
a spouští ho jen `submitHaltModal()`); v3 ho ze signatur odstraní.
---

## 10. Bezpečné výchozí hodnoty panelů a modulů (rozpracování § 8.2)

V 2.x jsme opravili, co šlo bez změny chování pro existující aplikace. Tohle
zbylo, protože každý bod mění, co se stane po `composer update` aplikaci, která
nic nenastavila — a to je přesně ta aplikace, které výchozí hodnota škodí.

### 10.1 Co je dnes

| Místo | Dnes | Proč je to past |
|---|---|---|
| stráž skupiny `panel` (`GuardsRoutes::requiredMiddleware()`) | `['auth']` | do panelu vejde **každý** přihlášený, i zákazník aplikace se samoobslužnou registrací. Žádná brána „smí do administrace". |
| `wire-module-audit.permission` | `null` | auditní log (kdo co změnil, staré i nové hodnoty) vidí každý, kdo je v panelu. |
| `wire-module-settings.permission` | `null` | nastavení aplikace (mail, branding…) mění každý, kdo je v panelu. |
| `MediaAccess::allows()` bez policy | `true` | bez `Gate::policy(Media::class, …)` smí každý v panelu nahrát, přejmenovat, nahradit i smazat cokoli. |
| `wire-module-tenants.registration` | `'anyone'` | každý přihlášený si založí firmu; u interní administrace nechtěné. |
| `wire-module-media.route.automatic` | `true` | soubory knihovny se routují samy přes `wire-core.routes.groups`, i když aplikace routy jinak píše sama (`Route::wire`). Zavedeno v 2.x jen kvůli kompatibilitě. |

Co už v 2.x je a v3 jen převezme: skupina rout má klíč `'can'`
v `wire-core.routes.groups` a `Route::wire()` jde obalit `can:` middlewarem —
brána tedy jde nastavit, jen není zapnutá. `wire-module-media.refuses`
(HTML/SVG/JS/PHP…) je v 2.x zapnutý rovnou, protože jde o XSS na vlastním
originu, ne o volbu; zůstává.

### 10.2 Cíl

- **Brána panelu** — jedna schopnost (návrh `wire.panel.access`), kterou panel
  přidá ke své skupině rout sám, a `wire:install` ji zapíše do
  `AuthServiceProvider`/`AppServiceProvider` jako `Gate::define` vracející
  `false`, dokud ji aplikace neupraví. Žádný druhý mechanismus vedle `'can'`:
  výchozí hodnota klíče `'can'` skupiny `panel`, nic víc.
- **Audit a nastavení** — výchozí `permission` `'audit.view'` /
  `'settings.manage'` místo `null`; `wire:install` je přidá do seedů rolí přes
  `nyoncode/laravel-permission-extended` (nikdy holý Spatie).
- **Média bez policy** — `MediaAccess` bez policy čte `view` jako povolené,
  zápisové schopnosti (`create`, `update`, `replace`, `delete`) jako zakázané.
  Instalátor publikuje `MediaPolicy` se vším povoleným, aby šlo vědomě vrátit.
- **Registrace firem** — výchozí `'ability'`; SaaS si přepne na `'anyone'`.
- **Routy médií** — `route.automatic` výchozí `false`; instalační krok
  `RouteMediaFiles` (už v 2.x) zapíše `Route::wire('media')` do `routes/web.php`.

### 10.3 Pasti

- Aplikace, která panel používá jen interně a nic nenastavila, po upgradu
  dostane 403 všude. Upgrade guide to musí mít jako **první** bod, s jedním
  řádkem `Gate::define('wire.panel.access', fn () => true)` pro „chci to jako dřív".
- `clean-install` gate (`composer verify:install`) přihlašuje uživatele
  a prochází sidebar — po změně musí instalátor bránu zapsat, jinak padne.
- Driver sweep a workbench běží nad ručně zapojeným skeletonem: brána se tam
  musí definovat taky, jinak všechny drivery zčervenají najednou.

---

## 11. Slovník API (audit konzistence 2026-12-04)

Ve 2.11 se sjednotilo, co šlo bez BC zlomu: Closure u barev, ikon, prefixů,
nadpisů a prázdných stavů; `hiddenLabel()`; `poll()`; `emptyStateHeading()`;
`dehydrateState()` u editovatelných entry; `isConfirmationRequired()`; sdílené
true/false settery. Tady je to, co zlom potřebuje.

| # | Dnes | Proč to ve 2.x nejde | V3 |
|---|---|---|---|
| 11 | `Column::url()` neexistuje, odkaz buňky je `actionUrl()`; `TextInputColumn::url()` byl typ inputu (ve 2.11 deprecated → `type('url')`) | jméno je obsazené podtřídou | `Column::url(string\|Closure)` pro odkaz buňky, `actionUrl()` jako alias |
| 13 | `badge()` znamená u sloupce „vykresli hodnotu jako odznak", u akce/navigace „počítadlo vedle popisku" | dva významy jednoho jména | `badge()` = počítadlo všude; sloupec `asBadge()` |
| 16 | getter velikosti obrázku vrací jednou `?string`, jinde `?int`/`string\|int` | změna návratového typu | jeden `?string` (CSS délka) všude |
| 17 | `nullable()` = u TextInputColumn „'' → null", u polí „validační pravidlo nullable" | dva významy | jeden význam (převod `''` → `null` + pravidlo) |
| 18 | `live()` = u tabulky polling + detekce změn, u polí Livewire `wire:model.live` | dva významy | tabulka `liveUpdates()`, `live()` jen pro pole |
| 19 | `ButtonColumn::visibleWhen()` vedle `visible(Closure)` | duplicitní API | odstranit, `visible(fn ($record))` |
| 20 | `money()` má u sloupce, entry a pole jiné pořadí/jména parametrů | pojmenované argumenty by se rozbily | `money(string\|Closure $currency, ?string $locale = null, int $divideBy = 1)` všude |
| 21 | `displayFormat()` = u data formát zobrazení, u TextInputColumn formátovač Closure | dva významy | TextInputColumn `formatStateUsing()` |
| 27 | parametry `$visible`/`$hidden`/`$disabled` vs `$condition`; `Form::disabled(bool)` bez Closure | pojmenované argumenty by se rozbily | `$condition` všude, `bool\|Closure` všude |
| — | on/off (`onColor`, `onIcon`) u toggle vs true/false (`trueColor`) u boolean | dvě slovní zásoby pro jedno | `true*`/`false*` všude, `on*`/`off*` jako aliasy |
| — | `description()` (pod hodnotou) vs `helperText()` (pod inputem) vs `hint()` | tři jména, překryvy | `helperText()` pro pole, `description()` pro hodnoty; `hint()` beze změny |
| — | modální `icon($icon, $color)` — druhý parametr barva, `HasIcon::icon($icon, $position)` | pozice parametru | `icon()` + `iconColor()` odděleně |
| — | `Filter::emptyState()` = „na co se filtr vynuluje", u tabulky/widgetu prázdný stav | dva významy | `Filter::getResetState()` |
| — | `ButtonColumn::iconOnly()` (styl + skrytý popisek) vs `Action::iconButton()` (styl) | podobná jména, jiný rozsah | `iconButton()` + `hiddenLabel()` všude |
| — | `Filter` má veřejné vlastnosti `$label`, `$default`, `$placeholder`, `$multiple` | sdílené concerns mají `protected`, změna viditelnosti láme čtení `$filter->label` | Filter na `HasLabel`, `HasDefault`, `HasPlaceholder` a sdílený `multiple()` |
| — | `EditableEntry::permission()` skrývá i zakazuje zápis; `TextInputColumn::editPermission()` jen zakazuje zápis a kontroluje roli `Super Admin` + `hasPermissionTo` mimo Gate | jiný význam, a kontrola mimo Gate by změnila, kdo smí zapisovat | `editPermission()` na obou, přes Gate (`isAuthorized`), bez natvrdo zapsané role |
| — | `IconColumn::boolean($trueIcon, $falseIcon)` vs `IconEntry::boolean(bool $condition)` | jiná signatura | `boolean(bool\|Closure $condition = true)` + settery |
| — | widget `heading`/`description` a další typované vlastnosti (`?string`) nejdou rozšířit na `string\|Closure\|null` | podtřída aplikace je redeklaruje | rozšířit typ vlastnosti, zrušit vedlejší `…Using` slot |

### 11.1 Zastaralé ve 2.x, odstraněné ve 3.0

Každý alias hlásí `E_USER_DEPRECATED` přes `Deprecation::method()`.

| Zastaralé | Náhrada |
|---|---|
| `Action::getRenderData()` | `toButtonRenderArray()` |
| `Action::hideLabel()`, `Action::onlyIcon()` | `hiddenLabel()` |
| `Action::isHideLabel()` | `isLabelHidden()` |
| `Action::doesRequireConfirmation()` | `isConfirmationRequired()` |
| `Actions\Concerns\HasColor` (trait) | `Foundation\Concerns\HasColor` |
| `Actions\Concerns\HasButtonStyles` (trait) | `InteractsWithColor`, `HasSize` |
| `Core\Components\{Text,Select,Boolean,Date,Relation}Component` | bez náhrady, odstranit |
| `Column::getTextWeight()` | `getWeight()` |
| `Column::toggleable()->hidden()` | `toggleable(isToggledHiddenByDefault: true)` |
| `TextInputColumn::url()` | `type('url')` |
| `TextInputColumn::getSaveOnBlur()` / `getSaveOnEnter()` / `getLiveValidation()` | `shouldSaveOnBlur()` / `shouldSaveOnEnter()` / `hasLiveValidation()` |
| `Repeater::emptyLabel()` / `getEmptyLabel()` | `emptyStateHeading()` / `getEmptyStateHeading()` |
| widget `pollingInterval()` / `pollingOnlyVisible()` | `poll()` / `pollOnlyVisible()` |
| `EditableEntry::formatForSave()` | `dehydrateState()` (vlastní přetypování `castStateForSave()`) |
| `BelongsToSelect::isPreload()` | `isPreloaded()` |
| `Select::relationship()` na prostém `Select` | `BelongsToSelect::relationship()` |
| callback `BelongsToSelect::createOptionUsing()` s parametrem jiného jména než `$data` | `fn (array $data) => …` přes `evaluate()` |
| `CheckboxList::groups()`, `grouped()`, `getGroups()` | skupiny uvnitř `options()`, `getOptionSections()` |

## 12. Výkon tabulky: přepínače z 2.x se stanou výchozími

Ve 2.x je každá výkonová změna, která mění DOM nebo vzhled, opt-in. Ve v3 se
zapnou samy a přepínač zůstane jen jako únikový (`false`).

- **`Table::leanRows()`** (`wire-table.defaults.lean_rows`) — řádek nenese
  žádný atribut `wire:` kromě vlastního `wire:key` / `wire:partial`; volání akcí,
  položek menu a odkazů nesou `data-wire-action` / `data-wire-record` /
  `data-wire-modal` / `data-wire-seal` a `x-navigate`; volání dělá posluchač
  tabulky (`lean/row-calls.js`) z pevné dvojice metod a jen pro prvky s pečetí
  komponenty. Důvod: Livewire
  4 `findComponentByEl` prochází při startu předchozí sourozence na každé úrovni,
  start roste s druhou mocninou řádků. Ve v3: výchozí `true`; zvážit, zda
  `wire:key="act-…"` na tlačítkách nezrušit i v klasické větvi.
- Past pro v3: akce s `loadingIndicator()` nebo `debounce()` zůstávají na
  `wire:click` (spinner je `wire:loading`). Pokud má být řádek úplně bez
  `wire:`, potřebuje delegovaný posluchač vlastní loading stav.
