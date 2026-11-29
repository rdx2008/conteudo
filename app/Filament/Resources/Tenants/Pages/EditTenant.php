<?php

namespace App\Filament\Resources\Tenants\Pages;

use App\Filament\Resources\Tenants\TenantResource;
use App\Models\Tenant;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditTenant extends EditRecord
{
    protected static string $resource = TenantResource::class;

    protected function getHeaderActions(): array
    {
        // Sem exclusão: cancelamento com auditoria entra na Fase 3.
        return [
            ViewAction::make(),
        ];
    }

    protected function afterSave(): void
    {
        /** @var Tenant $tenant */
        $tenant = $this->getRecord();

        // Trocou de plano: os módulos acompanham.
        if ($tenant->wasChanged('plan_id')) {
            $tenant->syncModules();
        }
    }
}
