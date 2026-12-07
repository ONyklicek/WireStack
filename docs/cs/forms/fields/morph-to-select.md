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

<a id="what-is-accepted"></a>
## Co se přijme

Obě hodnoty se vracejí z prohlížeče, takže se dvojice validuje jako hodnota
každého jiného pole — jako pravidla na jejích dvou vlastních klíčích
(`commentable_type`, `commentable_id`), kdykoli se formulář validuje, nejen při
uložení:

- typ musí být jeden z deklarovaných `types()`;
- id musí být záznam, který vrací dotaz daného typu, se zúžením
  `modifyOptionsQueryUsing()` toho typu;
- obě, nebo žádná: polovina dvojice — typ bez záznamu — selže na chybějící
  polovině a prázdná dvojice (obě hodnoty prázdné) relaci vyčistí. `required()`
  udělá povinnými obě poloviny.

Chyba se zobrazí pod polem. Uložení dvojici zkontroluje ještě jednou, dřív než
se zapíše kterýkoli sloupec. Bez toho by podvržený request mohl relaci nasměrovat
na libovolnou třídu modelu a libovolný řádek.

```php
MorphToSelect::make('commentable')
    ->types([
        Type::make(Post::class)
            ->titleAttribute('title')
            ->modifyOptionsQueryUsing(fn ($query) => $query->where('published', true)),
    ])
```

Id nepublikovaného příspěvku se tu odmítne, přestože je to `Post`. Skrytý nebo
disabled `MorphToSelect` nezapíše ani jeden sloupec.

`titleAttribute()` a `modifyOptionsQueryUsing()` na `Type` jsou tytéž metody se
stejným významem jako na [`BelongsToSelect`](belongs-to-select.md) a
[`Tags`](tags.md). Záznamy všech typů se vypisují při vykreslení pole, takže
velké tabulky držte zúžené.

## Kdy ho použít

`MorphToSelect` použijte, když:

- model používá relaci `morphTo`
- uživatelé musí vybrat cílový typ i cílový záznam
- prostý `Select` by skryl příliš mnoho kontextu

## Související dokumentace

- [BelongsToSelect](belongs-to-select.md)
- [Select](select.md)
- [Přehled formulářů](../overview.md)
