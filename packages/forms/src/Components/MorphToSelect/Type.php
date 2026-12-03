<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Components\MorphToSelect;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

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
    /** @var class-string<Model> */
    private string $modelClass;

    private ?string $titleAttribute = null;

    private ?string $label = null;

    /** @var Closure|null fn(\Illuminate\Database\Eloquent\Builder) => Builder */
    private ?Closure $modifyOptionsQueryUsing = null;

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

    public function titleAttribute(string $attribute): self
    {
        $this->titleAttribute = $attribute;

        return $this;
    }

    public function label(string $label): self
    {
        $this->label = $label;

        return $this;
    }

    public function modifyOptionsQueryUsing(?Closure $callback): self
    {
        $this->modifyOptionsQueryUsing = $callback;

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

    public function getTitleAttribute(): ?string
    {
        return $this->titleAttribute;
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

        $model = new $this->modelClass;
        $scoped = $model::query();

        if ($this->modifyOptionsQueryUsing) {
            $scoped = ($this->modifyOptionsQueryUsing)($scoped) ?? $scoped;
        }

        return $model::query()
            ->whereKey($key)
            ->whereIn($model->getQualifiedKeyName(), $scoped->select($model->getQualifiedKeyName()))
            ->exists();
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
        $query = $model::query();

        if ($this->modifyOptionsQueryUsing) {
            $query = ($this->modifyOptionsQueryUsing)($query) ?? $query;
        }

        return $query->pluck($titleAttribute, $model->getKeyName())->all();
    }
}
