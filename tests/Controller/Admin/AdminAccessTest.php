<?php

namespace App\Tests\Controller\Admin;

use App\Entity\User;
use App\Enum\UserRole;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Accès au back-office (/admin) selon le rôle. Les comptes sont créés dans le test
 * (base de test vide) et disparaissent à la fin grâce au rollback de dama/doctrine-test-bundle.
 */
final class AdminAccessTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    public function testAnonymousVisitorIsRedirectedToLoginForm(): void
    {
        $this->client->request('GET', '/admin');

        self::assertResponseRedirects('/login');
    }

    public function testMemberCannotAccessAdmin(): void
    {
        $this->client->loginUser($this->createUser('adherent@test.ma', UserRole::MEMBER));

        $this->client->request('GET', '/admin');

        self::assertResponseStatusCodeSame(403);
        // Page 403 conviviale, en français, avec des liens de sortie.
        self::assertSelectorTextContains('h1', 'Accès refusé');
        self::assertSelectorTextContains('body', 'Le back-office est accessible aux bibliothécaires uniquement.');
        self::assertSelectorExists('a[href="/catalogue"]');
    }

    public function testMemberCannotAccessAnAdminCrudPageDirectly(): void
    {
        $this->client->loginUser($this->createUser('adherent@test.ma', UserRole::MEMBER));

        $this->client->request('GET', '/admin/member');

        self::assertResponseStatusCodeSame(403);
    }

    #[DataProvider('staffRoles')]
    public function testStaffCanAccessAdmin(UserRole $role): void
    {
        $this->client->loginUser($this->createUser('staff@test.ma', $role));

        $this->client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Prêts en cours');
    }

    /** @return iterable<string, array{UserRole}> */
    public static function staffRoles(): iterable
    {
        yield 'bibliothécaire' => [UserRole::LIBRARIAN];
        yield 'administrateur' => [UserRole::ADMIN];
    }

    /** Le vrai formulaire de connexion, de bout en bout (pas de loginUser()). */
    public function testLibrarianCanLogInThroughTheFormAndReachAdmin(): void
    {
        $this->createUser('biblio@test.ma', UserRole::LIBRARIAN, 'secret123');

        $this->client->request('GET', '/login');
        $this->client->submitForm('Se connecter', ['email' => 'biblio@test.ma', 'password' => 'secret123'],
            serverParameters: ['HTTP_ORIGIN' => 'http://localhost']); // CSRF sans état : vérification de l'origine
        $this->client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
    }

    public function testWrongPasswordIsRejected(): void
    {
        $this->createUser('biblio@test.ma', UserRole::LIBRARIAN, 'secret123');

        $this->client->request('GET', '/login');
        $this->client->submitForm('Se connecter', ['email' => 'biblio@test.ma', 'password' => 'mauvais'],
            serverParameters: ['HTTP_ORIGIN' => 'http://localhost']);
        $this->client->followRedirect();

        self::assertSelectorExists('.alert-danger');
        $this->client->request('GET', '/admin');
        self::assertResponseRedirects('/login');
    }

    /** La circulation ne se modifie pas depuis le back-office : pas d'action « Créer » ni « Modifier ». */
    #[DataProvider('readOnlyCruds')]
    public function testCirculationIsReadOnly(string $crud): void
    {
        $this->client->loginUser($this->createUser('admin@test.ma', UserRole::ADMIN));

        $this->client->request('GET', "/admin/$crud");
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('a.action-new');

        $this->client->request('GET', "/admin/$crud/new");
        self::assertResponseStatusCodeSame(403);
    }

    /** @return iterable<string, array{string}> */
    public static function readOnlyCruds(): iterable
    {
        foreach (['loan', 'reservation', 'transfer', 'penalty'] as $crud) {
            yield $crud => [$crud];
        }
    }

    /** Les formules fixent les règles de prêt : un bibliothécaire les consulte, seul l'administrateur les crée. */
    public function testOnlyAdminCanCreateAPlan(): void
    {
        $this->client->loginUser($this->createUser('biblio@test.ma', UserRole::LIBRARIAN));
        $this->client->request('GET', '/admin/membership-plan/new');
        self::assertResponseStatusCodeSame(403);

        $this->client->loginUser($this->createUser('admin@test.ma', UserRole::ADMIN));
        $this->client->request('GET', '/admin/membership-plan/new');
        self::assertResponseIsSuccessful();
    }

    private function createUser(string $email, UserRole $role, string $plainPassword = 'demo1234'): User
    {
        $container = static::getContainer();
        $user = (new User())->setEmail($email)->setRoles([$role->value]);
        $user->setPassword($container->get('security.user_password_hasher')->hashPassword($user, $plainPassword));
        $em = $container->get(EntityManagerInterface::class);
        $em->persist($user);
        $em->flush();

        return $user;
    }
}
