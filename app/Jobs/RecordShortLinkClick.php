<?php

namespace App\Jobs;

use App\Models\ShortLink;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Soma um clique no link curto, fora do caminho do redirect (escopo P10). */
final class RecordShortLinkClick implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $shortLinkId) {}

    public function handle(): void
    {
        ShortLink::query()->whereKey($this->shortLinkId)->increment('clicks');
    }
}
