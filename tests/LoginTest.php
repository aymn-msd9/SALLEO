<?php

namespace App\Tests;

final class LoginTest extends TransactionalWebTestCase
{
    private function login(string $password): void
    {
        $user = $this->account(password: 'Correct-test-123');
        $this->client->request('GET', '/login');
        self::assertResponseIsSuccessful();
        $this->client->submitForm('Se connecter', [
            '_username' => $user->getEmail(),
            '_password' => $password,
        ], 'POST', self::ORIGIN);
    }

    public function testLoginAndLogoutEndTheAuthenticatedSession(): void
    {
        $this->login('Correct-test-123');
        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertSelectorTextContains('nav', 'Alice Test');
        $this->client->clickLink('Mes réservations');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Mes réservations');
        self::assertSelectorExists('nav form[action="/logout"][method="post"] input[name="_csrf_token"]');
        $this->client->submitForm('Se déconnecter', [], 'POST', self::ORIGIN);
        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertSelectorNotExists('nav a[href="/reservations"]');
        $this->client->request('GET', '/reservations');
        self::assertResponseRedirects('http://localhost/login');
    }

    public function testAuthenticatedLoginPageOnlyOffersCsrfProtectedPostLogout(): void
    {
        $user = $this->account();
        $this->client->loginUser($user);
        $this->client->request('GET', '/login');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.alert-info', $user->getEmail());
        self::assertSelectorNotExists('a[href="/logout"]');
        self::assertSelectorExists('form[action="/logout"][method="post"] input[name="_csrf_token"]');

        $this->client->submitForm('Se déconnecter', [], 'POST', self::ORIGIN);
        self::assertResponseRedirects();
        $this->client->request('GET', '/reservations');
        self::assertResponseRedirects('http://localhost/login');
    }

    public function testInvalidLogoutRequestsPreserveSession(): void
    {
        $this->client->loginUser($this->account());
        $this->client->request('GET', '/logout');
        self::assertResponseStatusCodeSame(405);
        foreach ([[], ['_csrf_token' => 'invalid']] as $parameters) {
            $this->client->request('POST', '/logout', $parameters, [], self::ORIGIN);
            self::assertResponseStatusCodeSame(403);
            $this->client->request('GET', '/reservations');
            self::assertResponseIsSuccessful();
        }
    }

    public function testWrongPasswordLeavesVisitorUnauthenticated(): void
    {
        $this->login('Incorrect-test-123');
        self::assertResponseRedirects('/login');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'Identifiants invalides');
        $this->client->request('GET', '/reservations');
        self::assertResponseRedirects('http://localhost/login');
    }

    public function testLoginLoadsCsrfControllerAndRejectsInvalidToken(): void
    {
        $client = $this->client;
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
