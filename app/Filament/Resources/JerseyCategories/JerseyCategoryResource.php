<?php

namespace App\Filament\Resources\JerseyCategories;

use App\Enums\BusinessCode;
use App\Filament\Resources\JerseyCategories\Pages\CreateJerseyCategory;
use App\Filament\Resources\JerseyCategories\Pages\EditJerseyCategory;
use App\Filament\Resources\JerseyCategories\Pages\ListJerseyCategories;
use App\Filament\Resources\JerseyCategories\Schemas\JerseyCategoryForm;
use App\Filament\Resources\JerseyCategories\Tables\JerseyCategoriesTable;
use App\Models\Business;
use App\Models\JerseyCategory;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class JerseyCategoryResource extends Resource
{
    protected static ?string $model = JerseyCategory::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static string|UnitEnum|null $navigationGroup = 'PITCH & THREAD';

    protected static ?string $navigationLabel = 'Jersey Categories';

    protected static ?int $navigationSort = 1;

    /**
     * @return Builder<Model>
     */
    public static function getEloquentQuery(): Builder
    {
        $jerseyId = Business::query()->where('code', BusinessCode::PitchAndThread->value)->value('id');

        return parent::getEloquentQuery()->where('business_id', $jerseyId);
    }

    public static function form(Schema $schema): Schema
    {
        return JerseyCategoryForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return JerseyCategoriesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListJerseyCategories::route('/'),
            'create' => CreateJerseyCategory::route('/create'),
            'edit' => EditJerseyCategory::route('/{record}/edit'),
        ];
    }
}
