<?php

namespace App\Tests\Service\OpenLibrary;

use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/** Réponses Open Library enregistrées (format réel de /api/books?jscmd=data), rejouées par MockHttpClient. */
final class OpenLibraryResponses
{
    public const COMPLETE = [
        'ISBN:9782070360024' => [
            'key' => '/books/OL58676659M',
            'title' => 'L’étranger',
            'authors' => [['url' => 'http://openlibrary.org/authors/OL124171A/Albert_Camus', 'name' => 'Albert Camus']],
            'publishers' => [['name' => 'Gallimard']],
            'publish_date' => '07-01-1972',
            'cover' => [
                'small' => 'https://covers.openlibrary.org/b/id/1-S.jpg',
                'medium' => 'https://covers.openlibrary.org/b/id/1-M.jpg',
                'large' => 'https://covers.openlibrary.org/b/id/1-L.jpg',
            ],
        ],
    ];

    /** Notice réelle d'Open Library sans auteur ni couverture. */
    public const INCOMPLETE = [
        'ISBN:9780000000002' => [
            'key' => '/books/OL43684247M',
            'title' => 'The three voices of poetry',
            'publishers' => [['name' => 'Deutscher Grenzverein']],
            'publish_date' => '1985',
        ],
    ];

    /** @param array<mixed> $payload */
    public static function client(array $payload, ?array &$requestedUrls = null): MockHttpClient
    {
        $requestedUrls = [];

        return new MockHttpClient(static function (string $method, string $url) use ($payload, &$requestedUrls): MockResponse {
            $requestedUrls[] = $url;

            return new MockResponse(json_encode($payload));
        }, 'https://openlibrary.org');
    }
}
