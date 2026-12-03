<?php

namespace App\Controller;

use App\Entity\Auteur;
use App\Entity\Categorie;
use App\Entity\Edition;
use App\Entity\Livre;
use App\Entity\LivreCatalogueExterne;
use App\Entity\Membre;
use App\Repository\AuteurRepository;
use App\Repository\CategorieRepository;
use App\Repository\EditionRepository;
use App\Repository\LivreCatalogueExterneRepository;
use App\Repository\LivreRepository;
use App\Repository\MembreRepository;
use App\Service\GeminiBibliographieService;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Cache\CacheItemInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

#[Route('/api', name: 'api_')]
final class ApiController extends AbstractController
{
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly CacheInterface $cache,
        private readonly EntityManagerInterface $entityManager,
        private readonly GeminiBibliographieService $geminiBibliographieService,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {}

    #[Route('/membres', name: 'membres_create', methods: ['POST'])]
    public function creerMembre(
        Request $request,
        MembreRepository $membreRepository,
    ): JsonResponse {
        $payload = json_decode($request->getContent(), true);
        if (!is_array($payload)) {
            return $this->json(['error' => 'Corps JSON invalide.'], 400);
        }

        $prenom = isset($payload['prenom']) && is_string($payload['prenom'])
            ? trim($payload['prenom'])
            : '';

        if ($prenom === '') {
            return $this->json(['error' => 'Le prénom est obligatoire.'], 400);
        }

        if (mb_strlen($prenom) > 80) {
            return $this->json(['error' => 'Le prénom ne doit pas dépasser 80 caractères.'], 400);
        }

        $baseSlug = strtolower(trim(
            (string) preg_replace('/[^a-zA-Z0-9]+/', '-', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $prenom) ?: $prenom),
            '-'
        ));
        if ($baseSlug === '') {
            $baseSlug = 'membre';
        }
        $baseSlug = mb_substr($baseSlug, 0, 90);

        $slug = $baseSlug;
        $suffix = 2;
        while ($membreRepository->findOneBy(['slug' => $slug]) instanceof Membre) {
            $slug = mb_substr($baseSlug, 0, 85) . '-' . $suffix;
            $suffix++;
        }

        $couleurBadge = isset($payload['couleurBadge']) && is_string($payload['couleurBadge']) && trim($payload['couleurBadge']) !== ''
            ? mb_substr(trim($payload['couleurBadge']), 0, 20)
            : '#6d4aff';

        $avatarIcone = isset($payload['avatarIcone']) && is_string($payload['avatarIcone']) && trim($payload['avatarIcone']) !== ''
            ? mb_substr(trim($payload['avatarIcone']), 0, 50)
            : null;

        $ordreAffichage = 0;
        if (isset($payload['ordreAffichage']) && $payload['ordreAffichage'] !== '' && is_numeric($payload['ordreAffichage'])) {
            $ordreAffichage = (int) $payload['ordreAffichage'];
        } else {
            $dernierMembre = $membreRepository->findOneBy([], ['ordreAffichage' => 'DESC', 'id' => 'DESC']);
            $ordreAffichage = $dernierMembre instanceof Membre ? ((int) $dernierMembre->getOrdreAffichage() + 1) : 0;
        }

        $membre = new Membre();
        $membre
            ->setPrenom($prenom)
            ->setSlug($slug)
            ->setCouleurBadge($couleurBadge)
            ->setAvatarIcone($avatarIcone)
            ->setOrdreAffichage($ordreAffichage);

        $this->entityManager->persist($membre);
        $this->entityManager->flush();

        return $this->json([
            'membre' => [
                'id' => $membre->getId(),
                'prenom' => $membre->getPrenom(),
                'slug' => $membre->getSlug(),
                'couleurBadge' => $membre->getCouleurBadge(),
                'avatarIcone' => $membre->getAvatarIcone(),
                'ordreAffichage' => $membre->getOrdreAffichage(),
                'nbLivres' => 0,
            ],
        ], 201);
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

