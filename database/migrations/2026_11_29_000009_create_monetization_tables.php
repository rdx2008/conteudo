<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Fase 5: monetização (escopo T8, T10, T11 e C1).
*/
return new class extends Migration
{
    public function up(): void
    {
        // Pacotes de crédito (1 crédito = 60 minutos).
        Schema::create('packages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('credits');
            $table->unsignedInteger('price_cents');
            $table->unsignedSmallInteger('validity_days')->default(0); // 0 = sem validade
            $table->json('service_ids')->nullable(); // null = todos os serviços
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['tenant_id', 'is_active']);
        });

        Schema::create('customer_packages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('tenant_customers')->cascadeOnDelete();
            $table->foreignId('package_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('wallet_lot_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('credits');
            $table->timestamp('expires_at')->nullable();
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique('order_id');
        });

        // Planos VIP.
        Schema::create('vip_plans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->unsignedInteger('price_cents');
            $table->unsignedSmallInteger('period_days');
            $table->boolean('vault_access')->default(true);
            $table->unsignedSmallInteger('credits')->default(0);
            $table->unsignedSmallInteger('credit_validity_days')->default(0);
            $table->json('service_ids')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('vip_subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('tenant_customers')->cascadeOnDelete();
            $table->foreignId('vip_plan_id')->constrained()->restrictOnDelete();
            $table->string('status', 12)->default('active'); // active, expired, replaced, canceled
            $table->timestamp('started_at');
            $table->timestamp('expires_at');
            $table->unsignedSmallInteger('credits_granted')->default(0);
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expiring_notified_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'customer_id', 'status']);
            $table->unique('order_id');
        });

        // Packs +18 (Vault).
        Schema::create('vault_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('access_tier', 10)->default('purchase'); // free, purchase, vip
            $table->unsignedInteger('price_cents')->default(0);
            $table->boolean('watermark')->default(true);
            $table->boolean('is_pinned')->default(false);
            $table->boolean('is_published')->default(false);
            $table->uuid('preview_media_id')->nullable();
            $table->unsignedInteger('views')->default(0);
            $table->unsignedInteger('favorites_count')->default(0);
            $table->timestamps();
            $table->index(['tenant_id', 'is_published']);
        });

        // Autorização da profissional a cada envio (decisão D5).
        Schema::create('vault_consents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('terms_version', 20);
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->unsignedSmallInteger('media_count')->default(0);
            $table->timestamp('accepted_at');
            $table->timestamps();
        });

        Schema::create('vault_media', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vault_item_id')->constrained()->cascadeOnDelete();
            $table->string('type', 10); // image, video, external
            $table->string('storage_path')->nullable();
            $table->string('watermarked_path')->nullable();
            $table->string('external_url', 1000)->nullable();
            $table->string('mime', 100)->nullable();
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->unsignedSmallInteger('position')->default(0);
            $table->foreignId('vault_consent_id')->constrained()->restrictOnDelete();
            $table->timestamps();
            $table->index(['vault_item_id', 'position']);
        });

        Schema::create('vault_grants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('tenant_customers')->cascadeOnDelete();
            $table->foreignId('vault_item_id')->constrained()->cascadeOnDelete();
            $table->string('source', 10); // purchase, manual
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->unique(['customer_id', 'vault_item_id']);
        });

        Schema::create('vault_favorites', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('tenant_customers')->cascadeOnDelete();
            $table->foreignId('vault_item_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['customer_id', 'vault_item_id']);
        });

        // Crédito de pacote ou VIP pode valer só para alguns serviços.
        Schema::table('wallet_lots', function (Blueprint $table): void {
            $table->json('service_ids')->nullable()->after('source_id');
        });

        // Verificação de maioridade do comprador (seção 12).
        Schema::table('tenant_customers', function (Blueprint $table): void {
            $table->date('birthdate')->nullable();
            $table->timestamp('age_verified_at')->nullable();
            $table->string('age_terms_version', 20)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tenant_customers', function (Blueprint $table): void {
            $table->dropColumn(['birthdate', 'age_verified_at', 'age_terms_version']);
        });
        Schema::table('wallet_lots', function (Blueprint $table): void {
            $table->dropColumn('service_ids');
        });
        Schema::dropIfExists('vault_favorites');
        Schema::dropIfExists('vault_grants');
        Schema::dropIfExists('vault_media');
        Schema::dropIfExists('vault_consents');
        Schema::dropIfExists('vault_items');
        Schema::dropIfExists('vip_subscriptions');
        Schema::dropIfExists('vip_plans');
        Schema::dropIfExists('customer_packages');
        Schema::dropIfExists('packages');
    }
};
