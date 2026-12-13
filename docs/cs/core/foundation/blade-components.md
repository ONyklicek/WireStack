---
order: 50
summary: "Samostatné `<x-wire::*>` komponenty — tlačítka, odznaky, ikony i layoutové — použitelné v libovolném Blade view, bez schématu kolem."
---

# Blade komponenty

Všechno, co framework kreslí, je k dispozici i jako obyčejná Blade komponenta.
View, které není formulář, tabulka ani infolist, může použít tentýž button, badge,
ikonu i layout — a právě díky tomu nevypadají vlastní obrazovky aplikace jako jiný
produkt.

## Blade komponenty

Foundation poskytuje základní komponenty pod namespace `wire::`. `color` a `size`
mluví všude stejným slovníkem — `primary`, `danger`, `success`, `warning`, `info`
a názvy odstínů vedle nich — protože každá z nich se rozhoduje přes kanonické
vlastníky (`HasColor`, `HasSize`), místo aby si nesla vlastní paletu. `outlined`
vymění plnou výplň za obrys.

```blade
{{-- Ikona --}}
<x-wire::icon name="check" />

{{-- Badge --}}
<x-wire::badge color="success">Active</x-wire::badge>

{{-- Tlačítko --}}
<x-wire::button color="primary" size="sm">Save</x-wire::button>

{{-- Dropdown --}}
<x-wire::dropdown>
    <x-slot:trigger>Options</x-slot:trigger>
    <x-wire::dropdown.item>Edit</x-wire::dropdown.item>
    <x-wire::dropdown.item>Delete</x-wire::dropdown.item>
</x-wire::dropdown>

{{-- Soubor: obrázek, když je co ukázat, jinak přípona na barvě své rodiny --}}  {{-- [tl! focus:start] --}}
<span class="flex h-10 w-10 overflow-hidden rounded-lg">
    <x-wire::file-thumb :name="$file->name" :mime="$file->mime_type" :url="$file->previewUrl()" size="md" />
</span>                                                          {{-- [tl! focus:end] --}}
```

**Řádek menu** je `<x-wire::menu-item>` — odkaz, nebo tlačítko odesílající
formulář kolem sebe, nakreslené tak, jak takový řádek kreslí menu frameworku:

```blade
<x-wire::menu-item :href="route('profile')" icon="outline:user-circle">
    Profil
</x-wire::menu-item>
```

