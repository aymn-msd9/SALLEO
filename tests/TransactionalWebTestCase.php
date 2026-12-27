<?php

namespace App\Tests;

use App\Entity\Room;
use App\Entity\User;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

abstract class TransactionalWebTestCase extends WebTestCase
{
    protected const ORIGIN = ['HTTP_ORIGIN' => 'http://localhost'];
    protected KernelBrowser $client;
    protected EntityManagerInterface $em;
    protected Connection $db;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // Keep the same connection across requests so rollback covers the entire scenario.
        $this->client->disableReboot();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->db = $this->em->getConnection();
        self::assertSame('room_booking_phase6_test', $this->db->fetchOne('SELECT DATABASE()'));
        self::assertSame(33306, (int) $this->db->fetchOne('SELECT @@port'));
        $this->db->beginTransaction();
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->db) && $this->db->isTransactionActive()) {
                $this->db->rollBack();
            }
        } finally {
            parent::tearDown();
        }
    }

    protected function account(bool $admin = false, ?string $password = null): User
    {
        $user = (new User())->setPrenom('Alice')->setNom('Test')
            ->setEmail(bin2hex(random_bytes(8)).'@example.test')
            ->setRoles($admin ? ['ROLE_ADMIN'] : []);
        $user->setPassword(null === $password ? '!' :
            self::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, $password));
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    protected function room(string $name, bool $active = true): Room
    {
        $room = (new Room())->setNom($name)->setCapacite(25)->setActive($active);
        $this->em->persist($room);
        $this->em->flush();

        return $room;
    }
}
