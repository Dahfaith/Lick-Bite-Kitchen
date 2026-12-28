<?php

namespace App\Filament\Resources\Orders\Schemas;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class OrderForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('order_number')->disabled(),
            TextInput::make('customer_name')->disabled(),
            TextInput::make('customer_phone')->disabled(),
            TextInput::make('customer_email')->disabled(),
            TextInput::make('total')->prefix('₦')->disabled(),
            Select::make('status')
                ->options(collect(OrderStatus::cases())->mapWithKeys(fn (OrderStatus $s): array => [$s->value => $s->label()]))
                ->required(),
            Select::make('payment_status')
                ->options(collect(PaymentStatus::cases())->mapWithKeys(fn (PaymentStatus $s): array => [$s->value => $s->label()]))
                ->required(),
        ]);
    }
}
