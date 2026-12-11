---
order: 21
summary: Dot notation across relations, aggregates, pivots and morphs — and the joins, eager loads and subqueries it turns into.
---

# Relation Paths & Dot Notation

Column names support deep dot-notation for relations, aggregates, pivots, and morphs. The Core Relation AST parser automatically determines JOINs, eager loads, and subqueries.

## Simple Relation

```php
TextColumn::make('author.name')       // belongsTo or hasOne
TextColumn::make('category.title')
```

## Nested Relations

```php
TextColumn::make('author.country.name')        // 3 levels deep
TextColumn::make('order.customer.company.name') // 4 levels deep
```

## Aggregates

A rollup over a relation is declared with one of the aggregate methods. It adds a
`withCount` / `withSum` / … subquery to the table's query, and the column reads the
attribute Eloquent writes — `{relation}_{function}[_{column}]`, so naming the
column after it keeps sorting and exports on the same value. A dotted name such as
`orders.count` is not an aggregate: it is read as an attribute of the relation.

```php
TextColumn::make('orders_count')->counts('orders')                   // withCount
TextColumn::make('items_sum_amount')->sums('items', 'amount')        // withSum
TextColumn::make('ratings_avg_score')->averages('ratings', 'score')  // withAvg
TextColumn::make('bids_min_amount')->mins('bids', 'amount')          // withMin
TextColumn::make('bids_max_amount')->maxes('bids', 'amount')         // withMax
```

The column name may differ from the aggregate attribute; the rollup is still read
from the attribute. The methods:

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

The attribute convention is `{relationship}_{function}` for counts and
`{relationship}_{function}_{column}` for the other aggregates. For example,
`sums('orders', 'total')` reads `orders_sum_total`. These methods declare
per-record rollup values; footer aggregation is configured separately with
`summarize()`. See [Summaries](../summaries.md).

**An aggregate is over a relation of the model itself.** It is selected and
sorted through `withCount()` / `withSum()`, which take one relation of the
model, so an aggregate behind a nested path can be filtered on but not selected
or sorted by. Such a column, or a sort by it, throws
`InvalidRelationPathException` when the query is planned. It used to drop the
prefix silently and aggregate a different relation under the same name.

```php
TextColumn::make('company.users->count()')     // throws: nested aggregate
TextColumn::make('colleagues->count()')        // a hasManyThrough on the model
```

Filtering by the nested aggregate keeps its whole path:
`company.users->count()` in a filter counts the company's users.

## Pivot Data

```php
TextColumn::make('tags.pivot.sort_order')
TextColumn::make('roles.pivot.assigned_at')->dateTime()
```

## Morph Relations

```php
TextColumn::make('commentable.title')          // polymorphic
```

A filter through a `MorphTo` is applied, not skipped: the segment is constrained
with `whereHasMorph()` across every type the table actually points at, so a
filter on `commentable.title` keeps the rows whose commentable — a post, a
video — has that title. A path segment that is not a relation the model can
resolve (no such method, a method that is not a relation, one that throws)
throws `InvalidRelationPathException` instead of being dropped: a dropped
segment left the filter showing as active over every row.

## Eager Loading for Closure-backed Values

The query planner infers relations from a column path such as `company.name`.
It cannot inspect a closure used by `displayUsing()`, `actionUrl()` or a color
callback. Declare relations touched only inside those closures to avoid one
lazy load per row:

```php
TextColumn::make('company')
    ->displayUsing(fn ($state, $record) => $record->company->name)
    ->loadRelations('company');
```

```php
->loadRelations(string|array $relations): static
->getEagerLoadRelations(): array
```

`loadRelations()` accepts one relation name or a list. Repeated calls merge and
deduplicate the names. It is only needed for relations hidden inside closures;
relations named by the column's dot path are already inferred.

## Sorting & Filtering a Singular Relation

A singular relation — `belongsTo`, `hasOne` (including `latestOfMany()` /
`ofMany()`), or `hasOneThrough` — can be sorted and filtered in SQL. Each does it
the way that cannot change which rows the table lists:

