<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Novo layout do diretório: valores, características, onde atende,
| pagamento, vídeos, selo de verificada, "disponível agora" e avaliações
| de clientes com atendimento concluído (moderadas pela agência).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('directory_listings', function (Blueprint $table): void {
            $table->string('tagline', 160)->nullable();
            $table->json('prices')->nullable();
            $table->unsignedInteger('price_from_cents')->nullable()->index();
            $table->json('specs')->nullable();
            $table->json('service_locations')->nullable();
            $table->json('payment_methods')->nullable();
            $table->json('videos')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('available_until')->nullable();
            $table->decimal('rating_avg', 3, 2)->default(0);
            $table->unsignedInteger('rating_count')->default(0);
            $table->unsignedBigInteger('whatsapp_clicks')->default(0);
        });

        Schema::create('directory_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('directory_listing_id')->constrained()->cascadeOnDelete();
            // Uma avaliação por atendimento concluído.
            $table->foreignId('booking_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('tenant_customers')->nullOnDelete();
            $table->string('author_name', 60);
            $table->unsignedTinyInteger('rating');
            $table->text('comment')->nullable();
            $table->string('status', 20)->default('pending');
            $table->timestamp('moderated_at')->nullable();
            $table->timestamps();

            $table->index(['directory_listing_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('directory_reviews');

        Schema::table('directory_listings', function (Blueprint $table): void {
            $table->dropIndex(['price_from_cents']);
            $table->dropColumn([
                'tagline', 'prices', 'price_from_cents', 'specs', 'service_locations', 'payment_methods',
                'videos', 'verified_at', 'available_until', 'rating_avg', 'rating_count', 'whatsapp_clicks',
            ]);
        });
    }
};
