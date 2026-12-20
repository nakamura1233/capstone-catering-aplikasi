<?php

namespace App\Policies;

use App\Models\CateringOrder;
use App\Models\User;

class CateringOrderPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->catering_role, ['mandor', 'admin'], true) && $user->catering_active;
    }

    public function view(User $user, CateringOrder $order): bool
    {
        return ($user->catering_role === 'admin' && $user->catering_active) || $this->requestAddition($user, $order);
    }

    public function viewRecap(User $user): bool
    {
        return $user->catering_role === 'admin' && $user->catering_active;
    }

    public function viewOversight(User $user): bool
    {
        return $user->catering_role === 'direktur' && $user->catering_active;
    }

    public function viewKitchenRecap(User $user): bool
    {
        return $user->catering_role === 'dapur' && $user->catering_active;
    }

    public function dispatchOrder(User $user): bool
    {
        return $user->catering_role === 'admin' && $user->catering_active;
    }

    public function reviewDelivery(User $user): bool
    {
        return $user->catering_role === 'admin' && $user->catering_active;
    }

    public function completeDelivery(User $user): bool
    {
        return $user->catering_role === 'pengantar' && $user->catering_active;
    }

    public function recordRecapUse(User $user): bool
    {
        return $user->catering_role === 'admin' && $user->catering_active;
    }

    public function publishRecap(User $user): bool
    {
        return $user->catering_role === 'admin' && $user->catering_active;
    }

    public function finalizeSession(User $user): bool
    {
        return $user->catering_role === 'admin' && $user->catering_active;
    }

    public function requestAddition(User $user, CateringOrder $order): bool
    {
        return $this->create($user) && (int) $order->mandor_id === (int) $user->id;
    }

    public function editDestination(User $user, CateringOrder $order): bool
    {
        return in_array($order->meal_session, CateringOrder::MEAL_SESSIONS, true)
            && $this->requestAddition($user, $order);
    }

    public function decideAddition(User $user): bool
    {
        return $user->catering_role === 'admin' && $user->catering_active;
    }

    public function create(User $user): bool
    {
        return $user->catering_role === 'mandor' && $user->catering_active;
    }
}
