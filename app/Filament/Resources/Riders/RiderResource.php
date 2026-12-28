<?php

namespace App\Filament\Resources\Riders;

use App\Enums\DeliveryAssignmentStatus;
use App\Enums\UserRole;
use App\Filament\Resources\Riders\Pages\CreateRider;
use App\Filament\Resources\Riders\Pages\EditRider;
use App\Filament\Resources\Riders\Pages\ListRiders;
use App\Models\Rider;
use App\Models\User;
use App\Services\Delivery\RiderLocationService;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

class RiderResource extends Resource
{
    protected static ?string $model = Rider::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = 'Delivery & Dispatch';

    protected static ?string $navigationLabel = 'Dispatch Riders';

    protected static ?int $navigationSort = 2;

    /**
     * @return Builder<Model>
     */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()
            ->with(['user', 'branch', 'business', 'latestLocation'])
            ->withCount([
                'assignments as active_deliveries_count' => fn (Builder $q) => $q->whereIn('status', DeliveryAssignmentStatus::activeValues()),
                'assignments as delivered_count' => fn (Builder $q) => $q->where('status', DeliveryAssignmentStatus::Delivered->value),
                'assignments as failed_count' => fn (Builder $q) => $q->where('status', DeliveryAssignmentStatus::Failed->value),
            ]);

        $user = Auth::user();

        if (! $user instanceof User) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->isSuperAdmin()) {
            return $query;
        }

        $branchIds = $user->accessibleBranchIds();
        $businessIds = $user->accessibleBusinessIds();

        return $query
            ->whereIn('branch_id', $branchIds)
            ->where(function (Builder $sub) use ($businessIds): void {
                $sub->whereNull('business_id')
                    ->orWhereIn('business_id', $businessIds);
            });
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('user_id')
                ->label('Rider User Account')
                ->relationship('user', 'name')
                ->searchable()
                ->preload()
                ->required()
                ->unique(ignoreRecord: true)
                ->helperText('Account will be granted the Dispatch Rider role.'),
            Select::make('branch_id')
                ->label('Assigned Branch')
                ->relationship('branch', 'name')
                ->searchable()
                ->preload()
                ->required(),
            Select::make('business_id')
                ->label('Business Scope (Optional)')
                ->relationship('business', 'name')
                ->searchable()
                ->preload()
                ->nullable()
                ->helperText('Leave empty to allow deliveries for both Lick & Bite Kitchen and PITCH & THREAD at this branch.'),
            TextInput::make('phone')
                ->label('Dispatch Phone')
                ->tel()
                ->required()
                ->maxLength(32),
            TextInput::make('vehicle_type')
                ->label('Vehicle Type')
                ->default('Motorcycle')
                ->required()
                ->maxLength(60),
            TextInput::make('plate_number')
                ->label('Plate Number')
                ->maxLength(32),
            Toggle::make('is_available')
                ->label('Available for Dispatch')
                ->default(true),
            Toggle::make('is_active')
                ->label('Active Rider Profile')
                ->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('user.name')->label('Rider')->searchable()->sortable(),
                TextColumn::make('phone')->searchable(),
                TextColumn::make('branch.name')->label('Branch')->sortable(),
                TextColumn::make('business.name')->label('Business')->placeholder('Shared (Both)'),
                TextColumn::make('vehicle_type')->label('Vehicle'),
                IconColumn::make('is_available')->label('Available')->boolean(),
                IconColumn::make('is_active')->label('Active')->boolean(),
                TextColumn::make('active_deliveries_count')->label('Active')->sortable(),
                TextColumn::make('delivered_count')->label('Delivered')->sortable(),
                TextColumn::make('failed_count')->label('Failed')->sortable(),
                TextColumn::make('gps_state')
                    ->label('GPS Status')
                    ->badge()
                    ->getStateUsing(fn (Rider $record): string => app(RiderLocationService::class)->freshnessState($record->latestLocation))
                    ->color(fn (string $state): string => match ($state) {
                        'live' => 'success',
                        'stale' => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('latestLocation.recorded_at')
                    ->label('Last GPS Update')
                    ->since()
                    ->placeholder('No GPS data'),
            ])
            ->filters([
                SelectFilter::make('branch_id')->label('Branch')->relationship('branch', 'name'),
                TernaryFilter::make('is_available')->label('Available'),
                TernaryFilter::make('is_active')->label('Active'),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function ensureDispatchRole(Rider $rider): void
    {
        $user = $rider->user;

        if ($user !== null && ! $user->hasRole(UserRole::DispatchRider->value)) {
            $user->assignRole(UserRole::DispatchRider->value);
        }
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRiders::route('/'),
            'create' => CreateRider::route('/create'),
            'edit' => EditRider::route('/{record}/edit'),
        ];
    }
}
