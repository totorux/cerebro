<?php

namespace App\Entity;

use App\Repository\PartagesRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: PartagesRepository::class)]
class Partages
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private $id;

    #[ORM\Column(type: 'string', length: 255)]
    private $NomPartage;

    #[ORM\ManyToOne(targetEntity: Serveurs::class, inversedBy: 'partages')]
    private $Serveur;

    #[ORM\Column(type: 'text')]
    private $Arguments;

    #[ORM\ManyToOne(targetEntity: Services::class, inversedBy: 'partages')]
    private $IdService;

    #[ORM\ManyToMany(targetEntity: UtilisateursPartages::class, mappedBy: 'Partages')]
    private $utilisateursPartages;


    public function __construct()
    {
        $this->utilisateursPartages = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNomPartage(): ?string
    {
        return $this->NomPartage;
    }

    public function setNomPartage(string $NomPartage): self
    {
        $this->NomPartage = $NomPartage;

        return $this;
    }

    public function getServeur(): ?Serveurs
    {
        return $this->Serveur;
    }

    public function setServeur(?Serveurs $Serveur): self
    {
        $this->Serveur = $Serveur;

        return $this;
    }

    public function getArguments(): ?string
    {
        return $this->Arguments;
    }

    public function setArguments(string $Arguments): self
    {
        $this->Arguments = $Arguments;

        return $this;
    }

    public function getIdService(): ?Services
    {
        return $this->IdService;
    }

    public function setIdService(?Services $IdService): self
    {
        $this->IdService = $IdService;

        return $this;
    }

    public function __toString() {
      return (string) $this->getId();
    }

    /**
     * @return Collection|UtilisateursPartages[]
     */
    public function getUtilisateursPartages(): Collection
    {
        return $this->utilisateursPartages;
    }

    public function addUtilisateursPartage(UtilisateursPartages $utilisateursPartage): self
    {
        if (!$this->utilisateursPartages->contains($utilisateursPartage)) {
            $this->utilisateursPartages[] = $utilisateursPartage;
            $utilisateursPartage->addPartage($this);
        }

        return $this;
    }

    public function removeUtilisateursPartage(UtilisateursPartages $utilisateursPartage): self
    {
        if ($this->utilisateursPartages->removeElement($utilisateursPartage)) {
            $utilisateursPartage->removePartage($this);
        }

        return $this;
    }
}
