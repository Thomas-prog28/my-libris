<?php

namespace App\Entity;

use App\Repository\LivreCatalogueExterneRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: LivreCatalogueExterneRepository::class)]
#[ORM\Index(name: 'idx_catalogue_externe_auteur', columns: ['auteur_id'])]
class LivreCatalogueExterne
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private ?string $titre = null;

    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    private ?int $anneeParution = null;

    #[ORM\Column(length: 20, nullable: true)]
    private ?string $isbn = null;

    #[ORM\Column(length: 500, nullable: true)]
    private ?string $couvertureUrl = null;

    #[ORM\Column(length: 50)]
    private ?string $source = null;

    #[ORM\Column]
    private ?\DateTime $dateMajCache = null;

    #[ORM\ManyToOne(inversedBy: 'livreCatalogueExternes')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Auteur $auteur = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitre(): ?string
    {
        return $this->titre;
    }

    public function setTitre(string $titre): static
    {
        $this->titre = $titre;

        return $this;
    }

    public function getAnneeParution(): ?int
    {
        return $this->anneeParution;
    }

    public function setAnneeParution(?int $anneeParution): static
    {
        $this->anneeParution = $anneeParution;

        return $this;
    }

    public function getIsbn(): ?string
    {
        return $this->isbn;
    }

    public function setIsbn(?string $isbn): static
    {
        $this->isbn = $isbn;

        return $this;
    }

    public function getCouvertureUrl(): ?string
    {
        return $this->couvertureUrl;
    }

    public function setCouvertureUrl(?string $couvertureUrl): static
    {
        $this->couvertureUrl = $couvertureUrl;

        return $this;
    }

    public function getSource(): ?string
    {
        return $this->source;
    }

    public function setSource(string $source): static
    {
        $this->source = $source;

        return $this;
    }

    public function getDateMajCache(): ?\DateTime
    {
        return $this->dateMajCache;
    }

    public function setDateMajCache(\DateTime $dateMajCache): static
    {
        $this->dateMajCache = $dateMajCache;

        return $this;
    }

    public function getAuteur(): ?Auteur
    {
        return $this->auteur;
    }

    public function setAuteur(?Auteur $auteur): static
    {
        $this->auteur = $auteur;

        return $this;
    }
}