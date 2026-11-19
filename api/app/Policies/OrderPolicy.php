<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;

/** Online orders: the counter team runs them, the delivery person sees them and marks delivery. */
class OrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['Admin', 'Manager', 'Pharmacist', 'Delivery']);
    }

    public function view(User $user): bool
    {
        return $this->viewAny($user);
    }

    /** A Manager sees only order no, total and status of a prescription order; patient, items, notes and address are for Admin / Pharmacist. */
    public function viewDetails(User $user, Order $order): bool
    {
        return ! $order->requires_prescription || ! $user->hasRole('Manager') || $user->hasAnyRole(['Admin', 'Pharmacist']);
    }

    /** The printed invoice has the customer, address and items: the pharmacy team, and a Manager only for orders they may see in full. Not the delivery role. */
    public function invoice(User $user, Order $order): bool
    {
        return $user->hasAnyRole(['Admin', 'Manager', 'Pharmacist']) && $this->viewDetails($user, $order);
    }

    /** Confirm, pack, ship, cancel. */
    public function manage(User $user): bool
    {
        return $user->hasAnyRole(['Admin', 'Manager', 'Pharmacist']);
    }

    /** Paying money back to a customer is a manager's decision. */
    public function refund(User $user): bool
    {
        return $user->hasAnyRole(['Admin', 'Manager']);
    }

    public function deliver(User $user): bool
    {
        return $user->hasAnyRole(['Admin', 'Manager', 'Pharmacist', 'Delivery']);
    }
}
