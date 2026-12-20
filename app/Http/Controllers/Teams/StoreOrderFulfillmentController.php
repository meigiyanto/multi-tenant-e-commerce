<?php

namespace App\Http\Controllers\Teams;

use App\Exceptions\Shipping\FulfillmentUnavailableException;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Store;
use App\Models\Team;
use App\Services\Shipping\FulfillmentBookingService;
use App\Services\Shipping\KomerceFulfillmentProvider;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Merchant actions for aggregator fulfillment (stage 4b): book + schedule
 * pickup, generate/download the label, cancel the booking, and refresh
 * tracking. Every action is tenant-scoped through the team/store/order
 * chain, exactly like the manual order actions.
 */
class StoreOrderFulfillmentController extends Controller
{
    public function bookPickup(
        Request $request,
        Team $team,
        Store $store,
        Order $order,
        FulfillmentBookingService $fulfillment,
    ): RedirectResponse {
        $this->authorizeOrder($team, $store, $order);

        $validated = $request->validate([
            'pickup_at' => ['required', 'date'],
            'vehicle' => ['required', 'string', Rule::in(KomerceFulfillmentProvider::VEHICLES)],
        ]);

        try {
            $shipment = $fulfillment->bookPickup(
                $store,
                $order,
                $request->user('web'),
                Carbon::parse($validated['pickup_at']),
                $validated['vehicle'],
            );
        } catch (FulfillmentUnavailableException $exception) {
            return back()->withErrors(['fulfillment' => $exception->getMessage()]);
        }

        return $this->backToOrder($team, $store, $order)
            ->with('success', 'Courier pickup scheduled. Airway bill: '.($shipment->tracking_number ?? 'pending').'.');
    }

    public function printLabel(
        Team $team,
        Store $store,
        Order $order,
        FulfillmentBookingService $fulfillment,
    ): RedirectResponse {
        $this->authorizeOrder($team, $store, $order);

        try {
            $fulfillment->label($store, $order);
        } catch (FulfillmentUnavailableException $exception) {
            return back()->withErrors(['fulfillment' => $exception->getMessage()]);
        }

        return $this->backToOrder($team, $store, $order)
            ->with('success', 'Shipping label generated. Download it from the fulfillment panel.');
    }

    public function downloadLabel(
        Team $team,
        Store $store,
        Order $order,
        FulfillmentBookingService $fulfillment,
    ): BinaryFileResponse|RedirectResponse {
        $this->authorizeOrder($team, $store, $order);

        try {
            $shipment = $fulfillment->providerShipment($store, $order);
        } catch (FulfillmentUnavailableException $exception) {
            return back()->withErrors(['fulfillment' => $exception->getMessage()]);
        }

        if (blank($shipment->label_url)) {
            return back()->withErrors(['fulfillment' => 'No label has been generated for this booking yet.']);
        }

        if (str_starts_with((string) $shipment->label_url, 'http')) {
            return redirect()->away((string) $shipment->label_url);
        }

        abort_unless($fulfillment->labelFileExists($shipment), 404);

        return response()->download(
            Storage::disk('local')->path((string) $shipment->label_url),
            'label-'.$order->order_number.'.pdf',
            ['Content-Type' => 'application/pdf'],
        );
    }

    public function cancel(
        Team $team,
        Store $store,
        Order $order,
        FulfillmentBookingService $fulfillment,
    ): RedirectResponse {
        $this->authorizeOrder($team, $store, $order);

        try {
            $fulfillment->cancel($store, $order);
        } catch (FulfillmentUnavailableException $exception) {
            return back()->withErrors(['fulfillment' => $exception->getMessage()]);
        }

        return $this->backToOrder($team, $store, $order)
            ->with('success', 'Courier booking cancelled. The order is back to processing and can be shipped manually or booked again.');
    }

    public function syncTracking(
        Team $team,
        Store $store,
        Order $order,
        FulfillmentBookingService $fulfillment,
    ): RedirectResponse {
        $this->authorizeOrder($team, $store, $order);

        try {
            $created = $fulfillment->syncTracking($store, $order);
        } catch (FulfillmentUnavailableException $exception) {
            return back()->withErrors(['fulfillment' => $exception->getMessage()]);
        }

        return $this->backToOrder($team, $store, $order)
            ->with('success', $created > 0
                ? 'Tracking updated with '.$created.' new event(s).'
                : 'Tracking is already up to date.');
    }

    private function backToOrder(Team $team, Store $store, Order $order): RedirectResponse
    {
        return to_route('teams.stores.orders.show', [
            'team' => $team->slug,
            'store' => $store->id,
            'order' => $order->id,
        ]);
    }

    private function authorizeOrder(Team $team, Store $store, Order $order): void
    {
        abort_unless((int) $store->team_id === (int) $team->id, 404);
        Gate::authorize('update', $store);
        abort_unless((int) $order->store_id === (int) $store->id, 404);
    }
}
