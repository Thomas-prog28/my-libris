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

class AppFixtures extends Fixture
{
    public function load(ObjectManager $manager): void
    {
        // 1. Membres
        $membresData = [
            ['prenom' => 'Léane', 'slug' => 'leane', 'couleurBadge' => '#e11d48', 'avatarIcone' => 'sparkles', 'ordre' => 1],
            ['prenom' => 'Ewen', 'slug' => 'ewen', 'couleurBadge' => '#7c3aed', 'avatarIcone' => 'compass', 'ordre' => 2],
            ['prenom' => 'Edouard', 'slug' => 'edouard', 'couleurBadge' => '#ea580c', 'avatarIcone' => 'book-open', 'ordre' => 3],
            ['prenom' => 'Diane', 'slug' => 'diane', 'couleurBadge' => '#0d9488', 'avatarIcone' => 'feather', 'ordre' => 4],
            ['prenom' => 'Camille', 'slug' => 'camille', 'couleurBadge' => '#2563eb', 'avatarIcone' => 'flame', 'ordre' => 5],
            ['prenom' => 'Noé', 'slug' => 'noe', 'couleurBadge' => '#c026d3', 'avatarIcone' => 'moon', 'ordre' => 6],
        ];

        $membres = [];
        foreach ($membresData as $m) {
            $membre = new Membre();
            $membre
                ->setPrenom($m['prenom'])
                ->setSlug($m['slug'])
                ->setCouleurBadge($m['couleurBadge'])
                ->setAvatarIcone($m['avatarIcone'])
                ->setOrdreAffichage($m['ordre']);

            $manager->persist($membre);
            $membres[$m['slug']] = $membre;
        }

        // 2. Catégories
        $categoriesData = [
            ['libelle' => 'Science-Fiction', 'slug' => 'science-fiction'],
            ['libelle' => 'Fantasy', 'slug' => 'fantasy'],
            ['libelle' => 'Littérature contemporaine', 'slug' => 'litterature-contemporaine'],
            ['libelle' => 'Manga & BD', 'slug' => 'manga-bd'],
            ['libelle' => 'Essai & Sciences', 'slug' => 'essai-sciences'],
        ];

        $categories = [];
        foreach ($categoriesData as $c) {
            $cat = new Categorie();
            $cat->setLibelle($c['libelle'])->setSlug($c['slug']);
            $manager->persist($cat);
            $categories[$c['slug']] = $cat;
        }

        // 3. Éditions
        $editionsData = [
            ['nom' => 'Gallimard', 'slug' => 'gallimard'],
            ['nom' => 'Pocket', 'slug' => 'pocket'],
            ['nom' => 'Glénat', 'slug' => 'glenat'],
            ['nom' => 'Bragelonne', 'slug' => 'bragelonne'],
            ['nom' => 'Seuil', 'slug' => 'seuil'],
            ['nom' => 'Calmann-Lévy', 'slug' => 'calmann-levy'],
        ];

        $editions = [];
        foreach ($editionsData as $e) {
            $ed = new Edition();
            $ed->setNom($e['nom'])->setSlug($e['slug']);
            $manager->persist($ed);
            $editions[$e['slug']] = $ed;
        }

        // 4. Auteurs
        $auteursData = [
            ['nomComplet' => 'Frank Herbert', 'slug' => 'frank-herbert', 'bio' => 'Auteur américain majeur de science-fiction, célèbre pour le cycle de Dune.'],
            ['nomComplet' => 'Alain Damasio', 'slug' => 'alain-damasio', 'bio' => 'Écrivain français de science-fiction et d’anticipation.'],
            ['nomComplet' => 'Annie Ernaux', 'slug' => 'annie-ernaux', 'bio' => 'Écrivaine française, prix Nobel de littérature 2022.'],
            ['nomComplet' => 'Eiichiro Oda', 'slug' => 'eiichiro-oda', 'bio' => 'Mangaka japonais créateur de One Piece.'],
            ['nomComplet' => 'J. K. Rowling', 'slug' => 'jk-rowling', 'bio' => 'Romancière britannique créatrice de la saga Harry Potter.'],
            ['nomComplet' => 'Isaac Asimov', 'slug' => 'isaac-asimov', 'bio' => 'Auteur et biochimiste, figure emblématique de la SF classique.'],
            ['nomComplet' => 'Ursula K. Le Guin', 'slug' => 'ursula-k-le-guin', 'bio' => 'Autrice américaine de fantasy et de science-fiction humaniste.'],
            ['nomComplet' => 'Guillaume Musso', 'slug' => 'guillaume-musso', 'bio' => 'Romancier français contemporain, connu pour ses romans à suspense mêlant mystère et émotion.'],
        ];

        $auteurs = [];
        foreach ($auteursData as $a) {
            $auteur = new Auteur();
            $auteur
                ->setNomComplet($a['nomComplet'])
                ->setSlug($a['slug'])
                ->setBiographieCourte($a['bio']);
            $manager->persist($auteur);
            $auteurs[$a['slug']] = $auteur;
        }

        // 5. Livres (avec ISBN pour tester les couvertures en ligne)
        $livresData = [
            // Léane
            ['membre' => 'leane', 'titre' => 'One Piece - Tome 1 : À l’aube d’une grande aventure', 'auteur' => 'eiichiro-oda', 'categorie' => 'manga-bd', 'edition' => 'glenat', 'isbn' => '9782723488525', 'annee' => 1997, 'note' => 'Le début de la quête.'],
            ['membre' => 'leane', 'titre' => 'Harry Potter à l’école des sorciers', 'auteur' => 'jk-rowling', 'categorie' => 'fantasy', 'edition' => 'gallimard', 'isbn' => '9782070584628', 'annee' => 1997, 'note' => 'Relu plusieurs fois.'],
            ['membre' => 'leane', 'titre' => 'Le Sorcier de Terremer', 'auteur' => 'ursula-k-le-guin', 'categorie' => 'fantasy', 'edition' => 'pocket', 'isbn' => '9782266253529', 'annee' => 1968, 'note' => null],
            ['membre' => 'leane', 'titre' => 'Les Années', 'auteur' => 'annie-ernaux', 'categorie' => 'litterature-contemporaine', 'edition' => 'gallimard', 'isbn' => '9782070779222', 'annee' => 2008, 'note' => 'Très fort.'],

            // Ewen
            ['membre' => 'ewen', 'titre' => 'Dune', 'auteur' => 'frank-herbert', 'categorie' => 'science-fiction', 'edition' => 'pocket', 'isbn' => '9782266320542', 'annee' => 1965, 'note' => 'Chef-d’œuvre absolu.'],
            ['membre' => 'ewen', 'titre' => 'La Horde du Contrevent', 'auteur' => 'alain-damasio', 'categorie' => 'science-fiction', 'edition' => 'gallimard', 'isbn' => '9782070342266', 'annee' => 2004, 'note' => 'Écriture incroyable.'],
            ['membre' => 'ewen', 'titre' => 'Fondation', 'auteur' => 'isaac-asimov', 'categorie' => 'science-fiction', 'edition' => 'gallimard', 'isbn' => '9782070360536', 'annee' => 1951, 'note' => null],
            ['membre' => 'ewen', 'titre' => 'Les Furtifs', 'auteur' => 'alain-damasio', 'categorie' => 'science-fiction', 'edition' => 'gallimard', 'isbn' => '9782072762512', 'annee' => 2019, 'note' => null],

            // Edouard
            ['membre' => 'edouard', 'titre' => 'La Place', 'auteur' => 'annie-ernaux', 'categorie' => 'litterature-contemporaine', 'edition' => 'gallimard', 'isbn' => '9782070377220', 'annee' => 1983, 'note' => null],
            ['membre' => 'edouard', 'titre' => 'Fondation et Empire', 'auteur' => 'isaac-asimov', 'categorie' => 'science-fiction', 'edition' => 'gallimard', 'isbn' => '9782070360543', 'annee' => 1952, 'note' => null],
            ['membre' => 'edouard', 'titre' => 'Le Messie de Dune', 'auteur' => 'frank-herbert', 'categorie' => 'science-fiction', 'edition' => 'pocket', 'isbn' => '9782266281140', 'annee' => 1969, 'note' => null],

            // Diane
            ['membre' => 'diane', 'titre' => 'La Main gauche de la nuit', 'auteur' => 'ursula-k-le-guin', 'categorie' => 'science-fiction', 'edition' => 'pocket', 'isbn' => '9782266183079', 'annee' => 1969, 'note' => 'À relire.'],
            ['membre' => 'diane', 'titre' => 'Harry Potter et la Chambre des secrets', 'auteur' => 'jk-rowling', 'categorie' => 'fantasy', 'edition' => 'gallimard', 'isbn' => '9782070518470', 'annee' => 1998, 'note' => null],
            ['membre' => 'diane', 'titre' => 'La Vie secrète des écrivains', 'auteur' => 'guillaume-musso', 'categorie' => 'litterature-contemporaine', 'edition' => 'calmann-levy', 'isbn' => '9782702165485', 'annee' => 2019, 'note' => 'Intrigue prenante sur une île méditerranéenne.'],
            ['membre' => 'diane', 'titre' => 'La Jeune Fille et la Nuit', 'auteur' => 'guillaume-musso', 'categorie' => 'litterature-contemporaine', 'edition' => 'pocket', 'isbn' => '9782266292542', 'annee' => 2018, 'note' => null],
            ['membre' => 'diane', 'titre' => 'Et après...', 'auteur' => 'guillaume-musso', 'categorie' => 'litterature-contemporaine', 'edition' => 'pocket', 'isbn' => '9782266145978', 'annee' => 2004, 'note' => 'Premier roman lu de cet auteur.'],
        ];

        $offsetMinutes = 0;
        foreach ($livresData as $item) {
            $livre = new Livre();
            $livre
                ->setTitre($item['titre'])
                ->setResume('Résumé de test pour « ' . $item['titre'] . ' ».')
                ->setCouvertureUrl(null) // Test de résolution dynamique via ISBN
                ->setIsbn($item['isbn'])
                ->setAnneeParution($item['annee'])
                ->setNotePerso($item['note'])
                ->setDateAjout(new \DateTime('-' . $offsetMinutes . ' minutes'))
                ->setMembre($membres[$item['membre']])
                ->setAuteur($auteurs[$item['auteur']])
                ->setCategorie($categories[$item['categorie']])
                ->setEdition($editions[$item['edition']] ?? null);

            $manager->persist($livre);
            $offsetMinutes += 15;
        }

        // 6. Entrées externes pour le catalogue auteur (pour tester own / no-own)
        $externesData = [
            ['auteur' => 'frank-herbert', 'titre' => 'Les Enfants de Dune', 'annee' => 1976, 'isbn' => '9782266281157', 'source' => 'openlibrary'],
            ['auteur' => 'alain-damasio', 'titre' => 'La Zone du Dehors', 'annee' => 1999, 'isbn' => '9782070464128', 'source' => 'googlebooks'],
            ['auteur' => 'isaac-asimov', 'titre' => 'Seconde Fondation', 'annee' => 1953, 'isbn' => '9782070360550', 'source' => 'openlibrary'],
            ['auteur' => 'guillaume-musso', 'titre' => 'Central Park', 'annee' => 2014, 'isbn' => '9782266253512', 'source' => 'openlibrary'],
            ['auteur' => 'guillaume-musso', 'titre' => 'L’Inconnue de la Seine', 'annee' => 2021, 'isbn' => '9782702183670', 'source' => 'openlibrary'],
            ['auteur' => 'guillaume-musso', 'titre' => 'Angélique', 'annee' => 2022, 'isbn' => '9782702183687', 'source' => 'openlibrary'],
            ['auteur' => 'guillaume-musso', 'titre' => 'Un appartement à Paris', 'annee' => 2017, 'isbn' => '9782266284516', 'source' => 'openlibrary'],
        ];

        foreach ($externesData as $extItem) {
            $ext = new LivreCatalogueExterne();
            $ext
                ->setAuteur($auteurs[$extItem['auteur']])
                ->setTitre($extItem['titre'])
                ->setAnneeParution($extItem['annee'])
                ->setIsbn($extItem['isbn'])
                ->setCouvertureUrl(null)
                ->setSource($extItem['source'])
                ->setDateMajCache(new \DateTime());

            $manager->persist($ext);
        }

        $manager->flush();
    }
}
