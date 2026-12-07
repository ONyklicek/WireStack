---
summary: Tlačítko z design systému uvnitř formuláře, které na serveru spustí closure — podporovaná alternativa ručně psaného markupu.
---

# Button

Interaktivní tlačítko stylované design-systémem, které spouští closuru na serveru — podporovaná
alternativa k ručnímu psaní `<button>` uvnitř pole [Html](html.md) (které vykresluje raw markup
a obchází paletu).

```php
use NyonCode\WireForms\Components\Button;
```

## Základní použití

Closura `action()` běží s reaktivními accessory `$get` / `$set` / `$state` formuláře, takže
tlačítko může číst a zapisovat jiná pole:

```php
TextInput::make('title')->label('Title'),
Button::make('generate_slug')
    ->label('Generate slug')
    ->icon('outline:sparkles')
    ->action(fn ($get, $set) => $set('slug', Str::slug((string) $get('title')))),
Button::make('verify')
    ->label('Verify now')
    ->icon('outline:check', 'after')
    ->color('success')
    ->action(fn () => $this->verify()),
```

<!-- preview: field-button -->

## Vzhled

Prezentace je delegována na interní `Action`, takže tlačítko sdílí přesně stejné stylování a paletu
barev jako akce tabulky a modalu:

```php
Button::make('verify')
    ->label('Verify now')
    ->icon('outline:check', 'after')  // pozice ikony: 'before' (výchozí) nebo 'after'
    ->color('success')                   // libovolná barva palety
    ->size('lg')                         // 'xs' | 'sm' | 'md' | 'lg'
    ->outlined()
```

| Metoda | Účel |
|--------|---------|
| `label(string\|Closure)` | Text tlačítka |
| `icon(string, ?position)` | Přední (`'before'`) nebo koncová (`'after'`) ikona |
| `color(string\|Color\|Closure)` | Barva palety |
| `size(string)` | `xs` / `sm` / `md` / `lg` |
| `outlined(bool)` | Outlined místo solid |
| `action(Closure)` | Server callback, dostane `$get` / `$set` / `$state` / `$component` |

## Poznámky

- Tlačítko dispatchuje přes stejný endpoint `callFieldAction()` jako field
  [affix akce](../reactive-fields.md#field-akce-a-tlacitka); funguje v samostatném
  `WithForms` formuláři i uvnitř action modalu tabulky.
- Button není součástí stavu formuláře a nepřidává žádnou validaci — je to spouštěč, ne input.
- Respektuje `disabled()` a `visible()` jako jakékoli jiné pole.

Sdílené metody viz [Společné API pole](index.md#spolecne-api-pole).
