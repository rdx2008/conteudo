<?php

namespace App\Domains\Messaging;

use App\Domains\Messaging\Evolution\EvolutionClient;
use App\Domains\Messaging\Evolution\EvolutionException;
use App\Models\Tenant;
use App\Models\WhatsAppInstance;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;

/**
 * WhatsApp da profissional (escopo T14 e P7): uma instância da Evolution
 * por tenant, criada na primeira ativação ou quando ela abre a tela.
 */
final class WhatsAppInstances
{
    public function __construct(
        private readonly EvolutionClient $client,
        private readonly CurrentTenant $current,
    ) {}

    public function nameFor(Tenant $tenant): string
    {
        return config('services.evolution.instance_prefix', 'mbp').'-t'.$tenant->id;
    }

    /** Linha da instância, sem chamar a API. */
    public function find(Tenant $tenant): ?WhatsAppInstance
    {
        return $this->current->run($tenant, fn (): ?WhatsAppInstance => WhatsAppInstance::query()->first());
    }

    /**
     * Garante a instância na Evolution e no banco.
     *
     * @throws EvolutionException
     */
    public function ensure(Tenant $tenant): WhatsAppInstance
    {
        return $this->current->run($tenant, function (Tenant $tenant): WhatsAppInstance {
            $instance = WhatsAppInstance::query()->first();

            if ($instance !== null) {
                return $instance;
            }

            $name = $this->nameFor($tenant);

            try {
                $token = $this->client->createInstance($name);
            } catch (EvolutionException $e) {
                // Já existe no servidor (ex.: banco recriado): reaproveita.
                if (! in_array($e->status, [403, 409], true)) {
                    throw $e;
                }
                $token = null;
            }

            return WhatsAppInstance::query()->create([
                'instance_name' => $name,
                'token' => $token,
                'state' => 'close',
            ]);
        });
    }

    /**
     * QR code para ler no celular.
     *
     * @return array{qr: string|null, pairingCode: string|null}
     *
     * @throws EvolutionException
     */
    public function qr(Tenant $tenant): array
    {
        $instance = $this->ensure($tenant);

        try {
            $result = $this->client->connect($instance->instance_name);
        } catch (EvolutionException $e) {
            if (! $e->isNotFound()) {
                throw $e;
            }

            // Apagada no servidor: recria com o mesmo nome.
            $this->client->createInstance($instance->instance_name);
            $result = $this->client->connect($instance->instance_name);
        }

        $instance->forceFill(['state' => 'connecting', 'checked_at' => CarbonImmutable::now(), 'last_error' => null])->save();

        return $result;
    }

    /** Pergunta o estado à Evolution e grava. Falha de rede não muda o estado salvo. */
    public function refresh(Tenant $tenant): ?WhatsAppInstance
    {
        $instance = $this->find($tenant);

        if ($instance === null) {
            return null;
        }

        try {
            $state = $this->client->state($instance->instance_name);
        } catch (EvolutionException $e) {
            $instance->forceFill([
                'state' => $e->isNotFound() ? 'close' : $instance->state,
                'last_error' => $e->getMessage(),
                'checked_at' => CarbonImmutable::now(),
            ])->save();

            return $instance;
        }

        $wasOpen = $instance->isConnected();
        $instance->state = $state;
        $instance->checked_at = CarbonImmutable::now();
        $instance->last_error = null;

        if ($state === 'open' && ! $wasOpen) {
            $instance->connected_at = CarbonImmutable::now();
            $instance->phone = $this->client->ownerNumber($instance->instance_name) ?? $instance->phone;
        }

        $instance->save();

        return $instance;
    }

    /** @throws EvolutionException */
    public function disconnect(Tenant $tenant): void
    {
        $instance = $this->find($tenant);

        if ($instance === null) {
            return;
        }

        try {
            $this->client->logout($instance->instance_name);
        } catch (EvolutionException $e) {
            if (! $e->isNotFound() && $e->status !== 400) {
                throw $e;
            }
        }

        $instance->forceFill(['state' => 'close', 'phone' => null, 'connected_at' => null])->save();
    }

    /** Nome da instância conectada da profissional, para enviar aos clientes dela. */
    public function sendingInstance(Tenant $tenant): ?string
    {
        $instance = $this->find($tenant);

        return $instance?->isConnected() === true ? $instance->instance_name : null;
    }

    /** Instância da agência (avisos às profissionais e ao admin). */
    public static function platformInstance(): ?string
    {
        $name = config('services.evolution.platform_instance');

        return is_string($name) && $name !== '' ? $name : null;
    }
}