    private function saveUploadedCoverImage(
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

        $allowedMimes = [
            'image/jpeg' => 'jpg',
            'image/jpg' => 'jpg',
            'image/pjpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        ];
        $cleanMime = strtolower(trim($mimeType));
        if (!isset($allowedMimes[$cleanMime])) {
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

        $filename = bin2hex(random_bytes(10)) . '.' . $allowedMimes[$cleanMime];
        $targetFile = $targetDir . '/' . $filename;

        if (@file_put_contents($targetFile, $binary) === false) {
            return null;
        }

        $this->deleteLocalCoverIfUnused($oldCouvertureUrl);

        return '/' . $relativeDir . '/' . $filename;
    }

    private function deleteLocalCoverIfUnused(?string $couvertureUrl): void
    {
        if ($couvertureUrl === null || !str_starts_with($couvertureUrl, '/uploads/covers/')) {
            return;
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
            @unlink($fullPath);
        }
    }

    private function resolveCouvertureUrl(?string $couvertureUrl, ?string $isbn): ?string
    {
        if ($couvertureUrl !== null && trim($couvertureUrl) !== '') {
            $trimmed = trim($couvertureUrl);

            if (str_starts_with($trimmed, '/uploads/covers/')) {
                $fullPath = realpath(rtrim($this->projectDir, '/') . '/public/' . ltrim($trimmed, '/'));
                $uploadsRoot = realpath(rtrim($this->projectDir, '/') . '/public/uploads/covers');
                if (
                    $fullPath !== false
                    && $uploadsRoot !== false
                    && str_starts_with($fullPath, $uploadsRoot . DIRECTORY_SEPARATOR)
                    && is_file($fullPath)
                ) {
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

    private function normalizeTitle(string $titre): string
    {
        $lower = mb_strtolower(trim($titre), 'UTF-8');
        $cleaned = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $lower) ?? $lower;

        return preg_replace('/\s+/u', ' ', trim($cleaned)) ?? trim($cleaned);
    }

    /**
     * @return array<int, array{titre: string, annee: ?int, isbn: ?string, couvertureUrl: ?string, source: string}>
     */
    private function fetchExternalBooksForAuthor(Auteur $auteur): array
    {
        $nomComplet = trim((string) $auteur->getNomComplet());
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
     * Synchronise les livres externes d'un auteur en base si le cache est absent ou périmé (> 7 jours),
     * puis retourne les entrées non possédées par le membre.
     *
     * @param Livre[] $livresPossedesAuteur
     * @return array<int, array<string, mixed>>
     */
    private function buildNoOwnBooks(
        Auteur $auteur,
        array $livresPossedesAuteur,
        LivreCatalogueExterneRepository $catalogueExterneRepository,
    ): array {
        /** @var LivreCatalogueExterne[] $entreesExternes */
        $entreesExternes = $catalogueExterneRepository->findBy(
            ['auteur' => $auteur],
            ['anneeParution' => 'ASC', 'titre' => 'ASC']
        );

        $cacheExpire = true;
        $limiteFraicheur = new \DateTime('-7 days');
        foreach ($entreesExternes as $ext) {
            if ($ext->getDateMajCache() !== null && $ext->getDateMajCache() >= $limiteFraicheur) {
                $cacheExpire = false;
                break;
            }
        }

        if (count($entreesExternes) === 0 || $cacheExpire) {
            $fetched = $this->fetchExternalBooksForAuthor($auteur);
            $byTitle = [];
            foreach ($entreesExternes as $ext) {
                $byTitle[$this->normalizeTitle((string) $ext->getTitre())] = $ext;
            }

            $persisted = false;
            foreach ($fetched as $item) {
                $normTitle = $this->normalizeTitle($item['titre']);
                if ($normTitle === '' || isset($byTitle[$normTitle])) {
                    continue;
                }

                $ext = new LivreCatalogueExterne();
                $ext
                    ->setAuteur($auteur)
                    ->setTitre($item['titre'])
                    ->setAnneeParution($item['annee'])
                    ->setIsbn($item['isbn'])
                    ->setCouvertureUrl($item['couvertureUrl'])
                    ->setSource($item['source'])
                    ->setDateMajCache(new \DateTime());

                $this->entityManager->persist($ext);
                $entreesExternes[] = $ext;
                $byTitle[$normTitle] = $ext;
                $persisted = true;
            }

            if ($persisted) {
                $this->entityManager->flush();
            }
        }

        $possedesTitres = [];
        $possedesIsbns = [];
        foreach ($livresPossedesAuteur as $livre) {
            $possedesTitres[$this->normalizeTitle((string) $livre->getTitre())] = true;
            if ($livre->getIsbn()) {
                $possedesIsbns[strtoupper(trim($livre->getIsbn()))] = true;
            }
        }

        $noOwn = [];
        foreach ($entreesExternes as $ext) {
            $normTitle = $this->normalizeTitle((string) $ext->getTitre());
            if ($normTitle !== '' && isset($possedesTitres[$normTitle])) {
                continue;
            }

            $cleanIsbn = $ext->getIsbn() ? strtoupper(trim($ext->getIsbn())) : null;
            if ($cleanIsbn !== null && isset($possedesIsbns[$cleanIsbn])) {
                continue;
            }

            $noOwn[] = [
                'id' => $ext->getId(),
                'titre' => $ext->getTitre(),
                'anneeParution' => $ext->getAnneeParution(),
                'isbn' => $ext->getIsbn(),
                'couvertureUrl' => $this->resolveCouvertureUrl($ext->getCouvertureUrl(), $ext->getIsbn()),
                'source' => $ext->getSource(),
                'auteur' => [
                    'id' => $auteur->getId(),
                    'nomComplet' => $auteur->getNomComplet(),
                    'slug' => $auteur->getSlug(),
                ],
                'statut' => 'no-own',
            ];
        }

        return $noOwn;
    }

    #[Route('/membres', name: 'membres_index', methods: ['GET'])]
    public function membres(MembreRepository $membreRepository): JsonResponse
    {
        $membres = $membreRepository->findBy([], ['ordreAffichage' => 'ASC']);

        $data = array_map(static fn(Membre $membre): array => [
            'id' => $membre->getId(),
            'prenom' => $membre->getPrenom(),
            'slug' => $membre->getSlug(),
            'couleurBadge' => $membre->getCouleurBadge(),
            'avatarIcone' => $membre->getAvatarIcone(),
            'ordreAffichage' => $membre->getOrdreAffichage(),
            'nbLivres' => $membre->getLivres()->count(),
        ], $membres);

        return $this->json(['membres' => $data]);
    }

    #[Route('/membres/{slug}/livres', name: 'membre_livres', methods: ['GET'])]
    public function livresMembre(
        #[MapEntity(mapping: ['slug' => 'slug'])] Membre $membre,
        Request $request,
        LivreRepository $livreRepository,
        AuteurRepository $auteurRepository,
        LivreCatalogueExterneRepository $catalogueExterneRepository,
    ): JsonResponse {
        $categorieSlug = $request->query->getString('categorie');
        $auteurSlug = $request->query->getString('auteur');
        $editionSlug = $request->query->getString('edition');
        $recherche = mb_strtolower(trim($request->query->getString('q')));

        $qb = $livreRepository->createQueryBuilder('l')
            ->leftJoin('l.categorie', 'c')
            ->leftJoin('l.auteur', 'a')
            ->leftJoin('l.edition', 'e')
            ->andWhere('l.membre = :membre')
            ->setParameter('membre', $membre)
            ->orderBy('l.dateAjout', 'DESC')
            ->addOrderBy('l.titre', 'ASC');

        if ($categorieSlug !== '') {
            $qb->andWhere('c.slug = :categorieSlug')
                ->setParameter('categorieSlug', $categorieSlug);
        }

        if ($auteurSlug !== '') {
            $qb->andWhere('a.slug = :auteurSlug')
                ->setParameter('auteurSlug', $auteurSlug);
        }

        if ($editionSlug !== '') {
            $qb->andWhere('e.slug = :editionSlug')
                ->setParameter('editionSlug', $editionSlug);
        }

        if ($recherche !== '') {
            $qb->andWhere('(LOWER(l.titre) LIKE :q OR LOWER(a.nomComplet) LIKE :q)')
                ->setParameter('q', '%' . $recherche . '%');
        }

        /** @var Livre[] $livres */
        $livres = $qb->getQuery()->getResult();

        $livresData = [];
        foreach ($livres as $livre) {
            $livresData[] = [
                'id' => $livre->getId(),
                'titre' => $livre->getTitre(),
                'resume' => $livre->getResume(),
                'couvertureUrl' => $this->resolveCouvertureUrl($livre->getCouvertureUrl(), $livre->getIsbn()),
                'isbn' => $livre->getIsbn(),
                'anneeParution' => $livre->getAnneeParution(),
                'notePerso' => $livre->getNotePerso(),
                'dateAjout' => $livre->getDateAjout()?->format(\DateTimeInterface::ATOM),
                'statut' => 'own',
                'auteur' => [
                    'id' => $livre->getAuteur()?->getId(),
                    'nomComplet' => $livre->getAuteur()?->getNomComplet(),
                    'slug' => $livre->getAuteur()?->getSlug(),
                ],
                'categorie' => [
                    'id' => $livre->getCategorie()?->getId(),
                    'libelle' => $livre->getCategorie()?->getLibelle(),
                    'slug' => $livre->getCategorie()?->getSlug(),
                ],
                'edition' => $livre->getEdition() ? [
                    'id' => $livre->getEdition()->getId(),
                    'nom' => $livre->getEdition()->getNom(),
                    'slug' => $livre->getEdition()->getSlug(),
                ] : null,
            ];
        }

        $livresNonPossedes = [];
        if ($auteurSlug !== '') {
            $auteur = $auteurRepository->findOneBy(['slug' => $auteurSlug]);
            if ($auteur instanceof Auteur) {
                /** @var Livre[] $tousPossedesAuteur */
                $tousPossedesAuteur = $livreRepository->findBy([
                    'membre' => $membre,
                    'auteur' => $auteur,
                ]);
                $livresNonPossedes = $this->buildNoOwnBooks(
                    $auteur,
                    $tousPossedesAuteur,
                    $catalogueExterneRepository,
                );
            }
        }

        return $this->json([
            'membre' => [
                'id' => $membre->getId(),
                'prenom' => $membre->getPrenom(),
                'slug' => $membre->getSlug(),
                'couleurBadge' => $membre->getCouleurBadge(),
                'avatarIcone' => $membre->getAvatarIcone(),
            ],
            'livres' => $livresData,
            'livresNonPossedes' => $livresNonPossedes,
        ]);
    }

    #[Route('/membres/{slug}/auteurs/{auteurSlug}', name: 'membre_auteur_catalogue', methods: ['GET'])]
    public function auteurCatalogue(
        #[MapEntity(mapping: ['slug' => 'slug'])] Membre $membre,
        #[MapEntity(mapping: ['auteurSlug' => 'slug'])] Auteur $auteur,
        LivreRepository $livreRepository,
        LivreCatalogueExterneRepository $catalogueExterneRepository,
    ): JsonResponse {
        /** @var Livre[] $livresPossedes */
        $livresPossedes = $livreRepository->findBy(
            ['membre' => $membre, 'auteur' => $auteur],
            ['anneeParution' => 'ASC', 'titre' => 'ASC']
        );

        $own = [];
        foreach ($livresPossedes as $livre) {
            $own[] = [
                'id' => $livre->getId(),
                'titre' => $livre->getTitre(),
                'anneeParution' => $livre->getAnneeParution(),
                'isbn' => $livre->getIsbn(),
                'couvertureUrl' => $this->resolveCouvertureUrl($livre->getCouvertureUrl(), $livre->getIsbn()),
                'statut' => 'own',
            ];
        }

        $noOwn = $this->buildNoOwnBooks($auteur, $livresPossedes, $catalogueExterneRepository);

        return $this->json([
            'membre' => [
                'prenom' => $membre->getPrenom(),
                'slug' => $membre->getSlug(),
            ],
            'auteur' => [
                'id' => $auteur->getId(),
                'nomComplet' => $auteur->getNomComplet(),
                'slug' => $auteur->getSlug(),
                'biographieCourte' => $auteur->getBiographieCourte(),
            ],
            'own' => $own,
            'noOwn' => $noOwn,
        ]);
    }

    #[Route('/membres/{slug}/livres/depuis-externe', name: 'membre_livre_depuis_externe', methods: ['POST'])]
    public function ajouterLivreDepuisExterne(
        #[MapEntity(mapping: ['slug' => 'slug'])] Membre $membre,
        Request $request,
        LivreCatalogueExterneRepository $catalogueExterneRepository,
        LivreRepository $livreRepository,
        CategorieRepository $categorieRepository,
    ): JsonResponse {
        $payload = json_decode($request->getContent(), true);
        if (!is_array($payload) || !isset($payload['externeId']) || !is_numeric($payload['externeId'])) {
            return $this->json(['error' => 'Le paramètre externeId est requis.'], 400);
        }

        $externe = $catalogueExterneRepository->find((int) $payload['externeId']);
        if (!$externe instanceof LivreCatalogueExterne) {
            return $this->json(['error' => 'Livre externe introuvable.'], 404);
        }

        $auteur = $externe->getAuteur();
        if (!$auteur instanceof Auteur) {
            return $this->json(['error' => 'Auteur introuvable sur ce livre externe.'], 400);
        }

        $possedesAuteur = $livreRepository->findBy([
            'membre' => $membre,
            'auteur' => $auteur,
        ]);
        $isbnExterne = $externe->getIsbn() ? strtoupper(trim($externe->getIsbn())) : null;
        $titreNormExterne = $this->normalizeTitle((string) $externe->getTitre());

        foreach ($possedesAuteur as $existant) {
            $isbnExistant = $existant->getIsbn() ? strtoupper(trim($existant->getIsbn())) : null;
            if ($isbnExterne !== null && $isbnExistant !== null && $isbnExterne === $isbnExistant) {
                return $this->json(['error' => 'Ce livre est déjà dans la bibliothèque du membre.'], 409);
            }
            if ($titreNormExterne !== '' && $this->normalizeTitle((string) $existant->getTitre()) === $titreNormExterne) {
                return $this->json(['error' => 'Ce livre est déjà dans la bibliothèque du membre.'], 409);
            }
        }

        $categorie = $categorieRepository->findOneBy([], ['id' => 'ASC']);
        if (!$categorie instanceof Categorie) {
            $categorie = new Categorie();
            $categorie
                ->setLibelle('À classer')
                ->setSlug('a-classer');
            $this->entityManager->persist($categorie);
        }

        $livre = new Livre();
        $livre
            ->setMembre($membre)
            ->setAuteur($auteur)
            ->setCategorie($categorie)
            ->setEdition(null)
            ->setTitre((string) $externe->getTitre())
            ->setIsbn($externe->getIsbn())
            ->setAnneeParution($externe->getAnneeParution())
            ->setCouvertureUrl($externe->getCouvertureUrl())
            ->setDateAjout(new \DateTime());

        $this->entityManager->persist($livre);
        $this->entityManager->flush();

        return $this->json([
            'livre' => [
                'id' => $livre->getId(),
                'titre' => $livre->getTitre(),
                'resume' => $livre->getResume(),
                'couvertureUrl' => $this->resolveCouvertureUrl($livre->getCouvertureUrl(), $livre->getIsbn()),
                'isbn' => $livre->getIsbn(),
                'anneeParution' => $livre->getAnneeParution(),
                'notePerso' => $livre->getNotePerso(),
                'dateAjout' => $livre->getDateAjout()?->format(\DateTimeInterface::ATOM),
                'statut' => 'own',
                'auteur' => [
                    'id' => $auteur->getId(),
                    'nomComplet' => $auteur->getNomComplet(),
                    'slug' => $auteur->getSlug(),
                ],
                'categorie' => [
                    'id' => $categorie->getId(),
                    'libelle' => $categorie->getLibelle(),
                    'slug' => $categorie->getSlug(),
                ],
                'edition' => null,
            ],
        ], 201);
    }

    #[Route('/membres/{slug}/livres', name: 'membre_livre_create', methods: ['POST'])]
    public function creerLivreMembre(
        #[MapEntity(mapping: ['slug' => 'slug'])] Membre $membre,
        Request $request,
        LivreRepository $livreRepository,
        AuteurRepository $auteurRepository,
        CategorieRepository $categorieRepository,
        EditionRepository $editionRepository,
    ): JsonResponse {
        $payload = json_decode($request->getContent(), true);
        if (!is_array($payload)) {
            return $this->json(['error' => 'Corps JSON invalide.'], 400);
        }

        $titre = isset($payload['titre']) && is_string($payload['titre']) ? trim($payload['titre']) : '';
        if ($titre === '') {
            return $this->json(['error' => 'Le titre du livre est obligatoire.'], 400);
        }

        $auteur = null;
        if (!empty($payload['auteurSlug']) && is_string($payload['auteurSlug'])) {
            $auteur = $auteurRepository->findOneBy(['slug' => trim($payload['auteurSlug'])]);
        } elseif (!empty($payload['auteurId']) && is_numeric($payload['auteurId'])) {
            $auteur = $auteurRepository->find((int) $payload['auteurId']);
        }

        if (!$auteur instanceof Auteur) {
            $auteurNom = isset($payload['auteurNom']) && is_string($payload['auteurNom'])
                ? trim($payload['auteurNom'])
                : '';

            if ($auteurNom === '') {
                return $this->json(['error' => "L'auteur est obligatoire."], 400);
            }

            $auteur = $auteurRepository->findOneBy(['nomComplet' => $auteurNom]);
            if (!$auteur instanceof Auteur) {
                $slugAuteur = strtolower(trim((string) preg_replace('/[^a-zA-Z0-9]+/', '-', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $auteurNom) ?: $auteurNom), '-'));
                if ($slugAuteur === '') {
                    $slugAuteur = 'auteur-' . uniqid();
                }

                $auteur = new Auteur();
                $auteur
                    ->setNomComplet($auteurNom)
                    ->setSlug($slugAuteur);
                $this->entityManager->persist($auteur);
            }
        }

        $categorie = null;
        if (!empty($payload['categorieSlug']) && is_string($payload['categorieSlug'])) {
            $categorie = $categorieRepository->findOneBy(['slug' => trim($payload['categorieSlug'])]);
        } elseif (!empty($payload['categorieId']) && is_numeric($payload['categorieId'])) {
            $categorie = $categorieRepository->find((int) $payload['categorieId']);
        }

        if (!$categorie instanceof Categorie) {
            $categorieLibelle = isset($payload['categorieLibelle']) && is_string($payload['categorieLibelle'])
                ? trim($payload['categorieLibelle'])
                : '';

            if ($categorieLibelle !== '') {
                $slugCategorie = strtolower(trim((string) preg_replace('/[^a-zA-Z0-9]+/', '-', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $categorieLibelle) ?: $categorieLibelle), '-'));
                if ($slugCategorie === '') {
                    $slugCategorie = 'categorie-' . uniqid();
                }

                $categorie = $categorieRepository->findOneBy(['slug' => $slugCategorie]);
                if (!$categorie instanceof Categorie) {
                    $categorie = new Categorie();
                    $categorie
                        ->setLibelle($categorieLibelle)
                        ->setSlug($slugCategorie);
                    $this->entityManager->persist($categorie);
                }
            } else {
                $categorie = $categorieRepository->findOneBy([], ['id' => 'ASC']);
                if (!$categorie instanceof Categorie) {
                    $categorie = new Categorie();
                    $categorie
                        ->setLibelle('À classer')
                        ->setSlug('a-classer');
                    $this->entityManager->persist($categorie);
                }
            }
        }

        $edition = null;
        if (!empty($payload['editionSlug']) && is_string($payload['editionSlug'])) {
            $edition = $editionRepository->findOneBy(['slug' => trim($payload['editionSlug'])]);
        } elseif (!empty($payload['editionId']) && is_numeric($payload['editionId'])) {
            $edition = $editionRepository->find((int) $payload['editionId']);
        } elseif (!empty($payload['editionNom']) && is_string($payload['editionNom'])) {
            $editionNom = trim($payload['editionNom']);
            if ($editionNom !== '') {
                $edition = $editionRepository->findOneBy(['nom' => $editionNom]);
                if (!$edition instanceof Edition) {
                    $slugEdition = strtolower(trim((string) preg_replace('/[^a-zA-Z0-9]+/', '-', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $editionNom) ?: $editionNom), '-'));
                    if ($slugEdition === '') {
                        $slugEdition = 'edition-' . uniqid();
                    }

                    $edition = new Edition();
                    $edition
                        ->setNom($editionNom)
                        ->setSlug($slugEdition);
                    $this->entityManager->persist($edition);
                }
            }
        }

        $isbn = isset($payload['isbn']) && is_string($payload['isbn']) && trim($payload['isbn']) !== ''
            ? strtoupper(trim($payload['isbn']))
            : null;

        $anneeParution = null;
        if (isset($payload['anneeParution']) && $payload['anneeParution'] !== '' && is_numeric($payload['anneeParution'])) {
            $anneeInt = (int) $payload['anneeParution'];
            if ($anneeInt >= 1000 && $anneeInt <= 2100) {
                $anneeParution = $anneeInt;
            }
        }

        $couvertureUrl = isset($payload['couvertureUrl']) && is_string($payload['couvertureUrl']) && trim($payload['couvertureUrl']) !== ''
            ? trim($payload['couvertureUrl'])
            : null;

        $resume = isset($payload['resume']) && is_string($payload['resume']) && trim($payload['resume']) !== ''
            ? trim($payload['resume'])
            : null;

        $notePerso = isset($payload['notePerso']) && is_string($payload['notePerso']) && trim($payload['notePerso']) !== ''
            ? trim($payload['notePerso'])
            : null;

        $possedesAuteur = $livreRepository->findBy([
            'membre' => $membre,
            'auteur' => $auteur,
        ]);
        $titreNorm = $this->normalizeTitle($titre);
        foreach ($possedesAuteur as $existant) {
            if ($isbn !== null && $existant->getIsbn() && strtoupper(trim($existant->getIsbn())) === $isbn) {
                return $this->json(['error' => 'Un livre avec cet ISBN existe déjà dans ta bibliothèque.'], 409);
            }
            if ($titreNorm !== '' && $this->normalizeTitle((string) $existant->getTitre()) === $titreNorm) {
                return $this->json(['error' => 'Ce livre figure déjà dans ta bibliothèque.'], 409);
            }
        }

        $photoBase64 = isset($payload['photoCouvertureBase64']) && is_string($payload['photoCouvertureBase64'])
            ? trim($payload['photoCouvertureBase64'])
            : '';
        $photoMimeType = isset($payload['photoCouvertureMimeType']) && is_string($payload['photoCouvertureMimeType']) && trim($payload['photoCouvertureMimeType']) !== ''
            ? trim($payload['photoCouvertureMimeType'])
            : 'image/jpeg';

        if ($photoBase64 !== '') {
            $cleanOnlineCover = $this->geminiBibliographieService->findCoverUrl(
                $titre,
                (string) $auteur->getNomComplet(),
                $isbn,
                $couvertureUrl
            );

            if ($cleanOnlineCover !== null) {
                $couvertureUrl = $cleanOnlineCover;
            } else {
                $savedLocalPath = $this->saveUploadedCoverImage(
                    (string) $membre->getSlug(),
                    $photoBase64,
                    $photoMimeType
                );
                if ($savedLocalPath !== null) {
                    $couvertureUrl = $savedLocalPath;
                }
            }
        }

        $livre = new Livre();
        $livre
            ->setMembre($membre)
            ->setAuteur($auteur)
            ->setCategorie($categorie)
            ->setEdition($edition)
            ->setTitre($titre)
            ->setIsbn($isbn)
            ->setAnneeParution($anneeParution)
            ->setCouvertureUrl($couvertureUrl)
            ->setResume($resume)
            ->setNotePerso($notePerso)
            ->setDateAjout(new \DateTime());

        $this->entityManager->persist($livre);
        $this->entityManager->flush();

        return $this->json([
            'livre' => [
                'id' => $livre->getId(),
                'titre' => $livre->getTitre(),
                'resume' => $livre->getResume(),
                'couvertureUrl' => $this->resolveCouvertureUrl($livre->getCouvertureUrl(), $livre->getIsbn()),
                'isbn' => $livre->getIsbn(),
                'anneeParution' => $livre->getAnneeParution(),
                'notePerso' => $livre->getNotePerso(),
                'dateAjout' => $livre->getDateAjout()?->format(\DateTimeInterface::ATOM),
                'statut' => 'own',
                'auteur' => [
                    'id' => $auteur->getId(),
                    'nomComplet' => $auteur->getNomComplet(),
                    'slug' => $auteur->getSlug(),
                ],
                'categorie' => [
                    'id' => $categorie->getId(),
                    'libelle' => $categorie->getLibelle(),
                    'slug' => $categorie->getSlug(),
                ],
                'edition' => $edition ? [
                    'id' => $edition->getId(),
                    'nom' => $edition->getNom(),
                    'slug' => $edition->getSlug(),
                ] : null,
            ],
        ], 201);
    }

    #[Route('/membres/{slug}/livres/{id}', name: 'membre_livre_update', methods: ['PATCH', 'PUT'])]
    public function modifierLivreMembre(
        #[MapEntity(mapping: ['slug' => 'slug'])] Membre $membre,
        Livre $livre,
        Request $request,
        LivreRepository $livreRepository,
        AuteurRepository $auteurRepository,
        CategorieRepository $categorieRepository,
        EditionRepository $editionRepository,
    ): JsonResponse {
        if ($livre->getMembre()?->getId() !== $membre->getId()) {
            return $this->json(['error' => 'Ce livre n’appartient pas à ce membre.'], 404);
        }

        $payload = json_decode($request->getContent(), true);
        if (!is_array($payload)) {
            return $this->json(['error' => 'Corps JSON invalide.'], 400);
        }

        $titre = $livre->getTitre() ?? '';
        if (array_key_exists('titre', $payload)) {
            $titre = is_string($payload['titre']) ? trim($payload['titre']) : '';
            if ($titre === '') {
                return $this->json(['error' => 'Le titre du livre est obligatoire.'], 400);
            }
            $livre->setTitre($titre);
        }

        $auteur = $livre->getAuteur();
        if (!empty($payload['auteurSlug']) && is_string($payload['auteurSlug'])) {
            $trouve = $auteurRepository->findOneBy(['slug' => trim($payload['auteurSlug'])]);
            if ($trouve instanceof Auteur) {
                $auteur = $trouve;
            }
        } elseif (!empty($payload['auteurId']) && is_numeric($payload['auteurId'])) {
            $trouve = $auteurRepository->find((int) $payload['auteurId']);
            if ($trouve instanceof Auteur) {
                $auteur = $trouve;
            }
        } elseif (array_key_exists('auteurNom', $payload) && is_string($payload['auteurNom'])) {
            $auteurNom = trim($payload['auteurNom']);
            if ($auteurNom === '') {
                return $this->json(['error' => "L'auteur est obligatoire."], 400);
            }
            $trouve = $auteurRepository->findOneBy(['nomComplet' => $auteurNom]);
            if (!$trouve instanceof Auteur) {
                $slugAuteur = strtolower(trim((string) preg_replace('/[^a-zA-Z0-9]+/', '-', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $auteurNom) ?: $auteurNom), '-'));
                if ($slugAuteur === '') {
                    $slugAuteur = 'auteur-' . uniqid();
                }
                $trouve = (new Auteur())
                    ->setNomComplet($auteurNom)
                    ->setSlug($slugAuteur);
                $this->entityManager->persist($trouve);
            }
            $auteur = $trouve;
        }
        if ($auteur instanceof Auteur) {
            $livre->setAuteur($auteur);
        }

        $categorie = $livre->getCategorie();
        if (!empty($payload['categorieSlug']) && is_string($payload['categorieSlug'])) {
            $trouve = $categorieRepository->findOneBy(['slug' => trim($payload['categorieSlug'])]);
            if ($trouve instanceof Categorie) {
                $categorie = $trouve;
            }
        } elseif (!empty($payload['categorieId']) && is_numeric($payload['categorieId'])) {
            $trouve = $categorieRepository->find((int) $payload['categorieId']);
            if ($trouve instanceof Categorie) {
                $categorie = $trouve;
            }
        } elseif (array_key_exists('categorieLibelle', $payload) && is_string($payload['categorieLibelle'])) {
            $categorieLibelle = trim($payload['categorieLibelle']);
            if ($categorieLibelle !== '') {
                $slugCategorie = strtolower(trim((string) preg_replace('/[^a-zA-Z0-9]+/', '-', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $categorieLibelle) ?: $categorieLibelle), '-'));
                if ($slugCategorie === '') {
                    $slugCategorie = 'categorie-' . uniqid();
                }
                $trouve = $categorieRepository->findOneBy(['slug' => $slugCategorie]);
                if (!$trouve instanceof Categorie) {
                    $trouve = (new Categorie())
                        ->setLibelle($categorieLibelle)
                        ->setSlug($slugCategorie);
                    $this->entityManager->persist($trouve);
                }
                $categorie = $trouve;
            }
        }
        if ($categorie instanceof Categorie) {
            $livre->setCategorie($categorie);
        }

        if (array_key_exists('editionSlug', $payload) || array_key_exists('editionId', $payload) || array_key_exists('editionNom', $payload)) {
            $edition = null;
            if (!empty($payload['editionSlug']) && is_string($payload['editionSlug'])) {
                $edition = $editionRepository->findOneBy(['slug' => trim($payload['editionSlug'])]);
            } elseif (!empty($payload['editionId']) && is_numeric($payload['editionId'])) {
                $edition = $editionRepository->find((int) $payload['editionId']);
            } elseif (!empty($payload['editionNom']) && is_string($payload['editionNom'])) {
                $editionNom = trim($payload['editionNom']);
                if ($editionNom !== '') {
                    $edition = $editionRepository->findOneBy(['nom' => $editionNom]);
                    if (!$edition instanceof Edition) {
                        $slugEdition = strtolower(trim((string) preg_replace('/[^a-zA-Z0-9]+/', '-', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $editionNom) ?: $editionNom), '-'));
                        if ($slugEdition === '') {
                            $slugEdition = 'edition-' . uniqid();
                        }
                        $edition = (new Edition())
                            ->setNom($editionNom)
                            ->setSlug($slugEdition);
                        $this->entityManager->persist($edition);
                    }
                }
            }
            $livre->setEdition($edition);
        }

        if (array_key_exists('isbn', $payload)) {
            $isbn = is_string($payload['isbn']) && trim($payload['isbn']) !== ''
                ? strtoupper(trim($payload['isbn']))
                : null;
            $livre->setIsbn($isbn);
        } else {
            $isbn = $livre->getIsbn();
        }

        if (array_key_exists('anneeParution', $payload)) {
            $anneeParution = null;
            if ($payload['anneeParution'] !== null && $payload['anneeParution'] !== '' && is_numeric($payload['anneeParution'])) {
                $anneeInt = (int) $payload['anneeParution'];
                if ($anneeInt >= 1000 && $anneeInt <= 2100) {
                    $anneeParution = $anneeInt;
                }
            }
            $livre->setAnneeParution($anneeParution);
        }

        if (array_key_exists('couvertureUrl', $payload)) {
            $couvertureUrl = is_string($payload['couvertureUrl']) && trim($payload['couvertureUrl']) !== ''
                ? trim($payload['couvertureUrl'])
                : null;
            $livre->setCouvertureUrl($couvertureUrl);
        }

        if (array_key_exists('resume', $payload)) {
            $resume = is_string($payload['resume']) && trim($payload['resume']) !== ''
                ? trim($payload['resume'])
                : null;
            $livre->setResume($resume);
        }

        if (array_key_exists('notePerso', $payload)) {
            $notePerso = is_string($payload['notePerso']) && trim($payload['notePerso']) !== ''
                ? trim($payload['notePerso'])
                : null;
            $livre->setNotePerso($notePerso);
        }

        if ($auteur instanceof Auteur) {
            $possedesAuteur = $livreRepository->findBy([
                'membre' => $membre,
                'auteur' => $auteur,
            ]);
            $titreNorm = $this->normalizeTitle($titre);
            foreach ($possedesAuteur as $existant) {
                if ($existant->getId() === $livre->getId()) {
                    continue;
                }
                if ($isbn !== null && $existant->getIsbn() && strtoupper(trim($existant->getIsbn())) === $isbn) {
                    return $this->json(['error' => 'Un autre livre avec cet ISBN existe déjà dans ta bibliothèque.'], 409);
                }
                if ($titreNorm !== '' && $this->normalizeTitle((string) $existant->getTitre()) === $titreNorm) {
                    return $this->json(['error' => 'Un autre livre avec ce titre figure déjà dans ta bibliothèque.'], 409);
                }
            }
        }

        $photoBase64 = isset($payload['photoCouvertureBase64']) && is_string($payload['photoCouvertureBase64'])
            ? trim($payload['photoCouvertureBase64'])
            : '';
        $photoMimeType = isset($payload['photoCouvertureMimeType']) && is_string($payload['photoCouvertureMimeType']) && trim($payload['photoCouvertureMimeType']) !== ''
            ? trim($payload['photoCouvertureMimeType'])
            : 'image/jpeg';

        if ($photoBase64 !== '') {
            $couvertureActuelle = $livre->getCouvertureUrl();
            $cleanOnlineCover = $this->geminiBibliographieService->findCoverUrl(
                (string) $livre->getTitre(),
                (string) ($livre->getAuteur()?->getNomComplet() ?? ''),
                $livre->getIsbn(),
                $couvertureActuelle
            );

            if ($cleanOnlineCover !== null) {
                $livre->setCouvertureUrl($cleanOnlineCover);
                $this->deleteLocalCoverIfUnused($couvertureActuelle);
            } else {
                $savedLocalPath = $this->saveUploadedCoverImage(
                    (string) $membre->getSlug(),
                    $photoBase64,
                    $photoMimeType,
                    $couvertureActuelle
                );
                if ($savedLocalPath !== null) {
                    $livre->setCouvertureUrl($savedLocalPath);
                }
            }
        }

        $this->entityManager->flush();

        $categorieFinale = $livre->getCategorie();
        $editionFinale = $livre->getEdition();
        $auteurFinal = $livre->getAuteur();

        return $this->json([
            'livre' => [
                'id' => $livre->getId(),
                'titre' => $livre->getTitre(),
                'resume' => $livre->getResume(),
                'couvertureUrl' => $this->resolveCouvertureUrl($livre->getCouvertureUrl(), $livre->getIsbn()),
                'isbn' => $livre->getIsbn(),
                'anneeParution' => $livre->getAnneeParution(),
                'notePerso' => $livre->getNotePerso(),
                'dateAjout' => $livre->getDateAjout()?->format(\DateTimeInterface::ATOM),
                'statut' => 'own',
                'auteur' => $auteurFinal ? [
                    'id' => $auteurFinal->getId(),
                    'nomComplet' => $auteurFinal->getNomComplet(),
                    'slug' => $auteurFinal->getSlug(),
                ] : null,
                'categorie' => $categorieFinale ? [
                    'id' => $categorieFinale->getId(),
                    'libelle' => $categorieFinale->getLibelle(),
                    'slug' => $categorieFinale->getSlug(),
                ] : null,
                'edition' => $editionFinale ? [
                    'id' => $editionFinale->getId(),
                    'nom' => $editionFinale->getNom(),
                    'slug' => $editionFinale->getSlug(),
                ] : null,
            ],
        ]);
    }

