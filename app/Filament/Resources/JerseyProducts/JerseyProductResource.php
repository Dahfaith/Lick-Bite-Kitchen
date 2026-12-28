<?php

namespace App\Filament\Resources\JerseyProducts;

use App\Filament\Resources\JerseyProducts\Pages\CreateJerseyProduct;
use App\Filament\Resources\JerseyProducts\Pages\EditJerseyProduct;
use App\Filament\Resources\JerseyProducts\Pages\ListJerseyProducts;
use App\Filament\Resources\JerseyProducts\Schemas\JerseyProductForm;
use App\Filament\Resources\JerseyProducts\Tables\JerseyProductsTable;
use App\Models\JerseyProduct;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class JerseyProductResource extends Resource
{
    protected static ?string $model = JerseyProduct::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static string|UnitEnum|null $navigationGroup = 'PITCH & THREAD';

    protected static ?string $navigationLabel = 'Jersey Products';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return JerseyProductForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return JerseyProductsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListJerseyProducts::route('/'),
            'create' => CreateJerseyProduct::route('/create'),
            'edit' => EditJerseyProduct::route('/{record}/edit'),
        ];
    }
}
