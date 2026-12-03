<?php

declare(strict_types=1);

namespace NyonCode\WireTable\Concerns;

use Exception;
use NyonCode\WireTable\Exceptions\FillRequestException;
use NyonCode\WireTable\Services\CellFillWriter;
use NyonCode\WireTable\Support\CellFill;

/**
 * The Livewire endpoint behind the fill handle.
 *
 * A host concern: this is the method the browser calls, so it stays on the
 * component. It parses the payload, refuses a table that never offered the
 * affordance, and hands the work to {@see CellFillWriter} — the writing itself
 * is not in here, and neither is any decision about a record.
 *
 * Like `updateTableCell()` it renders the table afterwards by default: a fill
 * moves many rows at once, so summaries and rollups are the first thing to go
 * stale. Each filled cell still reconciles from the per-record results — the
 * render is what everything *around* the range needs. `refreshAfterEdit(false)`
 * on the table restores the old skip-the-render behaviour for both endpoints.
 */
trait CanFillCells
{
    /**
     * Write one value to many records, in one request.
     *
     * The payload is a *list* of `{column, value, records}` entries, where
     * `records` maps record key to the optimistic-lock version the client held.
     * The vertical fill sends a single entry; the shape is a list so horizontal
     * and rectangular fill need no second endpoint.
     *
     * @param  array<int, array<string, mixed>>  $fills
     * @return array{success: bool, results: array<string, array<string, array<string, mixed>>>, message: string|null}
     */
    public function fillTableCells(array $fills): array
    {
        // A write that reached the server finishes here, whatever the browser
        // does next: closing the tab mid-request must not leave half of an edit
        // the user saw as sent. See core editable/leave-guard.js for the half
        // that never left the browser.
        ignore_user_abort(true);

        $this->skipTableRenderAfterWrite();

        $table = $this->getTable();

        // The endpoint is public on the component, so a client could call it
        // against a table that never rendered a handle. Honour the opt-in here,
        // not only in the view.
        if (! $table->isFillHandleEnabled()) {
            return $this->fillRefused(__('wire-table::messages.fill_not_enabled'));
        }

        try {
            $result = app(CellFillWriter::class)
                ->write($table, CellFill::listFromPayload($fills), static::class);

            // A fill is deliberately not all-or-nothing — one row can lose its
            // race while the rest land — so anything written at all retires the
            // cached slices.
            if ($result->wroteAnything()) {
                $this->announceTableWrite();
            }

            return $result->toArray();
        } catch (FillRequestException $e) {
            // A malformed payload or a request over the cap: the message is ours
            // and says what to change.
            return $this->fillRefused(__('wire-table::messages.fill_error', ['error' => $e->getMessage()]));
        } catch (Exception $e) {
            // A failed write: its words are the database's, for the log only.
            // Either way the client gets an answer, never a raised exception —
            // the caller is an Alpine controller waiting on a result shape, and
            // an escaped throw would strand every dragged cell.
            report($e);

            return $this->fillRefused(__('wire-table::messages.fill_error', ['error' => __('wire-table::messages.save_failed')]));
        }
    }

    /**
     * @return array{success: bool, results: array<string, array<string, array<string, mixed>>>, message: string|null}
     */
    private function fillRefused(string $message): array
    {
        // Nothing was written, so nothing the table shows moved.
        $this->skipTableRender();

        return ['success' => false, 'results' => [], 'message' => $message];
    }
}
