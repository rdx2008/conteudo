<?php

namespace App\Domains\Domains;

use App\Enums\DomainStatus;
use App\Enums\DomainType;
use App\Models\Tenant;
use App\Models\TenantDomain;
use App\Support\Tenancy\HostPattern;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Domínio próprio da profissional (escopo P8).
 *
 * 1. Ela cadastra o domínio (ou pede para a agência registrar).
 * 2. Aponta o DNS: TXT de verificação + CNAME ou A para a plataforma.
 * 3. "Verificar agora" (ou a rotina diária) confere o DNS e ativa.
 * 4. Depois de 11 meses, o RDAP informa o vencimento.
 */
final class CustomDomains
{
    public const TXT_PREFIX = '_mbp-verify';

    public const EXPIRING_DAYS = 30;

    public function __construct(
        private readonly DnsLookup $dns,
        private readonly RdapClient $rdap,
        private readonly TraefikRoutes $traefik,
    ) {}

    public function add(Tenant $tenant, string $host, bool $wantsRegistration): TenantDomain
    {
        $host = HostPattern::normalize((string) preg_replace('#^https?://#', '', trim($host)));
        $host = explode('/', $host)[0];

        $this->assertAcceptable($host);

        return TenantDomain::query()->create([
            'tenant_id' => $tenant->id,
            'host' => $host,
            'type' => DomainType::Custom,
            'status' => $wantsRegistration ? DomainStatus::Requested : DomainStatus::AwaitingDns,
            'is_primary' => false,
            'verification_token' => Str::lower(Str::random(32)),
        ]);
    }

    /**
     * "Esse domínio está livre?" para a tela da profissional. Confere o
     * formato, se já é usado aqui e o registro (RDAP). O resultado fica 10
     * minutos em cache para a mesma busca não bater de novo no registro.
     *
     * @return array{host: string, status: string, message: string, expiresAt: string|null}
     */
    public function availability(string $host): array
    {
        $host = HostPattern::normalize((string) preg_replace('#^https?://#', '', trim($host)));
        $host = explode('/', $host)[0];

        $this->assertValidName($host);

        if (TenantDomain::query()->where('host', $host)->exists()) {
            return ['host' => $host, 'status' => 'in_use', 'message' => 'Este domínio já está cadastrado na plataforma.', 'expiresAt' => null];
        }

        $registrable = $this->rdap->registrable($host);
        $result = Cache::remember('rdap:availability:'.$registrable, 600, fn (): array => $this->rdap->availability($registrable));

        return [
            'host' => $host,
            'status' => $result['status'],
            'message' => match ($result['status']) {
                'available' => $registrable.' parece livre. A agência confirma no momento do registro.',
                'registered' => $registrable.' já está registrado'.($result['expiresAt'] !== null ? ' (vence em '.$result['expiresAt']->format('d/m/Y').')' : '').'. Se for seu, cadastre e aponte o DNS; se não, escolha outro nome.',
                default => 'Não foi possível consultar o registro agora. Tente de novo em instantes.',
            },
            'expiresAt' => $result['expiresAt']?->format('Y-m-d'),
        ];
    }

    /** Nome do registro TXT que a profissional cria. */
    public function txtName(TenantDomain $domain): string
    {
        return self::TXT_PREFIX.'.'.$domain->host;
    }

    /**
     * Confere o DNS. Precisa do TXT com o token e, se a plataforma tiver
     * destino configurado, do CNAME ou A apontando para ela.
     */
    public function verify(TenantDomain $domain): bool
    {
        $error = $this->dnsProblem($domain);

        $domain->forceFill([
            'last_checked_at' => CarbonImmutable::now(),
            'last_error' => $error,
        ]);

        if ($error === null) {
            $domain->forceFill([
                'verified_at' => $domain->verified_at ?? CarbonImmutable::now(),
                'registered_at' => $domain->registered_at ?? CarbonImmutable::now(),
                'status' => DomainStatus::Active,
            ]);
        }

        $domain->save();

        if ($error === null) {
            $this->traefik->sync();
        }

        return $error === null;
    }

    /** O domínio vira o endereço principal do site (links, e-mails, QR). */
    public function makePrimary(TenantDomain $domain): void
    {
        if ($domain->verified_at === null) {
            throw ValidationException::withMessages(['domain' => 'Verifique o domínio antes de usar como principal.']);
        }

        DB::transaction(function () use ($domain): void {
            TenantDomain::query()->where('tenant_id', $domain->tenant_id)->update(['is_primary' => false]);
            $domain->forceFill(['is_primary' => true])->save();
        });
    }

