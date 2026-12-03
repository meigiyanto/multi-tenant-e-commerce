<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerWishlist extends Model
{
    protected $fillable = ['store_id', 'customer_id', 'product_id'];

    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function store(): BelongsTo { return $this->belongsTo(Store::class); }
}