- **A sort reads one value per row** with a correlated subquery built from the
  relation itself, so the relation's own `where()`s, the related model's global
  scopes and the one-of-many choice are what it orders by. Nested chains nest
  (`company.country.name` → a subquery inside a subquery).
- **A filter is an existence check** — `whereHas()`, the same constraint
  Eloquent would write.

```php
// Sorting: mark the relation column sortable.
TextColumn::make('company.name')->sortable();
TextColumn::make('latestPayment.amount')->sortable();   // hasOne ->latestOfMany() [tl! focus]

// Filtering: SelectFilter supports the dot path directly in its name.
SelectFilter::make('company.name')
    ->options(['Acme' => 'Acme', 'Globex' => 'Globex']);

// Equivalent, if you'd rather the filter's state key stay flat ('company')
// while still targeting the relation column:
SelectFilter::make('company')
    ->column('company.name')
    ->options(['Acme' => 'Acme', 'Globex' => 'Globex']);
```

Both together compile to:

```sql
select "users".*
from "users"
where exists (select * from "companies"
              where "users"."company_id" = "companies"."id" and "companies"."name" = ?)  -- filter
order by (select "companies"."name" from "companies"
          where "users"."company_id" = "companies"."id" limit 1) asc                      -- sort
```

The sort joins nothing, and that is the point of it. A join rode into every
`COUNT` and aggregate run over the same query — the paginator's total, the
footer's sums — and on a `hasOne` that is in truth one of many (`latestOfMany()`,
or several rows on the foreign key) it listed the parent once per related row,
counted it that many times and summed it that many times. The subquery reads
exactly one value, and `COUNT` drops it with the rest of the `ORDER BY`.

To-many relations — `hasMany`, `belongsToMany`, `hasManyThrough`, `morphMany`
— and morph targets are eager-loaded for display and are **not** sortable (one
row has many values). A filter on one of them is applied as an existence check
(`whereHas()`, `whereHasMorph()` for a `MorphTo`).

### Scopes & relation constraints (incl. soft deletes)

A sort and a filter go through the relation itself, so they see what Eloquent's
relation query sees. **Searching** a relation column is the one place a singular
relation is still joined, and the joined side matches the same thing. A relation
that carries any constraint — the model's **global scopes** (`SoftDeletes`,
tenancy, a published/active flag, anything from `addGlobalScope()`) **or**
constraints declared on the relation method itself
(`belongsTo(...)->where('active', true)`) — is joined as a scoped subquery:

```sql
left join (
  select * from "companies"
  where "companies"."deleted_at" is null       -- SoftDeletes global scope
    and "companies"."active" = ?               -- ->where(...) on the relation
) as "users_company" on "users"."company_id" = "users_company"."id"
```

The `LEFT JOIN` stays a `LEFT JOIN`: a parent whose related row is scoped away
still appears, with the related value treated as absent (sorts/filters as `NULL`).
For a `hasOneThrough`, both the intermediate and far models are scoped. A relation
with no scopes or constraints keeps a plain direct-table join.

> Limits: relation-method constraints are honoured for `belongsTo`/`hasOne` but
> not for a `hasOneThrough` (only its models' global scopes apply). A constraint
> must be self-contained — one that correlates to the parent row
> (`whereColumn('companies.x', 'users.y')`) can't be expressed as a subquery.
> `morphOne` is not join-scoped (it is eager-loaded for display).

## How It Works

1. `RelationPath::parse('author.country.name')` produces `[RelationSegment('author'), RelationSegment('country'), ColumnSegment('name')]`
2. `QueryPlanner` builds a `RelationGraph` determining optimal access strategy
3. Singular `belongsTo` / `hasOne` / `hasOneThrough` relations → sorted by a correlated subquery, filtered by `whereHas()`, searched through a LEFT JOIN (`hasOneThrough` joins via its intermediate table)
4. HasMany/belongsToMany/hasManyThrough/morphMany → eager load (display only)
5. Aggregates → `withCount()` / `withSum()` subqueries
6. Pivot → intermediate table JOIN
