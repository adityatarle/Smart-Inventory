<?php

namespace App\Services;

use App\Models\DeliveryTracking;
use App\Models\DeliveryTrackingEvent;
use App\Models\Dispatch;
use App\Models\SalesOrder;
use App\Support\DocumentNumber;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Delivery tracking only — no stock movements.
 * Dispatch posts inventory; delivery records logistics / POD status history.
 */
class DeliveryService
{
    /** @var array<string, list<string>> */
    private const TRANSITIONS = [
        DeliveryTracking::STATUS_PENDING => [
            DeliveryTracking::STATUS_IN_TRANSIT,
            DeliveryTracking::STATUS_OUT_FOR_DELIVERY,
            DeliveryTracking::STATUS_DELIVERED,
            DeliveryTracking::STATUS_DELIVERY_FAILED,
            DeliveryTracking::STATUS_RETURNED,
        ],
        DeliveryTracking::STATUS_IN_TRANSIT => [
            DeliveryTracking::STATUS_OUT_FOR_DELIVERY,
            DeliveryTracking::STATUS_DELIVERED,
            DeliveryTracking::STATUS_DELIVERY_FAILED,
            DeliveryTracking::STATUS_RETURNED,
        ],
        DeliveryTracking::STATUS_OUT_FOR_DELIVERY => [
            DeliveryTracking::STATUS_DELIVERED,
            DeliveryTracking::STATUS_DELIVERY_FAILED,
            DeliveryTracking::STATUS_RETURNED,
        ],
        DeliveryTracking::STATUS_DELIVERY_FAILED => [
            DeliveryTracking::STATUS_IN_TRANSIT,
            DeliveryTracking::STATUS_OUT_FOR_DELIVERY,
            DeliveryTracking::STATUS_RETURNED,
        ],
        DeliveryTracking::STATUS_DELIVERED => [],
        DeliveryTracking::STATUS_RETURNED => [],
    ];

    public function __construct(private readonly ActivityLogger $logger)
    {
    }

    /**
     * Start delivery tracking for a posted dispatch (one tracking per dispatch).
     */
    public function createFromDispatch(Dispatch $dispatch, array $header = []): DeliveryTracking
    {
        return DB::transaction(function () use ($dispatch, $header) {
            $dispatch = Dispatch::query()->whereKey($dispatch->id)->lockForUpdate()->firstOrFail();

            if (! $dispatch->isPosted()) {
                throw ValidationException::withMessages([
                    'dispatch' => 'Only posted dispatches can start delivery tracking.',
                ]);
            }

            if (DeliveryTracking::query()->where('dispatch_id', $dispatch->id)->exists()) {
                throw ValidationException::withMessages([
                    'dispatch' => 'Delivery tracking already exists for this dispatch.',
                ]);
            }

            $order = SalesOrder::query()->whereKey($dispatch->sales_order_id)->lockForUpdate()->firstOrFail();

            $tracking = DeliveryTracking::createTrusted([
                'delivery_number' => DocumentNumber::make('DEL'),
                'dispatch_id' => $dispatch->id,
                'sales_order_id' => $order->id,
                'customer_id' => $dispatch->customer_id ?? $order->customer_id,
                'warehouse_id' => $dispatch->warehouse_id ?? $order->warehouse_id,
                'created_by' => Auth::id(),
                'status' => DeliveryTracking::STATUS_PENDING,
                'expected_delivery_date' => $header['expected_delivery_date'] ?? $order->expected_delivery_date,
                'tracking_number' => $header['tracking_number'] ?? $dispatch->tracking_number,
                'courier_details' => $header['courier_details'] ?? $dispatch->courier_details,
                'shipping_address' => $header['shipping_address'] ?? $order->shipping_address,
                'remarks' => $header['remarks'] ?? null,
            ]);

            $this->recordEvent($tracking, null, DeliveryTracking::STATUS_PENDING, [
                'notes' => $header['notes'] ?? 'Delivery tracking created from dispatch '.$dispatch->dispatch_number,
                'location' => $header['location'] ?? null,
            ]);

            $this->logger->log(
                'delivery.created',
                "Created delivery {$tracking->delivery_number}",
                'sales_orders',
                $tracking,
                ['dispatch_id' => $dispatch->id, 'sales_order_id' => $order->id]
            );

            return $tracking->load(['dispatch', 'salesOrder', 'customer', 'warehouse', 'events']);
        });
    }

