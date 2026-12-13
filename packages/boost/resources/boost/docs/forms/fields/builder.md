---
summary: A list whose every item picks its own block type and schema — where a repeater repeats one shape, a builder chooses among several.
---

# Builder

Block builder for heterogeneous content: a list of items where each item picks
its own block type and is edited with that block's schema. Where a
[Repeater](repeater.md) repeats *one* schema, a Builder chooses among several —
the shape behind a page builder, a landing page, an article body made of
headings, paragraphs, images and callouts.

```php
use NyonCode\WireForms\Components\Builder;
```

## How It Works

**Every item is a type plus its data.** The builder's state is a plain list:

```php
[
    ['type' => 'heading',   'data' => ['text' => 'Hello']],
    ['type' => 'paragraph', 'data' => ['body' => 'World']],
]
```

`type` names one of the declared [blocks](#declaring-blocks), `data` holds that
block's fields. Nothing else is stored — no labels, no icons, no schema. That is
what keeps the content readable by code that knows nothing about the form: the
page that [renders it](#rendering-stored-content) needs only the two keys.

**An item's fields are chosen by its type, on every render.** For item `$i`,
`getItemSchema($i, $type)` looks the stored type up with `getBlock()`, clones that
block's schema and re-binds it under `<statePath>.<i>.data`, so
`TextInput::make('text')` in item 0 binds `content.0.data.text`. Reactivity
follows the repeater's rules: `$get`/`$set`, `afterStateUpdated()` and live
validation resolve against that one item.

**Adding is a Livewire call carrying the chosen block.** The "add" trigger only
opens the picker — that part is Alpine, no roundtrip. Choosing a block calls
`addBuilderItem($statePath, $block)`, which appends `['type' => $block, 'data' =>
[]]` on the server, and the re-render draws the new item with its block's
schema. Remove, duplicate and move are the repeater's own endpoints, unchanged.

**A new item starts empty.** `addBuilderItem()` appends `data => []`, and a field
added to a block later is simply absent from items saved before it. Code that
reads the content must treat every key in `data` as optional.

**A duplicate is a copy of the block's data, minus what the block must not
share.** The repeater's [copy rules](repeater.md#resetting-fields-on-a-copy)
apply to a block's `data`: the `type` is kept, the fields named in
`cloneResets()` start over, `cloneUsing()` gets the `data` (and the block name as
`$type`) — and a repeater or builder inside the block copies its own items by its
own rules. A [stable key](repeater.md#stable-item-keys) lives in `data` too,
beside the block's fields.

**The trap: a stored type is not a declared type.** `addBuilderItem()` appends
whatever block name it is handed, and stored content outlives the code that
declared it — a block renamed or removed next month still sits in last month's
rows. The form copes: an [unknown type](#blocks-that-no-longer-exist) renders its
header and no fields. Your rendering code must cope too, which is why every
example below maps *known* types and skips the rest rather than turning `type`
straight into a view name.

## Basic Usage

```php
use NyonCode\WireForms\Components\Block;
use NyonCode\WireForms\Components\Builder;

Section::make('Page content')
    ->description('Heterogeneous items — each one carries its own block type.')
    ->schema([
        Builder::make('content')
            ->reorderable()
            ->collapsible()
            ->addButtonLabel('Add block')
            ->blocks([                                                   // [tl! focus:start]
                Block::make('heading')
                    ->label('Heading')
                    ->icon('bars-3-bottom-left')
                    ->schema([TextInput::make('text')->label('Text')]),
                Block::make('paragraph')
                    ->label('Paragraph')
                    ->icon('bars-3')
                    ->schema([Textarea::make('body')->label('Body')->rows(3)]),
                Block::make('callout')
                    ->label('Callout')
                    ->icon('information-circle')
                    ->schema([
                        TextInput::make('title')->label('Title'),
                        Textarea::make('body')->label('Body')->rows(2),
                    ]),
            ]),                                                          // [tl! focus:end]
    ])
```

<!-- preview: forms-builder -->

The "add" trigger opens a picker listing every declared block; choosing one
appends an item of that type. Cast the attribute to `array` (or `json`) on the
model — the builder is stored as one JSON column, never through a relation.

## Declaring Blocks

A block is a name, a label, an optional icon and the schema its items are edited
with. The name is what gets stored as `type`, so treat it like a column name:
renaming it orphans every item already saved under the old one.

```php
Block::make('callout')
    ->label('Callout box')              // picker entry and item header — default: from the name
    ->icon('information-circle')        // shown in both
    ->schema([
        Select::make('tone')->options(['info' => 'Info', 'warning' => 'Warning']),
        TextInput::make('title'),
        Textarea::make('body')->rows(2),
    ])
```

A block's schema may use any field and any layout component — a `Grid` of two
inputs, a `Section` inside a block — and its rules are collected through the
layout the same way a form's are.

A `Block` is a definition, not a rendered surface: placing one directly in a form
schema throws a `FormConfigurationException`.

## Naming Items

```php
Builder::make('content')
    ->blocks([...])
    ->itemLabel(fn (array $state) => $state['text'] ?? $state['title'] ?? null)
```

`itemLabel()` is handed the block's `data` envelope rather than the whole item,
so the closure sees the block's own fields. The name renders *beside* the block's
label rather than instead of it — which block a row is stays the first thing a
reader needs, so a collapsed list reads "Heading · Release notes".

## It Is a Repeater

`Builder` extends `Repeater`, so it shares add/remove/reorder, per-item
reactivity, item limits and the form runtime's treatment of a repeated subtree:

```php
Builder::make('content')
    ->blocks([...])
    ->minItems(1)
    ->maxItems(20)
    ->reorderable()
    ->cloneable()
    ->collapsible()
    ->expandLast()
    ->addButtonLabel('Add block')
```

Everything a repeater row can do, a block can: it is dragged with the same
controller, moved with the same keyboard buttons, duplicated by the same
endpoint, and folded under the same expansion policy. The endpoints hold a
builder to its switches the way they hold a repeater — `addable()`, `maxItems()`,
`deletable()`, `reorderable()`, `cloneable()` — and adding a block also requires
its type to be one the builder declares. A type the browser makes up adds
nothing.

Two things do not apply. `relationship()`: mixed block types have no single
related model, so a builder is stored as an array rather than saved through a
relation — and with no relation there is no key to strip, so a duplicated block
is a plain copy unless you [reset fields on it](#resetting-fields-on-a-copy). And `table()`, which throws: a table lays *one* schema out as
columns, and a builder's items each carry a different one.

## Resetting Fields On A Copy

Blocks that carry identifiers — a `Hidden` id a page's anchors or a search index
point at — must not hand them to a duplicate. Name them in `cloneResets()`; they
are keys of the block's `data`. A builder nested in a block declares its own, and
duplicating the outer block applies them to every nested item in the copy:

```php
Builder::make('content')
    ->cloneable()
    ->cloneResets(['_id'])                                          // [tl! focus]
    ->blocks([
        Block::make('section')->schema([
            Hidden::make('_id'),
            TextInput::make('title'),
            Builder::make('children')
                ->cloneResets(['_id'])                              // [tl! focus]
                ->blocks([
                    Block::make('text')->schema([Hidden::make('_id'), Textarea::make('body')]),
                ]),
        ]),
    ])
    ->cloneUsing(fn (array $item, ?string $type): array => $type === 'section'
        ? [...$item, 'title' => "{$item['title']} (copy)"]
        : $item)
```

Duplicating a `section` gives the copy and each of its `text` children a `null`
`_id`, and the copy's title says it is one. The original keeps every id it had.

## Validation

Each item is validated by the block its type names, and by nothing else. When
the form validates, the builder mounts one rule per item at `<path>.*`, and the
validator resolves it against the item it is checking: the item's `type` must
name a declared block, and its `data` is held to that block's field rules, at
`<path>.<index>.data.<field>`. Two blocks may therefore declare a field of the
same name with different rules — a required `text` on a heading beside an
optional one on a section, a `style` select with different options on a quote
and a separator — and each item answers to its own block:

```php
Builder::make('content')->blocks([
    Block::make('heading')->schema([
        TextInput::make('text')->rules(['required', 'max:120']), // [tl! focus]
    ]),
    Block::make('section')->schema([
        TextInput::make('text'), // [tl! focus]
    ]),
    Block::make('quote')->schema([
        Select::make('style')->options(['italic' => 'Italic', 'bold' => 'Bold']), // [tl! focus]
    ]),
    Block::make('separator')->schema([
        Select::make('style')->options(['dashed' => 'Dashed', 'dotted' => 'Dotted']), // [tl! focus]
    ]),
])
```

Errors land at the item's own path (`content.3.data.text`), where the field's
`wire:model` reads them, so a message shows next to its field as it does
anywhere else in the form.

A field with no rules still gets `nullable`, so its value is kept in the
validated data rather than silently dropped. A repeater or builder inside a
block brings its own items' rules, however deep — a builder in a block, a
repeater in a block, a builder in a repeater row — so their items reach
`using()` and the save with their type and their fields.

An item whose type names no declared block — unknown, missing, or not an item
at all — gets no data rules: its `type` fails `required` or `in:`, and nothing
of its data is validated. The save keeps none of it either.

## Blocks That No Longer Exist

An item whose stored type names no declared block renders its type as the header
and no fields, rather than making the whole form unrenderable — so the content
can still be recognised, reordered, or removed. Keep a retired block declared
until its content is migrated if editors still need to change it.

## Blocks Nobody Can Add

Some content arrives in a builder without anybody choosing it: a block your
application locks, an import, a placeholder a workflow puts there. Declare the
block so its items render and validate, and take it out of the picker with
`addable(false)`:

```php
Builder::make('content')
    ->blocks([
        Block::make('paragraph')->schema([Textarea::make('body')]),
        Block::make('locked') // [tl! focus:start]
            ->label('Locked section')
            ->addable(false) // [tl! focus:end]
            ->schema([Placeholder::make('note')]),
    ])
```

The picker leaves it out, and the server refuses `addBuilderItem()` for it too, so
a request that names it anyway adds nothing. A builder whose blocks are all
unaddable shows no add button. Duplicating an existing item is the builder's
`cloneable()`, which this does not change.

## Rendering Stored Content

The builder edits the content; showing it to a visitor is your page's job, and it
needs nothing from the form package. The model hands back the array, and the view
walks it, choosing markup by `type`.

For a handful of blocks, one view with a `@switch` is the whole answer:

```blade
{{-- resources/views/pages/show.blade.php --}}
<article class="prose">
    @foreach ($page->content ?? [] as $item)
        @php($data = $item['data'] ?? [])

        @switch($item['type'] ?? null) {{-- [tl! focus:start] --}}
            @case('heading')
                <h2>{{ $data['text'] ?? '' }}</h2>
                @break
            @case('paragraph')
                <p>{{ $data['body'] ?? '' }}</p>
                @break
            @case('image')
                @isset($data['file'])
                    <img src="{{ Storage::url($data['file']) }}" alt="{{ $data['alt'] ?? '' }}">
                @endisset
                @break
        @endswitch {{-- [tl! focus:end] --}}
    @endforeach
</article>
```

As the blocks grow, give each one its own partial and keep the loop tiny. The
list of known types is the whitelist — an unknown type is skipped, never turned
into a view path:

```blade
{{-- resources/views/pages/show.blade.php --}}
@foreach ($page->content ?? [] as $item)
    @if (in_array($item['type'] ?? null, ['heading', 'paragraph', 'image', 'callout'], true))
        @include('blocks.'.$item['type'], ['data' => $item['data'] ?? []])
    @endif
@endforeach
```

```blade
{{-- resources/views/blocks/callout.blade.php --}}
<aside @class(['callout', 'callout-warning' => ($data['tone'] ?? null) === 'warning'])>
    <strong>{{ $data['title'] ?? '' }}</strong>
    <p>{{ $data['body'] ?? '' }}</p>
</aside>
```

Three things to keep in the partials:

- **Every key is optional.** A new item starts with empty `data`, and a field
  added to a block later is missing from older items. Use `?? ''` / `@isset`,
  not bare `$data['x']`.
- **Stored values are raw.** A `FileUpload` stores a path on its disk, so resolve
  it with `Storage::url()` (or `Storage::disk('s3')->url()`); a `Select` stores the
  option key, not its label.
- **Escape by default.** `{{ }}` escapes, and should. Print a `TiptapEditor` or
  `RichEditor` block through `<x-wire::rich-content :html="$data['body'] ?? ''" />`,
  which sanitises it; `{!! !!}` only for content you produce and trust — never
  for a plain text input.

The read-only admin side has no builder-aware infolist entry:
[`RepeatableEntry`](../../core/infolists/index.md) repeats one schema, so it
cannot show items whose fields differ. Render the same partials there instead.

## Extended Example

A page model, the form that edits it, and the view that shows it — the three
places the content passes through.

```php
use Illuminate\Database\Eloquent\Model;

class Page extends Model
{
    protected $fillable = ['title', 'content'];

    protected function casts(): array
    {
        return [
            'content' => 'array', // [tl! focus] one JSON column holds every block
        ];
    }
}
```

```php
use Livewire\Component;
use NyonCode\WireForms\Components\Block;
use NyonCode\WireForms\Components\Builder;
use NyonCode\WireForms\Components\FileUpload;
use NyonCode\WireForms\Components\Select;
use NyonCode\WireForms\Components\Textarea;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WireForms\Forms\WithForms;

class EditPage extends Component
{
    use WithForms;

    public Page $page;

    public array $data = [];

    public function mount(): void
    {
        $this->form->fill($this->page->only(['title', 'content']));
    }

    public function form(Form $form): Form
    {
        return $form
            ->model($this->page)
            ->statePath('data')
            ->schema([
                TextInput::make('title')->required(),

                Builder::make('content')                    // [tl! focus:start]
                    ->blocks([
                        Block::make('heading')
                            ->icon('bars-3-bottom-left')
                            ->schema([TextInput::make('text')->rules(['required', 'max:120'])]),
                        Block::make('paragraph')
                            ->icon('bars-3')
                            ->schema([Textarea::make('body')->rows(4)]),
                        Block::make('image')
                            ->icon('photo')
                            ->schema([
                                FileUpload::make('file')->image()->disk('public'),
                                TextInput::make('alt')->label('Alt text'),
                            ]),
                        Block::make('callout')
                            ->icon('information-circle')
                            ->schema([
                                Select::make('tone')->options(['info' => 'Info', 'warning' => 'Warning']),
                                TextInput::make('title'),
                                Textarea::make('body')->rows(2),
                            ]),
                    ])
                    ->itemLabel(fn (array $state) => $state['text'] ?? $state['title'] ?? null)
                    ->minItems(1)
                    ->reorderable()
                    ->cloneable()
                    ->collapsible()
                    ->expandLast()
                    ->addButtonLabel('Add block'),         // [tl! focus:end]
            ]);
    }

    public function save(): void
    {
        $this->form->save();
    }

    public function render(): string
    {
        return '<form wire:submit="save">{{ $this->form }}<button>Save</button></form>';
    }
}
```

On save the whole list is written to `content` as JSON, in the order it is shown.
The public page then renders it with the partial loop from
[Rendering Stored Content](#rendering-stored-content):

```blade
{{-- resources/views/pages/show.blade.php --}}
<h1>{{ $page->title }}</h1>

@foreach ($page->content ?? [] as $item)
    @if (in_array($item['type'] ?? null, ['heading', 'paragraph', 'image', 'callout'], true))
        @include('blocks.'.$item['type'], ['data' => $item['data'] ?? []])
    @endif
@endforeach
```

## Builder API

The block-choosing surface. Everything else — `addable`, `deletable`,
`reorderable`, `cloneable`, `cloneResets`, `cloneUsing`, `stableItemKey`,
`collapsible`, `collapsed`, `expandAll`/`expandFirst`/`expandLast`/`collapseAll`,
`itemLabel`, `emptyLabel`, `minItems`, `maxItems` — is the
[Repeater API](repeater.md#repeater-api), unchanged; what a field name means there
is a key of the block's `data`.

```php
->blocks(array $blocks)            // array<int, Block> — the block types this builder can place
->addButtonLabel(?string $label)   // default __('Add block')
->table(bool $condition = true)    // throws FormConfigurationException — see below
->getBlocks(): array
->getAddableBlocks(): array        // array<int, Block> — the ones the picker offers
->getBlock(string $name): ?Block   // null for a name no block declares
->getItemType(mixed $item): ?string // the stored type, or null when missing or empty
->getItemValidationRulesFor(mixed $item): array // the rules of one item: its type, plus the rules of the block it names
```

`table()` is the one part of the Repeater API that does not carry over. The
table layout lays a *single* schema out as columns, and a builder's items each
carry a different block's schema, so there is no shared set of columns to head.
Calling it throws a `FormConfigurationException` rather than accepting the flag
and rendering the ordinary builder regardless.

## Block API

```php
Block::make(string $name)          // the stored `type` — rename it and old items orphan
->label(string|Closure $label)     // picker entry and item header — default: generated from the name
->icon(string|Icon $icon)          // shown in the picker and the item header
->schema(array $components)        // the fields this block is edited with
->addable(bool $condition = true)  // false: kept out of the picker and refused by the server
->isAddable(): bool
```

## Related

- [Repeater](repeater.md) — repeat one schema instead of choosing among several
- [Form Fields](index.md) — the shared field API
- [File Upload](file-upload.md) — what an image block stores, and on which disk
- [Validation](../validation.md) — wildcard paths and per-item rules
