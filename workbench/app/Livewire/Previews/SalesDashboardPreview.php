<?php

declare(strict_types=1);

namespace Workbench\App\Livewire\Previews;

use Illuminate\Contracts\View\View;
use NyonCode\WirePanels\Resources\Pages\DashboardPage;

/**
 * A real `DashboardPage` over {@see SalesDashboard}: the Customise / Save /
 * Cancel / Reset controls are the page's own, not the hand-written ones of
 * `widgets-editable`, so the shot shows what an application gets.
 *
 * The only addition is a frame with `data-preview-root` round the page's own
 * view, for the capture to clip to.
 */
class SalesDashboardPreview extends DashboardPage
{
    protected static ?string $dashboard = SalesDashboard::class;

    /** Mounted by the capture view with a variant; this page has only one. */
    public string $variant = '';

    public function render(): View
    {
        return view('livewire.previews.widget-dashboard-page', ['page' => parent::render()]);
    }
}
