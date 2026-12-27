<?php

namespace App\Repository;

use App\Entity\Reservation;
use App\Entity\Room;
use App\Entity\User;
use App\Enum\StatutReservation;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Query;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Reservation>
 */
class ReservationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Reservation::class);
    }

    /** Inside a transaction, always lock the room before the reservation. */
    public function verrouiller(Reservation $reservation): void
    {
        $em = $this->getEntityManager();
        $em->refresh($reservation->getRoom(), LockMode::PESSIMISTIC_WRITE);
        $em->refresh($reservation, LockMode::PESSIMISTIC_WRITE);
    }

    /** @return array<string, int> */
    public function totauxParStatut(): array
    {
        $totaux = array_fill_keys(array_column(StatutReservation::cases(), 'value'), 0);
        $rows = $this->createQueryBuilder('r')
            ->select('r.statut, COUNT(r.id) AS total')
            ->groupBy('r.statut')
            ->getQuery()->getResult();

        foreach ($rows as $row) {
            $totaux[$row['statut']->value] = (int) $row['total'];
        }

        return $totaux;
    }

    /**
     * Conflict detection (spec 4.4 and 7.3).
     *
     * Looks for a BLOCKING reservation (En attente or Acceptée) of the same
     * room, on the same date, that overlaps the requested slot:
     *
     *     existing_start < requested_end  AND  existing_end > requested_start
     *
     * Strict comparisons on purpose: 09:00-10:00 and 10:00-11:00 do NOT overlap.
     */
    public function findConflit(
        Room $room,
        \DateTimeImmutable $date,
        \DateTimeImmutable $heureDebut,
        \DateTimeImmutable $heureFin,
        ?Reservation $exclure = null,
    ): ?Reservation {
        $statutsBloquants = array_map(
            static fn (StatutReservation $statut): string => $statut->value,
            StatutReservation::bloquants(),
        );

        $query = $this->createQueryBuilder('r');
        if (null !== $exclure) {
            $query->andWhere('r.id <> :id')->setParameter('id', $exclure->getId());
        }

        return $query
            ->andWhere('r.room = :room')
            ->andWhere('r.date = :date')
            ->andWhere('r.statut IN (:statuts)')
            ->andWhere('r.heureDebut < :fin')
            ->andWhere('r.heureFin > :debut')
            ->setParameter('room', $room)
            // The explicit types matter: they tell Doctrine to compare only the
            // DATE part, or only the TIME part, of the PHP objects.
            ->setParameter('date', $date, Types::DATE_IMMUTABLE)
            ->setParameter('statuts', $statutsBloquants)
            ->setParameter('fin', $heureFin, Types::TIME_IMMUTABLE)
            ->setParameter('debut', $heureDebut, Types::TIME_IMMUTABLE)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function queryToutes(): Query
    {
        return $this->createQueryBuilder('r')
            ->addSelect('room', 'u')
            ->innerJoin('r.room', 'room')
            ->innerJoin('r.user', 'u')
            ->orderBy('r.createdAt', 'DESC')
            ->addOrderBy('r.id', 'DESC')
            ->getQuery();
    }

    /**
     * Personal history of one user, most recent first (EF-04).
     * Returns an unexecuted Query, ready for the paginator.
     */
    public function queryDeLUtilisateur(User $user): Query
    {
        return $this->createQueryBuilder('r')
            ->addSelect('room')
            ->innerJoin('r.room', 'room')
            ->andWhere('r.user = :user')
            ->setParameter('user', $user)
            ->orderBy('r.date', 'DESC')
            ->addOrderBy('r.heureDebut', 'DESC')
            ->addOrderBy('r.id', 'DESC')
            ->getQuery();
    }
}
