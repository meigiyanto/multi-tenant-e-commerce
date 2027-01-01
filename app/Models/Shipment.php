<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A physical shipment for an order. Manual shipments record the
 * courier-issued tracking number the merchant typed in. Aggregator
 * shipments (stage 4b, Komerce) are booked through the provider API: the
 * row starts as `booked` with a provider_order_no and no tracking number
 * (the AWB is only issued when pickup is scheduled), moves to
 * `pickup_scheduled` once the AWB exists, and can be `cancelled` before
 * the parcel is handed over. Provider columns stay null for manual
 * shipments.
 *
 * @property Carbon|null $shipped_at
 * @property Carbon|null $delivered_at
 * @property Carbon|null $booked_at
 * @property Carbon|null $pickup_scheduled_at
 * @property Carbon|null $cancelled_at
 * @property Carbon|null $pod_received_at
 */
#[Fillable([
    'store_id', 'order_id', 'provider', 'provider_order_no', 'courier',
    'service', 'tracking_number', 'tracking_url', 'label_url', 'status',
    'provider_status', 'booked_at', 'pickup_scheduled_at', 'shipped_at',
    'delivered_at', 'pod_receiver_name', 'pod_received_at', 'pod_note',
    'pod_photo_url', 'cancelled_at', 'notes',
])]
class Shipment extends Model
{
    public const STATUS_BOOKED = 'booked';

    public const STATUS_PICKUP_SCHEDULED = 'pickup_scheduled';

    public const STATUS_SHIPPED = 'shipped';

    public const STATUS_IN_TRANSIT = 'in_transit';

    public const STATUS_OUT_FOR_DELIVERY = 'out_for_delivery';

    public const STATUS_DELIVERED = 'delivered';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_RETURNED = 'returned';

    protected function casts(): array
    {
        return [
            'booked_at' => 'datetime',
            'pickup_scheduled_at' => 'datetime',
            'shipped_at' => 'datetime',
            'delivered_at' => 'datetime',
            'pod_received_at' => 'datetime',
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
