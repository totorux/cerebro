<?php

namespace App\Entity;

use App\Repository\GroupeAccesRepository;
use App\Security\Outils;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Groupe interne de Cerebro : porte les droits (consultation / modification) sur chaque outil.
 * Les droits d'un compte sont le cumul de ceux de ses groupes.
 */
#[ORM\Entity(repositoryClass: GroupeAccesRepository::class)]
#[ORM\Table(name: 'cerebro_groupe')]
#[UniqueEntity(fields: ['nom'], message: 'Un groupe porte déjà ce nom.')]
class GroupeAcces
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(type: 'string', length: 100, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    private string $nom = '';

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    private ?string $description = null;

    /** @var array<string, string> outil => lecture|modification (outil absent = aucun droit) */
    #[ORM\Column(type: 'json')]
    private array $droits = [];

    /** Les comptes AD créés à leur première connexion sont placés dans ce groupe */
    #[ORM\Column(type: 'boolean', options: ['default' => false])]
    private bool $defautAd = false;

    /** @var Collection<int, Compte> */
    #[ORM\ManyToMany(targetEntity: Compte::class, mappedBy: 'groupes')]
    private Collection $comptes;

    public function __construct()
    {
        $this->comptes = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNom(): string
    {
        return $this->nom;
    }

    public function setNom(?string $nom): self
    {
        $this->nom = trim((string) $nom);

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): self
    {
        $this->description = $description;

        return $this;
    }

    /** @return array<string, string> */
    public function getDroits(): array
    {
        return $this->droits;
    }

    /** @param array<string, ?string> $droits outil => lecture|modification|null */
    public function setDroits(array $droits): self
    {
        $propres = [];
        foreach ($droits as $outil => $niveau) {
            if (in_array($outil, Outils::cles(), true) && in_array($niveau, [Outils::LECTURE, Outils::MODIFICATION], true)) {
                $propres[$outil] = $niveau;
            }
        }
        $this->droits = $propres;

        return $this;
    }

    public function getDroit(string $outil): ?string
    {
        return $this->droits[$outil] ?? null;
    }

    public function isDefautAd(): bool
    {
        return $this->defautAd;
    }

    public function setDefautAd(bool $defautAd): self
    {
        $this->defautAd = $defautAd;

        return $this;
    }

    /** @return Collection<int, Compte> */
    public function getComptes(): Collection
    {
        return $this->comptes;
    }

    public function __toString(): string
    {
        return $this->nom;
    }
}
