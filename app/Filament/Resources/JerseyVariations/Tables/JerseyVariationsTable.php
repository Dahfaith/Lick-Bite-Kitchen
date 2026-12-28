<?php

namespace App\Filament\Resources\JerseyVariations\Tables;

use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class JerseyVariationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('sku')->label('SKU')->searchable()->sortable(),
                TextColumn::make('product.name')->label('Jersey')->searchable()->sortable(),
                TextColumn::make('size')->sortable(),
                TextColumn::make('edition')->placeholder('—'),
                TextColumn::make('price_override')->money('NGN')->placeholder('Base price'),
                IconColumn::make('is_active')->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
