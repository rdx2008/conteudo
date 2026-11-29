<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Tipo de massagem usado no filtro do diretório. Cadastrado pela agência.
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property int $sort_order
 */
class MassageType extends Model
{
    protected $fillable = ['name', 'slug', 'sort_order'];

    /** Lista inicial, usada pelo seeder e pela migração de dados. */
    public const DEFAULTS = [
        'Tântrica', 'Nuru', 'Relaxante', 'Sensual', 'Lingam', 'Yoni',
        'Tailandesa', 'Pedras quentes', 'Drenagem', 'Para casais',
    ];
}
