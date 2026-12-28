<?php

namespace App\Filament\Resources\Branches\RelationManagers;

use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class BusinessBranchesRelationManager extends RelationManager
{
    protected static string $relationship = 'businessBranches';

    protected static ?string $title = 'Business & Reservation Settings';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Toggle::make('is_active')
                ->label('Business Active at This Branch')
                ->default(true),
            TextInput::make('reservation_capacity')
                ->label('Dine-In Guest Capacity per Slot')
                ->numeric()
                ->minValue(1)
                ->maxValue(500)
                ->nullable()
                ->helperText('Configure when dine-in reservations are enabled at this branch.'),
            TextInput::make('reservation_slot_minutes')
                ->label('Reservation Slot Interval (Minutes)')
                ->numeric()
                ->minValue(15)
                ->maxValue(240)
                ->nullable()
                ->helperText('e.g. 30 or 60 minutes between reservation slots.'),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('business.name')->label('Business')->sortable(),
                IconColumn::make('is_active')->label('Active')->boolean(),
                TextColumn::make('reservation_capacity')->label('Guest Capacity / Slot')->placeholder('Not configured'),
                TextColumn::make('reservation_slot_minutes')->label('Slot Interval (min)')->placeholder('Not configured'),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
