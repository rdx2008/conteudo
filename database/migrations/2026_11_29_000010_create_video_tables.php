<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Fase 6: vídeo chamada (escopo T12 e seção 8.3).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('video_packs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->unsignedSmallInteger('minutes');
            $table->unsignedInteger('price_cents');
            $table->unsignedSmallInteger('validity_days')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('video_pack_sales', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('tenant_customers')->cascadeOnDelete();
            $table->foreignId('video_pack_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->foreignId('wallet_lot_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('minutes');
            $table->timestamp('expires_at')->nullable();
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('video_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('booking_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('tenant_customers')->cascadeOnDelete();
            $table->string('room_name')->unique();
            $table->timestamp('scheduled_start');
            $table->unsignedSmallInteger('scheduled_duration');
            $table->string('status', 24)->default('scheduled');
            $table->timestamp('pro_joined_at')->nullable();
            $table->timestamp('client_joined_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamp('last_hb_pro')->nullable();
            $table->timestamp('last_hb_client')->nullable();
            $table->unsignedSmallInteger('minutes_reserved')->default(0);
            $table->unsignedSmallInteger('minutes_consumed')->default(0);
            $table->unsignedSmallInteger('minutes_refunded')->default(0);
            $table->unsignedInteger('price_per_minute_cents')->default(0);
            $table->timestamps();
            $table->index(['status', 'scheduled_start']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('video_sessions');
        Schema::dropIfExists('video_pack_sales');
        Schema::dropIfExists('video_packs');
    }
};
