<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    /**
     * Kullanıcı/rol yönetimi sadece Süper Admin'e aittir.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasRole('super_admin');
    }

    public function view(User $user, User $model): bool
    {
        return $user->hasRole('super_admin');
    }

    public function create(User $user): bool
    {
        return $user->hasRole('super_admin');
    }

    public function update(User $user, User $model): bool
    {
        return $user->hasRole('super_admin');
    }

    /**
     * Kalıcı silme yok (Faz I6 — "Kullanıcı kalıcı silinmez; Askıya Al"): silme hesabın
     * kitap / dergi sayısı / makalelerini de cascade ile siliyordu. Yerine askıya alma.
     */
    public function delete(User $user, User $model): bool
    {
        return false;
    }

    public function restore(User $user, User $model): bool
    {
        return $user->hasRole('super_admin');
    }

    public function forceDelete(User $user, User $model): bool
    {
        return false;
    }

    /** Rolü Düzenle: Süper Admin'in rolü pop-up'tan değiştirilemez (kilitli). */
    public function changeRole(User $user, User $model): bool
    {
        return $user->hasRole('super_admin') && ! $model->hasRole('super_admin');
    }

    /** Askıya alma / askıyı kaldırma: kendini ve Süper Admin'i askıya alamaz. */
    public function suspend(User $user, User $model): bool
    {
        return $user->hasRole('super_admin') && $user->isNot($model) && ! $model->hasRole('super_admin');
    }
}
