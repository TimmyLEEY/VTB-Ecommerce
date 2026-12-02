<?php

namespace App\Policies;

use App\Models\Address;
use App\Models\User;

class AddressPolicy
{
    private function eligible(User $user): bool
    {
        return $user->isActive()
            && $user->isCustomer()
            && $user->hasVerifiedEmail();
    }

    public function viewAny(User $user): bool
    {
        return $this->eligible($user);
    }

    public function view(
        User $user,
        Address $address
    ): bool {

        return $this->eligible($user)
            && (string) $address->user_id
                === (string) $user->getKey();
    }

    public function create(User $user): bool
    {
        return $this->eligible($user);
    }

    public function update(
        User $user,
        Address $address
    ): bool {

        return $this->view($user, $address);
    }

    public function delete(
        User $user,
        Address $address
    ): bool {

        return $this->view($user, $address);
    }

    public function setDefault(
        User $user,
        Address $address
    ): bool {

        return $this->view($user, $address);
    }
}