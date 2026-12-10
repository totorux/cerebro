<?php

namespace App\Entity;

use App\Repository\UtilisateursRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: UtilisateursRepository::class)]
class Utilisateurs
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private $id;

    #[ORM\Column(type: 'string', length: 255)]
    private $Nom;

    #[ORM\Column(type: 'string', length: 255)]
    private $Login;

    #[ORM\ManyToMany(targetEntity: Services::class, inversedBy: 'utilisateurs')]
    private $Service;

    #[ORM\OneToOne(targetEntity: Vpn::class, mappedBy: 'IdUtilisateurs', cascade: ['all'])]
    private $vpn;

    #[ORM\Column(type: 'boolean', nullable: true)]
    private $PartagePerso;

    #[ORM\ManyToMany(targetEntity: Ordinateur::class, mappedBy: 'Utilisateurs')]
    private $ordinateurs;

    #[ORM\Column(type: 'boolean', nullable: true)]
    private $NvMdp;
    
    #[ORM\Column(type: 'boolean', nullable: true)]
    private $ChgtMdpAuto;

    /**
     * Changement manuel : mots de passe actuel et nouveau saisis par l'admin, chiffrés (MotDePasseChangement),
     * effacés dès que le poste a appliqué le changement. EN: manual change: admin-entered passwords, encrypted.
     */
    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $MdpChangement = null;

    #[ORM\Column(type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $MdpChangementDate = null;

    #[ORM\OneToOne(targetEntity: UtilisateursPartages::class, mappedBy: 'Utilisateur', cascade: ['persist', 'remove'])]
    private $utilisateursPartages;

    #[ORM\OneToOne(targetEntity: UtilisateursApplications::class, mappedBy: 'Utilisateur', cascade: ['persist', 'remove'])]
    private $utilisateursApplications;

    #[ORM\OneToOne(targetEntity: UtilisateursTse::class, mappedBy: 'Utilisateurs', cascade: ['persist', 'remove'])]
    private $utilisateursTse;

    #[ORM\OneToOne(targetEntity: UtilisateursDesktop::class, mappedBy: 'Utilisateur', cascade: ['persist', 'remove'])]
    private $utilisateursDesktop;

    #[ORM\OneToOne(targetEntity: UtilisateursToken::class, mappedBy: 'Utilisateur', cascade: ['persist', 'remove'])]
    private $utilisateursToken;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private $IP_OVPN;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private $IP_WGGSM;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private $IP_WGPC;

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

    public function getLogin(): ?string
    {
        return $this->Login;
    }

    public function setLogin(string $Login): self
    {
        $this->Login = $Login;

        return $this;
    }

    /**
     * @return Collection|Services[]
     */
    public function getService(): Collection
    {
        return $this->Service;
    }

    public function addService(Services $service): self
    {
        if (!$this->Service->contains($service)) {
            $this->Service[] = $service;
        }

        return $this;
    }

    public function removeService(Services $service): self
    {
        if ($this->Service->contains($service)) {
            $this->Service->removeElement($service);
        }

        return $this;
    }

    public function __toString() {
      return (string) $this->getId();
    }

    public function getVpn(): ?Vpn
    {
        return $this->vpn;
    }

    public function setVpn(Vpn $vpn): self
    {
        $this->vpn = $vpn;

        // set the owning side of the relation if necessary
        if ($this !== $vpn->getIdUtilisateurs()) {
            $vpn->setIdUtilisateurs($this);
        }

        return $this;
    }

    public function getPartagePerso(): ?bool
    {
        return $this->PartagePerso;
    }

    public function setPartagePerso(?bool $PartagePerso): self
    {
        $this->PartagePerso = $PartagePerso;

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
            $ordinateur->addUtilisateur($this);
        }

        return $this;
    }

    public function removeOrdinateur(Ordinateur $ordinateur): self
    {
        if ($this->ordinateurs->contains($ordinateur)) {
            $this->ordinateurs->removeElement($ordinateur);
            $ordinateur->removeUtilisateur($this);
        }

        return $this;
    }

    public function getNvMdp(): ?bool
    {
        return $this->NvMdp;
    }

    public function setNvMdp(?bool $NvMdp): self
    {
        $this->NvMdp = $NvMdp;

        return $this;
    }

    public function getMdpChangement(): ?string
    {
        return $this->MdpChangement;
    }

    public function setMdpChangement(?string $MdpChangement): self
    {
        $this->MdpChangement = $MdpChangement;

        return $this;
    }

    public function getMdpChangementDate(): ?\DateTimeInterface
    {
        return $this->MdpChangementDate;
    }

    public function setMdpChangementDate(?\DateTimeInterface $MdpChangementDate): self
    {
        $this->MdpChangementDate = $MdpChangementDate;

        return $this;
    }

    public function getChgtMdpAuto(): ?bool
    {
        return $this->ChgtMdpAuto;
    }

    public function setChgtMdpAuto(?bool $ChgtMdpAuto): self
    {
        $this->ChgtMdpAuto = $ChgtMdpAuto;

        return $this;
    }

    public function getUtilisateursPartages(): ?UtilisateursPartages
    {
        return $this->utilisateursPartages;
    }

    public function setUtilisateursPartages(UtilisateursPartages $utilisateursPartages): self
    {
        // set the owning side of the relation if necessary
        if ($utilisateursPartages->getUtilisateur() !== $this) {
            $utilisateursPartages->setUtilisateur($this);
        }

        $this->utilisateursPartages = $utilisateursPartages;

        return $this;
    }

    public function getUtilisateursApplications(): ?UtilisateursApplications
    {
        return $this->utilisateursApplications;
    }

    public function setUtilisateursApplications(UtilisateursApplications $utilisateursApplications): self
    {
        // set the owning side of the relation if necessary
        if ($utilisateursApplications->getUtilisateur() !== $this) {
            $utilisateursApplications->setUtilisateur($this);
        }

        $this->utilisateursApplications = $utilisateursApplications;

        return $this;
    }

    public function getUtilisateursTse(): ?UtilisateursTse
    {
        return $this->utilisateursTse;
    }

    public function setUtilisateursTse(UtilisateursTse $utilisateursTse): self
    {
        // set the owning side of the relation if necessary
        if ($utilisateursTse->getUtilisateurs() !== $this) {
            $utilisateursTse->setUtilisateurs($this);
        }

        $this->utilisateursTse = $utilisateursTse;

        return $this;
    }

    public function getUtilisateursDesktop(): ?UtilisateursDesktop
    {
        return $this->utilisateursDesktop;
    }

    public function setUtilisateursDesktop(UtilisateursDesktop $utilisateursDesktop): self
    {
        // set the owning side of the relation if necessary
        if ($utilisateursDesktop->getUtilisateur() !== $this) {
            $utilisateursDesktop->setUtilisateur($this);
        }

        $this->utilisateursDesktop = $utilisateursDesktop;

        return $this;
    }

    public function getUtilisateursToken(): ?UtilisateursToken
    {
        return $this->utilisateursToken;
    }

    public function setUtilisateursToken(?UtilisateursToken $utilisateursToken): self
    {
        // unset the owning side of the relation if necessary
        if ($utilisateursToken === null && $this->utilisateursToken !== null) {
            $this->utilisateursToken->setUtilisateur(null);
        }

        // set the owning side of the relation if necessary
        if ($utilisateursToken !== null && $utilisateursToken->getUtilisateur() !== $this) {
            $utilisateursToken->setUtilisateur($this);
        }

        $this->utilisateursToken = $utilisateursToken;

        return $this;
    }
    public function __construct()
    {
        $this->Service = new ArrayCollection();
    }

    public function getIPOVPN(): ?string
    {
        return $this->IP_OVPN;
    }

    public function setIPOVPN(?string $IP_OVPN): self
    {
        $this->IP_OVPN = $IP_OVPN;

        return $this;
    }

    public function getIPWGGSM(): ?string
    {
        return $this->IP_WGGSM;
    }

    public function setIPWGGSM(?string $IP_WGGSM): self
    {
        $this->IP_WGGSM = $IP_WGGSM;

        return $this;
    }

    public function getIPWGPC(): ?string
    {
        return $this->IP_WGPC;
    }

    public function setIPWGPC(?string $IP_WGPC): self
    {
        $this->IP_WGPC = $IP_WGPC;

        return $this;
    }
}
