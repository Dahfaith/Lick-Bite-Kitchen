<?php

namespace App\Filament\Widgets;

use App\Models\User;
use App\Services\Reporting\PlatformReportService;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Auth;

class PlatformOverviewStatsWidget extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        $user = Auth::user();

        if (! $user instanceof User || (! $user->isSuperAdmin() && ! $user->can('reports.view'))) {
            return [];
        }

        $report = app(PlatformReportService::class)->buildReport($user);
        $summary = $report['summary'];
        $delivery = $report['delivery'];

        return [
            Stat::make('Total Orders', number_format((int) $summary['total_orders']))
                ->description("{$summary['completed_orders']} completed · {$summary['cancelled_orders']} cancelled")
                ->color('primary'),

            Stat::make('Verified Paid Revenue', '₦'.number_format((float) $summary['paid_revenue'], 2))
                ->description('Confirmed paid orders across authorized scope')
                ->color('success'),

            Stat::make('Outstanding / Unpaid', '₦'.number_format((float) $summary['outstanding_total'], 2))
                ->description('Pending Paystack, COD & Pay on Pickup balances')
                ->color((float) $summary['outstanding_total'] > 0 ? 'warning' : 'gray'),

            Stat::make('Active Deliveries / Attention', "{$delivery['active_assignments']} active · {$summary['requires_attention_orders']} attention")
                ->description("{$delivery['delivered_assignments']} delivered · {$delivery['failed_assignments']} failed")
                ->color((int) $summary['requires_attention_orders'] > 0 ? 'danger' : 'info'),
        ];
    }
}
