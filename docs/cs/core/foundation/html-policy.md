---
order: 60
summary: "Co si bohatý obsah smí ponechat — elementy, atributy, styly, třídy a schémata URL — a jak podle toho na serveru sanitizuje každý editor i každý zobrazovací povrch."
---

# HtmlPolicy

Allow-list, podle kterého se sanitizuje bohatý obsah. Každý editor, který ukládá
HTML, i každý povrch, který ho tiskne, se ptá stejného sanitizéru s jednou
`HtmlPolicy`, takže otázka „co smí uložený dokument obsahovat“ má v celém stacku
jednu odpověď. Sáhněte po ní, když je výchozí stav pro pole příliš štědrý
(žádné obrázky v komentáři), nebo příliš přísný (vložené video na marketingové
stránce).

```php
use NyonCode\WireCore\Foundation\Html\HtmlPolicy;
```

## Jak to funguje

**Kde to běží.** Vždy na serveru, dvakrát:

1. **Cestou dovnitř.** [TiptapEditor](../../forms/fields/tiptap-editor.md#sanitizace)
   a [RichEditor](../../forms/fields/rich-editor.md#sanitizace) sanitizují, když se
   záznam načte do formuláře, a znovu, když se formulář ukládá — i v řádku
   repeateru a v bloku builderu. Editor v prohlížeči žádnou hranicí není:
   Livewire property vezme jakýkoli řetězec, který jí kdokoli pošle.
2. **Cestou ven.** `<x-wire::rich-content>`,
   [`HtmlEntry`](../infolists/entries.md#htmlentry) a
   [`TextColumn::richContent()`](../../table/columns/text.md#bohaty-obsah-se-zminkami)
   sanitizují před vytištěním, protože sloupec může obsahovat obsah zapsaný dřív,
   než editory začaly sanitizovat, nebo zapsaný něčím, co editor není.

Práci dělá kontrakt `SanitizesHtml`
(`NyonCode\WireCore\Foundation\Contracts\SanitizesHtml`), ve výchozím stavu
navázaný na `SymfonyHtmlSanitizer` nad `symfony/html-sanitizer`. Pro každou
odlišnou politiku se postaví jeden nakonfigurovaný sanitizér a během requestu se
používá znovu, takže tabulka bohatých buněk zaplatí konfiguraci jednou.

**Co politika nejmenuje**, ve dvou stupních:

- běžný element nesoucí text — `div`, `h4`, `font`, buňka tabulky při vypnutých
  tabulkách — se **rozbalí**: tag zmizí, slova zůstanou;
- cokoli jiného — `script`, `style`, `iframe`, `object`, `svg`, prvky formuláře,
  neznámý tag — **zmizí i s obsahem**, což je kód nebo druhý dokument, nikdy text,
  který chtěl autor zachovat.

**Atributy** zmizí, pokud je politika pro daný element nejmenuje. Dále:

- `href` si nechá jen **schémata odkazů** (výchozí `http`, `https`, `mailto`,
  `tel`), `src` jen **schémata médií** (výchozí `http`, `https`); URL bez schématu
  (`/articles/12`, `#top`) zůstane, dokud jsou relativní URL povolená. Schéma se
  čte tak, jak ho čte prohlížeč — `java&#x09;script:` je i pro kontrolu
  `javascript:`;
- `style` si nechá jen deklarace, jejichž vlastnost politika povoluje a jejichž
  hodnota odpovídá jejímu vzoru — z `text-align: center; position: fixed` zůstane
  zarovnání;
- `class` si nechá jen povolené tokeny. V aplikaci s Tailwindem třída není
  neškodná: `fixed inset-0 z-50` položí přes administraci neviditelnou vrstvu;
- každý odkaz dostane `rel="noopener noreferrer nofollow"` — `rel`, který píše
  TipTap — takže `target="_blank"` nikdy nepředá otevřené stránce `window.opener`.

**Výchozí stav.** `HtmlPolicy::richContent()` je vše, co umí napsat editor
WireStacku: TiptapEditor se všemi rozšířeními, slovník RichEditoru a `h4`–`h6`
ze staršího obsahu.

| Element | Atributy, které si nechá |
|---------|--------------------------|
| `p`, `h1`–`h6` | `style` (jen `text-align`) |
| `strong`, `b`, `em`, `i`, `u`, `s`, `strike`, `del`, `br`, `hr`, `pre`, `blockquote`, `ul`, `li` | — |
| `ol` | `start`, `type` |
| `code` | `class` (`language-*`) |
| `mark` | `data-color` |
| `a` | `href`, `target`, `rel`, `class`, `title` |
| `img` | `src`, `alt`, `title`, `width`, `height`, `data-media-id` |
| `table`, `col` | `style` (`width`, `min-width`) |
| `colgroup`, `thead`, `tbody`, `tr` | — |
| `th`, `td` | `colspan`, `rowspan`, `colwidth`, `style` |
| `span` | `class`, `data-type`, `data-id`, `data-mention-type`, `data-mention-trigger` (zmínka) |

Povolené třídy: `text-primary-600`, `underline`, `cursor-pointer` (styl odkazu,
který píše TiptapEditor), `wire-mention` a `language-*`.

Editor to zúží na to, co produkují jeho vlastní rozšíření — TiptapEditor bez
`withImages()` zahodí `img`. Zobrazovací povrch si nechá celý výchozí stav,
protože neví, který editor sloupec napsal.

**Pasti.**

- *Každá metoda vrací kopii.* Politika je neměnná hodnota; closure, která zavolá
  `withoutElements()` a vrátí původní objekt, nezměnila nic.
- *Entity v uloženém textu se změní.* Sanitizér dokument znovu serializuje, takže
  `"` v textu se uloží jako `&#34;` a prázdný tag jako `<img />`. Stránka se
  vykreslí stejně; porovnání bajtů s tím, co přišlo, ne.
- *Vlastní volání `MentionRenderer` nesanitizuje.* Jen dohledá zmínky. Tiskněte
  přes `<x-wire::rich-content>` nebo `RichContentRenderer`.

## Základní použití

Pole, které nemá ukládat obrázky, ať dostane cokoli:

```php
use NyonCode\WireCore\Foundation\Html\HtmlPolicy;
use NyonCode\WireForms\Components\TiptapEditor;

TiptapEditor::make('comment')
    ->sanitizeUsing(fn (HtmlPolicy $policy) => $policy->withoutElements('img'))
```

Closure dostane výchozí politiku pole a vrátí tu, která se má použít. Předání
`HtmlPolicy` místo closure výchozí stav rovnou nahradí.

## Zúžení a rozšíření

`withoutElements()` a `withoutAttributes()` ubírají; `allowElement()` přidá element,
nebo atributy k již povolenému:

```php
HtmlPolicy::richContent()
    ->withoutElements('table', 'thead', 'tbody', 'tr', 'th', 'td')
    ->withoutAttributes('a', 'target')
    ->allowElement('iframe', ['src', 'width', 'height', 'allowfullscreen'])
    ->allowElement('p', ['data-callout'])
```

Element, který by sanitizér jinak zahodil celý (tady `iframe`), zůstane, jakmile ho
politika povolí — jeho `src` ale pořád musí projít schématy médií.

## Schémata URL

```php
HtmlPolicy::richContent()
    ->linkSchemes(['https', 'mailto'])     // žádné holé http, žádné tel:
    ->mediaSchemes(['https'])
    ->allowRelativeUrls(false)             // jen absolutní URL
```

Stejná pravidla kontrolují atributy odkazů a obrázků v TipTap JSON dokumentu, takže
oba výstupní formáty odmítnou tytéž URL.

## Styly a třídy

```php
HtmlPolicy::richContent()
    ->allowStyles(['color' => '/^#[0-9a-f]{6}$/i'])   // vlastnost => vzor její hodnoty
    ->withoutStyles('width', 'min-width')
    ->allowClasses('prose-lead', 'callout-*')          // přesně, nebo prefix končící *
```

## Přepínače sanitizace

Každý povrch, který bohatý obsah ukládá nebo tiskne, má tytéž dva přepínače ze
sdíleného concernu `InteractsWithHtmlSanitization`:

| Metoda | Přijímá | Co dělá |
|--------|---------|---------|
| `sanitizeUsing()` | `HtmlPolicy\|Closure\|null` | Nahradí výchozí politiku, nebo ji upraví: `fn (HtmlPolicy $default): HtmlPolicy`. `null` vrátí výchozí |
| `dangerouslySkipSanitization()` | `bool` — výchozí `true` | Ponechá HTML přesně tak, jak je napsané. Jen důvěryhodní autoři |
| `isHtmlSanitized()` | — | Zda je sanitizace zapnutá |
| `getHtmlPolicy()` | — | Platná politika |

Mají je `TiptapEditor`, `RichEditor`, `HtmlEntry` a `TextColumn` (kde platí pro
`richContent()`). Blade komponenta bere tytéž dva jako atributy:

```blade
<x-wire::rich-content :html="$post->body" :policy="$policy" />

{{-- Obsah, který píšou jen důvěryhodní autoři --}}
<x-wire::rich-content :html="$page->body" dangerously-skip-sanitization />
```

`dangerouslySkipSanitization()` se jmenuje tak, aby se při review našel. Sáhněte
po něm jen u sloupce, do kterého nepíše nikdo jiný než důvěryhodní autoři — nikdy
u ničeho, co plní uživatel, formulář nebo import.

## Výměna sanitizéru

Navažte vlastní implementaci kontraktu a použije ji každý editor i povrch:

```php
use NyonCode\WireCore\Foundation\Contracts\SanitizesHtml;

$this->app->singleton(SanitizesHtml::class, MyHtmlSanitizer::class);
```

Implementace musí být idempotentní — sanitizace vlastního výstupu nic nezmění — a
nikdy nesmí vrátit markup, který politika nepovoluje.

## Rozšířený příklad

Marketingová stránka s vloženými videi, editovaná ve formuláři administrace a
zobrazená na veřejném webu se stejnou politikou:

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

// Formulář
TiptapEditor::make('body')
    ->withImages()
    ->sanitizeUsing(PagePolicy::make())    // [tl! focus]

// Stránka detailu v administraci
HtmlEntry::make('body')
    ->sanitizeUsing(PagePolicy::make())    // [tl! focus]
```

```blade
{{-- Veřejný web --}}
<x-wire::rich-content :html="$page->body" :policy="\App\Support\PagePolicy::make()" class="prose" />
```

## HtmlPolicy API

```php
HtmlPolicy::richContent(): HtmlPolicy        // vše, co umí napsat editor WireStacku
->allowElement(string $tag, array $attributes = [])  // přidá element, nebo atributy k povolenému [tl! focus:start]
->withoutElements(string ...$tags)           // tyto elementy už nepovolí
->withoutAttributes(string $tag, string ...$attributes) // atributy na jednom elementu už nepovolí
->allowStyles(array $properties)             // ['vlastnost' => '/regex pro její hodnotu/']
->withoutStyles(string ...$properties)       // tyto vlastnosti stylu už nepovolí
->allowClasses(string ...$classes)           // přesné názvy tříd, nebo prefix končící *
->linkSchemes(array $schemes)                // výchozí ['http', 'https', 'mailto', 'tel']
->mediaSchemes(array $schemes)               // výchozí ['http', 'https']
->allowRelativeUrls(bool $condition = true)  // výchozí true [tl! focus:end]
->allowsElement(string $tag): bool
->allowsStyle(string $property, string $value): bool
->allowsClass(string $class): bool
->filterClasses(string $value): ?string      // atribut class jen s povolenými tokeny
->sanitizeLinkUrl(string $url): ?string      // null, když se URL nesmí uložit
->sanitizeMediaUrl(string $url): ?string
```

## Související

- [TiptapEditor → Sanitizace](../../forms/fields/tiptap-editor.md#sanitizace)
- [RichEditor → Sanitizace](../../forms/fields/rich-editor.md#sanitizace)
- [HtmlEntry](../infolists/entries.md#htmlentry)
- [TextColumn → Bohatý obsah](../../table/columns/text.md#bohaty-obsah-se-zminkami)
