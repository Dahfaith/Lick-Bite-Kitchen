<?php

namespace App\Filament\Resources\JerseyOrders;

use App\Enums\BusinessCode;
use App\Enums\FulfillmentMethod;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Filament\Resources\JerseyOrders\Pages\ListJerseyOrders;
use App\Models\Business;
use App\Models\Order;
use App\Models\Rider;
use App\Models\User;
use App\Services\Delivery\RiderAssignmentService;
use App\Services\Jersey\InventoryService;
use App\Services\Jersey\JerseyOrderService;
use App\Services\Orders\OrderStatusService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

class JerseyOrderResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static ?string $slug = 'jersey-orders';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingCart;

    protected static string|UnitEnum|null $navigationGroup = 'PITCH & THREAD';

    protected static ?string $navigationLabel = 'Jersey Orders';

    protected static ?int $navigationSort = 7;

    public static function canCreate(): bool
    {
        return false;
    }

    /**
     * Scoped strictly to PITCH & THREAD and the authenticated user's authorized branches.
     *
     * @return Builder<Model>
     */
    public static function getEloquentQuery(): Builder
    {
        $jerseyId = Business::query()->where('code', BusinessCode::PitchAndThread->value)->value('id');
        $query = parent::getEloquentQuery()->where('business_id', $jerseyId);

        $user = Auth::user();

        if (! $user instanceof User) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->isSuperAdmin()) {
            return $query;
        }

        return $query->whereIn('branch_id', $user->accessibleBranchIds(BusinessCode::PitchAndThread));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('order_number')->searchable()->sortable(),
                TextColumn::make('branch.name')->label('Branch')->sortable(),
                TextColumn::make('customer_name')->searchable(),
                TextColumn::make('fulfillment_method')->badge(),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (Order $record): string => $record->status === OrderStatus::RequiresAttention ? 'danger' : 'primary'),
                TextColumn::make('payment_method')->badge(),
                TextColumn::make('payment_status')->badge(),
                TextColumn::make('total')->money('NGN')->sortable(),
                TextColumn::make('placed_at')->dateTime()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(collect(OrderStatus::cases())->mapWithKeys(fn (OrderStatus $s): array => [$s->value => $s->label()])),
            ])
            ->defaultSort('placed_at', 'desc')
            ->recordActions([
                Action::make('confirm_offline')
                    ->label('Confirm & Deduct Stock')
                    ->color('success')
                    ->visible(fn (Order $record): bool => $record->status === OrderStatus::Pending && $record->payment_method !== PaymentMethod::Paystack)
                    ->action(function (Order $record): void {
                        $user = Auth::user();
                        if ($user instanceof User) {
                            app(JerseyOrderService::class)->confirmOfflineOrder($record, $user);
                        }
                    }),
                Action::make('resolve_confirm')
                    ->label('Resolve: Restocked & Confirm')
                    ->color('success')
                    ->visible(fn (Order $record): bool => $record->status === OrderStatus::RequiresAttention)
                    ->action(function (Order $record): void {
                        $user = Auth::user();
                        if ($user instanceof User) {
                            app(InventoryService::class)->resolveRequiresAttentionByConfirming($record, $user);
                        }
                    }),
                Action::make('resolve_cancel')
                    ->label('Resolve: Cancel / Refund')
                    ->color('danger')
                    ->visible(fn (Order $record): bool => $record->status === OrderStatus::RequiresAttention)
                    ->form([
                        TextInput::make('reason')->required()->maxLength(255),
                        Toggle::make('mark_refunded')
                            ->label('Mark payment as manually refunded on Paystack')
                            ->default(false),
                    ])
                    ->action(function (Order $record, array $data): void {
                        $user = Auth::user();
                        if ($user instanceof User) {
                            app(InventoryService::class)->resolveRequiresAttentionByCancelling(
                                $record,
                                $user,
                                (string) $data['reason'],
                                (bool) ($data['mark_refunded'] ?? false),
                            );
                        }
                    }),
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
                    ->visible(fn (Order $record): bool => ! in_array($record->status, [OrderStatus::Pending, OrderStatus::RequiresAttention, OrderStatus::Completed, OrderStatus::Cancelled], true)
                        && count($record->status->allowedNextStatuses($record->fulfillment_method)) > 0)
                    ->action(function (Order $record): void {
                        $next = $record->status->allowedNextStatuses($record->fulfillment_method)[0] ?? null;
                        $user = Auth::user();
                        if ($next instanceof OrderStatus && $user instanceof User) {
                            app(OrderStatusService::class)->transition($record, $next, $user);
                        }
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListJerseyOrders::route('/'),
        ];
    }
}
