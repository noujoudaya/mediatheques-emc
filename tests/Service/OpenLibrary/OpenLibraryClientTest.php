<?php

namespace App\Tests\Service\OpenLibrary;

use App\Exception\BusinessRuleException;
use App\Service\OpenLibrary\OpenLibraryClient;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class OpenLibraryClientTest extends TestCase
{
    public function testUneReponseCompleteEstTransformeeEnNotice(): void
    {
        $client = new OpenLibraryClient(OpenLibraryResponses::client(OpenLibraryResponses::COMPLETE, $urls));

        $book = $client->findByIsbn('9782070360024');

        self::assertSame('https://openlibrary.org/api/books?bibkeys=ISBN:9782070360024&format=json&jscmd=data', $urls[0]);
        self::assertSame('L’étranger', $book->title);
        self::assertSame(['Albert Camus'], $book->authors);
        self::assertSame('Gallimard', $book->publisher);
        self::assertSame(1972, $book->year);
        self::assertSame('https://covers.openlibrary.org/b/id/1-L.jpg', $book->coverUrl);
        self::assertSame('OL58676659M', $book->olid);
        self::assertTrue($book->isComplete());
    }

    public function testUneReponseIncompleteListeLesChampsManquants(): void
    {
        $client = new OpenLibraryClient(OpenLibraryResponses::client(OpenLibraryResponses::INCOMPLETE));

        $book = $client->findByIsbn('9780000000002');

        self::assertSame(['auteurs', 'couverture'], $book->missingFields());
        self::assertSame(1985, $book->year);
    }

    public function testUnIsbnInconnuRenvoieNull(): void
    {
        $client = new OpenLibraryClient(OpenLibraryResponses::client([])); // Open Library répond « {} »

        self::assertNull($client->findByIsbn('9782070360024'));
    }

    public function testUnePanneDOpenLibraryDonneUnMessageFrancais(): void
    {
        $client = new OpenLibraryClient(new MockHttpClient(new MockResponse('', ['http_code' => 503])));

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('Open Library ne répond pas');
        $client->findByIsbn('9782070360024');
    }
}
