<?php

namespace App\Tests\Controller\Admin;

use App\Entity\Member;
use App\Entity\MembershipPlan;
use App\Entity\Site;
use App\Entity\User;
use App\Enum\UserRole;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Saisie dans le back-office : ce qui est modifiable, et ce qui ne l'est pas. */
final class AdminFormsTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $librarian = (new User())->setEmail('biblio@test.ma')->setRoles([UserRole::LIBRARIAN->value])->setPassword('x');
        $this->em->persist($librarian);
        $this->em->flush();
        $this->client->loginUser($librarian);
    }

    /** Créer un adhérent crée aussi son compte de connexion (ROLE_MEMBER), avec l'e-mail saisi. */
    public function testCreatingAMemberAlsoCreatesItsUserAccount(): void
    {
        $site = (new Site())->setName('Site test')->setAddress('Agadir');
        $plan = (new MembershipPlan())->setName('Formule test');
        $this->em->persist($site);
        $this->em->persist($plan);
        $this->em->flush();

        $this->client->request('GET', '/admin/member/new');
        $this->client->submitForm('Créer', [
            'Member[cardNumber]' => 'TAL-99999',
            'Member[lastName]' => 'Amrani',
            'Member[firstName]' => 'Youssef',
            'Member[user_email]' => 'youssef.amrani@example.org',
            'Member[plan]' => (string) $plan->getId(),
            'Member[homeSite]' => (string) $site->getId(),
        ]);

        self::assertResponseRedirects();
        $member = $this->em->getRepository(Member::class)->findOneBy(['cardNumber' => 'TAL-99999']);
        self::assertNotNull($member);
        self::assertSame('youssef.amrani@example.org', $member->getUser()->getEmail());
        self::assertTrue($member->getUser()->hasRole(UserRole::MEMBER));
    }

    public function testDuplicateEmailIsRejectedWithAFrenchMessage(): void
    {
        $site = (new Site())->setName('Site test')->setAddress('Agadir');
        $plan = (new MembershipPlan())->setName('Formule test');
        $this->em->persist($site);
        $this->em->persist($plan);
        $this->em->flush();

        $this->client->request('GET', '/admin/member/new');
        $this->client->submitForm('Créer', [
            'Member[cardNumber]' => 'TAL-99998',
            'Member[lastName]' => 'Doublon',
            'Member[firstName]' => 'Test',
            'Member[user_email]' => 'biblio@test.ma', // déjà pris par le bibliothécaire
            'Member[plan]' => (string) $plan->getId(),
            'Member[homeSite]' => (string) $site->getId(),
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Un compte existe déjà avec cette adresse e-mail.');
    }

    /** Le statut d'un exemplaire ne se saisit pas : il découle des prêts, retours et transferts. */
    public function testCopyStatusIsNotEditableInTheBackOffice(): void
    {
        $crawler = $this->client->request('GET', '/admin/copy/new');

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('[name="Copy[status]"]'));
        self::assertCount(1, $crawler->filter('[name="Copy[barcode]"]'));
    }
}
