<?php

namespace App\Tests;

use App\Entity\Reservation;
use App\Entity\Room;
use App\Enum\ModePaiement;
use App\Enum\StatutPaiement;
use App\Enum\StatutReservation as Status;
use App\Exception\ReservationException;
use App\Service\ReservationNotifier;
use App\Service\PaymentService;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\LoggerInterface;
use Symfony\Component\Process\Process;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\MailerInterface;

final class ReservationTest extends ReservationWebTestCase
{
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
        self::assertEmailCount(0);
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

    private function assertStoredStatus(Reservation $r, Status $expected): void
    {
        self::assertSame($expected->value, $this->em->getConnection()->fetchOne(
            'SELECT statut FROM reservations WHERE id = ?', [$r->getId()]
        ));
    }

    public function testPersonalHistoryExcludesOtherUsers(): void
    {
        $mine = $this->existing();
        $foreign = $this->slot('14:00', '15:00')->setUser($this->other);
        $this->em->persist($foreign);
        $this->em->flush();

        $this->client->loginUser($this->owner);
        $this->client->request('GET', '/reservations');
        self::assertResponseIsSuccessful();
        self::assertSelectorCount(1, 'tbody tr');
        self::assertSelectorExists('form[action="/reservations/'.$mine->getId().'/cancel"]');
        self::assertSelectorTextNotContains('tbody', '14:00');
    }

    public function testPersonalHistoryPagination(): void
    {
        $expected = [];
        for ($i = 0; $i < 11; ++$i) {
            $r = $this->slot()->setDate(new \DateTimeImmutable('+'.($i + 2).' days'));
            $this->service->demander($r, $this->owner);
            $expected[] = '/reservations/'.$r->getId().'/cancel';
        }
        $this->service->demander($this->slot('14:00', '15:00'), $this->other);
        $this->client->loginUser($this->owner);
        $actual = [];
        foreach ([1 => 10, 2 => 1] as $number => $count) {
            $page = $this->client->request('GET', '/reservations?page='.$number);
            self::assertResponseIsSuccessful();
            self::assertSelectorCount($count, 'tbody tr');
            self::assertSelectorTextNotContains('tbody', '14:00');
            $actual = array_merge($actual, $page->filter('tbody form')->extract(['action']));
        }
        self::assertSame(array_reverse($expected), $actual);
    }

    private function assertNotification(string $subject, Status $status): void
    {
        self::assertEmailCount(1);
        self::assertEmailIsNotQueued(self::getMailerEvent());
        $mail = self::getMailerMessage();
        self::assertEmailAddressContains($mail, 'to', $this->owner->getEmail());
        self::assertEmailAddressContains($mail, 'from', 'no-reply@salleo.test');
        self::assertEmailSubjectContains($mail, $subject);
        foreach (['Bonjour Test', 'PHPUnit', $status->value, '09:00', '10:00', 'http://localhost/reservations'] as $text) {
            self::assertEmailHtmlBodyContains($mail, $text);
            self::assertEmailTextBodyContains($mail, $text);
        }
    }

