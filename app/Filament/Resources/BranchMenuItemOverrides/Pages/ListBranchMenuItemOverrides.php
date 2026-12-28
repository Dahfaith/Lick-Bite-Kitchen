<?php

namespace App\Filament\Resources\BranchMenuItemOverrides\Pages;

use App\Filament\Resources\BranchMenuItemOverrides\BranchMenuItemOverrideResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListBranchMenuItemOverrides extends ListRecords
{
    protected static string $resource = BranchMenuItemOverrideResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
