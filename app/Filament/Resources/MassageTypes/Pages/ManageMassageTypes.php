<?php

namespace App\Filament\Resources\MassageTypes\Pages;

use App\Filament\Resources\MassageTypes\MassageTypeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageMassageTypes extends ManageRecords
{
    protected static string $resource = MassageTypeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
