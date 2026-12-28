<?php

namespace App\Filament\Resources\InventoryReservations;

use App\Enums\BusinessCode;
use App\Filament\Resources\InventoryReservations\Pages\ListInventoryReservations;
use App\Models\InventoryReservation;
use App\Models\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

class InventoryReservationResource extends Resource
{
    protected static ?string $model = InventoryReservation::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|UnitEnum|null $navigationGroup = 'PITCH & THREAD';

    protected static ?string $navigationLabel = 'Stock Reservations';

    protected static ?int $navigationSort = 6;

    public static function canCreate(): bool
    {
        return false;
    }

    /**
     * @return Builder<Model>
     */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = Auth::user();

        if (! $user instanceof User) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->isSuperAdmin()) {
            return $query;
        }

        $branchIds = $user->accessibleBranchIds(BusinessCode::PitchAndThread);

        return $query->whereHas('branchInventory', fn (Builder $q) => $q->whereIn('branch_id', $branchIds));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('order.order_number')->label('Order')->searchable(),
                TextColumn::make('branchInventory.branch.name')->label('Branch'),
                TextColumn::make('branchInventory.variation.sku')->label('SKU')->searchable(),
                TextColumn::make('reservation_type')->label('Policy')->badge(),
                TextColumn::make('quantity')->label('Qty'),
                TextColumn::make('status')->badge(),
                TextColumn::make('expires_at')->dateTime()->sortable(),
                TextColumn::make('resolved_at')->dateTime()->placeholder('—'),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListInventoryReservations::route('/'),
        ];
    }
}
