<?php

use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

pest()->extend(TestCase::class)->in('Unit');

/** URL absoluta no subdomínio da profissional. */
function tenantUrl(Tenant $tenant, string $path = '/'): string
{
    return 'http://'.$tenant->slug.'.'.config('platform.domain').'/'.ltrim($path, '/');
}

/** URL absoluta num host fixo: platform, admin, directory ou shortener. */
function hostUrl(string $host, string $path = '/'): string
{
    return 'http://'.config('platform.hosts.'.$host).'/'.ltrim($path, '/');
}
