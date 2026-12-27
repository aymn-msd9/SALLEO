<?php

namespace App\Tests;

use App\Entity\Reservation;
use App\Entity\Room;
use App\Entity\User;
use App\Enum\StatutReservation;
use App\Service\UserService;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Process\Process;

final class UserAdminTest extends WebTestCase
{
    private const URL = '/admin/users';
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Connection $db;
    private User $admin;
    private User $target;
    private array $ids = [];
    private ?Room $room = null;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->db = $this->em->getConnection();
        self::assertSame('room_booking_phase6_test', $this->db->fetchOne('SELECT DATABASE()'));
        $this->admin = $this->account(true);
        $this->target = $this->account();
    }

    private function account(bool $admin = false): User
    {
        $user = (new User())->setPrenom('Compte')->setNom('Test')
            ->setEmail(bin2hex(random_bytes(10)).'@example.test')
            ->setPassword('hash-confidentiel-'.bin2hex(random_bytes(8)))
            ->setRoles($admin ? ['ROLE_ADMIN'] : []);
        $this->em->persist($user);
        $this->em->flush();
        $this->ids[] = $user->getId();

        return $user;
    }

    protected function tearDown(): void
    {
        try {
            if ($this->room?->getId()) {
                $this->db->delete('reservations', ['room_id' => $this->room->getId()]);
                $this->db->delete('rooms', ['id' => $this->room->getId()]);
            }
            foreach ($this->ids as $id) {
                $this->db->delete('users', ['id' => $id]);
            }
        } finally {
            parent::tearDown();
        }
    }

    private function path(string $action): string
    {
        return self::URL.'/'.$this->target->getId().'/'.$action;
    }

    private function roles(User $user): ?array
    {
        $roles = $this->db->fetchOne('SELECT roles FROM users WHERE id = ?', [$user->getId()]);

        return false === $roles ? null : json_decode($roles, true, flags: JSON_THROW_ON_ERROR);
    }

    public function testPaginationAndPrivacy(): void
    {
        for ($i = 0; $i < 9; ++$i) {
            $this->account();
        }
        $this->client->loginUser($this->admin);
        $this->client->request('GET', self::URL);
        self::assertResponseIsSuccessful();
        self::assertSelectorCount(10, 'tbody tr');
        self::assertSelectorTextContains('tbody', $this->target->getEmail());
        self::assertStringNotContainsString('hash-confidentiel-', $this->client->getResponse()->getContent());
        $this->client->request('GET', self::URL.'?page=2');
        self::assertSelectorTextContains('tbody', 'Votre compte');
        self::assertSelectorTextContains('tbody', $this->admin->getEmail());
        self::assertStringNotContainsString('hash-confidentiel-', $this->client->getResponse()->getContent());
    }

    public function testAccessAndCsrf(): void
    {
        $actions = ['promouvoir', 'retrograder', 'supprimer'];
        foreach ([null, $this->target] as $actor) {
            if ($actor) {
                $this->client->loginUser($actor);
            }
            $this->client->request('GET', self::URL);
            self::assertResponseStatusCodeSame($actor ? 403 : 302);
            foreach ($actions as $action) {
                $this->client->request('POST', $this->path($action));
                self::assertResponseStatusCodeSame($actor ? 403 : 302);
            }
        }
        $this->client->loginUser($this->admin);
        foreach ($actions as $action) {
            $this->client->request('GET', $this->path($action));
            self::assertResponseStatusCodeSame(405);
            $this->client->request('POST', $this->path($action), ['_token' => 'invalid']);
            self::assertResponseStatusCodeSame(403);
        }
        self::assertSame([], $this->roles($this->target));
    }

    public function testPromoteDemoteAndDeleteUnusedAccount(): void
    {
        $this->client->loginUser($this->admin);
        $page = $this->client->request('GET', self::URL);
        foreach (['promouvoir', 'retrograder', 'supprimer'] as $action) {
            $form = $page->filter('form[action^="'.$this->path($action).'"]');
            if ('supprimer' === $action) {
                self::assertStringContainsString('confirm(', $form->attr('onsubmit'));
            }
            $this->client->submit($form->form());
            self::assertResponseRedirects();
            $page = $this->client->followRedirect();
            $roles = $this->roles($this->target);
            if ('supprimer' === $action) {
                self::assertNull($roles);
            } else {
                self::assertSame('promouvoir' === $action, in_array('ROLE_ADMIN', $roles, true));
            }
        }
    }

    public function testSelfProtectionEvenWithAnotherAdmin(): void
    {
        $service = self::getContainer()->get(UserService::class);
        foreach ([false, true] as $anotherAdmin) {
            if ($anotherAdmin) {
                $this->account(true);
            }
            foreach (['retrograder', 'supprimer'] as $action) {
                try {
                    $service->gerer($this->admin, $this->admin->getId(), $action);
                    self::fail('Action sur son propre compte acceptée.');
                } catch (\DomainException $e) {
                    self::assertStringContainsString('propre compte', $e->getMessage());
                }
                self::assertContains('ROLE_ADMIN', $this->roles($this->admin));
            }
        }
    }

    public static function statuses(): iterable
    {
        foreach (StatutReservation::cases() as $status) {
            yield $status->name => [$status];
        }
    }

    #[DataProvider('statuses')]
    public function testReservationPreventsDeletion(StatutReservation $status): void
    {
        $this->client->loginUser($this->admin);
        $page = $this->client->request('GET', self::URL);
        $form = $page->filter('form[action^="'.$this->path('supprimer').'"]')->form();
        $this->room = (new Room())->setNom('Salle test')->setCapacite(5);
        $this->em->persist($this->room);
        $r = (new Reservation())->setUser($this->target)->setRoom($this->room)
            ->setDate(new \DateTimeImmutable('yesterday'))->setStatut($status)
            ->setHeureDebut(new \DateTimeImmutable('09:00'))->setHeureFin(new \DateTimeImmutable('10:00'));
        $this->em->persist($r);
        $this->em->flush();
        $this->client->submit($form);
        self::assertResponseRedirects();
        $page = $this->client->followRedirect();
        self::assertStringContainsString('lié à des réservations', $page->text());
        self::assertSelectorNotExists('form[action^="'.$this->path('supprimer').'"]');
        self::assertNotNull($this->roles($this->target));
        self::assertSame($status->value, $this->db->fetchOne('SELECT statut FROM reservations WHERE id = ?', [$r->getId()]));
    }

    public function testConcurrentAdminsCannotRemoveEachOther(): void
    {
        $this->target->setRoles(['ROLE_ADMIN']);
        $this->em->flush();
        $worker = new Process([PHP_BINARY, __DIR__.'/concurrent-admin.php', $this->target->getId(), $this->admin->getId()]);
        $this->db->beginTransaction();
        try {
            self::getContainer()->get(UserService::class)->gerer($this->admin, $this->target->getId(), 'retrograder');
            $worker->start();
            $deadline = microtime(true) + 15;
            while (!$this->db->fetchOne("SELECT COUNT(*) FROM information_schema.PROCESSLIST
                WHERE DB = DATABASE() AND ID <> CONNECTION_ID() AND INFO LIKE '%users%FOR UPDATE%'")
                || !$this->db->fetchOne("SELECT VARIABLE_VALUE FROM information_schema.GLOBAL_STATUS
                    WHERE VARIABLE_NAME = 'INNODB_ROW_LOCK_CURRENT_WAITS'")) {
                if (!$worker->isRunning() || microtime(true) >= $deadline) {
                    self::fail('Aucune attente de verrou. '.$worker->getErrorOutput().$worker->getOutput());
                }
                usleep(50000);
            }
            $this->db->commit();
            self::assertSame(0, $worker->wait(), $worker->getErrorOutput());
            self::assertStringContainsString('plus des droits', $worker->getOutput());
            self::assertContains('ROLE_ADMIN', $this->roles($this->admin));
            self::assertNotContains('ROLE_ADMIN', $this->roles($this->target));
        } finally {
            $worker->stop(1);
            if ($this->db->isTransactionActive()) {
                $this->db->rollBack();
            }
        }
    }
}
