<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Busca pelo mapa nos anúncios. Coordenadas só do CENTRO do bairro e da
| cidade (nunca do endereço da profissional), e ela escolhe aparecer.
*/
return new class extends Migration
{
    public function up(): void
    {
        foreach (['cities', 'neighborhoods'] as $table) {
            Schema::table($table, function (Blueprint $t): void {
                $t->decimal('lat', 9, 6)->nullable();
                $t->decimal('lng', 9, 6)->nullable();
                // Tentativa de buscar as coordenadas: não repete toda hora quando não acha.
                $t->timestamp('geocoded_at')->nullable();
            });
        }

        Schema::table('directory_listings', function (Blueprint $t): void {
            $t->boolean('show_on_map')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('directory_listings', fn (Blueprint $t) => $t->dropColumn('show_on_map'));

        foreach (['cities', 'neighborhoods'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn(['lat', 'lng', 'geocoded_at']));
        }
    }
};
