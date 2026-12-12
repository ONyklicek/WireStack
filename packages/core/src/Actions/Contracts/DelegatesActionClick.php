<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Actions\Contracts;

/**
 * A click resolver whose host makes the call itself.
 *
 * An action rendered through one of these carries its click expression as data
 * (`data-wire-click`, plus `data-wire-island` for an action that opens a modal)
 * instead of as `wire:click`, and no `wire:key`. One delegated listener calls the
 * method on the component the button belongs to, with the button as the call's
 * origin — so the request, the island it targets and the `data-loading` the
 * button wears while it runs are the ones `wire:click` would have produced.
 *
 * Why a host wants that: Livewire looks up the component of every element that
 * carries a `wire:` attribute when it starts, and that lookup walks back over the
 * element's previous siblings at every level. In a table every row's buttons pay
 * a walk over every row before them, so start-up grows with the square of the
 * rows. A button without the attribute costs nothing until it is clicked.
 *
 * Only what can be reproduced exactly is delegated: an action with a loading
 * indicator (its `wire:loading` spans are attributes too), with `wire:click`
 * modifiers, or with an expression that is not a plain `method('a', 'b')` call
 * renders as it always did.
 */
interface DelegatesActionClick extends ResolvesActionClick {}
