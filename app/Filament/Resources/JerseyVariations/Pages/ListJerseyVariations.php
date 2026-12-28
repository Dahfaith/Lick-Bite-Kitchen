<?php

namespace App\Filament\Resources\JerseyVariations\Pages;

use App\Filament\Resources\JerseyVariations\JerseyVariationResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListJerseyVariations extends ListRecords
{
    protected static string $resource = JerseyVariationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
