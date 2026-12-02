<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Registro de auditoria da plataforma. Gravado só pelo serviço Audit e
 * nunca alterado depois: sem updated_at e sem tela de edição.
 *
 * @property int $id
 * @property int|null $actor_id
 * @property string|null $actor_label
 * @property int|null $tenant_id
 * @property string|null $entity_type
 * @property int|null $entity_id
 * @property string $action
 * @property array<string, mixed>|null $before
 * @property array<string, mixed>|null $after
 * @property string|null $ip
 * @property CarbonInterface $created_at
 */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['actor_id', 'actor_label', 'tenant_id', 'entity_type', 'entity_id', 'action', 'before', 'after', 'ip'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'before' => 'array',
            'after' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** Rótulo das ações para a tela do admin. */
    public function actionLabel(): string
    {
        return match ($this->action) {
            'tenant.status' => 'Status da profissional',
            'tenant.impersonate' => 'Entrou como a profissional',
            'tenant.anonymized' => 'Dados anonimizados (retenção)',
            'customer.exported' => 'Dados da cliente exportados',
            'customer.erased' => 'Cliente excluída/anonimizada',
            'customer.blocked' => 'Cliente bloqueada',
            'customer.unblocked' => 'Cliente desbloqueada',
            'customer.whatsapp_opt_out' => 'Cliente recusou WhatsApp',
            'customer.whatsapp_opt_in' => 'Cliente voltou a aceitar WhatsApp',
            'listing.approved' => 'Anúncio aprovado',
            'listing.rejected' => 'Anúncio recusado',
            'listing.verified' => 'Anúncio verificado',
            'listing.unverified' => 'Selo de verificado retirado',
            'verification.requested' => 'Verificação solicitada',
            'verification.rejected' => 'Verificação recusada',
            'campaign.sent' => 'Campanha enviada',
            'addon.activated' => 'Domínio próprio contratado',
            'addon.canceled' => 'Domínio próprio cancelado',
            'addon.courtesy' => 'Domínio próprio de cortesia',
            'boost.activated' => 'Destaque ativado',
            'boost.courtesy' => 'Destaque de cortesia',
            'review.approved' => 'Avaliação aprovada',
            'review.rejected' => 'Avaliação recusada',
            'domain.status' => 'Status do domínio',
            'coupon.transition' => 'Cupom de transição gerado',
            default => $this->action,
        };
    }
}
