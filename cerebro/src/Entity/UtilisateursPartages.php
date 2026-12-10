<?php

namespace App\Entity;

use App\Repository\UtilisateursPartagesRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: UtilisateursPartagesRepository::class)]
class UtilisateursPartages
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private $id;

    #[ORM\OneToOne(targetEntity: Utilisateurs::class, inversedBy: 'utilisateursPartages')]
    #[ORM\JoinColumn(nullable: false)]
    private $Utilisateur;

    #[ORM\ManyToMany(targetEntity: Partages::class, inversedBy: 'utilisateursPartages')]
    private $Partages;

    public function __construct()
    {
        $this->Partages = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUtilisateur(): ?Utilisateurs
    {
        return $this->Utilisateur;
    }

    public function setUtilisateur(Utilisateurs $Utilisateur): self
    {
        $this->Utilisateur = $Utilisateur;

        return $this;
    }

    /**
     * @return Collection|Partages[]
     */
    public function getPartages(): Collection
    {
        return $this->Partages;
    }

    public function addPartage(Partages $partage): self
    {
        if (!$this->Partages->contains($partage)) {
            $this->Partages[] = $partage;
        }

        return $this;
    }

    public function removePartage(Partages $partage): self
    {
        $this->Partages->removeElement($partage);

        return $this;
    }
}
