<?php

declare(strict_types=1);

namespace Workbench\App\Livewire\Previews;

use NyonCode\WireCore\Widgets\Dashboard;
use NyonCode\WireCore\Widgets\Stat;
use NyonCode\WireCore\Widgets\StatsOverviewWidget;

/**
 * The customisable dashboard the widgets docs declare, word for word.
 *
 * Not in `Dashboards/` and registered nowhere: it is the fixture behind one
 * screenshot, reached only through {@see SalesDashboardPreview}, so it must not
 * join the workbench's menu or claim the `sales` key in any zone.
 */
final class SalesDashboard extends Dashboard
{
    public function customisable(): bool
    {
        return true;
    }

    public function widgets(): array
    {
        return [
            StatsOverviewWidget::make()->key('revenue')->heading('Revenue')
                ->stats([Stat::make('This month', '84.2K')]),
            StatsOverviewWidget::make()->key('orders')->heading('Orders')
                ->stats([Stat::make('Open', '128')]),
            StatsOverviewWidget::make()->key('churn')->heading('Churn')
                ->stats([Stat::make('Rate', '1.8%')]),
            StatsOverviewWidget::make()->key('capacity')->heading('Capacity')
                ->stats([Stat::make('Seats used', '96%')]),
        ];
    }
}
