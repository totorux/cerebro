<?php

namespace App\Entity;

use App\Repository\UtilisateursDesktopRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: UtilisateursDesktopRepository::class)]
class UtilisateursDesktop
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private $id;

    #[ORM\OneToOne(targetEntity: Utilisateurs::class, inversedBy: 'utilisateursDesktop')]
    #[ORM\JoinColumn(nullable: false)]
    private $Utilisateur;

    #[ORM\ManyToMany(targetEntity: DesktopConf::class, inversedBy: 'utilisateursDesktops')]
    private $DesktopConf;

    public function __construct()
    {
        $this->DesktopConf = new ArrayCollection();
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
     * @return Collection<int, DesktopConf>
     */
    public function getDesktopConf(): Collection
    {
        return $this->DesktopConf;
    }

    public function addDesktopConf(DesktopConf $desktopConf): self
    {
        if (!$this->DesktopConf->contains($desktopConf)) {
            $this->DesktopConf[] = $desktopConf;
        }

        return $this;
    }

    public function removeDesktopConf(DesktopConf $desktopConf): self
    {
        $this->DesktopConf->removeElement($desktopConf);

        return $this;
    }
}
