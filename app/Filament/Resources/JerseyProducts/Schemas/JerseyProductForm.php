<?php

namespace App\Filament\Resources\JerseyProducts\Schemas;

use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class JerseyProductForm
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
                ->maxLength(160)
                ->live(onBlur: true)
                ->afterStateUpdated(fn ($state, callable $set) => $set('slug', Str::slug((string) $state))),
            TextInput::make('slug')
                ->required()
                ->maxLength(180)
                ->unique(ignoreRecord: true),
            TextInput::make('team_or_club')
                ->label('Team / Club')
                ->maxLength(120),
            TextInput::make('season')
                ->placeholder('e.g. 2025/26')
                ->maxLength(32),
            TextInput::make('base_price')
                ->required()
                ->numeric()
                ->prefix('₦')
                ->minValue(0),
            Textarea::make('description')
                ->rows(3)
                ->columnSpanFull(),
            Toggle::make('is_active')
                ->default(true),
            Toggle::make('is_featured')
                ->default(false),
            Repeater::make('images')
                ->relationship()
                ->schema([
                    FileUpload::make('image_path')
                        ->image()
                        ->disk('public')
                        ->directory('jerseys/products')
                        ->maxSize(3072)
                        ->required(),
                    TextInput::make('alt_text')->maxLength(180),
                    Toggle::make('is_primary')->label('Primary Image')->default(false),
                    TextInput::make('sort_order')->numeric()->default(0),
                ])
                ->columns(2)
                ->columnSpanFull(),
        ]);
    }
}
