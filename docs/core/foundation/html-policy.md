---
order: 60
summary: "What rich content may keep — elements, attributes, styles, classes and URL schemes — and how every editor and display surface sanitises against it on the server."
---

# HtmlPolicy

The allow-list rich content is sanitised against. Every editor that stores HTML
and every surface that prints it asks the same sanitiser with an `HtmlPolicy`, so
"what may a stored document contain" has one answer in the whole stack. Reach for
it when the default is too generous for a field (no images in a comment) or too
strict for one (an embedded video on a marketing page).

```php
use NyonCode\WireCore\Foundation\Html\HtmlPolicy;
```

## How It Works

**Where it runs.** Always on the server, twice:

1. **On the way in.** [TiptapEditor](../../forms/fields/tiptap-editor.md#sanitisation)
   and [RichEditor](../../forms/fields/rich-editor.md#sanitisation) sanitise when a
   record is loaded into the form and again when the form is saved — in a
   repeater row and a builder block too. The editor in the browser is not a
   boundary: a Livewire property takes whatever string anybody posts to it.
2. **On the way out.** `<x-wire::rich-content>`,
   [`HtmlEntry`](../infolists/entries.md#htmlentry) and
   [`TextColumn::richContent()`](../../table/columns/text.md#rich-content-with-mentions)
   sanitise before they print, because a column may hold content written before
   the editors sanitised, or written by something that is not an editor.

The work is done by the `SanitizesHtml` contract
(`NyonCode\WireCore\Foundation\Contracts\SanitizesHtml`), bound by default to
`SymfonyHtmlSanitizer` on top of `symfony/html-sanitizer`. One configured
sanitiser is built per distinct policy and reused for the request, so a table of
rich cells pays for the configuration once.

**What the policy does not name**, in two tiers:

- an ordinary text-bearing element — `div`, `h4`, `font`, a table cell when tables
  are off — is **unwrapped**: the tag goes, the words stay;
- anything else — `script`, `style`, `iframe`, `object`, `svg`, form controls, an
  unknown tag — is **dropped with its content**, which is code or a second
  document and never text an author meant to keep.

**Attributes** are dropped unless the policy names them for that element. Then:

- `href` keeps only the **link schemes** (default `http`, `https`, `mailto`,
  `tel`), `src` only the **media schemes** (default `http`, `https`); a URL with
  no scheme (`/articles/12`, `#top`) is kept while relative URLs are allowed. The
  scheme is read the way a browser reads it — `java&#x09;script:` is
  `javascript:` to the check too;
- `style` keeps only the declarations whose property the policy allows and whose
  value matches its pattern — `text-align: center; position: fixed` keeps the
  alignment;
- `class` keeps only the tokens the policy allows. In a Tailwind application a
  class is not inert: `fixed inset-0 z-50` lays an invisible sheet over the admin;
- an attribute allowed with an [`AttributeRule`](#attribute-rules) keeps only a
  value the rule accepts — a pattern, a list, a URL scheme check, your own
  Closure. Allowing is additive: when two declarations name the same attribute
  on the same element, a value either accepts is kept, and an attribute allowed
  without a rule takes any value;
- every link gets `rel="noopener noreferrer nofollow"` — the `rel` TipTap writes
  — so `target="_blank"` never hands the opened page a `window.opener`.

**Defaults.** `HtmlPolicy::richContent()` is everything a WireStack editor can
write: TiptapEditor with every extension on, RichEditor's vocabulary, and `h4`–`h6`
from older content.

| Element | Attributes it keeps |
|---------|---------------------|
| `p`, `h1`–`h6` | `style` (`text-align` only) |
| `strong`, `b`, `em`, `i`, `u`, `s`, `strike`, `del`, `br`, `hr`, `pre`, `blockquote`, `ul`, `li` | — |
| `ol` | `start`, `type` |
| `code` | `class` (`language-*`) |
| `mark` | `data-color` |
| `a` | `href`, `target`, `rel`, `class`, `title` |
| `img` | `src`, `alt`, `title`, `width`, `height`, `data-media-id` |
| `table`, `col` | `style` (`width`, `min-width`) |
| `colgroup`, `thead`, `tbody`, `tr` | — |
| `th`, `td` | `colspan`, `rowspan`, `colwidth`, `style` |
| `span` | `class`, `data-type`, `data-id`, `data-mention-type`, `data-mention-trigger` (a mention) |

Allowed classes: `text-primary-600`, `underline`, `cursor-pointer` (the link
styling TiptapEditor writes), `wire-mention`, and `language-*`.

An editor narrows this to what its own extensions produce — a TiptapEditor
without `withImages()` drops `img`. A display surface keeps the whole default,
because it cannot know which editor wrote the column — plus whatever the
application registered in [`RichContentExtensions`](#application-extensions),
which every editor honours too.

**The traps.**

- *Every method returns a copy.* A policy is an immutable value; a closure that
  calls `withoutElements()` and then returns the original has changed nothing.
- *Entities in stored text change.* The sanitiser re-serialises the document, so a
  `"` in text is stored as `&#34;` and a void tag as `<img />`. The page renders
  the same; a byte comparison against what was posted does not.
- *Calling `MentionRenderer` yourself does not sanitise.* It only resolves
  mentions. Print through `<x-wire::rich-content>` or `RichContentRenderer`.

## Basic Usage

A field that should not store images, whatever it is sent:

```php
use NyonCode\WireCore\Foundation\Html\HtmlPolicy;
use NyonCode\WireForms\Components\TiptapEditor;

TiptapEditor::make('comment')
    ->sanitizeUsing(fn (HtmlPolicy $policy) => $policy->withoutElements('img'))
```

The closure receives the field's default policy and returns the one to use.
Passing an `HtmlPolicy` instead of a closure replaces the default outright.

## Narrowing and Widening

`withoutElements()` and `withoutAttributes()` take away; `allowElement()` adds an
element, or attributes to one already allowed:

```php
HtmlPolicy::richContent()
    ->withoutElements('table', 'thead', 'tbody', 'tr', 'th', 'td')
    ->withoutAttributes('a', 'target')
    ->allowElement('iframe', ['src', 'width', 'height', 'allowfullscreen'])
    ->allowElement('p', ['data-callout'])
```

An element the sanitiser would otherwise drop whole (`iframe` here) is kept once
a policy allows it — its `src` still has to pass the media schemes.

## Attribute Rules

An attribute listed by name takes any value. Mapped to a rule, it takes only
values the rule accepts; a value that fails is dropped and the element stays:

```php
use NyonCode\WireCore\Foundation\Html\AttributeRule;

HtmlPolicy::richContent()
    ->allowElement('a', [
        'data-type' => ['nexus-link'],                         // one of these [tl! focus:start]
        'data-document-id' => '/^[0-9a-hjkmnp-tv-z]{26}$/i',              // a regex
        'data-preview' => AttributeRule::url(),                // the link schemes [tl! focus:end]
    ])
    ->allowElements([
        'figure' => ['data-media-id' => AttributeRule::integer(1)],
        'figcaption' => [],
    ])
```

A regex string, a list and a Closure are short forms of
`AttributeRule::pattern()`, `oneOf()` and `using()`. A rule that cannot work — a
regex that does not compile, an empty list — throws `HtmlPolicyException` where
it is declared, not at the first save. `url()` and `mediaUrl()` run the same
scheme check as `href` and `src`, so a `data-*` attribute holding a URL cannot
carry `javascript:` past it.

A rule never narrows an attribute that is already open: the mention's `span`
takes any `data-type`, and a custom node rendered as `<span data-type="…">` does
not take `mention` away from it. `withoutAttributes()` and `withoutElements()`
take an attribute's rules away with it.

| Rule | Keeps |
|------|-------|
| `AttributeRule::pattern(string $regex)` | a value matching the regex, as it was |
| `AttributeRule::oneOf(array $values)` | one of the values — `"2"` matches `2`, the listed value is kept |
| `AttributeRule::url()` | a URL with a link scheme, or relative |
| `AttributeRule::mediaUrl()` | a URL with a media scheme, or relative |
| `AttributeRule::using(Closure $check)` | a value `fn (mixed $value): bool` accepts |
| `AttributeRule::string()` | any string or number, as a string |
| `AttributeRule::integer(?int $min = null, ?int $max = null)` | a whole number within the bounds |
| `AttributeRule::integerList()` | a list of integers or nulls |
| `AttributeRule::classes()` | the class tokens the policy allows |
| `AttributeRule::fixed(string $value)` | always this value |
| `->required(bool $condition = true)` | on a TipTap node or mark: missing or failing drops the node |

A `using()` rule is keyed by the Closure's identity, so a policy built with a new
Closure on every request is configured anew each time. The sanitiser keeps at
most 32 configured policies and drops the oldest, so a long-lived worker does not
grow; prefer `pattern()` or `oneOf()` where they can say the same thing.

## Application Extensions

An application with its own TipTap extension registers what it writes once, and
every editor and every display surface keeps it — a node saved through a form is
never stripped by `<x-wire::rich-content>`, `HtmlEntry` or
`TextColumn::richContent()`:

```php
use NyonCode\WireCore\Foundation\Html\RichContentExtensions;

// AppServiceProvider::boot()
app(RichContentExtensions::class)->allowNode(
    'nexusLink',
    attributes: ['documentId' => AttributeRule::pattern('/^[0-9a-hjkmnp-tv-z]{26}$/i')->required()],
    renderedAs: ['a' => ['data-type' => ['nexus-link'], 'data-document-id' => '/^[0-9a-hjkmnp-tv-z]{26}$/i']],
);
```

`renderedAs` is the HTML the node renders to, `tag => attributes` as
`allowElement()` takes it; it widens every display surface's default policy and
every editor's. `attributes` is the TipTap JSON side — see
[TiptapEditor → Custom Nodes and Marks](../../forms/fields/tiptap-editor.md#custom-nodes-and-marks).
A policy passed explicitly (`sanitizeUsing(HtmlPolicy)`, `:policy`) replaces the
default and with it the registered extensions; a Closure receives the default
with them included. The registry is a singleton filled in `boot()` — safe under
Octane, as long as nothing writes to it per request.

```php
->allowNode(string $type, array $attributes = [], bool $content = true, array $renderedAs = [])
->allowMark(string $type, array $attributes = [], array $renderedAs = [])
->htmlPolicy(?HtmlPolicy $base = null): HtmlPolicy   // default: richContent() + every renderedAs
->nodes(): array
->marks(): array
```

## URL Schemes

```php
HtmlPolicy::richContent()
    ->linkSchemes(['https', 'mailto'])     // no plain http, no tel:
    ->mediaSchemes(['https'])
    ->allowRelativeUrls(false)             // only absolute URLs
```

The same rules check a TipTap JSON document's link and image attributes, so both
output formats refuse the same URLs.

## Styles and Classes

```php
HtmlPolicy::richContent()
    ->allowStyles(['color' => '/^#[0-9a-f]{6}$/i'])   // property => pattern for its value
    ->withoutStyles('width', 'min-width')
    ->allowClasses('prose-lead', 'callout-*')          // exact, or a prefix ending in *
```

## Sanitisation Switches

Every surface that stores or prints rich content has the same two switches,
from the shared `InteractsWithHtmlSanitization` concern:

| Method | Accepts | What it does |
|--------|---------|--------------|
| `sanitizeUsing()` | `HtmlPolicy\|Closure\|null` | Replace the default policy, or adjust it: `fn (HtmlPolicy $default): HtmlPolicy`. `null` restores the default |
| `dangerouslySkipSanitization()` | `bool` — default `true` | Keep the HTML exactly as written. Trusted authors only |
| `isHtmlSanitized()` | — | Whether sanitisation is on |
| `getHtmlPolicy()` | — | The policy in force |

They exist on `TiptapEditor`, `RichEditor`, `HtmlEntry` and `TextColumn` (where
they apply to `richContent()`). The Blade component takes the same two as
attributes:

```blade
<x-wire::rich-content :html="$post->body" :policy="$policy" />

{{-- Content only trusted authors write --}}
<x-wire::rich-content :html="$page->body" dangerously-skip-sanitization />
```

`dangerouslySkipSanitization()` is named so that it is found in review. Reach for
it only for a column nobody but trusted authors can write — never for anything a
user, a form or an import fills.

## Replacing the Sanitiser

Bind your own implementation of the contract and every editor and surface uses
it:

```php
use NyonCode\WireCore\Foundation\Contracts\SanitizesHtml;

$this->app->singleton(SanitizesHtml::class, MyHtmlSanitizer::class);
```

An implementation must be idempotent — sanitising its own output changes nothing —
and must never return markup the policy does not allow.

## Extended Example

A marketing page that embeds videos, edited in an admin form and shown on the
public site with the same policy:

```php
namespace App\Support;

use NyonCode\WireCore\Foundation\Html\HtmlPolicy;

final class PagePolicy
{
    public static function make(): HtmlPolicy
    {
        return HtmlPolicy::richContent()                                // [tl! focus:start]
            ->allowElement('iframe', ['src', 'width', 'height', 'allowfullscreen'])
            ->mediaSchemes(['https'])
            ->withoutElements('mark');                                  // [tl! focus:end]
    }
}
```

```php
use App\Support\PagePolicy;
use NyonCode\WireCore\Infolists\Components\HtmlEntry;
use NyonCode\WireForms\Components\TiptapEditor;

// The form
TiptapEditor::make('body')
    ->withImages()
    ->sanitizeUsing(PagePolicy::make())    // [tl! focus]

// The admin's view page
HtmlEntry::make('body')
    ->sanitizeUsing(PagePolicy::make())    // [tl! focus]
```

```blade
{{-- The public site --}}
<x-wire::rich-content :html="$page->body" :policy="\App\Support\PagePolicy::make()" class="prose" />
```

## HtmlPolicy API

```php
HtmlPolicy::richContent(): HtmlPolicy        // everything a WireStack editor can write
->allowElement(string $tag, array $attributes = [])  // add an element, or attributes to one; 'name' or 'name' => rule [tl! focus:start]
->allowElements(array $elements)             // ['tag' => [attributes], …], each as allowElement() takes it
->withoutElements(string ...$tags)           // stop allowing these elements
->withoutAttributes(string $tag, string ...$attributes) // stop allowing attributes on one element
->allowStyles(array $properties)             // ['property' => '/regex for its value/']
->withoutStyles(string ...$properties)       // stop allowing these style properties
->allowClasses(string ...$classes)           // exact class names, or a prefix ending in *
->linkSchemes(array $schemes)                // default ['http', 'https', 'mailto', 'tel']
->mediaSchemes(array $schemes)               // default ['http', 'https']
->allowRelativeUrls(bool $condition = true)  // default true [tl! focus:end]
->allowsElement(string $tag): bool
->allowsStyle(string $property, string $value): bool
->allowsClass(string $class): bool
->filterClasses(string $value): ?string      // a class attribute with only the allowed tokens
->sanitizeLinkUrl(string $url): ?string      // null when the URL may not be stored
->sanitizeMediaUrl(string $url): ?string
->getAttributeRules(): array                 // tag => attribute => list<AttributeRule>
->sanitizeAttributeValue(string $tag, string $attribute, string $value): ?string
```

## Related

- [TiptapEditor → Sanitisation](../../forms/fields/tiptap-editor.md#sanitisation)
- [TiptapEditor → Custom Nodes and Marks](../../forms/fields/tiptap-editor.md#custom-nodes-and-marks)
- [RichEditor → Sanitisation](../../forms/fields/rich-editor.md#sanitisation)
- [HtmlEntry](../infolists/entries.md#htmlentry)
- [TextColumn → Rich content](../../table/columns/text.md#rich-content-with-mentions)
