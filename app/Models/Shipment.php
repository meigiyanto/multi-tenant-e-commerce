<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A physical shipment for an order. Fulfillment is still manual: the
 * merchant hands the parcel to the courier outside the system and records
 * the courier-issued tracking number here. Stage 4a added the provider
 * bookkeeping columns (provider, provider_order_no, label_url,
 * provider_status, booked_at, pickup_scheduled_at, cancelled_at) that the
 * Komerce booking driver will fill in stage 4b; they stay null for manual
 * shipments.
 *
 * @property Carbon|null $shipped_at
 * @property Carbon|null $delivered_at
 * @property Carbon|null $booked_at
 * @property Carbon|null $pickup_scheduled_at
 * @property Carbon|null $cancelled_at
 */
#[Fillable([
    'store_id', 'order_id', 'provider', 'provider_order_no', 'courier',
    'service', 'tracking_number', 'tracking_url', 'label_url', 'status',
    'provider_status', 'booked_at', 'pickup_scheduled_at', 'shipped_at',
    'delivered_at', 'cancelled_at', 'notes',
])]
class Shipment extends Model
{
    public const STATUS_SHIPPED = 'shipped';

    public const STATUS_DELIVERED = 'delivered';

    protected function casts(): array
    {
        return [
            'booked_at' => 'datetime',
            'pickup_scheduled_at' => 'datetime',
            'shipped_at' => 'datetime',
            'delivered_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /** @return HasMany<ShipmentEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(ShipmentEvent::class)->orderBy('occurred_at');
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<Store, $this> */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }
}
