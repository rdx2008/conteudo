<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * Atendente de uma profissional com equipe (decisão D6). Modelado agora
 * para os agendamentos já nascerem com staff_id; as telas vêm depois.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $name
 * @property bool $is_active
 */
class StaffMember extends Model
{
    use BelongsToTenant;

    protected $fillable = ['user_id', 'name', 'photo_path', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
