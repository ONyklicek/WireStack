---
title: Strom
order: 47
summary: Záznamy pod rodiči — menu nebo strom stránek, uzly přetahované nahoru, dolů, dovnitř a ven, s pořadím mezi sourozenci a každým přesunem ověřeným na serveru.
---

# Tree

Strom ukazuje záznamy pod jejich rodiči — položky menu, stránky webu — a dovolí
je uživateli přeskládat: přetáhnout uzel nahoru nebo dolů mezi sourozenci,
přetáhnout ho stranou dovnitř uzlu nad ním nebo ven z rodiče, nebo totéž udělat
z klávesnice. Stejně jako [tabule](board.md) je to povrch deklarovaný jednou a
vykreslený komponentou, která ho hostí.

```php
use NyonCode\WireSortable\Tree\Tree;
```

## Jak to funguje

**Deklarace a hostitel jsou oddělené.** `Tree` říká, které záznamy jsou uzly,
který sloupec drží rodiče uzlu, který sloupec jeho místo mezi sourozenci a co
uzel ukazuje. `WithTree`, vložený do libovolné Livewire komponenty, ho vykreslí
a odpoví na přesun. Stránka se stromem je
[`Page`](../panels/pages.md#vlastni-stranka), která skládá `WithTree`.

**Data jsou ve výchozím stavu seznam sousednosti.** Každý záznam nese klíč svého
rodiče (`parent_id`, null pro kořen) a pozici mezi sourozenci (sloupec pořadí).
Pořadí je pro každý seznam sourozenců zvlášť, číslované `1..n`. Vnořená množina
(`_lft`/`_rgt`, jak ji vede kalnoy/nestedset) se připojí přes jediný kontrakt —
viz [Vnořené množiny](#vnorene-mnoziny).

**Strom přečte jeden dotaz; vykreslí se jen otevřené uzly.** Hloubka, výška a to,
zda má uzel potomky, jsou vlastnosti celého stromu, takže se každý záznam
`query()` stromu přečte jednou. Šetří se na HTML: potomci zavřeného uzlu se
nevykreslí vůbec. Otevřeno a zavřeno je stav komponenty (`$treeToggled`), takže
přepnutí je jedna cesta na server, a velký strom otevřený jen do prvních úrovní
přes `expandedDepth()` stojí řádky těch úrovní, ne všechny.

**Seznam je plochý.** Každý viditelný uzel je jedno `<li role="treeitem">`
s `aria-level`, `aria-posinset` a `aria-setsize`, uvnitř jednoho
`<ul role="tree">`. To je podoba vzoru ARIA tree, ze které čtečka obrazovky čte
úrovně, a to, co jednomu seznamu pro přetahování dovolí přesunout uzel napříč
úrovněmi.

**Přetažení končí rodičem a pozicí.** Prohlížeč posouvá uzel svisle jako každý
řaditelný seznam a čte, jak daleko byl přetažen stranou: jedna úroveň na
1,5rem, nikdy hlouběji než o jednu pod řádkem nad ním, nikdy mělčeji než řádek
pod ním a nikdy tak hluboko, aby vlastní potomci uzlu přesáhli `maxDepth()`.
Zástupný prvek tu úroveň ukazuje, zatímco se ukazatel pohybuje. Po puštění je
novým rodičem nejbližší řádek o úroveň výš a řádky na stejné úrovni mezi nimi
jsou sourozenci před ním. Otevření potomci uzlu cestují s ním.

<!-- preview: tree-dragging -->

**Klávesnice se drží vzoru ARIA tree.** Strom je jedna zastávka tabulátoru.
ArrowUp a ArrowDown posouvají fokus, Home a End skočí na první a poslední uzel,
ArrowRight otevře zavřený uzel nebo vstoupí do otevřeného, ArrowLeft zavře
otevřený uzel nebo přejde na rodiče a Enter otevře odkaz uzlu. Se Shiftem tytéž
šipky přesouvají uzel s fokusem: nahoru a dolů mezi sourozenci, doprava do
sourozence nad ním jako jeho poslední potomek, doleva ven z rodiče hned za něj.
Přesun z klávesnice posílá jen krok; kam dopadne, spočítá server z celého
stromu, takže potomci zavřeného uzlu se počítají stejně jako otevření. Fokus
zůstane na uzlu i po novém vykreslení.

**Každý přesun se ověří na serveru, v jedné transakci.** `WithTree` vyhledá uzel
i nového rodiče přes vlastní dotaz stromu (klíč, který by strom neukázal, je
odmítnut), zeptá se `canMoveTreeNode()` a předá přesun akci `MoveTreeNode`,
která přečte celý strom pod zámkem řádků a odmítne:

1. rodiče mimo dotaz stromu;
2. uzel, který už nemá rodiče, pod kterým ho prohlížeč vykreslil — mezitím ho
   přesunul jiný uživatel, takže se přesun odmítne místo toho, aby se použil na
   strom, který uživatel už nemá před sebou;
3. rodiče, který leží uvnitř uzlu — přesun by uzavřel smyčku a odpojil větev od
   kořene;
4. hloubku za `maxDepth()`, včetně nejhlubšího potomka, kterého uzel nese.

Odmítnutý přesun nezapíše nic: další vykreslení vrátí uzel tam, kde byl, a
stavový řádek pod stromem (`role="status"`, čtečka obrazovky ho přečte) řekne
proč. Zámek kryje záměrně všechny řádky stromu, ne jen dva seznamy sourozenců —
dva přesuny, z nichž každý sám o sobě platí, A pod B a B pod A, dohromady tvoří
smyčku, a jen zámek, na který čekají oba, zabrání druhému rozhodovat nad stromem,
jaký byl před prvním.

<!-- preview: tree-refused -->

**Zápis drží seznamy sourozenců souvislé.** Uzel dostane nového rodiče a místo;
sourozenci, ke kterým se přidá, se kolem něj očíslují `1..n` a sourozenci, které
opustil, mezeru uzavřou. Mezery a shody zapsané něčím jiným se opraví při prvním
dotyku daného seznamu. Zapíší se jen řádky, jejichž číslo se mění. Přesunutý uzel
se uloží přes `save()`, takže se spustí jeho vlastní události modelu — místo, kde
přepočítat URL stránky, když se změní její rodič. Jeho sourozenci odejdou
v jediném `CASE` updatu, ledaže na události modelu `saving`, `saved`, `updating`
nebo `updated` něco naslouchá; pak se každý sourozenec uloží jako model, jeden po
druhém, aby o nich posluchač slyšel i nadále. Stejné pravidlo platí pro
[tabuli](board.md).

**Uzel, do kterého se přesouvá, se otevře.** Po přesunu do zavřeného uzlu se ten
uzel otevře, aby uživatel viděl, kam položka odešla.

## Základní použití

```php
use NyonCode\WirePanels\Pages\Page;
use NyonCode\WireSortable\Concerns\WithTree;
use NyonCode\WireSortable\Tree\Tree;

final class MenuTree extends Page
{
    use WithTree;

    protected static string $view = 'wire-sortable::tree.content';   // [tl! focus]

    protected ?string $title = 'Site menu';

    public function tree(Tree $tree): Tree                           // [tl! focus:start]
    {
        return $tree
            ->model(MenuItem::class)
            ->label('Site menu')
            ->orderColumn('position')
            ->maxDepth(3)
            ->nodeTitle('title')
            ->nodeDescription('url');
    }                                                                 // [tl! focus:end]
}
```

<!-- preview: tree-basic -->

Tabulka potřebuje sloupec rodiče s povoleným null a sloupec pořadí:

```php
Schema::create('menu_items', function (Blueprint $table): void {
    $table->id();
    $table->string('title');
    $table->foreignId('parent_id')->nullable()->index();
    $table->unsignedInteger('position')->default(0);
    $table->timestamps();
});
```

## Uzly

```php
->nodeTitle('title')                                      // atribut, nebo fn (MenuItem $item) => …
->nodeDescription(fn (MenuItem $item) => $item->url)      // tlumený řádek vedle titulku
->nodeUrl(fn (MenuItem $item) => route('menu-items.edit', $item))   // z titulku se stane odkaz s wire:navigate
->label('Main menu')                                      // jak strom pojmenuje čtečka obrazovky
```

Zavřený uzel ukazuje, kolik potomků obsahuje. Strom bez záznamů vykreslí místo
prázdného seznamu prázdný stav.

## Sloupce a rozsah

```php
->parentColumn('parent_id')     // výchozí 'parent_id'; null v něm znamená kořen
->orderColumn('position')       // výchozí config('wire-sortable.order_column'), 'sort_order'
->query(fn (Builder $query) => $query->where('menu_id', $this->menuId))
```

`query()` je rozsah stromu pro čtení **i** zápis: uzel mimo něj se nevykreslí,
nelze ho přesunout zadáním jeho klíče a nemůže být rodičem. Několik stromů
v jedné tabulce — jeden pro každé menu, jeden pro každý web — znamená jedno
`query()` pro každý. Uzel, jehož rodiče dotaz odfiltruje, se vykreslí v kořeni,
stejně jako uzel uvězněný ve smyčce, kterou do sloupce zapsalo něco jiného, aby
šel vidět a vrátit na místo.

## Hloubka a otevírání

```php
->maxDepth(3)          // úrovně: 1 je plochý seznam, null (výchozí) bez omezení
->expandedDepth(1)     // úrovně otevřené při prvním vykreslení: null (výchozí) všechny, 0 jen kořeny
```

<!-- preview: tree-collapsed -->

`maxDepth()` počítá úrovně včetně kořenů: s `maxDepth(3)` může mít kořen potomky
a vnoučata. Přesun se měří se vším, co uzel nese, takže uzel se dvěma úrovněmi
pod sebou může jen tam, kam se vejdou tři další úrovně.

## Kdo smí co přesouvat

```php
->reorderable(fn () => auth()->user()->can('reorder', MenuItem::class))
```

<!-- preview: tree-readonly -->

`reorderable()` rozhoduje, zda jde strom vůbec přeskládat. Čte se při vykreslení
— strom, který přeskládat nejde, nevykreslí úchyty ani přesuny z klávesnice — a
znovu při každém přesunu, takže prohlížeč, který přesto nějaký pošle, je
odmítnut. Pro rozhodnutí u jednotlivého přesunu přepište hook hostitele:

```php
protected function canMoveTreeNode(Model $record, ?Model $parent): bool
{
    return $parent === null || ! $parent->is_locked;   // pod zamčenou stránku nic nepřijde
}

protected function treeNodeMoved(Model $record, ?string $from, ?string $to): void
{
    Notification::make()->title("{$record->title} moved")->send();
}
```

`$parent` je null pro přesun do kořene; `$from` a `$to` jsou klíče starého a
nového rodiče.

## Vnořené množiny

Vnořená množina vede vedle sloupce rodiče hranice `_lft`/`_rgt` a přesun uzlu je
přepisuje napříč stromem. Kontroly výše zůstávají stromu; mění se jen zápis.
Implementujte `MovesTreeNodes` a předejte ho `moveUsing()`:

```php
use NyonCode\WireSortable\Contracts\MovesTreeNodes;
use NyonCode\WireSortable\Tree\TreeMove;

final class NestedSetMover implements MovesTreeNodes
{
    public function move(TreeMove $move): void
    {
        $node = $move->record;                                            // [tl! focus:start]
        $model = $node::class;

        if ($move->after() !== null) {
            $node->afterNode($model::query()->findOrFail($move->after()))->save();
        } elseif ($move->parent !== null) {
            $node->prependToNode($move->parent)->save();
        } elseif ($move->before() !== null) {
            $node->beforeNode($model::query()->findOrFail($move->before()))->save();
        } else {
            $node->saveAsRoot();
        }                                                                 // [tl! focus:end]
    }
}
```

```php
->parentColumn('parent_id')
->orderColumn('_lft')            // sourozenci v pořadí _lft jsou sourozenci v pořadí
->moveUsing(NestedSetMover::class)
```

Název třídy se vyřeší přes kontejner; instance se použije, jak je.
`TreeMove` nese `tree`, `record`, nového `parent` (null pro kořen), `position`
mezi novými sourozenci, `siblings` (potomky nového rodiče v konečném pořadí,
uzel mezi nimi), `previousParent` a `previousSiblings` (starý seznam bez uzlu,
prázdný, když se rodič nezměnil) a `reparents()`, `parentKey()`, `after()` a
`before()`. Mover běží uvnitř transakce, která drží strom zamčený.

## Velké stromy

Klíče a rodiče celého stromu se čtou při každém vykreslení a každém přesunu,
takže strom o několika tisících uzlů je v pořádku a strom o sto tisících je
třeba zúžit přes `query()` — na menu, na web, na sekci. S velikostí roste
vykreslování, a `expandedDepth()` ho drží na úrovních, které uživatel otevře.

## Rozšířený příklad

Strom stránek jednoho webu, vedle dalšího obsahu, s vlastní ochranou:

```php
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;
use NyonCode\WireSortable\Concerns\WithTree;
use NyonCode\WireSortable\Tree\Tree;

final class SitePages extends Component
{
    use WithTree;

    public int $siteId;

    public function tree(Tree $tree): Tree                                         // [tl! focus:start]
    {
        return $tree
            ->model(SitePage::class)
            ->query(fn (Builder $query) => $query->where('site_id', $this->siteId))
            ->label('Pages')
            ->parentColumn('parent_id')
            ->orderColumn('position')
            ->maxDepth(5)
            ->expandedDepth(1)
            ->reorderable(fn () => auth()->user()->can('reorder', SitePage::class))
            ->nodeTitle('title')
            ->nodeDescription(fn (SitePage $page) => $page->path)
            ->nodeUrl(fn (SitePage $page) => route('pages.edit', $page));
    }                                                                               // [tl! focus:end]

    protected function canMoveTreeNode(Model $record, ?Model $parent): bool
    {
        return ! $record->is_home;   // domovská stránka zůstává v kořeni
    }

    public function render()
    {
        return view('livewire.site-pages');   // @include('wire-sortable::tree.tree', $this->treeViewData())
    }
}
```

URL, která sleduje strom, patří na model, kam dosáhne `save()` přesunutého uzlu:

```php
protected static function booted(): void
{
    static::saved(function (SitePage $page): void {
        if ($page->wasChanged('parent_id')) {
            RebuildPagePaths::dispatch($page);
        }
    });
}
```

## Tree API

```php
Tree::make()
->model(string $model)                          // class-string<Model>
->query(?Closure $callback)                     // fn (Builder $query) => $query->… — rozsah pro čtení i zápis
->label(?string $label)                         // aria-label stromu — výchozí "Tree" (česky "Strom")
->parentColumn(string $column)                  // [tl! focus:start] výchozí 'parent_id'; null v něm znamená kořen
->orderColumn(string $column)                   // [tl! focus:end] pozice mezi sourozenci, 1..n — výchozí config('wire-sortable.order_column')
->maxDepth(?int $levels)                        // úrovně včetně kořenů — výchozí null (bez omezení)
->expandedDepth(?int $levels)                   // úrovně otevřené při prvním vykreslení — výchozí null (všechny)
->reorderable(bool|Closure $condition = true)   // fn () => bool — čte se při vykreslení i při každém přesunu
->nodeTitle(string|Closure $title)              // atribut nebo fn (Model $record) => string — výchozí 'id'
->nodeDescription(string|Closure|null $description)
->nodeUrl(?Closure $url)                        // fn (Model $record) => ?string
->moveUsing(MovesTreeNodes|string $mover)       // instance nebo class-string — výchozí AdjacencyList
->getParentColumn(): string
->getOrderColumn(): string
->getMaxDepth(): ?int
->getExpandedDepth(): ?int
->getLabel(): ?string
->isReorderable(): bool
->getQuery(): Builder
```

`Tree` dále odpovídá na `structure(): TreeStructure` — tvar stromu (rodiče,
potomci v pořadí, hloubka, výška) z jednoho dotazu — a `getMover(): MovesTreeNodes`.

`WithTree`: `tree(Tree $tree): Tree` (deklarace), `getTree(): Tree`,
`moveTreeNode(mixed $key, mixed $parent, int $position, mixed $seenParent = false): void`
(co volá puštění; `$parent` null nebo `''` pro kořen, `$position` od nuly,
`$seenParent` rodič, pod kterým prohlížeč uzel vykreslil, `false` tu kontrolu
vynechá), `moveTreeNodeBy(mixed $key, string $step, mixed $seenParent = false): void`
(`'up'|'down'|'indent'|'outdent'`, co volají Shift+šipky),
`toggleTreeNode(mixed $key): void`, `canMoveTreeNode(Model, ?Model): bool`,
`treeNodeMoved(Model, ?string, ?string): void`, `treeViewData(): array` a veřejné
`$treeToggled` (klíče, jejichž otevření se liší od `expandedDepth()`) a
`$treeStatus` (stavový řádek). Pohledy: `wire-sortable::tree.tree` (dostane
`treeViewData()`) a `wire-sortable::tree.content` (totéž pro `$view` stránky
`Page`). Názvy hooků: `tree`, `tree-node`, `tree-toggle`, `tree-status`.

Odmítnutý přesun je `TreeMoveException` (`$reason`: `'outside'`, `'stale'`,
`'cycle'`, `'depth'` nebo `'forbidden'`), kterou vyhodí `MoveTreeNode` a
`WithTree` z ní udělá stavový řádek; když akci voláte sami, zachytáváte ji vy.

## Související

- [Tabule](board.md) — záznamy v drahách, stejný vzor hostitele
- [Stránky](../panels/pages.md#vlastni-stranka) — stránka, na které strom obvykle sedí
- [Řazení řádků](row-sorting.md) — řazení řádků ploché tabulky přetažením
