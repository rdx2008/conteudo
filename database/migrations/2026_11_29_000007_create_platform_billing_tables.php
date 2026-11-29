<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Plataforma SaaS (Fase 3): assinatura da profissional, faturas da
 * mensalidade e cupons. Cobrança pela conta Asaas da AGÊNCIA.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('document', 20)->nullable()->after('name'); // CPF ou CNPJ, só dígitos
            $table->string('whatsapp', 30)->nullable()->after('document');
            $table->unsignedTinyInteger('billing_day')->nullable()->after('plan_id');
            $table->date('next_charge_date')->nullable()->after('billing_day');
            $table->boolean('cancel_at_period_end')->default(false)->after('next_charge_date');
            $table->string('asaas_customer_id', 60)->nullable()->after('cancel_at_period_end');
            $table->timestamp('activated_at')->nullable()->after('asaas_customer_id');
        });

        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('type', 20); // percent | fixed | trial
            // percent: 1-100 · fixed: centavos · trial: dias
            $table->unsignedInteger('value');
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('used_count')->default(0);
            $table->date('valid_until')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('platform_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('number', 20)->unique();
            // Link de pagamento sem login (/pagamento/{token}).
            $table->string('token', 64)->unique();
            $table->date('period_start');
            $table->date('period_end');
            $table->date('due_date');
            $table->unsignedInteger('subtotal_cents');
            $table->unsignedInteger('discount_cents')->default(0);
            $table->unsignedInteger('total_cents');
            $table->string('status', 20)->index();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'due_date']);
        });

        Schema::create('platform_invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('platform_invoice_id')->constrained()->cascadeOnDelete();
            $table->string('description', 255);
            $table->string('module', 30)->nullable();
            $table->integer('amount_cents'); // desconto entra negativo
            $table->timestamps();
        });

        Schema::create('coupon_redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coupon_id')->constrained()->restrictOnDelete();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('platform_invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['coupon_id', 'tenant_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coupon_redemptions');
        Schema::dropIfExists('platform_invoice_items');
        Schema::dropIfExists('platform_invoices');
        Schema::dropIfExists('coupons');

        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn(['document', 'whatsapp', 'billing_day', 'next_charge_date', 'cancel_at_period_end', 'asaas_customer_id', 'activated_at']);
        });
    }
};
