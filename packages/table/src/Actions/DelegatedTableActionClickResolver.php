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
 * The same expression {@see TableActionClickResolver} gives — it asks that one —
 * but a button rendered through it carries the expression as data, and the
 * page's one delegated listener makes the call.
 */
final class DelegatedTableActionClickResolver implements DelegatesActionClick
{
    public function clickHandler(BaseAction $action, ?Model $record): string
    {
        return (new TableActionClickResolver)->clickHandler($action, $record);
    }
}
