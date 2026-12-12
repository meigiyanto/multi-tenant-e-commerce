<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property Carbon $placed_at
 * @property Carbon|null $shipped_at
 * @property Carbon|null $delivered_at
 * @property Carbon|null $estimated_delivery_start_at
 * @property Carbon|null $estimated_delivery_end_at
 */
#[Fillable([
    'store_id', 'user_id', 'customer_id', 'order_number', 'status', 'payment_status', 'customer_name',
    'customer_email', 'customer_phone', 'shipping_address', 'shipping_city',
    'shipping_province', 'shipping_postal_code', 'shipping_destination_id',
    'shipping_destination_label', 'shipping_provider', 'shipping_courier',
    'shipping_service', 'shipping_weight_grams', 'shipping_booking_status', 'shipping_mode', 'shipping_booking_reference', 'shipping_booked_at', 'shipping_handover_method', 'shipping_handover_recipient', 'shipping_handover_reference', 'shipping_handover_notes', 'shipping_handed_over_at', 'preparation_status', 'preparation_checklist',
    'package_weight_grams', 'package_length_cm', 'package_width_cm', 'package_height_cm', 'package_count',
    'preparation_notes', 'preparation_started_at', 'preparation_ready_at', 'shipping_etd',
    'shipping_tracking_number', 'shipping_tracking_url', 'shipped_at',
    'estimated_delivery_start_at', 'estimated_delivery_end_at', 'delivered_at', 'customer_note', 'currency',
    'subtotal', 'shipping_amount', 'discount_amount', 'total', 'placed_at',
])]
class Order extends Model
{
    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'shipping_amount' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'total' => 'decimal:2',
            'shipping_destination_id' => 'integer',
            'shipping_weight_grams' => 'integer',
            'placed_at' => 'datetime',
            'shipped_at' => 'datetime',
            'shipping_booked_at' => 'datetime',
            'shipping_handed_over_at' => 'datetime',
            'preparation_checklist' => 'array',
            'package_weight_grams' => 'integer',
            'package_length_cm' => 'decimal:2',
            'package_width_cm' => 'decimal:2',
            'package_height_cm' => 'decimal:2',
            'package_count' => 'integer',
            'preparation_started_at' => 'datetime',
            'preparation_ready_at' => 'datetime',
            'estimated_delivery_start_at' => 'datetime',
            'estimated_delivery_end_at' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Store, $this> */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return HasMany<OrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /** @return HasMany<OrderStatusHistory, $this> */
    public function statusHistories(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class);
    }

    /** @return HasMany<InventoryReservation, $this> */
    public function inventoryReservations(): HasMany
    {
        return $this->hasMany(InventoryReservation::class);
    }

    /** @return HasMany<PaymentTransaction, $this> */
    public function paymentTransactions(): HasMany
    {
        return $this->hasMany(PaymentTransaction::class);
    }

    /** @return HasMany<NotificationDelivery, $this> */
    public function notificationDeliveries(): HasMany
    {
        return $this->hasMany(NotificationDelivery::class);
    }

    /** @return HasMany<RefundRequest, $this> */
    public function refundRequests(): HasMany
    {
        return $this->hasMany(RefundRequest::class);
    }

    /** @return HasMany<ShipmentTrackingEvent, $this> */
    public function shipmentTrackingEvents(): HasMany
    {
        return $this->hasMany(ShipmentTrackingEvent::class)->orderBy('occurred_at')->orderBy('id');
    }
}