    /**
     * Advance delivery status and append history. Does not touch inventory.
     */
    public function updateStatus(DeliveryTracking $tracking, string $toStatus, array $payload = []): DeliveryTracking
    {
        return DB::transaction(function () use ($tracking, $toStatus, $payload) {
            $tracking = DeliveryTracking::query()->whereKey($tracking->id)->lockForUpdate()->firstOrFail();

            if (! in_array($toStatus, DeliveryTracking::STATUSES, true)) {
                throw ValidationException::withMessages(['status' => 'Invalid delivery status.']);
            }

            if ($tracking->status === $toStatus) {
                throw ValidationException::withMessages(['status' => 'Delivery is already in this status.']);
            }

            $allowed = self::TRANSITIONS[$tracking->status] ?? [];
            if (! in_array($toStatus, $allowed, true)) {
                throw ValidationException::withMessages([
                    'status' => "Cannot move delivery from {$tracking->status} to {$toStatus}.",
                ]);
            }

            if ($toStatus === DeliveryTracking::STATUS_DELIVERED && empty($payload['recipient_name']) && empty($tracking->recipient_name)) {
                throw ValidationException::withMessages([
                    'recipient_name' => 'Recipient name is required to mark as delivered.',
                ]);
            }

            if ($toStatus === DeliveryTracking::STATUS_DELIVERY_FAILED && empty($payload['failure_reason'])) {
                throw ValidationException::withMessages([
                    'failure_reason' => 'Failure reason is required when marking delivery failed.',
                ]);
            }

            $fromStatus = $tracking->status;
            $updates = ['status' => $toStatus];

            if (in_array($toStatus, [DeliveryTracking::STATUS_IN_TRANSIT, DeliveryTracking::STATUS_OUT_FOR_DELIVERY], true)
                && ! $tracking->shipped_at) {
                $updates['shipped_at'] = now();
            }

            if ($toStatus === DeliveryTracking::STATUS_DELIVERED) {
                $updates['delivered_at'] = $payload['occurred_at'] ?? now();
                $updates['recipient_name'] = $payload['recipient_name'] ?? $tracking->recipient_name;
                $updates['pod_reference'] = $payload['pod_reference'] ?? $tracking->pod_reference;
                $updates['failed_at'] = null;
                $updates['failure_reason'] = null;
            }

            if ($toStatus === DeliveryTracking::STATUS_DELIVERY_FAILED) {
                $updates['failed_at'] = $payload['occurred_at'] ?? now();
                $updates['failure_reason'] = $payload['failure_reason'];
            }

            if ($toStatus === DeliveryTracking::STATUS_RETURNED) {
                $updates['returned_at'] = $payload['occurred_at'] ?? now();
            }

            if (array_key_exists('tracking_number', $payload) && $payload['tracking_number'] !== null) {
                $updates['tracking_number'] = $payload['tracking_number'];
            }
            if (array_key_exists('courier_details', $payload) && $payload['courier_details'] !== null) {
                $updates['courier_details'] = $payload['courier_details'];
            }
            if (array_key_exists('remarks', $payload) && $payload['remarks'] !== null) {
                $updates['remarks'] = $payload['remarks'];
            }

            $tracking->updateTrusted($updates);


            $this->recordEvent($tracking, $fromStatus, $toStatus, $payload);

            if ($toStatus === DeliveryTracking::STATUS_DELIVERED) {
                $this->refreshOrderDeliveryStatus(
                    SalesOrder::query()->whereKey($tracking->sales_order_id)->lockForUpdate()->firstOrFail()
                );
            }

            $this->logger->log(
                'delivery.status_updated',
                "Delivery {$tracking->delivery_number}: {$fromStatus} → {$toStatus}",
                'sales_orders',
                $tracking,
                ['from' => $fromStatus, 'to' => $toStatus]
            );

            return $tracking->fresh(['dispatch', 'salesOrder', 'customer', 'warehouse', 'events.recordedBy']);
        });
    }

    public function allowedTransitions(DeliveryTracking $tracking): array
    {
        return self::TRANSITIONS[$tracking->status] ?? [];
    }

    private function recordEvent(DeliveryTracking $tracking, ?string $fromStatus, string $toStatus, array $payload): DeliveryTrackingEvent
    {
        return DeliveryTrackingEvent::create([
            'delivery_tracking_id' => $tracking->id,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'notes' => $payload['notes'] ?? null,
            'location' => $payload['location'] ?? null,
            'recorded_by' => Auth::id(),
            'occurred_at' => $payload['occurred_at'] ?? now(),
            'meta' => array_filter([
                'recipient_name' => $payload['recipient_name'] ?? null,
                'pod_reference' => $payload['pod_reference'] ?? null,
                'failure_reason' => $payload['failure_reason'] ?? null,
            ], fn ($v) => $v !== null && $v !== ''),
        ]);
    }

    /**
     * Mark SO delivered only when fully dispatched and every posted dispatch is delivered.
     */
    private function refreshOrderDeliveryStatus(SalesOrder $order): void
    {
        $order->load(['items', 'dispatches.deliveryTracking']);

        $totalOrdered = (int) $order->items->sum('quantity');
        $totalDispatched = (int) $order->items->sum('dispatched_quantity');

        if ($totalOrdered <= 0 || $totalDispatched < $totalOrdered) {
            return;
        }

        if ($order->status !== SalesOrder::STATUS_DISPATCHED) {
            return;
        }

        $posted = $order->dispatches->where('status', Dispatch::STATUS_POSTED);
        if ($posted->isEmpty()) {
            return;
        }

        $allDelivered = $posted->every(function (Dispatch $dispatch) {
            return $dispatch->deliveryTracking
                && $dispatch->deliveryTracking->status === DeliveryTracking::STATUS_DELIVERED;
        });

        if ($allDelivered) {
            $order->updateTrusted(['status' => SalesOrder::STATUS_DELIVERED]);

        }
    }
}
