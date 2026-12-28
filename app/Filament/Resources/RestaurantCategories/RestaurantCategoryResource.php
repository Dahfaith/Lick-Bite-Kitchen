<?php

namespace App\Filament\Resources\RestaurantCategories;

use App\Enums\BusinessCode;
use App\Filament\Resources\RestaurantCategories\Pages\CreateRestaurantCategory;
use App\Filament\Resources\RestaurantCategories\Pages\EditRestaurantCategory;
use App\Filament\Resources\RestaurantCategories\Pages\ListRestaurantCategories;
use App\Filament\Resources\RestaurantCategories\Schemas\RestaurantCategoryForm;
use App\Filament\Resources\RestaurantCategories\Tables\RestaurantCategoriesTable;
use App\Models\Business;
use App\Models\RestaurantCategory;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class RestaurantCategoryResource extends Resource
{
    protected static ?string $model = RestaurantCategory::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static string|UnitEnum|null $navigationGroup = 'Lick & Bite Kitchen';

    protected static ?string $navigationLabel = 'Food Categories';

    protected static ?int $navigationSort = 1;

    /**
     * @return Builder<Model>
     */
    public static function getEloquentQuery(): Builder
    {
        $kitchenId = Business::query()->where('code', BusinessCode::LickAndBite->value)->value('id');

        return parent::getEloquentQuery()->where('business_id', $kitchenId);
    }

    public static function form(Schema $schema): Schema
    {
        return RestaurantCategoryForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return RestaurantCategoriesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRestaurantCategories::route('/'),
            'create' => CreateRestaurantCategory::route('/create'),
            'edit' => EditRestaurantCategory::route('/{record}/edit'),
        ];
    }
}