    /** Volta para o subdomínio da plataforma como principal. */
    public function usePlatformAddress(Tenant $tenant): void
    {
        DB::transaction(function () use ($tenant): void {
            TenantDomain::query()->where('tenant_id', $tenant->id)->update(['is_primary' => false]);
            TenantDomain::query()->where('tenant_id', $tenant->id)->where('type', DomainType::Subdomain)->update(['is_primary' => true]);
        });
    }

    public function remove(TenantDomain $domain): void
    {
        if ($domain->type !== DomainType::Custom) {
            throw ValidationException::withMessages(['domain' => 'O endereço da plataforma não pode ser removido.']);
        }

        $tenantId = $domain->tenant_id;
        $wasPrimary = $domain->is_primary;
        $domain->delete();

        if ($wasPrimary) {
            TenantDomain::query()->where('tenant_id', $tenantId)->where('type', DomainType::Subdomain)->update(['is_primary' => true]);
        }

        $this->traefik->sync();
    }

    /**
     * Rotina diária: tenta verificar quem aguarda DNS e consulta o
     * vencimento de quem já passou de 11 meses.
     *
     * @return array{verified: int, expiring: int}
     */
    public function daily(): array
    {
        $verified = 0;
        $expiring = 0;

        TenantDomain::query()
            ->where('type', DomainType::Custom)
            ->where('status', DomainStatus::AwaitingDns)
            ->each(function (TenantDomain $domain) use (&$verified): void {
                $verified += $this->verify($domain) ? 1 : 0;
            });

        TenantDomain::query()
            ->where('type', DomainType::Custom)
            ->whereNotNull('verified_at')
            ->where('registered_at', '<=', CarbonImmutable::now()->subMonths(11))
            ->each(function (TenantDomain $domain) use (&$expiring): void {
                $this->refreshExpiration($domain);
                $expiring += $domain->status === DomainStatus::Expiring ? 1 : 0;
            });

        return ['verified' => $verified, 'expiring' => $expiring];
    }

    public function refreshExpiration(TenantDomain $domain): void
    {
        $expires = $this->rdap->expiresAt($domain->host) ?? $domain->expires_at;
        $domain->expires_at = $expires;
        $domain->last_checked_at = CarbonImmutable::now();

        if ($expires !== null) {
            $domain->status = match (true) {
                $expires->isPast() => DomainStatus::Expired,
                $expires->lte(CarbonImmutable::now()->addDays(self::EXPIRING_DAYS)) => DomainStatus::Expiring,
                default => DomainStatus::Active,
            };
        }

        $domain->save();
    }

    /** Mensagem do que falta no DNS, ou null se estiver tudo certo. */
    public function dnsProblem(TenantDomain $domain): ?string
    {
        $txt = $this->dns->txt($this->txtName($domain));
        if (! in_array((string) $domain->verification_token, array_map('trim', $txt), true)) {
            return 'Registro TXT de verificação não encontrado.';
        }

        $cname = config('platform.custom_domains.cname_target');
        $ip = config('platform.custom_domains.a_record');
        $wantsCname = is_string($cname) && $cname !== '';
        $wantsIp = is_string($ip) && $ip !== '';

        if (! $wantsCname && ! $wantsIp) {
            return null;
        }

        if ($wantsCname && in_array(rtrim(strtolower($cname), '.'), $this->dns->cname($domain->host), true)) {
            return null;
        }

        if ($wantsIp && in_array($ip, $this->dns->a($domain->host), true)) {
            return null;
        }

        return 'O domínio ainda não aponta para a plataforma (CNAME ou A).';
    }

    private function assertValidName(string $host): void
    {
        $valid = preg_match('/^(?=.{4,190}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,24}$/', $host) === 1;
        $platform = strtolower((string) config('platform.domain'));
        $reserved = in_array($host, HostPattern::reservedHosts(), true)
            || $host === $platform
            || str_ends_with($host, '.'.$platform);

        if (! $valid || $reserved) {
            throw ValidationException::withMessages(['host' => 'Informe um domínio válido, como meusite.com.br.']);
        }
    }

    private function assertAcceptable(string $host): void
    {
        $this->assertValidName($host);

        if (TenantDomain::query()->where('host', $host)->exists()) {
            throw ValidationException::withMessages(['host' => 'Este domínio já está cadastrado.']);
        }
    }
}
