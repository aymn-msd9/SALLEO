<?php

namespace App\Repository;

use App\Entity\Room;
use App\Enum\StatutReservation;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Query;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Room>
 */
class RoomRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Room::class);
    }

    /** @return list<array{nom: string, heures: float}> */
    public function heuresAccepteesParSalle(\DateTimeImmutable $mois): array
    {
        // MariaDB's TIME_TO_SEC lets us sum durations before converting to hours.
        // Keep filters in the join so rooms with no matches still appear.
        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            'SELECT s.nom, COALESCE(SUM(TIME_TO_SEC(r.heure_fin) - TIME_TO_SEC(r.heure_debut)), 0) AS secondes
             FROM rooms s
             LEFT JOIN reservations r ON r.room_id = s.id
                AND r.statut = :statut AND r.date >= :debut AND r.date < :fin
             GROUP BY s.id, s.nom
             ORDER BY secondes DESC, s.nom, s.id',
            [
                'statut' => StatutReservation::Acceptee->value,
                'debut' => $mois->format('Y-m-01'),
                'fin' => $mois->modify('first day of next month')->format('Y-m-d'),
            ],
        );

        return array_map(static fn (array $row): array => [
            'nom' => $row['nom'],
            'heures' => (float) $row['secondes'] / 3600,
        ], $rows);
    }

    /**
     * Query for the public list: only active rooms, sorted by name.
     * It returns a Query and does NOT run it: the paginator needs to add
     * LIMIT/OFFSET before the query is executed.
     */
    public function queryActives(): Query
    {
        return $this->createQueryBuilder('r')
            ->andWhere('r.active = :active')
            ->setParameter('active', true)
            ->orderBy('r.nom', 'ASC')
            ->getQuery();
    }

    /**
     * Query for the admin list: every room, active or not.
     * Inactive rooms come last, then alphabetical order.
     */
    public function queryToutes(): Query
    {
        return $this->createQueryBuilder('r')
            ->orderBy('r.active', 'DESC')
            ->addOrderBy('r.nom', 'ASC')
            ->getQuery();
    }
}
