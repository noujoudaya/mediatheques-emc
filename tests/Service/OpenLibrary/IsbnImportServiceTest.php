<?php

namespace App\Tests\Service\OpenLibrary;

use App\Entity\Edition;
use App\Entity\Work;
use App\Entity\Contributor;
use App\Enum\EditionDataStatus;
use App\Enum\WorkType;
use App\Exception\BusinessRuleException;
use App\Service\OpenLibrary\IsbnImportService;
use App\Service\OpenLibrary\OpenLibraryClient;
use App\Service\Transaction;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/** Import à l'unité, sur la base de test (rollback par test) et avec Open Library simulé. */
final class IsbnImportServiceTest extends KernelTestCase
{
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
    }

    public function testUneNoticeCompleteCreeUneFicheComplete(): void
    {
        $edition = $this->service(OpenLibraryResponses::COMPLETE)->create('978-2-07-036002-4');

        $this->em->clear();
        $saved = $this->em->getRepository(Edition::class)->findOneBy(['isbn' => '9782070360024']);
        self::assertSame($edition->getId(), $saved->getId());
        self::assertSame(EditionDataStatus::COMPLETE, $saved->getDataStatus());
        self::assertSame('L’étranger', $saved->getWork()->getTitle());
        self::assertSame('Albert Camus', $saved->getWork()->getAuthorsLabel());
        self::assertSame('Gallimard', $saved->getPublisher());
        self::assertSame(1972, $saved->getYear());
        self::assertSame('OL58676659M', $saved->getOlid());
    }

    public function testUneNoticeIncompleteCreeUneFicheAVerifier(): void
    {
        $edition = $this->service(OpenLibraryResponses::INCOMPLETE)->create('9780000000002');

        self::assertSame(EditionDataStatus::TO_REVIEW, $edition->getDataStatus());
        self::assertNull($edition->getCoverUrl());
    }

    public function testUnIsbnIntrouvableNeCreeRien(): void
    {
        $this->expectExceptionObject(new BusinessRuleException('Aucune notice trouvée sur Open Library pour l\'ISBN 9782070360024.'));

        try {
            $this->service([])->create('9782070360024');
        } finally {
            self::assertSame(0, $this->em->getRepository(Edition::class)->count([]));
        }
    }

    public function testUnIsbnInvalideEstRefuseSansInterrogerOpenLibrary(): void
    {
        $service = $this->service(OpenLibraryResponses::COMPLETE, $urls);

        try {
            $service->preview('9782070360025');
            self::fail('Un ISBN à la clé fausse doit être refusé.');
        } catch (BusinessRuleException $e) {
            self::assertStringContainsString('n\'est pas un ISBN valide', $e->getMessage());
        }
        self::assertSame([], $urls);
    }

    public function testUnDoublonMontreLesEcartsEtNeCreeRien(): void
    {
        $camus = (new Contributor())->setFullName('Albert Camus');
        $work = (new Work())->setTitle('L’étranger')->setType(WorkType::BOOK);
        $work->addContribution((new \App\Entity\WorkContribution())->setContributor($camus)->setRole(\App\Enum\WorkRole::AUTHOR));
        $existing = (new Edition())->setWork($work)->setIsbn('9782070360024')->setPublisher('Folio')->setYear(1972);
        $this->em->persist($camus);
        $this->em->persist($work);
        $this->em->persist($existing);
        $this->em->flush();

        $service = $this->service(OpenLibraryResponses::COMPLETE);
        $preview = $service->preview('2070360024'); // même livre, saisi en ISBN-10

        self::assertTrue($preview->isDuplicate());
        self::assertSame(['Éditeur' => ['catalogue' => 'Folio', 'openLibrary' => 'Gallimard']], $preview->differences);

        $this->expectExceptionMessage('déjà au catalogue : aucune fiche créée');
        try {
            $service->create('2070360024');
        } finally {
            self::assertSame(1, $this->em->getRepository(Edition::class)->count([]));
        }
    }

    public function testUneNouvelleEditionSeRattacheALOeuvreExistante(): void
    {
        $camus = (new Contributor())->setFullName('Albert Camus');
        $work = (new Work())->setTitle('L’étranger')->setType(WorkType::BOOK);
        $work->addContribution((new \App\Entity\WorkContribution())->setContributor($camus)->setRole(\App\Enum\WorkRole::AUTHOR));
        $this->em->persist($camus);
        $this->em->persist($work);
        $this->em->flush();

        $edition = $this->service(OpenLibraryResponses::COMPLETE)->create('9782070360024');

        self::assertSame($work->getId(), $edition->getWork()->getId());
        self::assertSame(1, $this->em->getRepository(Contributor::class)->count([]));
    }

    /** @param array<mixed> $payload */
    private function service(array $payload, ?array &$urls = null): IsbnImportService
    {
        return new IsbnImportService(
            new OpenLibraryClient(OpenLibraryResponses::client($payload, $urls)),
            $this->em->getRepository(Edition::class),
            $this->em->getRepository(Work::class),
            $this->em->getRepository(Contributor::class),
            $this->em,
            new Transaction($this->em),
        );
    }
}
