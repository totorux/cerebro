<?php

namespace App\Entity;

use App\Repository\PrinterRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: PrinterRepository::class)]
class Printer
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private $id;

    #[ORM\Column(type: 'string', length: 255)]
    private $InventoryNumber;

    #[ORM\Column(type: 'string', length: 255)]
    private $Name;

    #[ORM\ManyToOne(targetEntity: OfficePlace::class, inversedBy: 'printers')]
    #[ORM\JoinColumn(nullable: false)]
    private $Office;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private $IpAddress;

    #[ORM\ManyToOne(targetEntity: ImprimantesModeles::class, inversedBy: 'printers')]
    #[ORM\JoinColumn(nullable: false)]
    private $Model;

    #[ORM\ManyToMany(targetEntity: Ordinateur::class, inversedBy: 'printers')]
    private $Computer;

    #[ORM\Column(type: 'boolean')]
    private $Published;

    public function __construct()
    {
        $this->Computer = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getInventoryNumber(): ?string
    {
        return $this->InventoryNumber;
    }

    public function setInventoryNumber(string $InventoryNumber): self
    {
        $this->InventoryNumber = $InventoryNumber;

        return $this;
    }

    public function getName(): ?string
    {
        return $this->Name;
    }

    public function setName(string $Name): self
    {
        $this->Name = $Name;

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

    public function getIpAddress(): ?string
    {
        return $this->IpAddress;
    }

    public function setIpAddress(?string $IpAddress): self
    {
        $this->IpAddress = $IpAddress;

        return $this;
    }

    public function getModel(): ?ImprimantesModeles
    {
        return $this->Model;
    }

    public function setModel(?ImprimantesModeles $Model): self
    {
        $this->Model = $Model;

        return $this;
    }

    /**
     * @return Collection<int, Ordinateur>
     */
    public function getComputer(): Collection
    {
        return $this->Computer;
    }

    public function addComputer(Ordinateur $computer): self
    {
        if (!$this->Computer->contains($computer)) {
            $this->Computer[] = $computer;
            $computer->addPrinter($this);
        }

        return $this;
    }

    public function removeComputer(Ordinateur $computer): self
    {
        $this->Computer->removeElement($computer);
        $computer->removePrinter($this);

        return $this;
    }

    public function getPublished(): ?bool
    {
        return $this->Published;
    }

    public function setPublished(bool $Published): self
    {
        $this->Published = $Published;

        return $this;
    }
    public function __toString() {
      return (string) $this->getId();
    }
}
