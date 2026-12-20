<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Encrypted per-store provider credentials (stage 5).
 *
 * Secret attributes use Laravel's `encrypted` cast, are hidden from
 * array/JSON serialization, and must never be sent to the frontend, an
 * API response, or a log. The merchant UI only ever receives configured /
 * not-configured status from StoreCredentialResolver.
 *
 * @property int $store_id
 * @property bool|null $midtrans_production
 */
#[Fillable([
    'store_id',
    'midtrans_server_key',
    'midtrans_client_key',
    'midtrans_signature_secret_key',
    'midtrans_production',
    'rajaongkir_api_key',
    'komerce_api_key',
    'komerce_webhook_secret',
])]
#[Hidden([
    'midtrans_server_key',
    'midtrans_client_key',
    'midtrans_signature_secret_key',
    'rajaongkir_api_key',
    'komerce_api_key',
    'komerce_webhook_secret',
])]
class StoreCredential extends Model
{
    /** @return BelongsTo<Store, $this> */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * Midtrans credentials only count as the merchant's own when the whole
     * group is present; a partial group must never mix a merchant server
     * key with the platform signature secret (or the reverse).
     */
    public function hasMidtransCredentials(): bool
    {
        return filled($this->midtrans_server_key)
            && filled($this->midtrans_client_key)
            && filled($this->midtrans_signature_secret_key)
            && $this->midtrans_production !== null;
    }

    protected function casts(): array
    {
        return [
            'midtrans_server_key' => 'encrypted',
            'midtrans_client_key' => 'encrypted',
            'midtrans_signature_secret_key' => 'encrypted',
            'midtrans_production' => 'boolean',
            'rajaongkir_api_key' => 'encrypted',
            'komerce_api_key' => 'encrypted',
            'komerce_webhook_secret' => 'encrypted',
        ];
    }
}
