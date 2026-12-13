---
order: 55
summary: "Záznam tak, jak ho kreslí váš vlastní frontend, v sandboxovaném rámu — ve slide-overu z libovolné akce, jako tag v libovolném view nebo pod formulářem stránky záznamu — s přepínačem šířky a obnovením po každém uložení."
---

# PreviewAction

`PreviewAction` otevře slide-over se záznamem tak, jak ho kreslí vlastní frontend
vaší aplikace: stránka článku, detail produktu, e-mail — v rámu, nad kterým je
přepínač počítač / tablet / mobil. Rám je `<x-wire::record-preview>`, který
můžete dát i do libovolného vlastního Blade view, a stránky editace a detailu
v panelu ho umí vykreslit pod svým obsahem.

```php
use NyonCode\WireCore\Actions\PreviewAction;
```

## Jak to funguje

**URL je vaše.** Nic tady URL náhledu nesestavuje, nepodepisuje ani neví, na
jakou routu vede. `previewUrl()` bere řetězec nebo closure, která dostane záznam,
a co vrátí, je bajt po bajtu `src` rámu — aplikace s vlastními podepsanými tokeny
náhledu předá URL, kterou už sama vyrábí. Closure se ptá jen na záznam: na
povrchu bez něj (hlavička seznamu) se vyhodnotí jen řetězcová URL. **Akce, jejíž
URL vyjde `null`, se nevykreslí** — náhled ničeho není tlačítko, které by stálo
za nabídnutí.

**Jeden renderer.** Tělo slide-overu, tag i sekce náhledu na stránce jsou tentýž
`Foundation\View\RecordPreview` a jeho jedno view, takže rám, jeho atributy
a přepínač se rozhodují na jednom místě. Akce mu jen předá nastavení rámu a žádný
markup nevlastní; její modal je jen pro čtení — tlačítko zavřít, žádné odeslání
— a jeho nadpisem je popisek akce.

**Rám.** `<iframe>` se vykreslí s:

