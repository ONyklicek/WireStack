<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Components\MorphToSelect;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use NyonCode\WireCore\Foundation\Concerns\HasTitleAttribute;
use NyonCode\WireForms\Concerns\HasOptionsQuery;

/**
 * Morph type configuration for MorphToSelect.
 *
 * Usage:
 *   Type::make(Post::class)
 *       ->titleAttribute('title')
 *       ->label('Posts')
 *       ->modifyOptionsQueryUsing(fn ($query) => $query->where('published', true))
 */
final class Type
{
    // titleAttribute() / modifyOptionsQueryUsing() are the shared vocabulary of
    // every relation-backed choice, owned once.
    use HasOptionsQuery;
    use HasTitleAttribute;

    /** @var class-string<Model> */
    private string $modelClass;

    private ?string $label = null;

    /**
     * @param  class-string<Model>  $modelClass
     */
    public function __construct(string $modelClass)
    {
        $this->modelClass = $modelClass;
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    public static function make(string $modelClass): self
    {
        return new self($modelClass);
    }

    /** Set the label the type selector shows for this type. */
    public function label(string $label): self
    {
        $this->label = $label;

        return $this;
    }

    // ─── Getters ───────────────────────────────────────────────────

    /**
     * @return class-string<Model>
     */
    public function getModelClass(): string
    {
        return $this->modelClass;
    }

    public function getLabel(): string
    {
        return $this->label ?? Str::plural(class_basename($this->modelClass));
    }

    /**
     * Whether the record keyed `$key` is one this type offers — the type's
     * query, scoped by {@see modifyOptionsQueryUsing()}, returns it.
     *
     * The scope is applied as a subquery rather than by adding a key condition
     * to it: a scope ending in `orWhere()` would otherwise let the key
     * condition widen it instead of narrowing it.
     */
    public function hasOption(mixed $key): bool
    {
        if ($key === null || $key === '' || is_array($key)) {
            return false;
        }

        return $this->scopedOptionKeysQuery(new $this->modelClass, [$key])->exists();
    }

    /**
     * Get options for this morph type (ID => title).
     *
     * @return array<string|int, string>
     */
    public function getOptions(): array
    {
        $titleAttribute = $this->titleAttribute;
        if ($titleAttribute === null) {
            return [];
        }

        $model = new $this->modelClass;

        return $this->scopedOptionsQuery($model)->pluck($titleAttribute, $model->getKeyName())->all();
    }
}
