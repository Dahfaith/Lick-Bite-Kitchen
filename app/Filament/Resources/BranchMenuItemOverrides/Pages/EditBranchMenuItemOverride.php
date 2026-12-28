<?php

namespace App\Filament\Resources\BranchMenuItemOverrides\Pages;

use App\Filament\Resources\BranchMenuItemOverrides\BranchMenuItemOverrideResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditBranchMenuItemOverride extends EditRecord
{
    protected static string $resource = BranchMenuItemOverrideResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
