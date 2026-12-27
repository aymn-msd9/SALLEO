<?php

namespace App\Tests;

use PHPUnit\Framework\Attributes\DataProvider;

final class RoomTest extends TransactionalWebTestCase
{
    public static function lists(): iterable
    {
        yield 'public' => ['/rooms', ['Salle 11']];
        yield 'administration' => ['/admin/rooms', ['Salle 11', 'Fermée']];
    }

    #[DataProvider('lists')]
    public function testPagination(string $url, array $lastPage): void
    {
        if ('/admin/rooms' === $url) {
            $this->client->loginUser($this->account(true));
        }
        $this->room('Fermée', false);
        for ($i = 11; $i >= 1; --$i) {
            $this->room(sprintf('Salle %02d', $i));
        }
        $first = array_map(static fn ($i) => sprintf('Salle %02d', $i), range(1, 10));
        foreach ([1 => $first, 2 => $lastPage] as $number => $expected) {
            $page = $this->client->request('GET', $url.'?page='.$number);
            self::assertResponseIsSuccessful();
            self::assertSame($expected, $page->filter('tbody td:first-child')->extract(['_text']));
        }
    }

    public function testVisitorListAndDetails(): void
    {
        $room = $this->room('Atlas')->setDescription('Vue sur mer')->setEquipements('Wifi, Écran');
        $this->em->flush();
        $this->client->request('GET', '/rooms');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('tbody', '25 places');
        self::assertSelectorTextContains('tbody', 'Wifi, Écran');
        $page = $this->client->click($this->client->getCrawler()->filter('a[href="/rooms/'.$room->getId().'"]')->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Atlas');
        self::assertSelectorTextContains('main', 'Vue sur mer');
        self::assertSelectorTextContains('main', '25 places');
        self::assertSame(['Wifi', 'Écran'], $page->filter('main li')->extract(['_text']));
        self::assertSelectorTextContains('main a[href="/login"]', 'Se connecter pour réserver');
    }

    public function testEmptyFieldsAndPreselectedRoom(): void
    {
        $this->client->loginUser($this->account());
        $this->room('Atlas');
        $id = $this->room('Rif')->getId();
        $this->client->request('GET', '/rooms/'.$id);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Aucune description renseignée.');
        self::assertSelectorTextContains('main', 'Aucun équipement renseigné.');
        $this->client->clickLink('Réserver cette salle');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('select option[selected][value="'.$id.'"]');
    }

    public function testInactiveRoomIsNotPublic(): void
    {
        $this->client->request('GET', '/rooms/'.$this->room('Fermée', false)->getId());
        self::assertResponseStatusCodeSame(404);
    }
}
