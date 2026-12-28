<?php

namespace App\Filament\Resources\JerseyCategories\Pages;

use App\Filament\Resources\JerseyCategories\JerseyCategoryResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListJerseyCategories extends ListRecords
{
    protected static string $resource = JerseyCategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
