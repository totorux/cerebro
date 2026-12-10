<?php

namespace App\Entity;

use App\Repository\ImprimantesModelesRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ImprimantesModelesRepository::class)]
class ImprimantesModeles
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private $id;

    #[ORM\Column(type: 'string', length: 255)]
    private $Ref;

    #[ORM\Column(type: 'string', length: 255)]
    private $Nom;

    #[ORM\ManyToOne(targetEntity: OS::class, inversedBy: 'imprimantesModeles')]
    private $Os;

    #[ORM\OneToMany(targetEntity: ImprimantesPilotes::class, mappedBy: 'Modeles', orphanRemoval: true)]
    private $imprimantesPilotes;

    #[ORM\OneToMany(targetEntity: Printer::class, mappedBy: 'Model', orphanRemoval: true)]
    private $printers;

    public function __toString() {
      return (string) $this->getId();
    }

    public function __construct()
    {
        $this->imprimantesPilotes = new ArrayCollection();
        $this->printers = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getRef(): ?string
    {
        return $this->Ref;
    }

    public function setRef(string $Ref): self
    {
        $this->Ref = $Ref;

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

    public function getOs(): ?OS
    {
        return $this->Os;
    }

    public function setOs(?OS $Os): self
    {
        $this->Os = $Os;

        return $this;
    }

    /**
     * @return Collection|ImprimantesPilotes[]
     */
    public function getImprimantesPilotes(): Collection
    {
        return $this->imprimantesPilotes;
    }

    public function addImprimantesPilote(ImprimantesPilotes $imprimantesPilote): self
    {
        if (!$this->imprimantesPilotes->contains($imprimantesPilote)) {
            $this->imprimantesPilotes[] = $imprimantesPilote;
            $imprimantesPilote->setModeles($this);
        }

        return $this;
    }

    public function removeImprimantesPilote(ImprimantesPilotes $imprimantesPilote): self
    {
        if ($this->imprimantesPilotes->removeElement($imprimantesPilote)) {
            // set the owning side to null (unless already changed)
            if ($imprimantesPilote->getModeles() === $this) {
                $imprimantesPilote->setModeles(null);
            }
        }

        return $this;
    }

    /**
     * Nombre de configurations (pilotes) du modèle, calculé : remplace l'ancien « nombre de bacs » saisi.
     * EN: number of configurations (drivers) of the model, computed: replaces the former typed "number of trays".
     */
    public function getNbConfigurations(): int
    {
        return $this->imprimantesPilotes->count();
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
            $printer->setModel($this);
        }

        return $this;
    }

    public function removePrinter(Printer $printer): self
    {
        if ($this->printers->removeElement($printer)) {
            // set the owning side to null (unless already changed)
            if ($printer->getModel() === $this) {
                $printer->setModel(null);
            }
        }

        return $this;
    }
}
