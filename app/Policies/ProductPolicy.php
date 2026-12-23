<?php

namespace App\Policies;

use App\Models\Product;
use App\Models\User;

/** Owner and Manager change products. Sales agent and Viewer can only look. */
class ProductPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->businessRole() !== '';
    }

    public function create(User $user): bool
    {
        return $user->canManageProducts();
    }

    public function update(User $user, Product $product): bool
    {
        return $product->business_id === $user->business()->id && $user->canManageProducts();
    }

    public function delete(User $user, Product $product): bool
    {
        return $this->update($user, $product);
    }
}
