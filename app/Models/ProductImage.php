<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

#[Fillable(['store_id', 'product_id', 'path', 'alt_text', 'sort_order', 'is_primary'])]
class ProductImage extends Model
{
    protected function casts(): array
    {
        return ['is_primary' => 'boolean'];
    }

    public const PLACEHOLDER_URL = '/images/product-placeholder.svg';

    /**
     * Host-agnostic URL for display. When the stored file is missing
     * (for example the local project was deleted and re-cloned while
     * the database survived), fall back to a local placeholder instead
     * of a broken image. The database record is never changed.
     */
    public function url(): string
    {
        if ($this->path && Storage::disk('public')->exists($this->path)) {
            return Storage::disk('public')->url($this->path);
        }

        return self::PLACEHOLDER_URL;
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
