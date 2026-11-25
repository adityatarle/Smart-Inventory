<?php

namespace App\Services;

use App\Models\SalesOrder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SalesApprovalService
{
    public function __construct(private readonly ActivityLogger $logger)
    {
    }

    public function approve(SalesOrder $order): SalesOrder
    {
        $this->assertAuthorizedApprover();

        return DB::transaction(function () use ($order) {
            $order = SalesOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! $order->isPendingApproval()) {
                throw ValidationException::withMessages([
                    'order' => 'Only sales orders pending approval can be approved.',
                ]);
            }

            $order->updateTrusted([
                'status' => SalesOrder::STATUS_APPROVED,
                'approved_by' => Auth::id(),
                'approved_at' => now(),
                'confirmed_at' => $order->confirmed_at ?? now(),
                'rejection_reason' => null,
                'rejected_by' => null,
                'rejected_at' => null,
            ]);


            $this->logger->log(
                'sales_order.approved',
                "Approved sales order {$order->order_number}",
                'sales_orders',
                $order,
                [
                    'approved_by' => Auth::id(),
                    'approved_at' => now()->toIso8601String(),
                    'previous_status' => SalesOrder::STATUS_PENDING_APPROVAL,
                ]
            );

            return $order->fresh(['approver', 'submitter', 'customer', 'items.product']);
        });
    }

    public function reject(SalesOrder $order, string $reason): SalesOrder
    {
        $this->assertAuthorizedApprover();

        if (trim($reason) === '') {
            throw ValidationException::withMessages(['rejection_reason' => 'Rejection reason is required.']);
        }

        return DB::transaction(function () use ($order, $reason) {
            $order = SalesOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! $order->isPendingApproval()) {
                throw ValidationException::withMessages([
                    'order' => 'Only sales orders pending approval can be rejected.',
                ]);
            }

            $order->updateTrusted([
                'status' => SalesOrder::STATUS_REJECTED,
                'rejected_by' => Auth::id(),
                'rejected_at' => now(),
                'rejection_reason' => $reason,
                'approved_by' => null,
                'approved_at' => null,
            ]);


            $this->logger->log(
                'sales_order.rejected',
                "Rejected sales order {$order->order_number}",
                'sales_orders',
                $order,
                [
                    'rejected_by' => Auth::id(),
                    'rejected_at' => now()->toIso8601String(),
                    'rejection_reason' => $reason,
                    'previous_status' => SalesOrder::STATUS_PENDING_APPROVAL,
                ]
            );

            return $order->fresh(['rejector', 'submitter', 'customer']);
        });
    }

    /**
     * Service-level guard so approve/reject cannot bypass controller checks.
     * Rule source: User::canApproveSalesOrders().
     */
    private function assertAuthorizedApprover(): void
    {
        $user = Auth::user();

        if (! $user) {
            throw ValidationException::withMessages(['order' => 'Authentication required to approve sales orders.']);
        }

        if (! $user->canApproveSalesOrders()) {
            throw ValidationException::withMessages([
                'order' => 'You are not authorized to approve or reject sales orders.',
            ]);
        }
    }
}
