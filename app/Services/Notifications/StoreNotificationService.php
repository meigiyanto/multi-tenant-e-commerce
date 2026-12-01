<?php

namespace App\Services\Notifications;

use App\Enums\TeamRole;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\RefundRequest;
use App\Models\Store;
use App\Models\Team;
use App\Notifications\Stores\StoreEventNotification;

class StoreNotificationService
{
    public function notifyLowStock(Inventory $inventory, int $previousAvailable): void
    {
        $inventory->loadMissing(['variant.product', 'store.team']);
        $threshold = (int) $inventory->low_stock_threshold;
        $available = max(0, (int) $inventory->quantity - (int) $inventory->reserved_quantity);

        if ($threshold <= 0 || $previousAvailable <= $threshold || $available > $threshold) {
            return;
        }

        $store = $inventory->store;
        $team = $store?->team;
        $variant = $inventory->variant;
        $product = $variant?->product;

        if ($store === null || $team === null || $variant === null || $product === null) {
            return;
        }

        $this->notifyStoreOwner($store, [
            'event' => 'inventory_low_stock',
            'title' => 'Low stock alert',
            'message' => $product->name.' ('.$variant->name.') has '.$available.' available units remaining.',
            'url' => '/settings/teams/'.$team->slug.'/stores/'.$inventory->store_id.'/catalog/products/'.$product->id.'/edit',
            'store_id' => $inventory->store_id,
            'subject_id' => $inventory->id,
            'inventory_id' => $inventory->id,
            'available_quantity' => $available,
            'low_stock_threshold' => $threshold,
        ]);
    }

    public function notifyOrderPlaced(Order $order): void
    {
        $this->notifyOrderEvent($order, 'order_placed', 'New order received', 'Order '.$order->order_number.' has been placed and is awaiting payment.');
    }

    public function notifyOrderReady(Order $order): void
    {
        $this->notifyOrderEvent($order, 'order_ready', 'New paid order', 'Order '.$order->order_number.' has been paid and is ready for processing.');
    }

    public function notifyPaymentFailed(Order $order, string $paymentStatus): void
    {
        if (! in_array($paymentStatus, ['failed', 'expired'], true)) {
            return;
        }

        $this->notifyOrderEvent(
            $order,
            'payment_'.$paymentStatus,
            $paymentStatus === 'expired' ? 'Payment expired' : 'Payment failed',
            'Payment for order '.$order->order_number.' '.$paymentStatus.'. The pending order was cancelled.',
        );
    }

    public function notifyRefundRequested(RefundRequest $refundRequest): void
    {
        $refundRequest->loadMissing('order.store.team');
        $order = $refundRequest->order;
        $store = $order?->store;
        $team = $store?->team;

        if ($store === null || $team === null) {
            return;
        }

        $this->notifyTeamManagers($team, [
            'event' => 'refund_requested',
            'title' => 'New refund request',
            'message' => 'A customer requested a refund for order '.$order->order_number.'.',
            'url' => $this->orderUrl($team, $order),
            'store_id' => $store->id,
            'subject_id' => $refundRequest->id,
            'order_id' => $order->id,
            'refund_request_id' => $refundRequest->id,
        ], true);
    }

    public function notifyRefundStatusChanged(RefundRequest $refundRequest, string $status): void
    {
        $messages = [
            'under_review' => ['Refund under review', 'The refund request for order %s is now under review.'],
            'processing' => ['Refund processing', 'The refund request for order %s is being processed.'],
            'refunded' => ['Refund completed', 'The refund for order %s has been completed.'],
            'rejected' => ['Refund rejected', 'The refund request for order %s was rejected.'],
        ];

        if (! isset($messages[$status])) {
            return;
        }

        $refundRequest->loadMissing('order.store.team');
        $order = $refundRequest->order;
        $store = $order?->store;
        $team = $store?->team;

        if ($store === null || $team === null) {
            return;
        }

        [$title, $message] = $messages[$status];
        $this->notifyTeamManagers($team, [
            'event' => 'refund_'.$status,
            'title' => $title,
            'message' => sprintf($message, $order->order_number),
            'url' => $this->orderUrl($team, $order),
            'store_id' => $store->id,
            'subject_id' => $refundRequest->id,
            'order_id' => $order->id,
            'refund_request_id' => $refundRequest->id,
            'refund_status' => $status,
        ], true);
    }

    private function notifyOrderEvent(Order $order, string $event, string $title, string $message): void
    {
        $order->loadMissing('store.team');
        $store = $order->store;
        $team = $store?->team;

        if ($store === null || $team === null) {
            return;
        }

        $this->notifyTeamManagers($team, [
            'event' => $event,
            'title' => $title,
            'message' => $message,
            'url' => $this->orderUrl($team, $order),
            'store_id' => $store->id,
            'subject_id' => $order->id,
            'order_id' => $order->id,
        ], true);
    }

    private function orderUrl(Team $team, Order $order): string
    {
        return '/settings/teams/'.$team->slug.'/stores/'.$order->store_id.'/orders/'.$order->id;
    }

    /** @param array<string, mixed> $data */
    private function notifyStoreOwner(Store $store, array $data): void
    {
        $team = $store->team;

        if ($team !== null) {
            $this->notifyTeamManagers($team, $data);
        }
    }

    /** @param array<string, mixed> $data */
    private function notifyTeamManagers(Team $team, array $data, bool $preventDuplicate = false): void
    {
        $recipients = $team->members()
            ->wherePivotIn('role', [TeamRole::Owner->value, TeamRole::Admin->value])
            ->get();

        foreach ($recipients as $recipient) {
            if ($preventDuplicate && $recipient->notifications()
                ->where('data->event', $data['event'] ?? null)
                ->where('data->subject_id', $data['subject_id'] ?? null)
                ->exists()) {
                continue;
            }

            $recipient->notify(new StoreEventNotification($data));
        }
    }
}
