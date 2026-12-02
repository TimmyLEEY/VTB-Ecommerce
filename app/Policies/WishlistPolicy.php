<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Wishlist;

class WishlistPolicy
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
        Wishlist $wishlist
    ): bool {

        return $this->eligible($user)

            && (string) $user->id ===
                (string) $wishlist->user_id;
    }

    public function create(User $user): bool
    {
        return $this->eligible($user);
    }

    public function delete(
        User $user,
        Wishlist $wishlist
    ): bool {

        return $this->eligible($user)

            && (string) $user->id ===
                (string) $wishlist->user_id;
    }

    public function deleteAny(User $user): bool
    {
        return $this->eligible($user);
    }
}