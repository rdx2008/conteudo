<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Fase 11 (retenção): campanhas por WhatsApp, lista de espera e
| programa de indicação entre profissionais.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaigns', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            // inactive_30 | inactive_60 | inactive_90 | all
            $table->string('segment', 20);
            $table->text('body');
            $table->unsignedInteger('total')->default(0);
            $table->timestamps();

            $table->index(['tenant_id', 'created_at']);
        });

        Schema::create('waitlist_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('tenant_customers')->cascadeOnDelete();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            // Dia que a cliente queria (no fuso da profissional).
            $table->date('day');
            // waiting | notified
            $table->string('status', 12)->default('waiting');
            $table->timestamp('notified_at')->nullable();
            $table->timestamps();

            $table->unique(['customer_id', 'service_id', 'day']);
            $table->index(['tenant_id', 'service_id', 'day', 'status']);
        });

        // Resultado de cada campanha: quantas saíram, falharam ou foram ignoradas.
        Schema::table('message_logs', function (Blueprint $table): void {
            $table->foreignId('campaign_id')->nullable()->constrained('campaigns')->nullOnDelete();
        });

        // Quanto do crédito de indicação foi abatido nesta fatura (volta se ela
        // for cancelada antes de paga).
        Schema::table('platform_invoices', function (Blueprint $table): void {
            $table->unsignedInteger('credit_used_cents')->default(0);
        });

        Schema::table('tenants', function (Blueprint $table): void {
            $table->string('referral_code', 12)->nullable()->unique();
            $table->foreignId('referred_by_tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->timestamp('referral_rewarded_at')->nullable();
            // Crédito de indicação, abatido da próxima mensalidade.
            $table->unsignedInteger('platform_credit_cents')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->dropUnique(['referral_code']);
            $table->dropForeign(['referred_by_tenant_id']);
            $table->dropColumn(['referral_code', 'referred_by_tenant_id', 'referral_rewarded_at', 'platform_credit_cents']);
        });

        Schema::table('platform_invoices', function (Blueprint $table): void {
            $table->dropColumn('credit_used_cents');
        });

        Schema::table('message_logs', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('campaign_id');
        });

        Schema::dropIfExists('waitlist_entries');
        Schema::dropIfExists('campaigns');
    }
};
