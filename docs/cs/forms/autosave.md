---
order: 32
summary: Formulář, který se sám uloží chvíli po dopsání, přes vlastní uložení hostu a bez přepsání novější verze.
---

# Automatické ukládání

Dlouhý formulář (článek, smlouva, blokový editor) přijde o práci, když člověk
zapomene stisknout Uložit. Automatické ukládání odešle stav formuláře samo,
chvíli po dopsání, přes stejné uložení, jaké spouští tlačítko stránky. Nikdy
nezapíše formulář, který se nezměnil, nikdy nevyhodí výjimku do stránky a
s optimistickým zámkem formuláře nikdy nepřepíše verzi, kterou mezitím uložil
někdo jiný.

## Jak to funguje

Automatické ukládání má dvě poloviny a rozdělují si *kdy* a *co*.

**Kdy, to rozhoduje prohlížeč.** Controller `wireAutosave` drží výchozí stav:
stav formuláře jako řetězec, zachycený při načtení stránky a posunutý každým
úspěšným uložením. „Změněno“ znamená, že se aktuální stav od výchozího liší.
Stejné porovnání používá [upozornění na neuložené změny](../panels/pages.md).
Napsat hodnotu a zase ji smazat tedy nic neodešle a pole, které zapisuje stav
bez DOM události (picker, rich editor), se pozná jako každé jiné. Změna spustí
klidovou lhůtu (`delay`) a každá další ji spustí znovu. Když lhůta uplyne, stav
se odešle jednou. Najednou běží jen jedno uložení a změna napsaná během něj se
odešle po něm.

**Co, to rozhoduje host.** Controller volá akci hostu `autosave()`, kterou
dodává trait `InteractsWithAutosave`. Ta spustí `performAutosave()` hostu. Metoda
je abstraktní, protože jen host ví, zda člověk smí ukládat, který formulář
uložit a že automatické uložení nemá přesměrovat. Validace i transakce patří
uložení a automatické ukládání do nich nic nepřidává. Mění jedinou věc,
notifikaci „uloženo“: formuláře hostu ji při automatickém uložení neposílají,
protože to už říká indikátor. Uložení tlačítkem notifikuje dál.

**Odpovědí je stav, ne výjimka.** `autosave()` vrací `['status' => …]` a
controller ho zobrazí:

| Stav | Význam | Co následuje |
|------|--------|--------------|
| `pending` | Změněno, čeká se na klidovou lhůtu | Odešle se po dopsání |
| `saving` | Probíhá | — |
| `saved` | Zapsáno, výchozí stav se posunul | Další změna začíná znovu |
| `invalid` | Validace selhala, chyby jsou na formuláři | Další změna to zkusí znovu |
| `conflict` | Záznam má novější verzi | Do znovunačtení stránky se nic dalšího neodešle |
| `error` | Požadavek selhal (síť, chyba serveru) | Další změna to zkusí znovu |

**Zámek patří formuláři.** Dejte formuláři [`optimisticLock()`](save-lifecycle.md#optimistic-locking)
a kontrola verze proběhne uvnitř transakce uložení pod `lockForUpdate()`. Každé
uložení této stránky, automatické i tlačítkem hostu, posune výchozí hodnotu
zámku, takže stránka nikdy nezamění svůj vlastní zápis za cizí. Uložení, které
narazí na novější verzi, vyhodí `StaleModelException`. `autosave()` na to
odpoví stavem `conflict`, dá na formulář jeho chybu konfliktu a zavolá hook
hostu `autosaveConflicted()`. Bez zámku zapíše automatické uložení „poslední
vyhrává“, stejně jako tlačítko.

Úspěšné uložení, automatické i ruční, navíc dá nadřazenému `wireUnsavedChanges`
vědět, že je formulář uložený (`wire-autosave:saved`). Odchod ze stránky hned po
automatickém uložení tak na nic neupozorní a uložený koncept se zahodí.

## Základní použití

Použijte trait na Livewire komponentě, která formulář hostí, implementujte
`performAutosave()` a vedle formuláře umístěte indikátor:

```php
use Livewire\Component;
use NyonCode\WireForms\Concerns\InteractsWithAutosave;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WireForms\Forms\WithForms;

class EditArticle extends Component
{
    use InteractsWithAutosave; // [tl! focus]
    use WithForms;

    public Article $record;

    public array $data = [];

    public function mount(Article $record): void
    {
        $this->record = $record;
        $this->form->model($record)->fill($record->attributesToArray());
    }

    public function form(Form $form): Form
    {
        return $form
            ->statePath('data')
            ->model($this->record)
            ->optimisticLock() // [tl! focus]
            ->schema([/* … */]);
    }

    public function save(): void
    {
        $this->authorize('update', $this->record);
        $this->form->save();
    }

    protected function performAutosave(): void // [tl! focus:start]
    {
        $this->authorize('update', $this->record);
        $this->form->save();
    } // [tl! focus:end]
}
```

```blade
<div>
    @include('wire-forms::partials.autosave', ['config' => $this->autosaveConfig(delay: 2000)])

    {{ $this->form }}

    <button wire:click="save">Uložit</button>
</div>
```

Partial vykreslí controller i indikátor v jednom elementu a doručí bundle
formulářů, který potřebuje. Funguje proto i v modálu a po `wire:navigate`.

## Obsluha konfliktu

Konflikt nic nezapíše a automatické ukládání se na zbytek života stránky
zastaví. Co nabídnout (znovu načíst, porovnat, zkopírovat text), rozhoduje
stránka. Stav pro to nastavte v hooku. Formulář už chybu konfliktu
(`wire-forms::messages.stale`) nese na své cestě stavu:

```php
use NyonCode\WireForms\Forms\Runtime\StaleModelException;

public bool $staleBanner = false;

protected function autosaveConflicted(StaleModelException $e): void // [tl! focus:start]
{
    $this->staleBanner = true;
} // [tl! focus:end]
```

Slyší to i prohlížeč: controller ze svého elementu odešle `wire-autosave:conflict`
(a také `wire-autosave:invalid`, `wire-autosave:error`, `wire-autosave:saved`)
s `{ path }` v `detail`.

## Háčky pro testy a styly

- `data-testid="form-autosave"` je element controlleru. Jeho `data-status` nese
  aktuální stav (`idle`, `pending`, `saving`, `saved`, `invalid`, `conflict`,
  `error`).
- `data-testid="form-autosave-status"` je viditelný text.

V Pest testu zavolejte akci a ověřte odpověď:

```php
Livewire::test(EditArticle::class, ['record' => $article])
    ->set('data.title', 'Nový titulek')
    ->call('autosave')
    ->assertReturned(['status' => 'saved']); // [tl! focus]
```

## Metody

| Metoda | Typ | Popis |
|--------|-----|-------|
| `performAutosave(): void` | abstraktní, `protected` | Zapíše formulář: autorizace, pak `$this->form->save()` |
| `autosave(): array` | akce | Spustí `performAutosave()` a odpoví `['status' => 'saved' \| 'invalid' \| 'conflict']` |
| `autosaveConflicted(StaleModelException $e): void` | `protected` hook | Volá se při konfliktu, nic se nezapsalo |
| `autosaveConfig(int $delay = 2000, string $path = 'data', string $saveMethod = 'save'): array` | konfigurace | Co partial předá controlleru, `delay` je nejméně 250 ms |
| `AutosaveStatus` | enum | `Saved`, `Invalid`, `Conflict`: odpovědi serveru |
