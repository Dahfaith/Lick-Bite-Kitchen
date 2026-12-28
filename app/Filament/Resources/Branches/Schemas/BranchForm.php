<?php

namespace App\Filament\Resources\Branches\Schemas;

use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class BranchForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Branch Details')
                    ->schema([
                        TextInput::make('name')
                            ->required()
                            ->maxLength(120),
                        TextInput::make('slug')
                            ->required()
                            ->maxLength(120)
                            ->unique(ignoreRecord: true),
                        TextInput::make('city')
                            ->required()
                            ->maxLength(100),
                        TextInput::make('state')
                            ->required()
                            ->default('Osun')
                            ->maxLength(100),
                        TextInput::make('address')
                            ->maxLength(255)
                            ->columnSpanFull(),
                        TextInput::make('phone')
                            ->tel()
                            ->maxLength(32),
                        TextInput::make('email')
                            ->email()
                            ->maxLength(150),
                        TextInput::make('latitude')
                            ->numeric(),
                        TextInput::make('longitude')
                            ->numeric(),
                        Toggle::make('is_active')
                            ->label('Active')
                            ->default(true),
                    ])
                    ->columns(2),

                Section::make('Operating Hours (JSON)')
                    ->description('Configure branch-specific opening and closing hours per weekday (monday..sunday).')
                    ->schema([
                        KeyValue::make('operating_hours')
                            ->keyLabel('Weekday (e.g. monday)')
                            ->valueLabel('Hours JSON (e.g. {"open":"09:00","close":"21:00"})')
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
