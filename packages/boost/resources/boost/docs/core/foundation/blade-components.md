---
order: 50
summary: "The standalone `<x-wire::*>` components — buttons, badges, icons and the layout ones — usable in any Blade view, with no schema around them."
---

# Blade Components

Everything the framework draws is also available as a plain Blade component. A
view that is not a form, not a table and not an infolist can still use the same
button, badge, icon and layout — which is what keeps an application's own screens
from looking like a different product.

## Blade Components

Foundation provides base components under the `wire::` namespace. `color` and
`size` speak the same vocabulary everywhere — `primary`, `danger`, `success`,
`warning`, `info` and the hue names beside them — because every one of these
resolves through the canonical owners (`HasColor`, `HasSize`) rather than
carrying a palette of its own. `outlined` swaps the solid fill for a border.

```blade
{{-- Icon --}}
<x-wire::icon name="check" />

{{-- Badge --}}
<x-wire::badge color="success">Active</x-wire::badge>

{{-- Button --}}
<x-wire::button color="primary" size="sm">Save</x-wire::button>

{{-- Dropdown --}}
<x-wire::dropdown>
    <x-slot:trigger>Options</x-slot:trigger>
    <x-wire::dropdown.item>Edit</x-wire::dropdown.item>
    <x-wire::dropdown.item>Delete</x-wire::dropdown.item>
</x-wire::dropdown>

{{-- A file: the picture when there is one, its extension over its family's colour otherwise --}}  {{-- [tl! focus:start] --}}
<span class="flex h-10 w-10 overflow-hidden rounded-lg">
    <x-wire::file-thumb :name="$file->name" :mime="$file->mime_type" :url="$file->previewUrl()" size="md" />
</span>                                                          {{-- [tl! focus:end] --}}
```

A **menu row** is `<x-wire::menu-item>` — a link, or a button that submits the
form around it, drawn the way the framework's own menus draw one:

```blade
<x-wire::menu-item :href="route('profile')" icon="outline:user-circle">
    Profile
</x-wire::menu-item>
```

A row with an `href` into this application follows `wire:navigate` when
`wire-core.navigate` is on; `:navigate="false"` keeps it a full page load, and
`:navigate="true"` navigates when the switch is off
([Configuration → Navigation](../../start/configuration.md#navigation)).

It is the core component; `<x-wire-admin::menu-item>` is the same row inside the
[admin shell's](../../admin/layout.md) user menu, so anything you put there looks
like what is already in it.

`file-thumb` fills whatever box it is put in — the same component is a 32-pixel
row thumbnail and a full-bleed grid tile — and `size` (`sm`, `md`, `lg`) scales
what is drawn inside it. It renders the picture only when the file is an image
**and** a `url` was given; a PDF handed a perfectly good URL still gets the card,
because a PDF drawn through `<img>` is a broken-image icon claiming the file is
damaged.

`srcset` takes candidates in either kind — densities (`… 1x, … 2x`) or widths
(`… 320w, … 640w`) — and `sizes` says how wide the box draws the picture. `sizes`
is rendered only beside widths, and falls back to `wire-core.images.sizes`
(default `100vw`) when none is given:

```blade
<x-wire::file-thumb :name="$file->name" :mime="$file->mime_type" :url="$file->previewUrl('tile')"
    :srcset="$file->widthSrcset()" sizes="(min-width: 1024px) 12rem, 33vw" />
```

## Layout Components

A canonical layout vocabulary lives in `NyonCode\WireCore\Foundation\Schema\*` and is shared by both
**forms** and **infolists** (the forms `Layout\*` classes extend the core versions). Use these in any
`->schema([...])` array instead of ad-hoc Blade grids.

| Component | Purpose |
|-----------|---------|
| `Grid` | Responsive column grid |
| `Section` | Titled card with heading/description |
| `Fieldset` | Bordered group with a legend |
| `Flex` | Side-by-side flexbox row that stacks on mobile |
| `Tabs` / `Tab` | Tabbed panels |
| `Wizard` / `Step` | Multi-step layout |
| `Callout` | Soft colored notice box |
| `EmptyState` | Icon + heading + description + actions |

```php
use NyonCode\WireCore\Foundation\Schema\{Grid, Section, Flex, Callout};

Section::make('Team')
    ->description('People with access.')
    ->schema([
        // Int reflow, or a Filament-style per-breakpoint map.
        Grid::make()->columns(['default' => 1, 'md' => 2, 'lg' => 3])->schema([...]),
    ]);

// Flex: control distribution, alignment, spacing, wrap and child growth.
Flex::make()->from('md')->justify('between')->align('center')->gap(6)->wrap()->grow(false)->schema([...]);

// Callout — color hues delegate to the canonical alert palette.
Callout::make()->warning()->heading('Heads up')->icon('exclamation-triangle')->dismissible()
    ->content('Something worth noticing.');
```

`Callout` is the shared owner of the notice surface; the forms `Alert` field is its field-style alias.
Column counts (`Grid`, `CheckboxList`, `Section`, …) accept an int **or** a per-breakpoint map keyed by
`default`/`sm`/`md`/`lg`/`xl`/`2xl`.

### Standalone Blade tags

The same layouts are also exposed as slot-based `wire::` tags for plain Blade views (no schema array):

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
        <button class="rounded-lg bg-blue-600 px-3 py-2 text-sm font-semibold text-white">New invoice</button> {{-- the slot becomes the action row --}}
    </x-wire::empty-state>
</x-wire::section>
```

<!-- preview: layout-tags -->

Tabs and a wizard come as tags too. Both are Alpine-driven: the active tab or
step is client-side state only, with no per-step validation. Each
`<x-wire::tab>` names its tab with `label`, and the tag draws the tab bar from
those labels. The bar and the active panel (`:active`, default the first) come
from the server, so they are on screen before Alpine starts; the other panels
are cloaked until it does:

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

A wizard numbers its steps from the `label` of each `<x-wire::step>`, and adds
Back and Next below the current one:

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

A record as the application's own frontend draws it, in a sandboxed frame with
a desktop / tablet / mobile switcher, is `<x-wire::record-preview>` — the URL is
yours, and the frame reloads after the host's `save`. It has a page of its own:
[Record Preview](../actions/preview.md).

```blade
<x-wire::record-preview :url="URL::signedRoute('posts.preview', $post)" />
```

For validated multi-step flows use action-modal wizards (`HasModal::steps()`) or the form schema `Wizard`
instead — the standalone `<x-wire::tabs>` / `<x-wire::wizard>` only switch panels client-side.

## Related

- [Schema](../schema/overview.md) — the same layouts as declarative components
- [Colors](colors.md) and [Icons](icons.md) — the attributes these accept
- [The Admin Shell](../../admin/overview.md) — a frame built out of these
- [Theming](../../start/theming.md) — overriding the views behind them
