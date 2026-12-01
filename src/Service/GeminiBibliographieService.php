<?php

namespace App\Service;

use Psr\Cache\CacheItemInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class GeminiBibliographieService
{
    private const GEMINI_MODELS = [
        'gemini-3.5-flash-lite',
        'gemini-3.8-flash',
    ];

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly CacheInterface $cache,
        private readonly string $geminiApiKey,
    ) {}

    /**
     * @return array<int, array{titre: string, annee: ?int, isbn: ?string, couvertureUrl: ?string, source: string}>
     */
    public function fetchBibliographieEnrichie(string $nomAuteur): array
    {
        $nomAuteur = trim($nomAuteur);
        if ($nomAuteur === '' || trim($this->geminiApiKey) === '') {
            return [];
        }

        $titresGemini = $this->fetchTitresDepuisGemini($nomAuteur);
        if ($titresGemini === []) {
            return [];
        }

        $resultats = [];
        foreach ($titresGemini as $item) {
            $titre = trim((string) ($item['titre'] ?? ''));
            if ($titre === '' || !preg_match('/\p{Latin}/u', $titre)) {
                continue;
            }

            $annee = isset($item['annee']) && is_int($item['annee']) ? $item['annee'] : null;

            $gb = $this->enrichirViaGoogleBooks($titre, $nomAuteur);
            $ol = ($gb === null || $gb['couvertureUrl'] === null || $gb['isbn'] === null)
                ? $this->enrichirViaOpenLibrary($titre, $nomAuteur)
                : null;

            $isbn = $gb['isbn'] ?? $ol['isbn'] ?? null;
            $couvertureUrl = $this->resolveBestCoverUrl(
                $titre,
                $nomAuteur,
                $isbn,
                $gb['couvertureUrl'] ?? null,
                $ol['couvertureUrl'] ?? null
            );

            $resultats[] = [
                'titre' => $titre,
                'annee' => $gb['annee'] ?? $ol['annee'] ?? $annee,
                'isbn' => $isbn,
                'couvertureUrl' => $couvertureUrl,
                'source' => 'gemini+googlebooks+search',
            ];
        }

        return $resultats;
    }

    /**
     * Point d'entrée public partagé : vérifie d'abord une URL existante,
     * puis tente ISBN / Google Books / Open Library / Gemini Search.
     */
    public function findCoverUrl(
        string $titre,
        string $nomAuteur,
        ?string $isbn = null,
        ?string $existingUrl = null
    ): ?string {
        $titre = trim($titre);
        $nomAuteur = trim($nomAuteur);

        if ($existingUrl !== null && trim($existingUrl) !== '') {
            $normalizedExisting = preg_replace('/^http:/i', 'https:', trim($existingUrl));
            if (is_string($normalizedExisting) && $this->isValidImageUrl($normalizedExisting)) {
                return $normalizedExisting;
            }
        }

        if ($titre === '' || $nomAuteur === '') {
            return null;
        }

        return $this->resolveBestCoverUrl($titre, $nomAuteur, $isbn, null, null);
    }

    private function resolveBestCoverUrl(
        string $titre,
        string $nomAuteur,
        ?string $isbn,
        ?string $gbCover,
        ?string $olCover
    ): ?string {
        foreach ([$gbCover, $olCover] as $candidate) {
            if (is_string($candidate) && trim($candidate) !== '') {
                $httpsUrl = preg_replace('/^http:/i', 'https:', trim($candidate));
                if (is_string($httpsUrl) && $this->isValidImageUrl($httpsUrl)) {
                    return $httpsUrl;
                }
            }
        }

        $isbnCover = $this->coverFromIsbn($isbn);
        if ($isbnCover !== null) {
            return $isbnCover;
        }

        if (trim($this->geminiApiKey) === '') {
            return null;
        }

        $cacheKey = 'gemini_cover_v3_' . md5(mb_strtolower($titre . '|' . $nomAuteur . '|' . ($isbn ?? ''), 'UTF-8'));

        $cached = $this->cache->get($cacheKey, function (CacheItemInterface $item) use ($titre, $nomAuteur, $isbn): ?string {
            $found = $this->searchCoverViaGemini($titre, $nomAuteur, $isbn);
            // Cache court (10 min) si non trouvé pour pouvoir retenter rapidement
            $item->expiresAfter($found !== null ? 60 * 60 * 24 * 30 : 600);

            return $found;
        });

        return is_string($cached) && $this->isValidImageUrl($cached) ? $cached : null;
    }

    private function searchCoverViaGemini(string $titre, string $nomAuteur, ?string $isbn): ?string
    {
        $isbnPart = $isbn !== null ? sprintf(' (ISBN : %s)', $isbn) : '';
        $prompt = sprintf(
            'Trouve l\'ISBN-13 français et une URL HTTPS directe vers l\'image de couverture (JPG, JPEG, PNG ou WEBP) du livre "%s" de %s%s. '
                . 'Si l\'orthographe du titre varie légèrement (ex. Skidamarink / Skidamarke), cherche l\'édition française correspondante. '
                . 'Réponds uniquement en JSON valide : {"isbn13":"978... ou null","couvertureUrl":"https://... ou null"}.',
            $titre,
            $nomAuteur,
            $isbnPart
        );

        foreach (self::GEMINI_MODELS as $model) {
            try {
                $response = $this->httpClient->request(
                    'POST',
                    sprintf('https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent', $model),
                    [
                        'query' => ['key' => $this->geminiApiKey],
                        'headers' => ['Content-Type' => 'application/json'],
                        'json' => [
                            'contents' => [
                                [
                                    'parts' => [
                                        ['text' => $prompt],
                                    ],
                                ],
                            ],
                            'tools' => [
                                ['google_search' => new \stdClass()],
                            ],
                            'generationConfig' => [
                                'temperature' => 0.1,
                            ],
                        ],
                        'timeout' => 12.0,
                    ]
                );

                if ($response->getStatusCode() !== 200) {
                    continue;
                }

                $data = $response->toArray(false);
                $parts = $data['candidates'][0]['content']['parts'] ?? [];
                if (!is_array($parts)) {
                    continue;
                }

                $combinedText = '';
                foreach ($parts as $part) {
                    if (is_array($part) && isset($part['text']) && is_string($part['text'])) {
                        $combinedText .= "\n" . $part['text'];
                    }
                }

                $cleanJson = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', trim($combinedText)) ?? trim($combinedText);
                $decoded = json_decode($cleanJson, true);

                if (is_array($decoded) && !empty($decoded['isbn13']) && is_string($decoded['isbn13'])) {
                    $cleanIsbn = preg_replace('/[^0-9Xx]/', '', $decoded['isbn13']);
                    if (is_string($cleanIsbn) && preg_match('/^(97[89])?\d{9}[\dX]$/i', $cleanIsbn)) {
                        $gbByIsbn = $this->queryGoogleBooks('isbn:' . strtoupper($cleanIsbn), null, $nomAuteur);
                        if ($gbByIsbn !== null && is_string($gbByIsbn['couvertureUrl'])) {
                            $httpsGb = preg_replace('/^http:/i', 'https:', $gbByIsbn['couvertureUrl']);
                            if (is_string($httpsGb) && $this->isValidImageUrl($httpsGb)) {
                                return $httpsGb;
                            }
                        }

                        $olByIsbn = $this->coverFromIsbn($cleanIsbn);
                        if ($olByIsbn !== null) {
                            return $olByIsbn;
                        }
                    }
                }

                $url = $this->extractValidatedCoverUrlFromText($combinedText, is_array($decoded) ? $decoded : null);
                if ($url !== null) {
                    return $url;
                }
            } catch (\Throwable) {
                // Passe au modèle suivant
            }
        }

        return null;
    }

    private function coverFromIsbn(?string $isbn): ?string
    {
        if ($isbn === null || trim($isbn) === '') {
            return null;
        }

        $cleanIsbn = preg_replace('/[^0-9Xx]/', '', $isbn);
        if (!is_string($cleanIsbn) || !preg_match('/^(97[89])?\d{9}[\dX]$/i', $cleanIsbn)) {
            return null;
        }

        $url = sprintf('https://covers.openlibrary.org/b/isbn/%s-L.jpg?default=false', strtoupper($cleanIsbn));

        return $this->isValidImageUrl($url) ? $url : null;
    }

    /**
     * @param array<string, mixed>|null $decoded
     */
    private function extractValidatedCoverUrlFromText(string $text, ?array $decoded): ?string
    {
        $candidates = [];

        if (is_array($decoded) && isset($decoded['couvertureUrl']) && is_string($decoded['couvertureUrl'])) {
            $candidates[] = trim($decoded['couvertureUrl']);
        }

        if (preg_match_all('/https:\/\/[^\s"\'<>\]\)]+/i', $text, $matches)) {
            foreach ($matches[0] as $found) {
                $candidates[] = rtrim($found, '.,;');
            }
        }

        foreach (array_unique($candidates) as $candidate) {
            if (!filter_var($candidate, FILTER_VALIDATE_URL)) {
                continue;
            }
            if (!str_starts_with(mb_strtolower($candidate), 'https://')) {
                continue;
            }
            if ($this->isValidImageUrl($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * @return array<int, array{titre: string, annee: ?int}>
     */
    private function fetchTitresDepuisGemini(string $nomAuteur): array
    {
        $cacheKey = 'gemini_biblio_fr_v3_' . md5(mb_strtolower($nomAuteur, 'UTF-8'));

        return $this->cache->get($cacheKey, function (CacheItemInterface $item) use ($nomAuteur): array {
            $item->expiresAfter(60 * 60 * 24 * 30);

            $prompt = sprintf(
                'Donne la liste des œuvres publiées en langue française par "%s". '
                    . 'Règles strictes : '
                    . '1) Uniquement les titres en français (interdiction absolue des traductions en hébreu, grec, espagnol, polonais, anglais ou autre langue étrangère). '
                    . '2) Un seul objet par œuvre (pas de doublons poche/grand format/réédition). '
                    . '3) "annee" = année de première parution en entier si connue, sinon null. '
                    . 'Réponds uniquement en JSON valide sous la forme exacte : [{"titre":"...","annee":2020}]',
                $nomAuteur
            );

            foreach (self::GEMINI_MODELS as $model) {
                for ($tentative = 0; $tentative < 2; $tentative++) {
                    try {
                        $response = $this->httpClient->request(
                            'POST',
                            sprintf('https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent', $model),
                            [
                                'query' => ['key' => $this->geminiApiKey],
                                'headers' => ['Content-Type' => 'application/json'],
                                'json' => [
                                    'contents' => [
                                        [
                                            'parts' => [
                                                ['text' => $prompt],
                                            ],
                                        ],
                                    ],
                                    'generationConfig' => [
                                        'temperature' => 0.1,
                                        'responseMimeType' => 'application/json',
                                    ],
                                ],
                                'timeout' => 12.0,
                            ]
                        );

                        $status = $response->getStatusCode();
                        if ($status === 503 || $status === 429) {
                            usleep(600000);
                            continue;
                        }

                        if ($status !== 200) {
                            break;
                        }

                        $data = $response->toArray(false);
                        $rawText = $data['candidates'][0]['content']['parts'][0]['text'] ?? '';
                        if (!is_string($rawText) || trim($rawText) === '') {
                            break;
                        }

                        $cleanJson = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', trim($rawText)) ?? trim($rawText);
                        $decoded = json_decode($cleanJson, true);
                        if (!is_array($decoded)) {
                            break;
                        }

                        $liste = [];
                        foreach ($decoded as $entry) {
                            if (!is_array($entry) || empty($entry['titre']) || !is_string($entry['titre'])) {
                                continue;
                            }

                            $titre = trim($entry['titre']);
                            if ($titre === '' || !preg_match('/\p{Latin}/u', $titre)) {
                                continue;
                            }

                            $annee = null;
                            if (isset($entry['annee']) && is_numeric($entry['annee'])) {
                                $anneeInt = (int) $entry['annee'];
                                if ($anneeInt >= 1000 && $anneeInt <= 2100) {
                                    $annee = $anneeInt;
                                }
                            }

                            $liste[] = [
                                'titre' => $titre,
                                'annee' => $annee,
                            ];
                        }

                        if ($liste !== []) {
                            return $liste;
                        }
                        break;
                    } catch (\Throwable) {
                        usleep(400000);
                    }
                }
            }

            return [];
        });
    }

    /**
     * @return array{annee: ?int, isbn: ?string, couvertureUrl: ?string}|null
     */
    private function enrichirViaGoogleBooks(string $titre, string $nomAuteur): ?array
    {
        $cacheKey = 'gb_enrich_v2_' . md5(mb_strtolower($titre . '|' . $nomAuteur, 'UTF-8'));

        return $this->cache->get($cacheKey, function (CacheItemInterface $item) use ($titre, $nomAuteur): ?array {
            $item->expiresAfter(60 * 60 * 24 * 30);

            $res = $this->queryGoogleBooks(
                sprintf('intitle:"%s" inauthor:"%s"', $titre, $nomAuteur),
                'fr',
                $nomAuteur
            );

            if ($res !== null && $res['couvertureUrl'] !== null) {
                return $res;
            }

            $resSouple = $this->queryGoogleBooks(
                sprintf('%s %s', $titre, $nomAuteur),
                null,
                $nomAuteur
            );

            if ($res === null) {
                return $resSouple;
            }

            return [
                'annee' => $res['annee'] ?? $resSouple['annee'] ?? null,
                'isbn' => $res['isbn'] ?? $resSouple['isbn'] ?? null,
                'couvertureUrl' => $res['couvertureUrl'] ?? $resSouple['couvertureUrl'] ?? null,
            ];
        });
    }

    /**
     * @return array{annee: ?int, isbn: ?string, couvertureUrl: ?string}|null
     */
    private function queryGoogleBooks(string $query, ?string $langRestrict, string $nomAuteur): ?array
    {
        try {
            $params = [
                'q' => $query,
                'maxResults' => 5,
            ];
            if ($langRestrict !== null) {
                $params['langRestrict'] = $langRestrict;
            }

            $response = $this->httpClient->request(
                'GET',
                'https://www.googleapis.com/books/v1/volumes',
                [
                    'query' => $params,
                    'timeout' => 3.5,
                ]
            );

            if ($response->getStatusCode() !== 200) {
                return null;
            }

            $data = $response->toArray(false);
            $items = $data['items'] ?? [];
            if (!is_array($items) || $items === []) {
                return null;
            }

            $authorLastWord = $this->extractLastWord($nomAuteur);
            $isbn = null;
            $couvertureUrl = null;
            $annee = null;

            foreach ($items as $volume) {
                $info = $volume['volumeInfo'] ?? [];
                if (!is_array($info)) {
                    continue;
                }

                if ($authorLastWord !== '' && !empty($info['authors']) && is_array($info['authors'])) {
                    $authorsJoined = mb_strtolower(implode(' ', $info['authors']), 'UTF-8');
                    if (!str_contains($authorsJoined, $authorLastWord)) {
                        continue;
                    }
                }

                if ($annee === null && !empty($info['publishedDate']) && is_string($info['publishedDate'])) {
                    if (preg_match('/\b(1\d{3}|20\d{2})\b/', $info['publishedDate'], $m)) {
                        $annee = (int) $m[1];
                    }
                }

                if ($isbn === null && !empty($info['industryIdentifiers']) && is_array($info['industryIdentifiers'])) {
                    foreach ($info['industryIdentifiers'] as $idInfo) {
                        if (!is_array($idInfo) || empty($idInfo['identifier']) || !is_string($idInfo['identifier'])) {
                            continue;
                        }
                        $clean = preg_replace('/[^0-9Xx]/', '', $idInfo['identifier']);
                        if (is_string($clean) && preg_match('/^(97[89])?\d{9}[\dX]$/i', $clean)) {
                            $isbn = strtoupper($clean);
                            break;
                        }
                    }
                }

                if ($couvertureUrl === null && !empty($info['imageLinks']) && is_array($info['imageLinks'])) {
                    $links = $info['imageLinks'];
                    $rawCover = $links['thumbnail']
                        ?? $links['smallThumbnail']
                        ?? $links['medium']
                        ?? $links['large']
                        ?? null;
                    if (is_string($rawCover) && trim($rawCover) !== '') {
                        $couvertureUrl = preg_replace('/^http:/i', 'https:', trim($rawCover));
                    }
                }

                if ($isbn !== null && $couvertureUrl !== null) {
                    break;
                }
            }

            if ($isbn === null && $couvertureUrl === null && $annee === null) {
                return null;
            }

            return [
                'annee' => $annee,
                'isbn' => $isbn,
                'couvertureUrl' => $couvertureUrl,
            ];
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return array{annee: ?int, isbn: ?string, couvertureUrl: ?string}|null
     */
    private function enrichirViaOpenLibrary(string $titre, string $nomAuteur): ?array
    {
        $cacheKey = 'ol_enrich_v2_' . md5(mb_strtolower($titre . '|' . $nomAuteur, 'UTF-8'));

        return $this->cache->get($cacheKey, function (CacheItemInterface $item) use ($titre, $nomAuteur): ?array {
            $item->expiresAfter(60 * 60 * 24 * 30);

            try {
                $response = $this->httpClient->request(
                    'GET',
                    'https://openlibrary.org/search.json',
                    [
                        'query' => [
                            'title' => $titre,
                            'author' => $nomAuteur,
                            'limit' => 5,
                        ],
                        'timeout' => 3.5,
                    ]
                );

                if ($response->getStatusCode() !== 200) {
                    return null;
                }

                $data = $response->toArray(false);
                $docs = $data['docs'] ?? [];
                if (!is_array($docs) || $docs === []) {
                    return null;
                }

                $isbn = null;
                $couvertureUrl = null;
                $annee = null;

                foreach ($docs as $doc) {
                    if (!is_array($doc)) {
                        continue;
                    }

                    if ($annee === null && isset($doc['first_publish_year']) && is_int($doc['first_publish_year'])) {
                        $annee = $doc['first_publish_year'];
                    }

                    if ($isbn === null && !empty($doc['isbn']) && is_array($doc['isbn'])) {
                        foreach ($doc['isbn'] as $candidate) {
                            if (is_string($candidate) && preg_match('/^(97[89])?\d{9}[\dX]$/i', $candidate)) {
                                $isbn = strtoupper($candidate);
                                break;
                            }
                        }
                    }

                    if ($couvertureUrl === null) {
                        if (!empty($doc['cover_i']) && is_int($doc['cover_i'])) {
                            $candidateUrl = sprintf('https://covers.openlibrary.org/b/id/%d-L.jpg?default=false', $doc['cover_i']);
                            if ($this->isValidImageUrl($candidateUrl)) {
                                $couvertureUrl = $candidateUrl;
                            }
                        } elseif ($isbn !== null) {
                            $candidateUrl = $this->coverFromIsbn($isbn);
                            if ($candidateUrl !== null) {
                                $couvertureUrl = $candidateUrl;
                            }
                        }
                    }

                    if ($isbn !== null && $couvertureUrl !== null) {
                        break;
                    }
                }

                return [
                    'annee' => $annee,
                    'isbn' => $isbn,
                    'couvertureUrl' => $couvertureUrl,
                ];
            } catch (\Throwable) {
                return null;
            }
        });
    }

    private function isValidImageUrl(string $url): bool
    {
        foreach (['HEAD', 'GET'] as $method) {
            try {
                $options = [
                    'timeout' => 3.0,
                    'max_redirects' => 3,
                    'headers' => [
                        'User-Agent' => 'MyLibris/1.0',
                    ],
                ];
                if ($method === 'GET') {
                    $options['headers']['Range'] = 'bytes=0-4096';
                }

                $response = $this->httpClient->request($method, $url, $options);
                $status = $response->getStatusCode();

                if ($status === 405 || $status === 403) {
                    continue;
                }

                if ($status < 200 || $status >= 300) {
                    return false;
                }

                $headers = $response->getHeaders(false);
                $contentType = $headers['content-type'][0] ?? '';
                if (!str_starts_with(mb_strtolower($contentType), 'image/')) {
                    return false;
                }

                if ($method === 'GET') {
                    $chunk = $response->getContent(false);
                    if (strlen($chunk) < 500) {
                        return false;
                    }
                }

                return true;
            } catch (\Throwable) {
                if ($method === 'GET') {
                    return false;
                }
            }
        }

        return false;
    }

    private function extractLastWord(string $text): string
    {
        $parts = preg_split('/\s+/u', mb_strtolower(trim($text), 'UTF-8')) ?: [];
        $last = end($parts);

        return is_string($last) ? $last : '';
    }
}
