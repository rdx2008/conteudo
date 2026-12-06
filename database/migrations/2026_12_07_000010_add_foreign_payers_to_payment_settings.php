<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Cliente estrangeiro sem CPF paga com cartão (pagador estrangeiro
        // do Asaas, que depende de liberação na conta dela).
        Schema::table('tenant_payment_settings', function (Blueprint $table): void {
            $table->boolean('foreign_payers')->default(false)->after('card_enabled');
        });
    }

    public function down(): void
    {
        Schema::table('tenant_payment_settings', function (Blueprint $table): void {
            $table->dropColumn('foreign_payers');
        });
    }
};
