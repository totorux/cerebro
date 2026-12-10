<?php

namespace App\Service;

use App\Entity\Applications;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Paquets à supprimer des postes d'une distribution (admin/os/) : lecture de la saisie, contrôles et conflits
 * avec les programmes (ligne debs="…" de leur script). Sur le poste, un paquet utilisé par un programme attribué
 * à l'utilisateur est gardé (cerebro-cli, admin-apps.sh).
 * EN: packages to remove from the computers of a distribution: input parsing, checks and conflicts with the
 *     programs (debs="…" line of their script). On the computer, a package used by an assigned program is kept.
 */
class PaquetsSupprimes
{
    /** Nom de paquet Debian, avec architecture facultative (paquet:i386) / Debian package name, optional architecture */
    public const MOTIF = '/^[a-z0-9][a-z0-9+.\-]+(:[a-z0-9]+)?$/';

    /** Jamais supprimés depuis Cerebro (le poste perdrait sa gestion) / Never removed from Cerebro (the computer would lose its management) */
    public const PROTEGES = ['cerebro-cli', 'cerebro-keyring'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        #[Autowire('%app_directory%')] private readonly string $dossierScripts,
    ) {
    }

    /**
     * Lit la saisie (un paquet par ligne ; espaces et virgules acceptés aussi)
     * EN: parses the input (one package per line; spaces and commas accepted too)
     * @return array{paquets: list<string>, invalides: list<string>, proteges: list<string>}
     */
    public static function lire(string $saisie): array
    {
        $paquets = $invalides = $proteges = [];
        foreach (preg_split('/[\s,;]+/', strtolower($saisie), -1, PREG_SPLIT_NO_EMPTY) as $nom) {
            if (!preg_match(self::MOTIF, $nom)) {
                $invalides[] = $nom;
            } elseif (in_array(explode(':', $nom)[0], self::PROTEGES, true)) {
                $proteges[] = $nom;
            } elseif (!in_array($nom, $paquets, true)) {
                $paquets[] = $nom;
            }
        }

        return ['paquets' => $paquets, 'invalides' => array_values(array_unique($invalides)), 'proteges' => array_values(array_unique($proteges))];
    }

    /**
     * Paquets de la liste installés par un programme : paquet => noms des programmes
     * EN: packages of the list installed by a program: package => program names
     * @param list<string> $paquets
     * @return array<string, list<string>>
     */
    public function conflits(array $paquets): array
    {
        if ($paquets === []) {
            return [];
        }
        $conflits = [];
        foreach ($this->paquetsDesProgrammes() as $programme => $debs) {
            foreach (array_intersect($paquets, $debs) as $p) {
                $conflits[$p][] = $programme;
            }
        }
        ksort($conflits);

        return $conflits;
    }

    /**
     * Paquets installés par chaque programme (ligne debs="…" de son script, comme user_app_manage sur le poste)
     * EN: packages installed by each program (debs="…" line of its script, as user_app_manage on the computer)
     * @return array<string, list<string>>
     */
    public function paquetsDesProgrammes(): array
    {
        $resultat = [];
        foreach ($this->em->getRepository(Applications::class)->findAll() as $app) {
            $script = basename((string) $app->getScripts());
            $fichier = $this->dossierScripts . '/' . $script;
            if ($script === '' || !is_file($fichier) || !is_readable($fichier)) {
                continue;
            }
            $debs = [];
            foreach (file($fichier, FILE_IGNORE_NEW_LINES) ?: [] as $ligne) {
                if (str_contains($ligne, 'debs=') && preg_match('/debs="([^"]*)"/', $ligne, $m)) {
                    array_push($debs, ...preg_split('/\s+/', strtolower($m[1]), -1, PREG_SPLIT_NO_EMPTY));
                }
            }
            if ($debs !== []) {
                $resultat[(string) $app->getNom()] = array_values(array_unique($debs));
            }
        }

        return $resultat;
    }
}
