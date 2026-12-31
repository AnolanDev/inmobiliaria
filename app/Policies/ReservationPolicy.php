<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Reservation;
use App\Models\User;

/**
 * Advisors register reservations; administrators too, and may register one
 * for an active advisor. Every advisor sees which units are reserved (the
 * list and the unit pages), but a reservation's detail and the client's
 * personal data (Ley 1581) only the owner advisor and administrators: the
 * history's notes are free text and may mention the client. The owner
 * releases their reservations; administrators release any, extend them,
 * convert them into sales and change their terms. Editors do not work with
 * reservations.
 */
class ReservationPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->sells($user);
    }

    public function view(User $user, Reservation $reservation): bool
    {
        return $this->ownsOrAdministers($user, $reservation);
    }

    public function create(User $user): bool
    {
        return $this->sells($user);
    }

    /**
     * Register a reservation with another advisor as its owner.
     */
    public function reserveForAnother(User $user): bool
    {
        return $user->role === Role::Admin;
    }

    /**
     * The client's name, document, phone, email and consent.
     */
    public function viewClientData(User $user, Reservation $reservation): bool
    {
        return $this->ownsOrAdministers($user, $reservation);
    }

    public function release(User $user, Reservation $reservation): bool
    {
        return $this->ownsOrAdministers($user, $reservation);
    }

    public function extend(User $user, Reservation $reservation): bool
    {
        return $user->role === Role::Admin;
    }

    public function convert(User $user, Reservation $reservation): bool
    {
        return $user->role === Role::Admin;
    }

    public function changeTerms(User $user, Reservation $reservation): bool
    {
        return $user->role === Role::Admin;
    }

    /**
     * Administrators, or the owner while they are still an advisor.
     */
    private function ownsOrAdministers(User $user, Reservation $reservation): bool
    {
        return $user->role === Role::Admin
            || ($user->role === Role::Advisor && $reservation->user_id === $user->id);
    }

    private function sells(User $user): bool
    {
        return in_array($user->role, [Role::Admin, Role::Advisor], true);
    }
}
