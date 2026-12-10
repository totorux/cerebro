<?php

namespace App\Entity;

use App\Repository\ApplicationsRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ApplicationsRepository::class)]
class Applications
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private $id;

    #[ORM\Column(type: 'string', length: 255)]
    private $Nom;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private $Descriptions;

    #[ORM\ManyToMany(targetEntity: Services::class, inversedBy: 'applications')]
    private $IdServices;

    #[ORM\Column(type: 'string', length: 255)]
    private $Scripts;

    #[ORM\ManyToMany(targetEntity: UtilisateursApplications::class, mappedBy: 'Applications')]
    private $utilisateursApplications;

    public function __construct()
    {
        $this->IdServices = new ArrayCollection();
        $this->utilisateursApplications = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNom(): ?string
    {
        return $this->Nom;
    }

    public function setNom(string $Nom): self
    {
        $this->Nom = $Nom;

        return $this;
    }

    public function getDescriptions(): ?string
    {
        return $this->Descriptions;
    }

    public function setDescriptions(?string $Descriptions): self
    {
        $this->Descriptions = $Descriptions;

        return $this;
    }

    /**
     * @return Collection|Services[]
     */
    public function getIdServices(): Collection
    {
        return $this->IdServices;
    }

    public function addIdService(Services $idService): self
    {
        if (!$this->IdServices->contains($idService)) {
            $this->IdServices[] = $idService;
        }

        return $this;
    }

    public function removeIdService(Services $idService): self
    {
        if ($this->IdServices->contains($idService)) {
            $this->IdServices->removeElement($idService);
        }

        return $this;
    }

    public function getScripts(): ?string
    {
        return $this->Scripts;
    }

    public function setScripts(string $Scripts): self
    {
        $this->Scripts = $Scripts;

        return $this;
    }

    public function __toString() {
      return (string) $this->getId();
    }

    /**
     * @return Collection|UtilisateursApplications[]
     */
    public function getUtilisateursApplications(): Collection
    {
        return $this->utilisateursApplications;
    }

    public function addUtilisateursApplication(UtilisateursApplications $utilisateursApplication): self
    {
        if (!$this->utilisateursApplications->contains($utilisateursApplication)) {
            $this->utilisateursApplications[] = $utilisateursApplication;
            $utilisateursApplication->addApplication($this);
        }

        return $this;
    }

    public function removeUtilisateursApplication(UtilisateursApplications $utilisateursApplication): self
    {
        if ($this->utilisateursApplications->removeElement($utilisateursApplication)) {
            $utilisateursApplication->removeApplication($this);
        }

        return $this;
    }
}
