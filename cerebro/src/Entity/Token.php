<?php

namespace App\Entity;

use App\Repository\TokenRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: TokenRepository::class)]
class Token
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private $id;

    #[ORM\Column(type: 'string', length: 255)]
    private $model;

    #[ORM\Column(type: 'string', length: 255)]
    private $numSerie;

    #[ORM\Column(type: 'text')]
    private $u2f;

    #[ORM\Column(type: 'string', length: 255)]
    private $luks;

    #[ORM\Column(type: 'datetime')]
    private $ceatedAt;

    #[ORM\Column(type: 'datetime')]
    private $expireAt;

    #[ORM\ManyToMany(targetEntity: UtilisateursToken::class, mappedBy: 'Token')]
    private $utilisateursTokens;

    #[ORM\Column(type: 'boolean')]
    private $lost;

    #[ORM\Column(type: 'date', nullable: true)]
    private $lostdate;

    public function __construct()
    {
        $this->utilisateursTokens = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getModel(): ?string
    {
        return $this->model;
    }

    public function setModel(string $model): self
    {
        $this->model = $model;

        return $this;
    }

    public function getNumSerie(): ?string
    {
        return $this->numSerie;
    }

    public function setNumSerie(string $numSerie): self
    {
        $this->numSerie = $numSerie;

        return $this;
    }

    public function getU2f(): ?string
    {
        return $this->u2f;
    }

    public function setU2f(string $u2f): self
    {
        $this->u2f = $u2f;

        return $this;
    }

    public function getLuks(): ?string
    {
        return $this->luks;
    }

    public function setLuks(string $luks): self
    {
        $this->luks = $luks;

        return $this;
    }

    public function getCeatedAt(): ?\DateTimeInterface
    {
        return $this->ceatedAt;
    }

    public function setCeatedAt(\DateTimeInterface $ceatedAt): self
    {
        $this->ceatedAt = $ceatedAt;

        return $this;
    }

    public function getExpireAt(): ?\DateTimeInterface
    {
        return $this->expireAt;
    }

    public function setExpireAt(\DateTimeInterface $expireAt): self
    {
        $this->expireAt = $expireAt;

        return $this;
    }
    public function __toString() {
      return (string) $this->getId();
    }

    /**
     * @return Collection<int, UtilisateursToken>
     */
    public function getUtilisateursTokens(): Collection
    {
        return $this->utilisateursTokens;
    }

    public function addUtilisateursToken(UtilisateursToken $utilisateursToken): self
    {
        if (!$this->utilisateursTokens->contains($utilisateursToken)) {
            $this->utilisateursTokens[] = $utilisateursToken;
            $utilisateursToken->addToken($this);
        }

        return $this;
    }

    public function removeUtilisateursToken(UtilisateursToken $utilisateursToken): self
    {
        if ($this->utilisateursTokens->removeElement($utilisateursToken)) {
            $utilisateursToken->removeToken($this);
        }

        return $this;
    }

    public function getLost(): ?bool
    {
        return $this->lost;
    }

    public function setLost(bool $lost): self
    {
        $this->lost = $lost;

        return $this;
    }

    public function getLostdate(): ?\DateTimeInterface
    {
        return $this->lostdate;
    }

    public function setLostdate(?\DateTimeInterface $lostdate): self
    {
        $this->lostdate = $lostdate;

        return $this;
    }

}
