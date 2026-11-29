<?php

namespace App\Filament\Resources\Tenants\Pages;

use App\Domains\Platform\Actions\CreateTenant as CreateTenantAction;
use App\Enums\TenantStatus;
use App\Filament\Resources\Tenants\TenantResource;
use App\Models\Plan;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateTenant extends CreateRecord
{
    protected static string $resource = TenantResource::class;

    /**
     * Cria pelo mesmo fluxo do cadastro: subdomínio, vínculo da dona e
     * módulos do plano. Criar o registro "cru" deixaria o tenant sem
     * domínio e sem módulos.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $status = $data['status'] instanceof TenantStatus
            ? $data['status']
            : TenantStatus::from((string) $data['status']);

        $tenant = app(CreateTenantAction::class)(
            name: (string) $data['name'],
            owner: User::query()->findOrFail((int) $data['owner_user_id']),
            plan: Plan::query()->findOrFail((int) $data['plan_id']),
            slug: filled($data['slug'] ?? null) ? (string) $data['slug'] : null,
            status: $status,
        );

        if (filled($data['timezone'] ?? null)) {
            $tenant->update(['timezone' => $data['timezone']]);
        }

        return $tenant;
    }
}
