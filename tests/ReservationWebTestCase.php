<?php

namespace App\Tests;

use App\Entity\Reservation;
use App\Entity\Room;
use App\Entity\User;
use App\Enum\StatutReservation as Status;
use App\Service\ReservationService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

abstract class ReservationWebTestCase extends WebTestCase
{
    protected KernelBrowser $client;
    protected EntityManagerInterface $em;
    protected ReservationService $service;
    protected Room $room;
    protected User $owner;
    protected User $other;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->service = self::getContainer()->get(ReservationService::class);
        self::assertSame('room_booking_phase6_test', $this->em->getConnection()->fetchOne('SELECT DATABASE()'));

        $this->room = (new Room())->setNom('PHPUnit')->setCapacite(10);
        $this->em->persist($this->room);
        foreach (['owner', 'other'] as $name) {
            $this->$name = (new User())->setNom($name)->setPrenom('Test')
                ->setEmail(bin2hex(random_bytes(10)).'@example.test')->setPassword('!');
            $this->em->persist($this->$name);
        }
        $this->em->flush();
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->room) && null !== $this->room->getId()) {
                $db = $this->em->getConnection();
                $db->executeStatement('DELETE FROM payments WHERE reservation_id IN (SELECT id FROM reservations WHERE room_id = ?)', [$this->room->getId()]);
                $db->delete('reservations', ['room_id' => $this->room->getId()]);
                $db->delete('rooms', ['id' => $this->room->getId()]);
                foreach ([$this->owner, $this->other] as $user) {
                    $db->delete('users', ['id' => $user->getId()]);
                }
            }
        } finally {
            parent::tearDown();
        }
    }

    protected function slot(string $start = '09:00', string $end = '10:00'): Reservation
    {
        return (new Reservation())->setRoom($this->room)->setDate(new \DateTimeImmutable('+2 days'))
            ->setHeureDebut(new \DateTimeImmutable($start))->setHeureFin(new \DateTimeImmutable($end));
    }

    protected function existing(Status $status = Status::EnAttente): Reservation
    {
        $r = $this->slot()->setUser($this->owner)->setStatut($status);
        $this->em->persist($r);
        $this->em->flush();

        return $r;
    }
}
