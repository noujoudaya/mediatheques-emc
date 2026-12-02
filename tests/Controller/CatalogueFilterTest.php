<?php

namespace App\Tests\Controller;

use App\Entity\Edition;
use App\Entity\Work;
use App\Enum\WorkType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Le filtre « type » du formulaire de recherche est bien envoyé et appliqué. */
final class CatalogueFilterTest extends WebTestCase
{
    public function testLeFiltreTypeEstEnvoyeEtApplique(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        foreach (['Camus, le livre' => WorkType::BOOK, 'Camus, le film' => WorkType::DVD] as $title => $type) {
            $work = (new Work())->setTitle($title)->setType($type);
            $em->persist($work);
            $em->persist((new Edition())->setWork($work));
        }
        $em->flush();

        $client->request('GET', '/catalogue');
        $client->submitForm('Rechercher', ['type' => 'DVD', 'q' => 'camus'], 'GET');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('type=DVD', $client->getRequest()->getUri());
        self::assertSelectorExists('#type option[value="DVD"][selected]');
        self::assertSelectorTextContains('main', 'Camus, le film');
        self::assertSelectorTextNotContains('main', 'Camus, le livre');
    }
}
