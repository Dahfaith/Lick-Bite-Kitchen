<?php

namespace App\Filament\Resources\JerseyVariations\Pages;

use App\Filament\Resources\JerseyVariations\JerseyVariationResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;

class EditJerseyVariation extends EditRecord
{
    protected static string $resource = JerseyVariationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
            ForceDeleteAction::make(),
            RestoreAction::make(),
        ];
    }
}
