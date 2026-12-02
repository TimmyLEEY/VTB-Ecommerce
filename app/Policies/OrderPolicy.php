<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;

class OrderPolicy
{
    private function eligibleCustomer(
        User $user
    ): bool {

        return $user->isActive()

            && $user->isCustomer()

            && $user->hasVerifiedEmail();
    }

    private function eligibleAdmin(
        User $user
    ): bool {

        return $user->isActive()

            && $user->role === 'admin'

            && $user->hasVerifiedEmail();
    }

    public function viewAny(User $user): bool
    {
        return $this->eligibleCustomer($user)

            || $this->eligibleAdmin($user);
    }

    public function view(
        User $user,
        Order $order
    ): bool {

        if ($this->eligibleAdmin($user)) {

            return true;

        }

        return $this->eligibleCustomer($user)

            && $order->user_id !== null

            && (int) $order->user_id === (int) $user->id;
    }

    public function create(User $user): bool
    {
        return $this->eligibleCustomer($user);
    }

    public function updateFulfillment(
        User $user,
        Order $order
    ): bool {

        return $this->eligibleAdmin($user);
    }

    public function update(
        User $user,
        Order $order
    ): bool {

        return false;

    }

    public function delete(
        User $user,
        Order $order
    ): bool {

        return false;

    }

    public function restore(
        User $user,
        Order $order
    ): bool {

        return false;

    }

    public function forceDelete(
        User $user,
        Order $order
    ): bool {

        return false;

    }
}