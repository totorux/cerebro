<?php

namespace App\Entity;

use App\Repository\UtilisateursTokenRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: UtilisateursTokenRepository::class)]
class UtilisateursToken
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private $id;

    #[ORM\OneToOne(targetEntity: Utilisateurs::class, inversedBy: 'utilisateursToken', cascade: ['persist', 'remove'])]
    private $Utilisateur;

    #[ORM\ManyToMany(targetEntity: Token::class, inversedBy: 'utilisateursTokens')]
    private $Token;

    public function __construct()
    {
        $this->Token = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUtilisateur(): ?Utilisateurs
    {
        return $this->Utilisateur;
    }

    public function setUtilisateur(?Utilisateurs $Utilisateur): self
    {
        $this->Utilisateur = $Utilisateur;

        return $this;
    }

    /**
     * @return Collection<int, Token>
     */
    public function getToken(): Collection
    {
        return $this->Token;
    }

    public function addToken(Token $token): self
    {
        if (!$this->Token->contains($token)) {
            $this->Token[] = $token;
        }

        return $this;
    }

    public function removeToken(Token $token): self
    {
        $this->Token->removeElement($token);

        return $this;
    }
}
