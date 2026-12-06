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
use App\Service\BookLookupService;
use App\Service\CoverService;
use App\Service\GeminiBibliographieService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\String\Slugger\SluggerInterface;

#[Route('/api', name: 'api_')]
final class ApiController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly GeminiBibliographieService $geminiBibliographieService,
        private readonly CoverService $coverService,
        private readonly BookLookupService $bookLookupService,
        private readonly SluggerInterface $slugger,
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

        $baseSlug = $this->slugify($prenom) ?: 'membre';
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

    private function slugify(string $value): string
    {
        return $this->slugger->slug($value)->lower()->toString();
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeLivre(Livre $livre): array
    {
        $auteur = $livre->getAuteur();
        $categorie = $livre->getCategorie();
        $edition = $livre->getEdition();

        return [
            'id' => $livre->getId(),
            'titre' => $livre->getTitre(),
            'resume' => $livre->getResume(),
            'couvertureUrl' => $this->coverService->resolveCouvertureUrl($livre->getCouvertureUrl(), $livre->getIsbn()),
            'isbn' => $livre->getIsbn(),
            'anneeParution' => $livre->getAnneeParution(),
            'notePerso' => $livre->getNotePerso(),
            'dateAjout' => $livre->getDateAjout()?->format(\DateTimeInterface::ATOM),
            'statut' => 'own',
            'auteur' => $auteur ? [
                'id' => $auteur->getId(),
                'nomComplet' => $auteur->getNomComplet(),
                'slug' => $auteur->getSlug(),
            ] : null,
            'categorie' => $categorie ? [
                'id' => $categorie->getId(),
                'libelle' => $categorie->getLibelle(),
                'slug' => $categorie->getSlug(),
            ] : null,
            'edition' => $edition ? [
                'id' => $edition->getId(),
                'nom' => $edition->getNom(),
                'slug' => $edition->getSlug(),
            ] : null,
        ];
    }

    private function normalizeTitle(string $titre): string
    {
        $lower = mb_strtolower(trim($titre), 'UTF-8');
        $cleaned = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $lower) ?? $lower;

        return preg_replace('/\s+/u', ' ', trim($cleaned)) ?? trim($cleaned);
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
            $fetched = $this->bookLookupService->fetchExternalBooksForAuthor((string) $auteur->getNomComplet());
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
                'couvertureUrl' => $this->coverService->resolveCouvertureUrl($ext->getCouvertureUrl(), $ext->getIsbn()),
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

        $livresData = array_map($this->serializeLivre(...), $livres);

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
                'couvertureUrl' => $this->coverService->resolveCouvertureUrl($livre->getCouvertureUrl(), $livre->getIsbn()),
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
            'livre' => $this->serializeLivre($livre),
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
                $slugAuteur = $this->slugify($auteurNom) ?: 'auteur-' . uniqid();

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
                $slugCategorie = $this->slugify($categorieLibelle) ?: 'categorie-' . uniqid();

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
                    $slugEdition = $this->slugify($editionNom) ?: 'edition-' . uniqid();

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
                $savedLocalPath = $this->coverService->saveUploadedCoverImage(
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
            'livre' => $this->serializeLivre($livre),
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
                $slugAuteur = $this->slugify($auteurNom) ?: 'auteur-' . uniqid();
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
                $slugCategorie = $this->slugify($categorieLibelle) ?: 'categorie-' . uniqid();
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
                        $slugEdition = $this->slugify($editionNom) ?: 'edition-' . uniqid();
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
                $this->coverService->deleteLocalCoverIfUnused($couvertureActuelle);
            } else {
                $savedLocalPath = $this->coverService->saveUploadedCoverImage(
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

        return $this->json([
            'livre' => $this->serializeLivre($livre),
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

        $suggestion = $this->bookLookupService->identifyBook($isbnClean, $imageBase64, $imageMimeType);
        if ($suggestion === null) {
            return $this->json(['error' => "Aucune fiche trouvée pour cet ISBN ou cette image."], 422);
        }

        return $this->json(['suggestion' => $suggestion]);
    }
}