<?php

namespace App\Filament\Resources\BranchInventories;

use App\Enums\BusinessCode;
use App\Filament\Resources\BranchInventories\Pages\CreateBranchInventory;
use App\Filament\Resources\BranchInventories\Pages\EditBranchInventory;
use App\Filament\Resources\BranchInventories\Pages\ListBranchInventories;
use App\Filament\Resources\BranchInventories\Schemas\BranchInventoryForm;
use App\Filament\Resources\BranchInventories\Tables\BranchInventoriesTable;
use App\Models\BranchInventory;
use App\Models\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

class BranchInventoryResource extends Resource
{
    protected static ?string $model = BranchInventory::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static string|UnitEnum|null $navigationGroup = 'PITCH & THREAD';

    protected static ?string $navigationLabel = 'Branch Inventory';

    protected static ?int $navigationSort = 4;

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

        return $query->whereIn('branch_id', $user->accessibleBranchIds(BusinessCode::PitchAndThread));
    }

    public static function form(Schema $schema): Schema
    {
        return BranchInventoryForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return BranchInventoriesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBranchInventories::route('/'),
            'create' => CreateBranchInventory::route('/create'),
            'edit' => EditBranchInventory::route('/{record}/edit'),
        ];
    }
}
