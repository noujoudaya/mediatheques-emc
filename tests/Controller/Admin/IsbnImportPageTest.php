<?php

namespace App\Tests\Controller\Admin;

use App\Entity\Edition;
use App\Entity\User;
use App\Enum\EditionDataStatus;
use App\Enum\UserRole;
use App\Service\OpenLibrary\OpenLibraryClient;
use App\Tests\Service\OpenLibrary\OpenLibraryResponses;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Page « Importer par ISBN » du back-office, de bout en bout, avec Open Library simulé. */
final class IsbnImportPageTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot(); // garde le client HTTP simulé d'une requête à l'autre
    }

    public function testApercuPuisCreationDeLaFiche(): void
    {
        $this->loginAs(UserRole::LIBRARIAN);
        static::getContainer()->set(OpenLibraryClient::class,
            new OpenLibraryClient(OpenLibraryResponses::client(OpenLibraryResponses::INCOMPLETE)));

        $this->client->request('GET', '/admin/import-isbn');
        self::assertResponseIsSuccessful();
        $this->client->submitForm('Aperçu', ['isbn' => '978-0-00-000000-2']);

        self::assertSelectorTextContains('h2', 'The three voices of poetry');
        self::assertSelectorTextContains('.alert-info', 'auteurs, couverture');
        self::assertSame(0, $this->editions()->count([]), 'L\'aperçu ne crée rien.');

        $this->client->submitForm('Créer la fiche');

        self::assertResponseRedirects();
        $edition = $this->editions()->findOneBy(['isbn' => '9780000000002']);
        self::assertSame(EditionDataStatus::TO_REVIEW, $edition->getDataStatus());
    }

    public function testIsbnInvalideAfficheUneErreur(): void
    {
        $this->loginAs(UserRole::LIBRARIAN);

        $this->client->request('GET', '/admin/import-isbn');
        $this->client->submitForm('Aperçu', ['isbn' => '9782070360025']);

        self::assertSelectorTextContains('.alert-danger', 'n\'est pas un ISBN valide');
    }

    public function testUnAdherentNAccedePasALaPage(): void
    {
        $this->loginAs(UserRole::MEMBER);

        $this->client->request('GET', '/admin/import-isbn');

        self::assertResponseStatusCodeSame(403);
    }

    private function loginAs(UserRole $role): void
    {
        $container = static::getContainer();
        $user = (new User())->setEmail('import@test.ma')->setRoles([$role->value])->setPassword('x');
        $em = $container->get(EntityManagerInterface::class);
        $em->persist($user);
        $em->flush();
        $this->client->loginUser($user);
    }

    private function editions(): \Doctrine\ORM\EntityRepository
    {
        return static::getContainer()->get(EntityManagerInterface::class)->getRepository(Edition::class);
    }
}
