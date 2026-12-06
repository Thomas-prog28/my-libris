<?php

namespace App\Service;

use Psr\Cache\CacheItemInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class CoverService
{
    private const ALLOWED_MIMES = [
        'image/jpeg' => 'jpg',
        'image/jpg' => 'jpg',
        'image/pjpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly CacheInterface $cache,
        private readonly GeminiBibliographieService $geminiBibliographieService,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {}

    public function saveUploadedCoverImage(
        string $membreSlug,
        string $base64Data,
        string $mimeType,
        ?string $oldCouvertureUrl = null,
    ): ?string {
        $raw = trim($base64Data);
        if ($raw === '') {
            return null;
        }

        if (str_contains($raw, ',')) {
            $parts = explode(',', $raw, 2);
            $raw = $parts[1] ?? '';
        }

        $cleanMime = strtolower(trim($mimeType));
        if (!isset(self::ALLOWED_MIMES[$cleanMime])) {
            return null;
        }

        $binary = base64_decode($raw, true);
        if ($binary === false || strlen($binary) < 200 || strlen($binary) > 5 * 1024 * 1024) {
            return null;
        }

        $safeSlug = preg_replace('/[^a-z0-9_-]/', '', strtolower($membreSlug)) ?: 'membre';
        $relativeDir = 'uploads/covers/' . $safeSlug;
        $targetDir = rtrim($this->projectDir, '/') . '/public/' . $relativeDir;

        if (!is_dir($targetDir) && !@mkdir($targetDir, 0775, true) && !is_dir($targetDir)) {
            return null;
        }

        $filename = bin2hex(random_bytes(10)) . '.' . self::ALLOWED_MIMES[$cleanMime];
        $targetFile = $targetDir . '/' . $filename;

        if (@file_put_contents($targetFile, $binary) === false) {
            return null;
        }

        $this->deleteLocalCoverIfUnused($oldCouvertureUrl);

        return '/' . $relativeDir . '/' . $filename;
    }

    public function deleteLocalCoverIfUnused(?string $couvertureUrl): void
    {
        $fullPath = $this->resolveLocalCoverPath($couvertureUrl);
        if ($fullPath !== null) {
            @unlink($fullPath);
        }
    }

    public function resolveCouvertureUrl(?string $couvertureUrl, ?string $isbn): ?string
    {
        if ($couvertureUrl !== null && trim($couvertureUrl) !== '') {
            $trimmed = trim($couvertureUrl);

            if (str_starts_with($trimmed, '/uploads/covers/')) {
                if ($this->resolveLocalCoverPath($trimmed) !== null) {
                    return $trimmed;
                }
            } elseif (preg_match('/^https?:\/\//i', $trimmed)) {
                $httpsUrl = (string) preg_replace('/^http:/i', 'https:', $trimmed);
                if ($this->geminiBibliographieService->findCoverUrl('', '', null, $httpsUrl) !== null) {
                    return $httpsUrl;
                }
            }
        }

        if ($isbn !== null && trim($isbn) !== '') {
            $cleanIsbn = strtoupper((string) preg_replace('/[^0-9Xx]/', '', $isbn));
            if ($cleanIsbn !== '') {
                $googleCover = $this->fetchGoogleBooksCoverUrl($cleanIsbn);
                if ($googleCover !== null) {
                    return $googleCover;
                }

                $olUrl = sprintf('https://covers.openlibrary.org/b/isbn/%s-L.jpg?default=false', $cleanIsbn);
                $checked = $this->geminiBibliographieService->findCoverUrl('', '', $cleanIsbn, $olUrl);
                if ($checked !== null) {
                    return $checked;
                }
            }
        }

        return null;
    }

    private function resolveLocalCoverPath(?string $couvertureUrl): ?string
    {
        if ($couvertureUrl === null || !str_starts_with($couvertureUrl, '/uploads/covers/')) {
            return null;
        }

        $relative = ltrim($couvertureUrl, '/');
        $fullPath = realpath(rtrim($this->projectDir, '/') . '/public/' . $relative);
        $uploadsRoot = realpath(rtrim($this->projectDir, '/') . '/public/uploads/covers');

        if (
            $fullPath !== false
            && $uploadsRoot !== false
            && str_starts_with($fullPath, $uploadsRoot . DIRECTORY_SEPARATOR)
            && is_file($fullPath)
        ) {
            return $fullPath;
        }

        return null;
    }

    private function fetchGoogleBooksCoverUrl(string $isbn): ?string
    {
        $cacheKey = 'google_book_cover_' . $isbn;

        return $this->cache->get($cacheKey, function (CacheItemInterface $item) use ($isbn): ?string {
            $item->expiresAfter(60 * 60 * 24 * 30); // 30 jours

            try {
                $response = $this->httpClient->request(
                    'GET',
                    'https://www.googleapis.com/books/v1/volumes',
                    [
                        'query' => ['q' => 'isbn:' . $isbn],
                        'timeout' => 2.5,
                    ]
                );

                if ($response->getStatusCode() !== 200) {
                    return null;
                }

                $data = $response->toArray(false);
                $links = $data['items'][0]['volumeInfo']['imageLinks'] ?? [];

                $cover = $links['thumbnail']
                    ?? $links['smallThumbnail']
                    ?? $links['medium']
                    ?? $links['large']
                    ?? null;

                if (!is_string($cover) || trim($cover) === '') {
                    return null;
                }

                return preg_replace('/^http:/i', 'https:', trim($cover));
            } catch (\Throwable) {
                return null;
            }
        });
    }
}
