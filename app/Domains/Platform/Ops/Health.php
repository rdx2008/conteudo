<?php

namespace App\Domains\Platform\Ops;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Throwable;

/**
 * Saúde da operação (escopo, seção 16): banco, cache, scheduler parado,
 * fila acumulada e backup atrasado. Usado por /ops/saude e por
 * `platform:launch-check`.
 */
final class Health
{
    public const HEARTBEAT_KEY = 'ops:scheduler_heartbeat';

    public const BACKUP_KEY = 'ops:last_backup';

    public const BACKUP_VERIFY_KEY = 'ops:last_backup_verify';

    /** Backup diário: tolera um dia e algumas horas de atraso. */
    private const BACKUP_MAX_AGE_HOURS = 30;

    /**
     * @return list<array{name: string, ok: bool, detail: string}>
     */
    public function checks(): array
    {
        $checks = [
            $this->check('banco', function (): string {
                DB::select('select 1');

                return 'ok';
            }),
            $this->check('cache', function (): string {
                Cache::put('ops:ping', 1, 10);

                return Cache::get('ops:ping') === 1 ? 'ok' : throw new \RuntimeException('cache não devolveu o valor');
            }),
            $this->scheduler(),
        ];

        foreach ((array) config('platform.ops.queues', []) as $queue) {
            $checks[] = $this->queue((string) $queue);
        }

        if (config('platform.backup.enabled')) {
            $checks[] = $this->backup();
        }

        return $checks;
    }

    /** @param  list<array{name: string, ok: bool, detail: string}>  $checks */
    public static function allOk(array $checks): bool
    {
        return collect($checks)->every(fn (array $c): bool => $c['ok']);
    }

    /** @return array{name: string, ok: bool, detail: string} */
    private function scheduler(): array
    {
        $last = Cache::get(self::HEARTBEAT_KEY);
        $max = (int) config('platform.ops.scheduler_max_lag_minutes', 5);

        if (! is_int($last)) {
            return ['name' => 'scheduler', 'ok' => false, 'detail' => 'nenhum sinal do scheduler'];
        }

        $lag = intdiv(max(0, now()->getTimestamp() - $last), 60);

        return [
            'name' => 'scheduler',
            'ok' => $lag <= $max,
            'detail' => $lag === 0 ? 'rodando' : 'último sinal há '.$lag.' min',
        ];
    }

    /** @return array{name: string, ok: bool, detail: string} */
    private function queue(string $queue): array
    {
        return $this->check('fila '.$queue, function () use ($queue): string {
            $size = Queue::size($queue);
            $max = (int) config('platform.ops.queue_max', 200);

            if ($size > $max) {
                throw new \RuntimeException($size.' jobs pendentes (limite '.$max.')');
            }

            return $size.' pendentes';
        });
    }

    /** @return array{name: string, ok: bool, detail: string} */
    private function backup(): array
    {
        /** @var array{at?: int, file?: string, bytes?: int}|null $last */
        $last = Cache::get(self::BACKUP_KEY);

        if (! is_array($last) || ! isset($last['at'])) {
            return ['name' => 'backup', 'ok' => false, 'detail' => 'nenhum backup registrado'];
        }

        $hours = intdiv(max(0, now()->getTimestamp() - $last['at']), 3600);

        return [
            'name' => 'backup',
            'ok' => $hours <= self::BACKUP_MAX_AGE_HOURS,
            'detail' => 'último há '.$hours.' h ('.number_format(($last['bytes'] ?? 0) / 1048576, 1, ',', '.').' MB)',
        ];
    }

    /**
     * @param  callable(): string  $probe
     * @return array{name: string, ok: bool, detail: string}
     */
    private function check(string $name, callable $probe): array
    {
        try {
            return ['name' => $name, 'ok' => true, 'detail' => $probe()];
        } catch (Throwable $e) {
            return ['name' => $name, 'ok' => false, 'detail' => mb_substr($e->getMessage(), 0, 160)];
        }
    }
}
