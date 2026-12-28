<?php

namespace App\Filament\Resources\MenuItems\Schemas;

use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class MenuItemForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('category_id')
                ->relationship('category', 'name')
                ->required()
                ->searchable()
                ->preload(),
            TextInput::make('name')
                ->required()
                ->maxLength(150)
                ->live(onBlur: true)
                ->afterStateUpdated(fn ($state, callable $set) => $set('slug', Str::slug((string) $state))),
            TextInput::make('slug')
                ->required()
                ->maxLength(170)
                ->unique(ignoreRecord: true),
            TextInput::make('price')
                ->required()
                ->numeric()
                ->prefix('₦')
                ->minValue(0),
            Textarea::make('description')
                ->rows(3)
                ->columnSpanFull(),
            FileUpload::make('image_path')
                ->label('Dish Image')
                ->image()
                ->disk('public')
                ->directory('kitchen/menu-items')
                ->maxSize(3072),
            TextInput::make('prep_time_minutes')
                ->numeric()
                ->minValue(1)
                ->suffix('mins'),
            TextInput::make('sort_order')
                ->numeric()
                ->default(0),
            Toggle::make('is_available')
                ->label('Globally Available (Osogbo & Ilesha)')
                ->default(true),
            Toggle::make('is_featured')
                ->label('Featured Dish')
                ->default(false),
        ]);
    }
}
