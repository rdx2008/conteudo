<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $platform_invoice_id
 * @property string $description
 * @property string|null $module
 * @property int $amount_cents negativo quando é desconto
 */
class PlatformInvoiceItem extends Model
{
    protected $fillable = ['description', 'module', 'amount_cents'];

    protected function casts(): array
    {
        return ['amount_cents' => 'integer'];
    }
}
