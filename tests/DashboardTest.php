<?php

namespace App\Tests;

use App\Entity\Reservation;
use App\Entity\Room;
use App\Entity\User;
use App\Enum\StatutReservation as Status;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

final class DashboardTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private User $user;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $db = $this->em->getConnection();
        self::assertSame('room_booking_phase6_test', $db->fetchOne('SELECT DATABASE()'));
        $db->beginTransaction();
        $this->user = (new User())->setNom('Test')->setPrenom('Admin')->setRoles(['ROLE_ADMIN'])
            ->setEmail(bin2hex(random_bytes(8)).'@example.test')->setPassword('!');
        $this->em->persist($this->user);
    }

    protected function tearDown(): void
    {
        if (isset($this->em) && $this->em->getConnection()->isTransactionActive()) {
            $this->em->getConnection()->rollBack();
        }
        parent::tearDown();
    }

    private function dashboard(): Crawler
    {
        $this->em->flush();
        $this->client->loginUser($this->user);
        $page = $this->client->request('GET', '/admin');
        self::assertResponseIsSuccessful();

        return $page;
    }

    private function chart(Crawler $page, string $id): array
    {
        $json = $page->filter('canvas#'.$id)->attr('data-symfony--ux-chartjs--chart-view-value');
        self::assertNotNull($json);

        return json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    }

    private function book(Room $room, Status $status, \DateTimeImmutable $date, string $start, string $end): void
    {
        $this->em->persist((new Reservation())->setRoom($room)->setUser($this->user)
            ->setStatut($status)->setDate($date)
            ->setHeureDebut(new \DateTimeImmutable($start))->setHeureFin(new \DateTimeImmutable($end)));
    }

    public function testRenderedCharts(): void
    {
        $first = new \DateTimeImmutable('first day of this month');
        $next = $first->modify('+1 month');
        $a = (new Room())->setNom('A')->setCapacite(10);
        $b = (new Room())->setNom('B')->setCapacite(10)->setActive(false);
        $c = (new Room())->setNom('C')->setCapacite(10);
        foreach ([$a, $b, $c] as $room) {
            $this->em->persist($room);
        }
        $this->book($a, Status::Acceptee, $first, '09:00', '11:00');
        $this->book($a, Status::Acceptee, $next->modify('-1 day'), '13:00', '14:30');
        $this->book($b, Status::Acceptee, $first, '10:00', '10:45');
        $this->book($a, Status::Acceptee, $first->modify('-1 day'), '08:00', '17:00');
        $this->book($a, Status::Acceptee, $next, '08:00', '17:00');
        $this->book($a, Status::EnAttente, $first, '12:00', '14:00');
        $this->book($a, Status::Refusee, $first, '14:00', '16:00');
        $this->book($a, Status::Annulee, $first, '16:00', '18:00');

        $page = $this->dashboard();
        $month = \IntlDateFormatter::formatObject($first, 'MMMM yyyy', 'fr');
        self::assertSelectorTextSame('#titre-occupation', 'Heures acceptées, '.$month);
        $status = $this->chart($page, 'statuts');
        self::assertSame('doughnut', $status['type']);
        self::assertSame(['En attente', 'Acceptée', 'Refusée', 'Annulée'], $status['data']['labels']);
        self::assertSame([1, 5, 1, 1], $status['data']['datasets'][0]['data']);
        $rooms = $this->chart($page, 'occupation');
        self::assertSame('bar', $rooms['type']);
        self::assertSame('y', $rooms['options']['indexAxis']);
        self::assertSame(['A', 'B', 'C'], $rooms['data']['labels']);
        self::assertSame([3.5, 0.75, 0], $rooms['data']['datasets'][0]['data']);
    }

    public function testEmptyDashboard(): void
    {
        $this->dashboard();
        self::assertSelectorNotExists('canvas');
        self::assertSelectorTextContains('main', 'Aucune réservation enregistrée.');
        self::assertSelectorTextContains('main', 'Aucune salle enregistrée.');
    }

    public function testNoAcceptedHours(): void
    {
        $room = (new Room())->setNom('A')->setCapacite(10);
        $this->em->persist($room);
        $this->book($room, Status::EnAttente, new \DateTimeImmutable(), '09:00', '10:00');
        $page = $this->dashboard();
        self::assertSame([1, 0, 0, 0], $this->chart($page, 'statuts')['data']['datasets'][0]['data']);
        self::assertSelectorNotExists('canvas#occupation');
        self::assertSelectorTextContains('main', 'Aucune réservation acceptée pour ce mois.');
    }

    public function testVisitorRedirected(): void
    {
        $this->client->request('GET', '/admin');
        self::assertResponseRedirects('http://localhost/login');
    }

    public function testNormalUserForbidden(): void
    {
        $this->user->setRoles([]);
        $this->em->flush();
        $this->client->loginUser($this->user);
        $this->client->request('GET', '/admin');
        self::assertResponseStatusCodeSame(403);
    }
}
