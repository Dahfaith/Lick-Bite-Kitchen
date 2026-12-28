<?php

namespace App\Filament\Resources\JerseyProducts\Tables;

use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class JerseyProductsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('team_or_club')->label('Team / Club')->searchable(),
                TextColumn::make('category.name')->label('Category')->sortable(),
                TextColumn::make('base_price')->money('NGN')->sortable(),
                TextColumn::make('variations_count')->counts('variations')->label('Variations'),
                IconColumn::make('is_active')->boolean(),
                IconColumn::make('is_featured')->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
