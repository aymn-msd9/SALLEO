<?php

namespace App\Repository;

use App\Entity\Payment;
use App\Entity\Reservation;
use App\Enum\StatutPaiement;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Payment> */
final class PaymentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Payment::class);
    }

    public function estPayee(Reservation $reservation): bool
    {
        return null !== $this->findOneBy([
            'reservation' => $reservation,
            'statut' => StatutPaiement::Reussi,
        ]);
    }

    /** @return array<int, StatutPaiement> Last attempt per reservation on the current page. */
    public function derniersStatuts(iterable $reservations): array
    {
        $ids = [];
        foreach ($reservations as $reservation) {
            $ids[] = $reservation->getId();
        }
        if (!$ids) {
            return [];
        }

        $latest = $this->createQueryBuilder('t')
            ->select('MAX(t.id)')
            ->where('IDENTITY(t.reservation) IN (:ids)')
            ->groupBy('t.reservation');
        $rows = $this->createQueryBuilder('p')
            ->select('IDENTITY(p.reservation) AS reservationId', 'p.statut')
            ->where('p.id IN ('.$latest->getDQL().')')
            ->setParameter('ids', $ids)
            ->getQuery()->getResult();

        return array_column($rows, 'statut', 'reservationId');
    }
}
