<?php

namespace App\Filament\Resources\Orders;

use App\Enums\BusinessCode;
use App\Filament\Resources\Orders\Pages\EditOrder;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Schemas\OrderForm;
use App\Filament\Resources\Orders\Tables\OrdersTable;
use App\Models\Business;
use App\Models\Order;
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

class OrderResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    protected static string|UnitEnum|null $navigationGroup = 'Lick & Bite Kitchen';

    protected static ?string $navigationLabel = 'Restaurant Orders';

    protected static ?int $navigationSort = 5;

    /**
     * Scoped strictly to Lick & Bite Kitchen and the user's authorized branches.
     *
     * @return Builder<Model>
     */
    public static function getEloquentQuery(): Builder
    {
        $kitchenId = Business::query()->where('code', BusinessCode::LickAndBite->value)->value('id');
        $query = parent::getEloquentQuery()->where('business_id', $kitchenId);

        $user = Auth::user();

        if (! $user instanceof User) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->isSuperAdmin()) {
            return $query;
        }

        return $query->whereIn('branch_id', $user->accessibleBranchIds(BusinessCode::LickAndBite));
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return OrderForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return OrdersTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOrders::route('/'),
            'edit' => EditOrder::route('/{record}/edit'),
        ];
    }
}
