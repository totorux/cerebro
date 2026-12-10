<?php

namespace App\Entity;

use App\Repository\DebsRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: DebsRepository::class)]
class Debs
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private $id;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private $Name;

    #[ORM\ManyToOne(targetEntity: OS::class, inversedBy: 'debs')]
    private $System;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private $Version;

    #[ORM\Column(type: 'string', length: 255)]
    private $File;

    #[ORM\Column(type: 'datetime')]
    private $Date;

    #[ORM\Column(type: 'boolean', nullable: true)]
    private $repochk;

    public function getId(): ?int
    {
        return $this->id;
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

    public function getSystem(): ?OS
    {
        return $this->System;
    }

    public function setSystem(?OS $System): self
    {
        $this->System = $System;

        return $this;
    }

    public function getVersion(): ?string
    {
        return $this->Version;
    }

    public function setVersion(?string $Version): self
    {
        $this->Version = $Version;

        return $this;
    }

    public function getFile(): ?string
    {
        return $this->File;
    }

    public function setFile(string $File): self
    {
        $this->File = $File;

        return $this;
    }

    public function getDate(): ?\DateTimeInterface
    {
        return $this->Date;
    }

    public function setDate(\DateTimeInterface $Date): self
    {
        $this->Date = $Date;

        return $this;
    }

    public function getRepochk(): ?bool
    {
        return $this->repochk;
    }

    public function setRepochk(?bool $repochk): self
    {
        $this->repochk = $repochk;

        return $this;
    }
    public function __toString() {
      return (string) $this->getId();
    }
}
