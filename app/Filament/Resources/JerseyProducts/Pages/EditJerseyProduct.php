<?php

namespace App\Filament\Resources\JerseyProducts\Pages;

use App\Filament\Resources\JerseyProducts\JerseyProductResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;

class EditJerseyProduct extends EditRecord
{
    protected static string $resource = JerseyProductResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
            ForceDeleteAction::make(),
            RestoreAction::make(),
        ];
    }
}
