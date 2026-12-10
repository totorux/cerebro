<?php

namespace App\Entity;

use App\Repository\CompteRepository;
use App\Security\Outils;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\EquatableInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Compte permettant de se connecter à Cerebro : local (mot de passe dans Cerebro)
 * ou AD (mot de passe vérifié dans l'annuaire, compte créé à la première connexion).
 *
 * À ne pas confondre avec App\Entity\Utilisateurs (utilisateurs des postes gérés par Cerebro).
 */
#[ORM\Entity(repositoryClass: CompteRepository::class)]
#[ORM\Table(name: 'cerebro_compte')]
#[UniqueEntity(fields: ['identifiant'], message: 'Un compte utilise déjà cet identifiant.')]
class Compte implements UserInterface, PasswordAuthenticatedUserInterface, EquatableInterface
{
    public const SOURCE_LOCAL = 'local';
    public const SOURCE_AD = 'ldap';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    /** Identifiant de connexion, en minuscules */
    #[ORM\Column(type: 'string', length: 180, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 180)]
    #[Assert\Regex(pattern: '/^[^\s]+$/', message: "L'identifiant ne doit pas contenir d'espace.")]
    private string $identifiant = '';

    #[ORM\Column(type: 'string', length: 10)]
    #[Assert\Choice(choices: [self::SOURCE_LOCAL, self::SOURCE_AD])]
    private string $source = self::SOURCE_LOCAL;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    private ?string $nom = null;

    /** Empreinte du mot de passe (comptes locaux uniquement) */
    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $motDePasse = null;

    /** Tous les droits, y compris la gestion des comptes et des groupes */
    #[ORM\Column(type: 'boolean', options: ['default' => false])]
    private bool $superAdmin = false;

    #[ORM\Column(type: 'boolean', options: ['default' => true])]
    private bool $actif = true;

    /** Langue de l'interface choisie par l'utilisateur (null : langue par défaut, CEREBRO_LOCALE) */
    #[ORM\Column(type: 'string', length: 5, nullable: true)]
    private ?string $langue = null;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $creeLe;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $derniereConnexion = null;

    /** @var Collection<int, GroupeAcces> */
    #[ORM\ManyToMany(targetEntity: GroupeAcces::class, inversedBy: 'comptes')]
    #[ORM\JoinTable(name: 'cerebro_compte_groupe')]
    #[ORM\OrderBy(['nom' => 'ASC'])]
    private Collection $groupes;

    public function __construct()
    {
        $this->groupes = new ArrayCollection();
        $this->creeLe = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getIdentifiant(): string
    {
        return $this->identifiant;
    }

    public function setIdentifiant(?string $identifiant): self
    {
        $this->identifiant = mb_strtolower(trim((string) $identifiant));

        return $this;
    }

    public function getUserIdentifier(): string
    {
        return $this->identifiant;
    }

    public function getSource(): string
    {
        return $this->source;
    }

    public function setSource(?string $source): self
    {
        $this->source = (string) $source;

        return $this;
    }

    public function isLocal(): bool
    {
        return $this->source === self::SOURCE_LOCAL;
    }

    public function getNom(): ?string
    {
        return $this->nom;
    }

    public function setNom(?string $nom): self
    {
        $this->nom = $nom !== null ? trim($nom) : null;

        return $this;
    }

    /** Nom affiché : nom complet s'il est connu, sinon l'identifiant */
    public function getNomAffiche(): string
    {
        return $this->nom ?: $this->identifiant;
    }

    public function getPassword(): ?string
    {
        return $this->motDePasse;
    }

    public function setMotDePasse(?string $empreinte): self
    {
        $this->motDePasse = $empreinte;

        return $this;
    }

    public function isSuperAdmin(): bool
    {
        return $this->superAdmin;
    }

    public function setSuperAdmin(bool $superAdmin): self
    {
        $this->superAdmin = $superAdmin;

        return $this;
    }

    public function isActif(): bool
    {
        return $this->actif;
    }

    public function setActif(bool $actif): self
    {
        $this->actif = $actif;

        return $this;
    }

    public function getLangue(): ?string
    {
        return $this->langue;
    }

    public function setLangue(?string $langue): self
    {
        $this->langue = $langue;

        return $this;
    }

    public function getCreeLe(): \DateTimeImmutable
    {
        return $this->creeLe;
    }

    public function getDerniereConnexion(): ?\DateTimeImmutable
    {
        return $this->derniereConnexion;
    }

    public function setDerniereConnexion(?\DateTimeImmutable $quand): self
    {
        $this->derniereConnexion = $quand;

        return $this;
    }

    /** @return Collection<int, GroupeAcces> */
    public function getGroupes(): Collection
    {
        return $this->groupes;
    }

    public function addGroupe(GroupeAcces $groupe): self
    {
        if (!$this->groupes->contains($groupe)) {
            $this->groupes->add($groupe);
        }

        return $this;
    }

    public function removeGroupe(GroupeAcces $groupe): self
    {
        $this->groupes->removeElement($groupe);

        return $this;
    }

    /**
     * Droit effectif sur un outil (« rubrique.page », ou rubrique entière) : cumul des groupes
     * (modification > lecture > aucun).
     * Le super administrateur a toujours le droit de modification.
     */
    public function getDroit(string $outil): ?string
    {
        if ($this->superAdmin) {
            return Outils::MODIFICATION;
        }
        // Rubrique : droit le plus élevé parmi ses pages
        if (Outils::estRubrique($outil)) {
            $droit = null;
            foreach (Outils::pagesDe($outil) as $page) {
                $niveau = $this->getDroit($page);
                if ($niveau === Outils::MODIFICATION) {
                    return Outils::MODIFICATION;
                }
                $droit = $niveau ?? $droit;
            }

            return $droit;
        }
        $droit = null;
        foreach ($this->groupes as $groupe) {
            $niveau = $groupe->getDroit($outil);
            if ($niveau === Outils::MODIFICATION) {
                return Outils::MODIFICATION;
            }
            if ($niveau === Outils::LECTURE) {
                $droit = Outils::LECTURE;
            }
        }

        return $droit;
    }

    public function peutConsulter(string $outil): bool
    {
        return $this->getDroit($outil) !== null;
    }

    public function peutModifier(string $outil): bool
    {
        return $this->getDroit($outil) === Outils::MODIFICATION;
    }

    public function getRoles(): array
    {
        return $this->superAdmin ? ['ROLE_USER', 'ROLE_SUPER_ADMIN'] : ['ROLE_USER'];
    }

    public function eraseCredentials(): void
    {
    }

    /**
     * Session invalidée si le compte a été désactivé, ou si son mot de passe ou son
     * identifiant ont changé depuis la connexion (l'utilisateur doit se reconnecter).
     */
    public function isEqualTo(UserInterface $user): bool
    {
        return $user instanceof self
            && $user->getId() === $this->id
            && $user->getUserIdentifier() === $this->identifiant
            && $user->getPassword() === $this->motDePasse
            && $user->isActif() === $this->actif;
    }

    /**
     * Données gardées en session : le strict nécessaire à isEqualTo(), sans les groupes
     * (le compte complet est relu en base à chaque requête).
     */
    public function __serialize(): array
    {
        return [
            'id' => $this->id,
            'identifiant' => $this->identifiant,
            'source' => $this->source,
            'motDePasse' => $this->motDePasse,
            'actif' => $this->actif,
        ];
    }

    public function __unserialize(array $data): void
    {
        $this->id = $data['id'];
        $this->identifiant = $data['identifiant'];
        $this->source = $data['source'];
        $this->motDePasse = $data['motDePasse'];
        $this->actif = $data['actif'];
        $this->groupes = new ArrayCollection();
        $this->creeLe = new \DateTimeImmutable();
    }

    public function __toString(): string
    {
        return $this->getNomAffiche();
    }
}
