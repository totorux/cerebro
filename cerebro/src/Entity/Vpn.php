<?php

namespace App\Entity;

use App\Repository\VpnRepository;
use Doctrine\ORM\Mapping as ORM;
use Gedmo\Timestampable\Traits\TimestampableEntity;

#[ORM\Entity(repositoryClass: VpnRepository::class)]
class Vpn
{
    // Colonnes created_at / updated_at remplies automatiquement (Gedmo Timestampable)
    use TimestampableEntity;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private $id;

    #[ORM\OneToOne(targetEntity: Utilisateurs::class, inversedBy: 'vpn')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private $IdUtilisateurs;

    #[ORM\Column(type: 'boolean', nullable: true)]
    private $AccesVPN;

    #[ORM\Column(type: 'boolean', nullable: true)]
    private $AccesProxy;

    #[ORM\Column(type: 'datetime', nullable: true)]
    private $Rev_Date;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private $commentaires;

    #[ORM\Column(type: 'boolean', nullable: true)]
    private $WGGSM;

    #[ORM\Column(type: 'boolean', nullable: true)]
    private $WGPC;

    /**
     * Date de création (ou dernière régénération) du tunnel WireGuard PC.
     */
    #[ORM\Column(type: 'datetime', nullable: true)]
    private $DateCreationWGPC;

    /**
     * Date de création (ou dernière régénération) du tunnel WireGuard GSM.
     */
    #[ORM\Column(type: 'datetime', nullable: true)]
    private $DateCreationWGGSM;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getIdUtilisateurs(): ?Utilisateurs
    {
        return $this->IdUtilisateurs;
    }

    public function setIdUtilisateurs(Utilisateurs $IdUtilisateurs): self
    {
        $this->IdUtilisateurs = $IdUtilisateurs;

        return $this;
    }

    public function getAccesVPN(): ?bool
    {
        return $this->AccesVPN;
    }

    public function setAccesVPN(?bool $AccesVPN): self
    {
        $this->AccesVPN = $AccesVPN;

        return $this;
    }

    public function getAccesProxy(): ?bool
    {
        return $this->AccesProxy;
    }

    public function setAccesProxy(?bool $AccesProxy): self
    {
        $this->AccesProxy = $AccesProxy;

        return $this;
    }

    public function getRevDate(): ?\DateTimeInterface
    {
        return $this->Rev_Date;
    }

    public function setRevDate(\DateTimeInterface $Rev_Date): self
    {
        $this->Rev_Date = $Rev_Date;

        return $this;
    }

    public function getCommentaires(): ?string
    {
        return $this->commentaires;
    }

    public function setCommentaires(?string $commentaires): self
    {
        $this->commentaires = $commentaires;

        return $this;
    }

    public function getWGGSM(): ?bool
    {
        return $this->WGGSM;
    }

    public function setWGGSM(?bool $WGGSM): self
    {
        $this->WGGSM = $WGGSM;

        return $this;
    }

    public function getWGPC(): ?bool
    {
        return $this->WGPC;
    }

    public function setWGPC(?bool $WGPC): self
    {
        $this->WGPC = $WGPC;

        return $this;
    }

    public function getDateCreationWGPC(): ?\DateTimeInterface
    {
        return $this->DateCreationWGPC;
    }

    public function setDateCreationWGPC(?\DateTimeInterface $DateCreationWGPC): self
    {
        $this->DateCreationWGPC = $DateCreationWGPC;

        return $this;
    }

    public function getDateCreationWGGSM(): ?\DateTimeInterface
    {
        return $this->DateCreationWGGSM;
    }

    public function setDateCreationWGGSM(?\DateTimeInterface $DateCreationWGGSM): self
    {
        $this->DateCreationWGGSM = $DateCreationWGGSM;

        return $this;
    }
}
