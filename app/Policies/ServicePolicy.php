<?php

namespace App\Policies;

use App\Enums\ServiceStatus;
use App\Models\Service;
use App\Models\User;

class ServicePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isMekanik() || $user->isSuperAdmin() || $user->isOwner() || $user->isCustomer();
    }

    public function view(User $user, Service $service): bool
    {
        if ($user->isSuperAdmin() || $user->isOwner()) {
            return true;
        }

        if ($user->isMekanik()) {
            return $service->assigned_mechanic_id === $user->id
                || is_null($service->assigned_mechanic_id);
        }

        return $service->customer_id === $user->id;
    }

    public function create(User $user): bool
    {
        return (bool) $user->is_active;
    }

    public function updateStatus(User $user, Service $service): bool
    {
        if (in_array($service->status, [ServiceStatus::Completed, ServiceStatus::Cancelled], true)) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        return $user->isMekanik() && ($service->assigned_mechanic_id === $user->id || is_null($service->assigned_mechanic_id));
    }

    public function addItem(User $user, Service $service): bool
    {
        if (in_array($service->status, [ServiceStatus::Completed, ServiceStatus::Cancelled], true)) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        return $user->isMekanik() && ($service->assigned_mechanic_id === $user->id || is_null($service->assigned_mechanic_id));
    }

    public function removeItem(User $user, Service $service): bool
    {
        if (in_array($service->status, [ServiceStatus::Completed, ServiceStatus::Cancelled], true)) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        return $user->isMekanik() && ($service->assigned_mechanic_id === $user->id || is_null($service->assigned_mechanic_id));
    }

    public function assignMechanic(User $user, Service $service): bool
    {
        if (in_array($service->status, [ServiceStatus::Completed, ServiceStatus::Cancelled], true)) {
            return false;
        }

        return $user->isSuperAdmin();
    }

    public function cancel(User $user, Service $service): bool
    {
        if (! $service->status->canTransitionTo(ServiceStatus::Cancelled)) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        return $service->customer_id === $user->id && $service->status === ServiceStatus::Pending;
    }
}
