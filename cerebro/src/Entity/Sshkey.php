<?php

namespace App\Entity;

use App\Repository\SshkeyRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: SshkeyRepository::class)]
class Sshkey
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private $id;

    #[ORM\Column(type: 'string', length: 255)]
    private $Name;

    #[ORM\Column(type: 'text')]
    private $Pubkey;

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

    public function getPubkey(): ?string
    {
        return $this->Pubkey;
    }

    public function setPubkey(string $Pubkey): self
    {
        $this->Pubkey = $Pubkey;

        return $this;
    }
}