    #[Route('/membres/{slug}/livres/identifier-ia', name: 'membre_livre_identifier_ia', methods: ['POST'])]
    public function identifierLivreParIa(
        #[MapEntity(mapping: ['slug' => 'slug'])] Membre $membre,
        Request $request,
    ): JsonResponse {
        $payload = json_decode($request->getContent(), true);
        if (!is_array($payload)) {
            return $this->json(['error' => 'Corps JSON invalide.'], 400);
        }

        $isbnRaw = isset($payload['isbn']) && is_string($payload['isbn']) ? trim($payload['isbn']) : '';
        $isbnClean = $isbnRaw !== '' ? strtoupper((string) preg_replace('/[^0-9Xx]/', '', $isbnRaw)) : '';

        $imageBase64 = isset($payload['imageBase64']) && is_string($payload['imageBase64'])
            ? trim($payload['imageBase64'])
            : '';
        $imageMimeType = isset($payload['imageMimeType']) && is_string($payload['imageMimeType']) && trim($payload['imageMimeType']) !== ''
            ? trim($payload['imageMimeType'])
            : 'image/jpeg';

        if ($isbnClean === '' && $imageBase64 === '') {
            return $this->json(['error' => 'Fournis un ISBN ou une photo de couverture.'], 400);
        }

        if (str_contains($imageBase64, ',')) {
            $parts = explode(',', $imageBase64, 2);
            $imageBase64 = $parts[1] ?? '';
        }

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
            $gb = $this->lookupIsbnGoogleBooks($isbnClean);
            if ($gb !== null) {
                foreach ($gb as $k => $v) {
                    if ($v !== null && $v !== '') {
                        $suggestion[$k] = $v;
                    }
                }
            }

            if ($suggestion['titre'] === null || $suggestion['auteurNom'] === null) {
                $ol = $this->lookupIsbnOpenLibrary($isbnClean);
                if ($ol !== null) {
                    foreach ($ol as $k => $v) {
                        if ($v !== null && $v !== '' && ($suggestion[$k] ?? null) === null) {
                            $suggestion[$k] = $v;
                        }
                    }
                }
            }

            if ($suggestion['titre'] === null || $suggestion['auteurNom'] === null) {
                $web = $this->lookupIsbnWebSearch($isbnClean);
                if ($web !== null) {
                    foreach ($web as $k => $v) {
                        if ($v !== null && $v !== '' && ($suggestion[$k] ?? null) === null) {
                            $suggestion[$k] = $v;
                        }
                    }
                }
            }
        }

