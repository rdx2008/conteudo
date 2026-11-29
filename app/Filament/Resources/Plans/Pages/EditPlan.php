<?php

namespace App\Filament\Resources\Plans\Pages;

use App\Filament\Resources\Plans\PlanResource;
use App\Models\Plan;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditPlan extends EditRecord
{
    protected static string $resource = PlanResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // Plano com profissionais não pode ser excluído, só desativado.
            DeleteAction::make()
                ->hidden(fn (Plan $record): bool => $record->tenants()->exists()),
        ];
    }
}
