<?php

namespace App\Entity;

use App\Enum\ModePaiement;
use App\Enum\StatutPaiement;
use App\Repository\PaymentRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: PaymentRepository::class)]
#[ORM\Table(name: 'payments')]
#[ORM\UniqueConstraint(name: 'uniq_payment_ref', columns: ['reference_simulation'])]
#[ORM\Index(name: 'idx_payment_reservation', columns: ['reservation_id', 'id'])]
class Payment
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private Reservation $reservation,
        #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2)]
        private string $montant,
        #[ORM\Column(length: 32, enumType: ModePaiement::class)]
        private ModePaiement $modePaiement,
        #[ORM\Column(length: 16, enumType: StatutPaiement::class)]
        private StatutPaiement $statut,
        #[ORM\Column(length: 32)]
        private string $referenceSimulation,
    ) {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getReservation(): Reservation
    {
        return $this->reservation;
    }

    public function getMontant(): string
    {
        return $this->montant;
    }

    public function getModePaiement(): ModePaiement
    {
        return $this->modePaiement;
    }

    public function getStatut(): StatutPaiement
    {
        return $this->statut;
    }

    public function getReferenceSimulation(): string
    {
        return $this->referenceSimulation;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
