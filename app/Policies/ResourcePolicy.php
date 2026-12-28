<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class ResourcePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Model $model): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $this->canModify($user);
    }

    public function update(User $user, Model $model): bool
    {
        return $this->canModify($user);
    }

    public function delete(User $user, Model $model): bool
    {
        return $this->canModify($user);
    }

    public function deleteAny(User $user): bool
    {
        return $this->canModify($user);
    }

    public function restore(User $user, Model $model): bool
    {
        return $this->canModify($user);
    }

    public function restoreAny(User $user): bool
    {
        return $this->canModify($user);
    }

    public function forceDelete(User $user, Model $model): bool
    {
        return $this->canModify($user);
    }

    public function forceDeleteAny(User $user): bool
    {
        return $this->canModify($user);
    }

    public function reorder(User $user): bool
    {
        return $this->canModify($user);
    }

    public function replicate(User $user, Model $model): bool
    {
        return $this->canModify($user);
    }

    public function attach(User $user, Model $model): bool
    {
        return $this->canModify($user);
    }

    public function detach(User $user, Model $model): bool
    {
        return $this->canModify($user);
    }

    public function detachAny(User $user): bool
    {
        return $this->canModify($user);
    }

    protected function canModify(User $user): bool
    {
        return ! $user->isDemo();
    }
}
