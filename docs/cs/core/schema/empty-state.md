---
order: 21
api_class: NyonCode\WireCore\Foundation\Schema\EmptyState
summary: "Co povrch ukáže, když není co ukázat: ikona, nadpis, věta a akce, které to napraví."
---

# Empty State

Obrazovka, kterou uživatel potká dřív, než cokoli vytvoří. `EmptyState` je
vycentrovaná ikona, nadpis, věta a — to podstatné — tlačítka, která ho z toho
dostanou. Sáhni po něm všude, kde seznam legitimně může být prázdný, a řekni, co
dělat dál, ne jenom to, že tu nic není.

```php
use NyonCode\WireCore\Foundation\Schema\EmptyState;
```

## Jak to funguje

Empty state je **layoutová komponenta**: žádná hodnota, žádná state path.
Vykreslí jeden vycentrovaný sloupec — jemné šedé kolečko s ikonou, pak nadpis, pak
popis a pak řádek akcí.

**Každá část je volitelná a vynechá se nezávisle.** Žádná ikona, žádné kolečko.
Ani nadpis, ani popis, a zmizí celý textový blok. Žádné akce, žádný řádek
tlačítek. `EmptyState::make()` bez čehokoli nastaveného vykreslí prázdný
vycentrovaný `div`, a proto je užitečné minimum nadpis plus jedna akce.

**Popis dostane horní odsazení jen tehdy, když je nad ním nadpis**, takže popis
sám o sobě sedí tam, kde by byl nadpis, místo aby se vznášel pod mezerou.

**Akce se předává sama sebou a kliká se přes svůj host.** Každá položka je
`Htmlable`, nebo řetězec. `Action` je `Htmlable`, takže se vykreslí jako přesně
to tlačítko, které kreslí její `render()` — s kliknutím `wire:click="mountAction('invite')"`.
To tlačítko nese **jméno** akce a nic dalšího: popisek, closure i autorizace se
podle toho jména znovu hledají na Livewire komponentě, ve které se empty state
vykresluje. Akce proto musí být deklarovaná i tam, kde ji ta komponenta hledá —
v `actions()` na komponentě s `WithActions`, nebo mezi header akcemi panelové
stránky. Akce, která existuje jen uvnitř `->actions([...])`, nakreslí tlačítko,
které po kliknutí nic neudělá.

Řetězec se vypíše tak, jak je, pro vlastní markup:

```php
->actions(['<a href="/orders/import">Importovat objednávky</a>'])
```

Stav „žádné záznamy“ u tabulky i samostatný tag `<x-wire::empty-state>` se
vykreslují přes tentýž partial, takže cokoli se tady naučíte, platí ve všech třech.

## Základní použití

```php
EmptyState::make()
    ->icon('outline:inbox')
    ->heading('Zatím žádné objednávky')
    ->description('Objednávky se tu objeví, jakmile první zákazník dokončí nákup.')
```

## S tím, co se s tím dá dělat

```php
use NyonCode\WireCore\Actions\Action;

EmptyState::make()
    ->icon('outline:users')
    ->heading('No team members')
    ->description('Invite someone to collaborate on this project.')
    ->actions([
        Action::make('invite')->label('Pozvat kolegu'),   // [tl! focus]
    ])
```

<!-- preview: core-empty-state -->

Akce se předává tak, jak je — `->toHtml()` není potřeba, i když jeho zavolání
nakreslí totéž tlačítko. Když předáte víc tlačítek, zalomí se na další řádky
a řádek je vycentrovaný pod popisem. Aby kliknutí něco spustilo, musí host akci
znát podle jména; celé to ukazuje následující příklad.

## Closure místo řetězce

`heading()` i `description()` berou closure, vyhodnocovanou při čtení, takže
zpráva může záviset na tom, na co se uživatel dívá:

```php
EmptyState::make()
    ->icon('outline:magnifying-glass')
    ->heading(fn (): string => "Ničemu neodpovídá \"{$this->search}\"")   // [tl! focus]
    ->description('Zkus kratší dotaz nebo zruš filtry.')
```

## Rozšířený příklad

Panel dashboardu, který ukáže buď svůj obsah, nebo empty state, uvnitř skutečného
Livewire hostu. Akce pozvání je deklarovaná jednou a použitá dvakrát: v `actions()`
ji najde kliknutí, v empty state se nakreslí.

```php
use Livewire\Component;
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Foundation\Schema\EmptyState;
use NyonCode\WireCore\Foundation\Schema\Section;
use NyonCode\WireForms\Concerns\WithActions;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WireForms\Forms\WithForms;

class ProjectOverview extends Component
{
    use WithActions;
    use WithForms;

    public ?array $data = [];

    /** @return array<int, Action> */
    protected function actions(): array
    {
        return [$this->inviteAction()];                             // [tl! focus]
    }

    public function inviteAction(): Action
    {
        return Action::make('invite')
            ->label('Pozvat kolegu')
            ->action(fn () => $this->invite());
    }

    public function form(Form $form): Form
    {
        return $form
            ->statePath('data')
            ->schema([
                Section::make('members')
                    ->label('Tým')
                    ->schema([
                        EmptyState::make()                                  // [tl! focus:start]
                            ->icon('outline:users')
                            ->heading('Zatím žádní členové týmu')
                            ->description('Pozvi někoho ke spolupráci na tomhle projektu.')
                            ->actions([$this->inviteAction()])
                            ->visible(fn (): bool => $this->members->isEmpty()),
                    ]),                                                      // [tl! focus:end]
            ]);
    }

    public function invite(): void
    {
        // ...
    }
}
```

Totéž platí všude, kde se akce vypisuje, místo aby dostala vlastní tag —
`{{ $this->inviteAction() }}` ve view téhle komponenty nakreslí totéž tlačítko
a kliknutí skončí v týchž `actions()`.

`visible()` je ze sdíleného layoutového povrchu, takže empty state z markupu úplně
zmizí, jakmile je co ukazovat.

## Samostatný tag

Týž partial jako Blade tag, pro povrch, který žádné schéma nemá:

```blade
<x-wire::empty-state icon="outline:inbox" heading="Zatím žádné záznamy" />
```

Vlastní empty state tabulky se konfiguruje na tabulce, ne staví tady — viz
[Tabulky](../../table/overview.md).

## EmptyState API

```php
->icon(string|Icon|null $icon)                     // v jemném kolečku nad nadpisem
->heading(string|Closure|null $heading)            // hlavní řádek
->description(string|Closure|null $description)    // vedlejší řádek pod ním
->actions(array $actions)                          // Htmlable (Action) nebo HTML řetězce — viz Jak to funguje
->getIcon(): ?string
->getHeading(): ?string
->getDescription(): ?string
->getActionsHtml(): array
```

Všechno ostatní — `visible()`, `hidden()`, `columnSpan()`, `schema()` — je
společný layoutový povrch. Viz [Společné API layoutů](overview.md#spolecne-api-layoutu).

## Související

- [Schema](overview.md) — slovník, do kterého tohle patří, a společný povrch
- [Callout](callout.md) — druhá prime komponenta
- [Akce](../actions/index.md) — co patří do řádku tlačítek
- [Tabulky](../../table/overview.md) — vlastní stav „žádné záznamy“ u tabulky
