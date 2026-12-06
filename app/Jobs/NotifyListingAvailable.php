<?php

namespace App\Jobs;

use App\Domains\Directory\AvailabilityAlerts;
use App\Models\DirectoryListing;
use App\Support\Tenancy\TenantScope;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Avisa quem pediu "me avise" que ela está disponível agora. */
final class NotifyListingAvailable implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly int $listingId) {}

    public function handle(AvailabilityAlerts $alerts): void
    {
        $listing = DirectoryListing::query()->withoutGlobalScope(TenantScope::class)->visible()->find($this->listingId);

        if ($listing !== null) {
            $alerts->notify($listing);
        }
    }
}
