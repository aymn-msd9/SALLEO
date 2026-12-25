<?php

namespace App\Exception;

/**
 * Thrown when a reservation request breaks a business rule.
 * The message is written in French because it is shown to the user.
 */
final class ReservationException extends \DomainException
{
}