<?php

namespace App\Tests;

use App\Entity\Reservation;
use App\Entity\Room;
use App\Entity\User;
use App\Enum\StatutReservation as Status;
use App\Exception\ReservationException;
use App\Service\ReservationService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Process\Process;

final class ReservationTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private ReservationService $service;
    private Room $room;
    private User $owner;
    private User $other;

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

    private function slot(string $start = '09:00', string $end = '10:00'): Reservation
    {
        return (new Reservation())->setRoom($this->room)->setDate(new \DateTimeImmutable('+2 days'))
            ->setHeureDebut(new \DateTimeImmutable($start))->setHeureFin(new \DateTimeImmutable($end));
    }

    private function existing(Status $status = Status::EnAttente): Reservation
    {
        $r = $this->slot()->setUser($this->owner)->setStatut($status);
        $this->em->persist($r);
        $this->em->flush();

        return $r;
    }

    private function assertRejectedWithoutSaving(Reservation $request, string $reason): void
    {
        try {
            $this->service->demander($request, $this->owner);
            self::fail('La demande aurait dû être refusée.');
        } catch (ReservationException $e) {
            self::assertStringContainsString($reason, $e->getMessage());
        }

        self::assertSame(0, $this->em->getRepository(Reservation::class)->count(['room' => $this->room]));
    }

    public function testPastDate(): void
    {
        $request = $this->slot()->setDate(new \DateTimeImmutable('yesterday'));
        $this->assertRejectedWithoutSaving($request, 'La date ne peut pas être dans le passé');
    }

    public function testStartAlreadyPassedToday(): void
    {
        $request = $this->slot('00:00', '23:59')->setDate(new \DateTimeImmutable('today'));
        $this->assertRejectedWithoutSaving($request, 'L’heure de début est déjà passée');
    }

    public function testEndEqualsStart(): void
    {
        $this->assertRejectedWithoutSaving($this->slot('09:00', '09:00'), 'L’heure de fin doit être postérieure');
    }

    public function testEndBeforeStart(): void
    {
        $this->assertRejectedWithoutSaving($this->slot('09:00', '08:59'), 'L’heure de fin doit être postérieure');
    }

    public function testInactiveRoom(): void
    {
        $this->room->setActive(false);
        $this->em->flush();
        $this->assertRejectedWithoutSaving($this->slot(), 'pas disponible à la réservation');
    }

    public static function slots(): iterable
    {
        yield 'identique' => [Status::EnAttente, '09:00', '10:00', true];
        yield 'début' => [Status::Acceptee, '08:30', '09:01', true];
        yield 'fin' => [Status::EnAttente, '09:59', '11:00', true];
        yield 'inclus' => [Status::Acceptee, '09:15', '09:45', true];
        yield 'englobant' => [Status::EnAttente, '08:00', '11:00', true];
        yield 'adjacent avant' => [Status::Acceptee, '08:00', '09:00', false];
        yield 'adjacent après' => [Status::EnAttente, '10:00', '11:00', false];
        yield 'refusée' => [Status::Refusee, '09:00', '10:00', false];
        yield 'annulée' => [Status::Annulee, '09:00', '10:00', false];
    }

    #[DataProvider('slots')]
    public function testAvailability(Status $status, string $start, string $end, bool $blocked): void
    {
        $this->existing($status);
        $request = $this->slot($start, $end);
        try {
            $this->service->demander($request, $this->other);
            self::assertFalse($blocked);
            self::assertSame(Status::EnAttente, $request->getStatut());
        } catch (ReservationException $e) {
            self::assertTrue($blocked, $e->getMessage());
            self::assertStringContainsString('déjà réservée', $e->getMessage());
        }
        self::assertSame($blocked ? 1 : 2, $this->em->getRepository(Reservation::class)->count(['room' => $this->room]));
    }

    public static function cancellations(): iterable
    {
        yield 'en attente' => [Status::EnAttente, 'valid'];
        yield 'acceptée' => [Status::Acceptee, 'valid'];
        yield 'autre utilisateur' => [Status::EnAttente, 'foreign'];
        yield 'déjà commencée' => [Status::Acceptee, 'started'];
        yield 'jeton invalide' => [Status::EnAttente, 'csrf'];
        yield 'déjà refusée' => [Status::Refusee, 'closed'];
        yield 'déjà annulée' => [Status::Annulee, 'closed'];
    }

    #[DataProvider('cancellations')]
    public function testCancellation(Status $status, string $scenario): void
    {
        $r = $this->existing();
        $url = '/reservations/'.$r->getId().'/cancel';
        $this->client->loginUser($this->owner);
        $page = $this->client->request('GET', '/reservations');
        self::assertResponseIsSuccessful();
        $token = $page->filter('form[action="'.$url.'"] input[name="_token"]')->attr('value');

        // Simulate a stale form while keeping the original session and valid token.
        $db = $this->em->getConnection();
        $changes = ['statut' => $status->value];
        if ('foreign' === $scenario) {
            $changes['user_id'] = $this->other->getId();
        } elseif ('started' === $scenario) {
            $start = new \DateTimeImmutable('-1 minute');
            $changes += ['date' => $start->format('Y-m-d'), 'heure_debut' => $start->format('H:i'), 'heure_fin' => '23:59:59'];
        } elseif ('csrf' === $scenario) {
            $token = 'invalid';
        }
        $db->update('reservations', $changes, ['id' => $r->getId()]);
        $this->client->request('POST', $url, ['_token' => $token]);
        if ('foreign' === $scenario) {
            self::assertResponseStatusCodeSame(403);
        } else {
            self::assertResponseRedirects('/reservations');
            if ('valid' !== $scenario) {
                $page = $this->client->followRedirect();
                self::assertStringContainsString(match ($scenario) {
                    'started' => 'déjà commencée',
                    'csrf' => 'jeton de sécurité invalide',
                    'closed' => 'ne peut plus être annulée',
                }, $page->text());
            }
        }
        self::assertSame(('valid' === $scenario ? Status::Annulee : $status)->value,
            $db->fetchOne('SELECT statut FROM reservations WHERE id = ?', [$r->getId()]));
    }

    public function testConcurrentRequests(): void
    {
        $db = $this->em->getConnection();
        $first = $this->slot();
        $worker = new Process([PHP_BINARY, __DIR__.'/concurrent-request.php',
            $this->room->getId(), $this->other->getId(), $first->getDate()->format('Y-m-d')]);
        // Keep the first service call uncommitted until InnoDB confirms contention.
        $db->beginTransaction();
        try {
            $this->service->demander($first, $this->owner);
            $worker->start();
            $deadline = microtime(true) + 15;
            while (!$db->fetchOne("SELECT COUNT(*) FROM information_schema.PROCESSLIST
                WHERE DB = DATABASE() AND ID <> CONNECTION_ID() AND INFO LIKE '%rooms%FOR UPDATE%'")
                || !$db->fetchOne("SELECT VARIABLE_VALUE FROM information_schema.GLOBAL_STATUS
                    WHERE VARIABLE_NAME = 'INNODB_ROW_LOCK_CURRENT_WAITS'")) {
                if (!$worker->isRunning() || microtime(true) >= $deadline) {
                    self::fail('Aucune attente de verrou. '.$worker->getErrorOutput().$worker->getOutput());
                }
                usleep(50000);
            }
            $db->commit();
            self::assertSame(0, $worker->wait(), $worker->getErrorOutput());
            self::assertStringContainsString('déjà réservée', $worker->getOutput());
            self::assertSame(1, $this->em->getRepository(Reservation::class)->count(['room' => $this->room]));
        } finally {
            $worker->stop(1);
            if ($db->isTransactionActive()) {
                $db->rollBack();
            }
        }
    }
}
