<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Dernier signalement d'un poste (cerebro-cli 86 et plus) : version de cerebro-keyring installée,
 * clés GPG et certificat HTTPS auxquels il fait confiance. Sert au taux d'adoption des rotations.
 * EN: last report of a computer: installed cerebro-keyring version, trusted GPG keys and HTTPS certificate.
 */
#[ORM\Entity]
#[ORM\Table(name: 'cerebro_keyring_rapport')]
#[ORM\UniqueConstraint(name: 'uniq_keyring_rapport_nom', columns: ['nom'])]
class KeyringRapport
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    /** Nom du poste (hostname, comme Ordinateur::Nom) */
    #[ORM\Column(type: 'string', length: 255)]
    private string $nom;

    /** Version de cerebro-keyring installée (null : paquet absent) */
    #[ORM\Column(type: 'string', length: 32, nullable: true)]
    private ?string $version = null;

    #[ORM\Column(type: 'string', length: 32, nullable: true)]
    private ?string $cliVersion = null;

    /** Empreintes des clés GPG du trousseau installé, séparées par des espaces */
    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $gpg = null;

    /** Empreinte SHA-256 du certificat présenté par Cerebro, vue par le poste */
    #[ORM\Column(type: 'string', length: 64, nullable: true)]
    private ?string $httpsVu = null;

    /** Fichier de confiance HTTPS utilisé par cerebro-cli : keyring ou ancien */
    #[ORM\Column(type: 'string', length: 16, nullable: true)]
    private ?string $confiance = null;

    /** Ligne custom des dépôts : signed (signed-by) ou plain */
    #[ORM\Column(type: 'string', length: 16, nullable: true)]
    private ?string $sources = null;

    #[ORM\Column(type: 'string', length: 64, nullable: true)]
    private ?string $ip = null;

    #[ORM\Column(type: 'datetime')]
    private \DateTimeInterface $date;

    public function __construct(string $nom)
    {
        $this->nom = $nom;
        $this->date = new \DateTime();
    }

    public function getId(): ?int { return $this->id; }
    public function getNom(): string { return $this->nom; }
    public function getVersion(): ?string { return $this->version; }
    public function setVersion(?string $v): self { $this->version = $v; return $this; }
    public function getCliVersion(): ?string { return $this->cliVersion; }
    public function setCliVersion(?string $v): self { $this->cliVersion = $v; return $this; }
    public function getGpg(): ?string { return $this->gpg; }
    public function setGpg(?string $v): self { $this->gpg = $v; return $this; }
    /** @return string[] */
    public function getGpgListe(): array { return array_values(array_filter(explode(' ', (string) $this->gpg))); }
    public function getHttpsVu(): ?string { return $this->httpsVu; }
    public function setHttpsVu(?string $v): self { $this->httpsVu = $v; return $this; }
    public function getConfiance(): ?string { return $this->confiance; }
    public function setConfiance(?string $v): self { $this->confiance = $v; return $this; }
    public function getSources(): ?string { return $this->sources; }
    public function setSources(?string $v): self { $this->sources = $v; return $this; }
    public function getIp(): ?string { return $this->ip; }
    public function setIp(?string $v): self { $this->ip = $v; return $this; }
    public function getDate(): \DateTimeInterface { return $this->date; }
    public function setDate(\DateTimeInterface $d): self { $this->date = $d; return $this; }
}
