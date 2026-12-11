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
because it cannot know which editor wrote the column.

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
->allowElement(string $tag, array $attributes = [])  // add an element, or attributes to an allowed one [tl! focus:start]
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
```

## Related

- [TiptapEditor → Sanitisation](../../forms/fields/tiptap-editor.md#sanitisation)
- [RichEditor → Sanitisation](../../forms/fields/rich-editor.md#sanitisation)
- [HtmlEntry](../infolists/entries.md#htmlentry)
- [TextColumn → Rich content](../../table/columns/text.md#rich-content-with-mentions)
