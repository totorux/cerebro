<?php

namespace App\Entity;

use App\Repository\LogRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: LogRepository::class)]
class Log
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private $id;

    // DateTimeImmutable (cf. constructeur) : DBAL 4 refuse un DateTimeImmutable dans une colonne « datetime »
    #[ORM\Column(type: 'datetime_immutable')]
    private $Date;

    #[ORM\Column(type: 'string', length: 255)]
    private $User;

    #[ORM\Column(type: 'string', length: 255)]
    private $Action;

    #[ORM\Column(type: 'string', length: 255)]
    private $Details;

    #[ORM\Column(type: 'string', length: 255)]
    private $Module;

    public function __construct(string $User, string $Action, ?string $Module = null, ?string $Details = null)
    {
        $this->User = $User;
        $this->Action = $Action;
        $this->Module = $Module;
        $this->Details = $Details;
        $this->Date = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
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

    public function getUser(): ?string
    {
        return $this->User;
    }

    public function setUser(string $User): self
    {
        $this->User = $User;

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

    public function getDetails(): ?string
    {
        return $this->Details;
    }

    public function setDetails(string $Details): self
    {
        $this->Details = $Details;

        return $this;
    }

    public function getModule(): ?string
    {
        return $this->Module;
    }

    public function setModule(string $Module): self
    {
        $this->Module = $Module;

        return $this;
    }
}
