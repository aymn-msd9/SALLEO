<?php

namespace App\Repository;

use App\Entity\Room;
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