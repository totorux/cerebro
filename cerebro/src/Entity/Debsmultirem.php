<?php

namespace App\Entity;

use App\Repository\DebsmultiremRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: DebsmultiremRepository::class)]
class Debsmultirem
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private $id;

    #[ORM\ManyToMany(targetEntity: Debs::class)]
    private $Debs;

    public function __construct()
    {
        $this->Debs = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    /**
     * @return Collection<int, Debs>
     */
    public function getDebs(): Collection
    {
        return $this->Debs;
    }

    public function addDeb(Debs $deb): self
    {
        if (!$this->Debs->contains($deb)) {
            $this->Debs[] = $deb;
        }

        return $this;
    }

    public function removeDeb(Debs $deb): self
    {
        $this->Debs->removeElement($deb);

        return $this;
    }
}
