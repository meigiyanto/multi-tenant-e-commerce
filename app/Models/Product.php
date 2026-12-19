<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['store_id', 'category_id', 'name', 'slug', 'status', 'description', 'price', 'compare_at_price', 'track_inventory', 'weight_grams', 'length_cm', 'width_cm', 'height_cm'])]
/**
 * @property int $weight_grams
 * @property int|null $length_cm
 * @property int|null $width_cm
 * @property int|null $height_cm
 * @property bool $track_inventory
 * @property numeric-string|float|int $price
 * @property string $name
 */
class Product extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'compare_at_price' => 'decimal:2',
            'track_inventory' => 'boolean',
            'weight_grams' => 'integer',
            'length_cm' => 'integer',
            'width_cm' => 'integer',
            'height_cm' => 'integer',
        ];
    }

    /**
     * Weight couriers charge for: the greater of actual weight and
     * volumetric weight. Volumetric uses the standard Indonesian courier
     * divisor of 6000 (length x width x height in cm / 6000 = kg).
     * Products without complete dimensions use actual weight only.
     */
    public function chargeableWeightGrams(): int
    {
        $actual = (int) ($this->weight_grams ?? 1000);

        if ($this->length_cm > 0 && $this->width_cm > 0 && $this->height_cm > 0) {
            $volumetric = (int) ceil($this->length_cm * $this->width_cm * $this->height_cm * 1000 / 6000);

            return max($actual, $volumetric);
        }

        return $actual;
    }

    /** @return BelongsTo<Store, $this> */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return HasMany<ProductVariant, $this> */
    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    /** @return HasMany<ProductReview, $this> */
    public function reviews(): HasMany
    {
        return $this->hasMany(ProductReview::class);
    }

    /** @return HasMany<ProductImage, $this> */
    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('sort_order');
    }
}
