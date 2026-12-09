<?php

declare(strict_types=1);

namespace NyonCode\WireTable\Concerns;

use Closure;
use NyonCode\WireTable\Support\TableGestures;
use NyonCode\WireTable\Table;

/**
 * The table's side of the gesture layer: which desktop pointer/keyboard
 * gestures this table offers.
 *
 * Configuration only — {@see TableGestures} owns the vocabulary and the
 * defaults, this trait owns where a table keeps its copy and what each
 * capability means once the table's own shape is taken into account (a sweep
 * needs a selectable table, the keyboard layer is auto-on for a grid).
 *
 * @phpstan-require-extends Table
 */
trait HasGestures
{
    /** Resolved lazily from `config('wire-table.defaults.gestures')`. */
    protected ?TableGestures $gestures = null;

    /** Opt-in mount-on-first-open row menus — {@see lazyRowMenus()}. */
    protected bool $lazyRowMenus = false;

    /** Whether rows can be selected at all — the prerequisite of every selection gesture. */
    abstract public function isSelectable(): bool;

    /** Whether the keyboard drives this table row by row. */
    abstract public function usesGridSemantics(): bool;

    /**
     * Switch the desktop gesture layer — keyboard grid navigation, range
     * selection, the drag sweep, the right-click menu, the `?` help and the fill
     * handle — on, off, or capability by capability:
     *
     *   $table->gestures();                  // the desktop-app table
     *   $table->gestures(false);             // not even the quiet ones
     *   $table->gestures(fn (TableGestures $g) => $g->keyboard()->dragSelect(false));
     *
     * Keyboard navigation and the drag sweep are off until this says otherwise
     * ({@see TableGestures::defaults()}), so `gestures()` with no argument is the
     * call that turns an ordinary table into an application.
     *
     * The closure receives this table's gestures (seeded from the config
     * default) and configures them in place; its return value is ignored, so
     * both a fluent chain and a multi-line body work.
     *
     * @param  bool|Closure(TableGestures): mixed|TableGestures  $gestures
     */
    public function gestures(bool|Closure|TableGestures $gestures = true): static
    {
        if ($gestures instanceof TableGestures) {
            $this->gestures = $gestures;

            return $this;
        }

        if (is_bool($gestures)) {
            $this->gestures = $gestures ? TableGestures::all() : TableGestures::none();

            return $this;
        }

        $gestures($this->getGestures());

        return $this;
    }

    /**
     * This table's gesture permissions, seeded once from the project default.
     */
    public function getGestures(): TableGestures
    {
        /** @var bool|array<string, bool>|null $default */
        $default = config('wire-table.defaults.gestures');

        return $this->gestures ??= TableGestures::fromConfig($default);
    }

    /**
     * Put a row's right-click menu into the page the first time it opens,
     * instead of every row's menu as the page starts.
     *
     * By default each row's menu is an `x-teleport` template: Alpine clones it
     * into `<body>` and starts it as the page loads, so a 500-row page carries
     * 500 live panels, and a sort or a page change tears them all down and
     * clones them again. With this on, the row ships the same markup in an inert
     * template and the record-actions controller mounts it on first open — the
     * same clone, scope and back link `x-teleport` makes, taken on demand.
     *
     * Opt-in, because it trades two things away: a menu that has never opened
     * is not in the DOM (a test or a script that looks for it before opening
     * finds nothing), and its first open pays for the mount. Nothing else
     * changes — the items, their calls, the keyboard, the touch items.
     */
    public function lazyRowMenus(bool $condition = true): static
    {
        $this->lazyRowMenus = $condition;

        return $this;
    }

    /** Whether a row's menu is mounted on its first open — {@see lazyRowMenus()}. */
    public function usesLazyRowMenus(): bool
    {
        return $this->lazyRowMenus;
    }

    /**
     * Whether the mouse may sweep down the checkbox column to select a block —
     * a selectable table with the gesture allowed.
     */
    public function usesDragSelect(): bool
    {
        return $this->getGestures()->allowsDragSelect() && $this->isSelectable();
    }

    /**
     * Whether Shift/mod clicks and Shift+arrows work a range. Same prerequisite:
     * there has to be a selection for a range to grow in.
     */
    public function usesRangeSelection(): bool
    {
        return $this->getGestures()->allowsRangeSelection() && $this->isSelectable();
    }

    /**
     * Whether `?` opens the shortcut help. It is read by the keyboard layer, so
     * it can never outlive it — {@see usesGridSemantics()}.
     */
    public function usesShortcutHelp(): bool
    {
        return $this->getGestures()->allowsShortcutHelp() && $this->usesGridSemantics();
    }

    /**
     * Whether rows carry the active-row marker: the row the keyboard, a range or
     * a sweep continues from has to be visible, and every one of those gestures
     * needs somewhere to grow from.
     *
     * A table left with nothing but a declared click action does not mark
     * anything — a click there opens the record and moves on; a highlighted row
     * left behind would be an application affordance on a page that asked for
     * none.
     */
    public function usesActiveRowMarker(): bool
    {
        return $this->usesGridSemantics()
            || $this->usesRangeSelection()
            || $this->usesDragSelect();
    }

    /**
     * The mouse half of the gesture layer, as the delegated controller consumes
     * it. Separate from the keyboard config: a table may sweep and range with
     * the keyboard layer switched off entirely.
     *
     * @return array{sweep: bool, ranges: bool}
     */
    public function getGestureConfig(): array
    {
        return [
            'sweep' => $this->usesDragSelect(),
            'ranges' => $this->usesRangeSelection(),
        ];
    }
}
