<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\Support;

use Closure;
use Livewire\Component;
use Livewire\ComponentHook;

use function Livewire\before;
use function Livewire\invade;
use function Livewire\store;

/**
 * Lets a skipped render skip the island the request was aimed at, too.
 *
 * `skipRender()` skips the component's view. A call aimed at an island renders
 * that island anyway: Livewire queues the island's render after the method
 * returns, whatever the method decided. So a surface that says "nothing moved,
 * answer with nothing" — a refused cell write, a cell validated without saving,
 * a poll that found no change — still answered with its whole island when the
 * browser had aimed the call at one: on a 25-row editable grid, 170 views and
 * 665 KB for a value that was refused.
 *
 * {@see decline()} names the island the skip is about. The island is left out only
 * when the skip stands for the whole request: every call in it skipped (Livewire's
 * synthetic `$commit` aside), no property was updated, and nothing took the skip
 * back ({@see revoke()}). One call that did not skip is enough for the island to
 * render as before — the same rule the component's own skip follows.
 */
final class IslandRenderSkip extends ComponentHook
{
    private const SKIPS_KEY = 'wireIslandSkips';

    private const COUNT_KEY = 'wireIslandSkipCount';

    private const NEEDED_KEY = 'wireIslandRenderNeeded';

    private const SYNTHETIC_COMMIT = '$commit';

    /**
     * Registered before Livewire's own `before('dehydrate')`, which renders the
     * queued islands: the hook is registered in the register phase, Livewire's
     * features in the boot phase.
     */
    public static function provide(): void
    {
        before('dehydrate', function ($component): void {
            if ($component instanceof Component) {
                self::apply($component);
            }
        });
    }

    /** The table — or any surface — decided this request leaves `$island` as it is. */
    public static function decline(object $component, string $island): void
    {
        if (! $component instanceof Component) {
            return;
        }

        $skips = store($component)->get(self::SKIPS_KEY, []);
        $skips[$island] = true;

        store($component)->set(self::SKIPS_KEY, $skips);
        store($component)->set(self::COUNT_KEY, (int) store($component)->get(self::COUNT_KEY, 0) + 1);
    }

    /** Something in this request changed what the island shows after all. */
    public static function revoke(object $component): void
    {
        if ($component instanceof Component) {
            store($component)->set(self::NEEDED_KEY, true);
        }
    }

    /**
     * @param  mixed  $propertyName
     * @param  mixed  $fullPath
     * @param  mixed  $newValue
     * @return Closure(): void
     */
    public function update($propertyName, $fullPath, $newValue)
    {
        store($this->component)->set(self::NEEDED_KEY, true);

        return function () {};
    }

    /**
     * @param  mixed  $method
     * @param  mixed  $params
     * @param  mixed  $returnEarly
     * @return Closure(): void
     */
    public function call($method, $params, $returnEarly)
    {
        $before = $this->count();
        $synthetic = $method === self::SYNTHETIC_COMMIT;

        return function () use ($before, $synthetic): void {
            // A call that did not skip needs whatever it was aimed at.
            if (! $synthetic && $this->count() === $before) {
                store($this->component)->set(self::NEEDED_KEY, true);
            }
        };
    }

    private function count(): int
    {
        return (int) store($this->component)->get(self::COUNT_KEY, 0);
    }

    private static function apply(Component $component): void
    {
        $skips = store($component)->get(self::SKIPS_KEY, []);

        if ($skips === [] || store($component)->get(self::NEEDED_KEY, false)) {
            return;
        }

        $proxy = invade($component);
        $proxy->implicitIslandMorphs = array_diff_key($proxy->implicitIslandMorphs, $skips);
    }
}
