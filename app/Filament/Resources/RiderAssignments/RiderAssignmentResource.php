<?php

namespace App\Filament\Resources\RiderAssignments;

use App\Enums\DeliveryAssignmentStatus;
use App\Filament\Resources\RiderAssignments\Pages\ListRiderAssignments;
use App\Models\Rider;
use App\Models\RiderAssignment;
use App\Models\User;
use App\Services\Delivery\RiderAssignmentService;
use App\Services\Delivery\RiderLocationService;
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

class RiderAssignmentResource extends Resource
{
    protected static ?string $model = RiderAssignment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMapPin;

    protected static string|UnitEnum|null $navigationGroup = 'Delivery & Dispatch';

    protected static ?string $navigationLabel = 'Dispatch Assignments';

    protected static ?int $navigationSort = 4;

    public static function canCreate(): bool
    {
        return false;
    }

    /**
     * Scoped strictly to orders within the user's authorized businesses and branches.
     *
     * @return Builder<Model>
     */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()
            ->with(['order.business', 'order.branch', 'rider.user', 'assignedBy', 'latestLocation']);

        $user = Auth::user();

        if (! $user instanceof User) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->isSuperAdmin()) {
            return $query;
        }

        $businessIds = $user->accessibleBusinessIds();
        $branchIds = $user->accessibleBranchIds();

        return $query->whereHas('order', function (Builder $orderQuery) use ($businessIds, $branchIds): void {
            $orderQuery->whereIn('business_id', $businessIds)
                ->whereIn('branch_id', $branchIds);
        });
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('order.order_number')->label('Order')->searchable()->sortable(),
                TextColumn::make('order.business.name')->label('Business')->badge(),
                TextColumn::make('order.branch.name')->label('Branch')->sortable(),
                TextColumn::make('order.customer_name')->label('Customer')->searchable(),
                TextColumn::make('rider.user.name')->label('Rider')->searchable(),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (RiderAssignment $record): string => match ($record->status) {
                        DeliveryAssignmentStatus::Delivered => 'success',
                        DeliveryAssignmentStatus::InTransit, DeliveryAssignmentStatus::PickedUp => 'info',
                        DeliveryAssignmentStatus::Failed => 'danger',
                        DeliveryAssignmentStatus::Cancelled => 'gray',
                        default => 'warning',
                    }),
                TextColumn::make('gps_state')
                    ->label('Live GPS')
                    ->badge()
                    ->getStateUsing(function (RiderAssignment $record): string {
                        if (! $record->status->isActiveForTracking()) {
                            return 'inactive';
                        }

                        return app(RiderLocationService::class)->freshnessState($record->latestLocation);
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'live' => 'success',
                        'stale' => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('latestLocation.recorded_at')
                    ->label('Last GPS Ping')
                    ->since()
                    ->placeholder('—'),
                TextColumn::make('failure_reason')
                    ->label('Failure Reason')
                    ->limit(40)
                    ->placeholder('—'),
                TextColumn::make('assigned_at')->dateTime()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(collect(DeliveryAssignmentStatus::cases())->mapWithKeys(fn (DeliveryAssignmentStatus $s): array => [$s->value => $s->label()])),
                SelectFilter::make('business')
                    ->label('Business')
                    ->relationship('order.business', 'name'),
                SelectFilter::make('branch')
                    ->label('Branch')
                    ->relationship('order.branch', 'name'),
            ])
            ->defaultSort('assigned_at', 'desc')
            ->recordActions([
                Action::make('reassign')
                    ->label('Reassign Rider')
                    ->color('warning')
                    ->visible(fn (RiderAssignment $record): bool => in_array($record->status->value, DeliveryAssignmentStatus::activeValues(), true))
                    ->form(fn (RiderAssignment $record): array => [
                        Select::make('rider_id')
                            ->label('Select Available Rider')
                            ->options(function () use ($record): array {
                                $order = $record->order;
                                if ($order === null) {
                                    return [];
                                }

                                return Rider::query()
                                    ->with('user')
                                    ->where('is_active', true)
                                    ->where('is_available', true)
                                    ->where('branch_id', $order->branch_id)
                                    ->where(function (Builder $q) use ($order): void {
                                        $q->whereNull('business_id')
                                            ->orWhere('business_id', $order->business_id);
                                    })
                                    ->get()
                                    ->mapWithKeys(fn (Rider $r): array => [
                                        $r->id => ($r->user->name ?? 'Rider #'.$r->id).' ('.$r->vehicle_type.')',
                                    ])
                                    ->all();
                            })
                            ->required(),
                        Textarea::make('notes')->maxLength(500),
                    ])
                    ->action(function (RiderAssignment $record, array $data): void {
                        $user = Auth::user();
                        $order = $record->order;
                        $rider = Rider::query()->whereKey((int) $data['rider_id'])->first();

                        if ($user instanceof User && $order !== null && $rider !== null) {
                            app(RiderAssignmentService::class)->assign(
                                $order,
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
            'index' => ListRiderAssignments::route('/'),
        ];
    }
}
