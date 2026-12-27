<?php

namespace App\Tests;

use App\Entity\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class RegistrationTest extends TransactionalWebTestCase
{
    private function submitRegistration(array $changes = []): void
    {
        $page = $this->client->request('GET', '/register');
        self::assertResponseIsSuccessful();
        $data = $page->selectButton('Créer mon compte')->form([
            'registration_form[prenom]' => 'Lina',
            'registration_form[nom]' => 'Test',
            'registration_form[email]' => 'lina@example.test',
            'registration_form[plainPassword][first]' => 'Demo-test-123',
            'registration_form[plainPassword][second]' => 'Demo-test-123',
        ])->getPhpValues();
        $this->client->request('POST', '/register', [
            'registration_form' => array_replace_recursive($data['registration_form'], $changes),
        ], [], self::ORIGIN);
    }

    public function testRegistrationStoresHashedPasswordAndOnlyUserRole(): void
    {
        $this->submitRegistration();
        self::assertResponseRedirects('/login');
        $this->em->clear();
        $user = $this->em->getRepository(User::class)->findOneBy(['email' => 'lina@example.test']);
        self::assertNotNull($user);
        self::assertSame('Lina', $user->getPrenom());
        self::assertSame('Test', $user->getNom());
        self::assertSame(['ROLE_USER'], $user->getRoles());
        self::assertNotSame('Demo-test-123', $user->getPassword());
        self::assertTrue(self::getContainer()->get(UserPasswordHasherInterface::class)
            ->isPasswordValid($user, 'Demo-test-123'));
    }

    public function testDuplicateEmailIsRejectedWithoutChangingExistingAccount(): void
    {
        $user = $this->account();
        $this->submitRegistration(['email' => $user->getEmail()]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Un compte existe déjà avec cette adresse e-mail.');
        self::assertSame(['Alice'], $this->db->fetchFirstColumn('SELECT prenom FROM users WHERE email = ?', [$user->getEmail()]));
    }

    public static function invalidData(): iterable
    {
        yield 'prénom obligatoire' => [['prenom' => '']];
        yield 'nom obligatoire' => [['nom' => '']];
        yield 'adresse obligatoire' => [['email' => '']];
        yield 'adresse incorrecte' => [['email' => 'incorrect']];
        yield 'mot de passe trop court' => [['plainPassword' => ['first' => 'court', 'second' => 'court']]];
        yield 'confirmation différente' => [['plainPassword' => ['second' => 'Autre-test-123']]];
        yield 'rôle injecté' => [['roles' => ['ROLE_ADMIN']]];
        yield 'jeton invalide' => [['_token' => 'invalide']];
    }

    #[DataProvider('invalidData')]
    public function testInvalidRegistrationIsNotSaved(array $changes): void
    {
        $before = $this->db->fetchOne('SELECT COUNT(*) FROM users');
        $this->submitRegistration($changes);
        self::assertResponseStatusCodeSame(422);
        self::assertSame($before, $this->db->fetchOne('SELECT COUNT(*) FROM users'));
    }
}
