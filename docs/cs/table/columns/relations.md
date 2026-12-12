---
order: 21
summary: Tečková notace přes relace, agregace, pivoty a morfy — a joiny, eager loady a poddotazy, na které se změní.
---

# Cesty relací a tečková notace

Názvy sloupců podporují hlubokou tečkovou notaci pro relace, agregáty, pivoty a morphy. Core parser Relation AST automaticky určuje JOINy, eager loady a podotázky.

## Jednoduchá relace

```php
TextColumn::make('author.name')       // belongsTo nebo hasOne
TextColumn::make('category.title')
```

## Vnořené relace

```php
TextColumn::make('author.country.name')        // 3 úrovně hluboko
TextColumn::make('order.customer.company.name') // 4 úrovně hluboko
```

## Agregáty

Rollup přes relaci se deklaruje jednou z agregačních metod. Přidá do dotazu
tabulky poddotaz `withCount` / `withSum` / … a sloupec čte atribut, který Eloquent
zapíše — `{relace}_{funkce}[_{sloupec}]`; když se sloupec jmenuje stejně, řazení i
export pracují se stejnou hodnotou. Tečkový název jako `orders.count` agregát
není: čte se jako atribut relace.

```php
TextColumn::make('orders_count')->counts('orders')                   // withCount
TextColumn::make('items_sum_amount')->sums('items', 'amount')        // withSum
TextColumn::make('ratings_avg_score')->averages('ratings', 'score')  // withAvg
TextColumn::make('bids_min_amount')->mins('bids', 'amount')          // withMin
TextColumn::make('bids_max_amount')->maxes('bids', 'amount')         // withMax
```

Název sloupce se od agregačního atributu lišit smí; rollup se i tak čte z
atributu. Metody:

```php
->counts(string $relationship): static
->sums(string $relationship, string $column): static
->averages(string $relationship, string $column): static
->mins(string $relationship, string $column): static
->maxes(string $relationship, string $column): static
->isAggregate(): bool
->getAggregateFunction(): ?string
->getAggregateRelation(): ?string
->getAggregateColumn(): ?string
->getAggregateAttribute(): ?string
```

Konvence atributu je `{relationship}_{function}` pro počty a
`{relationship}_{function}_{column}` pro ostatní agregáty. Například
`sums('orders', 'total')` čte `orders_sum_total`. Tyto metody deklarují hodnoty
rollupu pro každý záznam; agregace v patičce se nastavuje zvlášť přes
`summarize()`. Viz [Souhrny](../summaries.md).

**Agregát je nad relací samotného modelu.** Vybírá se a řadí přes `withCount()` /
`withSum()`, které berou jednu relaci modelu, takže podle agregátu za vnořenou
cestou lze filtrovat, ale ne ho vybrat ani podle něj řadit. Takový sloupec nebo
řazení podle něj vyhodí `InvalidRelationPathException` už při plánování dotazu.
Dřív se prefix tiše zahodil a pod stejným jménem se agregovala jiná relace.

```php
TextColumn::make('company.users->count()')     // vyhodí výjimku: vnořený agregát
TextColumn::make('colleagues->count()')        // hasManyThrough na modelu
```

Filtr podle vnořeného agregátu si drží celou cestu: `company.users->count()`
ve filtru počítá uživatele firmy.

## Pivot data

```php
TextColumn::make('tags.pivot.sort_order')
TextColumn::make('roles.pivot.assigned_at')->dateTime()
```

## Morph relace

```php
TextColumn::make('commentable.title')          // polymorfní
```

Filtr přes `MorphTo` se uplatní, nepřeskočí: segment se omezí přes
`whereHasMorph()` napříč všemi typy, na které tabulka skutečně ukazuje, takže
filtr na `commentable.title` nechá řádky, jejichž commentable — příspěvek,
video — má ten titulek. Segment cesty, který není relací, kterou model umí
vyřešit (taková metoda neexistuje, není to relace, nebo vyhodí výjimku), vyhodí
`InvalidRelationPathException`, místo aby se zahodil: zahozený segment nechával
filtr ukazovat jako aktivní nad každým řádkem.

## Eager loading hodnot z closure

Query planner odvodí relace z cesty sloupce, například `company.name`. Neumí
prohlédnout closure použitou v `displayUsing()`, `actionUrl()` nebo callbacku
barvy. Relace používané pouze uvnitř takových closures deklarujte, abyste se
vyhnuli línému načtení na každém řádku:

```php
TextColumn::make('company')
    ->displayUsing(fn ($state, $record) => $record->company->name)
    ->loadRelations('company');
```

```php
->loadRelations(string|array $relations): static
->getEagerLoadRelations(): array
```

`loadRelations()` přijímá jeden název relace nebo seznam. Opakovaná volání názvy
sloučí a deduplikují. Je potřeba jen pro relace skryté uvnitř closures; relace
pojmenované tečkovou cestou sloupce se odvozují automaticky.

## Řazení a filtrování podle singulární relace

