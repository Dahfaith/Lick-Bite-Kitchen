<?php

namespace App\Filament\Resources\Orders\Tables;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;
use App\Services\Orders\OrderStatusService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;

class OrdersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('order_number')->searchable()->sortable(),
                TextColumn::make('branch.name')->label('Branch')->sortable(),
                TextColumn::make('customer_name')->searchable(),
                TextColumn::make('fulfillment_method')->badge(),
                TextColumn::make('status')->badge(),
                TextColumn::make('payment_method')->badge(),
                TextColumn::make('payment_status')->badge(),
                TextColumn::make('total')->money('NGN')->sortable(),
                TextColumn::make('placed_at')->dateTime()->sortable(),
            ])
            ->defaultSort('placed_at', 'desc')
            ->recordActions([
                Action::make('advance')
                    ->label('Next Stage')
                    ->color('primary')
                    ->visible(fn (Order $record): bool => count($record->status->allowedNextStatuses($record->fulfillment_method)) > 0)
                    ->action(function (Order $record): void {
                        $next = $record->status->allowedNextStatuses($record->fulfillment_method)[0] ?? null;
                        $user = Auth::user();
                        if ($next instanceof OrderStatus && $user instanceof User) {
                            app(OrderStatusService::class)->transition($record, $next, $user);
                        }
                    }),
                EditAction::make(),
            ]);
    }
}
