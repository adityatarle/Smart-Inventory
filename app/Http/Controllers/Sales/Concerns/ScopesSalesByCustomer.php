<?php

namespace App\Http\Controllers\Sales\Concerns;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

trait ScopesSalesByCustomer
{
    protected function linkedCustomer(): ?Customer
    {
        $user = Auth::user();

        if (! $user || ! $user->isCustomer()) {
            return null;
        }

        return Customer::query()->where('user_id', $user->id)->first();
    }

    protected function scopeForCustomerRole(Builder $query, string $customerColumn = 'customer_id'): Builder
    {
        $customer = $this->linkedCustomer();

        if (Auth::user()?->isCustomer()) {
            return $query->where($customerColumn, $customer?->id ?? 0);
        }

        return $query;
    }

    /**
     * Scope documents that store customer via a related sales order (e.g. pick lists).
     */
    protected function scopeForCustomerViaSalesOrder(Builder $query, string $relation = 'salesOrder'): Builder
    {
        $customer = $this->linkedCustomer();

        if (Auth::user()?->isCustomer()) {
            return $query->whereHas($relation, fn (Builder $q) => $q->where('customer_id', $customer?->id ?? 0));
        }

        return $query;
    }

    /**
     * Customer-role users may only access documents belonging to their linked customer.
     * Staff / admin / manager access is unchanged.
     */
    protected function authorizeRecord(?int $customerId): void
    {
        $linked = $this->linkedCustomer();

        if (Auth::user()?->isCustomer() && $linked?->id !== $customerId) {
            abort(403);
        }
    }
}
