<?php

namespace App\Service\OpenLibrary;

use App\Exception\BusinessRuleException;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Interroge l'API Books d'Open Library (GET /api/books?bibkeys=ISBN:…&format=json&jscmd=data) :
 * une seule requête renvoie titre, auteurs, éditeurs, date et couverture. Un ISBN inconnu renvoie « {} ».
 */
final class OpenLibraryClient
{
    public function __construct(private readonly HttpClientInterface $openLibraryClient)
    {
    }

    /** @return BookData|null null si Open Library ne connaît pas cet ISBN (ou n'en donne pas le titre) */
    public function findByIsbn(string $isbn13): ?BookData
    {
        $key = 'ISBN:'.$isbn13;

        try {
            $payload = $this->openLibraryClient->request('GET', '/api/books', [
                'query' => ['bibkeys' => $key, 'format' => 'json', 'jscmd' => 'data'],
            ])->toArray();
        } catch (ExceptionInterface) {
            throw new BusinessRuleException('Open Library ne répond pas pour le moment. Réessayez dans quelques minutes.');
        }

        $book = $payload[$key] ?? null;
        $title = trim((string) ($book['title'] ?? ''));
        if (!\is_array($book) || '' === $title) {
            return null;
        }

        return new BookData(
            isbn: $isbn13,
            title: $title,
            authors: array_values(array_filter(array_map(
                static fn (array $author): string => trim((string) ($author['name'] ?? '')),
                $book['authors'] ?? [],
            ))),
            publisher: self::nonEmpty($book['publishers'][0]['name'] ?? null),
            year: self::year($book['publish_date'] ?? null),
            coverUrl: self::nonEmpty($book['cover']['large'] ?? $book['cover']['medium'] ?? null),
            olid: preg_match('#^/books/(OL\w+)$#', (string) ($book['key'] ?? ''), $m) ? $m[1] : null,
        );
    }

    /** Les dates Open Library sont libres (« 1972 », « 07-01-1972 », « March 2005 ») : on garde l'année. */
    private static function year(mixed $publishDate): ?int
    {
        return preg_match('/\b(1[4-9]\d\d|20\d\d)\b/', (string) $publishDate, $m) ? (int) $m[1] : null;
    }

    private static function nonEmpty(mixed $value): ?string
    {
        $value = trim((string) $value);

        return '' === $value ? null : mb_substr($value, 0, 255);
    }
}
