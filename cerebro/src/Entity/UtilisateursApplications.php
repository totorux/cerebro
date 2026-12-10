<?php

namespace App\Entity;

use App\Repository\UtilisateursApplicationsRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: UtilisateursApplicationsRepository::class)]
class UtilisateursApplications
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private $id;

    #[ORM\OneToOne(targetEntity: Utilisateurs::class, inversedBy: 'utilisateursApplications')]
    #[ORM\JoinColumn(nullable: false)]
    private $Utilisateur;

    #[ORM\ManyToMany(targetEntity: Applications::class, inversedBy: 'utilisateursApplications')]
    private $Applications;

    public function __construct()
    {
        $this->Applications = new ArrayCollection();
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

    public function __toString() {
      return (string) $this->getId();
    }
    
    /**
     * @return Collection|Applications[]
     */
    public function getApplications(): Collection
    {
        return $this->Applications;
    }

    public function addApplication(Applications $application): self
    {
        if (!$this->Applications->contains($application)) {
            $this->Applications[] = $application;
        }

        return $this;
    }

    public function removeApplication(Applications $application): self
    {
        $this->Applications->removeElement($application);

        return $this;
    }
}
