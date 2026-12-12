<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Core\Query;

use NyonCode\WireCore\Core\Relations\RelationPath;

/**
 * Input definition for a sort to be planned.
 *
 * This is the input to the QueryPlanner, not the output.
 * The planner converts this to SortClause (with resolved joins/aliases).
 */
final readonly class SortDefinition
{
    public function __construct(
        public string $column,
        public string $direction = 'asc',
        public ?RelationPath $relationPath = null,
        public ?string $sqlExpression = null,
        public bool $isSelectAlias = false,
    ) {}

    /**
     * Sort by a name the query selects rather than a column of a table — a
     * `withCount()` / `withSum()` alias such as `posts_count`.
     *
     * Such a name exists only in the select list, so it must reach ORDER BY
     * bare: qualified with the base table (`users.posts_count`) it names a
     * column that does not exist. Every supported engine resolves a select
     * alias in ORDER BY.
     */
    public static function selectAlias(string $alias, string $direction = 'asc'): self
    {
        return new self(column: $alias, direction: $direction, isSelectAlias: true);
    }

    public static function make(
        string $column,
        string $direction = 'asc',
        ?string $sqlExpression = null,
    ): self {
        $relationPath = null;
        $colName = $column;

        if (str_contains($column, '.') || str_contains($column, '->')) {
            $relationPath = RelationPath::parse($column);
            $colName = $relationPath->getColumnName();
        }

        return new self(
            column: $colName,
            direction: $direction,
            relationPath: $relationPath,
            sqlExpression: $sqlExpression,
        );
    }
}
