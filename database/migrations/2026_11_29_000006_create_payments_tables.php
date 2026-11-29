<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pagamentos dos clientes (Fase 2, escopo T9 e decisão D3).
 *
 * O dinheiro cai na conta Asaas da própria profissional. A chave dela e o
 * token do webhook ficam criptografados (cast encrypted, depende da APP_KEY).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_payment_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained()->cascadeOnDelete();
            $table->text('asaas_api_key')->nullable();
            $table->string('asaas_key_hint', 8)->nullable();
            $table->string('environment', 20)->nullable(); // sandbox | production
            $table->string('account_name', 190)->nullable();
            $table->string('webhook_id', 60)->nullable();
            $table->text('webhook_token')->nullable();
            $table->boolean('pix_enabled')->default(true);
            $table->boolean('card_enabled')->default(true);
            $table->timestamp('validated_at')->nullable();
            $table->timestamp('last_error_at')->nullable();
            $table->string('last_error', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('tenant_customers')->restrictOnDelete();
            $table->string('number', 20);
            // Identifica o pedido no link de checkout, sem login.
            $table->string('token', 64)->unique();
            $table->string('status', 20)->index();
            $table->unsignedInteger('total_cents');
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'number']);
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('purchasable_type', 60);
            $table->unsignedBigInteger('purchasable_id');
            $table->string('description', 255);
            $table->unsignedInteger('quantity')->default(1);
            $table->unsignedInteger('amount_cents');
            $table->json('meta')->nullable();
            $table->timestamps();
            $table->index(['purchasable_type', 'purchasable_id']);
        });

        // Serve às duas camadas: pedidos da profissional e, na Fase 3,
        // faturas da plataforma (relação polimórfica payable).
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->string('payable_type', 60);
            $table->unsignedBigInteger('payable_id');
            $table->string('gateway', 20)->default('asaas');
            $table->string('environment', 20)->nullable();
            $table->string('gateway_charge_id', 60)->nullable();
            $table->string('method', 20);
            $table->unsignedInteger('amount_cents');
            $table->string('status', 20)->index();
            $table->text('pix_qr')->nullable();
            $table->text('pix_copy_paste')->nullable();
            $table->string('invoice_url', 255)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->json('raw')->nullable();
            $table->timestamps();
            $table->index(['payable_type', 'payable_id']);
            $table->unique(['gateway', 'gateway_charge_id']);
        });

        Schema::create('webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 40);
            $table->string('external_id', 100);
            $table->string('event', 60)->nullable();
            $table->json('payload');
            $table->timestamp('processed_at')->nullable();
            $table->string('error', 255)->nullable();
            $table->timestamps();
            $table->unique(['provider', 'external_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_events');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('tenant_payment_settings');
    }
};
