<?php

namespace App\Filament\Resources\Reservations\Schemas;

use App\Enums\ReservationStatus;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class ReservationForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('reference')
                ->default(fn (): string => 'RSV-WLK-'.strtoupper(Str::random(6)))
                ->required()
                ->disabledOn('edit'),
            Select::make('branch_id')
                ->relationship('branch', 'name')
                ->required()
                ->preload(),
            TextInput::make('customer_name')
                ->required()
                ->maxLength(120),
            TextInput::make('customer_phone')
                ->required()
                ->maxLength(32),
            TextInput::make('customer_email')
                ->email()
                ->maxLength(150),
            DatePicker::make('reservation_date')
                ->required()
                ->default(today()),
            TimePicker::make('reservation_time')
                ->seconds(false)
                ->required(),
            TextInput::make('guest_count')
                ->numeric()
                ->minValue(1)
                ->required(),
            Toggle::make('is_walk_in')
                ->label('Walk-In Guest')
                ->default(false),
            Select::make('status')
                ->options(collect(ReservationStatus::cases())->mapWithKeys(fn (ReservationStatus $s): array => [$s->value => $s->label()]))
                ->default(ReservationStatus::Pending->value)
                ->required(),
            Textarea::make('special_requests')
                ->rows(2)
                ->columnSpanFull(),
            Textarea::make('notes')
                ->label('Staff Notes')
                ->rows(2)
                ->columnSpanFull(),
        ]);
    }
}
