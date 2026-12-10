<?php

namespace App\Entity;

use App\Repository\ImprimantesPilotesRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ImprimantesPilotesRepository::class)]
class ImprimantesPilotes
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private $id;

    #[ORM\ManyToOne(targetEntity: ImprimantesModeles::class, inversedBy: 'imprimantesPilotes')]
    private $Modeles;

    #[ORM\Column(type: 'string', length: 255)]
    private $Ppd;

    #[ORM\Column(type: 'string', length: 255)]
    private $Nom;

    #[ORM\Column(type: 'text')]
    private $Hash;

    public function __toString() {
      return (string) $this->getId();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getModeles(): ?ImprimantesModeles
    {
        return $this->Modeles;
    }

    public function setModeles(?ImprimantesModeles $Modeles): self
    {
        $this->Modeles = $Modeles;

        return $this;
    }

    public function getPpd(): ?string
    {
        return $this->Ppd;
    }

    public function setPpd(string $Ppd): self
    {
        $this->Ppd = $Ppd;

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

    public function getHash(): ?string
    {
        return $this->Hash;
    }

    public function setHash(string $Hash): self
    {
        $this->Hash = $Hash;

        return $this;
    }
}
