<?php

use App\Entity\Reservation;
use App\Entity\Room;
use App\Entity\User;
use App\Enum\ModePaiement;
use App\Enum\StatutPaiement;
use App\Exception\ReservationException;
use App\Kernel;
use App\Service\PaymentService;
use App\Service\ReservationService;
use Doctrine\ORM\EntityManagerInterface;

$_SERVER['APP_ENV'] = 'test';
require __DIR__.'/bootstrap.php';

$kernel = new Kernel('test', (bool) $_SERVER['APP_DEBUG']);
$kernel->boot();
$container = $kernel->getContainer()->get('test.service_container');
$em = $container->get(EntityManagerInterface::class);
if ('room_booking_phase6_test' !== $em->getConnection()->fetchOne('SELECT DATABASE()')) {
    throw new RuntimeException('Base de test incorrecte.');
}

$service = $container->get(ReservationService::class);
try {
    if (isset($argv[4])) {
        $reservation = $em->find(Reservation::class, $argv[4]);
        match ($argv[3]) {
            'payer' => $container->get(PaymentService::class)->simuler(
                $reservation, $em->find(User::class, $argv[2]), bin2hex(random_bytes(16)),
                ModePaiement::SurPlace, StatutPaiement::Reussi,
            ),
            'accepter' => $service->accepter($reservation),
            'refuser' => $service->refuser($reservation),
            'annuler' => $service->annuler($reservation, $em->find(User::class, $argv[2])),
        };
    } else {
        $request = (new Reservation())->setRoom($em->find(Room::class, $argv[1]))
            ->setDate(new DateTimeImmutable($argv[3]))
            ->setHeureDebut(new DateTimeImmutable('09:00'))
            ->setHeureFin(new DateTimeImmutable('10:00'));
        $service->demander($request, $em->find(User::class, $argv[2]));
    }
    exit(1);
} catch (ReservationException|DomainException $exception) {
    echo $exception->getMessage();
}
