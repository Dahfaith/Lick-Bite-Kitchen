<?php

namespace App\Filament\Resources\Businesses\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class BusinessForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Brand Identity')
                    ->schema([
                        TextInput::make('name')
                            ->required()
                            ->maxLength(120),
                        TextInput::make('code')
                            ->required()
                            ->maxLength(64)
                            ->disabledOn('edit'),
                        TextInput::make('tagline')
                            ->maxLength(255)
                            ->columnSpanFull(),
                        Toggle::make('is_active')
                            ->label('Active')
                            ->default(true),
                    ])
                    ->columns(2),

                Section::make('Payment & Confirmation Settings')
                    ->description('Payment methods are configured independently per business.')
                    ->schema([
                        Toggle::make('allow_paystack')
                            ->label('Enable Paystack Online Payment')
                            ->default(true),
                        Toggle::make('allow_pay_on_delivery')
                            ->label('Enable Pay on Delivery')
                            ->default(false),
                        Toggle::make('allow_pay_on_pickup')
                            ->label('Enable Pay on Pickup')
                            ->default(false),
                        TextInput::make('offline_confirmation_deadline_hours')
                            ->label('Offline Order Confirmation Deadline (Hours)')
                            ->numeric()
                            ->minValue(1)
                            ->maxValue(168)
                            ->helperText('Hours before unconfirmed Pay on Delivery/Pickup stock holds auto-release.'),
                    ])
                    ->columns(2),
            ]);
    }
}
