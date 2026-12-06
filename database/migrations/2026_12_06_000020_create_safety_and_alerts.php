<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Segurança e discrição:
| - safety_checks: contato de confiança acompanha cada atendimento e recebe
|   um alerta se a profissional não disser "terminei, está tudo bem";
| - directory_alerts: "me avise quando ela estiver disponível" nos anúncios,
|   só depois de o cliente confirmar o próprio WhatsApp;
| - cobrança discreta: descrição neutra na cobrança do Asaas.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('safety_checks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('booking_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('token', 64)->unique();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamp('due_at');
            $table->timestamp('ok_at')->nullable();
            $table->timestamp('help_at')->nullable();
            $table->timestamp('alerted_at')->nullable();
            $table->timestamps();

            $table->index(['ok_at', 'alerted_at', 'due_at']);
        });

        Schema::create('directory_alerts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('directory_listing_id')->constrained()->cascadeOnDelete();
            $table->string('phone', 20);
            $table->string('token', 64)->unique();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('last_sent_at')->nullable();
            $table->timestamps();

            $table->unique(['directory_listing_id', 'phone']);
            $table->index('phone');
        });

        Schema::table('tenant_payment_settings', function (Blueprint $table): void {
            $table->boolean('discreet_billing')->default(true);
            $table->string('billing_label', 40)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tenant_payment_settings', fn (Blueprint $t) => $t->dropColumn(['discreet_billing', 'billing_label']));
        Schema::dropIfExists('directory_alerts');
        Schema::dropIfExists('safety_checks');
    }
};