| Atribut | Výchozí | Proč |
| --- | --- | --- |
| `src` | URL, kterou jste vrátili | — |
| `sandbox` | `allow-scripts allow-popups allow-popups-to-escape-sandbox` | viz [sandbox](#sandbox) |
| `referrerpolicy` | `no-referrer` | frontend z URL panelu nic nepotřebuje |
| `loading` | `lazy` | sekce pod dlouhým formulářem nic nestojí, dokud se k ní neposune |
| `title` | *Náhled záznamu* | přístupné jméno rámu |

**Přepínač běží v prohlížeči.** Výběr zařízení je stav Alpine
(`wireRecordPreview`, v core bundlu, který už načítá každá stránka) — bez
roundtripu. Počítač je plná šířka boxu, tablet 768 px a mobil 375 px, vždy
omezené šířkou boxu, takže úzký slide-over nikdy neroluje do strany.

**Obnovení po uložení.** Rám se znovu načte, když uspěje některá z metod hostitelské
komponenty uvedených v `refreshOn()` — ve výchozím stavu `save`, metoda, přes
kterou ukládá každá formulářová stránka panelu. Poslouchá přes vlastní action
interceptor Livewire, tentýž hook, na kterém varování před neuloženými změnami
posouvá svou výchozí hodnotu, takže nemá žádnou vlastní událost: uložení, které
neprojde validací, nic neobnoví, a úspěšné uložení obnoví rám až poté, co se
stránka aktualizovala. Mimo Livewire komponentu se rám sám neobnoví nikdy;
tlačítko obnovení v liště funguje dál.

**Past, které se vyhýbá.** Formulářová stránka se překresluje při každém živém
stisku klávesy. Kdyby se `src` rámu morphovalo jako zbytek stránky, aplikace,
která podepisuje URL s expirací, by pokaždé vrátila novou URL a náhled by se
načítal znovu během psaní. Proto je rám `wire:ignore` a aktuální URL nese obal
v `data-preview-src`, který se morphuje volně a ze kterého obnovení čte — po
uložení rám načte URL, kterou server sestavil naposledy.

## Základní použití

```php
use Illuminate\Support\Facades\URL;
use NyonCode\WireCore\Actions\PreviewAction;

PreviewAction::make()
    ->previewUrl(fn (Post $record) => URL::temporarySignedRoute('posts.preview', now()->addHour(), $record))
```

Jako řádková akce ukáže záznam řádku; jako [akce v hlavičce](../../panels/pages.md#akce-v-hlavicce)
stránky editace nebo detailu ukáže záznam stránky.

## URL

Closure dostane záznam a vrátí URL nebo `null`; řetězec je všude stejná URL:

```php
PreviewAction::make()->previewUrl(fn (Post $record) => $record->isPublished() ? route('posts.show', $record) : null)

PreviewAction::make('previewHome')->previewUrl(route('home'))   // hlavička seznamu: záznam není potřeba
```

První se vykreslí jen u publikovaných příspěvků, protože pro ostatní closure
vrací `null`. K URL se nic nepřidává — žádný cache-buster ani parametr — takže
podpis přes celou URL zůstane platný.

## Zařízení

`devices()` vybírá tlačítka přepínače a jejich pořadí; `defaultDevice()` to, ve
kterém se rám otevře. Jedno zařízení nevykreslí přepínač vůbec:

```php
use NyonCode\WireCore\Foundation\Enums\PreviewDevice;

PreviewAction::make()
    ->previewUrl(fn (Email $record) => route('emails.render', $record))
    ->devices([PreviewDevice::Desktop, 'mobile'])   // jména nebo případy enumu
    ->defaultDevice('mobile')
    ->frameHeight('60rem')
```

Neznámé jméno vyhodí `RecordPreviewException`, místo aby vykreslilo přepínač
o tlačítko kratší.

## Sandbox

Stránka v rámu je váš frontend, který obvykle potřebuje své skripty, takže je
výchozí nastavení povoluje — a vynechává `allow-same-origin`. **Obojí dohromady
by sandbox zrušilo**: stránka ze stejného originu, která smí spouštět skripty,
si může atribut `sandbox` sama odebrat a sáhnout do panelu kolem sebe. Bez něj
běží rám v neprůhledném originu, takže žádný skript zarámované stránky se
hostitele nedotkne a hostitel do rámu nesahá také — nic tam nevkládá ani
nespouští.

Cenou je, že zarámovaná stránka nemá cookies, session ani `localStorage` — což
je přesně důvod, proč URL náhledu nese vlastní token místo spoléhání na session
administrátora. Změňte ho, až víte, co stránka potřebuje:

```php
->sandbox('allow-scripts allow-forms')   // tokeny tak, jak jsou napsané
->sandbox('')                            // úplně zamčeno: žádné skripty
->sandbox(null)                          // bez atributu: rámu se plně důvěřuje
```

Frontend, který bez své session nebo úložiště nepoběží, je případ pro
`allow-same-origin` — jen na URL, které důvěřujete, a raději na jiném originu
než panel, odkud na panel nedosáhne ani s ním.

## Obnovení po uložení

`refreshOn()` jmenuje metody hostitele, jejichž úspěch rám znovu načte. Výchozí
`save` je to, na co odesílá stránka editace, takže sekce náhledu pod formulářem
ukáže uložený záznam hned spolu s toastem:

```php
->refreshOn(['save', 'publish'])   // také po vlastní akci publikace na stránce
->refreshOn(null)                  // jen tlačítkem obnovení
```

Slide-over vykresluje vlastní komponenta stránky, takže totéž platí i v něm;
jeho posluchač se při zavření odebere.

## Samostatně: `<x-wire::record-preview>`

Rám je Blade komponenta pro libovolné vlastní view, uvnitř Livewire i mimo něj:

```blade
<x-wire::record-preview
    :url="URL::signedRoute('posts.preview', $post)"
    :devices="['desktop', 'mobile']"
    height="40rem"
    :refresh-on="['save']"
    class="mt-6"
/>
```

Je také `Htmlable`, takže ho PHP vykreslí i bez tagu:
`{{ new RecordPreview(url: $url) }}`. URL `null` nebo prázdná nevykreslí nic.

## Na stránce záznamu

`EditPage` a `ViewPage` v panelu vykreslí náhled pod formulářem nebo infolistem,
jakmile stránka uvede URL — tentýž rám, obnovovaný po uložení na stránce editace:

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

Chcete-li nastavit samotný rám, přepište místo toho
`recordPreview(mixed $record): ?RecordPreview`. Viz [Stránky → Náhled záznamu](../../panels/pages.md#nahled-zaznamu).

## Rozšířený příklad

Stránka editace článku s náhledem pod formulářem a ve slide-overu z hlavičky,
obojí na vlastní podepsané routě aplikace:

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
                ->frameTitle(fn (Article $record) => "Náhled článku {$record->title}"),  // [tl! focus:end]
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
        // Vlastní routa náhledu aplikace, podepsaná na hodinu.
        return URL::temporarySignedRoute('articles.preview', now()->addHour(), ['article' => $article]);
    }
}
```

## PreviewAction API

```php
PreviewAction::make(string $name = 'preview')
->previewUrl(string|Closure|null $url)              // fn ($record): ?string — URL aplikace [tl! focus]
->devices(array $devices)                           // ['desktop'|'tablet'|'mobile'|PreviewDevice, …] — výchozí všechna tři
->defaultDevice(string|PreviewDevice|null $device)  // výchozí: první z devices()
->sandbox(?string $tokens)                          // výchozí 'allow-scripts allow-popups allow-popups-to-escape-sandbox'; null = bez atributu
->referrerPolicy(string $policy)                    // výchozí 'no-referrer'
->frameTitle(string|Closure|null $title)            // fn ($record): string — výchozí 'Náhled záznamu'
->frameHeight(string $height)                       // CSS délka — výchozí '75vh'
->refreshOn(string|array|null $methods)             // metody hostitele, jejichž úspěch obnoví rám — výchozí 'save'
->newTabLink(bool $condition = true)                // odkaz „otevřít v nové kartě" v liště — výchozí zapnutý
->getPreviewUrl(mixed $record = null): ?string
->getRecordPreview(mixed $record = null): ?RecordPreview
```

Výchozí hodnoty nastavené konstruktorem, každou lze změnit sdíleným API akcí:
popisek *Náhled*, ikona `computer-desktop`, barva `gray`, slide-over široký `4xl`
s lepicí hlavičkou a tlačítkem *Zavřít*.

`<x-wire::record-preview>` / `new RecordPreview(...)` bere stejná nastavení jako
pojmenované argumenty:

| Prop | Typ | Výchozí |
| --- | --- | --- |
| `url` | `?string` | `null` — nevykreslí nic |
| `devices` | `array<string\|PreviewDevice>` | `['desktop', 'tablet', 'mobile']` |
| `device` | `string\|PreviewDevice\|null` | první z `devices` |
| `sandbox` | `?string` | `RecordPreview::DEFAULT_SANDBOX` |
| `referrer-policy` | `string` | `'no-referrer'` |
| `title` | `?string` | *Náhled záznamu* |
| `height` | `string` | `'75vh'` |
| `refresh-on` | `string\|array\|null` | `'save'` |
| `new-tab-link` | `bool` | `true` |

Jména hooků pro stylování bez publikování view: `record-preview`,
`record-preview-toolbar`, `record-preview-device`, `record-preview-reload`,
`record-preview-open`, `record-preview-frame` a `panels-record-preview` pro sekci
na stránce.

## Související

- [Modaly akcí](modals.md) — slide-over a `modalContent()`, na kterém stojí
- [Stránky](../../panels/pages.md#nahled-zaznamu) — náhled pod formulářem stránky záznamu
- [Životní cyklus uložení](../../forms/save-lifecycle.md) — uložení, po kterém se náhled obnoví
- [Blade komponenty](../foundation/blade-components.md) — ostatní tagy `<x-wire::*>`
