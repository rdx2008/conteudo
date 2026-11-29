<?php

namespace App\Domains\Site;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Fotos e vídeos públicos (site, link na bio, anúncio do diretório), no
 * disco "public". Fotos são reduzidas e convertidas para WebP, o que tira
 * os metadados da câmera (localização, aparelho).
 */
final class PublicMedia
{
    public const IMAGE_MAX_KB = 8192;

    public const VIDEO_MAX_KB = 30720;

    /** Grava a foto e devolve o caminho no disco. */
    public function storeImage(UploadedFile $file, string $dir, int $maxWidth = 1920): string
    {
        $source = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));

        if ($source === false) {
            throw new RuntimeException('Não foi possível ler a imagem.');
        }

        $width = imagesx($source);
        if ($width > $maxWidth) {
            $scaled = imagescale($source, $maxWidth);
            if ($scaled !== false) {
                imagedestroy($source);
                $source = $scaled;
            }
        }

        imagealphablending($source, false);
        imagesavealpha($source, true);

        ob_start();
        imagewebp($source, null, 80);
        $bytes = (string) ob_get_clean();
        imagedestroy($source);

        $path = trim($dir, '/').'/'.Str::lower(Str::random(24)).'.webp';
        Storage::disk('public')->put($path, $bytes);

        return $path;
    }

    public function storeVideo(UploadedFile $file, string $dir): string
    {
        $ext = strtolower($file->getClientOriginalExtension()) === 'webm' ? 'webm' : 'mp4';

        return (string) Storage::disk('public')->putFileAs(trim($dir, '/'), $file, Str::lower(Str::random(24)).'.'.$ext);
    }

    public function url(string $path): string
    {
        return Storage::disk('public')->url($path);
    }

    /** Apaga um arquivo que esta classe gravou. Ignora caminhos de fora. */
    public function delete(?string $pathOrUrl): void
    {
        $path = $this->pathFrom($pathOrUrl);

        if ($path !== null) {
            Storage::disk('public')->delete($path);
        }
    }

    /** Converte a URL salva de volta no caminho do disco. */
    public function pathFrom(?string $pathOrUrl): ?string
    {
        if ($pathOrUrl === null || $pathOrUrl === '') {
            return null;
        }

        $marker = '/storage/';
        $pos = strpos($pathOrUrl, $marker);
        $path = $pos === false ? $pathOrUrl : substr($pathOrUrl, $pos + strlen($marker));

        // Só o que foi enviado pela plataforma (sites/, links/, anuncios/).
        return preg_match('#^(sites|links|anuncios)/[A-Za-z0-9/_-]+\.(webp|mp4|webm)$#', $path) === 1 ? $path : null;
    }
}
