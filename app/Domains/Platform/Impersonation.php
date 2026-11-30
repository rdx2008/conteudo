<?php

namespace App\Domains\Platform;

use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantUrl;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use LogicException;

/**
 * "Entrar como" do super admin (escopo: admin da agência). O admin recebe
 * um link de uso único, válido por 2 minutos, no endereço da profissional.
 * A entrada fica na auditoria e o painel mostra um aviso enquanto durar.
 */
final class Impersonation
{
    public const SESSION_KEY = 'impersonated_by';

    private const TTL_SECONDS = 120;

    public function __construct(private readonly Audit $audit) {}

    public function link(User $admin, Tenant $tenant): string
    {
        if (! $admin->is_super_admin) {
            throw new LogicException('Só o super admin pode entrar como a profissional.');
        }

        $owner = $tenant->owner()->first() ?? throw new LogicException('A profissional não tem usuária dona.');
        $nonce = Str::random(40);

        Cache::put('impersonate:'.$nonce, ['admin_id' => $admin->id, 'admin' => $admin->email, 'user_id' => $owner->id, 'tenant_id' => $tenant->id], self::TTL_SECONDS);

        $this->audit->record('tenant.impersonate', $tenant, after: ['usuaria' => $owner->email], tenant: $tenant, actorLabel: $admin->email);

        return TenantUrl::signed($tenant, 'impersonate.enter', ['nonce' => $nonce], CarbonImmutable::now()->addSeconds(self::TTL_SECONDS));
    }

    /**
     * Consome o link (uma vez só).
     *
     * @return array{admin_id: int, admin: string, user_id: int, tenant_id: int}|null
     */
    public function consume(string $nonce): ?array
    {
        /** @var array{admin_id: int, admin: string, user_id: int, tenant_id: int}|null $data */
        $data = Cache::pull('impersonate:'.$nonce);

        return is_array($data) ? $data : null;
    }
}
