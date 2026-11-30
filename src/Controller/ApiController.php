<?php

namespace App\Controller;

use App\Entity\Auteur;
use App\Entity\Livre;
use App\Entity\LivreCatalogueExterne;
use App\Entity\Membre;
use App\Repository\LivreCatalogueExterneRepository;
use App\Repository\LivreRepository;
use App\Repository\MembreRepository;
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

                // Force HTTPS et retire l'effet de courbure/bordure si présent
                return preg_replace('/^http:/i', 'https:', trim($cover));
            } catch (\Throwable) {
                return null;
            }
        });
    }

    private function hasOpenLibraryCover(string $isbn): bool
    {
        $cacheKey = 'openlibrary_cover_exists_' . $isbn;

        return $this->cache->get($cacheKey, function (CacheItemInterface $item) use ($isbn): bool {
            $item->expiresAfter(60 * 60 * 24 * 30); // 30 jours

            try {
                $url = sprintf('https://covers.openlibrary.org/b/isbn/%s-L.jpg?default=false', $isbn);
                $response = $this->httpClient->request('HEAD', $url, [
                    'timeout' => 2.0,
                ]);

                return $response->getStatusCode() === 200;
            } catch (\Throwable) {
                return false;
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

                // 1. Google Books (avec cache 30 jours)
                $googleCover = $this->fetchGoogleBooksCoverUrl($isbnNormalized);
                if ($googleCover !== null) {
                    return $googleCover;
                }

                // 2. Open Library en direct (sans HEAD bloquant côté serveur)
                return sprintf(
                    'https://covers.openlibrary.org/b/isbn/%s-L.jpg?default=false',
                    $isbnNormalized
                );
            }
        }

        return null;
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

        return $this->json([
            'membre' => [
                'id' => $membre->getId(),
                'prenom' => $membre->getPrenom(),
                'slug' => $membre->getSlug(),
                'couleurBadge' => $membre->getCouleurBadge(),
                'avatarIcone' => $membre->getAvatarIcone(),
            ],
            'livres' => $livresData,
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

        /** @var LivreCatalogueExterne[] $entreesExternes */
        $entreesExternes = $catalogueExterneRepository->findBy(
            ['auteur' => $auteur],
            ['anneeParution' => 'ASC', 'titre' => 'ASC']
        );

        $normalize = static fn(string $titre): string => mb_strtolower(trim($titre));

        $titresOuIsbnPossedes = [];
        foreach ($livresPossedes as $livre) {
            $titresOuIsbnPossedes['titre:' . $normalize((string) $livre->getTitre())] = true;
            if ($livre->getIsbn()) {
                $titresOuIsbnPossedes['isbn:' . trim($livre->getIsbn())] = true;
            }
        }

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

        $noOwn = [];
        foreach ($entreesExternes as $ext) {
            $parTitre = isset($titresOuIsbnPossedes['titre:' . $normalize((string) $ext->getTitre())]);
            $parIsbn = $ext->getIsbn() && isset($titresOuIsbnPossedes['isbn:' . trim($ext->getIsbn())]);

            if (!$parTitre && !$parIsbn) {
                $noOwn[] = [
                    'id' => $ext->getId(),
                    'titre' => $ext->getTitre(),
                    'anneeParution' => $ext->getAnneeParution(),
                    'isbn' => $ext->getIsbn(),
                    'couvertureUrl' => $this->resolveCouvertureUrl($ext->getCouvertureUrl(), $ext->getIsbn()),
                    'source' => $ext->getSource(),
                    'statut' => 'no-own',
                ];
            }
        }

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
}
