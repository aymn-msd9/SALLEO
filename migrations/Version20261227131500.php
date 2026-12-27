<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227131500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Historique des simulations de paiement';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
CREATE TABLE payments (
    id INT AUTO_INCREMENT NOT NULL,
    reservation_id INT NOT NULL,
    montant DECIMAL(10,2) NOT NULL CHECK (montant > 0),
    mode_paiement VARCHAR(32) NOT NULL,
    statut VARCHAR(16) NOT NULL,
    reference_simulation VARCHAR(32) NOT NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE INDEX uniq_payment_ref (reference_simulation),
    INDEX idx_payment_reservation (reservation_id, id),
    CONSTRAINT fk_payment_reservation FOREIGN KEY (reservation_id) REFERENCES reservations (id)
) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4
SQL);
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Conserver l’historique des simulations.');
    }
}
