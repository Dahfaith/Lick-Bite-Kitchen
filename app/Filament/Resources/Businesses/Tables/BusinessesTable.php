<?php

namespace App\Filament\Resources\Businesses\Tables;

use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class BusinessesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('code')
                    ->badge(),
                IconColumn::make('allow_paystack')
                    ->label('Paystack')
                    ->boolean(),
                IconColumn::make('allow_pay_on_delivery')
                    ->label('Pay on Delivery')
                    ->boolean(),
                IconColumn::make('allow_pay_on_pickup')
                    ->label('Pay on Pickup')
                    ->boolean(),
                TextColumn::make('offline_confirmation_deadline_hours')
                    ->label('Offline Deadline (h)')
                    ->suffix('h')
                    ->placeholder('—'),
                IconColumn::make('is_active')
                    ->label('Active')
                    ->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
