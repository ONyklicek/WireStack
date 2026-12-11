<?php

declare(strict_types=1);

namespace NyonCode\WireSortable\Tree;

use BackedEnum;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use NyonCode\WireSortable\Contracts\MovesTreeNodes;
use NyonCode\WireSortable\Exceptions\TreeConfigurationException;
use NyonCode\WireSortable\Tree\Stores\AdjacencyList;
use NyonCode\WireSortable\Tree\Support\TreeStructure;

/**
 * Records in a tree: a parent column, an order column, and nodes that are
 * dragged up, down, in and out — a menu, a page tree.
 *
 *   Tree::make()
 *       ->model(MenuItem::class)
 *       ->query(fn (Builder $query) => $query->where('menu_id', $menuId))
 *       ->parentColumn('parent_id')
 *       ->orderColumn('position')
 *       ->maxDepth(3)
 *       ->nodeTitle('label')
 *       ->nodeUrl(fn (MenuItem $item) => route('menu-items.edit', $item));
 *
 * A declaration and nothing more: `WithTree` renders it and answers a move;
 * `MoveTreeNode` checks the move and hands the write to the tree's
 * {@see MovesTreeNodes} — an adjacency list by default, a nested set when an
 * application plugs one in with `moveUsing()`.
 */
final class Tree
{
    /** @var class-string<Model>|null */
    private ?string $model = null;

    private ?Closure $query = null;

    private string $parentColumn = 'parent_id';

    private ?string $orderColumn = null;

    private ?string $label = null;

    private ?int $maxDepth = null;

    private ?int $expandedDepth = null;

    private bool|Closure $reorderable = true;

    private string|Closure $nodeTitle = 'id';

    private string|Closure|null $nodeDescription = null;

    private ?Closure $nodeUrl = null;

    /** @var MovesTreeNodes|class-string<MovesTreeNodes>|null */
    private MovesTreeNodes|string|null $mover = null;

    public static function make(): self
    {
        return new self;
    }

    /**
     * The model whose records are the nodes.
     *
     * @param  class-string<Model>  $model
     */
    public function model(string $model): static
    {
        $this->model = $model;

        return $this;
    }

    /** Narrow the records — one menu, one site: `fn (Builder $query) => $query->where(…)`, returning the builder or nothing. */
    public function query(?Closure $callback): static
    {
        $this->query = $callback;

        return $this;
    }

    /** What a screen reader calls the tree — default "Tree". */
    public function label(?string $label): static
    {
        $this->label = $label;

        return $this;
    }

    /** The column holding a node's parent key; null in it means a root. */
    public function parentColumn(string $column): static
    {
        $this->parentColumn = $column;

        return $this;
    }

    /** The column the order among siblings is kept in — default `wire-sortable.order_column`. */
    public function orderColumn(string $column): static
    {
        $this->orderColumn = $column;

        return $this;
    }

    /** How many levels the tree may have — 1 is a flat list, null no limit. */
    public function maxDepth(?int $levels): static
    {
        $this->maxDepth = $levels === null ? null : max(1, $levels);

        return $this;
    }

    /** How many levels start expanded — null all of them, 0 only the roots showing. */
    public function expandedDepth(?int $levels): static
    {
        $this->expandedDepth = $levels === null ? null : max(0, $levels);

        return $this;
    }

    /** Whether nodes may be moved at all: a bool, or `fn () => bool` — evaluated on render and again on every move. */
    public function reorderable(bool|Closure $condition = true): static
    {
        $this->reorderable = $condition;

        return $this;
    }

    /** What a node is labelled with: an attribute, or `fn (Model $record) => string`. */
    public function nodeTitle(string|Closure $title): static
    {
        $this->nodeTitle = $title;

        return $this;
    }

    /** The muted line beside a node's title: an attribute, `fn (Model $record) => ?string`, or none. */
    public function nodeDescription(string|Closure|null $description): static
    {
        $this->nodeDescription = $description;

        return $this;
    }

    /** Where a node's title leads: `fn (Model $record) => ?string`. */
    public function nodeUrl(?Closure $url): static
    {
        $this->nodeUrl = $url;

        return $this;
    }

    /**
     * What writes a move — default the adjacency list ({@see AdjacencyList}).
     * Pass a nested-set implementation to keep `_lft`/`_rgt` in step.
     *
     * @param  MovesTreeNodes|class-string<MovesTreeNodes>  $mover
     */
    public function moveUsing(MovesTreeNodes|string $mover): static
    {
        $this->mover = $mover;

        return $this;
    }

    public function getLabel(): ?string
    {
        return $this->label;
    }

    public function getParentColumn(): string
    {
        return $this->parentColumn;
    }

    public function getOrderColumn(): string
    {
        return $this->orderColumn ?? (string) config('wire-sortable.order_column', 'sort_order');
    }

    public function getMaxDepth(): ?int
    {
        return $this->maxDepth;
    }

    public function getExpandedDepth(): ?int
    {
        return $this->expandedDepth;
    }

    public function isReorderable(): bool
    {
        return (bool) ($this->reorderable instanceof Closure ? ($this->reorderable)() : $this->reorderable);
    }

    public function getMover(): MovesTreeNodes
    {
        $mover = $this->mover ?? AdjacencyList::class;

        return $mover instanceof MovesTreeNodes ? $mover : app($mover);
    }

    /**
     * The tree's records, siblings in order: by the order column, then by key.
     *
     * @return Builder<Model>
     */
    public function getQuery(): Builder
    {
        $model = $this->model ?? throw TreeConfigurationException::noModel();
        $query = $model::query();

        if ($this->query !== null) {
            $query = ($this->query)($query) ?? $query;
        }

        // A row without a position sorts first on every database: PostgreSQL
        // puts NULL last where SQLite and MySQL put it first, and the order a
        // sibling list is read in is the order a repair numbers it in.
        $column = $query->getQuery()->getGrammar()->wrap($query->qualifyColumn($this->getOrderColumn()));

        return $query
            ->orderByRaw("case when {$column} is null then 0 else 1 end")
            ->orderBy($this->getOrderColumn())
            ->orderBy($query->getModel()->getKeyName());
    }

    /** The shape of the tree as it stands: one query, keys and parents only. */
    public function structure(): TreeStructure
    {
        $query = $this->getQuery();

        return TreeStructure::fromPairs($query->pluck($this->parentColumn, $query->getModel()->getKeyName())->all());
    }

    public function titleOf(Model $record): string
    {
        return (string) $this->read($this->nodeTitle, $record);
    }

    public function descriptionOf(Model $record): ?string
    {
        $description = $this->nodeDescription === null ? null : $this->read($this->nodeDescription, $record);

        return $description === null || $description === '' ? null : (string) $description;
    }

    public function urlOf(Model $record): ?string
    {
        return $this->nodeUrl === null ? null : ($this->nodeUrl)($record);
    }

    private function read(string|Closure $source, Model $record): mixed
    {
        $value = $source instanceof Closure ? $source($record) : $record->getAttribute($source);

        return $value instanceof BackedEnum ? $value->value : $value;
    }
}
