<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One tracking milestone for a shipment, as reported by the fulfillment
 * provider (stage 4c fills these from webhook/polling). The composite
 * foreign keys keep every event inside its own store tenant.
 *
 * @property Carbon $occurred_at
 * @property array<string, mixed>|null $payload
 */
#[Fillable([
    'store_id', 'order_id', 'shipment_id', 'status', 'description',
    'payload', 'occurred_at',
])]
class ShipmentEvent extends Model
{
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Shipment, $this> */
    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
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
