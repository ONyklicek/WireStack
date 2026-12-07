---
summary: "Polymorfní vztah jako dva selecty: nejdřív typ, pak záznam uvnitř něj."
---

# MorphToSelect

`MorphToSelect` vykresluje selektor typu plus selektor záznamu pro polymorfní relace.

## Základní použití

```php
use App\Models\Document;
use App\Models\Task;
use NyonCode\WireForms\Components\MorphToSelect;
use NyonCode\WireForms\Components\MorphToSelect\Type;

MorphToSelect::make('subject')
    ->label('Related record')
    ->helperText('The record list follows the type.')
    ->types([                                                            // [tl! focus:start]
        Type::make(Task::class)->titleAttribute('title')->label('Tasks'),
        Type::make(Document::class)->titleAttribute('title')->label('Documents'),
    ])                                                                   // [tl! focus:end]
```

<!-- preview: field-morph-to-select -->

To se hodí, když může pole formuláře mířit na více než jeden typ modelu.

## Jak se ukládá stav

Ve výchozím stavu komponenta zapisuje dvě hodnoty:

- `subject_type`
- `subject_id`

Suffixy můžete přizpůsobit, pokud vaše schéma používá jiné názvy sloupců.

```php
MorphToSelect::make('subject')
    ->typeColumnSuffix('_model')
    ->idColumnSuffix('_key')
```

## Kdy ho použít

`MorphToSelect` použijte, když:

- model používá relaci `morphTo`
- uživatelé musí vybrat cílový typ i cílový záznam
- prostý `Select` by skryl příliš mnoho kontextu

## Související dokumentace

- [BelongsToSelect](belongs-to-select.md)
- [Select](select.md)
- [Přehled formulářů](../overview.md)
