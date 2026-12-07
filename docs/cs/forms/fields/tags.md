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
    ->label('Skills')
    ->helperText('Type and press Enter to add a tag.')
    ->suggestions(['PHP', 'Laravel', 'Vue', 'React', 'TypeScript'])
```

<!-- preview: field-tags -->

Při `allowNew(false)` lze vybrat jen návrhy — a server na ně drží i odeslané
chipy, takže tag dopsaný do requestu neprojde validací:

```php
Tags::make('category')
    ->suggestions(fn () => Category::pluck('name')->toArray())
    ->allowNew(false)
```

<a id="what-is-accepted"></a>
## Co se přijme

Chipy se vracejí z prohlížeče, takže je server kontroluje proti konfiguraci pole,
bez ohledu na to, co dovolil input:

- každý chip je řetězec nejvýš 255 znaků (`Tags::MAX_TAG_LENGTH`);
- žádný chip dvakrát, pokud není `allowDuplicates()` (pravidlo `distinct` na položkách);
- počet v mezích `minItems()` / `maxItems()`;
- s `allowNew(false)` jen návrh — nebo v režimu relace titul řádku, který vrátí
  zúžený dotaz na související model.

Chip, který neprojde, nese chybu na vlastním indexu (`tags.1`) a nic se neuloží.

## Limity

```php
Tags::make('tags')
    ->minItems(1)
    ->maxItems(5)
```

Input se na maximu zastaví a server vynucuje obě meze.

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
- **`allowNew(false)` seznam uzavře.** Titul bez řádku pak neprojde validací
  místo toho, aby se vytvořil, takže připojit jde jen existující řádky.
- **`modifyOptionsQueryUsing()` zužuje řádky**, stejná metoda jako na
  [`BelongsToSelect`](belongs-to-select.md#zuzene-moznosti). Připojí se jen řádek,
  který zúžený dotaz vrátí; titul, který existuje jen mimo zúžení (tag jiného
  tenanta), se bere jako nový — s `allowNew()` se vytvoří, bez něj se odmítne —
  a nikdy se nepřipojí.

```php
Tags::make('tags')
    ->relationship('tags', 'name')
    ->modifyOptionsQueryUsing(fn ($query) => $query->where('team_id', auth()->user()->team_id))
    ->suggestions(fn () => Tag::where('team_id', auth()->user()->team_id)->pluck('name')->all())
    ->allowNew(false)   // jen připojit existující tagy tohoto týmu, nikdy žádný nevytvořit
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
| `titleAttribute(?string)` | string | Samotný title atribut (totéž co druhý argument `relationship()`) |
| `modifyOptionsQueryUsing(?Closure)` | — | Zúžit související řádky: `fn (Builder $query) => Builder` |
| `placeholder(string\|Closure)` | string | Placeholder inputu |
| `disabled(bool\|Closure)` | bool | Znepřístupnit input |
| `readOnly(bool\|Closure)` | bool | Read-only režim |
| `live()` | — | Spustit Livewire update po každé změně tagu |

Popisek, hint, tooltip a další sdílené metody viz [Společné API pole](index.md#spolecne-api-pole).
