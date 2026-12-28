<?php

namespace App\Filament\Resources\JerseyCategories\Pages;

use App\Filament\Resources\JerseyCategories\JerseyCategoryResource;
use Filament\Resources\Pages\CreateRecord;

class CreateJerseyCategory extends CreateRecord
{
    protected static string $resource = JerseyCategoryResource::class;
}
