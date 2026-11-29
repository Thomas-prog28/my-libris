<?php

namespace App\DataFixtures;

use App\Entity\Auteur;
use App\Entity\Categorie;
use App\Entity\Edition;
use App\Entity\Livre;
use App\Entity\LivreCatalogueExterne;
use App\Entity\Membre;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\String\Slugger\AsciiSlugger;

class AppFixtures extends Fixture
{
    public function load(ObjectManager $manager): void
    {
        $slugger = new AsciiSlugger();
        $slugify = fn (string $text): string => strtolower($slugger->slug($text)->toString());

        // 1. Membres de la famille
        $membresData = [
            ['prenom' => 'Papa', 'couleur' => '#2563EB', 'icone' => 'book-open', 'ordre' => 1],
            ['prenom' => 'Maman', 'couleur' => '#DB2777', 'icone' => 'sparkles', 'ordre' => 2],
            ['prenom' => 'Léo', 'couleur' => '#059669', 'icone' => 'rocket', 'ordre' => 3],
            ['prenom' => 'Chloé', 'couleur' => '#D97706', 'icone' => 'star', 'ordre' => 4],
        ];

        $membres = [];
        foreach ($membresData as $data) {
            $membre = (new Membre())
                ->setPrenom($data['prenom'])
                ->setSlug($slugify($data['prenom']))
                ->setCouleurBadge($data['couleur'])
                ->setAvatarIcone($data['icone'])
                ->setOrdreAffichage($data['ordre']);
            $manager->persist($membre);
            $membres[$data['prenom']] = $membre;
        }

        // 2. Catégories
        $categories = [];
        foreach (['Science-Fiction', 'Roman', 'BD / Manga', 'Fantasy', 'Jeunesse'] as $libelle) {
            $cat = (new Categorie())
                ->setLibelle($libelle)
                ->setSlug($slugify($libelle));
            $manager->persist($cat);
            $categories[$libelle] = $cat;
        }

        // 3. Éditions
        $editions = [];
        foreach (['Gallimard', 'Folio SF', 'Glénat', 'Actes Sud', 'Pocket'] as $nom) {
            $edition = (new Edition())
                ->setNom($nom)
                ->setSlug($slugify($nom));
            $manager->persist($edition);
            $editions[$nom] = $edition;
        }

        // 4. Auteurs
        $auteursData = [
            'Frank Herbert' => 'Auteur américain de science-fiction, célèbre pour le cycle de Dune.',
            'Alain Damasio' => 'Écrivain français de science-fiction et de fantasy engagée.',
            'Eiichiro Oda' => 'Mangaka japonais, créateur de One Piece.',
            'J.K. Rowling' => 'Romancière britannique, autrice de la saga Harry Potter.',
            'Annie Ernaux' => 'Écrivaine française, prix Nobel de littérature 2022.',
        ];

        $auteurs = [];
        foreach ($auteursData as $nom => $bio) {
            $auteur = (new Auteur())
                ->setNomComplet($nom)
                ->setSlug($slugify($nom))
                ->setBiographieCourte($bio);
            $manager->persist($auteur);
            $auteurs[$nom] = $auteur;
        }

        // 5. Livres possédés (Own)
        $livresData = [
            [
                'titre' => 'Dune',
                'membre' => 'Papa',
                'auteur' => 'Frank Herbert',
                'categorie' => 'Science-Fiction',
                'edition' => 'Pocket',
                'annee' => 1965,
                'isbn' => '9782266320542',
                'resume' => 'Sur la planète désertique Arrakis, Paul Atréides doit survivre aux intrigues impériales et aux vers des sables.',
                'note' => 'Chef-d’œuvre absolu de la SF.',
            ],
            [
                'titre' => 'La Horde du Contrevent',
                'membre' => 'Papa',
                'auteur' => 'Alain Damasio',
                'categorie' => 'Science-Fiction',
                'edition' => 'Folio SF',
                'annee' => 2004,
                'isbn' => '9782070342266',
                'resume' => 'Trente-quatre marcheurs remontent vers l’Extrême-Amont contre des vents perpétuels.',
                'note' => 'Écriture incroyable.',
            ],
            [
                'titre' => 'Les Années',
                'membre' => 'Maman',
                'auteur' => 'Annie Ernaux',
                'categorie' => 'Roman',
                'edition' => 'Gallimard',
                'annee' => 2008,
                'isbn' => '9782070779222',
                'resume' => 'Une autobiographie collective traversant la société française de l’après-guerre à nos jours.',
                'note' => null,
            ],
            [
                'titre' => 'La Place',
                'membre' => 'Maman',
                'auteur' => 'Annie Ernaux',
                'categorie' => 'Roman',
                'edition' => 'Gallimard',
                'annee' => 1983,
                'isbn' => '9782070377220',
                'resume' => 'Récit sobre et poignant sur le parcours du père de l’autrice.',
                'note' => null,
            ],
            [
                'titre' => 'One Piece - Tome 1 : À l’aube d’une grande aventure',
                'membre' => 'Léo',
                'auteur' => 'Eiichiro Oda',
                'categorie' => 'BD / Manga',
                'edition' => 'Glénat',
                'annee' => 1997,
                'isbn' => '9782723488525',
                'resume' => 'Monkey D. Luffy prend la mer pour devenir le roi des pirates.',
                'note' => 'Le début de la collection !',
            ],
            [
                'titre' => 'Harry Potter à l’école des sorciers',
                'membre' => 'Chloé',
                'auteur' => 'J.K. Rowling',
                'categorie' => 'Fantasy',
                'edition' => 'Gallimard',
                'annee' => 1997,
                'isbn' => '9782070584628',
                'resume' => 'Harry découvre à 11 ans qu’il est un sorcier et rejoint Poudlard.',
                'note' => 'Relu 3 fois.',
            ],
        ];

        foreach ($livresData as $data) {
            $livre = (new Livre())
                ->setTitre($data['titre'])
                ->setMembre($membres[$data['membre']])
                ->setAuteur($auteurs[$data['auteur']])
                ->setCategorie($categories[$data['categorie']])
                ->setEdition($editions[$data['edition']])
                ->setAnneeParution($data['annee'])
                ->setIsbn($data['isbn'])
                ->setResume($data['resume'])
                ->setNotePerso($data['note'])
                ->setDateAjout(new \DateTime());
            $manager->persist($livre);
        }

        // 6. Catalogue externe (permettra d'afficher les livres "No-Own" par auteur)
        $catalogueExterneData = [
            ['titre' => 'Dune', 'auteur' => 'Frank Herbert', 'annee' => 1965, 'isbn' => '9782266320542'],
            ['titre' => 'Le Messie de Dune', 'auteur' => 'Frank Herbert', 'annee' => 1969, 'isbn' => '9782266320559'],
            ['titre' => 'Les Enfants de Dune', 'auteur' => 'Frank Herbert', 'annee' => 1976, 'isbn' => '9782266320566'],
            ['titre' => 'La Horde du Contrevent', 'auteur' => 'Alain Damasio', 'annee' => 2004, 'isbn' => '9782070342266'],
            ['titre' => 'Les Furtifs', 'auteur' => 'Alain Damasio', 'annee' => 2019, 'isbn' => '9782072930089'],
            ['titre' => 'La Zone du Dehors', 'auteur' => 'Alain Damasio', 'annee' => 1999, 'isbn' => '9782070462742'],
            ['titre' => 'One Piece - Tome 1 : À l’aube d’une grande aventure', 'auteur' => 'Eiichiro Oda', 'annee' => 1997, 'isbn' => '9782723488525'],
            ['titre' => 'One Piece - Tome 2 : Aux prises avec l’équipage de Baggy', 'auteur' => 'Eiichiro Oda', 'annee' => 1998, 'isbn' => '9782723488532'],
            ['titre' => 'One Piece - Tome 3 : Une vérité qui blesse', 'auteur' => 'Eiichiro Oda', 'annee' => 1998, 'isbn' => '9782723488549'],
        ];

        foreach ($catalogueExterneData as $data) {
            $ext = (new LivreCatalogueExterne())
                ->setTitre($data['titre'])
                ->setAuteur($auteurs[$data['auteur']])
                ->setAnneeParution($data['annee'])
                ->setIsbn($data['isbn'])
                ->setSource('openlibrary')
                ->setDateMajCache(new \DateTime());
            $manager->persist($ext);
        }

        $manager->flush();
    }
}