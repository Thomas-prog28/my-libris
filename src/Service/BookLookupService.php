<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class BookLookupService
{
    private const GEMINI_MODELS = [
        'gemini-3.5-flash-lite',
        'gemini-3.8-flash',
    ];

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly GeminiBibliographieService $geminiBibliographieService,
        #[Autowire('%gemini.api_key%')]
        private readonly string $geminiApiKey,
    ) {}

    /**
     * @return array<int, array{titre: string, annee: ?int, isbn: ?string, couvertureUrl: ?string, source: string}>
     */
    public function fetchExternalBooksForAuthor(string $nomComplet): array
    {
        $nomComplet = trim($nomComplet);
        if ($nomComplet === '') {
            return [];
        }

        $geminiItems = $this->geminiBibliographieService->fetchBibliographieEnrichie($nomComplet);
        if ($geminiItems !== []) {
            return $geminiItems;
        }

        return $this->fetchOpenLibraryBooksForAuthor($nomComplet);
    }

    /**
     * @return array{
     *     titre: ?string,
     *     auteurNom: ?string,
     *     categorieLibelle: ?string,
     *     editionNom: ?string,
     *     anneeParution: ?int,
     *     isbn: ?string,
     *     couvertureUrl: ?string,
     *     resume: ?string
     * }|null
     */
    public function identifyBook(string $isbnClean, string $imageBase64, string $imageMimeType): ?array
    {
        $suggestion = [
            'titre' => null,
            'auteurNom' => null,
            'categorieLibelle' => null,
            'editionNom' => null,
            'anneeParution' => null,
            'isbn' => $isbnClean !== '' ? $isbnClean : null,
            'couvertureUrl' => null,
            'resume' => null,
        ];

        // 1. Recherche ISBN gratuite : Google Books -> OpenLibrary -> Recherche Web
        if ($isbnClean !== '') {
            $suggestion = $this->mergeFields($suggestion, $this->lookupIsbnGoogleBooks($isbnClean), onlyIfNull: false);

            if ($suggestion['titre'] === null || $suggestion['auteurNom'] === null) {
                $suggestion = $this->mergeFields($suggestion, $this->lookupIsbnOpenLibrary($isbnClean), onlyIfNull: true);
            }

            if ($suggestion['titre'] === null || $suggestion['auteurNom'] === null) {
                $suggestion = $this->mergeFields($suggestion, $this->lookupIsbnWebSearch($isbnClean), onlyIfNull: true);
            }
        }

        // 2. Analyse image (1re de couverture / code-barres) via Gemini
        if ($imageBase64 !== '') {
            $visionResult = $this->analyzeCoverImage($isbnClean, $imageBase64, $imageMimeType);
            $suggestion = $this->mergeFields($suggestion, $visionResult, onlyIfNull: false);
        }

        if ($suggestion['titre'] === null && $suggestion['auteurNom'] === null) {
            return null;
        }

        if ($suggestion['titre'] !== null && $suggestion['auteurNom'] !== null) {
            $suggestion['couvertureUrl'] = $this->geminiBibliographieService->findCoverUrl(
                (string) $suggestion['titre'],
                (string) $suggestion['auteurNom'],
                $suggestion['isbn'],
                $suggestion['couvertureUrl']
            );
        }

        return $suggestion;
    }

    /**
     * @param array<string, mixed> $target
     * @param array<string, mixed>|null $source
     * @return array<string, mixed>
     */
    private function mergeFields(array $target, ?array $source, bool $onlyIfNull): array
    {
        if ($source === null) {
            return $target;
        }

        foreach ($source as $k => $v) {
            if ($v === null || $v === '') {
                continue;
            }
            if ($onlyIfNull && ($target[$k] ?? null) !== null) {
                continue;
            }
            $target[$k] = $v;
        }

        return $target;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function analyzeCoverImage(string $isbnClean, string $imageBase64, string $imageMimeType): ?array
    {
        $apiKey = trim($this->geminiApiKey);
        if ($apiKey === '') {
            return null;
        }

        $contexteIsbn = $isbnClean !== '' ? " (ISBN : {$isbnClean})" : '';
        $instruction = "Analyse cette photo de livre (1re de couverture ou code-barres){$contexteIsbn}. "
            . "Identifie le livre en français et retourne UNIQUEMENT un JSON valide : "
            . '{"titre":string|null,"auteurNom":string|null,"categorieLibelle":string|null,"editionNom":string|null,"anneeParution":number|null,"isbn":string|null,"couvertureUrl":string|null,"resume":string|null}. '
            . "Rédige un résumé court en français (2-3 phrases). Mets null si inconnu.";

        foreach (self::GEMINI_MODELS as $model) {
            try {
                $response = $this->httpClient->request(
                    'POST',
                    sprintf('https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent', $model),
                    [
                        'query' => ['key' => $apiKey],
                        'headers' => ['Content-Type' => 'application/json'],
                        'json' => [
                            'contents' => [
                                [
                                    'parts' => [
                                        [
                                            'inline_data' => [
                                                'mime_type' => $imageMimeType,
                                                'data' => $imageBase64,
                                            ],
                                        ],
                                        ['text' => $instruction],
                                    ],
                                ],
                            ],
                            'generationConfig' => [
                                'temperature' => 0.1,
                            ],
                        ],
                        'timeout' => 10.0,
                    ]
                );

                if ($response->getStatusCode() !== 200) {
                    continue;
                }

                $data = $response->toArray(false);
                $responseParts = $data['candidates'][0]['content']['parts'] ?? [];
                if (!is_array($responseParts)) {
                    continue;
                }

                $text = '';
                foreach ($responseParts as $p) {
                    if (is_array($p) && isset($p['text']) && is_string($p['text'])) {
                        $text .= "\n" . $p['text'];
                    }
                }

                $clean = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', trim($text)) ?? trim($text);
                if (!preg_match('/\{[\s\S]*\}/', $clean, $m)) {
                    continue;
                }

                $parsed = json_decode($m[0], true);
                if (!is_array($parsed)) {
                    continue;
                }

                $result = [];
                foreach (['titre', 'auteurNom', 'categorieLibelle', 'editionNom', 'isbn', 'couvertureUrl', 'resume'] as $field) {
                    if (!empty($parsed[$field]) && is_string($parsed[$field]) && trim($parsed[$field]) !== '') {
                        $val = trim($parsed[$field]);
                        if ($field === 'isbn') {
                            $val = strtoupper((string) preg_replace('/[^0-9Xx]/', '', $val));
                        }
                        if ($field === 'couvertureUrl') {
                            $val = (string) preg_replace('/^http:/i', 'https:', $val);
                        }
                        $result[$field] = $val;
                    }
                }

                if (isset($parsed['anneeParution']) && is_numeric($parsed['anneeParution'])) {
                    $y = (int) $parsed['anneeParution'];
                    if ($y >= 1000 && $y <= 2100) {
                        $result['anneeParution'] = $y;
                    }
                }

                return $result;
            } catch (\Throwable) {
                // Passe au modèle suivant
            }
        }

        return null;
    }

    /**
     * Repli Open Library si Gemini n'est pas configuré ou ne retourne rien.
     *
     * @return array<int, array{titre: string, annee: ?int, isbn: ?string, couvertureUrl: ?string, source: string}>
     */
    private function fetchOpenLibraryBooksForAuthor(string $nomComplet): array
    {
        try {
            $response = $this->httpClient->request(
                'GET',
                'https://openlibrary.org/search.json',
                [
                    'query' => [
                        'author' => $nomComplet,
                        'limit' => 40,
                    ],
                    'timeout' => 4.0,
                ]
            );

            if ($response->getStatusCode() !== 200) {
                return [];
            }

            $data = $response->toArray(false);
            $docs = $data['docs'] ?? [];
            if (!is_array($docs)) {
                return [];
            }

            $items = [];
            foreach ($docs as $doc) {
                if (!is_array($doc) || empty($doc['title']) || !is_string($doc['title'])) {
                    continue;
                }

                $isbn = null;
                if (!empty($doc['isbn']) && is_array($doc['isbn'])) {
                    foreach ($doc['isbn'] as $candidate) {
                        if (is_string($candidate) && preg_match('/^(97[89])?\d{9}[\dX]$/i', $candidate)) {
                            $isbn = strtoupper($candidate);
                            break;
                        }
                    }
                }

                $annee = isset($doc['first_publish_year']) && is_int($doc['first_publish_year'])
                    ? $doc['first_publish_year']
                    : null;

                $couvertureUrl = null;
                if ($isbn !== null) {
                    $couvertureUrl = sprintf('https://covers.openlibrary.org/b/isbn/%s-M.jpg', $isbn);
                } elseif (!empty($doc['cover_i']) && is_int($doc['cover_i'])) {
                    $couvertureUrl = sprintf('https://covers.openlibrary.org/b/id/%d-M.jpg', $doc['cover_i']);
                }

                $items[] = [
                    'titre' => trim($doc['title']),
                    'annee' => $annee,
                    'isbn' => $isbn,
                    'couvertureUrl' => $couvertureUrl,
                    'source' => 'openlibrary',
                ];
            }

            return $items;
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function lookupIsbnGoogleBooks(string $isbn): ?array
    {
        try {
            $response = $this->httpClient->request('GET', 'https://www.googleapis.com/books/v1/volumes', [
                'query' => ['q' => 'isbn:' . $isbn, 'maxResults' => 1],
                'timeout' => 3.0,
            ]);
            if ($response->getStatusCode() !== 200) {
                return null;
            }
            $data = $response->toArray(false);
            $info = $data['items'][0]['volumeInfo'] ?? null;
            if (!is_array($info)) {
                return null;
            }

            $annee = null;
            if (!empty($info['publishedDate']) && is_string($info['publishedDate']) && preg_match('/\b(1\d{3}|20\d{2})\b/', $info['publishedDate'], $m)) {
                $annee = (int) $m[1];
            }

            $cover = null;
            if (!empty($info['imageLinks']) && is_array($info['imageLinks'])) {
                $raw = $info['imageLinks']['thumbnail'] ?? $info['imageLinks']['smallThumbnail'] ?? null;
                if (is_string($raw) && trim($raw) !== '') {
                    $cover = preg_replace('/^http:/i', 'https:', trim($raw));
                }
            }

            return [
                'titre' => isset($info['title']) && is_string($info['title']) ? trim($info['title']) : null,
                'auteurNom' => !empty($info['authors'][0]) && is_string($info['authors'][0]) ? trim($info['authors'][0]) : null,
                'categorieLibelle' => !empty($info['categories'][0]) && is_string($info['categories'][0]) ? trim($info['categories'][0]) : null,
                'editionNom' => isset($info['publisher']) && is_string($info['publisher']) ? trim($info['publisher']) : null,
                'anneeParution' => $annee,
                'couvertureUrl' => $cover,
                'resume' => isset($info['description']) && is_string($info['description']) ? trim($info['description']) : null,
            ];
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function lookupIsbnOpenLibrary(string $isbn): ?array
    {
        try {
            $response = $this->httpClient->request('GET', 'https://openlibrary.org/search.json', [
                'query' => ['q' => 'isbn:' . $isbn, 'limit' => 1],
                'timeout' => 3.0,
            ]);
            if ($response->getStatusCode() !== 200) {
                return null;
            }
            $data = $response->toArray(false);
            $doc = $data['docs'][0] ?? null;
            if (!is_array($doc)) {
                return null;
            }

            return [
                'titre' => isset($doc['title']) && is_string($doc['title']) ? trim($doc['title']) : null,
                'auteurNom' => !empty($doc['author_name'][0]) && is_string($doc['author_name'][0]) ? trim($doc['author_name'][0]) : null,
                'editionNom' => !empty($doc['publisher'][0]) && is_string($doc['publisher'][0]) ? trim($doc['publisher'][0]) : null,
                'anneeParution' => isset($doc['first_publish_year']) && is_int($doc['first_publish_year']) ? $doc['first_publish_year'] : null,
                'couvertureUrl' => sprintf('https://covers.openlibrary.org/b/isbn/%s-L.jpg?default=false', $isbn),
            ];
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function lookupIsbnWebSearch(string $isbn): ?array
    {
        try {
            $response = $this->httpClient->request('GET', 'https://html.duckduckgo.com/html/', [
                'query' => [
                    'q' => $isbn,
                    'kl' => 'fr-fr',
                ],
                'headers' => [
                    'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
                    'Accept-Language' => 'fr-FR,fr;q=0.9',
                ],
                'timeout' => 5.0,
            ]);

            if ($response->getStatusCode() !== 200) {
                return null;
            }

            $html = $response->getContent(false);
            if ($html === '') {
                return null;
            }

            $titre = null;
            $auteurNom = null;
            $editionNom = null;
            $resume = null;

            if (preg_match_all('/<a[^>]*class="[^"]*result__a[^"]*"[^>]*>(.*?)<\/a>/is', $html, $titleMatches)) {
                foreach ($titleMatches[1] as $rawTitle) {
                    $cleanTitle = trim(html_entity_decode(strip_tags($rawTitle), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                    if ($cleanTitle === '') {
                        continue;
                    }

                    $parts = preg_split('/\s+[-–—|\/]\s+/u', $cleanTitle) ?: [];
                    if (count($parts) >= 2) {
                        $titre = trim($parts[0]);
                        $candAuteur = trim($parts[1]);
                        if ($candAuteur !== '' && !preg_match('/\b(fnac|cultura|amazon|mollat|decitre|babelio|livre|isbn|points|gallimard)\b/i', $candAuteur)) {
                            $auteurNom = $candAuteur;
                        }
                        if (isset($parts[2]) && trim($parts[2]) !== '') {
                            $editionNom = trim($parts[2]);
                        }
                        break;
                    }

                    $titre = $cleanTitle;
                    break;
                }
            }

            if (preg_match('/<a[^>]*class="[^"]*result__snippet[^"]*"[^>]*>(.*?)<\/a>/is', $html, $snippetMatch)) {
                $snippet = trim(html_entity_decode(strip_tags($snippetMatch[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if ($snippet !== '') {
                    $resume = $snippet;

                    if ($auteurNom === null && preg_match('/\b(?:de|par)\s+([A-ZÀ-ÖØ-Þ][a-zà-öø-ÿ]+(?:\s+[A-ZÀ-ÖØ-Þ][a-zà-öø-ÿ\-]+){1,2})\b/u', $snippet, $mAuthor)) {
                        $auteurNom = trim($mAuthor[1]);
                    }
                }
            }

            $fullText = trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $annee = null;
            if (preg_match('/\b(202[0-9]|201[0-9]|19\d{2})\b/', $fullText, $mYear)) {
                $annee = (int) $mYear[1];
            }

            if ($titre === null && $auteurNom === null) {
                return null;
            }

            return [
                'titre' => $titre,
                'auteurNom' => $auteurNom,
                'editionNom' => $editionNom,
                'anneeParution' => $annee,
                'resume' => $resume,
            ];
        } catch (\Throwable) {
            return null;
        }
    }
}
