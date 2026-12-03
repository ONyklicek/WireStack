---
order: 30
summary: "Tlačítka na read-only povrchu — kam infolistová akce dosáhne a co se změní, když je infolist uvnitř modalu akce."
---

# Akce v infolistu

I z read-only povrchu je co dělat: schválit, stáhnout, otevřít záznam jinde.
Akce v infolistu je obyčejná [akce](../actions/index.md) vykreslená tady — s
jedním pravidlem, které je dobré znát předem: co může a co nemůže spustit
stránka, která neskládá žádnou hostitelskou traitu.

## Akce

Entries, hlavičky sekcí a repeatable řádky mohou nést interaktivní [`Action`](actions.md) tlačítka — postavená ze stejného fluent `Action` API jako table a modal akce a sdílející field-action dispatch kontrakt (`HasFieldActions`). Názvy akcí **musí být unikátní** v rámci infolistu.

> **Požadavek na hostitele.** Akce infolistu dispatchují přes hostitelův `callInfolistAction()`, poskytovaný core action runtime (`InteractsWithActions`). Fungují hned, když je infolist zobrazen [uvnitř action modalu](#uvnitr-action-modalu) (table / `WithActions` hostitel ho skládá). Samostatný infolist vyechovaný v prosté Livewire komponentě dispatchuje jen když ta komponenta skládá action runtime. Resource `ViewPage` ho skládá a svůj infolist mu předává, takže akce s callbackem na detailu resource proběhne. Viz [Panely: Stránky](../../panels/pages.md).

**Hlavičkové akce sekce** — vykreslené v hlavičce sekce, dostanou navázaný záznam:

```php
Section::make('Profile')
    ->headerActions([
        Action::make('edit')->icon('pencil')->action(fn ($record) => /* … */),
    ])
    ->schema([ /* entries */ ]);
```

**Akce entry** — vykreslené pod hodnotou, dostanou záznam a `$state` entry:

```php
TextEntry::make('api_token')
    ->actions([
        Action::make('regenerate')->icon('arrow-path')
            ->action(fn ($record) => $record->regenerateToken()),
    ]);
```

**Akce pro každý řádek** — deklarované na `RepeatableEntry`, vykreslené jednou na řádek a vyvolané s **položkou toho řádku** jako `$record` / `$state`:

```php
RepeatableEntry::make('lines')
    ->schema([TextEntry::make('sku'), TextEntry::make('qty')->numeric()])
    ->actions([
        Action::make('viewLine')->icon('eye')
            ->action(fn ($record) => /* $record je položka řádku */),
    ]);
```

**Kdo je vidí a spustí.** Akce infolistu se řídí stejnými pravidly jako řádková
akce, vyhodnocenými proti záznamu, na který je navázaná entry, sekce nebo řádek:
`authorize()`, `permission()`, `authorizeUsing()` a `visible()` / `hidden()` se
záznamem rozhodují, zda se tlačítko vykreslí, a hostitel se na tatáž pravidla
ptá znovu, když kliknutí akci jmenuje — tlačítko, které uživatel neviděl, request
spustit nemůže. Akce s `disabled()` se vykreslí neaktivní a při volání je
odmítnuta. Akce na widgetech a dalších zobrazovacích komponentách platí totéž.

<a id="inside-an-action-modal"></a>

## Uvnitř action modalu

`ViewAction` (nebo jakákoli akce) může otevřít read-only modal, který ukáže záznam v infolistu. `infolist()` zrcadlí `form()`: záznam akce se naváže automaticky, modal **není** potvrzení a vykreslí jen tlačítko zavření.

```php
use NyonCode\WireCore\Actions\ViewAction;

ViewAction::make()
    ->slideOver()
    ->infolist([
        TextEntry::make('name')->weight('bold'),
        TextEntry::make('email')->copyable(),
        TextEntry::make('created_at')->dateTime()->since(),
    ]);

// Closure forma dostane záznam:
ViewAction::make()->infolist(fn ($record) => Infolist::make()->schema([
    TextEntry::make('name'),
]));
```

## Související

- [Infolisty](index.md) — povrch, na kterém tyhle akce sedí
- [Akce](../actions/index.md) — třídy, které se vykreslují
- [Modaly akcí](../actions/modals.md) — modal s infolistem z druhé strany
- [Panely: Stránky](../../panels/pages.md) — proč stránka detailu neskládá hostitelskou traitu
