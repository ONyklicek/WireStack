---
summary: "Plnohodnotný editor nad TipTapem a ProseMirrorem: tabulky, obrázky, zmínky a zarovnání, uložené jako HTML nebo JSON."
---

# TiptapEditor

Plnohodnotný rich text editor postavený na [TipTap](https://tiptap.dev/) / ProseMirror. Konfigurovatelný toolbar, volitelná rozšíření (tabulky, obrázky, zarovnání textu, zvýraznění) a HTML nebo JSON výstup.

```php
use NyonCode\WireForms\Components\TiptapEditor;
```

## Nastavení

Žádné. JavaScript editoru se dodává **předbundlovaný uvnitř balíčku** a Blade
pohled pole ho automaticky injektuje. Žádný npm install, žádný build krok a žádný
`app.js` import — jen použijte pole a funguje hned.

Editor je **code-split**: základní bundle (jádro TipTapu + vždy zapnutá rozšíření)
se servíruje na `/wire-forms/tiptap/tiptap-editor.js`, a volitelná rozšíření
(`withTables()` / `withImages()` / `withHighlight()` / `withTextAlign()`) jsou v
samostatném addon bundlu, který se načte jen když je nějaké pole na stránce zapne.
Oba sdílejí jeden chunk s jádrem, takže stránka bez těchto rozšíření stáhne méně a
zapnutí tabulek nikdy neposílá druhou kopii jádra editoru. Script tagy
`<script type="module">` se injektují jednou za stránku přes Livewire direktivu
`@assets`; registrují Alpine komponentu `tiptapEditor`, na kterou pohled spoléhá
(Alpine se dodává s Livewire).

> **Publikování assetu (volitelné).** Pokud má soubory servírovat váš webserver
> místo routy balíčku, publikujte je pomocí:
> ```bash
> php artisan vendor:publish --tag=laravel-assets --force
> ```
> To zkopíruje bundly do `public/vendor/wire-forms/` — celého stacku, nejen tohoto
> balíčku — a editor od té chvíle emituje tyhle cesty včetně cache-busteru. Publish
> zrcadlí `dist/` doslova, takže si entry pointy dál resolvují sdílený chunk relativně
> vůči `vendor/wire-forms/tiptap/`. Viz
> [Začínáme → JavaScriptové assety](../../start/getting-started.md#javascriptove-assety).

> **Přispěvatelé.** Bundly se generují z
> `packages/forms/resources/js/tiptap-editor.js` a `tiptap-editor-addons.js` a
> commitují (se sdíleným chunkem) do `packages/forms/dist/tiptap/`. Po editaci
> zdroje je přebuildujte pomocí:
> ```bash
> npm run build:forms-assets
> ```

---

## Základní použití

```php
TiptapEditor::make('bio')
    ->label('Description')
    ->helperText('Saved as HTML. Tables and images are opt-in extensions.')
```

<!-- preview: field-tiptap-editor -->

## Výchozí obsah

Editor se otevře nad hodnotou z `->default()` — kanonického výchozího nastavení,
které má každá komponenta; žádná metoda navíc jen pro editor. Je to **markup, ne
holý text**, takže šablona přichází předformátovaná:

```php
TiptapEditor::make('intro')
    ->label('Meeting notes')
    ->default('<h2>Weekly sync</h2><p>Release <strong>2.11</strong> moves to Thursday.</p><ul><li>Docs review on Tuesday</li></ul>')
    ->helperText('Opens on the default document while the field is empty.')
```

<!-- preview: field-tiptap-default -->

Jak se to vyhodnotí, v tomto pořadí:

1. **Runtime formuláře hodnotu naseeduje.** `fill()` (a stejně tak výchozí stav
   modalové akce) zapíše `->default()` do state bagu pro každý klíč, který volající
   nedodal, takže editor se prostě otevře nad hodnotou, která už tam je.
2. **Editor ji naseeduje, když to hostitel neudělal** — `null` sloupec, ručně
   navázaná property — výchozí obsah dosadí vždy, když je navázaná hodnota
   prázdná, a rozparsovaný dokument pošle zpět do Livewire, takže uložení
   formuláře, kterého se uživatel ani nedotkl, uloží šablonu, a ne nic.
3. **Vyprázdněný editor není prázdný.** Smazání obsahu uloží `<p></p>`, takže
   znovuotevření dokumentu, který uživatel záměrně vyčistil, výchozí obsah
   *nevrátí*. U editačního formuláře, kde je sloupec skutečně `null`, přidejte
   `->defaultOnNull()`, aby default doplnil hodnotu i na straně serveru.

Při `->outputJson()` může být výchozí hodnotou TipTap JSON dokument jako řetězec,
nebo totéž HTML — HTML se tak jako tak rozparsuje na dokument a uloží jako JSON.

## Vlastní toolbar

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

Použijte `'|'` jako vizuální oddělovač mezi skupinami.

## Znepřístupnit konkrétní tlačítka

```php
TiptapEditor::make('content')
    ->disableToolbarButtons(['codeBlock', 'code'])
```

## Bez toolbaru

```php
TiptapEditor::make('content')
    ->disableAllToolbarButtons()
```

<!-- preview: field-tiptap-no-toolbar -->

## Rozšíření

Zapínejte volitelná rozšíření jednotlivě:

```php
TiptapEditor::make('content')
    ->withTables()       // vkládání + editace tabulek
    ->withImages()       // vkládání obrázků (přes URL prompt)
    ->withTextAlign()    // tlačítka zarovnání left / center / right
    ->withHighlight()    // tlačítko zvýraznění textu
```

Když je rozšíření zapnuto, jeho toolbarové tlačítko se přidá automaticky.

Se zapnutými tabulkami a obrázky:

```php
TiptapEditor::make('bio')
    ->label('Article')
    ->withTables()
    ->withImages()
    ->helperText('Tables and images switched on: two more buttons at the end of the toolbar.')
```

<!-- preview: field-tiptap-tables -->

## Zmínky

Zmínka se ukládá jako **identita**, nikdy jako jméno:

```html
<span data-type="mention" data-mention-trigger="#"
      data-mention-type="article" data-id="12">#Ceník 2026</span>
```

Žádné `href` v tom není a text je *fallback*. Každý render si záznam vyhledá
znovu, takže přejmenovaný článek se přejmenuje ve všech dokumentech, které ho kdy
zmínily, a odkaz nemůže přežít oprávnění, které ho povolilo. Cenou je, že uložený
obsah se už nezobrazuje vypsáním — viz
[Zobrazení obsahu se zmínkami](#zobrazeni-obsahu-se-zminkami) níže.

Lidé pod `@`, úkoly a faktury pod `#`:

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

### Jeden trigger, více modelů

Trigger není model. `@` pojmenovávající lidi a `#` pojmenovávající cokoli, co web
publikuje, jsou tatáž funkce a ta druhá funguje jen tehdy, když jeden trigger
unese víc zdrojů:

```php
use Illuminate\Database\Eloquent\Builder;
use NyonCode\WireForms\Components\Mention;
use NyonCode\WireForms\Components\Mention\Source;

TiptapEditor::make('body')
    ->mentions(
        Mention::make('@')->source(
            Source::make(User::class)->titleAttribute('name')->label('Lidé'),
        ),
        Mention::make('#')->sources([                                    // [tl! focus:start]
            Source::make(Article::class)
                ->titleAttribute('title')
                ->label('Články')
                ->modifyOptionsQueryUsing(fn (Builder $query) => $query->published()),

            Source::make(Page::class)->titleAttribute('title')->label('Stránky'),
        ]),                                                              // [tl! focus:end]
    )
```

Právě proto dokument ukládá vedle id i morph typ: pod jedním `#` by `12` samo o
sobě neřeklo, jestli jde o článek, nebo o stránku.

Každý zdroj se dotazuje zvlášť a řádky se seskupí podle jeho popisku — `UNION` by
stál scopování pro každý zdroj, což je důvod, proč zdroje sdílejí jeden trigger. Řádky
se napříč zdroji **neřadí** proti sobě: seznam říká, ze které skupiny řádek
pochází, místo aby předstíral, že ví, že článek poráží stránku.

### Scopování a autorizace

`modifyOptionsQueryUsing()` rozhoduje, co smí vložit **autor**:

```php
Source::make(Article::class)
    ->titleAttribute('title')
    ->modifyOptionsQueryUsing(fn (Builder $query) => $query->whereBelongsTo($team))
```

Na co se uložená zmínka rozbalí později, se scopuje znovu při renderu, kde už
může být čtenářem někdo úplně jiný — viz
[`MentionRegistry`](#modely-ktere-nevlastnite).

Vyhledávací endpoint nikdy neodpoví na prázdný dotaz: nefiltrovaný seznam zmínek
není vyhledávání, ale enumerační endpoint nad uživateli.

### Jak model udělat zmínitelným

Záznam sám je to jediné, co vždycky zná své aktuální jméno, takže tam patří i
render-time fakta:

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

Vrácené `null` z `getMentionUrl()` je záměr: zmínka se vykreslí pojmenovaná, ale
neklikatelná.

### Modely, které nevlastníte

`User` z balíčku, `Page` od dodavatele — stejná fakta zaregistrujte při bootu:

```php
use Illuminate\Database\Eloquent\Model;
use NyonCode\WireCore\Foundation\Mentions\MentionRegistry;

public function boot(MentionRegistry $mentions): void
{
    $mentions->register(Page::class)
        ->titleAttribute('title')                                        // [tl! focus:start]
        ->url(fn (Model $page) => route('pages.show', $page))
        // Viditelnost podle čtenáře patří sem: záznam, který dotaz vyloučí, se
        // prostě nenajde, a nerozbalená zmínka se vykreslí jako prostý text.
        ->modifyQueryUsing(fn ($query) => $query->where('visibility', 'public')); // [tl! focus:end]
}
```

Smazaný a neviditelný záznam jdou stejnou cestou záměrně. Je to ta jediná, která
nic neprozradí — únikem je čerstvý titulek tažený rovnou z databáze.

Bez kontraktu i bez registrace se zmínka pořád vykreslí: zůstane jí popisek, se
kterým byl dokument napsán — správný tehdy, a už ne potom.

### Zobrazení obsahu se zmínkami

`{!! $post->body !!}` by vypsalo identity a žádné odkazy. Načtěte obsah zpět přes
renderer:

```blade
{{-- Blade, a kdekoli jinde --}}
<x-wire::rich-content :html="$post->body" class="prose" />
```

```php
// Infolist
HtmlEntry::make('body')->label('Tělo')

// Buňka tabulky — implikuje ->html()
TextColumn::make('body')->richContent()
```

Všechny tři vedou přes jednoho vlastníka
(`NyonCode\WireCore\Foundation\Html\RichContentRenderer`): uložený markup nejdřív
[sanitizuje](#sanitizace) a potom přes `MentionRenderer` dohledá jeho zmínky.
Aplikace může zavolat kteréhokoli z nich i přímo — ale samotný `MentionRenderer`
jen dohledává zmínky, nesanitizuje:

```php
use NyonCode\WireCore\Foundation\Html\HtmlPolicy;
use NyonCode\WireCore\Foundation\Html\RichContentRenderer;
use NyonCode\WireCore\Foundation\Mentions\MentionRenderer;

$html = app(RichContentRenderer::class)->render($post->body, HtmlPolicy::richContent());

// Jen identity — třeba pro rozeslání notifikací.
$mentioned = app(MentionRenderer::class)->extract($post->body);
```

Dokument jmenující dvanáct článků a tři uživatele stojí **dva** dotazy, ne
patnáct: reference se seskupí podle uloženého typu a načtou jedním `whereKey()`
na typ. Obsah bez zmínek se vrací byte po bytu a k DOM parseru se vůbec
nedostane.

> **Buňka tabulky se renderuje sama za sebe**, takže se dotazy dávkují v rámci
> jedné buňky, ne napříč stránkou: dvacet pět řádků s `richContent()` je dvacet
> pět vyhledání. Vyplatí se to na úzké tabulce dokumentů; ne na výpisu, který
> stejně ukazuje jen prvních osmdesát znaků.

### Psaní přes mezery

Ve výchozím stavu vypnuto. S `allowSpaces()` nemá suggestion jak poznat, kde
zmínka skončila, takže polyká větu za ní, dokud seznam něco nezavře:

```php
Mention::make('#')->allowSpaces()
```

Titulky se stejně dají najít podle prvního slova — `#cenik` najde `Ceník 2026`,
protože se matchuje na serveru proti celému sloupci.

### Doručení

Mention node a suggestion engine TipTapu se doručují jako **třetí** ESM entry
(`tiptap-editor-mentions.js`), injektovaný jen pro pole, které zmínky deklaruje.
Editor s tabulkami a bez zmínek si ho nikdy nestáhne a sdílený chunk
`@tiptap/core` se neduplikuje.

## Formát výstupu

```php
// Výchozí: HTML řetězec uložený v modelu
TiptapEditor::make('body')->outputHtml()

// Uložit jako TipTap JSON dokument (serializovaný jako JSON řetězec)
TiptapEditor::make('body')->outputJson()
```

## Sanitizace

Hodnota se sanitizuje **na serveru**, když se záznam načte do pole, a znovu, když
se formulář ukládá — i v řádku repeateru a v bloku builderu. Editor v prohlížeči
žádnou hranicí není: Livewire property vezme jakýkoli řetězec, který jí kdokoli
pošle, takže o tom, co dojde do sloupce, se rozhoduje tady.

**Přežije to, co tento editor umí napsat**, a čte se to z jeho rozšíření, ne z
toolbaru. StarterKit je zapnutý vždy a jeho input rules napíšou nadpis za `# `
nebo seznam za `- `, ať tlačítko v toolbaru je, nebo ne:

| Vždy | S |
|------|---|
| odstavce, nadpisy 1–3, tučné, kurzíva, podtržení, přeškrtnutí, inline kód, bloky kódu, seznamy, citace, odkazy, zalomení řádku, oddělovače | |
| obrázky (`src`, `alt`, `title`, rozměry, `data-media-id`) | `withImages()` |
| tabulky, jejich buňky a šířky sloupců | `withTables()` |
| `mark` | `withHighlight()` |
| `text-align` na odstavcích a nadpisech | `withTextAlign()` |
| identita zmínky (`data-type`, `data-id`, …) | `mentions()` |

Odkaz si nechá jen `http`, `https`, `mailto`, `tel` nebo relativní URL a vždy
dostane `rel="noopener noreferrer nofollow"`; obrázek jen `http`, `https` nebo
relativní URL. Skripty, styly, iframy ani event handlery nepřežijí nikdy. Úplná
pravidla popisuje [HtmlPolicy](../../core/foundation/html-policy.md).

**JSON dokument se kontroluje uzel po uzlu** pod `outputJson()`: neznámý typ uzlu
zmizí i s obsahem, neznámá značka nebo atribut zmizí, odkaz s nebezpečným `href`
a obrázek s nebezpečným `src` jdou pryč a každý další atribut musí projít svým
pravidlem (úroveň nadpisu 1–3, zarovnání, název jazyka bloku kódu). Text v JSON
dokumentu nikdy není HTML, takže zůstává textem.

Politiku lze zúžit nebo rozšířit, nebo — pro obsah, který píšou jen důvěryhodní
autoři — vypnout:

```php
use NyonCode\WireCore\Foundation\Html\HtmlPolicy;

TiptapEditor::make('comment')
    ->sanitizeUsing(fn (HtmlPolicy $policy) => $policy->withoutElements('blockquote'))

TiptapEditor::make('landing')
    ->dangerouslySkipSanitization()   // jen důvěryhodní autoři — nikdy uživatelský vstup
```

Closure v `sanitizeUsing()` dostane výchozí politiku tohoto editoru — už zúženou na
jeho rozšíření — a vrátí tu, která se má použít.

> **Obsah uložený před verzí 2.12 se nepřepíše**, dokud ho někdo znovu neuloží.
> Zobrazovací povrchy sanitizují samy, takže při vytištění přes ně skript spustit
> nemůže.

## Vlastní uzly a značky

Aplikace s vlastním rozšířením TipTapu — odkazem na interní dokument, odkazem na
položku médií — musí ohlásit, co to rozšíření píše, jinak s ním sanitizér naloží
jako s každým jiným neznámým uzlem: **pod `outputJson()` uzel při příštím uložení
zmizí i s obsahem a v HTML se jeho element a atributy odstraní**. Ohlaste ho
jednou a platí pro něj stejná pravidla jako pro vestavěné uzly.

**Jak se ohlášení uplatní.** Schéma editoru se staví ve třech krocích, každý nad
tím předchozím:

1. co píšou jeho rozšíření (StarterKit, `withImages()`, `mentions()`, …);
2. každý uzel a značka, které aplikace zaregistrovala v `RichContentExtensions`;
3. vlastní callback pole `schemaUsing()`.

Schéma je neměnná hodnota, takže callback musí výsledek svého řetězu **vrátit** —
ten, který nevrátí nic, vyhodí výjimku, místo aby potichu odstranil každý vlastní
uzel. Pozdější krok vyhrává: pole může zúžit, co aplikace zaregistrovala
(`withoutNodes()`), a znovu ohlášený atribut dostane nové pravidlo.

**Co ohlášení obsahuje:**

- `attributes` — co smí JSON dokument na uzlu uložit, každý atribut držený svým
  `AttributeRule`. Neohlášený atribut zmizí; hodnota, která pravidlem neprojde,
  zmizí; atribut `required()`, který chybí nebo neprojde, odstraní celý uzel.
- `content` — zda uzel smí obsahovat podřízené uzly. Ty se procházejí jako každý
  jiný uzel: neznámý potomek, nebezpečná značka odkazu uvnitř, neohlášený atribut
  — všechno zmizí. `content: false` z něj udělá list, který si žádné potomky
  nenechá.
- `renderedAs` — HTML, do kterého se uzel vykreslí, `tag => atributy`, přesně tak,
  jak to bere [`HtmlPolicy::allowElement()`](../../core/foundation/html-policy.md#pravidla-atributu).
  To si nechá editor v režimu HTML a to vytiskne každý zobrazovací povrch. Bez
  něj si HTML z uzlu nenechá nic.

Pravidla pocházejí z `AttributeRule` — stejný slovník pro JSON atribut i pro HTML
atribut:

```php
use NyonCode\WireCore\Foundation\Html\AttributeRule;

AttributeRule::pattern('/^[0-9a-hjkmnp-tv-z]{26}$/i')   // regex, kterému hodnota musí odpovídat
AttributeRule::oneOf(['inline', 'card'])     // jedna z těchto hodnot
AttributeRule::url()                          // odkaz: http, https, mailto, tel, relativní
AttributeRule::mediaUrl()                     // zdroj: http, https, relativní
AttributeRule::integer(1)                     // celé číslo, volitelně s mezemi
AttributeRule::using(fn (mixed $value): bool => is_array($value) && count($value) <= 10)
```

Jako zkrácené zápisy se přijímá regex v řetězci, seznam hodnot a Closure. Atribut
`url()` prochází stejnou kontrolou schématu jako `href` odkazu, takže
`javascript:` — ani `java\tscript:` — jím nikdy neprojde.

### Pro každý editor

Rozšíření zaregistrujte jednou, v `boot()` service provideru. Platí pro každý
`TiptapEditor` i pro `<x-wire::rich-content>`, `HtmlEntry` a
`TextColumn::richContent()`, takže zobrazení nikdy neodstraní, co uložení
ponechalo:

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

Registr je singleton, který každá sanitizace čte a žádná nemění, takže je pod
Octane bezpečný — zapisujte do něj z `boot()`, nikdy během požadavku.

### Pro jedno pole

```php
use NyonCode\WireForms\Support\TiptapSchema;

TiptapEditor::make('body')
    ->outputJson()
    ->schemaUsing(fn (TiptapSchema $schema) => $schema
        ->allowMark('comment', ['commentId' => '/^\d+$/'], renderedAs: ['span' => ['data-comment-id' => '/^\d+$/']])
        ->withoutNodes('mediaReference'))   // zaregistrováno pro aplikaci, tady nechtěné
```

Ohlášení pro jedno pole zobrazovací povrchy nevidí — nemohou vědět, které pole
sloupec napsalo. Co se tiskne jinde, zaregistrujte v `RichContentExtensions`.

### TiptapSchema v kostce

| Metoda | Typ | Popis |
|--------|-----|-------|
| `allowNode(string $type, array $attributes = [], bool $content = true, array $renderedAs = [])` | `TiptapSchema` | Povolí uzel; u existujícího typu přidá atributy k jeho vlastním |
| `allowMark(string $type, array $attributes = [], array $renderedAs = [])` | `TiptapSchema` | Povolí značku; u existujícího typu přidá atributy k jejím vlastním |
| `withoutNodes(string ...$types)` | `TiptapSchema` | Odebere uzly — i vše v nich a jejich HTML |
| `withoutMarks(string ...$types)` | `TiptapSchema` | Odebere značky a jejich HTML; text zůstane |
| `nodeAttributes(string $type)` | `?array` | Pravidla atributů uzlu, nebo null, když povolený není |
| `markAttributes(string $type)` | `?array` | Pravidla atributů značky, nebo null, když povolená není |
| `allowsContent(string $type)` | `bool` | Zda uzel smí obsahovat podřízené uzly |
| `htmlPolicy()` | `HtmlPolicy` | Politika, se kterou se sanitizuje HTML, odvozená ze schématu |

`RichContentExtensions` bere stejné `allowNode()` a `allowMark()` a
`htmlPolicy(?HtmlPolicy $base = null)` vrací politiku, kterou používají
zobrazovací povrchy.

### V prohlížeči

Všechno výše je serverová polovina: co si uložený dokument smí ponechat. Editor
v prohlížeči je samostatný program a uzel, který nikdy nepoznal, ProseMirror
**při parsování zahodí**. Uložený odkaz z editoru zmizí dřív, než na něj kdokoli
sáhne, a další uložení zapíše dokument bez něj. Uzel aplikace má proto dvě
poloviny a ta v prohlížeči je kód: TipTap `Node` nebo `Mark` zaregistrovaný pod
jménem, které pak pole ohlásí.

**Jak ho editor najde.** Bundle editoru zveřejní registr
`window.WireTiptapExtensions`. Skript pod jménem zaregistruje factory, pole
metodou `extensions()` ohlásí jména, která potřebuje. Než se editor otevře,
počká na každé ohlášené jméno, z factory sestaví rozšíření a teprve potom
parsuje obsah. Factory dostane vlastní `@tiptap/core` editoru (`Node`, `Mark`,
`Extension`, `mergeAttributes`) a konfiguraci pole, takže aplikace nebalí
druhou kopii core. Dvě jádra ProseMirror na jedné stránce navzájem nepoznají
objekty svých schémat.

Na pořadí skriptů nezáleží. Zápis do pole níže funguje, ať skript běží před
bundlem editoru, po něm, nebo až po návštěvě přes `wire:navigate`. Registr
převezme, co bylo vloženo před jeho vznikem, a editor počká na to, co dorazí
později:

```js
// resources/js/nexus-tiptap.js — na nejvyšší úrovni, nikdy uvnitř alpine:init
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
        // Co spustí tlačítko toolbaru pojmenované po rozšíření.
        command: ({ editor, component, config }) => component.$dispatch('pick-document', { field: config.statePath }),
        isActive: ({ editor }) => editor.isActive('nexusLink'),
    },
]) // [tl! focus:end]
```

Jakmile je bundle editoru na stránce, `window.WireTiptapExtensions.register(name,
factory, options)` udělá totéž co položka pole. Zápis do pole je ale ten, který
je bezpečný v libovolném pořadí.

Pole ohlásí jména a může skript i samo doručit. Skript předaný do
`extensions()` je ES modul. Na stránku se přidá spolu s editorem přes `@assets`
Livewiru, takže dorazí i tehdy, když se pole vykreslí v modálu nebo po
`wire:navigate`. Skript, který už je v layoutu (váš `app.js`), žádné `scripts:`
nepotřebuje:

```php
TiptapEditor::make('body')
    ->outputJson()
    ->extensions(['nexusLink', 'mediaReference'], scripts: Vite::asset('resources/js/nexus-tiptap.js')) // [tl! focus]
    ->extensionButton('nexusLink', __('Odkaz na dokument'), icon: 'heroicon-o-link')                   // [tl! focus]
```

`extensionButton()` přidá tlačítko toolbaru, které spustí `command` rozšíření.
Aktivní stav čte z `isActive`, jinak z `editor.isActive(name)`. Tlačítko se
připojí na konec toolbaru a `toolbarButtons()` ho umístí jako jakýkoli jiný
klíč. Jméno musí být identifikátor a nesmí kolidovat s klíčem vestavěného
tlačítka.

**Když se rozšíření nenačte.** Ohlášené jméno, které se nikdy nezaregistruje
(skript selhal, factory vyhodila výjimku nebo vypršelo čekání
`extensionTimeout()`, výchozích pět sekund), neotevře editor, který by uzel
potichu zahodil. Editor se **zamkne**: je jen pro čtení, zobrazí upozornění
(`data-testid="form-editor-{statePath}-locked"`) s tím, co chybí, a nikdy
nezapíše stav pole, takže uložení ponechá hodnotu přesně v podobě, v jaké se
načetla. Stejný zámek platí u `outputJson()`, když uložený dokument používá typ
uzlu nebo značky, který schéma editoru nemá: server ho povoluje, ale pole ho
neohlásilo. HTML obsah takto zkontrolovat nejde, takže pole v režimu HTML, které
drží vlastní uzly, by je mělo ohlásit.

| Metoda | Typ | Popis |
|--------|-----|-------|
| `extensions(array $names, string\|array $scripts = [])` | `static` | Jména, na která editor čeká a která načte, a moduly doručené s ním |
| `extensionButton(string $name, string $title, ?string $icon = null, ?string $label = null)` | `static` | Tlačítko toolbaru spouštějící zaregistrovaný `command` rozšíření |
| `extensionTimeout(int $milliseconds)` | `static` | Jak dlouho editor čeká, než se zamkne (výchozí `5000`) |
| `window.WireTiptapExtensions.register(name, factory, { command, isActive })` | JS | Zaregistruje rozšíření, když už je bundle editoru načtený |
| `(window.WireTiptapExtensions ??= []).push([name, factory, options])` | JS | Totéž, bezpečné před i po bundlu editoru |

## Limit znaků

```php
TiptapEditor::make('summary')
    ->maxLength(2000)    // zobrazí živé počítadlo, vynuceno rozšířením CharacterCount
```

Server vynucuje tentýž limit (a spodní mez `minLength()`). Počítá text obsahu —
text HTML, nebo s `outputJson()` `text` každého uzlu — stejně jako počítadlo,
nikdy délku uložených značek. Viz
[Limity pole jsou pravidla](../validation.md#limity-pole-jsou-pravidla).

## Výška

```php
TiptapEditor::make('content')
    ->minHeight(400)     // minimální výška v pixelech (výchozí 240)
```

## Read-only / disabled

```php
TiptapEditor::make('content')
    ->readOnly()
    ->disabled(fn () => ! $this->canEdit)
```

## Lokalizace

Editor si nenese vlastní angličtinu. Tooltipy toolbaru, popisky nadpisů i
prohlížečové prompty, které otevírá tlačítko odkazu a obrázku, se všechny
překládají z `wire-forms::fields.editor.*`, takže pole respektuje
`app()->getLocale()`. Angličtina (`en`) a čeština (`cs`) jsou součástí balíčku —
česká aplikace zobrazí *Tučné*, *Odrážkový seznam*, *Nadpis 2* a prompt
*URL odkazu*.

Titulky promptů se vyhodnocují v PHP a předávají se do Alpine konfigurace
editoru — proto se změna jazyka propíše i do řetězců, které žijí uvnitř JS bundlu.

[RichEditor](rich-editor.md#lokalizace) a
[MarkdownEditor](markdown-editor.md#lokalizace) popisují své toolbary z týchž
klíčů, takže všechny tři editory zní v každém jazyce stejně.

Formulaci změníte (nebo přidáte další jazyk) publikováním překladů a úpravou
`lang/vendor/wire-forms/{locale}/fields.php`:

```bash
php artisan vendor:publish --tag=wire-forms::translations
```

Popisky tlačítek zůstávají `H1` / `H2` / `H3` ve všech jazycích — to jsou
symboly, ne slova; překládá se tooltip.

## Dostupná toolbarová tlačítka

| Klíč | Popis |
|-----|-------------|
| `bold` | Tučné |
| `italic` | Kurzíva |
| `underline` | Podtržení |
| `strike` | Přeškrtnutí |
| `code` | Inline kód |
| `highlight` | Zvýraznění (vyžaduje `withHighlight()`) |
| `h1` | Nadpis 1 |
| `h2` | Nadpis 2 |
| `h3` | Nadpis 3 |
| `bulletList` | Neseřazený seznam |
| `orderedList` | Seřazený seznam |
| `blockquote` | Blockquote |
| `codeBlock` | Blok kódu |
| `link` | Hypertextový odkaz (otevře URL prompt) |
| `image` | Obrázek (vyžaduje `withImages()`) |
| `table` | Vložit tabulku (vyžaduje `withTables()`) |
| `alignLeft` | Zarovnat vlevo (vyžaduje `withTextAlign()`) |
| `alignCenter` | Zarovnat na střed (vyžaduje `withTextAlign()`) |
| `alignRight` | Zarovnat vpravo (vyžaduje `withTextAlign()`) |
| `undo` | Zpět |
| `redo` | Znovu |
| `\|` | Vizuální oddělovač |

## Srovnání s RichEditor

| Funkce | RichEditor | TiptapEditor |
|---------|-----------|--------------|
| Engine | `document.execCommand` (zastaralé) | ProseMirror (stabilní) |
| Cross-browser | Nekonzistentní | Konzistentní |
| Rozšíření | Žádná | Tabulky, obrázky, zarovnání, zvýraznění, … |
| Výstup | HTML | HTML nebo JSON |
| npm závislost | Ne | Ano |
| Náročnost nastavení | Nulová | `npm install` + jeden import |

## Metody

| Metoda | Typ | Popis |
|--------|------|-------------|
| `toolbarButtons(array)` | array | Přepsat seznam toolbarových tlačítek |
| `disableToolbarButtons(array)` | array | Odstranit konkrétní tlačítka |
| `disableAllToolbarButtons()` | — | Skrýt toolbar úplně |
| `default(string\|Closure)` | string | Předformátovaný dokument, nad kterým se prázdný editor otevře |
| `defaultOnNull()` | — | Nechat `default()` doplnit i existující `null` při fill |
| `outputHtml()` | — | Uložit obsah jako HTML (výchozí) |
| `outputJson()` | — | Uložit obsah jako TipTap JSON řetězec |
| `withImages(bool)` | bool | Zapnout rozšíření obrázků + tlačítko |
| `withTables(bool)` | bool | Zapnout rozšíření tabulek + tlačítko |
| `withTextAlign(bool)` | bool | Zapnout rozšíření text-align + tlačítka |
| `withHighlight(bool)` | bool | Zapnout rozšíření zvýraznění + tlačítko |
| `mentions(Mention\|array ...)` | Mention | Triggery zmínek, které editor nabízí |
| `sanitizeUsing(HtmlPolicy\|Closure\|null)` | HtmlPolicy | Nahradí nebo upraví, co přežije [sanitizaci](#sanitizace) |
| `schemaUsing(Closure\|null)` | `fn (TiptapSchema $schema) => TiptapSchema` | Povolí nebo odebere [vlastní uzly a značky](#vlastni-uzly-a-znacky) pro toto pole |
| `extensions(array, string\|array)` | string | Načte [vlastní rozšíření aplikace v prohlížeči](#v-prohlizeci) a skripty, které je registrují |
| `extensionButton(string, string, ?string, ?string)` | string | Tlačítko toolbaru spouštějící příkaz zaregistrovaného rozšíření |
| `extensionTimeout(int)` | ms | Jak dlouho editor čeká na rozšíření, než se zamkne (výchozí `5000`) |
| `dangerouslySkipSanitization(bool)` | bool | Ukládá a načítá HTML tak, jak je — jen důvěryhodní autoři |
| `minHeight(int)` | int | Minimální výška editoru v pixelech (výchozí `240`) |
| `maxLength(int\|Closure\|null)` | int | Limit znaků s živým počítadlem, vynucený na serveru |
| `minLength(int\|Closure\|null)` | int | Nejméně znaků textu, vynuceno na serveru |
| `disabled(bool\|Closure)` | bool | Znepřístupnit editor |
| `readOnly(bool\|Closure)` | bool | Read-only režim |
| `required()` | — | Označit jako povinné |
| `placeholder(string\|Closure)` | string | Placeholder zobrazený, když je prázdné |
| `live()` | — | Spustit Livewire update při každé změně |
| `debounce(int)` | ms | Debounce prodleva pro `live()` |

### `Mention`

| Metoda | Typ | Popis |
|--------|-----|-------|
| `Mention::make(string)` | string | Znak triggeru — `@`, `#` |
| `sources(array)` | array\<Source\> | Modely, které tento trigger nabízí |
| `source(Source)` | Source | Trigger s právě jedním modelem za sebou |
| `allowSpaces(bool)` | bool | Matchovat i přes mezeru (výchozí `false`) |
| `limit(int)` | int | Strop celého seznamu bez ohledu na počet zdrojů (výchozí `15`) |

### `Mention\Source`

| Metoda | Typ | Popis |
|--------|-----|-------|
| `Source::make(string)` | class-string\<Model\> | Model, který zdroj nabízí |
| `titleAttribute(string)` | string | Sloupec zobrazený v nabídce |
| `searchAttribute(string)` | string | Sloupec, proti kterému se matchuje, není-li to zobrazovaný |
| `label(string)` | string | Nadpis skupiny, pod kterou řádky patří |
| `limit(int)` | int | Kolik řádků zdroj přispěje (výchozí `5`) |
| `modifyOptionsQueryUsing(Closure)` | Closure | Scopování dotazu nabídky |

Popisek, hint, tooltip a další sdílené metody viz [Společné API pole](index.md#spolecne-api-pole).
