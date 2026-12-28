<?php

namespace App\Filament\Resources\BranchMenuItemOverrides;

use App\Enums\BusinessCode;
use App\Filament\Resources\BranchMenuItemOverrides\Pages\CreateBranchMenuItemOverride;
use App\Filament\Resources\BranchMenuItemOverrides\Pages\EditBranchMenuItemOverride;
use App\Filament\Resources\BranchMenuItemOverrides\Pages\ListBranchMenuItemOverrides;
use App\Filament\Resources\BranchMenuItemOverrides\Schemas\BranchMenuItemOverrideForm;
use App\Filament\Resources\BranchMenuItemOverrides\Tables\BranchMenuItemOverridesTable;
use App\Models\BranchMenuItemOverride;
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

class BranchMenuItemOverrideResource extends Resource
{
    protected static ?string $model = BranchMenuItemOverride::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static string|UnitEnum|null $navigationGroup = 'Lick & Bite Kitchen';

    protected static ?string $navigationLabel = 'Branch Availability Overrides';

    protected static ?int $navigationSort = 3;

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

        return $query->whereIn('branch_id', $user->accessibleBranchIds(BusinessCode::LickAndBite));
    }

    public static function form(Schema $schema): Schema
    {
        return BranchMenuItemOverrideForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return BranchMenuItemOverridesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBranchMenuItemOverrides::route('/'),
            'create' => CreateBranchMenuItemOverride::route('/create'),
            'edit' => EditBranchMenuItemOverride::route('/{record}/edit'),
        ];
    }
}
