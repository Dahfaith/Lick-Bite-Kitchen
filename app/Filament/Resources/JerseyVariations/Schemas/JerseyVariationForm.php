<?php

namespace App\Filament\Resources\JerseyVariations\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class JerseyVariationForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('jersey_product_id')
                ->relationship('product', 'name')
                ->required()
                ->searchable()
                ->preload(),
            TextInput::make('sku')
                ->label('SKU')
                ->required()
                ->maxLength(80)
                ->unique(ignoreRecord: true),
            TextInput::make('size')
                ->required()
                ->placeholder('e.g. S, M, L, XL, XXL, Kids-10')
                ->maxLength(32),
            TextInput::make('edition')
                ->placeholder('e.g. Home, Away, Player Issue, Fan Version')
                ->maxLength(60),
            TextInput::make('color')
                ->maxLength(60),
            TextInput::make('price_override')
                ->label('Price Override (Optional)')
                ->numeric()
                ->prefix('₦')
                ->minValue(0)
                ->helperText('Leave blank to inherit the product base price.'),
            Toggle::make('is_active')
                ->default(true),
        ]);
    }
}
