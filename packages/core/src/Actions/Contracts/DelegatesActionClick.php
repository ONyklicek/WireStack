<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Actions\Contracts;

use Illuminate\Database\Eloquent\Model;
use NyonCode\WireCore\Actions\BaseAction;

/**
 * A click resolver whose host makes the call itself.
 *
 * An action rendered through one of these carries data attributes the host
 * names ({@see delegatedAttributes()}) instead of `wire:click`, and no
 * `wire:key`. The host's own listener reads them and makes the call on the
 * component the button belongs to, with the button as the call's origin.
 *
 * Why a host wants that: Livewire looks up the component of every element that
 * carries a `wire:` attribute when it starts, and that lookup walks back over the
 * element's previous siblings at every level. In a table every row's buttons pay
 * a walk over every row before them, so start-up grows with the square of the
 * rows. A button without the attribute costs nothing until it is clicked.
 *
 * The attributes are data, never an expression: a listener that evaluated a
 * method name or arguments from an attribute would turn any HTML that reaches
 * the page with that attribute — rich content, an HTML column, a notification
 * body — into a Livewire call that a sanitizer stripping `wire:click` knows
 * nothing about. So the host maps what the attributes name onto its own fixed
 * calls, and checks they were rendered by it (a table seals them per mount).
 *
 * Only what can be reproduced exactly is delegated: an action with a loading
 * indicator (its `wire:loading` spans are attributes too) or `wire:click`
 * modifiers renders as it always did, and so does any action this method
 * answers `null` for.
 */
interface DelegatesActionClick extends ResolvesActionClick
{
    /**
     * The attributes the host's listener reads for this action on this record
     * — names and raw values, escaped by the renderer — or `null` to render
     * `wire:click` as usual.
     *
     * @return array<string, string>|null
     */
    public function delegatedAttributes(BaseAction $action, ?Model $record): ?array;
}
