<?php

namespace App\Entity;

use App\Repository\ServeursTSERepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ServeursTSERepository::class)]
class ServeursTSE
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private $id;

    #[ORM\Column(type: 'string', length: 255)]
    private $NomServeur;

    #[ORM\Column(type: 'string', length: 255)]
    private $IPServeur;

    #[ORM\ManyToMany(targetEntity: Services::class, inversedBy: 'serveursTSEs')]
    private $Groupe;

    #[ORM\ManyToMany(targetEntity: UtilisateursTse::class, mappedBy: 'Tse')]
    private $utilisateursTses;

    public function __construct()
    {
        $this->Groupe = new ArrayCollection();
        $this->utilisateursTses = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNomServeur(): ?string
    {
        return $this->NomServeur;
    }

    public function setNomServeur(string $NomServeur): self
    {
        $this->NomServeur = $NomServeur;

        return $this;
    }

    public function getIPServeur(): ?string
    {
        return $this->IPServeur;
    }

    public function setIPServeur(string $IPServeur): self
    {
        $this->IPServeur = $IPServeur;

        return $this;
    }

    /**
     * @return Collection|Services[]
     */
    public function getGroupe(): Collection
    {
        return $this->Groupe;
    }

    public function addGroupe(Services $groupe): self
    {
        if (!$this->Groupe->contains($groupe)) {
            $this->Groupe[] = $groupe;
        }

        return $this;
    }

    public function removeGroupe(Services $groupe): self
    {
        if ($this->Groupe->contains($groupe)) {
            $this->Groupe->removeElement($groupe);
        }

        return $this;
    }
    public function __toString() {
      return (string) $this->getId();
    }

    /**
     * @return Collection|UtilisateursTse[]
     */
    public function getUtilisateursTses(): Collection
    {
        return $this->utilisateursTses;
    }

    public function addUtilisateursTse(UtilisateursTse $utilisateursTse): self
    {
        if (!$this->utilisateursTses->contains($utilisateursTse)) {
            $this->utilisateursTses[] = $utilisateursTse;
            $utilisateursTse->addTse($this);
        }

        return $this;
    }

    public function removeUtilisateursTse(UtilisateursTse $utilisateursTse): self
    {
        if ($this->utilisateursTses->removeElement($utilisateursTse)) {
            $utilisateursTse->removeTse($this);
        }

        return $this;
    }
}
