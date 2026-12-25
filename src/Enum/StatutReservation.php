<?php

namespace App\Enum;

enum StatutReservation: string
{
    case EnAttente = 'En attente';
    case Acceptee = 'Acceptée';
    case Refusee = 'Refusée';
    case Annulee = 'Annulée';

    /**
     * Statuses that block a time slot (spec section 4.4).
     * Refused and cancelled reservations do NOT block a slot.
     *
     * @return list<self>
     */
    public static function bloquants(): array
    {
        return [self::EnAttente, self::Acceptee];
    }

    public function estBloquant(): bool
    {
        return in_array($this, self::bloquants(), true);
    }

    /**
     * Bootstrap color name for this status.
     */
    public function couleur(): string
    {
        return match ($this) {
            self::EnAttente => 'warning',
            self::Acceptee => 'success',
            self::Refusee => 'danger',
            self::Annulee => 'secondary',
        };
    }

    /**
     * Key used by the CSS classes of the status pills (statut-attente, ...).
     */
    public function cle(): string
    {
        return match ($this) {
            self::EnAttente => 'attente',
            self::Acceptee => 'acceptee',
            self::Refusee => 'refusee',
            self::Annulee => 'annulee',
        };
    }
}