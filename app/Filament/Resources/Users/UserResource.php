<?php

namespace App\Filament\Resources\Users;

use App\Enums\UserRole;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\Branch;
use App\Models\Business;
use App\Models\User;
use App\Services\Admin\UserManagementService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use UnitEnum;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = 'Organization & Access';

    protected static ?string $navigationLabel = 'Users & Roles';

    protected static ?int $navigationSort = 3;

    /**
     * @return Builder<Model>
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['roles', 'branchAssignments.branch', 'branchAssignments.business']);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Account Details')
                ->schema([
                    TextInput::make('name')
                        ->required()
                        ->maxLength(120),
                    TextInput::make('email')
                        ->email()
                        ->required()
                        ->unique(ignoreRecord: true)
                        ->maxLength(150),
                    TextInput::make('phone')
                        ->tel()
                        ->maxLength(32),
                    TextInput::make('password')
                        ->password()
                        ->revealable()
                        ->dehydrated(fn (?string $state): bool => filled($state))
                        ->dehydrateStateUsing(fn (string $state): string => Hash::make($state))
                        ->required(fn (string $operation): bool => $operation === 'create')
                        ->minLength(8)
                        ->helperText('Leave blank when editing to keep the current password.'),
                    Toggle::make('is_active')
                        ->label('Account Active')
                        ->default(true),
                ])
                ->columns(2),

            Section::make('Role & Branch Access')
                ->description('Role changes and branch assignments are enforced server-side and recorded in the audit log.')
                ->schema([
                    Select::make('assigned_role')
                        ->label('Role')
                        ->options(function (): array {
                            $actor = Auth::user();
                            $isSuper = $actor instanceof User && $actor->isSuperAdmin();

                            return collect(UserRole::cases())
                                ->filter(fn (UserRole $r): bool => $isSuper || $r !== UserRole::SuperAdmin)
                                ->mapWithKeys(fn (UserRole $r): array => [$r->value => $r->label()])
                                ->all();
                        })
                        ->required()
                        ->dehydrated(false),

                    Repeater::make('branch_scope')
                        ->label('Branch Assignments (for Branch Managers & Staff)')
                        ->schema([
                            Select::make('branch_id')
                                ->label('Branch')
                                ->options(fn (): array => Branch::query()->orderBy('name')->pluck('name', 'id')->all())
                                ->required(),
                            Select::make('business_id')
                                ->label('Business Scope (Optional)')
                                ->options(fn (): array => Business::query()->orderBy('name')->pluck('name', 'id')->all())
                                ->placeholder('All Businesses at Branch')
                                ->nullable(),
                        ])
                        ->columns(2)
                        ->defaultItems(0)
                        ->dehydrated(false)
                        ->columnSpanFull(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('email')->searchable()->sortable(),
                TextColumn::make('phone')->placeholder('—'),
                TextColumn::make('roles.name')
                    ->label('Role')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => UserRole::tryFrom($state)?->label() ?? $state),
                TextColumn::make('branchAssignments.branch.name')
                    ->label('Branches')
                    ->badge()
                    ->placeholder('All / Unscoped'),
                IconColumn::make('is_active')->label('Active')->boolean(),
                TextColumn::make('created_at')->date()->sortable(),
            ])
            ->filters([
                TernaryFilter::make('is_active')->label('Active'),
            ])
            ->recordActions([
                Action::make('toggle_active')
                    ->label(fn (User $record): string => $record->is_active ? 'Deactivate' : 'Activate')
                    ->color(fn (User $record): string => $record->is_active ? 'danger' : 'success')
                    ->requiresConfirmation()
                    ->modalHeading(fn (User $record): string => ($record->is_active ? 'Deactivate' : 'Activate')." {$record->name}?")
                    ->modalDescription(fn (User $record): string => $record->is_active
                        ? 'Deactivating this account immediately revokes admin panel and rider portal access.'
                        : 'Activating this account restores access according to its assigned role.')
                    ->visible(function (User $record): bool {
                        $actor = Auth::user();

                        return $actor instanceof User
                            && $actor->id !== $record->id
                            && ($actor->isSuperAdmin() || (! $record->hasRole(UserRole::SuperAdmin->value) && $actor->can('users.manage')));
                    })
                    ->action(function (User $record): void {
                        $actor = Auth::user();
                        if ($actor instanceof User) {
                            app(UserManagementService::class)->setActiveState($record, ! $record->is_active, $actor);
                        }
                    }),
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}
