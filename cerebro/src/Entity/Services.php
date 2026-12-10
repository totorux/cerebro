<?php

namespace App\Entity;

use App\Repository\ServicesRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;

#[ORM\Entity(repositoryClass: ServicesRepository::class)]
#[UniqueEntity(fields: ['Nom'], message: 'Ce nom est déjà utilisé.')]
class Services
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private $id;

    #[ORM\Column(type: 'string', length: 255, unique: true)]
    private $Nom;

    #[ORM\OneToMany(targetEntity: Partages::class, mappedBy: 'IdService')]
    private $partages;

    #[ORM\OneToMany(targetEntity: Ordinateur::class, mappedBy: 'Service')]
    private $ordinateurs;

    #[ORM\ManyToMany(targetEntity: Utilisateurs::class, mappedBy: 'Service')]
    private $utilisateurs;

    #[ORM\ManyToMany(targetEntity: Ordinateur::class, mappedBy: 'Services')]
    private $ordinateursservices;

    #[ORM\ManyToMany(targetEntity: Applications::class, mappedBy: 'IdServices')]
    private $applications;

    #[ORM\ManyToMany(targetEntity: ServeursTSE::class, mappedBy: 'Groupe')]
    private $serveursTSEs;

    #[ORM\ManyToMany(targetEntity: DesktopConf::class, mappedBy: 'Groupe')]
    private $desktopConfs;

    public function __construct()
    {
        $this->partages = new ArrayCollection();
        $this->ordinateurs = new ArrayCollection();
        $this->utilisateurs = new ArrayCollection();
        $this->ordinateursservices = new ArrayCollection();
        $this->applications = new ArrayCollection();
        $this->serveursTSEs = new ArrayCollection();
        $this->desktopConfs = new ArrayCollection();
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
        $this->Nom = mb_strtoupper($Nom);

        return $this;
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
            $partage->setIdService($this);
        }

        return $this;
    }

    public function removePartage(Partages $partage): self
    {
        if ($this->partages->contains($partage)) {
            $this->partages->removeElement($partage);
            // set the owning side to null (unless already changed)
            if ($partage->getIdService() === $this) {
                $partage->setIdService(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection|Ordinateur[]
     */
    public function getOrdinateurs(): Collection
    {
        return $this->ordinateurs;
    }

    public function addOrdinateur(Ordinateur $ordinateur): self
    {
        if (!$this->ordinateurs->contains($ordinateur)) {
            $this->ordinateurs[] = $ordinateur;
            $ordinateur->setService($this);
        }

        return $this;
    }

    public function removeOrdinateur(Ordinateur $ordinateur): self
    {
        if ($this->ordinateurs->contains($ordinateur)) {
            $this->ordinateurs->removeElement($ordinateur);
            // set the owning side to null (unless already changed)
            if ($ordinateur->getService() === $this) {
                $ordinateur->setService(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection|Utilisateurs[]
     */
    public function getUtilisateurs(): Collection
    {
        return $this->utilisateurs;
    }

    public function addUtilisateur(Utilisateurs $utilisateur): self
    {
        if (!$this->utilisateurs->contains($utilisateur)) {
            $this->utilisateurs[] = $utilisateur;
            $utilisateur->addService($this);
        }

        return $this;
    }

    public function removeUtilisateur(Utilisateurs $utilisateur): self
    {
        if ($this->utilisateurs->contains($utilisateur)) {
            $this->utilisateurs->removeElement($utilisateur);
            $utilisateur->removeService($this);
        }

        return $this;
    }
    public function __toString() {
      return (string) $this->getId();
    }

    /**
     * @return Collection|Ordinateur[]
     */
    public function getOrdinateursservices(): Collection
    {
        return $this->ordinateursservices;
    }

    public function addOrdinateursservice(Ordinateur $ordinateursservice): self
    {
        if (!$this->ordinateursservices->contains($ordinateursservice)) {
            $this->ordinateursservices[] = $ordinateursservice;
            $ordinateursservice->addService($this);
        }

        return $this;
    }

    public function removeOrdinateursservice(Ordinateur $ordinateursservice): self
    {
        if ($this->ordinateursservices->contains($ordinateursservice)) {
            $this->ordinateursservices->removeElement($ordinateursservice);
            $ordinateursservice->removeService($this);
        }

        return $this;
    }

    /**
     * @return Collection|Applications[]
     */
    public function getApplications(): Collection
    {
        return $this->applications;
    }

    public function addApplication(Applications $application): self
    {
        if (!$this->applications->contains($application)) {
            $this->applications[] = $application;
            $application->addIdService($this);
        }

        return $this;
    }

    public function removeApplication(Applications $application): self
    {
        if ($this->applications->contains($application)) {
            $this->applications->removeElement($application);
            $application->removeIdService($this);
        }

        return $this;
    }

    /**
     * @return Collection|ServeursTSE[]
     */
    public function getServeursTSEs(): Collection
    {
        return $this->serveursTSEs;
    }

    public function addServeursTSE(ServeursTSE $serveursTSE): self
    {
        if (!$this->serveursTSEs->contains($serveursTSE)) {
            $this->serveursTSEs[] = $serveursTSE;
            $serveursTSE->addGroupe($this);
        }

        return $this;
    }

    public function removeServeursTSE(ServeursTSE $serveursTSE): self
    {
        if ($this->serveursTSEs->contains($serveursTSE)) {
            $this->serveursTSEs->removeElement($serveursTSE);
            $serveursTSE->removeGroupe($this);
        }

        return $this;
    }

    /**
     * @return Collection<int, DesktopConf>
     */
    public function getDesktopConfs(): Collection
    {
        return $this->desktopConfs;
    }

    public function addDesktopConf(DesktopConf $desktopConf): self
    {
        if (!$this->desktopConfs->contains($desktopConf)) {
            $this->desktopConfs[] = $desktopConf;
            $desktopConf->addGroupe($this);
        }

        return $this;
    }

    public function removeDesktopConf(DesktopConf $desktopConf): self
    {
        if ($this->desktopConfs->removeElement($desktopConf)) {
            $desktopConf->removeGroupe($this);
        }

        return $this;
    }
}
