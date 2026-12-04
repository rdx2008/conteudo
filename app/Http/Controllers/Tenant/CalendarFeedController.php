<?php

namespace App\Http\Controllers\Tenant;

use App\Domains\Scheduling\CalendarFeed;
use App\Http\Controllers\Controller;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\Response;

/** Link secreto da agenda (.ics) que o calendário do celular consulta. */
final class CalendarFeedController extends Controller
{
    public function __invoke(CurrentTenant $current, CalendarFeed $feed, string $token): Response
    {
        $tenant = $current->getOrFail();

        abort_unless($tenant->calendar_token !== null && hash_equals($tenant->calendar_token, $token), 404);

        return response($feed->ics($tenant), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="agenda.ics"',
            'Cache-Control' => 'private, max-age=300',
            'X-Robots-Tag' => 'noindex',
        ]);
    }
}
