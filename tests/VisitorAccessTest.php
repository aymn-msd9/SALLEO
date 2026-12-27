<?php

namespace App\Tests;

use App\Enum\ModePaiement;
use App\Enum\StatutPaiement;
use App\Enum\StatutReservation;
use App\Service\PaymentService;

final class VisitorAccessTest extends ReservationWebTestCase
{
    public function testVisitorMustLogInForEveryReservationAndPaymentRoute(): void
    {
        $reservation = $this->existing(StatutReservation::Acceptee);
        $payment = self::getContainer()->get(PaymentService::class)->simuler(
            $reservation, $this->owner, bin2hex(random_bytes(16)), ModePaiement::Carte, StatutPaiement::Echoue,
        );
        $url = '/reservations/'.$reservation->getId();
        $db = $this->em->getConnection();
        $reservations = $db->fetchAllAssociative('SELECT * FROM reservations ORDER BY id');
        $payments = $db->fetchAllAssociative('SELECT * FROM payments ORDER BY id');
        foreach ([
            'GET' => ['/reservations', '/reservations/new', $url, $url.'/paiement', '/reservations/paiements/'.$payment->getId()],
            'POST' => ['/reservations/new', $url.'/cancel', $url.'/paiement'],
        ] as $method => $paths) {
            foreach ($paths as $path) {
                $this->client->request($method, $path);
                self::assertResponseRedirects('http://localhost/login');
                if ('POST' === $method) {
                    self::assertSame($reservations, $db->fetchAllAssociative('SELECT * FROM reservations ORDER BY id'));
                    self::assertSame($payments, $db->fetchAllAssociative('SELECT * FROM payments ORDER BY id'));
                }
            }
        }
    }
}
