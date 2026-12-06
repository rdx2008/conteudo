<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Os testes não dependem do build do Vite.
        $this->withoutVite();

        // Nenhum teste fala com serviço de fora (Asaas, WhatsApp, mapas):
        // quem precisa simula com Http::fake().
        Http::preventStrayRequests();
    }
}
