<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\Schema;

use NyonCode\WireCore\Foundation\Components\LayoutComponent;
use NyonCode\WireCore\Foundation\Concerns\HasIcon;
use NyonCode\WireCore\Foundation\Concerns\HasLabel;

/**
 * A single tab inside a {@see Tabs} layout: a labelled, optionally iconed panel
 * holding its own child schema laid out on a column grid.
 *
 * The label defaults to a headline of the tab's name ({@see HasLabel}).
 */
class Tab extends LayoutComponent
{
    use HasIcon;

    /** @var int|array<string|int, int|string> */
    protected int|array $columns = 1;

    /**
     * Set the column grid the tab lays its children out in (default 1).
     *
     * @param  int|array<string|int, int|string>  $columns
     */
    public function columns(int|array $columns): static
    {
        $this->columns = $columns;

        return $this;
    }

    /**
     * @return int|array<string|int, int|string>
     */
    public function getColumns(): int|array
    {
        return $this->columns;
    }

    protected function viewName(): string
    {
        return 'wire-core::schema.tab';
    }
}
