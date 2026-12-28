<?php

namespace App\Filament\Resources\JerseyVariations;

use App\Filament\Resources\JerseyVariations\Pages\CreateJerseyVariation;
use App\Filament\Resources\JerseyVariations\Pages\EditJerseyVariation;
use App\Filament\Resources\JerseyVariations\Pages\ListJerseyVariations;
use App\Filament\Resources\JerseyVariations\Schemas\JerseyVariationForm;
use App\Filament\Resources\JerseyVariations\Tables\JerseyVariationsTable;
use App\Models\JerseyVariation;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class JerseyVariationResource extends Resource
{
    protected static ?string $model = JerseyVariation::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquaresPlus;

    protected static string|UnitEnum|null $navigationGroup = 'PITCH & THREAD';

    protected static ?string $navigationLabel = 'Product Variations & SKUs';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return JerseyVariationForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return JerseyVariationsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListJerseyVariations::route('/'),
            'create' => CreateJerseyVariation::route('/create'),
            'edit' => EditJerseyVariation::route('/{record}/edit'),
        ];
    }
}
