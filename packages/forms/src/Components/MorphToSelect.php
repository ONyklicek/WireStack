<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Components;

use Illuminate\Validation\ValidationException;
use NyonCode\WireForms\Contracts\ProvidesCompanionValidationRules;
use NyonCode\WireForms\Validation\Rules\OfferedOption;

/**
 * MorphTo relationship select — renders two selects: type selector + ID selector.
 *
 * Usage:
 *   MorphToSelect::make('commentable')
 *       ->types([
 *           MorphToSelect\Type::make(Post::class)
 *               ->titleAttribute('title'),
 *           MorphToSelect\Type::make(Video::class)
 *               ->titleAttribute('name'),
 *       ])
 */
class MorphToSelect extends Field implements ProvidesCompanionValidationRules
{
    /** @var array<int, MorphToSelect\Type> */
    protected array $types = [];

    protected ?string $typeColumnSuffix = '_type';

    protected ?string $idColumnSuffix = '_id';

    /**
     * Set the polymorphic target types the field can point to.
     *
     * @param  array<int, MorphToSelect\Type>  $types
     */
    public function types(array $types): static
    {
        $this->types = $types;

        return $this;
    }

    /** Set the suffix of the morph type column (default "_type"). */
    public function typeColumnSuffix(string $suffix): static
    {
        $this->typeColumnSuffix = $suffix;

        return $this;
    }

    /** Set the suffix of the morph id column (default "_id"). */
    public function idColumnSuffix(string $suffix): static
    {
        $this->idColumnSuffix = $suffix;

        return $this;
    }

    /**
     * The field's own name is a morph relation, never a column. What it manages
     * are the two columns it names — `{name}_type` and `{name}_id` — which the
     * save handler substitutes in its place.
     */
    public function isDehydrated(): bool
    {
        return false;
    }

    // ─── Validation ────────────────────────────────────────────────

    /**
     * The field's own key holds nothing — the pair beside it does — so a
     * `required()` belongs to the pair ({@see companionValidationRules()}),
     * where it can be met, and not to the key, where it never could.
     *
     * @return array<int, mixed>
     */
    public function getValidationRules(): array
    {
        return array_values(array_filter(parent::getValidationRules(), static fn (mixed $rule): bool => $rule !== 'required'));
    }

    /**
     * The `{name}_type` / `{name}_id` pair, checked as rules like any other
     * field's value: a type this field declares, a record that type's scoped
     * query returns, and both or neither. The save still checks the pair
     * itself ({@see columnsFromState()}); these put the error in front of the
     * user before it gets that far.
     *
     * @return array<string, array<int, mixed>>
     */
    public function companionValidationRules(string $key): array
    {
        $typeKey = $key.$this->typeColumnSuffix;
        $idKey = $key.$this->idColumnSuffix;
        $presence = $this->isRequired() ? 'required' : 'nullable';
        $get = $this->getStateAccessors()['get'];

        return [
            $typeKey => [
                $presence,
                "required_with:{$idKey}",
                new OfferedOption(fn (mixed $type): bool => is_string($type) && $this->findType($type) !== null),
            ],
            $idKey => [
                $presence,
                "required_with:{$typeKey}",
                new OfferedOption(function (mixed $id) use ($get): bool {
                    $type = $get($this->getTypeColumn());
                    $declared = is_string($type) ? $this->findType($type) : null;

                    // An undeclared type is the type's error, not the id's.
                    return $declared === null || $declared->hasOption($id);
                }),
            ],
        ];
    }

    // ─── Getters ───────────────────────────────────────────────────

    /**
     * @return array<int, MorphToSelect\Type>
     */
    public function getTypes(): array
    {
        return $this->types;
    }

    public function getTypeStatePath(): string
    {
        return $this->getStatePath().$this->typeColumnSuffix;
    }

    public function getIdStatePath(): string
    {
        return $this->getStatePath().$this->idColumnSuffix;
    }

    /** The morph *type* column name written on the parent (e.g. `commentable_type`). */
    public function getTypeColumn(): string
    {
        return $this->getName().$this->typeColumnSuffix;
    }

    /** The morph *id* column name written on the parent (e.g. `commentable_id`). */
    public function getIdColumn(): string
    {
        return $this->getName().$this->idColumnSuffix;
    }

    /**
     * Get type labels for the type dropdown.
     *
     * @return array<string, string>
     */
    public function getTypeOptions(): array
    {
        $options = [];

        foreach ($this->types as $type) {
            $options[$type->getModelClass()] = $type->getLabel();
        }

        return $options;
    }

    /**
     * Get ID options for a given morph type.
     *
     * @return array<string|int, string>
     */
    public function getIdOptionsForType(string $modelClass): array
    {
        foreach ($this->types as $type) {
            if ($type->getModelClass() === $modelClass) {
                return $type->getOptions();
            }
        }

        return [];
    }

    /**
     * Find a Type configuration by model class.
     */
    public function findType(string $modelClass): ?MorphToSelect\Type
    {
        foreach ($this->types as $type) {
            if ($type->getModelClass() === $modelClass) {
                return $type;
            }
        }

        return null;
    }

    /**
     * The `{name}_type` / `{name}_id` pair to write, read from the state the
     * browser sent back and checked against what this field offers: a declared
     * type, and a record that type's query returns. An empty pair (both blank)
     * clears the relation.
     *
     * @param  array<string, mixed>  $state  The form's raw state.
     * @return array<string, mixed> Column => value, only for the keys the state carries.
     *
     * @throws ValidationException
     */
    public function columnsFromState(array $state): array
    {
        $typeColumn = $this->getTypeColumn();
        $idColumn = $this->getIdColumn();

        $columns = array_intersect_key($state, [$typeColumn => true, $idColumn => true]);

        $type = $columns[$typeColumn] ?? null;
        $id = $columns[$idColumn] ?? null;

        if (($type === null || $type === '') && ($id === null || $id === '')) {
            return $columns;
        }

        $label = $this->getLabel() ?? $this->getName();
        $declared = is_string($type) ? $this->findType($type) : null;

        if ($declared === null) {
            throw ValidationException::withMessages([
                $this->getTypeStatePath() => __('validation.in', ['attribute' => $label]),
            ]);
        }

        if (! $declared->hasOption($id)) {
            throw ValidationException::withMessages([
                $this->getIdStatePath() => __('validation.in', ['attribute' => $label]),
            ]);
        }

        return $columns;
    }

    protected function viewName(): string
    {
        return 'wire-forms::components.morph-to-select';
    }
}
