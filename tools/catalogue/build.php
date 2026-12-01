<?php

/*
 * Construit le jeu de données du catalogue de démonstration à partir d'Open Library.
 *
 * Usage (une seule fois, résultat versionné) :
 *   docker compose exec php php tools/catalogue/build.php
 *
 * Entrée  : tools/catalogue/works.php (œuvres choisies à la main)
 * Sortie  : src/DataFixtures/data/catalogue.json (lu par les fixtures, sans réseau)
 *
 * Pour chaque œuvre : recherche de l'œuvre Open Library, lecture de ses éditions,
 * élimination du bruit (auto-édition, éditeur inconnu, ISBN invalide), puis choix
 * des meilleures éditions : jusqu'à 6 en français, 2 en anglais et 1 par autre langue retenue.
 */

const USER_AGENT = 'mediatheques-emc-dataset/1.0';
const MAX_FRENCH = 6;
const MAX_OTHER_PER_LANG = ['eng' => 2]; // 1 par défaut
const MAX_PAGES = 3; // 3 × 200 éditions par œuvre au plus
const JUNK_PUBLISHER = '/independently|not identified|createspace|lulu|unknown|s\.n\.|kdp|amazon|books on demand|blurb|wentworth|forgotten books|hansebooks|kessinger|nabu|fb &|bibliobazaar|digireads|lightning source/i';
const KNOWN_PUBLISHER = '/gallimard|folio|seuil|points|pocket|livre de poche|lgf|flammarion|grasset|actes sud|j\'ai lu|denoël|denoel|albin michel|stock|minuit|hachette|casterman|dargaud|albert ren|l\'association|allary|glénat|glenat|dupuis|le fennec|croisée des chemins|eddif|penguin|vintage|bloomsbury|harper|scholastic|random house|anchor|oxford|saqi|dar al|al-adab|sindbad|pantheon|heinemann|knopf|editions de l\'aube|pocket jeunesse|belin|garnier|robert laffont|plon|julliard|mercure|denoel|futuropolis|delcourt|delcourt|rivages/i';
// Éditeurs français : sert à deviner la langue quand Open Library ne la renseigne pas.
const FRENCH_PUBLISHER = '/gallimard|folio|seuil|points|pocket|livre de poche|lgf|flammarion|grasset|actes sud|j\'ai lu|denoël|denoel|albin michel|stock|minuit|hachette|casterman|dargaud|albert ren|l\'association|allary|glénat|glenat|dupuis|le fennec|croisée des chemins|eddif|belin|garnier|robert laffont|plon|julliard|mercure de france|futuropolis|delcourt|rivages|éditions|editions|librairie/i';
const LANG_MAP = ['fre' => 'fr', 'ara' => 'ar', 'eng' => 'en', 'spa' => 'es', 'por' => 'pt', 'ger' => 'de', 'ita' => 'it', 'jpn' => 'ja', 'rus' => 'ru'];

function fetchJson(string $url): ?array
{
    $ctx = stream_context_create(['http' => ['header' => 'User-Agent: '.USER_AGENT."\r\n", 'timeout' => 30, 'ignore_errors' => true]]);
    for ($try = 1; $try <= 3; ++$try) {
        usleep(300_000); // politesse envers l'API
        $body = @file_get_contents($url, false, $ctx);
        // Après une redirection (302), le dernier statut est celui de la réponse finale.
        $statusLines = preg_grep('#^HTTP/#', $http_response_header ?? []);
        $status = $statusLines ? (int) explode(' ', end($statusLines))[1] : 0;
        if (200 === $status && false !== $body) {
            return json_decode($body, true);
        }
        if (404 === $status) {
            return null;
        }
        sleep($try * 2);
    }
    fwrite(STDERR, "ÉCHEC $url\n");

    return null;
}

function fold(string $s): string
{
    return strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) ?: $s);
}

function isbn10to13(string $isbn10): string
{
    $core = '978'.substr($isbn10, 0, 9);

    return $core.isbn13CheckDigit($core);
}

function isbn13CheckDigit(string $first12): int
{
    $sum = 0;
    for ($i = 0; $i < 12; ++$i) {
        $sum += (int) $first12[$i] * (0 === $i % 2 ? 1 : 3);
    }

    return (10 - $sum % 10) % 10;
}

function normalizeIsbn(array $edition): ?string
{
    $raw = $edition['isbn_13'][0] ?? null;
    if (null === $raw && isset($edition['isbn_10'][0])) {
        $ten = strtoupper(preg_replace('/[^0-9Xx]/', '', $edition['isbn_10'][0]));
        $raw = 10 === strlen($ten) ? isbn10to13($ten) : null;
    }
    $isbn = null !== $raw ? preg_replace('/\D/', '', $raw) : null;
    if (null === $isbn || 13 !== strlen($isbn) || !str_starts_with($isbn, '978') && !str_starts_with($isbn, '979')) {
        return null;
    }
    if (str_starts_with($isbn, '9798')) {
        return null; // préfixe Amazon KDP : auto-édition
    }

    return isbn13CheckDigit(substr($isbn, 0, 12)) === (int) $isbn[12] ? $isbn : null;
}

