<?php

namespace App\Service;

use App\Entity\Payment;
use App\Entity\Reservation;
use App\Entity\User;
use App\Enum\ModePaiement;
use App\Enum\StatutPaiement;
use App\Enum\StatutReservation;
use App\Repository\PaymentRepository;
use App\Repository\ReservationRepository;
use Doctrine\ORM\EntityManagerInterface;

final class PaymentService
{
    private const CENTIMES_PAR_HEURE = 10000;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly PaymentRepository $payments,
        private readonly ReservationRepository $reservations,
    ) {
    }

    public function montant(Reservation $reservation): string
    {
        $minutes = static fn (\DateTimeImmutable $time): int => 60 * (int) $time->format('H') + (int) $time->format('i');
        $duree = $minutes($reservation->getHeureFin()) - $minutes($reservation->getHeureDebut());
        if ($duree <= 0) {
            throw new \DomainException('La durée de réservation doit être positive.');
        }

        // Round once to the nearest centime, using integer arithmetic.
        $centimes = intdiv($duree * self::CENTIMES_PAR_HEURE + 30, 60);

        return sprintf('%d.%02d', intdiv($centimes, 100), $centimes % 100);
    }

    public function indisponibilite(Reservation $reservation): ?string
    {
        return match (true) {
            StatutReservation::Acceptee !== $reservation->getStatut() => 'Seule une réservation acceptée peut être payée.',
            $this->payments->estPayee($reservation) => 'Cette réservation est déjà payée (simulation).',
            !$reservation->getRoom()->isActive() => 'Cette salle est désactivée.',
            $reservation->getDebut() <= new \DateTimeImmutable() => 'Cette réservation a déjà commencé.',
            default => null,
        };
    }

    public function simuler(
        Reservation $reservation,
        User $user,
        string $reference,
        ModePaiement $mode,
        StatutPaiement $resultat,
    ): Payment {
        return $this->em->getConnection()->transactional(function () use ($reservation, $user, $reference, $mode, $resultat): Payment {
            $this->reservations->verrouiller($reservation);
            if ($reservation->getUser() !== $user) {
                throw new \DomainException('Cette réservation ne vous appartient pas.');
            }

            // Replaying the same form returns its original outcome, even after a retry.
            $existing = $this->payments->findOneBy(['referenceSimulation' => $reference]);
            if (null !== $existing) {
                if ($existing->getReservation() !== $reservation) {
                    throw new \DomainException('Référence de simulation invalide.');
                }

                return $existing;
            }

            if (null !== $motif = $this->indisponibilite($reservation)) {
                throw new \DomainException($motif);
            }

            $payment = new Payment($reservation, $this->montant($reservation), $mode, $resultat, $reference);
            $this->em->persist($payment);
            $this->em->flush();

            return $payment;
        });
    }
}
