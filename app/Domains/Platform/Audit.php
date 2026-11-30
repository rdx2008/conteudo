<?php

namespace App\Domains\Platform;

use App\Models\AuditLog;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Throwable;

/**
 * Trilha de auditoria (escopo: auditoria do admin e LGPD). Grava quem fez,
 * em qual profissional, sobre qual registro, com o antes e o depois.
 *
 * Nunca derruba a operação: se a gravação falhar, o erro vai para o log.
 */
final class Audit
{
    public function __construct(private readonly CurrentTenant $current) {}

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public function record(string $action, ?Model $entity = null, array $before = [], array $after = [], ?Tenant $tenant = null, ?string $actorLabel = null): void
    {
        try {
            $user = Auth::user();

            AuditLog::query()->create([
                'actor_id' => $user instanceof User ? $user->id : null,
                'actor_label' => $actorLabel ?? ($user instanceof User ? $user->email : (app()->runningInConsole() ? 'sistema' : 'visitante')),
                'tenant_id' => $tenant !== null ? $tenant->id : ($entity instanceof Tenant ? $entity->id : ($entity?->getAttribute('tenant_id') ?? $this->current->id())),
                'entity_type' => $entity?->getMorphClass(),
                'entity_id' => $entity?->getKey(),
                'action' => $action,
                'before' => $before === [] ? null : $before,
                'after' => $after === [] ? null : $after,
                'ip' => app()->runningInConsole() ? null : request()->ip(),
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
