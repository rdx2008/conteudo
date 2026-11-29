<?php

use App\Models\MassageType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/*
| Fase 7, presença online: domínio próprio (P8), encurtador (P10), link na
| bio (T13) e diretório da rede (P9). O site em si usa tenants.settings.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenant_domains', function (Blueprint $table) {
            $table->string('status', 30)->default('active')->after('type');
            $table->timestamp('registered_at')->nullable()->after('verified_at');
            $table->timestamp('expires_at')->nullable()->after('registered_at');
            $table->timestamp('reminder_sent_at')->nullable()->after('expires_at');
            $table->timestamp('last_checked_at')->nullable()->after('reminder_sent_at');
            $table->string('last_error', 255)->nullable()->after('last_checked_at');
        });

        Schema::create('short_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('link_key', 60)->nullable();
            $table->string('slug', 60)->unique();
            $table->string('target_url', 2000);
            $table->unsignedBigInteger('clicks')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['tenant_id', 'link_key']);
        });

        Schema::create('link_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained()->cascadeOnDelete();
            $table->json('profile')->nullable();
            $table->json('style')->nullable();
            $table->unsignedBigInteger('visits')->default(0);
            $table->timestamps();
        });

        Schema::create('link_buttons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('label', 80);
            $table->string('url', 2000)->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->boolean('is_active')->default(true);
            $table->foreignId('short_link_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->index(['tenant_id', 'position']);
        });

        Schema::create('cities', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->char('state', 2);
            $table->string('slug', 140)->unique();
            $table->timestamps();
        });

        Schema::create('neighborhoods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('city_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('slug', 140);
            $table->timestamps();

            $table->unique(['city_id', 'slug']);
        });

        Schema::create('massage_types', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('slug', 90)->unique();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('directory_listings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('title', 120);
            $table->string('slug', 140)->unique();
            $table->foreignId('city_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('neighborhood_id')->nullable()->constrained()->nullOnDelete();
            $table->text('description')->nullable();
            $table->string('cover_path')->nullable();
            $table->json('photos')->nullable();
            $table->string('status', 20)->default('draft');
            $table->boolean('auto_hidden')->default(false);
            $table->string('rejection_reason', 255)->nullable();
            $table->unsignedBigInteger('views')->default(0);
            $table->unsignedBigInteger('booking_clicks')->default(0);
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'auto_hidden']);
        });

        Schema::create('directory_listing_types', function (Blueprint $table) {
            $table->foreignId('directory_listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('massage_type_id')->constrained()->cascadeOnDelete();
            $table->primary(['directory_listing_id', 'massage_type_id']);
        });

        // Tipos iniciais do filtro do diretório; a agência edita no admin.
        $now = now();
        DB::table('massage_types')->insert(array_map(fn (string $name, int $i): array => [
            'name' => $name,
            'slug' => Str::slug($name),
            'sort_order' => $i,
            'created_at' => $now,
            'updated_at' => $now,
        ], MassageType::DEFAULTS, array_keys(MassageType::DEFAULTS)));
    }

    public function down(): void
    {
        Schema::dropIfExists('directory_listing_types');
        Schema::dropIfExists('directory_listings');
        Schema::dropIfExists('massage_types');
        Schema::dropIfExists('neighborhoods');
        Schema::dropIfExists('cities');
        Schema::dropIfExists('link_buttons');
        Schema::dropIfExists('link_pages');
        Schema::dropIfExists('short_links');

        Schema::table('tenant_domains', function (Blueprint $table) {
            $table->dropColumn(['status', 'registered_at', 'expires_at', 'reminder_sent_at', 'last_checked_at', 'last_error']);
        });
    }
};
