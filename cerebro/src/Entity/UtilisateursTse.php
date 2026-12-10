<?php

namespace App\Entity;

use App\Repository\UtilisateursTseRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: UtilisateursTseRepository::class)]
class UtilisateursTse
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private $id;

    #[ORM\OneToOne(targetEntity: Utilisateurs::class, inversedBy: 'utilisateursTse')]
    #[ORM\JoinColumn(nullable: false)]
    private $Utilisateurs;

    #[ORM\ManyToMany(targetEntity: ServeursTSE::class, inversedBy: 'utilisateursTses')]
    private $Tse;

    public function __construct()
    {
        $this->Tse = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUtilisateurs(): ?Utilisateurs
    {
        return $this->Utilisateurs;
    }

    public function setUtilisateurs(Utilisateurs $Utilisateurs): self
    {
        $this->Utilisateurs = $Utilisateurs;

        return $this;
    }

    /**
     * @return Collection|ServeursTSE[]
     */
    public function getTse(): Collection
    {
        return $this->Tse;
    }

    public function addTse(ServeursTSE $tse): self
    {
        if (!$this->Tse->contains($tse)) {
            $this->Tse[] = $tse;
        }

        return $this;
    }

    public function removeTse(ServeursTSE $tse): self
    {
        $this->Tse->removeElement($tse);

        return $this;
    }
}
