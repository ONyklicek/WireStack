---
summary: Pole pro kód s neproporcionálním písmem, čísly řádků a odsazováním tabulátorem — ukládá prostý text a neveze žádnou knihovnu editoru.
---

# CodeEditor

Editor kódu s monospace stylováním, čísly řádků a odsazením klávesou Tab. Bez externích závislostí — ukládá prostý text.

```php
use NyonCode\WireForms\Components\CodeEditor;
```

## Základní použití

```php
CodeEditor::make('snippet')
    ->label('Snippet')
    ->helperText('Tab indents by four spaces instead of leaving the field.')
    ->language('php')
    ->withLineNumbers()
```

<!-- preview: field-code-editor -->

## Konfigurace

```php
CodeEditor::make('config')
    ->language('json')
    ->minHeight(300)
    ->withLineNumbers()
    ->maxLength(10000)
```

## Bez čísel řádků

```php
CodeEditor::make('query')
    ->language('sql')
    ->withLineNumbers(false)
```

<!-- preview: field-code-no-lines -->

## Podporované jazykové popisky

Volání `language()` je **jen pro zobrazení** (ukázané v hlavičkové liště). Přijímá se libovolný řetězec:

```php
->language('php')
->language('javascript')
->language('json')
->language('sql')
->language('yaml')
->language('bash')
->language('plaintext')   // výchozí
```

Plné zvýrazňování syntaxe vyžaduje integraci externí knihovny (např. CodeMirror nebo Monaco) do JS buildu aplikace.

## Metody

| Metoda | Typ | Popis |
|--------|------|-------------|
| `language(string)` | string | Jazykový popisek zobrazený v hlavičce (výchozí `'plaintext'`) |
| `minHeight(int)` | int | Minimální výška editoru v pixelech (výchozí `200`) |
| `withLineNumbers(bool)` | bool | Zobrazit sloupec s čísly řádků (výchozí `true`) |
| `maxLength(int\|Closure\|null)` | int | Maximální počet znaků, vynucený na serveru |
| `minLength(int\|Closure\|null)` | int | Minimální počet znaků, vynucený na serveru |
| `placeholder(string\|Closure)` | string | Placeholder textarey |
| `disabled(bool\|Closure)` | bool | Znepřístupnit editor |
| `readOnly(bool\|Closure)` | bool | Read-only režim |
| `required()` | — | Označit jako povinné |
| `live()` | — | Spustit Livewire update při každém stisku klávesy |
| `debounce(int)` | ms | Debounce prodleva pro `live()` |

Popisek, hint, tooltip a další sdílené metody viz [Společné API pole](index.md#spolecne-api-pole).
