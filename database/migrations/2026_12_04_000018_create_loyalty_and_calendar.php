<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Fidelidade: um selo por atendimento concluído. Quando junta o número que
| a profissional definiu, vira crédito de presente na carteira da cliente
| e os selos usados apontam para esse crédito.
|
| Agenda no celular: link secreto (.ics) para o calendário da profissional.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loyalty_stamps', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('tenant_customers')->cascadeOnDelete();
            $table->foreignId('booking_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('wallet_lot_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->index(['tenant_id', 'customer_id', 'wallet_lot_id']);
        });

        Schema::table('tenants', function (Blueprint $table): void {
            $table->string('calendar_token', 64)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->dropUnique(['calendar_token']);
            $table->dropColumn('calendar_token');
        });
        Schema::dropIfExists('loyalty_stamps');
    }
};
