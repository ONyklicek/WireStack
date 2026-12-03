<?php

declare(strict_types=1);

namespace Workbench\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Task extends Model
{
    // A property rather than `#[Fillable]`: that attribute is Laravel 13's, and
    // these packages support 12, where it is not read at all.
    protected $fillable = ['title', 'status', 'priority', 'owner_name', 'sort_order', 'completed', 'due_at', 'labels'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'completed' => 'boolean',
            'due_at' => 'datetime',
            'labels' => 'array',
        ];
    }

    /**
     * The tasks sharing this one's status — the sub-rows of the
     * `sortable-subrows` fixture, which needs a nested table inside a
     * reorderable one and has no other relation to draw it from.
     *
     * @return HasMany<Task, $this>
     */
    public function sameStatus(): HasMany
    {
        return $this->hasMany(Task::class, 'status', 'status');
    }
}
