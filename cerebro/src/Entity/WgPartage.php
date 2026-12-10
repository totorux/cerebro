<?php

namespace App\Entity;

use App\Repository\WgPartageRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Lien de partage à usage unique d'une configuration WireGuard.
 *
 * Le jeton en clair n'est JAMAIS stocké : seule son empreinte SHA-256 est en base.
 * Une fuite de la table ne permet donc pas de reconstruire les liens.
 */
#[ORM\Entity(repositoryClass: WgPartageRepository::class)]
#[ORM\Table(name: 'wg_partage')]
#[ORM\Index(name: 'idx_wg_partage_vpn_type', columns: ['vpn_id', 'type'])]
class WgPartage
{
    public const TYPE_GSM = 'wggsm';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private $id;

    #[ORM\ManyToOne(targetEntity: Vpn::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private $vpn;

    #[ORM\Column(type: 'string', length: 10)]
    private $type;

    /**
     * Empreinte SHA-256 (hex) du jeton.
     */
    #[ORM\Column(type: 'string', length: 64, unique: true)]
    private $tokenHash;

    #[ORM\Column(type: 'datetime_immutable')]
    private $dateCreation;

    /**
     * Date à laquelle le lien a été consommé (null = pas encore utilisé).
     */
    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private $dateUtilisation;

    /**
     * IP du client qui a consommé le lien (traçabilité).
     */
    #[ORM\Column(type: 'string', length: 45, nullable: true)]
    private $ipUtilisation;

    /**
     * Date de révocation (nouveau lien généré, tunnel recréé...).
     */
    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private $dateRevocation;

    /**
     * Identifiant de l'administrateur qui a créé le lien.
     */
    #[ORM\Column(type: 'string', length: 180, nullable: true)]
    private $creePar;

    public function __construct(
        Vpn $vpn,
        string $type,
        string $tokenHash,
        \DateTimeImmutable $dateCreation,
        ?string $creePar = null
    ) {
        $this->vpn = $vpn;
        $this->type = $type;
        $this->tokenHash = $tokenHash;
        $this->dateCreation = $dateCreation;
        $this->creePar = $creePar;
    }

    public static function hasherToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * Pas de limite de durée : le lien reste valable tant qu'il n'a été ni consulté ni révoqué.
     */
    public function estUtilisable(): bool
    {
        return $this->dateUtilisation === null
            && $this->dateRevocation === null;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getVpn(): Vpn
    {
        return $this->vpn;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getTokenHash(): string
    {
        return $this->tokenHash;
    }

    public function getDateCreation(): \DateTimeImmutable
    {
        return $this->dateCreation;
    }

    public function getDateUtilisation(): ?\DateTimeImmutable
    {
        return $this->dateUtilisation;
    }

    public function getIpUtilisation(): ?string
    {
        return $this->ipUtilisation;
    }

    public function getDateRevocation(): ?\DateTimeImmutable
    {
        return $this->dateRevocation;
    }

    public function getCreePar(): ?string
    {
        return $this->creePar;
    }
}
