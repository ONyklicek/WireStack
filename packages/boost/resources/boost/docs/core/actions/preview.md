---
order: 55
summary: "A record shown the way your own frontend draws it, in a sandboxed frame — in a slide-over from any action, as a tag in any view, or under a record page's form — with a width switcher and a reload after every save."
---

# PreviewAction

`PreviewAction` opens a slide-over with the record as your application's own
frontend draws it: the article page, the product detail, the e-mail — in a frame,
with a desktop / tablet / mobile switcher above it. The frame is
`<x-wire::record-preview>`, which you can also put in any Blade view yourself,
and a panel's edit and view pages can draw it under their content.

```php
use NyonCode\WireCore\Actions\PreviewAction;
```

## How It Works

**The URL is yours.** Nothing here builds a preview URL, signs one or knows what
route it lands on. `previewUrl()` takes a string or a closure that is handed the
record, and whatever it returns is the `src` of the frame, byte for byte — an
application with its own signed preview tokens passes the URL it already makes.
A closure is asked only about a record: on a surface without one (a list page's
header) only a string URL resolves. **An action whose URL resolves to `null` is
not drawn** — a preview of nothing is not a button worth offering.

**One renderer.** The slide-over's body, the tag and a page's preview section are
the same `Foundation\View\RecordPreview` and its one view, so the frame, its
attributes and the switcher are decided in one place. The action carries the
frame's settings to it and owns no markup; its modal is read-only — a close
button, no submit — and it is headed by the action's label.

**The frame.** The `<iframe>` is drawn with:

