<?php

namespace App\Filament\Resources\JerseyProducts\Pages;

use App\Filament\Resources\JerseyProducts\JerseyProductResource;
use Filament\Resources\Pages\CreateRecord;

class CreateJerseyProduct extends CreateRecord
{
    protected static string $resource = JerseyProductResource::class;
}
