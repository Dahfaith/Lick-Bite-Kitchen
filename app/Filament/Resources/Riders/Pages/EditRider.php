<?php

namespace App\Filament\Resources\Riders\Pages;

use App\Filament\Resources\Riders\RiderResource;
use App\Models\Rider;
use Filament\Resources\Pages\EditRecord;

class EditRider extends EditRecord
{
    protected static string $resource = RiderResource::class;

    protected function afterSave(): void
    {
        if ($this->record instanceof Rider) {
            RiderResource::ensureDispatchRole($this->record);
        }
    }
}
