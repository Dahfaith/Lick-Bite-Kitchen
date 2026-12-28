<?php

namespace App\Filament\Resources\DeliveryZones\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class DeliveryZoneForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('branch_id')
                ->relationship('branch', 'name')
                ->required()
                ->preload(),
            TextInput::make('name')
                ->required()
                ->maxLength(120)
                ->placeholder('e.g. Zone A — Central Osogbo'),
            TextInput::make('delivery_fee')
                ->label('Flat Delivery Fee')
                ->required()
                ->numeric()
                ->prefix('₦')
                ->minValue(0),
            TextInput::make('estimated_minutes')
                ->label('Estimated Delivery Time')
                ->numeric()
                ->minValue(5)
                ->suffix('mins'),
            Textarea::make('description')
                ->rows(2)
                ->placeholder('Areas / landmarks covered by this zone')
                ->columnSpanFull(),
            Toggle::make('is_active')
                ->default(true),
        ]);
    }
}
