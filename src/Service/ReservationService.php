<?php

namespace App\Service;

use App\Entity\Reservation;
use App\Entity\User;
use App\Enum\StatutReservation;
use App\Exception\ReservationException;
use App\Repository\ReservationRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final class ReservationService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ReservationRepository $reservationRepository,
    ) {
    }

       /**
     * Creates a reservation request with the status "En attente".
     *
     * @throws ReservationException when a business rule is broken
     */
    public function demander(Reservation $reservation, User $user): void
    {
        $reservation->setUser($user);
        $reservation->setStatut(StatutReservation::EnAttente);

        $this->verifierRegles($reservation);

        // Everything below happens in ONE transaction.
        // The closure RETURNS an error message instead of throwing: an exception
        // thrown inside wrapInTransaction() makes Doctrine close the EntityManager,
        // and the page could no longer be displayed again with its error message.
        $erreur = $this->entityManager->wrapInTransaction(function () use ($reservation): ?string {
            $room = $reservation->getRoom();

            // Pessimistic lock: SELECT ... FOR UPDATE on the room row.
            // A concurrent request for the same room waits here until we commit.
            // refresh() also reloads the room, so "active" is read under the lock.
            $this->entityManager->refresh($room, LockMode::PESSIMISTIC_WRITE);

            if (!$room->isActive()) {
                return 'Cette salle n’est pas disponible à la réservation.';
            }

            $conflit = $this->reservationRepository->findConflit(
                $room,
                $reservation->getDate(),
                $reservation->getHeureDebut(),
                $reservation->getHeureFin(),
            );

            if (null !== $conflit) {
                return sprintf(
                    'Ce créneau n’est pas disponible : la salle est déjà réservée de %s à %s.',
                    $conflit->getHeureDebut()->format('H:i'),
                    $conflit->getHeureFin()->format('H:i'),
                );
            }

            $this->entityManager->persist($reservation);
            $this->entityManager->flush();

            return null;
        });

        if (null !== $erreur) {
            throw new ReservationException($erreur);
        }
    }

    /**
     * Cancels a reservation (spec 8.3), following the accepted rules:
     * only the owner, only "En attente" or "Acceptée", only before the start.
     *
     * @throws ReservationException when the cancellation is not allowed
     */
    public function annuler(Reservation $reservation, User $user): void
    {
        if ($reservation->getUser() !== $user) {
            throw new ReservationException('Cette réservation ne vous appartient pas.');
        }

        if (!$reservation->getStatut()->estBloquant()) {
            throw new ReservationException('Cette réservation ne peut plus être annulée.');
        }

        if ($this->debutDe($reservation) <= new \DateTimeImmutable()) {
            throw new ReservationException('Une réservation déjà commencée ou passée ne peut pas être annulée.');
        }

        $reservation->setStatut(StatutReservation::Annulee);
        $this->entityManager->flush();
    }

    /**
     * Rules that need no database access.
     */
    private function verifierRegles(Reservation $reservation): void
    {
        if (null === $reservation->getRoom()) {
            throw new ReservationException('Veuillez choisir une salle.');
        }

        if (null === $reservation->getDate() || null === $reservation->getHeureDebut() || null === $reservation->getHeureFin()) {
            throw new ReservationException('La date et les horaires sont obligatoires.');
        }

        // Compare "H:i" strings so that only the time of day counts.
        if ($reservation->getHeureFin()->format('H:i') <= $reservation->getHeureDebut()->format('H:i')) {
            throw new ReservationException('L’heure de fin doit être postérieure à l’heure de début.');
        }

        $maintenant = new \DateTimeImmutable();

        if ($reservation->getDate()->format('Y-m-d') < $maintenant->format('Y-m-d')) {
            throw new ReservationException('La date ne peut pas être dans le passé.');
        }

        if ($this->debutDe($reservation) <= $maintenant) {
            throw new ReservationException('L’heure de début est déjà passée.');
        }
    }

    /**
     * Builds the real start moment (date + start time) of a reservation.
     */
    private function debutDe(Reservation $reservation): \DateTimeImmutable
    {
        return $reservation->getDate()->setTime(
            (int) $reservation->getHeureDebut()->format('H'),
            (int) $reservation->getHeureDebut()->format('i'),
        );
    }
}