| Attribute | Default | Why |
| --- | --- | --- |
| `src` | the URL you returned | — |
| `sandbox` | `allow-scripts allow-popups allow-popups-to-escape-sandbox` | see [the sandbox](#the-sandbox) |
| `referrerpolicy` | `no-referrer` | the frontend needs nothing from the panel's URL |
| `loading` | `lazy` | a section below a long form costs nothing until it is scrolled to |
| `title` | *Record preview* | the frame's accessible name |

**The switcher runs in the browser.** Choosing a device is Alpine state
(`wireRecordPreview`, in the core bundle every page already loads) — no round
trip. Desktop is the box's full width, tablet 768 px and mobile 375 px, each
capped at the box so a narrow slide-over never scrolls sideways.

**Refresh after save.** The frame reloads when one of the host component's
methods named in `refreshOn()` succeeds — `save` by default, the method every
panel form page saves through. It listens through Livewire's own action
interceptor, the hook the unsaved-changes warning moves its baseline on, so
there is no event of its own to dispatch: a save that fails validation reloads
nothing, and a save that succeeds reloads the frame after the page has been
updated. Outside a Livewire component the frame simply never reloads by itself;
the toolbar's reload button still works.

**The trap it avoids.** A form page re-renders on every live keystroke. Were the
frame's `src` morphed like the rest of the page, an application that signs its
URL with an expiry would hand back a new URL each time and the preview would
reload while you type. So the frame is `wire:ignore`, and the current URL rides
on the wrapper's `data-preview-src`, which morphs freely and is what a reload
reads — after a save the frame loads the URL the server built last.

## Basic Usage

```php
use Illuminate\Support\Facades\URL;
use NyonCode\WireCore\Actions\PreviewAction;

PreviewAction::make()
    ->previewUrl(fn (Post $record) => URL::temporarySignedRoute('posts.preview', now()->addHour(), $record))
```

As a row action it previews the row's record; as a [header action](../../panels/pages.md#header-actions)
on an edit or view page it previews the page's record.

## The URL

A closure gets the record and returns a URL or `null`; a string is the same URL
everywhere:

```php
PreviewAction::make()->previewUrl(fn (Post $record) => $record->isPublished() ? route('posts.show', $record) : null)

PreviewAction::make('previewHome')->previewUrl(route('home'))   // a list page's header: no record needed
```

The first is drawn only on published posts, because the closure returns `null`
for the rest. Nothing is appended to the URL — no cache-buster, no query
parameter — so a signature over the whole URL stays valid.

## Devices

`devices()` picks the switcher's buttons and their order; `defaultDevice()` the
one the frame opens at. One device draws no switcher at all:

```php
use NyonCode\WireCore\Foundation\Enums\PreviewDevice;

PreviewAction::make()
    ->previewUrl(fn (Email $record) => route('emails.render', $record))
    ->devices([PreviewDevice::Desktop, 'mobile'])   // names or cases
    ->defaultDevice('mobile')
    ->frameHeight('60rem')
```

An unknown name throws `RecordPreviewException` rather than drawing a switcher
one button short.

## The Sandbox

The page in the frame is your frontend, which usually needs its scripts, so the
default allows them — and leaves out `allow-same-origin`. **Together the two
would undo the sandbox**: a same-origin page allowed to run scripts can remove
its own `sandbox` attribute and reach into the panel around it. Without it the
frame runs in an opaque origin, so no script of the framed page can touch the
host, and the host does not reach into the frame either — it never injects or
runs anything there.

The price is that the framed page has no cookies, no session and no
`localStorage` — which is exactly why a preview URL carries its own token rather
than relying on the admin's session. Change it when you know what the page
needs:

```php
->sandbox('allow-scripts allow-forms')   // the tokens as written
->sandbox('')                            // fully locked: no scripts at all
->sandbox(null)                          // no attribute: the frame is fully trusted
```

A frontend that will not run without its session or storage is the case for
`allow-same-origin` — only on a URL you trust, and better on a different origin
than the panel's, where it cannot reach the panel even with it.

## Refreshing After A Save

`refreshOn()` names the host's methods whose success reloads the frame. The
default, `save`, is what an edit page submits to, so a preview section under the
form shows the saved record as soon as the toast does:

```php
->refreshOn(['save', 'publish'])   // also after a publish action of the page's own
->refreshOn(null)                  // only on the reload button
```

The slide-over is rendered by the page's own component, so the same holds in it;
its listener is removed when it closes.

## On Its Own: `<x-wire::record-preview>`

The frame is a Blade component, for any view of your own, inside Livewire or not:

```blade
<x-wire::record-preview
    :url="URL::signedRoute('posts.preview', $post)"
    :devices="['desktop', 'mobile']"
    height="40rem"
    :refresh-on="['save']"
    class="mt-6"
/>
```

It is also `Htmlable`, so PHP renders it without the tag:
`{{ new RecordPreview(url: $url) }}`. A `null` or empty URL draws nothing.

## On A Record Page

A panel's `EditPage` and `ViewPage` draw the preview under the form or the
infolist once the page names a URL — the same frame, reloading after the edit
page's save:

```php
use Illuminate\Support\Facades\URL;
use NyonCode\WirePanels\Resources\Pages\EditPage;

final class EditPost extends EditPage
{
    protected static ?string $resource = PostResource::class;

    protected function previewUrl(mixed $record): ?string   // [tl! focus:start]
    {
        return URL::signedRoute('posts.preview', $record);
    }                                                        // [tl! focus:end]
}
```

Override `recordPreview(mixed $record): ?RecordPreview` instead to configure the
frame itself. See [Pages → Previewing The Record](../../panels/pages.md#previewing-the-record).

## Extended Example

An article edit page with the preview under its form and in a slide-over from
the header, both on the application's own signed route:

```php
use Illuminate\Support\Facades\URL;
use NyonCode\WireCore\Actions\PreviewAction;
use NyonCode\WireCore\Foundation\Enums\PreviewDevice;
use NyonCode\WireCore\Foundation\View\RecordPreview;
use NyonCode\WirePanels\Resources\Pages\EditPage;

final class EditArticle extends EditPage
{
    protected static ?string $resource = ArticleResource::class;

    protected function headerActions(): array
    {
        return [
            PreviewAction::make()                                                  // [tl! focus:start]
                ->previewUrl(fn (Article $record) => $this->articlePreviewUrl($record))
                ->devices([PreviewDevice::Desktop, PreviewDevice::Mobile])
                ->frameTitle(fn (Article $record) => "Preview of {$record->title}"),  // [tl! focus:end]
            $this->deleteHeaderAction(),
        ];
    }

    protected function recordPreview(mixed $record): ?RecordPreview
    {
        return new RecordPreview(                                                  // [tl! focus:start]
            url: $this->articlePreviewUrl($record),
            devices: ['mobile', 'tablet'],
            height: '50rem',
        );                                                                         // [tl! focus:end]
    }

    private function articlePreviewUrl(Article $article): string
    {
        // The application's own preview route, signed for an hour.
        return URL::temporarySignedRoute('articles.preview', now()->addHour(), ['article' => $article]);
    }
}
```

## PreviewAction API

```php
PreviewAction::make(string $name = 'preview')
->previewUrl(string|Closure|null $url)              // fn ($record): ?string — the application's URL [tl! focus]
->devices(array $devices)                           // ['desktop'|'tablet'|'mobile'|PreviewDevice, …] — default all three
->defaultDevice(string|PreviewDevice|null $device)  // default: the first of devices()
->sandbox(?string $tokens)                          // default 'allow-scripts allow-popups allow-popups-to-escape-sandbox'; null = no attribute
->referrerPolicy(string $policy)                    // default 'no-referrer'
->frameTitle(string|Closure|null $title)            // fn ($record): string — default 'Record preview'
->frameHeight(string $height)                       // CSS length — default '75vh'
->refreshOn(string|array|null $methods)             // the host's methods whose success reloads — default 'save'
->newTabLink(bool $condition = true)                // the toolbar's "open in a new tab" link — default on
->getPreviewUrl(mixed $record = null): ?string
->getRecordPreview(mixed $record = null): ?RecordPreview
```

Defaults set by the constructor, each changeable with the shared action API:
label *Preview*, icon `computer-desktop`, colour `gray`, a slide-over `4xl` wide
with a sticky header and a *Close* button.

`<x-wire::record-preview>` / `new RecordPreview(...)` takes the same settings as
named arguments:

| Prop | Type | Default |
| --- | --- | --- |
| `url` | `?string` | `null` — draws nothing |
| `devices` | `array<string\|PreviewDevice>` | `['desktop', 'tablet', 'mobile']` |
| `device` | `string\|PreviewDevice\|null` | the first of `devices` |
| `sandbox` | `?string` | `RecordPreview::DEFAULT_SANDBOX` |
| `referrer-policy` | `string` | `'no-referrer'` |
| `title` | `?string` | *Record preview* |
| `height` | `string` | `'75vh'` |
| `refresh-on` | `string\|array\|null` | `'save'` |
| `new-tab-link` | `bool` | `true` |

The hook names, for styling without publishing the view: `record-preview`,
`record-preview-toolbar`, `record-preview-device`, `record-preview-reload`,
`record-preview-open`, `record-preview-frame`, and `panels-record-preview` for a
page's section.

## Related

- [Action Modals](modals.md) — the slide-over, and `modalContent()` it is built on
- [Pages](../../panels/pages.md#previewing-the-record) — the preview under a record page's form
- [Save Lifecycle](../../forms/save-lifecycle.md) — the save a preview reloads after
- [Blade Components](../foundation/blade-components.md) — the other `<x-wire::*>` tags
