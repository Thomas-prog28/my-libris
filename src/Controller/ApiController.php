<?php

namespace App\Controller;

use App\Entity\Auteur;
use App\Entity\Categorie;
use App\Entity\Livre;
use App\Entity\LivreCatalogueExterne;
use App\Entity\Membre;
use App\Repository\AuteurRepository;
use App\Repository\CategorieRepository;
use App\Repository\LivreCatalogueExterneRepository;
use App\Repository\LivreRepository;
use App\Repository\MembreRepository;
use App\Service\GeminiBibliographieService;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Cache\CacheItemInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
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
    ) {}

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

    private function resolveCouvertureUrl(?string $couvertureUrl, ?string $isbn): ?string
    {
        if ($couvertureUrl !== null && trim($couvertureUrl) !== '') {
            return trim($couvertureUrl);
        }

        if ($isbn !== null && trim($isbn) !== '') {
            $cleanIsbn = preg_replace('/[^0-9Xx]/', '', $isbn);
            if (is_string($cleanIsbn) && $cleanIsbn !== '') {
                $isbnNormalized = strtoupper($cleanIsbn);

                $googleCover = $this->fetchGoogleBooksCoverUrl($isbnNormalized);
                if ($googleCover !== null) {
                    return $googleCover;
                }

                return sprintf(
                    'https://covers.openlibrary.org/b/isbn/%s-L.jpg?default=false',
                    $isbnNormalized
                );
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

        // Évite les doublons si le membre possède déjà ce livre (par ISBN ou titre normalisé)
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

        // Catégorie obligatoire (NOT NULL) : prend la première catégorie existante ou en crée une par défaut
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
}