Singulární relace — `belongsTo`, `hasOne` (včetně `latestOfMany()` / `ofMany()`)
nebo `hasOneThrough` — se dá řadit i filtrovat v SQL. Každá z těch operací to
dělá tak, aby nezměnila, které řádky tabulka vypíše:

- **Řazení čte jednu hodnotu na řádek** korelovanou podotázkou sestavenou ze
  samotné relace, takže řadí podle toho, co relace znamená: její vlastní
  `where()`, global scopes related modelu i volbu „jeden z mnoha“. Vnořené
  řetězce se vnořují (`company.country.name` → podotázka v podotázce).
- **Filtr je kontrola existence** — `whereHas()`, stejná podmínka, jakou by
  napsal Eloquent.

```php
// Řazení: označ relační sloupec jako sortable.
TextColumn::make('company.name')->sortable();
TextColumn::make('latestPayment.amount')->sortable();   // hasOne ->latestOfMany() [tl! focus]

// Filtrování: SelectFilter podporuje tečkovou cestu přímo ve jméně.
SelectFilter::make('company.name')
    ->options(['Acme' => 'Acme', 'Globex' => 'Globex']);

// Ekvivalent, pokud chceš mít klíč stavu filtru plochý ('company') a přitom
// cílit na relační sloupec:
SelectFilter::make('company')
    ->column('company.name')
    ->options(['Acme' => 'Acme', 'Globex' => 'Globex']);
```

Obojí dohromady se přeloží na:

```sql
select "users".*
from "users"
where exists (select * from "companies"
              where "users"."company_id" = "companies"."id" and "companies"."name" = ?)  -- filtr
order by (select "companies"."name" from "companies"
          where "users"."company_id" = "companies"."id" limit 1) asc                      -- řazení
```

Řazení nic nejoinuje, a o to jde. Join se vezl v každém `COUNT` a agregaci nad
stejnou query — v celkovém počtu stránkování i v součtech patičky — a u `hasOne`,
který je ve skutečnosti jedním z mnoha (`latestOfMany()` nebo víc řádků na cizím
klíči), vypsal rodiče jednou za každý related řádek, tolikrát ho započítal
a tolikrát sečetl. Podotázka čte právě jednu hodnotu a `COUNT` ji zahodí spolu
se zbytkem `ORDER BY`.

To-many relace — `hasMany`, `belongsToMany`, `hasManyThrough`, `morphMany` — a morph
cíle se pro zobrazení načítají eager loadem a řadit se podle nich **nedá** (jeden
řádek má hodnot mnoho). Filtr na ně se uplatní jako kontrola existence
(`whereHas()`, u `MorphTo` `whereHasMorph()`).

### Scopes a constraints relace (vč. soft delete)

Řazení a filtr jdou přes samotnou relaci, takže vidí totéž co Eloquentova
relační query. **Hledání** v relačním sloupci je jediné místo, kde se singulární
relace pořád joinuje, a přijoinovaná strana odpovídá témuž. Relace
nesoucí jakýkoli constraint — **global scopes** modelu (`SoftDeletes`, tenancy,
published/active flag, cokoli přes `addGlobalScope()`) **nebo** constraints
deklarované přímo na metodě relace (`belongsTo(...)->where('active', true)`) — se
přijoinuje jako scoped subquery:

```sql
left join (
  select * from "companies"
  where "companies"."deleted_at" is null       -- SoftDeletes global scope
    and "companies"."active" = ?               -- ->where(...) na relaci
) as "users_company" on "users"."company_id" = "users_company"."id"
```

`LEFT JOIN` zůstává `LEFT JOINem`: rodič, jehož related řádek je scopem odfiltrován,
se pořád zobrazí — related hodnota se bere jako prázdná (řadí/filtruje se jako
`NULL`). U `hasOneThrough` se scopuje mezitabulka i cílový model. Relace bez scopes
a constraints si drží prostý přímý join na tabulku.

> Meze: constraints na metodě relace platí pro `belongsTo`/`hasOne`, ale ne pro
> `hasOneThrough` (tam se aplikují jen global scopes jeho modelů). Constraint musí
> být samostatný — korelovaný na rodičovský řádek
> (`whereColumn('companies.x', 'users.y')`) se jako subquery vyjádřit nedá.
> `morphOne` se přes join nescopuje (načítá se pro zobrazení eager loadem).

## Jak to funguje

1. `RelationPath::parse('author.country.name')` vyprodukuje `[RelationSegment('author'), RelationSegment('country'), ColumnSegment('name')]`
2. `QueryPlanner` postaví `RelationGraph` určující optimální strategii přístupu
3. Singulární `belongsTo` / `hasOne` / `hasOneThrough` relace → řazení korelovanou podotázkou, filtr přes `whereHas()`, hledání přes LEFT JOIN (`hasOneThrough` joinuje přes mezitabulku)
4. HasMany/belongsToMany/hasManyThrough/morphMany → eager load (jen zobrazení)
5. Agregáty → `withCount()` / `withSum()` podotázky
6. Pivot → JOIN mezitabulky
