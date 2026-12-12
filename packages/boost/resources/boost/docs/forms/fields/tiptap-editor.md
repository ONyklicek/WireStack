---
summary: "The full editor on TipTap and ProseMirror: tables, images, mentions and alignment, stored as HTML or JSON."
---

# TiptapEditor

Full-featured rich text editor built on [TipTap](https://tiptap.dev/) / ProseMirror. Configurable toolbar, optional extensions (tables, images, text align, highlight), and HTML or JSON output.

```php
use NyonCode\WireForms\Components\TiptapEditor;
```

## Setup

None. The editor's JavaScript ships **pre-bundled inside the package** and the
field's Blade view injects it automatically. There is no npm install, no build
step, and no `app.js` import to add — just use the field and it works out of the box.

The editor is **code-split**: the core bundle (TipTap core + the always-on
extensions) is served at `/wire-forms/tiptap/tiptap-editor.js`, and the opt-in
extensions (`withTables()` / `withImages()` / `withHighlight()` / `withTextAlign()`)
ship in a separate addon bundle that is only loaded when a field on the page
enables one of them. Both share one core chunk, so a page without those extensions
downloads less, and enabling tables never ships a second copy of the editor core.
The `<script type="module">` tags are injected once per page via Livewire's
`@assets` directive; they register the Alpine component `tiptapEditor` that the
view relies on (Alpine ships with Livewire).

> **Publishing the asset (optional).** To have your web server serve the files
> instead of the package route, publish them with:
> ```bash
> php artisan vendor:publish --tag=laravel-assets --force
> ```
> This copies the bundles to `public/vendor/wire-forms/` — the whole stack's, not
> just this package's — and the editor emits those paths from then on, cache-buster
> included. The publish mirrors `dist/` verbatim, so the entries keep resolving their
> shared chunk relative to `vendor/wire-forms/tiptap/`. See
> [Getting Started → JavaScript Assets](../../start/getting-started.md#javascript-assets).

> **Contributors.** The bundles are generated from
> `packages/forms/resources/js/tiptap-editor.js` and `tiptap-editor-addons.js`, and
> committed (with the shared chunk) to `packages/forms/dist/tiptap/`. Rebuild them
> after editing the source with:
> ```bash
> npm run build:forms-assets
> ```

---

## Basic Usage

```php
TiptapEditor::make('bio')
    ->label('Description')
    ->helperText('Saved as HTML. Tables and images are opt-in extensions.')
```

<!-- preview: field-tiptap-editor -->

## Default Content

The editor opens on the field's `->default()` — the canonical default every
component has, no editor-specific method. It is **markup, not plain text**, so a
template arrives pre-formatted:

```php
TiptapEditor::make('intro')
    ->label('Meeting notes')
    ->default('<h2>Weekly sync</h2><p>Release <strong>2.11</strong> moves to Thursday.</p><ul><li>Docs review on Tuesday</li></ul>')
    ->helperText('Opens on the default document while the field is empty.')
```

<!-- preview: field-tiptap-default -->

How it resolves, in order:

1. **The form runtime seeds it.** `fill()` (and a modal action's initial state)
   writes `->default()` into the state bag for any key the caller did not
   provide, so the editor simply opens on a value that is already there.
2. **The editor seeds it when the host did not** — a `null` column, a property
   bound by hand — applying the default whenever the bound value is empty and
   pushing the parsed document back into Livewire, so saving a form the user
   never touched stores the template rather than nothing.
3. **A cleared editor is not empty.** Emptying the content stores `<p></p>`, so
   re-opening a document the user deliberately cleared does *not* bring the
   default back. On an edit form where the column is genuinely `null`, add
   `->defaultOnNull()` to let the default fill it server-side too.

Under `->outputJson()` the default may be a TipTap JSON document string, or the
same HTML — HTML is parsed into a document and stored as JSON either way.

## Custom Toolbar

```php
TiptapEditor::make('content')
    ->toolbarButtons([
        'bold', 'italic', 'underline',
        '|',
        'h2', 'h3',
        '|',
        'bulletList', 'orderedList',
        '|',
        'link', 'undo', 'redo',
    ])
```

<!-- preview: field-tiptap-toolbar -->

Use `'|'` as a visual separator between groups.

## Disable Specific Buttons

```php
TiptapEditor::make('content')
    ->disableToolbarButtons(['codeBlock', 'code'])
```

## No Toolbar

```php
TiptapEditor::make('content')
    ->disableAllToolbarButtons()
```

<!-- preview: field-tiptap-no-toolbar -->

## Extensions

Enable optional extensions individually:

```php
TiptapEditor::make('content')
    ->withTables()       // table insertion + editing
    ->withImages()       // image insertion (via URL prompt)
    ->withTextAlign()    // left / center / right alignment buttons
    ->withHighlight()    // text highlight button
```

When an extension is enabled, its toolbar button is appended automatically.

Tables and images switched on:

```php
TiptapEditor::make('bio')
    ->label('Article')
    ->withTables()
    ->withImages()
    ->helperText('Tables and images switched on: two more buttons at the end of the toolbar.')
```

<!-- preview: field-tiptap-tables -->

## Mentions

A mention is stored as an **identity**, never as a name:

```html
<span data-type="mention" data-mention-trigger="#"
      data-mention-type="article" data-id="12">#Price list 2026</span>
```

There is no `href` in there, and the text is a *fallback*. Every render looks the
record up again, so renaming an article renames it in every document that ever
mentioned it, and a link can never outlive the permission that granted it. The
price is that stored content is no longer displayed by echoing it — see
[Displaying content with mentions](#displaying-content-with-mentions) below.

People under `@`, tasks and invoices under `#`:

```php
use NyonCode\WireForms\Components\Mention;
use NyonCode\WireForms\Components\Mention\Source;

TiptapEditor::make('bio')
    ->label('Comment')
    ->mentions(                                                          // [tl! focus:start]
        Mention::make('@')->source(
            Source::make(User::class)->titleAttribute('name')->label('People'),
        ),
        Mention::make('#')->sources([
            Source::make(Task::class)->titleAttribute('title')->label('Tasks'),
            Source::make(Invoice::class)->titleAttribute('number')->label('Invoices'),
        ]),
    )                                                                    // [tl! focus:end]
    ->helperText('Type @ for people, # for tasks and invoices.')
```

<!-- preview: field-tiptap-mentions -->

### One trigger, several models

A trigger is not a model. `@` naming people and `#` naming anything the site
publishes are the same feature, and the second one only works when one trigger
can hold several sources:

```php
use Illuminate\Database\Eloquent\Builder;
use NyonCode\WireForms\Components\Mention;
use NyonCode\WireForms\Components\Mention\Source;

TiptapEditor::make('body')
    ->mentions(
        Mention::make('@')->source(
            Source::make(User::class)->titleAttribute('name')->label('People'),
        ),
        Mention::make('#')->sources([                                    // [tl! focus:start]
            Source::make(Article::class)
                ->titleAttribute('title')
                ->label('Articles')
                ->modifyOptionsQueryUsing(fn (Builder $query) => $query->published()),

            Source::make(Page::class)->titleAttribute('title')->label('Pages'),
        ]),                                                              // [tl! focus:end]
    )
```

That is why the document stores a morph type beside the id: under one `#`, `12`
alone would not say whether it means an article or a page.

Each source is queried separately and the rows are grouped by source label — a
`UNION` would cost the per-source scoping, which is the reason several sources
share a trigger in the first place. Rows are **not** ranked against each other
across sources: the list says which group a row came from rather than pretending
to know that an article beats a page.

### Scoping and authorisation

`modifyOptionsQueryUsing()` decides what the **author** may insert:

```php
Source::make(Article::class)
    ->titleAttribute('title')
    ->modifyOptionsQueryUsing(fn (Builder $query) => $query->whereBelongsTo($team))
```

What a stored mention resolves to later is scoped again at render time, where the
viewer may be somebody else entirely — see
[`MentionRegistry`](#models-you-do-not-own).

The suggestion endpoint never answers an empty search term: an unfiltered mention
list is a user-enumeration endpoint, not a search.

### Making a model mentionable

The record itself is the one thing that always knows its own fresh name, so that
is where the render-time facts live:

```php
use NyonCode\WireCore\Foundation\Mentions\Contracts\Mentionable;

class Article extends Model implements Mentionable
{
    public function getMentionLabel(): string           // [tl! focus:start]
    {
        return $this->title;
    }

    public function getMentionUrl(): ?string
    {
        return $this->published ? route('articles.show', $this) : null;
    }                                                   // [tl! focus:end]
}
```

Returning `null` from `getMentionUrl()` is meant: the mention renders named but
not clickable.

### Models you do not own

A package's `User`, a vendor's `Page` — register the same facts at boot instead:

```php
use Illuminate\Database\Eloquent\Model;
use NyonCode\WireCore\Foundation\Mentions\MentionRegistry;

public function boot(MentionRegistry $mentions): void
{
    $mentions->register(Page::class)
        ->titleAttribute('title')                                        // [tl! focus:start]
        ->url(fn (Model $page) => route('pages.show', $page))
        // Viewer-scoped visibility belongs here: a record the query excludes is
        // simply not found, and an unresolvable mention renders as plain text.
        ->modifyQueryUsing(fn ($query) => $query->where('visibility', 'public')); // [tl! focus:end]
}
```

Deleted and not-allowed-to-see take the same path deliberately. It is the one
that leaks nothing — a fresh title pulled straight from the database is the leak.

Without either the contract or a registration the mention still renders: it keeps
the label the document was written with, which was correct at the time and not
after.

### Displaying content with mentions

`{!! $post->body !!}` would print the identities and no links at all. Read the
content back through the renderer instead:

```blade
{{-- Blade, and anywhere else --}}
<x-wire::rich-content :html="$post->body" class="prose" />
```

```php
// An infolist
HtmlEntry::make('body')->label('Body')

// A table cell — implies ->html()
TextColumn::make('body')->richContent()
```

All three go through the same owner
(`NyonCode\WireCore\Foundation\Html\RichContentRenderer`): it
[sanitises](#sanitisation) the stored markup first, then resolves its mentions
through `MentionRenderer`. An application can call either directly — but
`MentionRenderer` on its own only resolves mentions, it does not sanitise:

```php
use NyonCode\WireCore\Foundation\Html\HtmlPolicy;
use NyonCode\WireCore\Foundation\Html\RichContentRenderer;
use NyonCode\WireCore\Foundation\Mentions\MentionRenderer;

$html = app(RichContentRenderer::class)->render($post->body, HtmlPolicy::richContent());

// Just the identities — for a notification sweep, say.
$mentioned = app(MentionRenderer::class)->extract($post->body);
```

A document naming twelve articles and three users costs **two** queries, not
fifteen: references are grouped by stored type and fetched with one `whereKey()`
each. Content holding no mentions is returned byte-for-byte and never reaches the
DOM parser.

> **A table cell is rendered on its own**, so those lookups batch within one cell
> and not across the page: twenty-five rows with `richContent()` are twenty-five
> lookups. Worth it on a narrow table of documents; not on a listing that only
> shows the first eighty characters.

### Typing across spaces

Off by default. With `allowSpaces()` the suggestion has no way to know where the
mention ended, so it keeps swallowing the sentence after it until something
dismisses the list:

```php
Mention::make('#')->allowSpaces()
```

Titles are usually findable from their first word anyway — `#price` finds
`Price list 2026`, because the matching happens on the server against the whole
column.

### Delivery

The mention node and TipTap's suggestion engine ship as a **third** ESM entry
(`tiptap-editor-mentions.js`), injected only for a field that declares mentions.
An editor with tables and no mentions never downloads it, and the shared
`@tiptap/core` chunk is not duplicated.

## Output Format

```php
// Default: HTML string stored in the model
TiptapEditor::make('body')->outputHtml()

// Store as TipTap JSON document (serialised as a JSON string)
TiptapEditor::make('body')->outputJson()
```

## Sanitisation

The value is sanitised **on the server**, when a record is loaded into the field
and again when the form is saved — in a repeater row and a builder block too. The
editor in the browser is no boundary: a Livewire property takes any string anybody
posts to it, so what reaches the column is decided here.

**What survives is what this editor can write**, read from its extensions rather
than its toolbar. StarterKit is always on, and its input rules write a heading for
`# ` or a list for `- ` whether a toolbar button exists or not:

| Always | With |
|--------|------|
| paragraphs, headings 1–3, bold, italic, underline, strike, inline code, code blocks, lists, blockquote, links, hard breaks, rules | |
| images (`src`, `alt`, `title`, size, `data-media-id`) | `withImages()` |
| tables, their cells and column widths | `withTables()` |
| `mark` | `withHighlight()` |
| `text-align` on paragraphs and headings | `withTextAlign()` |
| the mention identity (`data-type`, `data-id`, …) | `mentions()` |

A link keeps only `http`, `https`, `mailto`, `tel` or a relative URL and always
gets `rel="noopener noreferrer nofollow"`; an image only `http`, `https` or a
relative URL. Scripts, styles, iframes and event handlers never survive. The
complete rules are [HtmlPolicy](../../core/foundation/html-policy.md).

**A JSON document is checked node by node** under `outputJson()`: an unknown node
type is dropped with its content, an unknown mark or attribute is dropped, a link
mark with an unsafe `href` and an image with an unsafe `src` go, and every other
attribute must pass its rule (a heading level 1–3, an alignment, a code language
name). Text is never HTML in a JSON document, so it is left as text.

Narrow or widen the policy, or — for content only trusted authors write — switch
it off:

```php
use NyonCode\WireCore\Foundation\Html\HtmlPolicy;

TiptapEditor::make('comment')
    ->sanitizeUsing(fn (HtmlPolicy $policy) => $policy->withoutElements('blockquote'))

TiptapEditor::make('landing')
    ->dangerouslySkipSanitization()   // trusted authors only — never user input
```

Under `sanitizeUsing()` the closure receives this editor's default — already
narrowed to its extensions — and returns the policy to use.

> **Content saved before 2.12 is not rewritten** until somebody saves it again.
> The display surfaces sanitise on their own, so it cannot run script when it is
> printed through them.

## Custom Nodes and Marks

An application with its own TipTap extension — a link to an internal document, a
reference to a media item — has to declare what that extension writes, or the
sanitiser treats it like any other unknown node: **under `outputJson()` the node
is dropped with its content on the next save, and in HTML its element and
attributes are stripped**. Declare it once and it is held to the same rules as
the built-in nodes.

**How a declaration is applied.** An editor's schema is built in three steps,
each on top of the last:

1. what its extensions write (StarterKit, `withImages()`, `mentions()`, …);
2. every node and mark the application registered in `RichContentExtensions`;
3. the field's own `schemaUsing()` callback.

The schema is an immutable value, so the callback must **return** the result of
its chain — one that returns nothing throws rather than quietly stripping every
custom node. A later step wins: a field can narrow what the application
registered (`withoutNodes()`), and a redeclared attribute takes the new rule.

**What a declaration holds:**

- `attributes` — what a JSON document may store on the node, each held to an
  `AttributeRule`. An undeclared attribute is dropped; a value that fails its
  rule is dropped; a `required()` attribute that is missing or fails drops the
  whole node.
- `content` — whether the node may hold child nodes. The children are walked like
  any other node: an unknown child, an unsafe link mark inside, an undeclared
  attribute — all go. `content: false` makes it a leaf that keeps no children.
- `renderedAs` — the HTML the node renders to, `tag => attributes`, exactly as
  [`HtmlPolicy::allowElement()`](../../core/foundation/html-policy.md#attribute-rules)
  takes it. This is what an HTML-mode editor keeps, and what every display
  surface prints. Without it, HTML keeps nothing of the node.

Rules come from `AttributeRule`, the same vocabulary on a JSON attribute and on
an HTML one:

```php
use NyonCode\WireCore\Foundation\Html\AttributeRule;

AttributeRule::pattern('/^[0-9a-hjkmnp-tv-z]{26}$/i')   // a regex the value must match
AttributeRule::oneOf(['inline', 'card'])     // one of these values
AttributeRule::url()                          // a link: http, https, mailto, tel, relative
AttributeRule::mediaUrl()                     // a source: http, https, relative
AttributeRule::integer(1)                     // a whole number, optionally bounded
AttributeRule::using(fn (mixed $value): bool => is_array($value) && count($value) <= 10)
```

A regex string, a list of values and a Closure are accepted as short forms. A
`url()` attribute goes through the same scheme check as a link's `href`, so
`javascript:` — or `java\tscript:` — never survives it.

### For every editor

Register the extension once, in a service provider's `boot()`. It applies to
every `TiptapEditor` and to `<x-wire::rich-content>`, `HtmlEntry` and
`TextColumn::richContent()`, so a display never strips what a save kept:

```php
use Illuminate\Support\ServiceProvider;
use NyonCode\WireCore\Foundation\Html\AttributeRule;
use NyonCode\WireCore\Foundation\Html\RichContentExtensions;

class AppServiceProvider extends ServiceProvider
{
    public function boot(RichContentExtensions $richContent): void
    {
        $ulid = '/^[0-9a-hjkmnp-tv-z]{26}$/i';

        $richContent->allowNode( // [tl! focus:start]
            'nexusLink',
            attributes: ['documentId' => AttributeRule::pattern($ulid)->required()],
            content: true,
            renderedAs: ['a' => ['data-type' => ['nexus-link'], 'data-document-id' => $ulid]],
        );

        $richContent->allowNode(
            'mediaReference',
            attributes: [
                'mediaId' => AttributeRule::integer(1)->required(),
                'src' => AttributeRule::mediaUrl(),
            ],
            content: false,
            renderedAs: [
                'figure' => ['data-media-id' => '/^\d+$/'],
                'img' => ['src', 'alt'],
            ],
        ); // [tl! focus:end]
    }
}
```

The registry is a singleton read on every sanitisation and changed by none, so
it is safe under Octane — write to it from `boot()`, never per request.

### For one field

```php
use NyonCode\WireForms\Support\TiptapSchema;

TiptapEditor::make('body')
    ->outputJson()
    ->schemaUsing(fn (TiptapSchema $schema) => $schema
        ->allowMark('comment', ['commentId' => '/^\d+$/'], renderedAs: ['span' => ['data-comment-id' => '/^\d+$/']])
        ->withoutNodes('mediaReference'))   // registered for the app, not wanted here
```

A per-field declaration is invisible to the display surfaces, which cannot know
which field wrote a column — register what is printed elsewhere in
`RichContentExtensions`.

### TiptapSchema at a glance

| Method | Type | Description |
|--------|------|-------------|
| `allowNode(string $type, array $attributes = [], bool $content = true, array $renderedAs = [])` | `TiptapSchema` | Allow a node; on an existing type, add attributes to its own |
| `allowMark(string $type, array $attributes = [], array $renderedAs = [])` | `TiptapSchema` | Allow a mark; on an existing type, add attributes to its own |
| `withoutNodes(string ...$types)` | `TiptapSchema` | Take the nodes away — everything in them and their HTML too |
| `withoutMarks(string ...$types)` | `TiptapSchema` | Take the marks and their HTML away; the text stays |
| `nodeAttributes(string $type)` | `?array` | A node's attribute rules, or null when it is not allowed |
| `markAttributes(string $type)` | `?array` | A mark's attribute rules, or null when it is not allowed |
| `allowsContent(string $type)` | `bool` | Whether the node may hold child nodes |
| `htmlPolicy()` | `HtmlPolicy` | The policy HTML is sanitised with, derived from the schema |

`RichContentExtensions` takes the same `allowNode()` and `allowMark()`, and
`htmlPolicy(?HtmlPolicy $base = null)` gives the policy the display surfaces use.

### In the browser

Everything above is the server half: what a saved document may keep. The editor
in the browser is a separate program, and a node it was never taught is one
ProseMirror **drops while parsing** — the stored link is gone from the editor
before anyone touches it, and the next save writes the document without it. So
an application node has two halves, and the browser half is code: a TipTap
`Node` or `Mark`, registered under a name the field then declares.

**How the editor finds it.** The editor bundle publishes a registry,
`window.WireTiptapExtensions`. A script registers a factory under a name; a field
declares the names it needs with `extensions()`. Before the editor opens, it
waits for every declared name, builds each extension from its factory, and only
then parses the content. The factory is handed the editor's own `@tiptap/core`
(`Node`, `Mark`, `Extension`, `mergeAttributes`) and the field's config, so the
application bundles no second copy of the core — two ProseMirror cores on one
page do not recognise each other's schema objects.

The order the scripts run in does not matter. The array form below works whether
the script runs before the editor bundle, after it, or after a `wire:navigate`
visit, because the registry adopts what was pushed before it existed and the
editor waits for what arrives after it:

```js
// resources/js/nexus-tiptap.js — top level, never inside alpine:init
(window.WireTiptapExtensions ??= []).push([ // [tl! focus:start]
    'nexusLink',
    ({ Node, mergeAttributes }) => Node.create({
        name: 'nexusLink',
        group: 'inline',
        inline: true,
        content: 'text*',
        addAttributes() {
            return {
                documentId: {
                    default: null,
                    parseHTML: (element) => element.getAttribute('data-document-id'),
                    renderHTML: (attributes) => ({ 'data-document-id': attributes.documentId }),
                },
            }
        },
        parseHTML: () => [{ tag: 'a[data-type="nexus-link"]' }],
        renderHTML: ({ HTMLAttributes }) => ['a', mergeAttributes({ 'data-type': 'nexus-link' }, HTMLAttributes), 0],
        addCommands() {
            return {
                insertNexusLink: (documentId, text) => ({ commands }) => commands.insertContent({
                    type: 'nexusLink', attrs: { documentId }, content: [{ type: 'text', text }],
                }),
            }
        },
    }),
    {
        // What a toolbar button named after the extension runs.
        command: ({ editor, component, config }) => component.$dispatch('pick-document', { field: config.statePath }),
        isActive: ({ editor }) => editor.isActive('nexusLink'),
    },
]) // [tl! focus:end]
```

Once the editor bundle is on the page, `window.WireTiptapExtensions.register(name,
factory, options)` does the same as the array entry; the array form is the one
that is safe in every order.

The field declares the names, and may deliver the script itself. A script passed
to `extensions()` is an ES module, added to the page through Livewire's
`@assets` with the editor, so it also arrives when the field renders in a modal
or after `wire:navigate`. A script already in the layout (your `app.js`) needs no
`scripts:` at all:

```php
TiptapEditor::make('body')
    ->outputJson()
    ->extensions(['nexusLink', 'mediaReference'], scripts: Vite::asset('resources/js/nexus-tiptap.js')) // [tl! focus]
    ->extensionButton('nexusLink', __('Link a document'), icon: 'heroicon-o-link')                      // [tl! focus]
```

`extensionButton()` adds a toolbar button that runs the extension's `command`
and reads its active state from `isActive` (by default `editor.isActive(name)`).
It is appended to the toolbar; `toolbarButtons()` can place it like any other
key. A name must be an identifier and may not reuse a built-in button's key.

**When an extension does not load.** A declared name that never registers — the
script failed, the factory threw, or the wait (`extensionTimeout()`, five
seconds by default) ran out — does not open an editor that would silently drop
the node. The editor **locks**: it is read-only, it shows a notice
(`data-testid="form-editor-{statePath}-locked"`) naming what is missing, and it
never writes the field's state, so a save stores the value exactly as it was
loaded. The same lock applies under `outputJson()` when the stored document uses
a node or mark type the editor's schema does not have — one the server allows
but the field never declared. HTML content cannot be checked that way, so an
HTML-mode field that holds custom nodes should declare them.

| Method | Type | Description |
|--------|------|-------------|
| `extensions(array $names, string\|array $scripts = [])` | `static` | Names the editor waits for and loads, and module scripts delivered with it |
| `extensionButton(string $name, string $title, ?string $icon = null, ?string $label = null)` | `static` | A toolbar button running the extension's registered `command` |
| `extensionTimeout(int $milliseconds)` | `static` | How long the editor waits before it locks (default `5000`) |
| `window.WireTiptapExtensions.register(name, factory, { command, isActive })` | JS | Register an extension once the editor bundle is loaded |
| `(window.WireTiptapExtensions ??= []).push([name, factory, options])` | JS | The same, safe before or after the editor bundle |

## Character Limit

```php
TiptapEditor::make('summary')
    ->maxLength(2000)    // shows a live counter, enforced by CharacterCount extension
```

The server enforces the same limit (and a `minLength()` floor). It counts the
text of the content — the HTML's text, or the `text` of every node with
`outputJson()` — as the counter does, never the length of the stored markup. See
[Field Limits Are Rules](../validation.md#field-limits-are-rules).

## Height

```php
TiptapEditor::make('content')
    ->minHeight(400)     // minimum height in pixels (default 240)
```

## Read-Only / Disabled

```php
TiptapEditor::make('content')
    ->readOnly()
    ->disabled(fn () => ! $this->canEdit)
```

## Localization

The editor carries no English of its own. Toolbar tooltips, the heading titles
and the browser prompts opened by the link and image buttons all resolve from
`wire-forms::fields.editor.*`, so the field follows `app()->getLocale()`. English
(`en`) and Czech (`cs`) ship with the package — a Czech app shows *Tučné*,
*Odrážkový seznam*, *Nadpis 2*, and prompts *URL odkazu*.

The prompt titles are resolved in PHP and handed to the editor's Alpine config,
which is why a locale change reaches strings that live inside the JS bundle.

[RichEditor](rich-editor.md#localization) and
[MarkdownEditor](markdown-editor.md#localization) title their toolbars from the
very same keys, so the three editors read alike in every locale.

Reword a string, or add a locale, by publishing the translations and editing
`lang/vendor/wire-forms/{locale}/fields.php`:

```bash
php artisan vendor:publish --tag=wire-forms::translations
```

The button glyphs stay `H1` / `H2` / `H3` in every locale — those are symbols,
not words; the tooltip is what gets translated.

## Available Toolbar Buttons

| Key | Description |
|-----|-------------|
| `bold` | Bold |
| `italic` | Italic |
| `underline` | Underline |
| `strike` | Strikethrough |
| `code` | Inline code |
| `highlight` | Highlight (requires `withHighlight()`) |
| `h1` | Heading 1 |
| `h2` | Heading 2 |
| `h3` | Heading 3 |
| `bulletList` | Unordered list |
| `orderedList` | Ordered list |
| `blockquote` | Blockquote |
| `codeBlock` | Code block |
| `link` | Hyperlink (opens URL prompt) |
| `image` | Image (requires `withImages()`) |
| `table` | Insert table (requires `withTables()`) |
| `alignLeft` | Left align (requires `withTextAlign()`) |
| `alignCenter` | Centre align (requires `withTextAlign()`) |
| `alignRight` | Right align (requires `withTextAlign()`) |
| `undo` | Undo |
| `redo` | Redo |
| `\|` | Visual separator |

## Comparison with RichEditor

| Feature | RichEditor | TiptapEditor |
|---------|-----------|--------------|
| Engine | `document.execCommand` (deprecated) | ProseMirror (stable) |
| Cross-browser | Inconsistent | Consistent |
| Extensions | None | Tables, images, align, highlight, … |
| Output | HTML | HTML or JSON |
| npm dependency | No | Yes |
| Setup effort | Zero | `npm install` + one import |

## Methods

| Method | Type | Description |
|--------|------|-------------|
| `toolbarButtons(array)` | array | Override the toolbar button list |
| `disableToolbarButtons(array)` | array | Remove specific buttons |
| `disableAllToolbarButtons()` | — | Hide the toolbar entirely |
| `default(string\|Closure)` | string | Pre-formatted document the editor opens on when empty |
| `defaultOnNull()` | — | Let `default()` also fill an existing `null` on fill |
| `outputHtml()` | — | Store content as HTML (default) |
| `outputJson()` | — | Store content as TipTap JSON string |
| `withImages(bool)` | bool | Enable image extension + button |
| `withTables(bool)` | bool | Enable table extension + button |
| `withTextAlign(bool)` | bool | Enable text-align extension + buttons |
| `withHighlight(bool)` | bool | Enable highlight extension + button |
| `mentions(Mention\|array ...)` | Mention | Mention triggers offered by the editor |
| `sanitizeUsing(HtmlPolicy\|Closure\|null)` | HtmlPolicy | Replace or adjust what survives [sanitisation](#sanitisation) |
| `schemaUsing(Closure\|null)` | `fn (TiptapSchema $schema) => TiptapSchema` | Allow or take away [custom nodes and marks](#custom-nodes-and-marks) for this field |
| `extensions(array, string\|array)` | string | Load the application's [own extensions in the browser](#in-the-browser), and the scripts that register them |
| `extensionButton(string, string, ?string, ?string)` | string | A toolbar button running a registered extension's command |
| `extensionTimeout(int)` | ms | How long the editor waits for its extensions before it locks (default `5000`) |
| `dangerouslySkipSanitization(bool)` | bool | Store and load the HTML as written — trusted authors only |
| `minHeight(int)` | int | Minimum editor height in pixels (default `240`) |
| `maxLength(int\|Closure\|null)` | int | Character limit with live counter, enforced on the server |
| `minLength(int\|Closure\|null)` | int | Fewest characters of text, enforced on the server |
| `disabled(bool\|Closure)` | bool | Disable the editor |
| `readOnly(bool\|Closure)` | bool | Read-only mode |
| `required()` | — | Mark as required |
| `placeholder(string\|Closure)` | string | Placeholder shown when empty |
| `live()` | — | Trigger Livewire update on each change |
| `debounce(int)` | ms | Debounce delay for `live()` |

### `Mention`

| Method | Type | Description |
|--------|------|-------------|
| `Mention::make(string)` | string | The trigger character — `@`, `#` |
| `sources(array)` | array\<Source\> | The models this trigger offers |
| `source(Source)` | Source | A trigger with exactly one model behind it |
| `allowSpaces(bool)` | bool | Keep matching after a space (default `false`) |
| `limit(int)` | int | Cap the whole list, however many sources feed it (default `15`) |

### `Mention\Source`

| Method | Type | Description |
|--------|------|-------------|
| `Source::make(string)` | class-string\<Model\> | The model this source offers |
| `titleAttribute(string)` | string | The column shown in the suggestion list |
| `searchAttribute(string)` | string | The column matched, when not the one displayed |
| `label(string)` | string | The group heading rows sit under |
| `limit(int)` | int | Rows this source contributes (default `5`) |
| `modifyOptionsQueryUsing(Closure)` | Closure | Scope the suggestion query |

See [Common Field API](index.md#common-field-api) for label, hint, tooltip, and other shared methods.
