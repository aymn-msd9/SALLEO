<?php

namespace App\Tests;

use App\Command\DemoReservationsCommand;
use App\Enum\StatutReservation;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class DemoReservationsCommandTest extends TransactionalWebTestCase
{
    private function prepareDemo(): CommandTester
    {
        $this->account()->setEmail('sara@salleo.ma');
        $this->account()->setEmail('youssef@salleo.ma');
        foreach (['Salle A101', 'Salle A102', 'Salle de projet', 'Laboratoire Info 1'] as $name) {
            $this->room($name);
        }

        return new CommandTester((new Application(self::$kernel))->find('app:demo:reservations'));
    }

    private function rows(): array
    {
        return $this->db->fetchAllAssociative('SELECT * FROM reservations ORDER BY id');
    }

    public function testPreviewAndTwoRunsWithoutMail(): void
    {
        $command = $this->prepareDemo();
        $before = $this->rows();
        self::assertSame(Command::SUCCESS, $command->execute(['--dry-run' => true]));
        $preview = $command->getDisplay();
        self::assertSame(6, substr_count($preview, 'À ajouter'));
        self::assertSame($before, $this->rows());

        self::assertSame(Command::SUCCESS, $command->execute([]));
        $after = $this->rows();
        self::assertCount(count($before) + 6, $after);
        self::assertSame(4, $this->db->fetchOne("SELECT COUNT(*) FROM reservations WHERE date = '2027-01-08'"));
        foreach ($this->db->fetchAllAssociative(
            'SELECT r.*, s.nom, u.email FROM reservations r JOIN rooms s ON r.room_id = s.id JOIN users u ON r.user_id = u.id'
        ) as $row) {
            self::assertSame(StatutReservation::Acceptee->value, $row['statut']);
            self::assertStringContainsString(sprintf('%s | %s - %s | %s | %s | %s',
                $row['date'], substr($row['heure_debut'], 0, 5), substr($row['heure_fin'], 0, 5),
                $row['nom'], $row['email'], $row['statut'],
            ), $preview);
        }
        self::assertSame(Command::SUCCESS, $command->execute([]));
        self::assertSame(6, substr_count($command->getDisplay(), 'Ignoré'));
        self::assertSame($after, $this->rows());
        self::assertEmailCount(0);
    }

    public function testExistingReservationsAndInactiveRoomArePreserved(): void
    {
        $command = $this->prepareDemo();
        $this->db->update('rooms', ['active' => 0], ['nom' => 'Salle A102']);
        $other = $this->account();
        $room = $this->db->fetchOne("SELECT id FROM rooms WHERE nom = 'Salle A101'");
        $this->db->insert('reservations', [
            'room_id' => $room, 'user_id' => $other->getId(), 'date' => '2027-01-08',
            'heure_debut' => '10:00', 'heure_fin' => '11:00', 'statut' => StatutReservation::EnAttente->value,
            'created_at' => '2026-12-01 12:00:00',
        ]);
        $before = $this->rows();
        self::assertSame(Command::SUCCESS, $command->execute([]));
        $after = $this->rows();
        self::assertSame($before, array_slice($after, 0, count($before)));
        self::assertCount(count($before) + 4, $after);
        self::assertSame(['11:00:00'], $this->db->fetchFirstColumn(
            'SELECT heure_debut FROM reservations WHERE room_id = ? AND user_id <> ?', [$room, $other->getId()]
        ));
        self::assertSame(0, $this->db->fetchOne('SELECT COUNT(*) FROM reservations r JOIN rooms s ON s.id = r.room_id WHERE s.active = 0'));
        self::assertEmailCount(0);
    }

    public function testProductionIsRefusedEvenInPreview(): void
    {
        $this->prepareDemo();
        $before = $this->rows();
        $command = new CommandTester(new DemoReservationsCommand($this->db, 'prod'));
        foreach ([[], ['--dry-run' => true]] as $options) {
            self::assertSame(Command::FAILURE, $command->execute($options));
            self::assertStringContainsString('dev et test', $command->getDisplay());
            self::assertSame($before, $this->rows());
        }
    }
}
