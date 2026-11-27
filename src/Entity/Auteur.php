<?php

namespace App\Entity;

use App\Repository\AuteurRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: AuteurRepository::class)]
class Auteur
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 150)]
    private ?string $nomComplet = null;

    #[ORM\Column(length: 170, unique: true)]
    private ?string $slug = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $biographieCourte = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $externalId = null;

    /**
     * @var Collection<int, LivreCatalogueExterne>
     */
    #[ORM\OneToMany(targetEntity: LivreCatalogueExterne::class, mappedBy: 'auteur', orphanRemoval: true)]
    private Collection $livreCatalogueExternes;

    public function __construct()
    {
        $this->livreCatalogueExternes = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNomComplet(): ?string
    {
        return $this->nomComplet;
    }

    public function setNomComplet(string $nomComplet): static
    {
        $this->nomComplet = $nomComplet;

        return $this;
    }

    public function getSlug(): ?string
    {
        return $this->slug;
    }

    public function setSlug(string $slug): static
    {
        $this->slug = $slug;

        return $this;
    }

    public function getBiographieCourte(): ?string
    {
        return $this->biographieCourte;
    }

    public function setBiographieCourte(?string $biographieCourte): static
    {
        $this->biographieCourte = $biographieCourte;

        return $this;
    }

    public function getExternalId(): ?string
    {
        return $this->externalId;
    }

    public function setExternalId(?string $externalId): static
    {
        $this->externalId = $externalId;

        return $this;
    }

    /**
     * @return Collection<int, LivreCatalogueExterne>
     */
    public function getLivreCatalogueExternes(): Collection
    {
        return $this->livreCatalogueExternes;
    }

    public function addLivreCatalogueExterne(LivreCatalogueExterne $livreCatalogueExterne): static
    {
        if (!$this->livreCatalogueExternes->contains($livreCatalogueExterne)) {
            $this->livreCatalogueExternes->add($livreCatalogueExterne);
            $livreCatalogueExterne->setAuteur($this);
        }

        return $this;
    }

    public function removeLivreCatalogueExterne(LivreCatalogueExterne $livreCatalogueExterne): static
    {
        if ($this->livreCatalogueExternes->removeElement($livreCatalogueExterne)) {
            if ($livreCatalogueExterne->getAuteur() === $this) {
                $livreCatalogueExterne->setAuteur(null);
            }
        }

        return $this;
    }
}