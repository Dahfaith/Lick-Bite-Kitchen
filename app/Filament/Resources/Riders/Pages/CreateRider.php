<?php

namespace App\Filament\Resources\Riders\Pages;

use App\Filament\Resources\Riders\RiderResource;
use App\Models\Rider;
use Filament\Resources\Pages\CreateRecord;

class CreateRider extends CreateRecord
{
    protected static string $resource = RiderResource::class;

    protected function afterCreate(): void
    {
        if ($this->record instanceof Rider) {
            RiderResource::ensureDispatchRole($this->record);
        }
    }
}
