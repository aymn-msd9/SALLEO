<?php

namespace App\Tests;

use App\Enum\ModePaiement;
use App\Enum\StatutPaiement;
use App\Enum\StatutReservation as Status;
use App\Service\PaymentService;
use PHPUnit\Framework\Attributes\DataProvider;

final class PaymentTest extends ReservationWebTestCase
{
    private function attempts(int $id): array
    {
        return $this->em->getConnection()->fetchAllAssociative(
            'SELECT * FROM payments WHERE reservation_id = ? ORDER BY id', [$id]
        );
    }

    public function testPrice(): void
    {
        $service = self::getContainer()->get(PaymentService::class);
        foreach (['09:01' => '1.67', '09:02' => '3.33', '09:30' => '50.00', '11:15' => '225.00'] as $end => $amount) {
            self::assertSame($amount, $service->montant($this->slot('09:00', $end)));
        }
    }

    public function testRetryHistoryReplayAndReceipt(): void
    {
        $r = $this->existing(Status::Acceptee);
        $id = $r->getId();
        $url = '/reservations/'.$id;
        $this->client->loginUser($this->owner);
        $page = $this->client->request('GET', '/reservations');
        self::assertResponseIsSuccessful();
        $cancel = $page->filter('form[action="'.$url.'/cancel"]')->form();
        $this->client->clickLink('Détail');
        self::assertSelectorTextContains('main', 'MAD');
        $this->client->clickLink('Simuler le paiement');

        foreach (['Simuler un échec' => 'Échoué', 'Annuler la simulation' => 'Annulé', 'Confirmer le paiement simulé' => 'Réussi'] as $button => $status) {
            $page = $this->client->getCrawler();
            self::assertSelectorTextContains('main', 'Aucun paiement réel');
            self::assertSelectorCount(2, 'form input[type=radio]');
            self::assertSelectorNotExists('form input:not([type=radio]):not([type=hidden])');
            self::assertSelectorNotExists('form[action^="http"]');
            $data = $page->selectButton($button)->form()->getValues();
            $data['montant'] = '0.01';
            $data['mode'] = ModePaiement::SurPlace->value;
            $this->client->request('POST', $url.'/paiement', $data);
            self::assertResponseStatusCodeSame(303);
            $location = $this->client->getResponse()->headers->get('Location');
            $this->client->request('POST', $url.'/paiement', $data);
            self::assertResponseRedirects($location, 303);
            $this->client->followRedirect();
            self::assertSelectorTextContains('dd', $status);
            self::assertSelectorTextContains('main', $data['reference']);
            self::assertEmailCount(0);
            if ('Réussi' !== $status) {
                self::assertSelectorNotExists('button[onclick]');
                $this->client->clickLink('Réessayer');
            }
        }
        self::assertSelectorTextContains('main', 'Reçu de démonstration');
        self::assertSelectorTextContains('main', 'Imprimer le reçu');
        $rows = $this->attempts($id);
        self::assertSame(['Échoué', 'Annulé', 'Réussi'], array_column($rows, 'statut'));
        self::assertSame(['100.00'], array_unique(array_column($rows, 'montant')));
        self::assertSame([ModePaiement::SurPlace->value], array_unique(array_column($rows, 'mode_paiement')));
        self::assertCount(3, array_unique(array_column($rows, 'reference_simulation')));
        $this->client->clickLink('Détail de la réservation');
        self::assertSelectorCount(3, 'main a[href^="/reservations/paiements/"]');
        self::assertSelectorTextContains('main', 'déjà payée');
        $this->client->request('GET', $url.'/paiement');
        self::assertResponseRedirects($url);
        $this->client->submit($cancel);
        $this->client->followRedirect();
        self::assertSelectorTextContains('main', 'remboursement');
        self::assertSelectorTextContains('tbody', 'Payé (simulation)');
        self::assertSelectorTextContains('tbody', 'Acceptée');
        self::assertSelectorNotExists('tbody form');
    }

    public static function invalidCases(): iterable
    {
        yield 'attente' => ['pending'];
        yield 'refus' => ['refused'];
        yield 'annulation' => ['cancelled'];
        yield 'passée' => ['past'];
        yield 'inactive' => ['inactive'];
        yield 'mode falsifié' => ['mode'];
        yield 'action falsifiée' => ['action'];
        yield 'jeton invalide' => ['_token'];
        yield 'référence falsifiée' => ['reference'];
    }

    #[DataProvider('invalidCases')]
    public function testForgedOrStaleRequest(string $case): void
    {
        $r = $this->existing(Status::Acceptee);
        $id = $r->getId();
        $url = '/reservations/'.$id.'/paiement';
        $this->client->loginUser($this->owner);
        $page = $this->client->request('GET', $url);
        $data = $page->selectButton('Confirmer le paiement simulé')->form()->getValues();
        $db = $this->em->getConnection();
        if ('inactive' === $case) {
            $db->update('rooms', ['active' => 0], ['id' => $this->room->getId()]);
        } elseif ('past' === $case) {
            $db->update('reservations', ['date' => (new \DateTimeImmutable('yesterday'))->format('Y-m-d')], ['id' => $id]);
        } elseif (isset($data[$case])) {
            $data[$case] = 'invalid';
        } else {
            $status = match ($case) {
                'pending' => Status::EnAttente,
                'refused' => Status::Refusee,
                'cancelled' => Status::Annulee,
            };
            $db->update('reservations', ['statut' => $status->value], ['id' => $id]);
        }
        $this->client->request('POST', $url, $data);
        self::assertResponseStatusCodeSame(in_array($case, ['reference', '_token'], true) ? 403 : 302);
        self::assertSame([], $this->attempts($id));
        if (!isset($data[$case])) {
            $this->client->request('GET', $url);
            self::assertResponseRedirects('/reservations/'.$id);
        }
    }

    public function testAccessAndAdminReadOnly(): void
    {
        $this->other->setRoles(['ROLE_ADMIN']);
        $r = $this->existing(Status::Acceptee);
        $payment = self::getContainer()->get(PaymentService::class)->simuler(
            $r, $this->owner, bin2hex(random_bytes(16)), ModePaiement::Carte, StatutPaiement::Reussi,
        );
        $url = '/reservations/'.$r->getId();
        $this->client->request('GET', $url);
        self::assertResponseRedirects('http://localhost/login');
        $actor = $this->other;
        foreach ([true, false] as $isAdmin) {
            $this->client->loginUser($actor);
            foreach ([$url, $url.'/paiement', '/reservations/paiements/'.$payment->getId()] as $path) {
                $this->client->request('GET', $path);
                self::assertResponseStatusCodeSame(403);
            }
            $this->client->request('POST', $url.'/paiement');
            self::assertResponseStatusCodeSame(403);
            if ($isAdmin) {
                $this->client->request('GET', '/admin/reservations');
                self::assertSelectorTextContains('tbody', 'Payé (simulation)');
                self::assertSelectorNotExists('a[href*="paiement"]');
                $this->em->getConnection()->update('users', ['roles' => '[]'], ['id' => $actor->getId()]);
                $actor->setRoles([]);
            }
        }
        self::assertCount(1, $this->attempts($r->getId()));
    }
}