    public function testEmptyRequestShowsFrenchErrorsWithoutSaving(): void
    {
        $this->client->loginUser($this->owner);
        $this->client->request('GET', '/reservations/new');
        $this->client->submitForm('Envoyer la demande', [
            'reservation[room]' => '',
            'reservation[date]' => '',
            'reservation[heureDebut]' => '',
            'reservation[heureFin]' => '',
        ], 'POST', ['HTTP_ORIGIN' => 'http://localhost']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Veuillez choisir une salle.');
        self::assertSelectorTextContains('main', 'La date est obligatoire.');
        self::assertSelectorTextContains('main', "L'heure de début est obligatoire.");
        self::assertSelectorTextContains('main', "L'heure de fin est obligatoire.");
        self::assertSame(0, $this->em->getRepository(Reservation::class)->count(['user' => $this->owner]));
        self::assertEmailCount(0);
    }

    public function testRequestAndConflictNotifications(): void
    {
        $this->client->loginUser($this->owner);
        for ($i = 0; $i < 2; ++$i) {
            $this->client->request('GET', '/reservations/new');
            $this->client->submitForm('Envoyer la demande', [
                'reservation[room]' => $this->room->getId(),
                'reservation[date]' => (new \DateTimeImmutable('+2 days'))->format('Y-m-d'),
                'reservation[heureDebut]' => '09:00',
                'reservation[heureFin]' => '10:00',
            ], 'POST', ['HTTP_ORIGIN' => 'http://localhost']);
            if (0 === $i) {
                self::assertResponseRedirects('/reservations');
                $this->assertNotification('Demande de réservation enregistrée', Status::EnAttente);
            } else {
                self::assertSelectorTextContains('main', 'déjà réservée');
                self::assertEmailCount(0);
            }
        }
    }

    public function testSmtpTimeout(): void
    {
        $factory = self::getContainer()->get('mailer.transport_factory');
        $smtp = $factory->fromString('smtp://127.0.0.1:1025');
        self::assertSame(2.0, $smtp->getStream()->getTimeout());
    }

    public function testSameSlotInAnotherRoomOrOnAnotherDate(): void
    {
        $db = $this->em->getConnection();
        $db->beginTransaction();
        try {
            $this->existing(Status::Acceptee);
            $second = (new Room())->setNom('Autre salle')->setCapacite(15);
            $this->em->persist($second);
            $this->em->flush();
            $requests = [
                $this->slot()->setRoom($second),
                $this->slot()->setDate(new \DateTimeImmutable('+3 days')),
            ];
            foreach ($requests as $request) {
                $this->service->demander($request, $this->other);
                $this->assertStoredStatus($request, Status::EnAttente);
                self::assertSame(1, $db->fetchOne(
                    'SELECT COUNT(*) FROM reservations WHERE id = ? AND room_id = ? AND date = ?',
                    [$request->getId(), $request->getRoom()->getId(), $request->getDate()->format('Y-m-d')],
                ));
            }
        } finally {
            $db->rollBack();
        }
    }

    public static function mailFailures(): iterable
    {
        yield 'acceptation' => ['accepter', Status::Acceptee];
        yield 'refus' => ['refuser', Status::Refusee];
    }

    #[DataProvider('mailFailures')]
    public function testMailFailureAfterCommit(string $action, Status $expected): void
    {
        $r = $this->existing();
        $this->loginAdmin();
        $this->client->disableReboot();
        $page = $this->client->request('GET', '/admin/reservations');
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::once())->method('send')->willReturnCallback(function () use ($r, $expected): void {
            self::assertFalse($this->em->getConnection()->isTransactionActive());
            $this->assertStoredStatus($r, $expected);
            throw new TransportException('SMTP indisponible');
        });
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error')->with('Échec de notification de réservation.', [
            'reservation_id' => $r->getId(), 'statut' => $expected->value, 'erreur' => TransportException::class,
        ]);
        self::getContainer()->set(ReservationNotifier::class, new ReservationNotifier($mailer, $logger));
        $form = $page->filter('form[action^="/admin/reservations/'.$r->getId().'/'.$action.'"]')->form();
        $this->client->submit($form);
        self::assertResponseRedirects();
        $this->assertStoredStatus($r, $expected);
    }

    private function loginAdmin(): void
    {
        $this->other->setRoles(['ROLE_ADMIN']);
        $this->em->flush();
        $this->client->loginUser($this->other);
    }

    public function testAdminPagination(): void
    {
        $this->loginAdmin();
        $first = $this->existing(Status::Refusee);
        for ($i = 0; $i < 10; ++$i) {
            $this->existing(Status::Annulee);
        }
        $this->client->request('GET', '/admin/reservations');
        self::assertResponseIsSuccessful();
        self::assertSelectorCount(10, 'tbody tr');
        self::assertSelectorNotExists('tbody form');
        $this->client->request('GET', '/admin/reservations?page=2');
        self::assertSelectorTextContains('tbody', $first->getUser()->getEmail());
        self::assertSelectorTextContains('tbody', 'Refusée');
    }

    public static function decisions(): iterable
    {
        yield 'acceptation' => ['accepter', 'valid', Status::Acceptee];
        yield 'refus' => ['refuser', 'valid', Status::Refusee];
        yield 'jeton invalide' => ['accepter', 'csrf', Status::EnAttente];
        yield 'jeton de l’autre action' => ['refuser', 'wrong', Status::EnAttente];
        yield 'déjà acceptée' => ['refuser', 'processed', Status::Acceptee];
        yield 'déjà refusée' => ['accepter', 'processed', Status::Refusee];
        yield 'annulée' => ['accepter', 'processed', Status::Annulee];
        yield 'salle inactive' => ['accepter', 'inactive', Status::EnAttente];
        yield 'refus salle inactive' => ['refuser', 'inactive', Status::Refusee];
        yield 'passée' => ['accepter', 'past', Status::EnAttente];
        yield 'refus passé' => ['refuser', 'past', Status::Refusee];
        yield 'conflit' => ['accepter', 'conflict', Status::EnAttente];
    }

    #[DataProvider('decisions')]
    public function testAdminDecision(string $action, string $case, Status $expected): void
    {
        $r = $this->existing();
        $this->loginAdmin();
        $page = $this->client->request('GET', '/admin/reservations');
        self::assertResponseIsSuccessful();
        $url = '/admin/reservations/'.$r->getId().'/';
        $form = $page->filter('form[action^="'.$url.('wrong' === $case ? 'accepter' : $action).'"]')->form();
        $values = $form->getValues();
        $db = $this->em->getConnection();
        // Change the database after rendering a valid form to simulate stale submissions.
        switch ($case) {
            case 'csrf':
                $values['_token'] = 'invalid';
                break;
            case 'processed':
                $db->update('reservations', ['statut' => $expected->value], ['id' => $r->getId()]);
                break;
            case 'inactive':
                $db->update('rooms', ['active' => 0], ['id' => $this->room->getId()]);
                break;
            case 'past':
                $db->update('reservations', ['date' => (new \DateTimeImmutable('yesterday'))->format('Y-m-d')], ['id' => $r->getId()]);
                break;
            case 'conflict':
                $this->existing(Status::Acceptee);
                break;
        }

        $this->client->request('POST', $url.$action, $values);
        if ('valid' === $case || ('refuser' === $action && in_array($case, ['inactive', 'past'], true))) {
            $this->assertNotification('accepter' === $action ? 'Réservation acceptée' : 'Réservation refusée', $expected);
        } else {
            self::assertEmailCount(0);
        }
        if (in_array($case, ['csrf', 'wrong'], true)) {
            self::assertResponseStatusCodeSame(403);
        } else {
            self::assertResponseRedirects('/admin/reservations?page=1');
            $result = $this->client->followRedirect();
            self::assertStringContainsString(match (true) {
                'processed' === $case => 'plus en attente',
                'refuser' === $action => 'Réservation refusée',
                'past' === $case => 'dans le passé',
                'inactive' === $case => 'salle désactivée',
                'conflict' === $case => 'bloque ce créneau',
                default => 'Réservation acceptée',
            }, $result->text());
        }
        $this->assertStoredStatus($r, $expected);
    }

    public function testAdminAccessAndMethods(): void
    {
        $r = $this->existing();
        $base = '/admin/reservations';
        $url = $base.'/'.$r->getId();
        $routes = [['GET', $base], ['POST', $url.'/accepter'], ['POST', $url.'/refuser']];
        foreach ($routes as [$method, $path]) {
            $this->client->request($method, $path);
            self::assertResponseRedirects('http://localhost/login');
        }
        $this->client->loginUser($this->owner);
        foreach ($routes as [$method, $path]) {
            $this->client->request($method, $path);
            self::assertResponseStatusCodeSame(403);
        }
        $this->client->request('GET', $url.'/accepter');
        self::assertResponseStatusCodeSame(405);
        $this->assertStoredStatus($r, Status::EnAttente);
    }

    public static function races(): iterable
    {
        yield 'double demande' => ['demander', Status::EnAttente, 'déjà réservée'];
        yield 'annulation puis acceptation' => ['accepter', Status::Annulee, 'plus en attente'];
        yield 'annulation puis refus' => ['refuser', Status::Annulee, 'plus en attente'];
        yield 'refus puis annulation' => ['annuler', Status::Refusee, 'ne peut plus être annulée'];
        yield 'double paiement' => ['payer', Status::Acceptee, 'déjà payée', 'payer'];
        yield 'paiement puis annulation' => ['annuler', Status::Acceptee, 'remboursement', 'payer'];
        yield 'annulation puis paiement' => ['payer', Status::Annulee, 'réservation acceptée', 'annuler'];
    }

    #[DataProvider('races')]
    public function testConcurrentRequests(string $second, Status $expected, string $reason, ?string $initial = null): void
    {
        $db = $this->em->getConnection();
        $creating = 'demander' === $second;
        $first = $creating ? $this->slot() : $this->existing($initial ? Status::Acceptee : Status::EnAttente);
        $args = $creating
            ? [$this->other->getId(), $first->getDate()->format('Y-m-d')]
            : [$this->owner->getId(), $second, $first->getId()];
        $worker = new Process([PHP_BINARY, __DIR__.'/concurrent-request.php', $this->room->getId(), ...$args]);
        // Keep the first service call uncommitted until InnoDB confirms contention.
        $db->beginTransaction();
        try {
            if ($creating) {
                $this->service->demander($first, $this->owner);
            } elseif ('payer' === $initial) {
                self::getContainer()->get(PaymentService::class)->simuler(
                    $first, $this->owner, bin2hex(random_bytes(16)), ModePaiement::Carte, StatutPaiement::Reussi,
                );
            } elseif ('annuler' === $second) {
                $this->service->refuser($first);
            } else {
                $this->service->annuler($first, $this->owner);
            }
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
            self::assertStringContainsString($reason, $worker->getOutput());
            $this->assertStoredStatus($first, $expected);
            if ($initial) {
                self::assertSame('payer' === $initial ? 1 : 0, (int) $db->fetchOne(
                    'SELECT COUNT(*) FROM payments WHERE reservation_id = ?', [$first->getId()]
                ));
            }
            self::assertSame(1, $this->em->getRepository(Reservation::class)->count(['room' => $this->room]));
        } finally {
            $worker->stop(1);
            if ($db->isTransactionActive()) {
                $db->rollBack();
            }
        }
    }
}
