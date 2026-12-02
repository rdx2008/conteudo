<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Cliente que quer ser avisada se abrir horário de um serviço num dia.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $customer_id
 * @property int $service_id
 * @property Carbon $day
 * @property string $status waiting | notified
 * @property Carbon|null $notified_at
 * @property-read Customer $customer
 * @property-read Service $service
 */
class WaitlistEntry extends Model
{
    use BelongsToTenant;

    public const WAITING = 'waiting';

    public const NOTIFIED = 'notified';

    protected $fillable = ['customer_id', 'service_id', 'day', 'status', 'notified_at'];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => self::WAITING];

    protected function casts(): array
    {
        return ['day' => 'date', 'notified_at' => 'datetime'];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }
}
