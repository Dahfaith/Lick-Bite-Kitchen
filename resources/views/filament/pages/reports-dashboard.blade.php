<x-filament-panels::page>
    <div class="space-y-6">
        {{-- Filter Controls --}}
        <x-filament::section heading="Report Filters" description="All metrics and exports are scoped to your authorized businesses and branches.">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div>
                    <label class="block text-xs font-medium text-gray-600 dark:text-gray-300">Date From</label>
                    <input
                        type="date"
                        wire:model.live="dateFrom"
                        class="mt-1 block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-900"
                    />
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 dark:text-gray-300">Date To</label>
                    <input
                        type="date"
                        wire:model.live="dateTo"
                        class="mt-1 block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-900"
                    />
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 dark:text-gray-300">Business</label>
                    <select
                        wire:model.live="businessId"
                        class="mt-1 block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-900"
                    >
                        <option value="">All Authorized Businesses</option>
                        @foreach ($businesses as $biz)
                            <option value="{{ $biz->id }}">{{ $biz->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 dark:text-gray-300">Branch</label>
                    <select
                        wire:model.live="branchId"
                        class="mt-1 block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-900"
                    >
                        <option value="">All Authorized Branches</option>
                        @foreach ($branches as $branch)
                            <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="mt-4 flex flex-wrap gap-2">
                <a
                    href="{{ route('admin.reports.export', ['type' => 'orders']) }}{{ $exportQuery ? '?'.$exportQuery : '' }}"
                    class="inline-flex items-center rounded-lg bg-amber-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-amber-500"
                >
                    Export Orders CSV
                </a>
                <a
                    href="{{ route('admin.reports.export', ['type' => 'payments']) }}{{ $exportQuery ? '?'.$exportQuery : '' }}"
                    class="inline-flex items-center rounded-lg bg-gray-800 px-3 py-1.5 text-xs font-semibold text-white hover:bg-gray-700"
                >
                    Export Payments CSV
                </a>
                <a
                    href="{{ route('admin.reports.export', ['type' => 'reservations']) }}{{ $exportQuery ? '?'.$exportQuery : '' }}"
                    class="inline-flex items-center rounded-lg bg-gray-800 px-3 py-1.5 text-xs font-semibold text-white hover:bg-gray-700"
                >
                    Export Reservations CSV
                </a>
                <a
                    href="{{ route('admin.reports.export', ['type' => 'jersey_inventory']) }}{{ $exportQuery ? '?'.$exportQuery : '' }}"
                    class="inline-flex items-center rounded-lg bg-gray-800 px-3 py-1.5 text-xs font-semibold text-white hover:bg-gray-700"
                >
                    Export Jersey Inventory CSV
                </a>
                <a
                    href="{{ route('admin.reports.export', ['type' => 'rider_performance']) }}{{ $exportQuery ? '?'.$exportQuery : '' }}"
                    class="inline-flex items-center rounded-lg bg-gray-800 px-3 py-1.5 text-xs font-semibold text-white hover:bg-gray-700"
                >
                    Export Rider Performance CSV
                </a>
            </div>
        </x-filament::section>

        @if ($report)
            {{-- Consolidated KPI Cards --}}
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <x-filament::section>
                    <p class="text-xs font-medium text-gray-500">Total Orders</p>
                    <p class="mt-1 text-2xl font-bold">{{ number_format($report['summary']['total_orders']) }}</p>
                    <p class="mt-1 text-xs text-gray-500">{{ $report['summary']['completed_orders'] }} completed &middot; {{ $report['summary']['cancelled_orders'] }} cancelled</p>
                </x-filament::section>
                <x-filament::section>
                    <p class="text-xs font-medium text-gray-500">Verified Paid Revenue</p>
                    <p class="mt-1 text-2xl font-bold text-emerald-600">&#8358;{{ number_format($report['summary']['paid_revenue'], 2) }}</p>
                    <p class="mt-1 text-xs text-gray-500">{{ $report['payments']['paid_count'] }} paid transaction(s)</p>
                </x-filament::section>
                <x-filament::section>
                    <p class="text-xs font-medium text-gray-500">Outstanding Balance</p>
                    <p class="mt-1 text-2xl font-bold text-amber-600">&#8358;{{ number_format($report['summary']['outstanding_total'], 2) }}</p>
                    <p class="mt-1 text-xs text-gray-500">{{ $report['payments']['failed_count'] }} failed payment(s)</p>
                </x-filament::section>
                <x-filament::section>
                    <p class="text-xs font-medium text-gray-500">Requires Attention</p>
                    <p class="mt-1 text-2xl font-bold text-rose-600">{{ number_format($report['summary']['requires_attention_orders']) }}</p>
                    <p class="mt-1 text-xs text-gray-500">Late payment / stock resolution queue</p>
                </x-filament::section>
            </div>

            {{-- Business & Branch Comparisons --}}
            <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                <x-filament::section heading="Business Comparison">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead class="border-b text-xs text-gray-500 uppercase">
                                <tr>
                                    <th class="py-2">Business</th>
                                    <th class="py-2 text-right">Orders</th>
                                    <th class="py-2 text-right">Paid Revenue</th>
                                    <th class="py-2 text-right">Outstanding</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y">
                                @forelse ($report['business_comparison'] as $row)
                                    <tr>
                                        <td class="py-2 font-medium">{{ $row['name'] }}</td>
                                        <td class="py-2 text-right">{{ number_format($row['orders_count']) }}</td>
                                        <td class="py-2 text-right">&#8358;{{ number_format($row['paid_revenue'], 2) }}</td>
                                        <td class="py-2 text-right">&#8358;{{ number_format($row['outstanding'], 2) }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="py-4 text-center text-gray-500">No business data in selected range.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </x-filament::section>

                <x-filament::section heading="Branch Comparison">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead class="border-b text-xs text-gray-500 uppercase">
                                <tr>
                                    <th class="py-2">Branch</th>
                                    <th class="py-2 text-right">Orders</th>
                                    <th class="py-2 text-right">Completed</th>
                                    <th class="py-2 text-right">Paid Revenue</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y">
                                @forelse ($report['branch_comparison'] as $row)
                                    <tr>
                                        <td class="py-2 font-medium">{{ $row['name'] }} ({{ $row['city'] }})</td>
                                        <td class="py-2 text-right">{{ number_format($row['orders_count']) }}</td>
                                        <td class="py-2 text-right">{{ number_format($row['completed_count']) }}</td>
                                        <td class="py-2 text-right">&#8358;{{ number_format($row['paid_revenue'], 2) }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="py-4 text-center text-gray-500">No branch data in selected range.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </x-filament::section>
            </div>

            {{-- Module-Specific Summaries --}}
            <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                @if ($report['restaurant'])
                    <x-filament::section heading="Lick & Bite Kitchen — Sales & Reservations">
                        <dl class="grid grid-cols-2 gap-3 text-sm">
                            <div><dt class="text-xs text-gray-500">Restaurant Orders</dt><dd class="font-bold">{{ number_format($report['restaurant']['orders_count']) }}</dd></div>
                            <div><dt class="text-xs text-gray-500">Paid Sales</dt><dd class="font-bold">&#8358;{{ number_format($report['restaurant']['paid_revenue'], 2) }}</dd></div>
                            <div><dt class="text-xs text-gray-500">Total Reservations</dt><dd class="font-bold">{{ number_format($report['restaurant']['reservations_total']) }}</dd></div>
                            <div><dt class="text-xs text-gray-500">Confirmed / Pending</dt><dd class="font-bold">{{ $report['restaurant']['reservations_confirmed'] }} / {{ $report['restaurant']['reservations_pending'] }}</dd></div>
                            <div><dt class="text-xs text-gray-500">Active Guests Booked</dt><dd class="font-bold">{{ number_format($report['restaurant']['reservations_guests']) }}</dd></div>
                            <div><dt class="text-xs text-gray-500">Cancelled Reservations</dt><dd class="font-bold">{{ number_format($report['restaurant']['reservations_cancelled']) }}</dd></div>
                        </dl>
                    </x-filament::section>
                @endif

                @if ($report['jersey'])
                    <x-filament::section heading="PITCH & THREAD — Sales & Inventory Health">
                        <dl class="grid grid-cols-2 gap-3 text-sm">
                            <div><dt class="text-xs text-gray-500">Jersey Orders</dt><dd class="font-bold">{{ number_format($report['jersey']['orders_count']) }}</dd></div>
                            <div><dt class="text-xs text-gray-500">Paid Sales</dt><dd class="font-bold">&#8358;{{ number_format($report['jersey']['paid_revenue'], 2) }}</dd></div>
                            <div><dt class="text-xs text-gray-500">Total Stock Units</dt><dd class="font-bold">{{ number_format($report['jersey']['total_stock_units']) }}</dd></div>
                            <div><dt class="text-xs text-gray-500">Reserved Units</dt><dd class="font-bold">{{ number_format($report['jersey']['reserved_stock_units']) }}</dd></div>
                            <div><dt class="text-xs text-gray-500">Low-Stock SKUs</dt><dd class="font-bold text-amber-600">{{ number_format($report['jersey']['low_stock_skus']) }}</dd></div>
                            <div><dt class="text-xs text-gray-500">Out-of-Stock SKUs</dt><dd class="font-bold text-rose-600">{{ number_format($report['jersey']['out_of_stock_skus']) }}</dd></div>
                        </dl>
                    </x-filament::section>
                @endif
            </div>

            {{-- Rider Performance --}}
            <x-filament::section heading="Delivery & Rider Performance">
                <div class="mb-3 flex flex-wrap gap-4 text-xs text-gray-600 dark:text-gray-300">
                    <span>Total Assignments: <strong>{{ $report['delivery']['total_assignments'] }}</strong></span>
                    <span>Active: <strong>{{ $report['delivery']['active_assignments'] }}</strong></span>
                    <span>Delivered: <strong>{{ $report['delivery']['delivered_assignments'] }}</strong></span>
                    <span>Failed: <strong>{{ $report['delivery']['failed_assignments'] }}</strong></span>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="border-b text-xs text-gray-500 uppercase">
                            <tr>
                                <th class="py-2">Rider</th>
                                <th class="py-2">Branch</th>
                                <th class="py-2 text-right">Active</th>
                                <th class="py-2 text-right">Delivered</th>
                                <th class="py-2 text-right">Failed</th>
                                <th class="py-2 text-right">Completion Rate</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            @forelse ($report['delivery']['riders'] as $r)
                                <tr>
                                    <td class="py-2 font-medium">{{ $r['rider_name'] }}</td>
                                    <td class="py-2">{{ $r['branch_name'] }}</td>
                                    <td class="py-2 text-right">{{ $r['active'] }}</td>
                                    <td class="py-2 text-right">{{ $r['delivered'] }}</td>
                                    <td class="py-2 text-right">{{ $r['failed'] }}</td>
                                    <td class="py-2 text-right">{{ $r['completion_rate'] }}%</td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="py-4 text-center text-gray-500">No riders configured within your authorized scope.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
