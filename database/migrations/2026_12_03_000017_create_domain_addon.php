<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Domínio próprio como produto: o admin define, em cada plano, se é
| oferecido e por quanto por mês. Quem contrata ganha um add-on, cobrado
| junto com a mensalidade.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table): void {
            // null: não oferecido · 0: incluso no plano · valor: R$ por mês (em centavos)
            $table->unsignedInteger('custom_domain_cents')->nullable();
        });

        Schema::create('tenant_addons', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('key', 30);
            // paid | courtesy
            $table->string('source', 12)->default('paid');
            // Preço mensal combinado na contratação; mudar o plano depois não reajusta.
            $table->unsignedInteger('price_cents')->default(0);
            // pending (aguardando 1º pagamento) | active | ended
            $table->string('status', 12)->default('pending');
            // Fatura proporcional do 1º período.
            $table->foreignId('platform_invoice_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->timestamp('started_at')->nullable();
            // Cancelado: continua valendo até o fim do período já pago.
            $table->timestamp('canceled_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'key', 'status']);
        });

        // Valores iniciais; o admin ajusta em cada plano.
        DB::table('plans')->where('name', 'Completo')->update(['custom_domain_cents' => 0]);
        DB::table('plans')->where('name', '!=', 'Completo')->whereNull('custom_domain_cents')->update(['custom_domain_cents' => 1990]);

        // Quem já usa domínio próprio não perde: ganha cortesia da agência.
        $now = now();
        $owners = DB::table('tenant_domains')->where('type', 'custom')->distinct()->pluck('tenant_id');

        foreach ($owners as $tenantId) {
            DB::table('tenant_addons')->insert([
                'tenant_id' => $tenantId, 'key' => 'custom_domain', 'source' => 'courtesy', 'price_cents' => 0,
                'status' => 'active', 'started_at' => $now, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_addons');

        Schema::table('plans', function (Blueprint $table): void {
            $table->dropColumn('custom_domain_cents');
        });
    }
};
