<?php

namespace App\Filament\Resources\Orders\Tables;

use App\Enums\FulfillmentMethod;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Rider;
use App\Models\User;
use App\Services\Delivery\RiderAssignmentService;
use App\Services\Orders\OrderStatusService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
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
                Action::make('assign_rider')
                    ->label('Assign Rider')
                    ->color('info')
                    ->visible(function (Order $record): bool {
                        $user = Auth::user();

                        return $user instanceof User
                            && ($user->isSuperAdmin() || $user->can('delivery.assignments.manage'))
                            && $record->fulfillment_method === FulfillmentMethod::Delivery
                            && in_array($record->status, [
                                OrderStatus::Confirmed,
                                OrderStatus::Processing,
                                OrderStatus::AssignedToRider,
                            ], true);
                    })
                    ->form(fn (Order $record): array => [
                        Select::make('rider_id')
                            ->label('Available Branch Rider')
                            ->options(fn (): array => Rider::query()
                                ->with('user')
                                ->where('is_active', true)
                                ->where('is_available', true)
                                ->where('branch_id', $record->branch_id)
                                ->where(function (Builder $q) use ($record): void {
                                    $q->whereNull('business_id')
                                        ->orWhere('business_id', $record->business_id);
                                })
                                ->get()
                                ->mapWithKeys(fn (Rider $r): array => [
                                    $r->id => ($r->user->name ?? 'Rider #'.$r->id).' ('.$r->vehicle_type.')',
                                ])
                                ->all())
                            ->required(),
                        Textarea::make('notes')->maxLength(500),
                    ])
                    ->action(function (Order $record, array $data): void {
                        $user = Auth::user();
                        $rider = Rider::query()->whereKey((int) $data['rider_id'])->first();

                        if ($user instanceof User && $rider !== null) {
                            app(RiderAssignmentService::class)->assign($record, $rider, $user, $data['notes'] ?? null);
                        }
                    }),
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
