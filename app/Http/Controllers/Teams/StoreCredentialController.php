<?php

namespace App\Http\Controllers\Teams;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Models\StoreCredential;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Per-merchant provider credentials (stage 5).
 *
 * Secrets are write-only from the merchant's point of view: the settings
 * page receives configured/not-configured status only, blank fields keep
 * the stored value (so rotation is "type the new key over it"), and
 * deleting a group returns the store to the explicit platform fallback
 * with a warning flash. Values are stored through the encrypted casts
 * on StoreCredential and never logged or echoed back.
 */
class StoreCredentialController extends Controller
{
    /** @var array<string, list<string>> */
    private const GROUPS = [
        'midtrans' => [
            'midtrans_server_key',
            'midtrans_client_key',
            'midtrans_signature_secret_key',
        ],
        'shipping' => [
            'rajaongkir_api_key',
            'komerce_api_key',
            'komerce_webhook_secret',
        ],
    ];

    public function update(Request $request, Team $team, Store $store, string $group): RedirectResponse
    {
        $this->authorizeStore($team, $store);
        abort_unless(array_key_exists($group, self::GROUPS), 404);

        $secretRule = ['nullable', 'string', 'min:8', 'max:255', 'regex:/^[A-Za-z0-9._~-]+$/'];
        $validated = $request->validate([
            'midtrans_server_key' => $secretRule,
            'midtrans_client_key' => $secretRule,
            'midtrans_signature_secret_key' => $secretRule,
            'midtrans_production' => ['sometimes', 'boolean'],
            'rajaongkir_api_key' => $secretRule,
            'komerce_api_key' => $secretRule,
            // The webhook secret travels in a URL path, so it must be
            // URL-safe and long enough to be unguessable.
            'komerce_webhook_secret' => ['nullable', 'string', 'min:16', 'max:255', 'regex:/^[A-Za-z0-9._~-]+$/'],
        ]);

        $credentials = $store->credentials()->firstOrNew(['store_id' => $store->id]);
        $provided = [];

        foreach (self::GROUPS[$group] as $field) {
            $value = trim((string) ($validated[$field] ?? ''));
            if ($value !== '') {
                $provided[$field] = $value;
            }
        }

        if ($group === 'midtrans') {
            $this->applyMidtrans($request, $credentials, $provided, $validated);
        } else {
            if ($provided === []) {
                throw ValidationException::withMessages([
                    'rajaongkir_api_key' => __('Enter at least one shipping credential, or leave this section unchanged.'),
                ]);
            }

            $credentials->fill($provided);
        }

        $credentials->save();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $group === 'midtrans'
                ? __('Midtrans credentials saved. Payments for this store now settle to your own Midtrans account.')
                : __('Shipping credentials saved for this store.'),
        ]);

        return back();
    }

    public function destroy(Team $team, Store $store, string $group): RedirectResponse
    {
        $this->authorizeStore($team, $store);
        abort_unless(array_key_exists($group, self::GROUPS), 404);

        $credentials = $store->credentials()->first();

        if ($credentials !== null) {
            foreach (self::GROUPS[$group] as $field) {
                $credentials->{$field} = null;
            }
            if ($group === 'midtrans') {
                $credentials->midtrans_production = null;
            }
            $credentials->save();
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $group === 'midtrans'
                ? __('Store Midtrans credentials removed. This store now falls back to the platform Midtrans account, so payments settle to the platform, not to you.')
                : __('Store shipping credentials removed. This store now falls back to the platform shipping keys and balance.'),
        ]);

        return back();
    }

    /**
     * @param  array<string, string>  $provided
     * @param  array<string, mixed>  $validated
     */
    private function applyMidtrans(Request $request, StoreCredential $credentials, array $provided, array $validated): void
    {
        $hasExisting = $credentials->exists && $credentials->hasMidtransCredentials();
        $productionProvided = $request->has('midtrans_production');

        if ($provided === [] && ! $productionProvided) {
            throw ValidationException::withMessages([
                'midtrans_server_key' => __('Enter your Midtrans keys, or leave this section unchanged.'),
            ]);
        }

        if (! $hasExisting) {
            // First save must be the whole group: a partial group would
            // silently keep settling through the platform fallback.
            foreach (self::GROUPS['midtrans'] as $field) {
                if (! isset($provided[$field])) {
                    throw ValidationException::withMessages([
                        $field => __('All three Midtrans keys are required the first time you save them.'),
                    ]);
                }
            }
            if (! $productionProvided) {
                throw ValidationException::withMessages([
                    'midtrans_production' => __('Choose whether these Midtrans keys are sandbox or production keys.'),
                ]);
            }
        }

        $credentials->fill($provided);
        if ($productionProvided) {
            $credentials->midtrans_production = (bool) $validated['midtrans_production'];
        }
    }

    private function authorizeStore(Team $team, Store $store): void
    {
        abort_unless((int) $store->team_id === (int) $team->id, 404);
        Gate::authorize('update', $store);
    }
}
