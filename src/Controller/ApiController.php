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
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api', name: 'api_')]
final class ApiController extends AbstractController
{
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
            ->addSelect('c')
            ->leftJoin('l.auteur', 'a')
            // ->addSelect('a')
            ->leftJoin('l.edition', 'e')
            ->addSelect('e')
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

        $livresData = array_map(static fn(Livre $livre): array => [
            'id' => $livre->getId(),
            'titre' => $livre->getTitre(),
            'resume' => $livre->getResume(),
            'couvertureUrl' => $livre->getCouvertureUrl(),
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
        ], $livres);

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

        $own = array_map(static fn(Livre $livre): array => [
            'id' => $livre->getId(),
            'titre' => $livre->getTitre(),
            'anneeParution' => $livre->getAnneeParution(),
            'isbn' => $livre->getIsbn(),
            'couvertureUrl' => $livre->getCouvertureUrl(),
            'statut' => 'own',
        ], $livresPossedes);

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
                    'couvertureUrl' => $ext->getCouvertureUrl(),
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
