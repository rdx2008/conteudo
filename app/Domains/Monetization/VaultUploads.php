<?php

namespace App\Domains\Monetization;

use App\Models\Tenant;
use App\Models\VaultConsent;
use App\Models\VaultItem;
use App\Models\VaultMedia;
use Carbon\CarbonImmutable;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Envio de mídias dos packs (escopo T11 e decisão D5).
 *
 * Cada envio grava a declaração da profissional (vault_consents) e cada
 * mídia aponta para ela. Os arquivos vão para o disco privado; imagens
 * ganham uma cópia com marca d'água (o original nunca é alterado).
 */
final class VaultUploads
{
    public const DISK = 'local';

    public const IMAGE_MIMES = ['image/jpeg', 'image/png', 'image/webp'];

    public const VIDEO_MIMES = ['video/mp4', 'video/webm', 'video/quicktime'];

    /**
     * @param  list<UploadedFile>  $files
     * @param  list<string>  $externalUrls
     * @return list<VaultMedia>
     */
    public function store(Tenant $tenant, VaultItem $item, array $files, array $externalUrls, ?int $userId, ?string $ip, ?string $userAgent): array
    {
        $consent = VaultConsent::query()->create([
            'user_id' => $userId,
            'terms_version' => VaultConsent::TERMS_VERSION,
            'ip' => $ip,
            'user_agent' => $userAgent === null ? null : mb_substr($userAgent, 0, 500),
            'media_count' => count($files) + count($externalUrls),
            'accepted_at' => CarbonImmutable::now(),
        ]);

        $position = (int) VaultMedia::query()->where('vault_item_id', $item->id)->max('position');
        $created = [];
        $written = [];

        try {
            DB::transaction(function () use ($tenant, $item, $files, $externalUrls, $consent, &$position, &$created, &$written): void {
                foreach ($files as $file) {
                    $mime = (string) $file->getMimeType();
                    $type = in_array($mime, self::IMAGE_MIMES, true) ? 'image' : 'video';
                    $dir = sprintf('vault/%d/%d', $tenant->id, $item->id);
                    $name = Str::uuid()->toString().'.'.($file->guessExtension() ?? 'bin');
                    $path = $file->storeAs($dir, $name, self::DISK);

                    if ($path === false) {
                        throw new \RuntimeException('Não foi possível salvar o arquivo.');
                    }

                    $written[] = $path;
                    $watermarked = $type === 'image' ? $this->watermark($path, $this->watermarkText($tenant)) : null;

                    if ($watermarked !== null) {
                        $written[] = $watermarked;
                    }

                    $created[] = VaultMedia::query()->create([
                        'vault_item_id' => $item->id,
                        'type' => $type,
                        'storage_path' => $path,
                        'watermarked_path' => $watermarked,
                        'mime' => $mime,
                        'size_bytes' => (int) $file->getSize(),
                        'position' => ++$position,
                        'vault_consent_id' => $consent->id,
                    ]);
                }

                foreach ($externalUrls as $url) {
                    $created[] = VaultMedia::query()->create([
                        'vault_item_id' => $item->id,
                        'type' => 'external',
                        'external_url' => $url,
                        'position' => ++$position,
                        'vault_consent_id' => $consent->id,
                    ]);
                }

                if ($item->preview_media_id === null) {
                    $preview = collect($created)->firstWhere('type', 'image');

                    if ($preview !== null) {
                        $item->forceFill(['preview_media_id' => $preview->id])->save();
                    }
                }
            });
        } catch (Throwable $e) {
            Storage::disk(self::DISK)->delete($written);

            throw $e;
        }

        return $created;
    }

    public function delete(VaultMedia $media): void
    {
        $paths = array_filter([$media->storage_path, $media->watermarked_path]);
        $item = $media->item;

        $media->delete();
        Storage::disk(self::DISK)->delete($paths);

        if ($item->preview_media_id === $media->id) {
            $next = VaultMedia::query()->where('vault_item_id', $item->id)->where('type', 'image')->orderBy('position')->first();
            $item->forceFill(['preview_media_id' => $next?->id])->save();
        }
    }

    public function watermarkText(Tenant $tenant): string
    {
        $name = $tenant->settings['vault']['watermark_name'] ?? null;

        return is_string($name) && trim($name) !== '' ? trim($name) : $tenant->name;
    }

    /**
     * Cópia da imagem com o nome da profissional no canto, em faixa
     * semitransparente. Devolve o caminho da cópia, ou null se a imagem
     * não puder ser lida (o original continua salvo).
     */
    private function watermark(string $path, string $text): ?string
    {
        $disk = Storage::disk(self::DISK);
        $bytes = $disk->get($path);

        if ($bytes === null) {
            return null;
        }

        $image = @imagecreatefromstring($bytes);

        if (! $image instanceof GdImage) {
            return null;
        }

        $width = imagesx($image);
        $height = imagesy($image);
        $text = mb_substr(Str::ascii($text), 0, 60);

        // Texto na fonte embutida do GD, desenhado pequeno e ampliado para
        // ~35% da largura: não depende de arquivo de fonte no servidor.
        $font = 5;
        $tw = imagefontwidth($font) * strlen($text) + 8;
        $th = max(1, imagefontheight($font) + 6);
        $stamp = imagecreatetruecolor(max(1, $tw), $th);
        imagesavealpha($stamp, true);
        $band = imagecolorallocatealpha($stamp, 0, 0, 0, 80);
        $ink = imagecolorallocatealpha($stamp, 255, 255, 255, 20);

        if ($band === false || $ink === false) {
            return null;
        }

        imagefill($stamp, 0, 0, $band);
        imagestring($stamp, $font, 4, 3, $text, $ink);

        $scale = max(1.0, ($width * 0.35) / $tw);
        $dw = (int) round($tw * $scale);
        $dh = (int) round($th * $scale);
        $margin = (int) round(min($width, $height) * 0.03);

        imagealphablending($image, true);
        imagecopyresampled($image, $stamp, max(0, $width - $dw - $margin), max(0, $height - $dh - $margin), 0, 0, $dw, $dh, $tw, $th);

        ob_start();
        imagejpeg($image, null, 88);
        $out = (string) ob_get_clean();

        imagedestroy($image);
        imagedestroy($stamp);

        $wmPath = preg_replace('/\.[a-z0-9]+$/i', '', $path).'-wm.jpg';
        $disk->put($wmPath, $out);

        return $wmPath;
    }
}
