---
order: 40
summary: "Táž akce jako plné tlačítko, ikona, odkaz nebo sotva znatelný prvek v řádku — mění se vykreslení, nikdy chování."
---

# Tlačítka a vzhled

Jedna akce, několik podob: plné tlačítko v hlavičce, ikona v hustém řádku,
prostý odkaz jinam, klávesová zkratka úplně bez tlačítka. Co se tady mění, je to,
jak je akce nakreslená — nikdy to, co dělá — a slovník barev, velikostí a ikon je
ten kanonický, přes který si své hodnoty řeší každý další povrch frameworku.

## Icon button

```php
Action::make('edit')
    ->icon('pencil')
    ->iconButton()          // tvar icon buttonu: bez výplně, barva na glyfu
    ->hideLabel()
    ->tooltip('Edit record');

// Nebo skrýt jen label
Action::make('edit')
    ->icon('pencil')
    ->hiddenLabel();        // label tlačítko dál pojmenuje pro asistenční technologie
```

<!-- preview: core-action-icon-button -->

`iconButton()` a `hideLabel()` nejsou totéž: první dá tlačítku tvar icon buttonu
a vlastní resolver barev — bez výplně, barva na glyfu — druhé jen odebere slova a
nechá plné tlačítko. `iconButton()` label sám **neodebere**; samotné nakreslí glyf
i label v barvě akce, takže pro holou ikonu ho spojte s `hideLabel()`. Tooltip je
`title` tlačítka, ukáže se při najetí myší. `onlyIcon()` je alias pro
`hideLabel(true)` — zůstal, protože přesně tohle to volání na místě řádkové akce
znamená.

`iconButton()` a `hiddenLabel()` nejsou totéž: první dá tlačítku i čtvercový tvar
icon buttonu a vlastní resolver barev, druhé jen odebere slova. `hiddenLabel()` je
jméno, které používá každá komponenta s labelem; starší `hideLabel()` a
`onlyIcon()` dál fungují, vyvolají upozornění na zastarání a ve 3.0 zmizí.

## URL akce

```php
Action::make('view')
    ->url(fn ($record) => route('users.show', $record), openInNewTab: true);

// Řetězcová URL
Action::make('docs')
    ->url('/docs', openInNewTab: true);
```

URL akce, která vede na stránku této aplikace, se otevře přes `wire:navigate`,
když je zapnutý `wire-core.navigate` (ve výchozím stavu je); nová záložka nebo
jiný web je obyčejný odkaz. `->navigate(false)` nechá jednu akci načíst celou
stránku — třeba stažení souboru — a `->navigate()` ji nechá navigovat, i když
je přepínač vypnutý. Pořadí rozhodování je v
[Konfigurace → Navigace](../../start/configuration.md#navigace).

```php
->url(Closure|string $url, bool $openInNewTab = false)  // fn ($record) => string, nebo jedna URL pro všechny řádky
->navigate(?bool $condition = true)                      // true / false přebije wire-core.navigate; null se jím řídí

Action::make('export')
    ->url(fn ($record) => route('orders.export', $record))
    ->navigate(false); // [tl! focus]
```

## Klávesové zkratky

```php
Action::make('save')->keyboardShortcut('mod+s');
Action::make('delete')->keyboardShortcut('Delete');
```

Každé tlačítko se zkratkou ji poslouchá na celém okně, přes Alpine vazbu
`@keydown`. Kdo na stisk klávesy odpoví:

- **`mod` je Ctrl nebo Cmd.** `mod+s` se spustí na Ctrl+S ve Windows a Linuxu a
  na Cmd+S na Macu; stačí kterákoli z nich. Výslovné `ctrl` dál znamená jen Ctrl.
- **Jeden stisk spustí jednu akci.** Když stejnou zkratku nese víc tlačítek
  (hlavičková akce a akce stránky, nebo řádková akce vykreslená na každém
  řádku), stisk si vezme první tlačítko, které odpoví, a ostatní ustoupí.
  Zakázané tlačítko neodpoví nikdy a stisk, na který nic neodpovědělo, si
  ponechá výchozí chování prohlížeče.
- **Řádková akce odpovídá jen na vlastním řádku** — na řádku pod ukazatelem nebo
  na řádku, který drží fokus — takže `Delete` nesmaže všechny záznamy na stránce.
  Nikdy se nespustí z klávesy napsané do inputu, textarey, selectu nebo
  editovatelné oblasti: psaní do filtru nebo do inline buňky není zkratka.

## Outlined a velikost

```php
Action::make('cancel')
    ->outlined()                    // outline varianta místo výchozí solid výplně
    ->color('gray')
    ->size('sm');

Action::make('save')->icon('check')->color('primary')->size('xs');
Action::make('save')->icon('check')->color('primary')->size('sm');
Action::make('save')->icon('check')->color('primary')->size('md');   // výchozí
Action::make('save')->icon('check')->color('primary')->size('lg');
```

<!-- preview: core-action-sizes -->

Velikost je `xs`, `sm`, `md` (výchozí) nebo `lg` — kanonický slovník `Size`, který
čte každé tlačítko ve frameworku.

## Tiché řádkové akce

Ve výchozím stavu se řádkové akce tabulky vykreslují jako plná, stále barevná
tlačítka. Nastavte styl akcí tabulky na `quiet` pro klidnější, profesionálnější
vzhled — akce v klidu vypadají jako neutrální text a barvu odhalí až na hoveru
nebo klávesovém focusu, takže řádek plný akcí přestane soupeřit s daty.

```php
$table->actionsStyle('quiet'); // výchozí je 'solid'
```

Chování tichého stylu:

- Nedestruktivní akce jsou v klidu neutrálně šedé a svou `->color()` získají na hoveru/focusu.
- **Destruktivní akce zůstávají čitelné i v klidu** (červený text), protože dotyková
  zařízení nemají hover — `DeleteAction` tak čte jako nebezpečná i bez interakce.
- Každá akce si drží viditelný focus ring pro klávesnici.

Jednu akci necháte výraznou tím, že ji vrátíte do plné výplně přes `->solid()`:

```php
$table
    ->actions([
        Action::make('view')->icon('outline:eye'),
        Action::make('edit')->icon('pencil')->color('primary'),
        Action::make('approve')->icon('check')->color('success')->solid(), // zůstane plné tlačítko
        DeleteAction::make()->action(fn ($record) => $record->delete()),                                              // čitelně červené v klidu
    ])
    ->actionsStyle('quiet');
```

<!-- preview: table-actions-quiet -->

Tichý styl je opt-in; existující tabulky zůstávají beze změny. `->solid()` a
`->outlined()` zůstávají dostupné jako override u jednotlivých akcí.

## Extra atributy

```php
Action::make('custom')
    ->extraAttributes([
        'data-testid' => 'custom-action',
        'x-on:click' => 'console.log("clicked")',
    ]);
```

## Související

- [Akce](index.md) — třídy, které se kreslí
- [Foundation: Barvy](../foundation/colors.md) a [Ikony](../foundation/icons.md) — slovník, kterým tahle nastavení mluví
- [Tiché řádkové akce](#tiche-radkove-akce) — varianta pro husté tabulky, výše
- [Vrstva gest](../../table/gestures.md) — klávesnice nad celou tabulkou
