<?php

declare(strict_types=1);

namespace Workbench\App\Models;

use Illuminate\Database\Eloquent\Model;

class GridRow extends Model
{
    // A property rather than `#[Fillable]`: that attribute is Laravel 13's, and
    // these packages support 12, where it is not read at all.
    protected $fillable = [
        'name', 'note', 'c01', 'c02', 'c03', 'c04', 'c05', 'c06', 'c07', 'c08',
        'qty', 'amount', 'cost', 'issued_at', 'status', 'priority', 'category', 'region',
        'active', 'verified', 'archived',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'qty' => 'integer',
            'amount' => 'integer',
            'cost' => 'integer',
            'issued_at' => 'date:Y-m-d',
            'active' => 'boolean',
            'verified' => 'boolean',
            'archived' => 'boolean',
        ];
    }
}
