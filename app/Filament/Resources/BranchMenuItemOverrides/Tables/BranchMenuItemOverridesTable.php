<?php

namespace App\Filament\Resources\BranchMenuItemOverrides\Tables;

use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class BranchMenuItemOverridesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('branch.name')->label('Branch')->sortable(),
                TextColumn::make('menuItem.name')->label('Menu Item')->searchable()->sortable(),
                IconColumn::make('is_available')->label('Branch Available')->boolean(),
                TextColumn::make('reason')->placeholder('—'),
                TextColumn::make('expires_at')->dateTime()->placeholder('No expiry'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }
}
