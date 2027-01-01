<?php

namespace App\Http\Controllers;

use App\Models\Shipment;
use App\Models\Store;
use App\Services\Shipping\KomerceFulfillmentProvider;
use App\Services\Shipping\ShipmentStatusSyncService;
use App\Support\Credentials\StoreCredentialResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Receives Komerce delivery-status webhooks (stage 4c).
 *
 * The official documentation describes a JSON payload of
 * {order_no, cnote, status} with Indonesian statuses (Diajukan,
 * Dijemput, Dikirim, Dibatalkan, Selesai) and asks for a 200 response,
 * but it does not document any signature scheme ("you may implement
 * signature validation if supported"). Until that is verified against
 * the real sandbox (stage 4d), authenticity rests on layered defences:
 *
 *  1. a shared secret in the URL path (same pattern as the Fonnte
 *     webhook), compared with hash_equals and failing closed when no
 *     secret is configured. Stage 5 adds a per-store URL
 *     (/webhooks/komerce/{store}/{secret}) validated against that
 *     store's own secret; the platform URL only serves stores that have
 *     not set their own, so a platform secret can never move a
 *     merchant-credentialed store's shipments;
 *  2. the payload must name a provider_order_no/AWB pair that matches
 *     one of our own shipments — unknown orders change nothing;
 *  3. transitions are monotonic and idempotent, so a forged or replayed
 *     payload cannot move an order backwards or notify twice;
 *  4. the polling reconciliation command re-checks status against the
 *     provider API and corrects anything a lost/forged webhook missed.
 */
class KomerceWebhookController extends Controller
{
    public function __invoke(Request $request, string $secret, ShipmentStatusSyncService $sync, StoreCredentialResolver $credentials): JsonResponse
    {
        return $this->handle($request, $secret, null, $sync, $credentials);
    }

    /** Per-store webhook URL (stage 5): /webhooks/komerce/{storeId}/{secret}. */
    public function store(Request $request, string $storeId, string $secret, ShipmentStatusSyncService $sync, StoreCredentialResolver $credentials): JsonResponse
    {
        $store = Store::query()->find((int) $storeId);
        abort_if($store === null, 401);

        return $this->handle($request, $secret, $store, $sync, $credentials);
    }

    private function handle(Request $request, string $secret, ?Store $store, ShipmentStatusSyncService $sync, StoreCredentialResolver $credentials): JsonResponse
    {

        // Per-store URL: validate against that store's secret (platform
        // fallback only while the merchant has not set their own).
        // Platform URL: validate against the platform secret, and below
        // refuse shipments whose store has its own secret.
        $configuredSecret = $store !== null
            ? (string) $credentials->komerce($store)['webhook_secret']
            : (string) config('shipping.fulfillment.providers.komerce.webhook_secret');
        abort_if($configuredSecret === '' || ! hash_equals($configuredSecret, $secret), 401);

        $validated = $request->validate([
            'order_no' => ['nullable', 'string', 'max:100'],
            'cnote' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'string', 'max:100'],
            // Proof-of-delivery fields, when the provider (or the local
            // delivery simulation) sends them with a delivered status.
            'pod_receiver_name' => ['nullable', 'string', 'max:150'],
            'pod_received_at' => ['nullable', 'date'],
            'pod_note' => ['nullable', 'string', 'max:500'],
            'pod_photo_url' => ['nullable', 'string', 'max:255'],
            'simulation' => ['nullable', 'boolean'],
        ]);

        $orderNo = trim((string) ($validated['order_no'] ?? ''));
        $cnote = trim((string) ($validated['cnote'] ?? ''));
        $status = trim((string) ($validated['status'] ?? ''));

        $shipment = null;
        if ($orderNo !== '' || $cnote !== '') {
            $shipment = Shipment::query()
                ->where('provider', KomerceFulfillmentProvider::PROVIDER)
                ->when($store !== null, fn ($query) => $query->where('store_id', $store->id))
                ->when($orderNo !== '', fn ($query) => $query->where('provider_order_no', $orderNo))
                ->when($cnote !== '', fn ($query) => $query->where('tracking_number', $cnote))
                ->latest('id')
                ->first();
        }

        if ($store === null && $shipment !== null
            && $credentials->komerce($shipment->store)['webhook_secret_source'] === StoreCredentialResolver::SOURCE_STORE) {
            // This store registered its own webhook secret; the platform
            // URL must not be able to move its shipments.
            abort(401);
        }

        if ($shipment === null) {
            // Acknowledge without leaking whether the order exists;
            // Komerce retries/deactivates on non-200 responses.
            Log::info('Komerce webhook for unknown shipment ignored', [
                'order_no' => $orderNo !== '' ? $orderNo : null,
                'has_cnote' => $cnote !== '',
                'status' => $status !== '' ? $status : null,
            ]);

            return response()->json(['received' => true]);
        }

        $sync->applyProviderStatus(
            $shipment,
            $status !== '' ? $status : null,
            array_merge(
                ['order_no' => $orderNo, 'cnote' => $cnote, 'status' => $status],
                array_filter([
                    'pod_receiver_name' => $validated['pod_receiver_name'] ?? null,
                    'pod_received_at' => $validated['pod_received_at'] ?? null,
                    'pod_note' => $validated['pod_note'] ?? null,
                    'pod_photo_url' => $validated['pod_photo_url'] ?? null,
                    'simulation' => $validated['simulation'] ?? null,
                ], fn ($value) => $value !== null),
            ),
            'webhook',
            'webhook:'.$shipment->id.':'.hash('sha256', $orderNo.'|'.$cnote.'|'.mb_strtolower($status).'|'.($validated['pod_receiver_name'] ?? '')),
        );

        return response()->json(['received' => true]);
    }
}
