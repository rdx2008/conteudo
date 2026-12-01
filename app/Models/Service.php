<?php

namespace App\Models;

use App\Domains\Directory\DirectoryListings;
use App\Support\Tenancy\BelongsToTenant;
use Database\Factories\ServiceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Serviço oferecido pela profissional. Substitui o CPT massage_service.
 *
 * Primeiro model de dados da profissional: serve de referência para o
 * isolamento por tenant. O CRUD completo entra na Fase 1.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $name
 * @property string|null $description
 * @property int $price_cents
 * @property int $duration_minutes
 * @property bool $is_video
 * @property int|null $video_duration
 * @property bool $is_active
 */
class Service extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<ServiceFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'description',
        'price_cents',
        'duration_minutes',
        'is_video',
        'video_duration',
        'is_active',
    ];

    protected static function booted(): void
    {
        // O "a partir de" do diretório usa os serviços quando o anúncio não
        // tem tabela própria de valores.
        $refresh = fn (Service $service) => app(DirectoryListings::class)->refreshPrice($service->tenant_id);
        static::saved($refresh);
        static::deleted($refresh);
    }

    protected function casts(): array
    {
        return [
            'price_cents' => 'integer',
            'duration_minutes' => 'integer',
            'is_video' => 'boolean',
            'video_duration' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
