<?php

namespace App\Tests;

use App\Entity\Reservation;
use App\Enum\StatutReservation;
use PHPUnit\Framework\Attributes\DataProvider;

final class RoomAdminTest extends TransactionalWebTestCase
{
    private const INDEX = '/admin/rooms';

    private function action(int $id, string $action): void
    {
        $page = $this->client->request('GET', self::INDEX);
        $form = $page->filter('form[action="/admin/rooms/'.$id.'/'.$action.'"]')->form();
        $this->client->submit($form);
        self::assertResponseRedirects(self::INDEX);
    }

    public function testRoomLifecycle(): void
    {
        $this->client->loginUser($this->account(true));
        $this->client->request('GET', self::INDEX.'/new');
        $this->client->submitForm('Créer la salle', [
            'room[nom]' => 'Atlas', 'room[capacite]' => 30,
            'room[description]' => 'Étage 1', 'room[equipements]' => 'Wifi',
        ], 'POST', self::ORIGIN);
        self::assertResponseRedirects(self::INDEX);
        $row = $this->db->fetchAssociative('SELECT * FROM rooms WHERE nom = ?', ['Atlas']);
        self::assertIsArray($row);
        self::assertSame(30, (int) $row['capacite']);
        self::assertSame('Étage 1', $row['description']);
        self::assertSame('Wifi', $row['equipements']);
        self::assertSame(1, (int) $row['active']);
        $id = $row['id'];
        $this->client->request('GET', self::INDEX.'/'.$id.'/edit');
        $this->client->submitForm('Enregistrer les modifications', [
            'room[nom]' => 'Rif', 'room[capacite]' => 12,
        ], 'POST', self::ORIGIN);
        self::assertResponseRedirects(self::INDEX);
        self::assertSame('Rif', $this->db->fetchOne('SELECT nom FROM rooms WHERE id = ? AND capacite = 12', [$id]));
        foreach ([0, 1] as $active) {
            $this->action($id, 'toggle');
            self::assertSame($active, $this->db->fetchOne('SELECT active FROM rooms WHERE id = ?', [$id]));
        }
        $this->action($id, 'delete');
        self::assertFalse($this->db->fetchOne('SELECT id FROM rooms WHERE id = ?', [$id]));
    }

    public function testHistoryPreventsDeletionButAllowsDeactivation(): void
    {
        $room = $this->room('Atlas');
        $r = (new Reservation())->setUser($this->account())->setRoom($room)
            ->setDate(new \DateTimeImmutable('yesterday'))->setStatut(StatutReservation::Annulee)
            ->setHeureDebut(new \DateTimeImmutable('09:00'))->setHeureFin(new \DateTimeImmutable('10:00'));
        $this->em->persist($r);
        $this->client->loginUser($this->account(true));
        $this->action($room->getId(), 'delete');
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'historique de réservations');
        $this->action($room->getId(), 'toggle');
        self::assertSame(0, $this->db->fetchOne('SELECT active FROM rooms WHERE id = ?', [$room->getId()]));
        self::assertSame($room->getId(), $this->db->fetchOne('SELECT room_id FROM reservations WHERE id = ?', [$r->getId()]));
    }

    public static function invalidRooms(): iterable
    {
        yield 'nom vide' => ['', 12];
        yield 'zéro' => ['Rif', 0];
        yield 'négatif' => ['Rif', -1];
    }

    #[DataProvider('invalidRooms')]
    public function testInvalidRoom(string $name, int $capacity): void
    {
        $this->client->loginUser($this->account(true));
        $this->client->request('GET', self::INDEX.'/new');
        $this->client->submitForm('Créer la salle', [
            'room[nom]' => $name, 'room[capacite]' => $capacity,
        ], 'POST', self::ORIGIN);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->db->fetchOne('SELECT COUNT(*) FROM rooms'));
    }

    public function testInvalidTokensAndMethods(): void
    {
        $this->client->loginUser($this->account(true));
        $url = self::INDEX.'/'.$this->room('Atlas')->getId();
        $before = $this->db->fetchAllAssociative('SELECT * FROM rooms');
        foreach ([self::INDEX.'/new', $url.'/edit'] as $path) {
            $this->client->request('POST', $path, ['room' => [
                'nom' => 'Rif', 'capacite' => 45, '_token' => 'invalid',
            ]], [], self::ORIGIN);
            self::assertResponseStatusCodeSame(422);
            self::assertSame($before, $this->db->fetchAllAssociative('SELECT * FROM rooms'));
        }
        foreach (['toggle', 'delete'] as $action) {
            $this->client->request('GET', $url.'/'.$action);
            self::assertResponseStatusCodeSame(405);
            $this->client->request('POST', $url.'/'.$action, ['_token' => 'invalid']);
            self::assertResponseRedirects(self::INDEX);
            $this->client->followRedirect();
            self::assertSelectorTextContains('body', 'jeton de sécurité invalide');
            self::assertSame($before, $this->db->fetchAllAssociative('SELECT * FROM rooms'));
        }
    }

    public static function deniedRoles(): iterable
    {
        yield 'visiteur' => [false];
        yield 'utilisateur' => [true];
    }

    #[DataProvider('deniedRoles')]
    public function testAdminRequired(bool $authenticated): void
    {
        if ($authenticated) {
            $this->client->loginUser($this->account());
        }
        $url = self::INDEX.'/'.$this->room('Atlas')->getId();
        $before = $this->db->fetchAllAssociative('SELECT * FROM rooms');
        foreach ([
            'GET' => [self::INDEX, self::INDEX.'/new', $url.'/edit'],
            'POST' => [self::INDEX.'/new', $url.'/edit', $url.'/toggle', $url.'/delete'],
        ] as $method => $paths) {
            foreach ($paths as $path) {
                $this->client->request($method, $path);
                if ($authenticated) {
                    self::assertResponseStatusCodeSame(403);
                } else {
                    self::assertResponseRedirects('http://localhost/login');
                }
                self::assertSame($before, $this->db->fetchAllAssociative('SELECT * FROM rooms'));
            }
        }
    }
}
