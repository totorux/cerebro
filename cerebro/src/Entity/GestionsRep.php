<?php

namespace App\Entity;

use App\Repository\GestionsRepRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: GestionsRepRepository::class)]
class GestionsRep
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private $id;

    #[ORM\Column(type: 'string', length: 255)]
    private $Repo;

    #[ORM\Column(type: 'boolean')]
    private $Status;

    #[ORM\Column(type: 'string', length: 255)]
    private $Action;

    #[ORM\Column(type: 'boolean')]
    private $maj;

    #[ORM\ManyToOne(targetEntity: OS::class, inversedBy: 'gestionsReps')]
    private $System;

    #[ORM\Column(type: 'datetime')]
    private $Date;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getRepo(): ?string
    {
        return $this->Repo;
    }

    public function setRepo(string $Repo): self
    {
        $this->Repo = $Repo;

        return $this;
    }

    public function getStatus(): ?bool
    {
        return $this->Status;
    }

    public function setStatus(bool $Status): self
    {
        $this->Status = $Status;

        return $this;
    }

    public function getAction(): ?string
    {
        return $this->Action;
    }

    public function setAction(string $Action): self
    {
        $this->Action = $Action;

        return $this;
    }

    public function getMaj(): ?bool
    {
        return $this->maj;
    }

    public function setMaj(bool $maj): self
    {
        $this->maj = $maj;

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

    public function getDate(): ?\DateTimeInterface
    {
        return $this->Date;
    }

    public function setDate(\DateTimeInterface $Date): self
    {
        $this->Date = $Date;

        return $this;
    }
}
