<?php

declare(strict_types=1);

namespace NyonCode\WireTable\Actions;

use Illuminate\Database\Eloquent\Model;
use NyonCode\WireCore\Actions\BaseAction;
use NyonCode\WireCore\Actions\Contracts\DelegatesActionClick;
use NyonCode\WireTable\Table;

/**
 * The row resolver of a table with lean rows ({@see Table::leanRows()}).
 *
 * The call is the one {@see TableActionClickResolver} names, but a button
 * rendered through this carries what the call is ABOUT — the action, the row,
 * whether it opens a modal — and the table's seal, and the table's listener
 * (`lean/row-calls.js`) chooses the method from a fixed pair. No method name
 * and no argument list reaches the page as an attribute.
 */
final class DelegatedTableActionClickResolver implements DelegatesActionClick
{
    public function __construct(private readonly string $seal) {}

    public function clickHandler(BaseAction $action, ?Model $record): string
    {
        return (new TableActionClickResolver)->clickHandler($action, $record);
    }

    public function delegatedAttributes(BaseAction $action, ?Model $record): ?array
    {
        // A row action without its row has nothing to name; it keeps wire:click.
        if ($record === null) {
            return null;
        }

        $attributes = [
            'data-wire-action' => $action->getName(),
            'data-wire-record' => (string) $record->getKey(),
            'data-wire-seal' => $this->seal,
        ];

        if ($action->hasModal()) {
            $attributes['data-wire-modal'] = '';
        }

        return $attributes;
    }
}