Řádek s `href` do této aplikace jde přes `wire:navigate`, když je zapnutý
`wire-core.navigate`; `:navigate="false"` nechá načíst celou stránku a
`:navigate="true"` naviguje i při vypnutém přepínači
([Konfigurace → Navigace](../../start/configuration.md#navigace)).

Tohle je komponenta z core; `<x-wire-admin::menu-item>` je tentýž řádek uvnitř
uživatelského menu [admin shellu](../../admin/layout.md) — takže cokoli tam dáte
vypadá jako to, co v něm už je.

`file-thumb` vyplní jakýkoli box, do kterého ho dáte — stejná komponenta je
32pixelový náhled v řádku i dlaždice přes celou šířku — a `size` (`sm`, `md`,
`lg`) škáluje, co se kreslí uvnitř. Obrázek vykreslí jen tehdy, když soubor je
obrázek **a** dostal `url`; PDF s naprosto platnou URL dostane kartu, protože PDF
protažené přes `<img>` je ikona rozbitého obrázku tvrdící, že je soubor
poškozený.

`srcset` bere kandidáty obou druhů — hustoty (`… 1x, … 2x`) i šířky
(`… 320w, … 640w`) — a `sizes` říká, jak široce box obrázek kreslí. `sizes` se
vykreslí jen vedle šířek a bez zadání spadne na `wire-core.images.sizes`
(výchozí `100vw`):

```blade
<x-wire::file-thumb :name="$file->name" :mime="$file->mime_type" :url="$file->previewUrl('tile')"
    :srcset="$file->widthSrcset()" sizes="(min-width: 1024px) 12rem, 33vw" />
```

## Layoutové komponenty

Kanonický layout slovník žije v `NyonCode\WireCore\Foundation\Schema\*` a je sdílený jak
**formuláři**, tak **infolisty** (forms `Layout\*` třídy rozšiřují core verze). Použijte je v jakémkoli
`->schema([...])` poli místo ad-hoc Blade gridů.

| Komponenta | Účel |
|-----------|---------|
| `Grid` | Responzivní sloupcový grid |
| `Section` | Titulovaná karta s nadpisem/popisem |
| `Fieldset` | Ohraničená skupina s legendou |
| `Flex` | Flexbox řada vedle sebe, která se na mobilu skládá |
| `Tabs` / `Tab` | Záložkové panely |
| `Wizard` / `Step` | Vícekrokový layout |
| `Callout` | Jemný barevný upozorňovací box |
| `EmptyState` | Ikona + nadpis + popis + akce |

```php
use NyonCode\WireCore\Foundation\Schema\{Grid, Section, Flex, Callout};

Section::make('Team')
    ->description('People with access.')
    ->schema([
        // Int reflow, nebo mapa podle breakpointů ve stylu Filamentu.
        Grid::make()->columns(['default' => 1, 'md' => 2, 'lg' => 3])->schema([...]),
    ]);

// Flex: řídit rozdělení, zarovnání, mezery, wrap a růst potomků.
Flex::make()->from('md')->justify('between')->align('center')->gap(6)->wrap()->grow(false)->schema([...]);

// Callout — odstíny barev delegují na kanonickou alert paletu.
Callout::make()->warning()->heading('Heads up')->icon('exclamation-triangle')->dismissible()
    ->content('Something worth noticing.');
```

`Callout` je sdílený vlastník upozorňovacího povrchu; forms `Alert` pole je jeho field-style alias.
Počty sloupců (`Grid`, `CheckboxList`, `Section`, …) přijímají int **nebo** mapu podle breakpointů, klíčovanou
`default`/`sm`/`md`/`lg`/`xl`/`2xl`.

### Samostatné Blade tagy

Stejné layouty jsou také vystaveny jako slot-based `wire::` tagy pro prosté Blade pohledy (bez schema pole):

```blade
<x-wire::callout color="warning" heading="Storage almost full" icon="exclamation-triangle" dismissible> {{-- [tl! focus] --}}
    You have used 95% of your quota. Upgrade to keep uploading.
</x-wire::callout>

<x-wire::section heading="Team" description="People with access to this workspace."> {{-- [tl! focus] --}}
    <x-wire::grid :columns="['default' => 1, 'md' => 2, 'lg' => 3]" gap="gap-3"> {{-- [tl! focus] --}}
        <div class="rounded-lg border border-gray-200 bg-white p-3 text-sm">Amelia — Admin</div>
        <div class="rounded-lg border border-gray-200 bg-white p-3 text-sm">Ben — Editor</div>
        <div class="rounded-lg border border-gray-200 bg-white p-3 text-sm">Cara — Viewer</div>
        <div class="rounded-lg border border-gray-200 bg-white p-3 text-sm">Dan — Viewer</div>
        <div class="rounded-lg border border-gray-200 bg-white p-3 text-sm">Eve — Editor</div>
        <div class="rounded-lg border border-gray-200 bg-white p-3 text-sm">Finn — Admin</div>
    </x-wire::grid>
</x-wire::section>

<x-wire::flex from="md" justify="between" align="center" :gap="4"> {{-- [tl! focus] --}}
    <div class="rounded-lg bg-white p-4 text-sm shadow-sm">Left panel</div>
    <div class="rounded-lg bg-white p-4 text-sm shadow-sm">Middle panel</div>
    <div class="rounded-lg bg-white p-4 text-sm shadow-sm">Right panel</div>
</x-wire::flex>

<x-wire::fieldset legend="Billing address"> {{-- [tl! focus] --}}
    <div class="text-sm text-gray-600">Fields go here…</div>
</x-wire::fieldset>

<x-wire::section>
    <x-wire::empty-state icon="outline:inbox" heading="No invoices yet" description="Invoices you create will show up here."> {{-- [tl! focus] --}}
        <button class="rounded-lg bg-blue-600 px-3 py-2 text-sm font-semibold text-white">New invoice</button> {{-- slot se stane řádkem akcí --}}
    </x-wire::empty-state>
</x-wire::section>
```

<!-- preview: layout-tags -->

Jako tagy existují i záložky a wizard. Obojí řídí Alpine: aktivní záložka nebo
krok je jen client-side stav, bez validace jednotlivých kroků. Každý
`<x-wire::tab>` pojmenuje svou záložku přes `label` a tag z těch popisků
vykreslí lištu záložek. Lištu i aktivní panel (`:active`, výchozí první) kreslí
server, takže jsou vidět ještě před startem Alpine; ostatní panely do té doby
skrývá `x-cloak`:

```blade
<x-wire::tabs>
    <x-wire::tab label="Profile">
        <p class="text-sm text-gray-600 dark:text-gray-300">Your name, your photo and the e-mail address other people see.</p>
    </x-wire::tab>
    <x-wire::tab label="Security">
        <p class="text-sm text-gray-600 dark:text-gray-300">Your password, two-factor authentication and active sessions.</p>
    </x-wire::tab>
    <x-wire::tab label="Billing">
        <p class="text-sm text-gray-600 dark:text-gray-300">Your plan, payment method and past invoices.</p>
    </x-wire::tab>
</x-wire::tabs>
```

<!-- preview: core-blade-tabs -->

Wizard čísluje kroky podle `label` každého `<x-wire::step>` a pod aktuálním
krokem přidá tlačítka Zpět a Další:

```blade
<x-wire::wizard>
    <x-wire::step label="Account">
        <p class="text-sm text-gray-600 dark:text-gray-300">Choose a name and an e-mail address for the new account.</p>
    </x-wire::step>
    <x-wire::step label="Team">
        <p class="text-sm text-gray-600 dark:text-gray-300">Invite the people who will work with you.</p>
    </x-wire::step>
    <x-wire::step label="Confirm">
        <p class="text-sm text-gray-600 dark:text-gray-300">Check the details and create the account.</p>
    </x-wire::step>
</x-wire::wizard>
```

<!-- preview: core-blade-wizard -->

Záznam tak, jak ho kreslí vlastní frontend aplikace, v sandboxovaném rámu
s přepínačem počítač / tablet / mobil, je `<x-wire::record-preview>` — URL je
vaše a rám se znovu načte po `save` hostitele. Má vlastní stránku:
[Náhled záznamu](../actions/preview.md).

```blade
<x-wire::record-preview :url="URL::signedRoute('posts.preview', $post)" />
```

Pro validované vícekrokové toky použijte action-modal wizardy (`HasModal::steps()`) nebo form schema `Wizard`
místo toho — samostatné `<x-wire::tabs>` / `<x-wire::wizard>` jen přepínají panely client-side.

## Související

- [Schéma](../schema/overview.md) — tytéž layouty jako deklarativní komponenty
- [Barvy](colors.md) a [Ikony](icons.md) — atributy, které tyhle komponenty berou
- [Admin shell](../../admin/overview.md) — rám postavený z těchhle komponent
- [Motivy a přizpůsobení](../../start/theming.md) — přebití views za nimi
