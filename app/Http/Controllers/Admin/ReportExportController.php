<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Reporting\PlatformReportService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportExportController extends Controller
{
    public function __invoke(Request $request, string $type, PlatformReportService $reportService): StreamedResponse
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user === null || ! $user->is_active || (! $user->isSuperAdmin() && ! $user->can('reports.view'))) {
            abort(403, 'You do not have permission to export reports.');
        }

        $from = $request->filled('from') ? Carbon::parse((string) $request->query('from'))->startOfDay() : null;
        $to = $request->filled('to') ? Carbon::parse((string) $request->query('to'))->endOfDay() : null;
        $businessId = $request->filled('business_id') ? (int) $request->query('business_id') : null;
        $branchId = $request->filled('branch_id') ? (int) $request->query('branch_id') : null;

        return $reportService->exportCsv($user, $type, $from, $to, $businessId, $branchId);
    }
}
