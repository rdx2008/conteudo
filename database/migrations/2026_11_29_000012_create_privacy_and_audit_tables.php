<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Fase 8: LGPD e auditoria.
| - Consentimento e recusa de WhatsApp na ficha da cliente.
| - Marca de anonimização na cliente e na profissional cancelada.
| - audit_logs: quem fez o quê, com o antes e o depois.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenant_customers', function (Blueprint $table): void {
            $table->timestamp('whatsapp_consent_at')->nullable()->after('asaas_customer_id');
            $table->string('whatsapp_consent_source', 30)->nullable()->after('whatsapp_consent_at');
            $table->timestamp('whatsapp_opt_out_at')->nullable()->after('whatsapp_consent_source');
            $table->timestamp('anonymized_at')->nullable()->after('whatsapp_opt_out_at');
        });

        Schema::table('tenants', function (Blueprint $table): void {
            $table->timestamp('anonymized_at')->nullable()->after('canceled_at');
        });

        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_label', 190)->nullable();
            $table->foreignId('tenant_id')->nullable()->constrained()->nullOnDelete();
            $table->string('entity_type', 60)->nullable();
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->string('action', 60);
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['tenant_id', 'created_at']);
            $table->index(['entity_type', 'entity_id']);
            $table->index('action');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');

        Schema::table('tenants', function (Blueprint $table): void {
            $table->dropColumn('anonymized_at');
        });

        Schema::table('tenant_customers', function (Blueprint $table): void {
            $table->dropColumn(['whatsapp_consent_at', 'whatsapp_consent_source', 'whatsapp_opt_out_at', 'anonymized_at']);
        });
    }
};
