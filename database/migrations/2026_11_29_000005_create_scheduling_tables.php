<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Agenda da profissional (Fase 1).
 *
 * Datas e horas de agendamento ficam em UTC. A conversão usa o fuso do
 * tenant (tenants.timezone). Horários semanais e bloqueios ficam em hora
 * local, porque "09:00 às 18:00" é uma regra do relógio dela.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Multi-profissional (decisão D6): modelado agora, telas depois.
        Schema::create('staff_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 150);
            $table->string('photo_path')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('tenant_customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 150);
            $table->string('email', 190)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('document', 20)->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_blocked')->default(false);
            $table->string('block_reason', 255)->nullable();
            $table->string('asaas_customer_id', 60)->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'email']);
            $table->index(['tenant_id', 'name']);
        });

        Schema::create('working_hours', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_id')->nullable()->constrained('staff_members')->cascadeOnDelete();
            // 0 = domingo ... 6 = sábado (Carbon::dayOfWeek)
            $table->unsignedTinyInteger('weekday');
            $table->time('start_time');
            $table->time('end_time');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['tenant_id', 'weekday']);
        });

        Schema::create('time_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_id')->nullable()->constrained('staff_members')->cascadeOnDelete();
            $table->date('date');
            // Sem horário = dia inteiro.
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->string('reason', 255)->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'date']);
        });

        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('tenant_customers')->restrictOnDelete();
            $table->foreignId('service_id')->constrained()->restrictOnDelete();
            $table->foreignId('staff_id')->nullable()->constrained('staff_members')->nullOnDelete();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->string('status', 30)->index();
            $table->string('payment_status', 20)->default('unpaid');
            $table->unsignedInteger('price_cents')->default(0);
            $table->unsignedInteger('paid_cents')->default(0);
            $table->unsignedInteger('credit_minutes_used')->default(0);
            $table->unsignedTinyInteger('reschedule_count')->default(0);
            $table->timestamp('payment_due_at')->nullable();
            // Link de autoatendimento do cliente: ver, cancelar, aceitar proposta.
            $table->string('manage_token', 64)->unique();
            $table->timestamp('confirmed_by_client_at')->nullable();
            $table->timestamp('proposed_starts_at')->nullable();
            $table->string('cancel_reason', 255)->nullable();
            $table->string('source', 20)->default('panel');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'starts_at']);
            $table->index(['tenant_id', 'customer_id']);
        });

        Schema::create('booking_status_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->string('from', 30)->nullable();
            $table->string('to', 30);
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        // Carteira: o saldo nunca é um campo editável. Saldo = soma dos
        // lançamentos dos lotes ainda válidos. Todo lançamento tem um lote.
        Schema::create('wallet_lots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('tenant_customers')->cascadeOnDelete();
            $table->string('kind', 10)->default('hours'); // hours | video
            $table->unsignedInteger('minutes');
            $table->string('source_type', 30);
            $table->unsignedBigInteger('source_id')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'customer_id', 'kind']);
        });

        Schema::create('wallet_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('tenant_customers')->cascadeOnDelete();
            $table->foreignId('lot_id')->constrained('wallet_lots')->cascadeOnDelete();
            $table->string('kind', 10)->default('hours');
            $table->string('type', 20);
            // Com sinal: positivo entra no saldo, negativo sai.
            $table->integer('minutes');
            $table->foreignId('booking_id')->nullable()->constrained()->nullOnDelete();
            $table->string('note', 255)->nullable();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['tenant_id', 'customer_id']);
            $table->index(['lot_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_entries');
        Schema::dropIfExists('wallet_lots');
        Schema::dropIfExists('booking_status_history');
        Schema::dropIfExists('bookings');
        Schema::dropIfExists('time_blocks');
        Schema::dropIfExists('working_hours');
        Schema::dropIfExists('tenant_customers');
        Schema::dropIfExists('staff_members');
    }
};
