<?php

namespace App\Filament\Widgets;

use App\Models\Order;
use App\Models\User;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class RecentOrdersWidget extends TableWidget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Recent Orders Across Authorized Branches';

    public function table(Table $table): Table
    {
        return $table
            ->query(function (): Builder {
                $user = Auth::user();
                $query = Order::query()->with(['business', 'branch']);

                if (! $user instanceof User) {
                    return $query->whereRaw('1 = 0');
                }

                if ($user->isSuperAdmin()) {
                    return $query->latest('placed_at')->limit(10);
                }

                return $query
                    ->whereIn('business_id', $user->accessibleBusinessIds())
                    ->whereIn('branch_id', $user->accessibleBranchIds())
                    ->latest('placed_at')
                    ->limit(10);
            })
            ->columns([
                TextColumn::make('order_number')->label('Order #')->searchable(),
                TextColumn::make('business.name')->label('Business')->badge(),
                TextColumn::make('branch.name')->label('Branch'),
                TextColumn::make('customer_name')->label('Customer'),
                TextColumn::make('status')->badge(),
                TextColumn::make('payment_status')->badge(),
                TextColumn::make('total')->money('NGN'),
                TextColumn::make('placed_at')->since(),
            ])
            ->paginated(false);
    }
}
