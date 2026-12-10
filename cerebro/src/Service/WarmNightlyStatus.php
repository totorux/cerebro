<?php

namespace App\Service;

use App\Entity\Log;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * Tâche de nuit de repo-manager.sh (warm_nightly : mirroring, préchauffage et nettoyage du cache apt-cacher-ng).
 * Lit le bilan laissé dans var/repo-manager/warm-nightly.done (ligne 1 = fin, ligne 2 = ok|error, ligne 3 = début,
 * puis "ok|libellé" / "ko|libellé") et warm-nightly.running pendant l'exécution ; recopie chaque bilan une fois dans
 * le journal général (module « Statut des dépôts »).
 *
 * EN: nightly job of repo-manager.sh (warm_nightly). Reads the report left in var/repo-manager/warm-nightly.done and
 *     warm-nightly.running while running; copies each report once into the general log.
 */
class WarmNightlyStatus
{
    public const MODULE_JOURNAL = 'Statut des dépôts';
    /** Au-delà, la dernière exécution est jugée trop ancienne (tâche quotidienne) / Beyond this, the last run is too old */
    public const RETARD_HEURES = 36;
    /** Au-delà, une exécution sans fin est jugée interrompue / Beyond this, a run without end is considered interrupted */
    public const DUREE_MAX_HEURES = 8;

    private string $dir;

    public function __construct(KernelInterface $kernel, private readonly ?ManagerRegistry $doctrine = null)
    {
        $this->dir = $kernel->getProjectDir() . '/var/repo-manager';
    }

    /**
     * @return array{etat: string, debut: ?int, fin: ?int, checks: list<array{ok: bool, texte: string}>, ko: int}
     *         etat : jamais | en_cours | ok | erreur | interrompue | retard
     */
    public function etat(): array
    {
        $r = ['etat' => 'jamais', 'debut' => null, 'fin' => null, 'checks' => [], 'ko' => 0];
        $done = $this->dir . '/warm-nightly.done';
        if (is_readable($done)) {
            $l = file($done, FILE_IGNORE_NEW_LINES) ?: [];
            $r['fin'] = (int) ($l[0] ?? 0) ?: null;
            $r['debut'] = (int) ($l[2] ?? 0) ?: null;
            foreach (array_slice($l, 3) as $ligne) {
                if (preg_match('/^(ok|ko)\|(.+)$/', $ligne, $m)) {
                    $r['checks'][] = ['ok' => $m[1] === 'ok', 'texte' => $m[2]];
                }
            }
            $r['ko'] = count(array_filter($r['checks'], fn ($c) => !$c['ok']));
            $r['etat'] = (($l[1] ?? '') === 'ok' && $r['ko'] === 0) ? 'ok' : 'erreur';
            if ($r['etat'] === 'ok' && $r['fin'] && $r['fin'] < time() - self::RETARD_HEURES * 3600) {
                $r['etat'] = 'retard';
            }
        }
        $running = $this->dir . '/warm-nightly.running';
        if (is_readable($running)) {
            $debut = (int) trim((string) file_get_contents($running));
            if ($debut > ($r['fin'] ?? 0)) {
                $r['debut'] = $debut;
                $r['etat'] = $debut > time() - self::DUREE_MAX_HEURES * 3600 ? 'en_cours' : 'interrompue';
            }
        }

        return $r;
    }

    /**
     * Recopie le dernier bilan dans le journal général s'il n'y est pas encore (date = fin de la tâche).
     * EN: copies the last report into the general log if not there yet (date = end of the job).
     */
    public function synchroniserJournal(): int
    {
        $e = $this->etat();
        if ($this->doctrine === null || !$e['fin'] || !in_array($e['etat'], ['ok', 'erreur', 'retard'], true)) {
            return 0;
        }
        $fichier = $this->dir . '/warm-nightly.journal';
        if (trim((string) @file_get_contents($fichier)) === (string) $e['fin']) {
            return 0;
        }
        $duree = $e['debut'] ? max(1, intdiv($e['fin'] - $e['debut'], 60)) : null;
        $textes = array_column($e['checks'], 'texte');
        $ko = array_column(array_filter($e['checks'], fn ($c) => !$c['ok']), 'texte');
        $detail = $e['ko'] === 0
            ? sprintf('Préchauffage de nuit terminé%s : %s', $duree ? ' en ' . $duree . ' min' : '', implode(' ; ', $textes))
            : sprintf('Préchauffage de nuit en erreur (%d problème(s)) : %s', $e['ko'], implode(' ; ', $ko));
        $detail = mb_strlen($detail) > 255 ? mb_substr($detail, 0, 254) . '…' : $detail;
        $date = (new \DateTimeImmutable('@' . $e['fin']))->setTimezone(new \DateTimeZone(date_default_timezone_get()));
        $em = $this->doctrine->getManager();
        $ajout = 0;
        if (!$em->getRepository(Log::class)->findOneBy(['Module' => self::MODULE_JOURNAL, 'Date' => $date, 'Details' => $detail])) {
            $log = new Log('repo-manager', $e['ko'] === 0 ? 'Vérification' : 'Erreur', self::MODULE_JOURNAL, $detail);
            $log->setDate($date);
            $em->persist($log);
            $em->flush();
            $ajout = 1;
        }
        @file_put_contents($fichier, $e['fin'] . "\n");

        return $ajout;
    }
}
