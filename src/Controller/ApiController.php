<?php

namespace App\Controller;

use App\Entity\Auteur;
use App\Entity\Livre;
use App\Entity\LivreCatalogueExterne;
use App\Entity\Membre;
use App\Repository\AuteurRepository;
use App\Repository\LivreCatalogueExterneRepository;
use App\Repository\LivreRepository;
use App\Repository\MembreRepository;
use App\Service\BookLookupService;
use App\Service\CoverService;
use App\Service\LivreCatalogService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api', name: 'api_')]
final class ApiController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly LivreCatalogService $livreCatalogService,
        private readonly BookLookupService $bookLookupService,
        private readonly CoverService $coverService,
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

        $prenom = $this->optionalTrimmedString($payload, 'prenom') ?? '';
        if ($prenom === '') {
            return $this->json(['error' => 'Le prénom est obligatoire.'], 400);
        }

        if (mb_strlen($prenom) > 80) {
            return $this->json(['error' => 'Le prénom ne doit pas dépasser 80 caractères.'], 400);
        }

        $baseSlug = mb_substr($this->livreCatalogService->slugify($prenom) ?: 'membre', 0, 90);
        $slug = $baseSlug;
        $suffix = 2;
        while ($membreRepository->findOneBy(['slug' => $slug]) instanceof Membre) {
            $slug = mb_substr($baseSlug, 0, 85) . '-' . $suffix;
            $suffix++;
        }

        $couleurBadge = $this->optionalTrimmedString($payload, 'couleurBadge');
        $couleurBadge = $couleurBadge !== null ? mb_substr($couleurBadge, 0, 20) : '#6d4aff';

        $avatarIcone = $this->optionalTrimmedString($payload, 'avatarIcone');
        $avatarIcone = $avatarIcone !== null ? mb_substr($avatarIcone, 0, 50) : null;

        if (isset($payload['ordreAffichage']) && $payload['ordreAffichage'] !== '' && is_numeric($payload['ordreAffichage'])) {
            $ordreAffichage = (int) $payload['ordreAffichage'];
        } else {
            $dernierMembre = $membreRepository->findOneBy([], ['ordreAffichage' => 'DESC', 'id' => 'DESC']);
            $ordreAffichage = $dernierMembre instanceof Membre ? ((int) $dernierMembre->getOrdreAffichage() + 1) : 0;
        }

        $membre = (new Membre())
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
            $qb->andWhere('c.slug = :categorieSlug')->setParameter('categorieSlug', $categorieSlug);
        }
        if ($auteurSlug !== '') {
            $qb->andWhere('a.slug = :auteurSlug')->setParameter('auteurSlug', $auteurSlug);
        }
        if ($editionSlug !== '') {
            $qb->andWhere('e.slug = :editionSlug')->setParameter('editionSlug', $editionSlug);
        }
        if ($recherche !== '') {
            $qb->andWhere('(LOWER(l.titre) LIKE :q OR LOWER(a.nomComplet) LIKE :q)')
                ->setParameter('q', '%' . $recherche . '%');
        }

        /** @var Livre[] $livres */
        $livres = $qb->getQuery()->getResult();
        $livresData = array_map($this->livreCatalogService->serializeLivre(...), $livres);

        $livresNonPossedes = [];
        if ($auteurSlug !== '') {
            $auteur = $auteurRepository->findOneBy(['slug' => $auteurSlug]);
            if ($auteur instanceof Auteur) {
                /** @var Livre[] $tousPossedesAuteur */
                $tousPossedesAuteur = $livreRepository->findBy([
                    'membre' => $membre,
                    'auteur' => $auteur,
                ]);
                $livresNonPossedes = $this->livreCatalogService->buildNoOwnBooks($auteur, $tousPossedesAuteur);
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
    ): JsonResponse {
        /** @var Livre[] $livresPossedes */
        $livresPossedes = $livreRepository->findBy(
            ['membre' => $membre, 'auteur' => $auteur],
            ['anneeParution' => 'ASC', 'titre' => 'ASC']
        );

        $own = array_map(fn(Livre $livre): array => [
            'id' => $livre->getId(),
            'titre' => $livre->getTitre(),
            'anneeParution' => $livre->getAnneeParution(),
            'isbn' => $livre->getIsbn(),
            'couvertureUrl' => $this->coverService->resolveCouvertureUrl($livre->getCouvertureUrl(), $livre->getIsbn()),
            'statut' => 'own',
        ], $livresPossedes);

        $noOwn = $this->livreCatalogService->buildNoOwnBooks($auteur, $livresPossedes);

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

        if ($this->livreCatalogService->detectDuplicateType($membre, $auteur, (string) $externe->getTitre(), $externe->getIsbn()) !== null) {
            return $this->json(['error' => 'Ce livre est déjà dans la bibliothèque du membre.'], 409);
        }

        $categorie = $this->livreCatalogService->getOrCreateDefaultCategorie();

        $livre = (new Livre())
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
            'livre' => $this->livreCatalogService->serializeLivre($livre),
        ], 201);
    }

    #[Route('/membres/{slug}/livres', name: 'membre_livre_create', methods: ['POST'])]
    public function creerLivreMembre(
        #[MapEntity(mapping: ['slug' => 'slug'])] Membre $membre,
        Request $request,
    ): JsonResponse {
        $payload = json_decode($request->getContent(), true);
        if (!is_array($payload)) {
            return $this->json(['error' => 'Corps JSON invalide.'], 400);
        }

        $titre = $this->optionalTrimmedString($payload, 'titre') ?? '';
        if ($titre === '') {
            return $this->json(['error' => 'Le titre du livre est obligatoire.'], 400);
        }

        $auteur = $this->livreCatalogService->resolveAuteurForCreate($payload);
        if (!$auteur instanceof Auteur) {
            return $this->json(['error' => "L'auteur est obligatoire."], 400);
        }

        $categorie = $this->livreCatalogService->resolveCategorie($payload, fallbackToDefault: true);
        $edition = $this->livreCatalogService->resolveEdition($payload);
        $isbnRaw = $this->optionalTrimmedString($payload, 'isbn');
        $isbn = $isbnRaw !== null ? strtoupper($isbnRaw) : null;
        $couvertureUrl = $this->optionalTrimmedString($payload, 'couvertureUrl');

        $duplicate = $this->livreCatalogService->detectDuplicateType($membre, $auteur, $titre, $isbn);
        if ($duplicate === 'isbn') {
            return $this->json(['error' => 'Un livre avec cet ISBN existe déjà dans ta bibliothèque.'], 409);
        }
        if ($duplicate === 'title') {
            return $this->json(['error' => 'Ce livre figure déjà dans ta bibliothèque.'], 409);
        }

        $photoBase64 = $this->optionalTrimmedString($payload, 'photoCouvertureBase64') ?? '';
        $photoMimeType = $this->optionalTrimmedString($payload, 'photoCouvertureMimeType') ?? 'image/jpeg';
        if ($photoBase64 !== '') {
            $couvertureUrl = $this->livreCatalogService->resolveUploadedCover(
                (string) $membre->getSlug(),
                $titre,
                (string) $auteur->getNomComplet(),
                $isbn,
                $couvertureUrl,
                $photoBase64,
                $photoMimeType,
            );
        }

        $livre = (new Livre())
            ->setMembre($membre)
            ->setAuteur($auteur)
            ->setCategorie($categorie)
            ->setEdition($edition)
            ->setTitre($titre)
            ->setIsbn($isbn)
            ->setAnneeParution($this->parseYear($payload['anneeParution'] ?? null))
            ->setCouvertureUrl($couvertureUrl)
            ->setResume($this->optionalTrimmedString($payload, 'resume'))
            ->setNotePerso($this->optionalTrimmedString($payload, 'notePerso'))
            ->setDateAjout(new \DateTime());

        $this->entityManager->persist($livre);
        $this->entityManager->flush();

        return $this->json([
            'livre' => $this->livreCatalogService->serializeLivre($livre),
        ], 201);
    }

    #[Route('/membres/{slug}/livres/{id}', name: 'membre_livre_update', methods: ['PATCH', 'PUT'])]
    public function modifierLivreMembre(
        #[MapEntity(mapping: ['slug' => 'slug'])] Membre $membre,
        Livre $livre,
        Request $request,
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
            $titre = $this->optionalTrimmedString($payload, 'titre') ?? '';
            if ($titre === '') {
                return $this->json(['error' => 'Le titre du livre est obligatoire.'], 400);
            }
            $livre->setTitre($titre);
        }

        $emptyAuthorSubmitted = false;
        $auteur = $this->livreCatalogService->resolveAuteurForUpdate($payload, $livre->getAuteur(), $emptyAuthorSubmitted);
        if ($emptyAuthorSubmitted) {
            return $this->json(['error' => "L'auteur est obligatoire."], 400);
        }
        if ($auteur instanceof Auteur) {
            $livre->setAuteur($auteur);
        }

        $categorie = $this->livreCatalogService->resolveCategorie($payload, $livre->getCategorie());
        if ($categorie !== null) {
            $livre->setCategorie($categorie);
        }

        if (array_key_exists('editionSlug', $payload) || array_key_exists('editionId', $payload) || array_key_exists('editionNom', $payload)) {
            $livre->setEdition($this->livreCatalogService->resolveEdition($payload));
        }

        if (array_key_exists('isbn', $payload)) {
            $isbnRaw = $this->optionalTrimmedString($payload, 'isbn');
            $isbn = $isbnRaw !== null ? strtoupper($isbnRaw) : null;
            $livre->setIsbn($isbn);
        } else {
            $isbn = $livre->getIsbn();
        }

        if (array_key_exists('anneeParution', $payload)) {
            $livre->setAnneeParution($this->parseYear($payload['anneeParution']));
        }
        if (array_key_exists('couvertureUrl', $payload)) {
            $livre->setCouvertureUrl($this->optionalTrimmedString($payload, 'couvertureUrl'));
        }
        if (array_key_exists('resume', $payload)) {
            $livre->setResume($this->optionalTrimmedString($payload, 'resume'));
        }
        if (array_key_exists('notePerso', $payload)) {
            $livre->setNotePerso($this->optionalTrimmedString($payload, 'notePerso'));
        }

        if ($auteur instanceof Auteur) {
            $duplicate = $this->livreCatalogService->detectDuplicateType(
                $membre,
                $auteur,
                $titre,
                $isbn,
                $livre->getId(),
            );
            if ($duplicate === 'isbn') {
                return $this->json(['error' => 'Un autre livre avec cet ISBN existe déjà dans ta bibliothèque.'], 409);
            }
            if ($duplicate === 'title') {
                return $this->json(['error' => 'Un autre livre avec ce titre figure déjà dans ta bibliothèque.'], 409);
            }
        }

        $photoBase64 = $this->optionalTrimmedString($payload, 'photoCouvertureBase64') ?? '';
        $photoMimeType = $this->optionalTrimmedString($payload, 'photoCouvertureMimeType') ?? 'image/jpeg';
        if ($photoBase64 !== '') {
            $livre->setCouvertureUrl(
                $this->livreCatalogService->resolveUploadedCover(
                    (string) $membre->getSlug(),
                    (string) $livre->getTitre(),
                    (string) ($livre->getAuteur()?->getNomComplet() ?? ''),
                    $livre->getIsbn(),
                    $livre->getCouvertureUrl(),
                    $photoBase64,
                    $photoMimeType,
                    deleteOldLocalOnOnlineHit: true,
                )
            );
        }

        $this->entityManager->flush();

        return $this->json([
            'livre' => $this->livreCatalogService->serializeLivre($livre),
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

        $isbnRaw = $this->optionalTrimmedString($payload, 'isbn') ?? '';
        $isbnClean = $isbnRaw !== '' ? strtoupper((string) preg_replace('/[^0-9Xx]/', '', $isbnRaw)) : '';

        $imageBase64 = $this->optionalTrimmedString($payload, 'imageBase64') ?? '';
        $imageMimeType = $this->optionalTrimmedString($payload, 'imageMimeType') ?? 'image/jpeg';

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

    /**
     * @param array<string, mixed> $payload
     */
    private function optionalTrimmedString(array $payload, string $key): ?string
    {
        if (!isset($payload[$key]) || !is_string($payload[$key])) {
            return null;
        }

        $trimmed = trim($payload[$key]);

        return $trimmed !== '' ? $trimmed : null;
    }

    private function parseYear(mixed $value): ?int
    {
        if ($value === null || $value === '' || !is_numeric($value)) {
            return null;
        }

        $year = (int) $value;

        return ($year >= 1000 && $year <= 2100) ? $year : null;
    }
}
