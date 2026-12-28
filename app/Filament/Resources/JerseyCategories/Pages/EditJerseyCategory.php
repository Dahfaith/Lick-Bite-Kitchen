<?php

namespace App\Filament\Resources\JerseyCategories\Pages;

use App\Filament\Resources\JerseyCategories\JerseyCategoryResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditJerseyCategory extends EditRecord
{
    protected static string $resource = JerseyCategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
