<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Fase 4: comunicação (escopo T14, T15 e P13).
*/
return new class extends Migration
{
    public function up(): void
    {
        // Instância da Evolution API de cada profissional (WhatsApp dela).
        Schema::create('whatsapp_instances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('instance_name')->unique();
            $table->text('token')->nullable(); // criptografado (cast encrypted)
            $table->string('state', 20)->default('close'); // open, connecting, close
            $table->string('phone', 20)->nullable();
            $table->timestamp('connected_at')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
        });

        // Texto editado pela profissional; sem linha, vale o padrão do código.
        Schema::create('message_templates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('key', 60);
            $table->text('body');
            $table->timestamps();
            $table->unique(['tenant_id', 'key']);
        });

        // Toda mensagem enviada (ou tentada). tenant_id nulo = da agência.
        Schema::create('message_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('channel', 10); // whatsapp, mail
            $table->string('event', 60);
            $table->string('audience', 20); // customer, professional, admin
            $table->string('recipient');
            $table->string('instance')->nullable();
            $table->string('subject_line')->nullable();
            $table->text('body');
            $table->string('action_url', 500)->nullable();
            $table->string('fallback_email')->nullable();
            $table->string('status', 10)->default('queued'); // queued, sent, failed, skipped
            $table->text('error')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->nullableMorphs('subject');
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->index(['subject_type', 'subject_id', 'event']);
            $table->index(['tenant_id', 'id']);
        });

        Schema::table('bookings', function (Blueprint $table): void {
            $table->timestamp('reminder_sent_at')->nullable()->after('confirmed_by_client_at');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            $table->dropColumn('reminder_sent_at');
        });
        Schema::dropIfExists('message_logs');
        Schema::dropIfExists('message_templates');
        Schema::dropIfExists('whatsapp_instances');
    }
};
