<?php

namespace App\Filament\Resources\BranchInventories\Tables;

use App\Enums\InventoryAdjustmentType;
use App\Models\BranchInventory;
use App\Models\User;
use App\Services\Jersey\InventoryService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;

class BranchInventoriesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('branch.name')->label('Branch')->sortable(),
                TextColumn::make('variation.sku')->label('SKU')->searchable()->sortable(),
                TextColumn::make('variation.product.name')->label('Jersey')->searchable(),
                TextColumn::make('variation.size')->label('Size'),
                TextColumn::make('quantity')->label('On Hand')->sortable(),
                TextColumn::make('reserved_quantity')->label('Reserved'),
                TextColumn::make('available')
                    ->label('Available')
                    ->state(fn (BranchInventory $record): int => $record->availableQuantity())
                    ->badge()
                    ->color(fn (BranchInventory $record): string => $record->availableQuantity() === 0
                        ? 'danger'
                        : ($record->availableQuantity() <= $record->low_stock_threshold ? 'warning' : 'success')),
            ])
            ->recordActions([
                Action::make('adjust_stock')
                    ->label('Adjust Stock')
                    ->color('primary')
                    ->form([
                        Select::make('type')
                            ->options([
                                InventoryAdjustmentType::Restock->value => 'Restock (+)',
                                InventoryAdjustmentType::Return->value => 'Customer Return (+)',
                                InventoryAdjustmentType::Damage->value => 'Damaged / Lost (-)',
                                InventoryAdjustmentType::Correction->value => 'Manual Correction (+/-)',
                            ])
                            ->required(),
                        TextInput::make('delta')
                            ->label('Quantity Change (negative to reduce)')
                            ->numeric()
                            ->required(),
                        TextInput::make('reason')
                            ->required()
                            ->maxLength(255),
                    ])
                    ->action(function (BranchInventory $record, array $data): void {
                        $user = Auth::user();
                        if ($user instanceof User) {
                            app(InventoryService::class)->adjustStock(
                                $record,
                                (int) $data['delta'],
                                InventoryAdjustmentType::from((string) $data['type']),
                                $user,
                                (string) $data['reason'],
                            );
                        }
                    }),
                EditAction::make(),
            ]);
    }
}
