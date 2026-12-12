<?php

declare(strict_types=1);

namespace Workbench\App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A site menu as an adjacency list — the tree preview's fixture
 * (`Livewire\Pages\MenuTree`, `verify-sortable-tree`). Its own table, so a
 * driver moving nodes never touches the rows another preview reads.
 */
class MenuItem extends Model
{
    protected $fillable = ['title', 'url', 'parent_id', 'position'];
}
