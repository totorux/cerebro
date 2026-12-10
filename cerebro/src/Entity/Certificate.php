<?php

namespace App\Entity;

use App\Repository\CertificateRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: CertificateRepository::class)]
class Certificate
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private $id;

    #[ORM\Column(type: 'string', length: 255)]
    private $Nom;

    #[ORM\Column(type: 'string', length: 255)]
    private $Fichier;

    #[ORM\Column(type: 'date')]
    private $Datecreation;

    #[ORM\Column(type: 'date')]
    private $Dateexpiration;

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

    public function getFichier(): ?string
    {
        return $this->Fichier;
    }

    public function setFichier(string $Fichier): self
    {
        $this->Fichier = $Fichier;

        return $this;
    }

    public function getDatecreation(): ?\DateTimeInterface
    {
        return $this->Datecreation;
    }

    public function setDatecreation(\DateTimeInterface $Datecreation): self
    {
        $this->Datecreation = $Datecreation;

        return $this;
    }

    public function getDateexpiration(): ?\DateTimeInterface
    {
        return $this->Dateexpiration;
    }

    public function setDateexpiration(\DateTimeInterface $Dateexpiration): self
    {
        $this->Dateexpiration = $Dateexpiration;

        return $this;
    }
}
