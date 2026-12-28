<?php

namespace App\Filament\Resources\BranchInventories\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class BranchInventoryForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('branch_id')
                ->relationship('branch', 'name')
                ->required()
                ->preload()
                ->disabledOn('edit'),
            Select::make('jersey_variation_id')
                ->relationship('variation', 'sku')
                ->required()
                ->searchable()
                ->preload()
                ->disabledOn('edit'),
            TextInput::make('quantity')
                ->label('Physical Stock On Hand')
                ->numeric()
                ->minValue(0)
                ->required()
                ->disabledOn('edit')
                ->helperText('After creation, use the audited Adjust Stock action in the table.'),
            TextInput::make('reserved_quantity')
                ->label('Currently Reserved')
                ->numeric()
                ->default(0)
                ->disabled(),
            TextInput::make('low_stock_threshold')
                ->numeric()
                ->minValue(0)
                ->default(5)
                ->required(),
        ]);
    }
}
