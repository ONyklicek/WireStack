---
summary: "Polymorfní vztah jako dva selecty: nejdřív typ, pak záznam uvnitř něj."
---

# MorphToSelect

`MorphToSelect` vykresluje selektor typu plus selektor záznamu pro polymorfní relace.

## Základní použití

```php
use App\Models\Post;
use App\Models\Video;
use NyonCode\WireForms\Components\MorphToSelect;
use NyonCode\WireForms\Components\MorphToSelect\Type;

MorphToSelect::make('commentable')
    ->types([
        Type::make(Post::class)->titleAttribute('title'),
        Type::make(Video::class)->titleAttribute('name'),
    ])
```

To se hodí, když může pole formuláře mířit na více než jeden typ modelu.

## Jak se ukládá stav

Ve výchozím stavu komponenta zapisuje dvě hodnoty:

- `commentable_type`
- `commentable_id`

Suffixy můžete přizpůsobit, pokud vaše schéma používá jiné názvy sloupců.

```php
MorphToSelect::make('subject')
    ->typeColumnSuffix('_model')
    ->idColumnSuffix('_key')
```

<a id="what-is-accepted"></a>
## Co se přijme

Obě hodnoty se vracejí z prohlížeče, takže se dvojice při uložení zkontroluje
proti tomu, co pole nabízí, dřív než se zapíše kterýkoli sloupec:

- typ musí být jeden z deklarovaných `types()`;
- id musí být záznam, který vrací dotaz daného typu, se zúžením
  `modifyOptionsQueryUsing()` toho typu.

Cokoli jiného shodí uložení validační chybou na selectu typu nebo id. Polovina
dvojice — typ bez záznamu — selže stejně a prázdná dvojice (obě hodnoty prázdné)
relaci vyčistí. Bez této kontroly by podvržený request mohl relaci nasměrovat na
libovolnou třídu modelu a libovolný řádek.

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

## Kdy ho použít

`MorphToSelect` použijte, když:

- model používá relaci `morphTo`
- uživatelé musí vybrat cílový typ i cílový záznam
- prostý `Select` by skryl příliš mnoho kontextu

## Související dokumentace

- [BelongsToSelect](belongs-to-select.md)
- [Select](select.md)
- [Přehled formulářů](../overview.md)
