<?php

namespace App\Tests;

use PHPUnit\Framework\Attributes\DataProvider;

final class HomeTest extends TransactionalWebTestCase
{
    public static function sessions(): iterable
    {
        yield 'visiteur' => [null];
        yield 'utilisateur' => [false];
        yield 'administrateur' => [true];
    }

    #[DataProvider('sessions')]
    public function testPresentationAndNavigation(?bool $admin): void
    {
        if (null !== $admin) {
            $this->client->loginUser($this->account($admin));
        }
        $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main h1', 'Trouvez une salle libre');
        self::assertSelectorTextContains('.accueil-texte', 'transmet votre demande à un administrateur');
        self::assertSelectorTextContains('nav a[href="/rooms"]', 'Salles');
        self::assertSelectorTextContains('main a[href="/rooms"]', 'Voir les salles');
        self::assertSelectorCount((int) (null === $admin), 'main a[href="/login"]');
        if (null === $admin) {
            self::assertSelectorTextContains('main a[href="/login"]', 'Se connecter');
        }
        self::assertSelectorCount((int) (null === $admin), 'nav a[href="/login"]');
        self::assertSelectorCount((int) (null === $admin), 'nav a[href="/register"]');
        self::assertSelectorCount((int) (null !== $admin), 'nav a[href="/reservations"]');
        self::assertSelectorCount((int) $admin, 'nav a[href="/admin"]');
    }
}
