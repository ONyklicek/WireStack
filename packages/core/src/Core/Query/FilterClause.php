<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Core\Query;

/**
 * Immutable representation of a filter clause in a query plan.
 */
final readonly class FilterClause
{
    /**
     * @param  string  $column  The column or SQL expression to filter
     * @param  string  $operator  SQL operator (=, !=, >, <, >=, <=, LIKE, IN, NOT IN, BETWEEN, IS NULL, IS NOT NULL)
     * @param  mixed  $value  The filter value(s)
     * @param  string|null  $tableAlias  Table alias if through a join
     * @param  string|null  $sqlExpression  Raw SQL expression
     * @param  bool  $isRelation  Whether this filter goes through a relation
     * @param  string|null  $relationPath  Dot-notation relation path
     * @param  string  $boolean  Boolean connector (and/or)
     * @param  bool  $isAggregate  Whether this filter compares a relation aggregate
     * @param  string|null  $aggregateRelation  Relation name for an aggregate filter
     * @param  string|null  $aggregateFunction  Aggregate function (count, exists, …)
     * @param  bool  $onBaseModel  The column is the queried model's own and is
     *                             qualified against its table when applied — for a
     *                             clause added by a decorator that does not know the
     *                             table but must not be ambiguous once a join exists
     */
    public function __construct(
        public string $column,
        public string $operator = '=',
        public mixed $value = null,
        public ?string $tableAlias = null,
        public ?string $sqlExpression = null,
        public bool $isRelation = false,
        public ?string $relationPath = null,
        public string $boolean = 'and',
        public bool $isAggregate = false,
        public ?string $aggregateRelation = null,
        public ?string $aggregateFunction = null,
        public bool $onBaseModel = false,
    ) {}

    /** The column reference this clause resolves to — see {@see ColumnReference}. */
    public function getQualifiedColumn(): string
    {
        return ColumnReference::qualify($this->column, $this->tableAlias, $this->sqlExpression);
    }

    public function isNullCheck(): bool
    {
        return in_array($this->operator, ['IS NULL', 'IS NOT NULL'], true);
    }
}
