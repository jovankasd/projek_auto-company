<?php

namespace App\Policies;

use App\Models\SparePart;
use App\Models\User;

class SparePartPolicy
{
    public function viewAny(?User $user): bool
    {
        return $user !== null && ($user->isSuperAdmin() || $user->isMekanik());
    }

    public function view(?User $user, SparePart $sparePart): bool
    {
        return $user !== null && ($user->isSuperAdmin() || $user->isMekanik());
    }

    public function create(User $user): bool
    {
        return $user->isSuperAdmin() || $user->isMekanik();
    }

    public function update(User $user, SparePart $sparePart): bool
    {
        return $user->isSuperAdmin() || $user->isMekanik();
    }

    public function delete(User $user, SparePart $sparePart): bool
    {
        return $user->isSuperAdmin() || $user->isMekanik();
    }

    public function restore(User $user, SparePart $sparePart): bool
    {
        return $user->isSuperAdmin() || $user->isMekanik();
    }

    public function forceDelete(User $user, SparePart $sparePart): bool
    {
        return $user->isSuperAdmin();
    }
}
