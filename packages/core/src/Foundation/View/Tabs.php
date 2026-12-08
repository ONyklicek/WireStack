<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\View;

use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/**
 * Standalone tabs: <x-wire::tabs><x-wire::tab label="…">…</x-wire::tab>…</x-wire::tabs>.
 *
 * Switching is client-side (Alpine), with no Livewire roundtrip. The bar and the
 * active panel are drawn by the server: each panel records its label in the
 * TabRegistry while the slot renders, before this view draws the bar.
 */
class Tabs extends Component
{
    /** Handed to every <x-wire::tab> inside through `@aware`. */
    public TabRegistry $tabRegistry;

    public function __construct(public int $active = 0)
    {
        $this->tabRegistry = new TabRegistry($active);
    }

    public function render(): View
    {
        return view('wire-core::foundation.tabs');
    }
}
