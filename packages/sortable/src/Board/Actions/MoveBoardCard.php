<?php

declare(strict_types=1);

namespace NyonCode\WireSortable\Board\Actions;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use NyonCode\WireCore\Foundation\Support\RowLock;
use NyonCode\WireSortable\Board\Board;
use NyonCode\WireSortable\Support\OrderWriter;

/**
 * Put a card in a lane, at a position.
 *
 * The lane is the record's column; the position is only kept when the board
 * has an order column, and then the lane it lands in is renumbered from zero —
 * the card at its drop, the others in the order they had. The lane is the lane
 * as the board reads it, through its own query, so a row the board hides is
 * neither counted nor written.
 *
 * The moved card is saved as a model, so its own events fire. Its siblings only
 * change position, and those that do are written in one statement
 * ({@see OrderWriter}) rather than a `save()` apiece — a drop at the top of a
 * long lane used to cost one UPDATE per card below it. Unless something listens
 * to the model's save or update events: then each sibling is still saved as a
 * model, as it always was, because an observer that keeps a search index or an
 * audit trail in step would otherwise stop hearing about them. One transaction,
 * with the lane read under a row lock, so two drops into one lane cannot
 * interleave and a lane is never read half-renumbered.
 */
final class MoveBoardCard
{
    public function __construct(private readonly OrderWriter $writer) {}

    public function execute(Board $board, Model $record, string $lane, int $position): void
    {
        DB::connection($record->getConnectionName())->transaction(function () use ($board, $record, $lane, $position): void {
            $record->setAttribute($board->getGroupBy(), $lane);

            $column = $board->getOrderColumn();

            if ($column === null) {
                $record->save();

                return;
            }

            $keyName = $record->getKeyName();

            // RowLock: a board's query may carry a relation's outer join, over
            // which PostgreSQL refuses a plain FOR UPDATE.
            /** @var array<array-key, mixed> $siblings key => current position, in lane order */
            $siblings = RowLock::forUpdate($board->getQuery()
                ->where($board->getGroupBy(), $lane)
                ->whereKeyNot($record->getKey()))
                ->pluck($column, $keyName)
                ->all();

            $keys = array_keys($siblings);
            $at = max(0, min($position, count($keys)));

            array_splice($keys, $at, 0, [$record->getKey()]);

            $writes = [];

            foreach ($keys as $index => $key) {
                if ($key === $record->getKey()) {
                    $record->setAttribute($column, $index);

                    continue;
                }

                if ((int) $siblings[$key] !== $index) {
                    $writes[$key] = $index;
                }
            }

            $record->save();

            if (! $this->observed($record)) {
                $this->writer->write($board->getQuery(), $column, $keyName, $writes);

                return;
            }

            foreach ($board->getQuery()->whereKey(array_keys($writes))->get() as $sibling) {
                $sibling->setAttribute($column, $writes[$sibling->getKey()]);
                $sibling->save();
            }
        });
    }

    /** Whether a `save()` of this model is heard by anything — an observer, a listener, a booted closure. */
    private function observed(Model $record): bool
    {
        $events = $record::getEventDispatcher();

        if ($events === null) {
            return false;
        }

        foreach (['saving', 'saved', 'updating', 'updated'] as $event) {
            if ($events->hasListeners('eloquent.'.$event.': '.$record::class)) {
                return true;
            }
        }

        return false;
    }
}
