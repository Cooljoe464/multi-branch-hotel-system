<?php

namespace App\Policies;

use App\Models\User;
use App\Services\UserAdministrationService;

/**
 * Staff administration: who may edit or delete which accounts. The route
 * permission middleware (users.update / users.delete) still applies first.
 */
class UserPolicy
{
    public function __construct(private UserAdministrationService $administration) {}

    public function update(User $actor, User $target): bool
    {
        return $this->administration->canManage($actor, $target);
    }

    public function delete(User $actor, User $target): bool
    {
        return $this->administration->canManage($actor, $target);
    }
}
