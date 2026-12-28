<?php

namespace App\Filament\Resources\JerseyProducts\Pages;

use App\Filament\Resources\JerseyProducts\JerseyProductResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListJerseyProducts extends ListRecords
{
    protected static string $resource = JerseyProductResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
