<?php

namespace App\Entity;

use App\Repository\OSRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: OSRepository::class)]
class OS
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private $id;

    #[ORM\Column(type: 'string', length: 255)]
    private $System;

    #[ORM\OneToMany(targetEntity: ImprimantesModeles::class, mappedBy: 'Os', cascade: ['persist', 'remove'])]
    private $imprimantesModeles;

    #[ORM\OneToMany(targetEntity: GestionsRep::class, mappedBy: 'System')]
    private $gestionsReps;

    #[ORM\OneToMany(targetEntity: Debs::class, mappedBy: 'System')]
    private $debs;

    #[ORM\OneToMany(targetEntity: DesktopConf::class, mappedBy: 'Os')]
    private $desktopConfs;

    /**
     * Paquets supprimés des postes de cette distribution s'ils y sont installés (cerebro-cli, module programmes)
     * EN: packages removed from the computers of this distribution when installed (cerebro-cli, apps module)
     * @var list<string>|null
     */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $PaquetsSupprimer = null;

    public function __construct()
    {
        $this->gestionsReps = new ArrayCollection();
        $this->debs = new ArrayCollection();
        $this->desktopConfs = new ArrayCollection();
    }

    public function __toString() {
      return (string) $this->getId();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSystem(): ?string
    {
        return $this->System;
    }

    public function setSystem(string $System): self
    {
        $this->System = $System;

        return $this;
    }

    /** @return list<string> */
    public function getPaquetsSupprimer(): array
    {
        return array_values($this->PaquetsSupprimer ?? []);
    }

    /** @param list<string> $paquets */
    public function setPaquetsSupprimer(array $paquets): self
    {
        $this->PaquetsSupprimer = $paquets === [] ? null : array_values($paquets);

        return $this;
    }

    /**
     * Nom de code de la distribution (Ubuntu_Noble_24.04 -> noble), comparé à « lsb_release -c » sur le poste
     * EN: distribution codename (Ubuntu_Noble_24.04 -> noble), compared with "lsb_release -c" on the computer
     */
    public function getNomDeCode(): ?string
    {
        $parties = explode('_', (string) $this->System);

        return count($parties) >= 2 && $parties[1] !== '' ? strtolower($parties[1]) : null;
    }

    /**
     * Des ressources de cet OS sont-elles encore attribuées ? (configuration de bureau utilisée par un groupe ou un
     * utilisateur, modèle d'imprimante ayant une imprimante) : la suppression passe alors par l'écran de réattribution.
     * EN: are resources of this OS still assigned? The removal then goes through the reassignment screen.
     */
    public function aDesRessourcesAttribuees(): bool
    {
        foreach ($this->desktopConfs as $d) {
            if ($d->getGroupe()->count() > 0 || $d->getUtilisateursDesktops()->count() > 0) {
                return true;
            }
        }
        foreach ($this->imprimantesModeles as $m) {
            if ($m->getPrinters()->count() > 0) {
                return true;
            }
        }

        return false;
    }

    public function getImprimantesModeles(): ?ImprimantesModeles
    {
        return $this->imprimantesModeles;
    }

    public function setImprimantesModeles(?ImprimantesModeles $imprimantesModeles): self
    {
        // unset the owning side of the relation if necessary
        if ($imprimantesModeles === null && $this->imprimantesModeles !== null) {
            $this->imprimantesModeles->setOs(null);
        }

        // set the owning side of the relation if necessary
        if ($imprimantesModeles !== null && $imprimantesModeles->getOs() !== $this) {
            $imprimantesModeles->setOs($this);
        }

        $this->imprimantesModeles = $imprimantesModeles;

        return $this;
    }

    /**
     * @return Collection<int, GestionsRep>
     */
    public function getGestionsReps(): Collection
    {
        return $this->gestionsReps;
    }

    public function addGestionsRep(GestionsRep $gestionsRep): self
    {
        if (!$this->gestionsReps->contains($gestionsRep)) {
            $this->gestionsReps[] = $gestionsRep;
            $gestionsRep->setSystem($this);
        }

        return $this;
    }

    public function removeGestionsRep(GestionsRep $gestionsRep): self
    {
        if ($this->gestionsReps->removeElement($gestionsRep)) {
            // set the owning side to null (unless already changed)
            if ($gestionsRep->getSystem() === $this) {
                $gestionsRep->setSystem(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, Debs>
     */
    public function getDebs(): Collection
    {
        return $this->debs;
    }

    public function addDeb(Debs $deb): self
    {
        if (!$this->debs->contains($deb)) {
            $this->debs[] = $deb;
            $deb->setSystem($this);
        }

        return $this;
    }

    public function removeDeb(Debs $deb): self
    {
        if ($this->debs->removeElement($deb)) {
            // set the owning side to null (unless already changed)
            if ($deb->getSystem() === $this) {
                $deb->setSystem(null);
            }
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
            $desktopConf->setOs($this);
        }

        return $this;
    }

    public function removeDesktopConf(DesktopConf $desktopConf): self
    {
        if ($this->desktopConfs->removeElement($desktopConf)) {
            // set the owning side to null (unless already changed)
            if ($desktopConf->getOs() === $this) {
                $desktopConf->setOs(null);
            }
        }

        return $this;
    }
}