/** @return list<string> */
function peopleWithRole(array $edition, string $rolePattern, string $byPattern): array
{
    $names = [];
    foreach (array_merge($edition['contributors'] ?? [], $edition['contributions'] ?? []) as $c) {
        if (is_array($c) && preg_match($rolePattern, $c['role'] ?? '') && !empty($c['name'])) {
            $names[] = trim($c['name']);
        } elseif (is_string($c) && preg_match($rolePattern, $c) && preg_match('/^(.+?)\s*\(/', $c, $m)) {
            $names[] = trim($m[1]);
        }
    }
    if (!$names && !empty($edition['by_statement']) && preg_match($byPattern, $edition['by_statement'], $m)) {
        $names = preg_split('/\s+(?:et|and|&)\s+|,\s*/u', trim($m[1], " .;]"));
    }

    return array_values(array_filter(array_map('trim', $names), fn ($n) => '' !== $n && mb_strlen($n) <= 60 && !preg_match('/\d/', $n)));
}

/** Nettoyage d'affichage : MAJUSCULES → Casse Titre, point parasite après un mot, suffixe « (FR) ». */
function tidy(?string $s): ?string
{
    if (null === $s) {
        return null;
    }
    $s = trim(preg_replace(['/\s*\((?:FR|fr)\)$/', '/(\p{L}{2,})\.\s/u'], ['', '$1 '], $s));

    return $s === mb_strtoupper($s) ? mb_convert_case(mb_strtolower($s), MB_CASE_TITLE) : $s;
}

$works = require __DIR__.'/works.php';
$out = [];
$seenIsbn = [];

