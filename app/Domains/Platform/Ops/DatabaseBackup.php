<?php

namespace App\Domains\Platform\Ops;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Backup do PostgreSQL (escopo, seção 16): pg_dump em formato custom,
 * enviado para um disco fora da VPS, retenção de N dias. A verificação
 * baixa o último dump e confere com pg_restore que ele é legível e traz
 * as tabelas principais; opcionalmente restaura num banco descartável.
 */
final class DatabaseBackup
{
    /** Tabelas que precisam estar no dump para ele valer. */
    public const REQUIRED_TABLES = ['tenants', 'users', 'plans', 'bookings', 'customers', 'orders', 'wallet_entries'];

    /** @return array{file: string, bytes: int, pruned: int} */
    public function run(): array
    {
        $db = $this->connection();
        $local = $this->tempFile('dump');

        try {
            $result = Process::env(['PGPASSWORD' => $db['password']])
                ->timeout(3600)
                ->run([
                    'pg_dump', '--format=custom', '--no-owner', '--no-acl',
                    '--host='.$db['host'], '--port='.$db['port'],
                    '--username='.$db['username'], '--file='.$local, $db['database'],
                ]);

            if (! $result->successful()) {
                throw new RuntimeException('pg_dump falhou: '.mb_substr(trim($result->errorOutput()), 0, 300));
            }

            $bytes = (int) @filesize($local);

            if ($bytes === 0) {
                throw new RuntimeException('pg_dump gerou um arquivo vazio.');
            }

            $file = $this->path().'/'.now()->utc()->format('Y-m-d_His').'.dump';
            $stream = fopen($local, 'rb');

            if ($stream === false) {
                throw new RuntimeException('Não consegui ler o dump local.');
            }

            try {
                $this->disk()->writeStream($file, $stream);
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }

            $pruned = $this->prune();
            Cache::forever(Health::BACKUP_KEY, ['at' => now()->timestamp, 'file' => $file, 'bytes' => $bytes]);

            return ['file' => $file, 'bytes' => $bytes, 'pruned' => $pruned];
        } finally {
            @unlink($local);
        }
    }

    /**
     * @return array{file: string, bytes: int, tables: int, missing: list<string>, restored: bool, tenants: int|null}
     */
    public function verify(bool $restore = false): array
    {
        $file = $this->latest();

        if ($file === null) {
            throw new RuntimeException('Nenhum backup encontrado em '.$this->path().'.');
        }

        $local = $this->tempFile('verify');

        try {
            $stream = $this->disk()->readStream($file);
            $out = fopen($local, 'wb');

            if ($stream === null || $out === false) {
                throw new RuntimeException('Não consegui baixar '.$file.'.');
            }

            stream_copy_to_stream($stream, $out);
            fclose($out);
            fclose($stream);

            $list = Process::timeout(600)->run(['pg_restore', '--list', $local]);

            if (! $list->successful()) {
                throw new RuntimeException('pg_restore não leu o dump: '.mb_substr(trim($list->errorOutput()), 0, 300));
            }

            preg_match_all('/TABLE DATA \S+ (\S+)/', $list->output(), $m);
            $tables = array_values(array_unique($m[1]));
            $missing = array_values(array_diff(self::REQUIRED_TABLES, $tables));

            $tenants = null;

            if ($restore && $missing === []) {
                $tenants = $this->restoreInto($local);
            }

            $report = [
                'file' => $file,
                'bytes' => (int) filesize($local),
                'tables' => count($tables),
                'missing' => $missing,
                'restored' => $tenants !== null,
                'tenants' => $tenants,
            ];

            if ($missing === []) {
                Cache::forever(Health::BACKUP_VERIFY_KEY, ['at' => now()->timestamp] + $report);
            }

            return $report;
        } finally {
            @unlink($local);
        }
    }

    /** Restaura no banco descartável e conta as profissionais. */
    private function restoreInto(string $local): int
    {
        $target = (string) config('platform.backup.verify_database');

        if ($target === '') {
            throw new RuntimeException('Defina BACKUP_VERIFY_DATABASE para testar a restauração.');
        }

        $db = $this->connection();

        if ($target === $db['database']) {
            throw new RuntimeException('BACKUP_VERIFY_DATABASE não pode ser o banco de produção.');
        }

        $base = ['--host='.$db['host'], '--port='.$db['port'], '--username='.$db['username']];
        $env = ['PGPASSWORD' => $db['password']];

        $restore = Process::env($env)->timeout(3600)->run([
            'pg_restore', '--clean', '--if-exists', '--no-owner', '--no-acl', ...$base, '--dbname='.$target, $local,
        ]);

        if (! $restore->successful()) {
            throw new RuntimeException('Restauração falhou: '.mb_substr(trim($restore->errorOutput()), 0, 300));
        }

        $count = Process::env($env)->timeout(60)->run([
            'psql', ...$base, '--dbname='.$target, '--tuples-only', '--no-align', '--command=select count(*) from tenants',
        ]);

        if (! $count->successful()) {
            throw new RuntimeException('Consulta no banco restaurado falhou.');
        }

        return (int) trim($count->output());
    }

    public function latest(): ?string
    {
        $files = collect($this->disk()->files($this->path()))
            ->filter(fn (string $f): bool => str_ends_with($f, '.dump'))
            ->sort()
            ->values();

        return $files->last();
    }

    /** Apaga dumps mais velhos que a retenção, sempre mantendo o mais novo. */
    private function prune(): int
    {
        $limit = now()->utc()->subDays(max(1, (int) config('platform.backup.retention_days', 30)))->format('Y-m-d_His');
        $latest = $this->latest();
        $pruned = 0;

        foreach ($this->disk()->files($this->path()) as $f) {
            if ($f !== $latest && str_ends_with($f, '.dump') && basename($f, '.dump') < $limit) {
                $this->disk()->delete($f);
                $pruned++;
            }
        }

        return $pruned;
    }

    /** @return array{host: string, port: string, database: string, username: string, password: string} */
    private function connection(): array
    {
        $name = (string) (config('platform.backup.connection') ?: config('database.default'));
        /** @var array<string, mixed> $cfg */
        $cfg = (array) config('database.connections.'.$name);

        if (($cfg['driver'] ?? null) !== 'pgsql') {
            throw new RuntimeException('Backup suportado só para PostgreSQL (conexão atual: '.$name.').');
        }

        return [
            'host' => (string) ($cfg['host'] ?? '127.0.0.1'),
            'port' => (string) ($cfg['port'] ?? '5432'),
            'database' => (string) ($cfg['database'] ?? ''),
            'username' => (string) ($cfg['username'] ?? ''),
            'password' => (string) ($cfg['password'] ?? ''),
        ];
    }

    private function disk(): Filesystem
    {
        return Storage::disk((string) config('platform.backup.disk', 's3'));
    }

    private function path(): string
    {
        return trim((string) config('platform.backup.path', 'backups/db'), '/');
    }

    private function tempFile(string $prefix): string
    {
        $file = tempnam(sys_get_temp_dir(), 'mbp-'.$prefix.'-');

        if ($file === false) {
            throw new RuntimeException('Sem espaço temporário para o backup.');
        }

        return $file;
    }
}
