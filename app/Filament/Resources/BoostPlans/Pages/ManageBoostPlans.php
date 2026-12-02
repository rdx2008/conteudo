<?php

namespace App\Filament\Resources\BoostPlans\Pages;

use App\Filament\Resources\BoostPlans\BoostPlanResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageBoostPlans extends ManageRecords
{
    protected static string $resource = BoostPlanResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
