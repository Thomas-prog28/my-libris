<?php

namespace App\Service;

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
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\String\Slugger\SluggerInterface;

final class LivreCatalogService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly LivreRepository $livreRepository,
        private readonly AuteurRepository $auteurRepository,
        private readonly CategorieRepository $categorieRepository,
        private readonly EditionRepository $editionRepository,
        private readonly LivreCatalogueExterneRepository $catalogueExterneRepository,
        private readonly BookLookupService $bookLookupService,
        private readonly CoverService $coverService,
        private readonly GeminiBibliographieService $geminiBibliographieService,
        private readonly SluggerInterface $slugger,
    ) {}

    public function slugify(string $value): string
    {
        return $this->slugger->slug($value)->lower()->toString();
    }

    public function normalizeTitle(string $titre): string
    {
        $lower = mb_strtolower(trim($titre), 'UTF-8');
        $cleaned = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $lower) ?? $lower;

        return preg_replace('/\s+/u', ' ', trim($cleaned)) ?? trim($cleaned);
    }

    /**
     * @return array<string, mixed>
     */
    public function serializeLivre(Livre $livre): array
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

    /**
     * Synchronise les livres externes d'un auteur en base si le cache est absent ou périmé (> 7 jours),
     * puis retourne les entrées non possédées par le membre.
     *
     * @param Livre[] $livresPossedesAuteur
     * @return array<int, array<string, mixed>>
     */
    public function buildNoOwnBooks(Auteur $auteur, array $livresPossedesAuteur): array
    {
        /** @var LivreCatalogueExterne[] $entreesExternes */
        $entreesExternes = $this->catalogueExterneRepository->findBy(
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

                $ext = (new LivreCatalogueExterne())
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

    /**
     * Retourne 'isbn' ou 'title' si un doublon existe déjà chez ce membre pour cet auteur, sinon null.
     */
    public function detectDuplicateType(
        Membre $membre,
        Auteur $auteur,
        string $titre,
        ?string $isbn,
        ?int $excludeLivreId = null,
    ): ?string {
        $possedesAuteur = $this->livreRepository->findBy([
            'membre' => $membre,
            'auteur' => $auteur,
        ]);

        $cleanIsbn = $isbn !== null && trim($isbn) !== '' ? strtoupper(trim($isbn)) : null;
        $titreNorm = $this->normalizeTitle($titre);

        foreach ($possedesAuteur as $existant) {
            if ($excludeLivreId !== null && $existant->getId() === $excludeLivreId) {
                continue;
            }

            $isbnExistant = $existant->getIsbn() ? strtoupper(trim($existant->getIsbn())) : null;
            if ($cleanIsbn !== null && $isbnExistant !== null && $isbnExistant === $cleanIsbn) {
                return 'isbn';
            }

            if ($titreNorm !== '' && $this->normalizeTitle((string) $existant->getTitre()) === $titreNorm) {
                return 'title';
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function resolveAuteurForCreate(array $payload): ?Auteur
    {
        $auteur = $this->findAuteurFromPayload($payload);
        if ($auteur instanceof Auteur) {
            return $auteur;
        }

        $auteurNom = isset($payload['auteurNom']) && is_string($payload['auteurNom'])
            ? trim($payload['auteurNom'])
            : '';

        return $auteurNom !== '' ? $this->findOrCreateAuteurByName($auteurNom) : null;
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function resolveAuteurForUpdate(array $payload, ?Auteur $current, bool &$emptyNameSubmitted = false): ?Auteur
    {
        $emptyNameSubmitted = false;

        $found = $this->findAuteurFromPayload($payload);
        if ($found instanceof Auteur) {
            return $found;
        }

        if (
            empty($payload['auteurSlug'])
            && empty($payload['auteurId'])
            && array_key_exists('auteurNom', $payload)
            && is_string($payload['auteurNom'])
        ) {
            $auteurNom = trim($payload['auteurNom']);
            if ($auteurNom === '') {
                $emptyNameSubmitted = true;
                return $current;
            }

            return $this->findOrCreateAuteurByName($auteurNom);
        }

        return $current;
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function resolveCategorie(
        array $payload,
        ?Categorie $current = null,
        bool $fallbackToDefault = false,
    ): ?Categorie {
        if (!empty($payload['categorieSlug']) && is_string($payload['categorieSlug'])) {
            $found = $this->categorieRepository->findOneBy(['slug' => trim($payload['categorieSlug'])]);
            if ($found instanceof Categorie) {
                return $found;
            }
        } elseif (!empty($payload['categorieId']) && is_numeric($payload['categorieId'])) {
            $found = $this->categorieRepository->find((int) $payload['categorieId']);
            if ($found instanceof Categorie) {
                return $found;
            }
        }

        if (array_key_exists('categorieLibelle', $payload) && is_string($payload['categorieLibelle'])) {
            $libelle = trim($payload['categorieLibelle']);
            if ($libelle !== '') {
                $slug = $this->slugify($libelle) ?: 'categorie-' . uniqid();
                $categorie = $this->categorieRepository->findOneBy(['slug' => $slug]);
                if (!$categorie instanceof Categorie) {
                    $categorie = (new Categorie())
                        ->setLibelle($libelle)
                        ->setSlug($slug);
                    $this->entityManager->persist($categorie);
                }

                return $categorie;
            }
        }

        return $fallbackToDefault ? $this->getOrCreateDefaultCategorie() : $current;
    }

    public function getOrCreateDefaultCategorie(): Categorie
    {
        $categorie = $this->categorieRepository->findOneBy([], ['id' => 'ASC']);
        if ($categorie instanceof Categorie) {
            return $categorie;
        }

        $categorie = (new Categorie())
            ->setLibelle('À classer')
            ->setSlug('a-classer');
        $this->entityManager->persist($categorie);

        return $categorie;
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function resolveEdition(array $payload): ?Edition
    {
        if (!empty($payload['editionSlug']) && is_string($payload['editionSlug'])) {
            return $this->editionRepository->findOneBy(['slug' => trim($payload['editionSlug'])]);
        }

        if (!empty($payload['editionId']) && is_numeric($payload['editionId'])) {
            return $this->editionRepository->find((int) $payload['editionId']);
        }

        if (!empty($payload['editionNom']) && is_string($payload['editionNom'])) {
            $editionNom = trim($payload['editionNom']);
            if ($editionNom !== '') {
                $edition = $this->editionRepository->findOneBy(['nom' => $editionNom]);
                if (!$edition instanceof Edition) {
                    $slug = $this->slugify($editionNom) ?: 'edition-' . uniqid();
                    $edition = (new Edition())
                        ->setNom($editionNom)
                        ->setSlug($slug);
                    $this->entityManager->persist($edition);
                }

                return $edition;
            }
        }

        return null;
    }

    public function resolveUploadedCover(
        string $membreSlug,
        string $titre,
        string $auteurNom,
        ?string $isbn,
        ?string $currentOrExistingUrl,
        string $photoBase64,
        string $photoMimeType,
        bool $deleteOldLocalOnOnlineHit = false,
    ): ?string {
        $cleanOnlineCover = $this->geminiBibliographieService->findCoverUrl(
            $titre,
            $auteurNom,
            $isbn,
            $currentOrExistingUrl
        );

        if ($cleanOnlineCover !== null) {
            if ($deleteOldLocalOnOnlineHit) {
                $this->coverService->deleteLocalCoverIfUnused($currentOrExistingUrl);
            }

            return $cleanOnlineCover;
        }

        return $this->coverService->saveUploadedCoverImage(
            $membreSlug,
            $photoBase64,
            $photoMimeType,
            $deleteOldLocalOnOnlineHit ? $currentOrExistingUrl : null
        ) ?? $currentOrExistingUrl;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function findAuteurFromPayload(array $payload): ?Auteur
    {
        if (!empty($payload['auteurSlug']) && is_string($payload['auteurSlug'])) {
            return $this->auteurRepository->findOneBy(['slug' => trim($payload['auteurSlug'])]);
        }

        if (!empty($payload['auteurId']) && is_numeric($payload['auteurId'])) {
            return $this->auteurRepository->find((int) $payload['auteurId']);
        }

        return null;
    }

    private function findOrCreateAuteurByName(string $auteurNom): Auteur
    {
        $auteur = $this->auteurRepository->findOneBy(['nomComplet' => $auteurNom]);
        if ($auteur instanceof Auteur) {
            return $auteur;
        }

        $slug = $this->slugify($auteurNom) ?: 'auteur-' . uniqid();
        $auteur = (new Auteur())
            ->setNomComplet($auteurNom)
            ->setSlug($slug);
        $this->entityManager->persist($auteur);

        return $auteur;
    }
}
