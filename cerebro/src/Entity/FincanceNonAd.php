<?php

namespace App\Entity;

use App\Repository\FincanceNonAdRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: FincanceNonAdRepository::class)]
class FincanceNonAd
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private $id;

    #[ORM\Column(type: 'string', length: 255)]
    #[Assert\NotBlank]
    private $utilisateurs;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUtilisateurs(): ?string
    {
        return $this->utilisateurs;
    }

    public function setUtilisateurs(string $utilisateurs): self
    {
        $this->utilisateurs = $utilisateurs;

        return $this;
    }
}
