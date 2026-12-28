<?php

namespace App\Services\Reporting;

use App\Enums\BusinessCode;
use App\Enums\DeliveryAssignmentStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Models\Branch;
use App\Models\BranchInventory;
use App\Models\Business;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Rider;
use App\Models\RiderAssignment;
use App\Models\User;
use App\Services\Admin\AdminAuditLogger;
use DateTimeInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PlatformReportService
{
    public function __construct(
        private readonly AdminAuditLogger $audit,
    ) {}

    /**
     * Resolve effective business and branch filter IDs bounded strictly by the user's authorization.
     *
     * @return array{business_ids: list<int>, branch_ids: list<int>}
     */
    public function resolveScope(User $user, ?int $businessId = null, ?int $branchId = null): array
    {
        if (! $user->isSuperAdmin() && ! $user->can('reports.view')) {
            throw new AuthorizationException('You do not have permission to view reports.');
        }

        $allowedBusinesses = $user->accessibleBusinessIds();
        $allowedBranches = $user->accessibleBranchIds($businessId);

        $businessIds = $businessId !== null
            ? array_values(array_intersect($allowedBusinesses, [$businessId]))
            : $allowedBusinesses;

        $branchIds = $branchId !== null
            ? array_values(array_intersect($allowedBranches, [$branchId]))
            : $allowedBranches;

        return [
            'business_ids' => $businessIds,
            'branch_ids' => $branchIds,
        ];
    }

    /**
     * Build complete consolidated & business-specific report metrics from PostgreSQL.
     *
     * @return array<string, mixed>
     */
    public function buildReport(
        User $user,
        ?DateTimeInterface $from = null,
        ?DateTimeInterface $to = null,
        ?int $businessId = null,
        ?int $branchId = null,
    ): array {
        $scope = $this->resolveScope($user, $businessId, $branchId);
        $bIds = $scope['business_ids'];
        $brIds = $scope['branch_ids'];

        $ordersBase = fn (): Builder => Order::query()
            ->whereIn('business_id', $bIds)
            ->whereIn('branch_id', $brIds)
            ->when($from !== null, fn (Builder $q) => $q->where('placed_at', '>=', $from))
            ->when($to !== null, fn (Builder $q) => $q->where('placed_at', '<=', $to));

        $totalOrders = $ordersBase()->count();
        $paidRevenue = (float) $ordersBase()->where('payment_status', PaymentStatus::Paid->value)->sum('total');
        $outstandingTotal = (float) $ordersBase()
            ->whereNotIn('status', [OrderStatus::Cancelled->value])
            ->whereIn('payment_status', [PaymentStatus::Pending->value, PaymentStatus::Failed->value])
            ->sum('total');
        $completedOrders = $ordersBase()->whereIn('status', [OrderStatus::Delivered->value, OrderStatus::Completed->value])->count();
        $cancelledOrders = $ordersBase()->where('status', OrderStatus::Cancelled->value)->count();
        $attentionOrders = $ordersBase()->where('status', OrderStatus::RequiresAttention->value)->count();

        // Business comparison
        $businesses = Business::query()->whereIn('id', $bIds)->orderBy('id')->get();
        $businessComparison = $businesses->map(function (Business $biz) use ($ordersBase): array {
            $bizOrders = $ordersBase()->where('business_id', $biz->id);

            return [
                'id' => $biz->id,
                'name' => $biz->name,
                'code' => $biz->code->value,
                'orders_count' => (clone $bizOrders)->count(),
                'paid_revenue' => (float) (clone $bizOrders)->where('payment_status', PaymentStatus::Paid->value)->sum('total'),
                'outstanding' => (float) (clone $bizOrders)
                    ->whereNotIn('status', [OrderStatus::Cancelled->value])
                    ->whereIn('payment_status', [PaymentStatus::Pending->value, PaymentStatus::Failed->value])
                    ->sum('total'),
            ];
        })->values()->all();

        // Branch comparison
        $branches = Branch::query()->whereIn('id', $brIds)->orderBy('id')->get();
        $branchComparison = $branches->map(function (Branch $branch) use ($ordersBase): array {
            $brOrders = $ordersBase()->where('branch_id', $branch->id);

            return [
                'id' => $branch->id,
                'name' => $branch->name,
                'city' => $branch->city,
                'orders_count' => (clone $brOrders)->count(),
                'paid_revenue' => (float) (clone $brOrders)->where('payment_status', PaymentStatus::Paid->value)->sum('total'),
                'completed_count' => (clone $brOrders)->whereIn('status', [OrderStatus::Delivered->value, OrderStatus::Completed->value])->count(),
            ];
        })->values()->all();

        // Restaurant & Reservation metrics
        $kitchenId = Business::query()->where('code', BusinessCode::LickAndBite->value)->value('id');
        $canViewKitchen = $kitchenId !== null && in_array((int) $kitchenId, $bIds, true);

        $reservationBase = fn (): Builder => Reservation::query()
            ->whereIn('branch_id', $brIds)
            ->when($from !== null, fn (Builder $q) => $q->whereDate('reservation_date', '>=', $from))
            ->when($to !== null, fn (Builder $q) => $q->whereDate('reservation_date', '<=', $to));

        $restaurant = $canViewKitchen ? [
            'orders_count' => $ordersBase()->where('business_id', $kitchenId)->count(),
            'paid_revenue' => (float) $ordersBase()->where('business_id', $kitchenId)->where('payment_status', PaymentStatus::Paid->value)->sum('total'),
            'reservations_total' => $reservationBase()->count(),
            'reservations_confirmed' => $reservationBase()->where('status', ReservationStatus::Confirmed->value)->count(),
            'reservations_pending' => $reservationBase()->where('status', ReservationStatus::Pending->value)->count(),
            'reservations_cancelled' => $reservationBase()->where('status', ReservationStatus::Cancelled->value)->count(),
            'reservations_guests' => (int) $reservationBase()->whereNotIn('status', [ReservationStatus::Cancelled->value, ReservationStatus::Rejected->value])->sum('guest_count'),
        ] : null;

        // Jersey sales & inventory metrics
        $jerseyId = Business::query()->where('code', BusinessCode::PitchAndThread->value)->value('id');
        $canViewJersey = $jerseyId !== null && in_array((int) $jerseyId, $bIds, true);

        $jersey = $canViewJersey ? [
            'orders_count' => $ordersBase()->where('business_id', $jerseyId)->count(),
            'paid_revenue' => (float) $ordersBase()->where('business_id', $jerseyId)->where('payment_status', PaymentStatus::Paid->value)->sum('total'),
            'total_stock_units' => (int) BranchInventory::query()->whereIn('branch_id', $brIds)->sum('quantity'),
            'reserved_stock_units' => (int) BranchInventory::query()->whereIn('branch_id', $brIds)->sum('reserved_quantity'),
            'low_stock_skus' => BranchInventory::query()
                ->whereIn('branch_id', $brIds)
                ->whereRaw('(quantity - reserved_quantity) <= low_stock_threshold AND (quantity - reserved_quantity) > 0')
                ->count(),
            'out_of_stock_skus' => BranchInventory::query()
                ->whereIn('branch_id', $brIds)
                ->whereRaw('(quantity - reserved_quantity) <= 0')
                ->count(),
        ] : null;

        // Payments summary
        $paymentsBase = fn (): Builder => Payment::query()
            ->whereHas('order', function (Builder $oq) use ($bIds, $brIds): void {
                $oq->whereIn('business_id', $bIds)->whereIn('branch_id', $brIds);
            })
            ->when($from !== null, fn (Builder $q) => $q->where('created_at', '>=', $from))
            ->when($to !== null, fn (Builder $q) => $q->where('created_at', '<=', $to));

        $payments = [
            'paid_count' => $paymentsBase()->where('status', PaymentStatus::Paid->value)->count(),
            'paid_amount' => (float) $paymentsBase()->where('status', PaymentStatus::Paid->value)->sum('amount'),
            'pending_count' => $paymentsBase()->where('status', PaymentStatus::Pending->value)->count(),
            'failed_count' => $paymentsBase()->where('status', PaymentStatus::Failed->value)->count(),
            'outstanding_order_balance' => $outstandingTotal,
        ];

        // Delivery & Rider performance
        $assignmentsBase = fn (): Builder => RiderAssignment::query()
            ->whereHas('order', function (Builder $oq) use ($bIds, $brIds): void {
                $oq->whereIn('business_id', $bIds)->whereIn('branch_id', $brIds);
            })
            ->when($from !== null, fn (Builder $q) => $q->where('assigned_at', '>=', $from))
            ->when($to !== null, fn (Builder $q) => $q->where('assigned_at', '<=', $to));

        $riders = Rider::query()
            ->with(['user:id,name', 'branch:id,name'])
            ->whereIn('branch_id', $brIds)
            ->where(function (Builder $q) use ($bIds): void {
                $q->whereNull('business_id')->orWhereIn('business_id', $bIds);
            })
            ->get()
            ->map(function (Rider $rider) use ($assignmentsBase): array {
                $delivered = $assignmentsBase()->where('rider_id', $rider->id)->where('status', DeliveryAssignmentStatus::Delivered->value)->count();
                $failed = $assignmentsBase()->where('rider_id', $rider->id)->where('status', DeliveryAssignmentStatus::Failed->value)->count();
                $active = $assignmentsBase()->where('rider_id', $rider->id)->whereIn('status', DeliveryAssignmentStatus::activeValues())->count();
                $resolved = $delivered + $failed;

                return [
                    'rider_id' => $rider->id,
                    'rider_name' => $rider->user->name ?? 'Rider #'.$rider->id,
                    'branch_name' => $rider->branch->name ?? '—',
                    'is_active' => $rider->is_active,
                    'is_available' => $rider->is_available,
                    'active' => $active,
                    'delivered' => $delivered,
                    'failed' => $failed,
                    'completion_rate' => $resolved > 0 ? round(($delivered / $resolved) * 100, 1) : 100.0,
                ];
            })
            ->values()
            ->all();

        $delivery = [
            'total_assignments' => $assignmentsBase()->count(),
            'active_assignments' => $assignmentsBase()->whereIn('status', DeliveryAssignmentStatus::activeValues())->count(),
            'delivered_assignments' => $assignmentsBase()->where('status', DeliveryAssignmentStatus::Delivered->value)->count(),
            'failed_assignments' => $assignmentsBase()->where('status', DeliveryAssignmentStatus::Failed->value)->count(),
            'riders' => $riders,
        ];

        return [
            'summary' => [
                'total_orders' => $totalOrders,
                'paid_revenue' => $paidRevenue,
                'outstanding_total' => $outstandingTotal,
                'completed_orders' => $completedOrders,
                'cancelled_orders' => $cancelledOrders,
                'requires_attention_orders' => $attentionOrders,
            ],
            'business_comparison' => $businessComparison,
            'branch_comparison' => $branchComparison,
            'restaurant' => $restaurant,
            'jersey' => $jersey,
            'payments' => $payments,
            'delivery' => $delivery,
        ];
    }

    /**
     * Stream a scoped CSV export for the requested report type and record an audit log entry.
     */
    public function exportCsv(
        User $user,
        string $reportType,
        ?DateTimeInterface $from = null,
        ?DateTimeInterface $to = null,
        ?int $businessId = null,
        ?int $branchId = null,
    ): StreamedResponse {
        $scope = $this->resolveScope($user, $businessId, $branchId);
        $bIds = $scope['business_ids'];
        $brIds = $scope['branch_ids'];

        $allowedTypes = ['orders', 'payments', 'reservations', 'jersey_inventory', 'rider_performance'];
        if (! in_array($reportType, $allowedTypes, true)) {
            abort(404, 'Unknown report export type.');
        }

        $this->audit->log(
            actor: $user,
            action: 'report.exported',
            description: "Exported {$reportType} CSV report.",
            businessId: $businessId,
            branchId: $branchId,
            metadata: [
                'report_type' => $reportType,
                'from' => $from?->format('Y-m-d'),
                'to' => $to?->format('Y-m-d'),
            ],
        );

        $filename = "{$reportType}_report_".now()->format('Ymd_His').'.csv';

        return response()->streamDownload(function () use ($reportType, $bIds, $brIds, $from, $to, $user, $businessId, $branchId): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }

            if ($reportType === 'orders') {
                fputcsv($out, ['Order Number', 'Business', 'Branch', 'Customer', 'Fulfillment', 'Status', 'Payment Method', 'Payment Status', 'Total (NGN)', 'Placed At']);
                Order::query()
                    ->with(['business:id,name', 'branch:id,name'])
                    ->whereIn('business_id', $bIds)
                    ->whereIn('branch_id', $brIds)
                    ->when($from !== null, fn (Builder $q) => $q->where('placed_at', '>=', $from))
                    ->when($to !== null, fn (Builder $q) => $q->where('placed_at', '<=', $to))
                    ->orderByDesc('placed_at')
                    ->each(function (Order $o) use ($out): void {
                        fputcsv($out, [
                            $this->csvSafe($o->order_number),
                            $this->csvSafe($o->business->name ?? ''),
                            $this->csvSafe($o->branch->name ?? ''),
                            $this->csvSafe($o->customer_name),
                            $this->csvSafe($o->fulfillment_method->label()),
                            $this->csvSafe($o->status->label()),
                            $this->csvSafe($o->payment_method->label()),
                            $this->csvSafe($o->payment_status->label()),
                            (string) $o->total,
                            $o->placed_at->toIso8601String(),
                        ]);
                    });
            } elseif ($reportType === 'payments') {
                fputcsv($out, ['Reference', 'Order Number', 'Business', 'Branch', 'Provider', 'Status', 'Amount (NGN)', 'Paid At']);
                Payment::query()
                    ->with(['order.business:id,name', 'order.branch:id,name'])
                    ->whereHas('order', fn (Builder $oq) => $oq->whereIn('business_id', $bIds)->whereIn('branch_id', $brIds))
                    ->when($from !== null, fn (Builder $q) => $q->where('created_at', '>=', $from))
                    ->when($to !== null, fn (Builder $q) => $q->where('created_at', '<=', $to))
                    ->orderByDesc('created_at')
                    ->each(function (Payment $p) use ($out): void {
                        fputcsv($out, [
                            $this->csvSafe($p->reference),
                            $this->csvSafe($p->order->order_number ?? ''),
                            $this->csvSafe($p->order?->business->name ?? ''),
                            $this->csvSafe($p->order?->branch->name ?? ''),
                            $this->csvSafe($p->provider),
                            $this->csvSafe($p->status->label()),
                            (string) $p->amount,
                            $p->paid_at?->toIso8601String() ?? '',
                        ]);
                    });
            } elseif ($reportType === 'reservations') {
                fputcsv($out, ['Code', 'Branch', 'Customer', 'Phone', 'Date', 'Time', 'Guests', 'Walk-In', 'Status']);
                Reservation::query()
                    ->with(['branch:id,name'])
                    ->whereIn('branch_id', $brIds)
                    ->when($from !== null, fn (Builder $q) => $q->whereDate('reservation_date', '>=', $from))
                    ->when($to !== null, fn (Builder $q) => $q->whereDate('reservation_date', '<=', $to))
                    ->orderByDesc('reservation_date')
                    ->each(function (Reservation $r) use ($out): void {
                        fputcsv($out, [
                            $this->csvSafe($r->reference),
                            $this->csvSafe($r->branch->name ?? ''),
                            $this->csvSafe($r->customer_name),
                            $this->csvSafe($r->customer_phone),
                            $r->reservation_date->format('Y-m-d'),
                            $this->csvSafe((string) $r->reservation_time),
                            (string) $r->guest_count,
                            $r->is_walk_in ? 'Yes' : 'No',
                            $this->csvSafe($r->status->label()),
                        ]);
                    });
            } elseif ($reportType === 'jersey_inventory') {
                fputcsv($out, ['Branch', 'Product', 'SKU', 'Size', 'Quantity', 'Reserved', 'Available', 'Low Stock Threshold']);
                BranchInventory::query()
                    ->with(['branch:id,name', 'variation.product:id,name'])
                    ->whereIn('branch_id', $brIds)
                    ->orderBy('branch_id')
                    ->each(function (BranchInventory $inv) use ($out): void {
                        fputcsv($out, [
                            $this->csvSafe($inv->branch->name ?? ''),
                            $this->csvSafe($inv->variation?->product->name ?? ''),
                            $this->csvSafe($inv->variation->sku ?? ''),
                            $this->csvSafe($inv->variation->size ?? ''),
                            (string) $inv->quantity,
                            (string) $inv->reserved_quantity,
                            (string) max(0, $inv->quantity - $inv->reserved_quantity),
                            (string) $inv->low_stock_threshold,
                        ]);
                    });
            } elseif ($reportType === 'rider_performance') {
                $report = $this->buildReport($user, $from, $to, $businessId, $branchId);
                fputcsv($out, ['Rider', 'Branch', 'Active Profile', 'Available', 'Active Deliveries', 'Delivered', 'Failed', 'Completion Rate (%)']);
                foreach ($report['delivery']['riders'] as $row) {
                    fputcsv($out, [
                        $this->csvSafe((string) $row['rider_name']),
                        $this->csvSafe((string) $row['branch_name']),
                        $row['is_active'] ? 'Yes' : 'No',
                        $row['is_available'] ? 'Yes' : 'No',
                        (string) $row['active'],
                        (string) $row['delivered'],
                        (string) $row['failed'],
                        (string) $row['completion_rate'],
                    ]);
                }
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Neutralize spreadsheet formula injection in CSV cell values.
     */
    private function csvSafe(string $value): string
    {
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }
}
