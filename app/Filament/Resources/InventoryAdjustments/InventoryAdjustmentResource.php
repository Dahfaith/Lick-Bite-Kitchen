<?php

namespace App\Filament\Resources\InventoryAdjustments;

use App\Enums\BusinessCode;
use App\Filament\Resources\InventoryAdjustments\Pages\ListInventoryAdjustments;
use App\Models\InventoryAdjustment;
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

class InventoryAdjustmentResource extends Resource
{
    protected static ?string $model = InventoryAdjustment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|UnitEnum|null $navigationGroup = 'PITCH & THREAD';

    protected static ?string $navigationLabel = 'Stock Audit Ledger';

    protected static ?int $navigationSort = 5;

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
                TextColumn::make('created_at')->dateTime()->sortable(),
                TextColumn::make('branchInventory.branch.name')->label('Branch'),
                TextColumn::make('branchInventory.variation.sku')->label('SKU')->searchable(),
                TextColumn::make('type')->badge(),
                TextColumn::make('quantity_change')->label('Delta'),
                TextColumn::make('quantity_before')->label('Before'),
                TextColumn::make('quantity_after')->label('After'),
                TextColumn::make('user.name')->label('By')->placeholder('System'),
                TextColumn::make('reason')->wrap(),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListInventoryAdjustments::route('/'),
        ];
    }
}