        // 2. Analyse image (1re de couverture / code-barres) via Gemini
        if ($imageBase64 !== '') {
            $apiKey = $_ENV['GEMINI_API_KEY'] ?? $_SERVER['GEMINI_API_KEY'] ?? null;
            if (is_string($apiKey) && trim($apiKey) !== '') {
                $contexteIsbn = $isbnClean !== '' ? " (ISBN : {$isbnClean})" : '';
                $instruction = "Analyse cette photo de livre (1re de couverture ou code-barres){$contexteIsbn}. "
                    . "Identifie le livre en français et retourne UNIQUEMENT un JSON valide : "
                    . '{"titre":string|null,"auteurNom":string|null,"categorieLibelle":string|null,"editionNom":string|null,"anneeParution":number|null,"isbn":string|null,"couvertureUrl":string|null,"resume":string|null}. '
                    . "Rédige un résumé court en français (2-3 phrases). Mets null si inconnu.";

                $models = ['gemini-3.5-flash-lite', 'gemini-3.8-flash'];
                foreach ($models as $model) {
                    try {
                        $response = $this->httpClient->request(
                            'POST',
                            sprintf('https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent', $model),
                            [
                                'query' => ['key' => trim($apiKey)],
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
                        if (preg_match('/\{[\s\S]*\}/', $clean, $m)) {
                            $parsed = json_decode($m[0], true);
                            if (is_array($parsed)) {
                                foreach (['titre', 'auteurNom', 'categorieLibelle', 'editionNom', 'isbn', 'couvertureUrl', 'resume'] as $field) {
                                    if (!empty($parsed[$field]) && is_string($parsed[$field]) && trim($parsed[$field]) !== '') {
                                        $val = trim($parsed[$field]);
                                        if ($field === 'isbn') {
                                            $val = strtoupper((string) preg_replace('/[^0-9Xx]/', '', $val));
                                        }
                                        if ($field === 'couvertureUrl') {
                                            $val = (string) preg_replace('/^http:/i', 'https:', $val);
                                        }
                                        $suggestion[$field] = $val;
                                    }
                                }
                                if (isset($parsed['anneeParution']) && is_numeric($parsed['anneeParution'])) {
                                    $y = (int) $parsed['anneeParution'];
                                    if ($y >= 1000 && $y <= 2100) {
                                        $suggestion['anneeParution'] = $y;
                                    }
                                }
                                break;
                            }
                        }
                    } catch (\Throwable) {
                        // Passe au modèle suivant
                    }
                }
            }
        }

        if ($suggestion['titre'] === null && $suggestion['auteurNom'] === null) {
            return $this->json(['error' => "Aucune fiche trouvée pour cet ISBN ou cette image."], 422);
        }

        if ($suggestion['titre'] !== null && $suggestion['auteurNom'] !== null) {
            $suggestion['couvertureUrl'] = $this->geminiBibliographieService->findCoverUrl(
                (string) $suggestion['titre'],
                (string) $suggestion['auteurNom'],
                $suggestion['isbn'],
                $suggestion['couvertureUrl']
            );
        }

        return $this->json(['suggestion' => $suggestion]);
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