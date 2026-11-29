<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $customer_id
 * @property int $vault_item_id
 */
class VaultFavorite extends Model
{
    use BelongsToTenant;

    protected $fillable = ['customer_id', 'vault_item_id'];
}
