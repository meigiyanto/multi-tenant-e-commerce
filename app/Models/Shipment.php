<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A physical shipment for an order. In the current (manual) fulfillment
 * stage the merchant hands the parcel to the courier outside the system and
 * records the courier-issued tracking number here; there is no courier
 * booking, pickup, or tracking API integration yet.
 *
 * @property Carbon|null $shipped_at
 * @property Carbon|null $delivered_at
 */
#[Fillable([
    'store_id', 'order_id', 'courier', 'service', 'tracking_number',
    'tracking_url', 'status', 'shipped_at', 'delivered_at', 'notes',
])]
class Shipment extends Model
{
    public const STATUS_SHIPPED = 'shipped';

    public const STATUS_DELIVERED = 'delivered';

    protected function casts(): array
    {
        return [
            'shipped_at' => 'datetime',
            'delivered_at' => 'datetime',
        ];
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
