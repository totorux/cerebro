<?php

namespace App\Entity;

use App\Repository\IpsiteRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: IpsiteRepository::class)]
class Ipsite
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private $id;

    #[ORM\Column(type: 'string', length: 255)]
    private $IpSite;

    #[ORM\Column(type: 'string', length: 255)]
    private $IniSite;

    #[ORM\Column(type: 'boolean')]
    private $RepoStatus;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private $StatusID;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getIpSite(): ?string
    {
        return $this->IpSite;
    }

    public function setIpSite(string $IpSite): self
    {
        $this->IpSite = $IpSite;

        return $this;
    }

    public function getIniSite(): ?string
    {
        return $this->IniSite;
    }

    public function setIniSite(string $IniSite): self
    {
        $this->IniSite = $IniSite;

        return $this;
    }

    public function getRepoStatus(): ?bool
    {
        return $this->RepoStatus;
    }

    public function setRepoStatus(bool $RepoStatus): self
    {
        $this->RepoStatus = $RepoStatus;

        return $this;
    }

    public function getStatusID(): ?string
    {
        return $this->StatusID;
    }

    public function setStatusID(?string $StatusID): self
    {
        $this->StatusID = $StatusID;

        return $this;
    }
}
