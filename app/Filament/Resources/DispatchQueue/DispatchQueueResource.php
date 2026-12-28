<?php

namespace App\Filament\Resources\DispatchQueue;

use App\Enums\DeliveryAssignmentStatus;
use App\Enums\FulfillmentMethod;
use App\Enums\OrderStatus;
use App\Filament\Resources\DispatchQueue\Pages\ListDispatchQueue;
use App\Models\Order;
use App\Models\Rider;
use App\Models\User;
use App\Services\Delivery\RiderAssignmentService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

class DispatchQueueResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static ?string $slug = 'dispatch-queue';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|UnitEnum|null $navigationGroup = 'Delivery & Dispatch';

    protected static ?string $navigationLabel = 'Awaiting Rider Assignment';

    protected static ?int $navigationSort = 3;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canViewAny(): bool
    {
        $user = Auth::user();

        return $user instanceof User && ($user->isSuperAdmin() || $user->can('delivery.assignments.manage'));
    }

    /**
     * Delivery orders awaiting manual rider assignment within the user's authorized scope.
     *
     * @return Builder<Model>
     */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()
            ->with(['business', 'branch', 'deliveryZone'])
            ->where('fulfillment_method', FulfillmentMethod::Delivery->value)
            ->whereIn('status', [
                OrderStatus::Confirmed->value,
                OrderStatus::Processing->value,
            ])
            ->whereDoesntHave('riderAssignments', function (Builder $sub): void {
                $sub->whereIn('status', DeliveryAssignmentStatus::activeValues());
            });

        $user = Auth::user();

        if (! $user instanceof User) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->isSuperAdmin()) {
            return $query;
        }

        return $query
            ->whereIn('business_id', $user->accessibleBusinessIds())
            ->whereIn('branch_id', $user->accessibleBranchIds());
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('order_number')->searchable()->sortable(),
                TextColumn::make('business.name')->label('Business')->badge(),
                TextColumn::make('branch.name')->label('Branch')->sortable(),
                TextColumn::make('customer_name')->searchable(),
                TextColumn::make('deliveryZone.name')->label('Delivery Zone')->placeholder('—'),
                TextColumn::make('status')->badge(),
                TextColumn::make('payment_status')->badge(),
                TextColumn::make('total')->money('NGN')->sortable(),
                TextColumn::make('placed_at')->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('business_id')->label('Business')->relationship('business', 'name'),
                SelectFilter::make('branch_id')->label('Branch')->relationship('branch', 'name'),
            ])
            ->defaultSort('placed_at', 'asc')
            ->recordActions([
                Action::make('assign_rider')
                    ->label('Assign Rider')
                    ->color('primary')
                    ->form(fn (Order $record): array => [
                        Select::make('rider_id')
                            ->label('Available Rider')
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
                            app(RiderAssignmentService::class)->assign(
                                $record,
                                $rider,
                                $user,
                                $data['notes'] ?? null,
                            );
                        }
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDispatchQueue::route('/'),
        ];
    }
}