foreach ($works as $w) {
    $entry = [
        'title' => $w['title'], 'type' => $w['type'], 'authors' => $w['authors'],
        'summary' => $w['summary'], 'popularity' => $w['popularity'], 'olWork' => null, 'editions' => [],
    ];

    if (isset($w['dvd'])) {
        foreach ($w['dvd'] as $d) {
            $entry['editions'][] = ['isbn' => null, 'publisher' => $d['publisher'], 'year' => $d['year'], 'language' => $d['language'],
                'coverUrl' => null, 'olid' => null, 'translators' => [], 'illustrators' => []];
        }
        $out[] = $entry;
        printf("%-45s DVD  %d édition(s)\n", mb_substr($w['title'], 0, 45), count($entry['editions']));
        continue;
    }

    // 1. Les œuvres Open Library : la plus fournie du bon auteur, plus ses doublons
    //    (Open Library a souvent plusieurs fiches pour la même œuvre).
    if (isset($w['olWorks'])) {
        $docs = array_map(fn ($k) => ['key' => $k, 'title' => fetchJson("https://openlibrary.org$k.json")['title'] ?? $k], $w['olWorks']);
    } else {
        $q = http_build_query(['title' => $w['search']['title'], 'author' => $w['search']['author'], 'fields' => 'key,title,author_name,edition_count', 'limit' => 10]);
        $docs = fetchJson("https://openlibrary.org/search.json?$q")['docs'] ?? [];
        $authorToken = fold(explode(' ', $w['search']['author'])[0]);
        $docs = array_filter($docs, fn ($d) => str_contains(fold(implode(' ', $d['author_name'] ?? [])), $authorToken));
        usort($docs, fn ($a, $b) => ($b['edition_count'] ?? 0) <=> ($a['edition_count'] ?? 0));
        // Doublons : titre quasi identique au titre recherché (≥ 85 % de similarité), 3 fiches au plus.
        $docs = array_slice(array_values(array_filter($docs, function ($d) use ($w) {
            similar_text(fold($d['title']), fold($w['search']['title']), $pct);

            return $pct >= 85;
        })), 0, 3);
    }
    $doc = $docs[0] ?? null;
    if (null === $doc) {
        printf("%-45s !! ŒUVRE INTROUVABLE\n", mb_substr($w['title'], 0, 45));
        continue;
    }
    $entry['olWork'] = $doc['key'];
    $workKeys = array_column($docs, 'key');

    // 2. Leurs éditions, filtrées puis notées.
    $candidates = [];
    foreach ($workKeys as $workKey) for ($page = 0; $page < MAX_PAGES; ++$page) {
        $data = fetchJson('https://openlibrary.org'.$workKey.'/editions.json?limit=200&offset='.($page * 200));
        foreach ($data['entries'] ?? [] as $e) {
            $publisher = trim($e['publishers'][0] ?? '', " \t[]:;,.");
            $lang = basename($e['languages'][0]['key'] ?? '');
            if ('' === $lang && preg_match(FRENCH_PUBLISHER, $publisher)) {
                $lang = 'fre'; // langue absente, éditeur français : on suppose une édition française
            }
            $rank = array_search($lang, $w['langs'], true);
            $isbn = normalizeIsbn($e);
            if (false === $rank || null === $isbn || '' === $publisher || preg_match(JUNK_PUBLISHER, $publisher)) {
                continue;
            }
            preg_match('/\b(1[5-9]\d\d|20[0-2]\d)\b/', $e['publish_date'] ?? '', $y);
            $score = (count($w['langs']) - $rank) * 10
                + (preg_match(KNOWN_PUBLISHER, $publisher) ? 15 : 0)
                + (!empty($e['covers'][0]) && $e['covers'][0] > 0 ? 10 : 0)
                + (isset($y[1]) ? 5 : 0);
            $candidates[] = ['score' => $score, 'lang' => $lang, 'edition' => [
                'isbn' => $isbn,
                'publisher' => mb_substr($publisher, 0, 255),
                'year' => isset($y[1]) ? (int) $y[1] : null,
                'language' => LANG_MAP[$lang] ?? $lang,
                'coverUrl' => !empty($e['covers'][0]) && $e['covers'][0] > 0 ? 'https://covers.openlibrary.org/b/id/'.$e['covers'][0].'-M.jpg' : null,
                'olid' => basename($e['key']),
                'translators' => $w['translators'][$lang] ?? peopleWithRole($e, '/transl|tradu/i', '/(?:tradu\w*|translated)[^;]*?\b(?:par|by)\s+([^;\]]+)/iu'),
                'illustrators' => array_values(array_unique(array_merge($w['illustrators'] ?? [], peopleWithRole($e, '/illustr/i', '/illustr\w*[^;]*?\b(?:par|by)\s+([^;\]]+)/iu')))),
            ]];
        }
        if (count($data['entries'] ?? []) < 200) {
            break;
        }
    }
    usort($candidates, fn ($a, $b) => $b['score'] <=> $a['score']);

    // 3. Sélection avec quotas par langue, ISBN uniques sur tout le catalogue.
    $perLang = [];
    foreach ($candidates as $c) {
        $max = 'fre' === $c['lang'] ? MAX_FRENCH : (MAX_OTHER_PER_LANG[$c['lang']] ?? 1);
        if (($perLang[$c['lang']] ?? 0) >= $max || isset($seenIsbn[$c['edition']['isbn']])) {
            continue;
        }
        $perLang[$c['lang']] = ($perLang[$c['lang']] ?? 0) + 1;
        $seenIsbn[$c['edition']['isbn']] = true;
        $entry['editions'][] = $c['edition'];
    }

    // 4. ISBN ajoutés à la main : vérifiés sur Open Library (même œuvre).
    foreach ($w['extra_isbns'] ?? [] as $isbn => $extra) {
        $e = fetchJson("https://openlibrary.org/isbn/$isbn.json");
        $ok = $e && array_intersect($workKeys, array_column($e['works'] ?? [], 'key'));
        printf("    ISBN manuel %s : %s\n", $isbn, $ok ? 'vérifié' : '!! NON RATTACHÉ À CETTE ŒUVRE, ignoré');
        if ($ok && !isset($seenIsbn[$isbn])) {
            $seenIsbn[$isbn] = true;
            preg_match('/\b(1[5-9]\d\d|20[0-2]\d)\b/', $e['publish_date'] ?? '', $y);
            $entry['editions'][] = ['isbn' => (string) $isbn, 'publisher' => $e['publishers'][0] ?? null, 'year' => isset($y[1]) ? (int) $y[1] : null,
                'language' => LANG_MAP[basename($e['languages'][0]['key'] ?? 'eng')] ?? 'en',
                'coverUrl' => !empty($e['covers'][0]) ? 'https://covers.openlibrary.org/b/id/'.$e['covers'][0].'-M.jpg' : null,
                'olid' => basename($e['key']), 'translators' => [], 'illustrators' => $extra['illustrators'] ?? []];
        }
    }

    $out[] = $entry;
    printf("%-45s %-20s %s | %d éd. %s\n", mb_substr($w['title'], 0, 45), implode(',', $workKeys), mb_substr($doc['title'], 0, 30),
        count($entry['editions']), json_encode(array_count_values(array_column($entry['editions'], 'language'))));
}

foreach ($out as &$work) {
    foreach ($work['editions'] as &$ed) {
        $ed['publisher'] = tidy($ed['publisher']);
        $ed['translators'] = array_map('tidy', $ed['translators']);
        $ed['illustrators'] = array_map('tidy', $ed['illustrators']);
    }
}
unset($work, $ed);

$target = dirname(__DIR__, 2).'/src/DataFixtures/data/catalogue.json';
@mkdir(dirname($target), 0775, true);
file_put_contents($target, json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
printf("\n%d œuvres, %d éditions → %s\n", count($out), array_sum(array_map(fn ($e) => count($e['editions']), $out)), $target);
