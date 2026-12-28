<?php

namespace App\Filament\Resources\JerseyCategories\Schemas;

use App\Enums\BusinessCode;
use App\Models\Business;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class JerseyCategoryForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Hidden::make('business_id')
                ->default(fn () => Business::query()->where('code', BusinessCode::PitchAndThread->value)->value('id')),
            TextInput::make('name')
                ->required()
                ->maxLength(120)
                ->live(onBlur: true)
                ->afterStateUpdated(fn ($state, callable $set) => $set('slug', Str::slug((string) $state))),
            TextInput::make('slug')
                ->required()
                ->maxLength(140)
                ->unique(ignoreRecord: true),
            Textarea::make('description')
                ->rows(3)
                ->columnSpanFull(),
            TextInput::make('sort_order')
                ->numeric()
                ->default(0),
            Toggle::make('is_active')
                ->default(true),
        ]);
    }
}
