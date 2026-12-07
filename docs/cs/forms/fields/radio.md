---
summary: Jedna volba z malé sady, vykreslená jako tlačítka, karty nebo prosté radiobuttony.
---

# Radio

Skupina radio tlačítek pro výběr jedné možnosti.

```php
use NyonCode\WireForms\Components\Radio;
```

## Použití

```php
Radio::make('priority')
    ->options([
        'low' => 'Low',
        'medium' => 'Medium',
        'high' => 'High',
    ])
```

## Dynamické možnosti

```php
Radio::make('plan')
    ->options(fn () => Plan::active()->pluck('name', 'slug')->toArray())
```

<a id="enum-options"></a>
## Možnosti z enumu

Předejte třídu PHP enumu pro rozvinutí jeho case na možnosti `value => label`. Popisky pocházejí z
`getLabel()`, když enum implementuje `Foundation\Contracts\Enum\HasLabel`, jinak se
z názvu case udělá headline. Pole je také automaticky omezeno na hodnoty enumu pravidlem `in:`
— a kontrolují se i možnosti z closure, znovu vyhodnocené při odeslání. Pořadí kontrol
a `allowAnyValue()`, kterým se kontrola vypíná, viz [Select › Validace](select.md#validace).

```php
Radio::make('status')->options(Status::class)
```

Když enum také implementuje `Foundation\Contracts\Enum\HasIcon` nebo
`Foundation\Contracts\Enum\HasColor`, ikona **i** akcentová barva každého case se vyzvednou
automaticky z `->options(Enum::class)` — žádné volání `->icons()` / `->colors()` není potřeba.
Explicitní `->icons()` / `->colors()` položky stále vyhrají nad těmi odvozenými z enumu.

```php
enum Plan: string implements HasLabel, HasIcon, HasColor
{
    case Free = 'free';
    case Pro = 'pro';

    public function getLabel(): ?string { /* … */ }
    public function getIcon(): string|Icon|null
    {
        return match ($this) {
            self::Free => Icon::gift,
            self::Pro => Icon::star,
        };
    }
    public function getColor(): string|Color|null
    {
        return match ($this) {
            self::Free => Color::Gray,
            self::Pro => Color::Success,
        };
    }
}

// Ikony + barvy jednotlivých možností pocházejí obojí rovnou z enumu:
Radio::make('plan')->options(Plan::class)->cards();
```

## Popisy

```php
Radio::make('plan')
    ->options([
        'free' => 'Free',
        'pro'  => 'Professional',
    ])
    ->descriptions([
        'free' => 'Limited features, no support',
        'pro'  => 'All features, priority support',
    ])
```

<!-- preview: field-radio-descriptions -->

Dynamické popisy:

```php
Radio::make('plan')
    ->options(fn () => Plan::pluck('name', 'slug')->toArray())
    ->descriptions(fn () => Plan::pluck('description', 'slug')->toArray())
```

## Inline layout

```php
Radio::make('size')
    ->options(['s' => 'S', 'm' => 'M', 'l' => 'L'])
    ->inline()
```

<!-- preview: field-radio-inline -->

## Kartová varianta

`->cards()` vykreslí každou možnost jako vybíratelnou kartu (styl FluxUI). Karty se skládají
svisle ve výchozím stavu; přidejte `->inline()` pro vodorovnou řadu.

```php
Radio::make('plan')
    ->options(['free' => 'Free', 'pro' => 'Pro', 'team' => 'Team'])
    ->descriptions([
        'free' => 'For personal projects.',
        'pro'  => 'For growing teams.',
        'team' => 'Advanced controls & SSO.',
    ])
    ->cards()
```

### Karty s ikonami

Poskytněte mapu `value => icon` (nebo nechte `HasIcon` enum je dodat automaticky — viz
[Možnosti z enumu](#moznosti-z-enumu)).

```php
Radio::make('plan')
    ->label('Billing plan')
    ->helperText('Switch plans at any time.')
    ->options(['free' => 'Free', 'pro' => 'Pro', 'team' => 'Team'])
    ->descriptions([
        'free' => 'For personal projects and quick trials.',
        'pro' => 'For growing teams that need more room.',
        'team' => 'Advanced controls, SSO, and audit logs.',
    ])
    ->icons(['free' => 'gift', 'pro' => 'star', 'team' => 'user-group'])   // [tl! focus]
    ->cards()
```

<!-- preview: field-radio -->

### Karty bez indikátorů

Skrýt radio tečku na každé kartě — výběr je ukázán jen zvýrazněným ohraničením.

```php
Radio::make('plan')
    ->options(['free' => 'Free', 'pro' => 'Pro', 'team' => 'Team'])
    ->cards()
    ->hideIndicator()
```

<!-- preview: field-radio-no-indicator -->

## Segmentovaná varianta

Na úzkých obrazovkách se segmenty roztáhnou rovnoměrně přes celou dráhu (zalamující
řádky zůstávají full-width); od breakpointu `sm` nahoru si ovladač drží svou
vnitřní šířku.

`->segmented()` vykreslí kompaktní segmentovaný ovladač — pilulkové zvýraznění klouže po
sdílené dráze. Ikony jsou podporovány i zde.

```php
Radio::make('range')
    ->label('Date range')
    ->helperText('Pick the reporting window.')
    ->options(['day' => 'Day', 'week' => 'Week', 'month' => 'Month'])
    ->icons(['day' => 'sun', 'week' => 'calendar-days', 'month' => 'calendar'])
    ->segmented()
```

<!-- preview: field-radio-segmented -->

## Tlačítková varianta

`->buttons()` vykreslí každou možnost jako samostatné tlačítko; vybrané je vyplněné
primary barvou. Tlačítka se skládají svisle ve výchozím stavu — přidejte `->inline()` pro řadu.

```php
Radio::make('alignment')
    ->label('Text alignment')
    ->helperText('Choose how the block is aligned.')
    ->options(['left' => 'Left', 'center' => 'Center', 'right' => 'Right'])
    ->icons(['left' => 'bars-3-bottom-left', 'center' => 'bars-3', 'right' => 'bars-3-bottom-right'])
    ->buttons()
    ->inline()   // vedle sebe; vynechejte pro svislý stack
```

<!-- preview: field-radio-buttons -->

> Ikony fungují v **každé** variantě — výchozí seznam, `cards`, `segmented` a `buttons` —
> ať nastavené přes `->icons([...])` nebo odvozené z `HasIcon` enumu.

## Velikost

Tlačítkové varianty (`segmented`, `buttons`) přijímají velikost přes sdílené `HasSize`
API: `->size('xs'|'sm'|'md'|'lg')` nebo zkratky `->sm()`, `->md()`, `->lg()` (výchozí `md`).
Padding, velikost písma a ikony možností se škálují společně.

```php
Radio::make('size_sm')->label('Small')->options(['a' => 'Left', 'b' => 'Center', 'c' => 'Right'])
    ->icons(['a' => 'bars-3-bottom-left', 'b' => 'bars-3', 'c' => 'bars-3-bottom-right'])
    ->buttons()->inline()->sm(),
Radio::make('size_md')->label('Medium')->options(['a' => 'Left', 'b' => 'Center', 'c' => 'Right'])
    ->icons(['a' => 'bars-3-bottom-left', 'b' => 'bars-3', 'c' => 'bars-3-bottom-right'])
    ->buttons()->inline()->md(),
Radio::make('size_lg')->label('Large')->options(['a' => 'Left', 'b' => 'Center', 'c' => 'Right'])
    ->icons(['a' => 'bars-3-bottom-left', 'b' => 'bars-3', 'c' => 'bars-3-bottom-right'])
    ->buttons()->inline()->lg(),
```

<!-- preview: field-radio-sizes -->

## Barva

Zabarvěte vybranou možnost pomocí `->color()` (nebo `Color` enumu). Aplikuje se na **každou**
variantu — nativní radio akcent, segmentovaný popisek, výplň tlačítek a
ohraničení/prstenec/ikonu/indikátor karty. Výchozí je `primary`.

```php
Radio::make('priority')
    ->label('Priority')
    ->helperText('Sets the order on the support queue.')
    ->options(['low' => 'Low', 'normal' => 'Normal', 'high' => 'High'])
    ->icons(['low' => 'arrow-down', 'normal' => 'minus', 'high' => 'arrow-up'])
    ->cards()
    ->inline()
    ->color('danger')
```

<!-- preview: field-radio-color -->

Enum se zapisuje stejně:

```php
use NyonCode\WireCore\Foundation\Colors\Color;

Radio::make('align')->options([...])->buttons()->color(Color::Danger);
```

Podporované barvy: kompletní Tailwind paleta — sémantické role (`primary`, `success`, `danger`, `warning`, `info`, `gray`), každá surová rodina odstínů (`blue`, `green`, `red`, `yellow`, `cyan`, `slate`, `zinc`, `neutral`, `stone`, `orange`, `lime`, `teal`, `sky`, `indigo`, `violet`, `purple`, `fuchsia`, `pink`, `rose`) a adaptivní achromatické krajní body (`white`, `black`). Literal odstíny jsou odlišné od sémantických rolí — `blue` ≠ `primary`, `green` ≠ `success`, `yellow` ≠ `warning`.

### Barvy jednotlivých možností

Dejte každé možnosti vlastní akcent pomocí `->colors([value => color])`, nebo nechte `HasColor` enum
je dodat z `->options(Enum::class)` (viz [Možnosti z enumu](#moznosti-z-enumu)). Barva jednotlivé možnosti
vyhrává nad skupinovým `->color()`; možnosti bez ní na něj spadnou.

```php
Radio::make('priority')
    ->options(['low' => 'Low', 'normal' => 'Normal', 'high' => 'High'])
    ->colors(['low' => 'gray', 'normal' => 'info', 'high' => 'danger'])
    ->cards()
```

<!-- preview: field-radio-option-colors -->

## Boolean

```php
Radio::make('newsletter')
    ->boolean()      // Yes/No options (používá překladové klíče wire-forms::fields.yes / no)

Radio::make('consent')
    ->boolean(trueLabel: 'Souhlasím', falseLabel: 'Nesouhlasím')
```

<!-- preview: field-radio-boolean -->

Možnosti jsou `1` a `0` a validací projdou jen ony. Signatura —
`boolean(bool $condition = true, ?string $trueLabel = null, ?string $falseLabel = null)` —
je stejná na [`Select`](select.md#boolean-select).

## Zakázané možnosti

```php
Radio::make('plan')
    ->options(['free' => 'Free', 'pro' => 'Pro', 'legacy' => 'Legacy'])
    ->disabledOptions(['legacy'])     // zobrazená, nevybíratelná, při odeslání odmítnutá
```

Každá varianta vykreslí vstup zakázané možnosti jako disabled. Odeslaná zakázaná
možnost neprojde validací, pokud ji záznam už nemá — formulář úpravy si ponechá
uloženou hodnotu, na kterou uživatel nesáhl. Stejná metoda jako na
[`Select`](select.md#zakazane-moznosti) a [`CheckboxList`](checkbox-list.md).

## Live aktualizace

```php
Radio::make('delivery_method')
    ->options([...])
    ->live()    // překreslí formulář při každé změně
```

## Metody

| Metoda | Typ | Popis |
|--------|------|-------------|
| `options(array\|string\|Closure)` | array | Seznam možností nebo třída enumu (`value => label`) |
| `descriptions(array\|Closure)` | array | Popisný text pro každou možnost (`value => description`) |
| `icons(array\|Closure)` | array | Ikony pro každou možnost (`value => icon`); automaticky odvozené z `HasIcon` enumu |
| `cards(bool)` | bool | Vykreslit možnosti jako vybíratelné karty |
| `segmented(bool)` | bool | Vykreslit možnosti jako segmentovaný ovladač (pilulka nad dráhou) |
| `buttons(bool)` | bool | Vykreslit možnosti jako samostatná tlačítka (vybrané vyplněné) |
| `size(string)` / `sm()` / `md()` / `lg()` | string | Velikost variant `segmented`/`buttons` (`xs`/`sm`/`md`/`lg`, výchozí `md`) |
| `color(string\|Color)` | string | Skupinová akcentová barva vybrané možnosti, všechny varianty (výchozí `primary`) |
| `colors(array\|Closure)` | array | Akcentové barvy pro každou možnost (`value => color`); automaticky odvozené z `HasColor` enumu |
| `indicator(bool)` | bool | Přepnout radio tečku na kartách (výchozí `true`) |
| `hideIndicator()` | — | Skrýt radio tečku na kartách |
| `inline(bool)` | bool | Zobrazit možnosti vodorovně (řada karet/tlačítek při kombinaci s `cards()`/`buttons()`) |
| `boolean(bool $condition = true, ?string $trueLabel = null, ?string $falseLabel = null)` | — | Zkratka pro Yes/No radio skupinu (`1` / `0`) |
| `disabledOptions(array\|Closure)` | array | Klíče možností vykreslené jako zakázané a odmítnuté při odeslání |
| `allowAnyValue(bool $condition = true)` | bool | Přijmout jakoukoli odeslanou hodnotu, nejen nabízenou (výchozí: `false`) |
| `default(mixed\|Closure)` | mixed | Předvybraná hodnota |
| `disabled(bool\|Closure)` | bool | Znepřístupnit všechna radio tlačítka |
| `required()` | — | Označit jako povinné |
| `live()` | — | Spustit Livewire update při změně |

Popisek, hint, tooltip a další sdílené metody viz [Společné API pole](index.md#spolecne-api-pole).
