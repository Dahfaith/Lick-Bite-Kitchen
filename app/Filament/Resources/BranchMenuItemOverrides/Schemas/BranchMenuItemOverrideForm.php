<?php

namespace App\Filament\Resources\BranchMenuItemOverrides\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;

class BranchMenuItemOverrideForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('branch_id')
                ->relationship('branch', 'name')
                ->required()
                ->preload(),
            Select::make('menu_item_id')
                ->relationship('menuItem', 'name')
                ->required()
                ->searchable()
                ->preload(),
            Toggle::make('is_available')
                ->label('Available at this Branch')
                ->default(false),
            TextInput::make('reason')
                ->placeholder('e.g. Sold out for today')
                ->maxLength(255),
            DateTimePicker::make('expires_at')
                ->label('Auto-Expires At (Optional)')
                ->helperText('Leave blank to stay active until removed.'),
            Hidden::make('updated_by')
                ->default(fn () => Auth::id()),
        ]);
    }
}
