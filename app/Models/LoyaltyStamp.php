<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Selo do cartão fidelidade: um por atendimento concluído.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $customer_id
 * @property int $booking_id
 * @property int|null $wallet_lot_id selo já trocado pelo presente
 * @property Carbon|null $created_at
 */
class LoyaltyStamp extends Model
{
    use BelongsToTenant;

    protected $fillable = ['customer_id', 'booking_id', 'wallet_lot_id'];
}
