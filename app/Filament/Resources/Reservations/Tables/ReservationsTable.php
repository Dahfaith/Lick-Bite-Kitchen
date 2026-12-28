<?php

namespace App\Filament\Resources\Reservations\Tables;

use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Restaurant\ReservationService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;

class ReservationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('reference')->searchable()->sortable(),
                TextColumn::make('branch.name')->label('Branch')->sortable(),
                TextColumn::make('customer_name')->searchable(),
                TextColumn::make('customer_phone'),
                TextColumn::make('reservation_date')->date()->sortable(),
                TextColumn::make('reservation_time')->sortable(),
                TextColumn::make('guest_count')->label('Guests'),
                IconColumn::make('is_walk_in')->label('Walk-In')->boolean(),
                TextColumn::make('status')->badge(),
            ])
            ->defaultSort('reservation_date', 'desc')
            ->recordActions([
                Action::make('confirm')
                    ->label('Confirm')
                    ->color('success')
                    ->visible(fn (Reservation $record): bool => $record->status === ReservationStatus::Pending)
                    ->action(function (Reservation $record): void {
                        $user = Auth::user();
                        if ($user instanceof User) {
                            app(ReservationService::class)->updateStatus($record, ReservationStatus::Confirmed, $user);
                        }
                    }),
                Action::make('seat')
                    ->label('Seat')
                    ->color('info')
                    ->visible(fn (Reservation $record): bool => in_array($record->status, [ReservationStatus::Pending, ReservationStatus::Confirmed], true))
                    ->action(function (Reservation $record): void {
                        $user = Auth::user();
                        if ($user instanceof User) {
                            app(ReservationService::class)->updateStatus($record, ReservationStatus::Seated, $user);
                        }
                    }),
                EditAction::make(),
            ]);
    }
}
