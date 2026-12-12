<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Forms\Runtime;

use Closure;
use Livewire\Component;
use Livewire\ComponentHook;
use NyonCode\WireForms\Concerns\InteractsWithFieldActions;

use function Livewire\store;

/**
 * Gives a search that changed the state back the render every search used to have.
 *
 * A remote select's search and an editor's mention lookup are renderless when
 * they change nothing ({@see InteractsWithFieldActions}).
 * Livewire decides that before the calls run, so a search callback that wrote
 * the state after all — `$set`, a property, a model edited in place — would
 * leave a page that does not show what it wrote. This hook turns the render back
 * on for that request, exactly as it was before searches became renderless:
 *
 *  - after a call, if a search of the request changed the state, it asks for the
 *    render with Livewire's own `forceRender()`, which turns the skip Livewire
 *    applies after the calls into a no-op;
 *  - a skip a call asks for itself (`skipRender()` inside a method) still stands,
 *    as it always did — so before each call the force is lifted again, and only
 *    put back when that call did not ask to skip.
 *
 * A force somebody else set is never touched: only the one this hook set is
 * lifted. A `ComponentHook`, not a method on the trait, because the trait is also
 * used by classes that are not Livewire components.
 */
final class SearchRenderGuard extends ComponentHook
{
    /** Set by a search that changed the state ({@see wroteState()}). */
    private const WROTE = 'wireFormsSearchWroteState';

    /** A call of this request asked to skip the render itself. */
    private const ASKED_TO_SKIP = 'wireFormsCallAskedToSkip';

    /** The `forceRender` in the store is this hook's. */
    private const FORCED = 'wireFormsSearchForcedRender';

    /** A search of `$component`'s current request changed its state. */
    public static function wroteState(object $component): void
    {
        if ($component instanceof Component) {
            store($component)->set(self::WROTE, true);
        }
    }

    /**
     * @param  mixed  $method
     * @param  mixed  $params
     * @param  mixed  $returnEarly
     * @return Closure(): void
     */
    public function call($method, $params, $returnEarly)
    {
        $store = store($this->component);

        // Lift this hook's own force for the call, so a skip the call asks for
        // is recorded the way it would have been.
        if ($store->get(self::FORCED, false)) {
            $store->unset('forceRender');
            $store->set(self::FORCED, false);
        }

        $skippedBefore = (bool) $store->get('skipRender', false);

        return function () use ($store, $skippedBefore): void {
            if (! $skippedBefore && $store->get('skipRender', false)) {
                $store->set(self::ASKED_TO_SKIP, true);
            }

            if (! $store->get(self::WROTE, false)
                || $store->get(self::ASKED_TO_SKIP, false)
                || $store->has('forceRender')) {
                return;
            }

            $this->component->forceRender();
            $store->set(self::FORCED, true);
        };
    }
}
