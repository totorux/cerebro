<?php

namespace App\Entity;

use App\Repository\ServeursRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;

#[ORM\Entity(repositoryClass: ServeursRepository::class)]
#[UniqueEntity(fields: ['Adresse'], errorPath: 'Adresse', message: 'Adresse déjà attribuée à un autre serveur')]
class Serveurs
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private $id;

    #[ORM\Column(type: 'string', length: 255)]
    private $NomServeur;

    #[ORM\Column(type: 'string', length: 255)]
    private $Adresse;

    #[ORM\OneToMany(targetEntity: Partages::class, mappedBy: 'Serveur')]
    private $partages;

    #[ORM\Column(type: 'string', length: 255)]
    private $OptionMontage;

    public function __construct()
    {
        $this->partages = new ArrayCollection();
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

    public function getAdresse(): ?string
    {
        return $this->Adresse;
    }

    public function setAdresse(string $Adresse): self
    {
        $this->Adresse = $Adresse;

        return $this;
    }
    public function __toString() {
      return (string) $this->getId();
    }

    /**
     * @return Collection|Partages[]
     */
    public function getPartages(): Collection
    {
        return $this->partages;
    }

    public function addPartage(Partages $partage): self
    {
        if (!$this->partages->contains($partage)) {
            $this->partages[] = $partage;
            $partage->setServeur($this);
        }

        return $this;
    }

    public function removePartage(Partages $partage): self
    {
        if ($this->partages->contains($partage)) {
            $this->partages->removeElement($partage);
            // set the owning side to null (unless already changed)
            if ($partage->getServeur() === $this) {
                $partage->setServeur(null);
            }
        }

        return $this;
    }

    public function getOptionMontage(): ?string
    {
        return $this->OptionMontage;
    }

    public function setOptionMontage(string $OptionMontage): self
    {
        $this->OptionMontage = $OptionMontage;

        return $this;
    }
}
