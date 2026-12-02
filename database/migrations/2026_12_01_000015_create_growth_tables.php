<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Fase 10 (crescimento): destaque pago no diretório, estatísticas do
| anúncio, origem dos agendamentos e verificação de perfil.
*/
return new class extends Migration
{
    public function up(): void
    {
        // Fatura da mensalidade ou de destaque: o ciclo de cobrança só
        // olha as de mensalidade.
        Schema::table('platform_invoices', function (Blueprint $table): void {
            $table->string('kind', 20)->default('subscription')->index();
        });

        Schema::create('boost_plans', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 60);
            $table->unsignedSmallInteger('days');
            $table->unsignedInteger('price_cents');
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('listing_boosts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('directory_listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('boost_plan_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('platform_invoice_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('days');
            $table->unsignedInteger('price_cents')->default(0);
            // pending (aguardando pagamento) | active | expired | canceled
            $table->string('status', 20)->default('pending');
            // paid | courtesy
            $table->string('source', 20)->default('paid');
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamps();

            $table->index(['directory_listing_id', 'status']);
        });

        Schema::table('directory_listings', function (Blueprint $table): void {
            // Fim do destaque em vigor; a ordenação do portal usa só esta coluna.
            $table->timestamp('boosted_until')->nullable()->index();
        });

        Schema::create('listing_stats', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('directory_listing_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->unsignedTinyInteger('hour');
            $table->unsignedInteger('views')->default(0);
            $table->unsignedInteger('whatsapp_clicks')->default(0);
            $table->unsignedInteger('booking_clicks')->default(0);

            $table->unique(['directory_listing_id', 'day', 'hour']);
            $table->index('day');
        });

        // De onde veio o agendamento (por ora: "diretorio").
        Schema::table('bookings', function (Blueprint $table): void {
            $table->string('origin', 20)->nullable()->index();
        });

        Schema::create('listing_verifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('directory_listing_id')->constrained()->cascadeOnDelete();
            // Arquivos no disco privado; apagados assim que a agência decide.
            $table->string('document_path')->nullable();
            $table->string('selfie_path')->nullable();
            // pending | approved | rejected
            $table->string('status', 20)->default('pending');
            $table->string('rejection_reason', 255)->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['directory_listing_id', 'status']);
        });

        // Planos de destaque iniciais; a agência ajusta preços no admin.
        $now = now();
        DB::table('boost_plans')->insert([
            ['name' => 'Destaque 7 dias', 'days' => 7, 'price_cents' => 3990, 'is_active' => true, 'sort_order' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Destaque 15 dias', 'days' => 15, 'price_cents' => 6990, 'is_active' => true, 'sort_order' => 2, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Destaque 30 dias', 'days' => 30, 'price_cents' => 11990, 'is_active' => true, 'sort_order' => 3, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('listing_verifications');

        Schema::table('bookings', function (Blueprint $table): void {
            $table->dropIndex(['origin']);
            $table->dropColumn('origin');
        });

        Schema::dropIfExists('listing_stats');

        Schema::table('directory_listings', function (Blueprint $table): void {
            $table->dropIndex(['boosted_until']);
            $table->dropColumn('boosted_until');
        });

        Schema::dropIfExists('listing_boosts');
        Schema::dropIfExists('boost_plans');

        Schema::table('platform_invoices', function (Blueprint $table): void {
            $table->dropIndex(['kind']);
            $table->dropColumn('kind');
        });
    }
};
