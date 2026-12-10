<?php

namespace App\Service;

use App\Entity\OS;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * Heure de fin estimée d'une action de repo-manager.sh (page des dépôts), d'après les durées réelles des dernières
 * exécutions (var/repo-manager/action-durations.log, écrit par repo-manager.sh à la fin de chaque action).
 * Sans historique, update_testing compte 20 à 30 min par distribution ; les autres actions n'ont pas d'estimation.
 *
 * EN: estimated end time of a repo-manager.sh action, from the actual durations of the last runs
 *     (action-durations.log written by repo-manager.sh). Without history, update_testing counts 20 to 30 min
 *     per distribution; the other actions get no estimate.
 */
class DureeActionsDepots
{
    /** Dernières exécutions prises en compte / Last runs taken into account */
    public const NB_EXECUTIONS = 5;
    /** Sans historique : minutes par distribution pour update_testing / Without history: minutes per distribution */
    public const REGLE_MIN = 20;
    public const REGLE_MAX = 30;

    private string $fichier;

    public function __construct(KernelInterface $kernel, private readonly EntityManagerInterface $em)
    {
        $this->fichier = $kernel->getProjectDir() . '/var/repo-manager/action-durations.log';
    }

    /**
     * @return array{min: \DateTimeImmutable, max: \DateTimeImmutable, source: string, nb: int}|null
     *         source « historique » (nb = exécutions mesurées) ou « regle » (nb = distributions)
     */
    public function estimer(string $action, string $system, ?\DateTimeImmutable $debut): ?array
    {
        if ($debut === null) {
            return null;
        }
        $durees = $this->durees($action, $system);
        if ($durees !== []) {
            $min = min($durees);
            $max = max($durees);
            if (count($durees) === 1 || $max - $min < 120) {
                // Une seule mesure (ou des mesures identiques) : petite marge / A single measure: small margin
                $min = (int) ($min * 0.9);
                $max = (int) ceil($max * 1.15);
            }

            return ['min' => $debut->modify('+' . $min . ' seconds'), 'max' => $debut->modify('+' . $max . ' seconds'), 'source' => 'historique', 'nb' => count($durees)];
        }
        if ($action === 'update_testing') {
            $nb = max(1, count($this->em->getRepository(OS::class)->findAll()));

            return ['min' => $debut->modify('+' . (self::REGLE_MIN * $nb) . ' minutes'), 'max' => $debut->modify('+' . (self::REGLE_MAX * $nb) . ' minutes'), 'source' => 'regle', 'nb' => $nb];
        }

        return null;
    }

    /**
     * Durées (s) des dernières exécutions de l'action : même distribution d'abord, sinon toutes distributions
     * EN: durations (s) of the last runs of the action: same distribution first, otherwise any distribution
     * @return list<int>
     */
    public function durees(string $action, string $system): array
    {
        if (!is_file($this->fichier) || !is_readable($this->fichier)) {
            return [];
        }
        $memeDist = $toutes = [];
        foreach (file($this->fichier, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $ligne) {
            $c = explode('|', $ligne);
            if (count($c) !== 4 || $c[0] !== $action || !ctype_digit($c[2]) || !ctype_digit($c[3])) {
                continue;
            }
            $duree = (int) $c[3] - (int) $c[2];
            if ($duree <= 0 || $duree > 86400) {
                continue;
            }
            $toutes[] = $duree;
            if ($c[1] === $system || ($c[1] === '' && $system === '-')) {
                $memeDist[] = $duree;
            }
        }
        $retenues = $memeDist !== [] ? $memeDist : $toutes;

        return array_slice($retenues, -self::NB_EXECUTIONS);
    }
}
