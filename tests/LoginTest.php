<?php

namespace App\Tests;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class LoginTest extends WebTestCase
{
    public function testLoginLoadsCsrfControllerAndRejectsInvalidToken(): void
    {
        $client = self::createClient();
        $client->request('GET', '/login');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form input[name="_csrf_token"][data-controller~="csrf-protection"]');

        $client->request('POST', '/login', [
            '_username' => 'login@example.test',
            '_password' => 'invalid',
            '_csrf_token' => 'invalid',
        ], [], ['HTTP_ORIGIN' => 'http://localhost']);
        self::assertResponseRedirects('/login');
        $client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'Jeton CSRF invalide');
    }
}
