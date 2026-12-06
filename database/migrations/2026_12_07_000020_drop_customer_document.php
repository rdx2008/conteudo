<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * O CPF do cliente serve só para a cobrança e vai direto para o Asaas:
     * a plataforma não guarda. Apaga o que ficou de antes.
     */
    public function up(): void
    {
        Schema::table('tenant_customers', function (Blueprint $table): void {
            $table->dropColumn(['document', 'asaas_customer_id']);
        });
    }

    public function down(): void
    {
        Schema::table('tenant_customers', function (Blueprint $table): void {
            $table->string('document', 20)->nullable();
            $table->string('asaas_customer_id', 60)->nullable();
        });
    }
};
