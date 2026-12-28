<?php

namespace App\Filament\Pages;

use App\Models\Branch;
use App\Models\Business;
use App\Models\User;
use App\Services\Reporting\PlatformReportService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

class ReportsDashboard extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|UnitEnum|null $navigationGroup = 'Overview & Reports';

    protected static ?string $navigationLabel = 'Reports & Analytics';

    protected static ?string $title = 'Platform Reports & Analytics';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.pages.reports-dashboard';

    public ?string $dateFrom = null;

    public ?string $dateTo = null;

    public ?string $businessId = null;

    public ?string $branchId = null;

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user instanceof User && ($user->isSuperAdmin() || $user->can('reports.view'));
    }

    public function mount(): void
    {
        $this->dateFrom = now()->startOfMonth()->toDateString();
        $this->dateTo = now()->toDateString();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            return [
                'report' => null,
                'businesses' => [],
                'branches' => [],
                'exportQuery' => '',
            ];
        }

        $from = $this->dateFrom ? Carbon::parse($this->dateFrom)->startOfDay() : null;
        $to = $this->dateTo ? Carbon::parse($this->dateTo)->endOfDay() : null;
        $businessId = $this->businessId !== null && $this->businessId !== '' ? (int) $this->businessId : null;
        $branchId = $this->branchId !== null && $this->branchId !== '' ? (int) $this->branchId : null;

        $report = app(PlatformReportService::class)->buildReport(
            $user,
            $from,
            $to,
            $businessId,
            $branchId,
        );

        $businesses = Business::query()
            ->whereIn('id', $user->accessibleBusinessIds())
            ->orderBy('name')
            ->get(['id', 'name']);

        $branches = Branch::query()
            ->whereIn('id', $user->accessibleBranchIds())
            ->orderBy('name')
            ->get(['id', 'name']);

        $exportQuery = http_build_query(array_filter([
            'from' => $this->dateFrom,
            'to' => $this->dateTo,
            'business_id' => $businessId,
            'branch_id' => $branchId,
        ], fn ($v): bool => $v !== null && $v !== ''));

        return [
            'report' => $report,
            'businesses' => $businesses,
            'branches' => $branches,
            'exportQuery' => $exportQuery,
        ];
    }
}
