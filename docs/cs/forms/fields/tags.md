---
summary: Volné štítky potvrzované Enterem nebo čárkou, s návrhy, limity a relačním režimem.
---

# Tags

Volný tag input. Uživatel napíše text a potvrdí ho jako chip stisknutím Enter nebo čárky. Podporuje předdefinované návrhy, limity a režim relace.

```php
use NyonCode\WireForms\Components\Tags;
```

## Základní použití

```php
Tags::make('labels')
```

Stav je pole řetězců: `['php', 'laravel', 'vue']`.

## S návrhy

```php
Tags::make('skills')
    ->suggestions(['PHP', 'Laravel', 'Vue', 'React', 'TypeScript'])
```

Při `allowNew(false)` lze vybrat jen návrhy:

```php
Tags::make('category')
    ->suggestions(fn () => Category::pluck('name')->toArray())
    ->allowNew(false)
```

## Limity

```php
Tags::make('tags')
    ->minItems(1)
    ->maxItems(5)
```

## Rozdělovací klávesy

Ve výchozím stavu Enter a čárka potvrdí tag. V případě potřeby přepište:

```php
Tags::make('tags')
    ->splitKeys(['Enter', ' '])   // mezerou oddělené tagy
```

## Relace

```php
Tags::make('tags')
    ->relationship('tags', 'name')   // many-to-many
```

Navázané na `belongsToMany` jsou chipy tituly souvisejících řádků a název pole
není sloupec rodiče:

- **Ve formuláři pro úpravu** se chipy načtou ze záznamu — `name` každého řádku,
  který relace drží — pokud do pole nebylo naplněno nic jiného.
- **Při uložení**, až po zápisu samotného záznamu (aby nový záznam měl klíč), se
  relace synchronizuje na chipy: titul, který odpovídá řádku, ten řádek připojí,
  odebraný chip svůj řádek odpojí a titul bez řádku na souvisejícím modelu jeden
  vytvoří, `['name' => $title]`.
- **`allowNew(false)` seznam uzavře.** Titul bez řádku se pak vynechá místo
  vytvoření, takže připojit jde jen existující řádky.

```php
Tags::make('tags')
    ->relationship('tags', 'name')
    ->suggestions(fn () => Tag::pluck('name')->all())
    ->allowNew(false)   // jen připojit existující tagy, nikdy žádný nevytvořit
```

Synchronizace běží uvnitř transakce uložení, takže se commitne nebo vrátí spolu
se záznamem. Pole `Tags` bez `relationship()` je sloupec jako dřív: jeho pole se
zapíše do rodiče jako každá jiná hodnota.

## Metody

| Metoda | Typ | Popis |
|--------|------|-------------|
| `suggestions(array\|Closure)` | array | Předdefinované hodnoty zobrazené jako autocomplete |
| `splitKeys(array)` | array | Klávesy, které potvrdí input (výchozí `['Enter', ',']`) |
| `minItems(int\|null)` | int | Minimální počet tagů |
| `maxItems(int\|null)` | int | Maximální počet tagů |
| `allowNew(bool)` | bool | Povolit tagy, které nejsou v návrzích (výchozí `true`) |
| `allowDuplicates(bool)` | bool | Povolit stejný tag dvakrát (výchozí `false`) |
| `relationship(?string, ?string)` | — | Název many-to-many relace a title atribut |
| `placeholder(string\|Closure)` | string | Placeholder inputu |
| `disabled(bool\|Closure)` | bool | Znepřístupnit input |
| `readOnly(bool\|Closure)` | bool | Read-only režim |
| `live()` | — | Spustit Livewire update po každé změně tagu |

Popisek, hint, tooltip a další sdílené metody viz [Společné API pole](index.md#spolecne-api-pole).
