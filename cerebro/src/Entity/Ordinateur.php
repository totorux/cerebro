<?php

namespace App\Entity;

use App\Repository\OrdinateurRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: OrdinateurRepository::class)]
class Ordinateur
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private $id;

    #[ORM\Column(type: 'string', length: 255)]
    private $numS;

    #[ORM\Column(type: 'string', length: 255)]
    private $Nom;

    #[ORM\ManyToOne(targetEntity: Services::class, inversedBy: 'ordinateurs')]
    #[ORM\JoinColumn(nullable: true)]
    private $Service;

    #[ORM\ManyToMany(targetEntity: Utilisateurs::class, inversedBy: 'ordinateurs')]
    private $Utilisateurs;

    #[ORM\ManyToMany(targetEntity: Services::class, inversedBy: 'ordinateursservices')]
    private $Services;

    #[ORM\Column(type: 'boolean', nullable: true)]
    private $Loked;

    #[ORM\Column(type: 'datetime', nullable: true)]
    private $ContactDate;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private $IpAdress;

    #[ORM\Column(type: 'datetime', nullable: true)]
    private $LastupgradeDate;

    #[ORM\ManyToMany(targetEntity: Printer::class, mappedBy: 'Computer')]
    private $printers;

    #[ORM\ManyToOne(targetEntity: OfficePlace::class, inversedBy: 'ordinateurs')]
    private $Office;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private $RepoType;

    /** Dépôt réellement utilisé par le poste (première ligne deb de sources.list), signalé par cerebro-cli */
    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $RepoDepot = null;

    /** Site détecté par le poste (mode « plusieurs dépôts ») */
    #[ORM\Column(type: 'string', length: 100, nullable: true)]
    private ?string $RepoSite = null;

    /** Mode du paquet cerebro-cli : multi ou unique */
    #[ORM\Column(type: 'string', length: 20, nullable: true)]
    private ?string $RepoMode = null;

    /** Date du dernier signalement du dépôt / Date of the last repository report */
    #[ORM\Column(type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $RepoDate = null;

    /** Clé publique RSA du poste (PEM) : chiffre les mots de passe qui lui sont envoyés / Computer RSA public key (PEM) */
    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $CleMdp = null;

    /** Empreinte SHA-256 de la clé / Key SHA-256 fingerprint */
    #[ORM\Column(type: 'string', length: 64, nullable: true)]
    private ?string $CleMdpEmpreinte = null;

    /** Date d'enregistrement de la clé / Key registration date */
    #[ORM\Column(type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $CleMdpDate = null;

    /** Autre clé reçue pour ce nom de poste, en attente d'acceptation (premier arrivé) / Other key received, pending */
    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $CleMdpAttente = null;

    /** Date de réception de la clé en attente / Pending key reception date */
    #[ORM\Column(type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $CleMdpAttenteDate = null;

    public function __construct()
    {
        $this->Utilisateurs = new ArrayCollection();
        $this->Services = new ArrayCollection();
        $this->printers = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNumS(): ?string
    {
        return $this->numS;
    }

    public function setNumS(string $numS): self
    {
        $this->numS = $numS;

        return $this;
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

    public function getService(): ?Services
    {
        return $this->Service;
    }

    public function setService(?Services $Service): self
    {
        $this->Service = $Service;

        return $this;
    }

    public function __toString() {
      return (string) $this->getId();
    }

    /**
     * @return Collection|Utilisateurs[]
     */
    public function getUtilisateurs(): Collection
    {
        return $this->Utilisateurs;
    }

    public function addUtilisateur(Utilisateurs $utilisateur): self
    {
        if (!$this->Utilisateurs->contains($utilisateur)) {
            $this->Utilisateurs[] = $utilisateur;
        }

        return $this;
    }

    public function removeUtilisateur(Utilisateurs $utilisateur): self
    {
        if ($this->Utilisateurs->contains($utilisateur)) {
            $this->Utilisateurs->removeElement($utilisateur);
        }

        return $this;
    }

    /**
     * @return Collection|Services[]
     */
    public function getServices(): Collection
    {
        return $this->Services;
    }

    public function addService(Services $service): self
    {
        if (!$this->Services->contains($service)) {
            $this->Services[] = $service;
        }

        return $this;
    }

    public function removeService(Services $service): self
    {
        if ($this->Services->contains($service)) {
            $this->Services->removeElement($service);
        }

        return $this;
    }

    public function getLoked(): ?bool
    {
        return $this->Loked;
    }

    public function setLoked(?bool $Loked): self
    {
        $this->Loked = $Loked;

        return $this;
    }

    public function getContactDate(): ?\DateTimeInterface
    {
        return $this->ContactDate;
    }

    public function setContactDate(?\DateTimeInterface $ContactDate): self
    {
        $this->ContactDate = $ContactDate;

        return $this;
    }

    public function getIpAdress(): ?string
    {
        return $this->IpAdress;
    }

    public function setIpAdress(?string $IpAdress): self
    {
        $this->IpAdress = $IpAdress;

        return $this;
    }

    public function getLastupgradeDate(): ?\DateTimeInterface
    {
        return $this->LastupgradeDate;
    }

    public function setLastupgradeDate(?\DateTimeInterface $LastupgradeDate): self
    {
        $this->LastupgradeDate = $LastupgradeDate;

        return $this;
    }

    /**
     * @return Collection<int, Printer>
     */
    public function getPrinters(): Collection
    {
        return $this->printers;
    }

    public function addPrinter(Printer $printer): self
    {
        if (!$this->printers->contains($printer)) {
            $this->printers[] = $printer;
            $printer->addComputer($this);
        }

        return $this;
    }

    public function removePrinter(Printer $printer): self
    {
        if ($this->printers->removeElement($printer)) {
            $printer->removeComputer($this);
        }

        return $this;
    }

    public function getOffice(): ?OfficePlace
    {
        return $this->Office;
    }

    public function setOffice(?OfficePlace $Office): self
    {
        $this->Office = $Office;

        return $this;
    }

    public function getRepoDepot(): ?string
    {
        return $this->RepoDepot;
    }

    public function setRepoDepot(?string $RepoDepot): self
    {
        $this->RepoDepot = $RepoDepot;

        return $this;
    }

    public function getRepoSite(): ?string
    {
        return $this->RepoSite;
    }

    public function setRepoSite(?string $RepoSite): self
    {
        $this->RepoSite = $RepoSite;

        return $this;
    }

    public function getRepoMode(): ?string
    {
        return $this->RepoMode;
    }

    public function setRepoMode(?string $RepoMode): self
    {
        $this->RepoMode = $RepoMode;

        return $this;
    }

    public function getRepoDate(): ?\DateTimeInterface
    {
        return $this->RepoDate;
    }

    public function setRepoDate(?\DateTimeInterface $RepoDate): self
    {
        $this->RepoDate = $RepoDate;

        return $this;
    }

    public function getRepoType(): ?string
    {
        return $this->RepoType;
    }

    public function setRepoType(string $RepoType): self
    {
        $this->RepoType = $RepoType;

        return $this;
    }

    public function getCleMdp(): ?string
    {
        return $this->CleMdp;
    }

    public function setCleMdp(?string $CleMdp): self
    {
        $this->CleMdp = $CleMdp;

        return $this;
    }

    public function getCleMdpEmpreinte(): ?string
    {
        return $this->CleMdpEmpreinte;
    }

    public function setCleMdpEmpreinte(?string $CleMdpEmpreinte): self
    {
        $this->CleMdpEmpreinte = $CleMdpEmpreinte;

        return $this;
    }

    public function getCleMdpDate(): ?\DateTimeInterface
    {
        return $this->CleMdpDate;
    }

    public function setCleMdpDate(?\DateTimeInterface $CleMdpDate): self
    {
        $this->CleMdpDate = $CleMdpDate;

        return $this;
    }

    public function getCleMdpAttente(): ?string
    {
        return $this->CleMdpAttente;
    }

    public function setCleMdpAttente(?string $CleMdpAttente): self
    {
        $this->CleMdpAttente = $CleMdpAttente;

        return $this;
    }

    public function getCleMdpAttenteDate(): ?\DateTimeInterface
    {
        return $this->CleMdpAttenteDate;
    }

    public function setCleMdpAttenteDate(?\DateTimeInterface $CleMdpAttenteDate): self
    {
        $this->CleMdpAttenteDate = $CleMdpAttenteDate;

        return $this;
    }
}
