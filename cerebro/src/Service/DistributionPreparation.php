<?php

namespace App\Service;

use App\Entity\Log;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * Préparation d'une distribution ajoutée dans Cerebro : lance « repo-manager.sh -c --cerebro_action prepare_dist »
 * (dossiers public/debs, dépôts custom testing et stable, amorçage du cache apt-cacher-ng, cerebro-keyring)
 * et lit le bilan qu'il laisse dans var/repo-manager/prepare-dist-<système>.done :
 *   ligne 1 = fin (epoch), ligne 2 = ok|error, puis une ligne « ok|libellé » ou « ko|libellé » par contrôle.
 *
 * EN: preparation of a distribution added in Cerebro: runs repo-manager.sh prepare_dist and reads the report
 *     it leaves in var/repo-manager/prepare-dist-<system>.done.
 *
 * Chaque bilan est recopié une fois dans le journal général (module « Gestion des systèmes d'exploitation »), qui en
 * assure la conservation (rétention JOURNAL_RETENTION_JOURS). EN: each report is copied once into the general log.
 */
class DistributionPreparation
{
    /** Nom attendu par les scripts : Système_NomDeCode_Version / Name expected by the scripts */
    public const MOTIF_NOM = '/^[A-Za-z]+_[A-Za-z]+_[0-9.]+$/';

    private string $dir;

    public const MODULE_JOURNAL = 'Gestion des systèmes d\'exploitation';

    public function __construct(KernelInterface $kernel, private readonly ?ManagerRegistry $doctrine = null)
    {
        $this->dir = $kernel->getProjectDir() . '/var/repo-manager';
    }

    public static function nomValide(string $system): bool
    {
        return (bool) preg_match(self::MOTIF_NOM, $system);
    }

    /** Lance la préparation en arrière-plan (sans attendre) / Starts the preparation in the background */
    public function lancer(string $system, string $par = ''): bool
    {
        if (!self::nomValide($system)) {
            return false;
        }
        if (!is_dir($this->dir)) {
            @mkdir($this->dir, 0775, true);
        }
        $logFile = '/var/log/repo-manager/' . date('Y-m-d_His') . '_prepare_dist_' . $system . '.log';
        @unlink($this->dir . '/prepare-dist-' . $system . '.done');
        @file_put_contents($this->dir . '/prepare-dist-' . $system . '.running', time() . "\n" . $logFile . "\n");
        // Auteur pour le journal général (repo-manager ne connaît pas l'utilisateur) / Author for the general log
        @file_put_contents($this->dir . '/prepare-dist-' . $system . '.par', $par . "\n");
        exec('setsid sudo /var/repo/repo-manager.sh -c --cerebro_action prepare_dist --distname ' . escapeshellarg($system)
            . ' > ' . escapeshellarg($logFile) . ' 2>&1 < /dev/null &');

        return true;
    }

    /**
     * État de chaque distribution préparée : en cours, ou dernier bilan.
     *
     * @return array<string, array{running: bool, ok?: bool, end?: int, checks?: list<array{ok: bool, texte: string}>, log?: string}>
     */
    public function etats(): array
    {
        $etats = [];
        foreach (glob($this->dir . '/prepare-dist-*.done') ?: [] as $f) {
            $lignes = file($f, FILE_IGNORE_NEW_LINES) ?: [];
            $checks = [];
            foreach (array_slice($lignes, 2) as $l) {
                if (str_contains($l, '|')) {
                    [$etat, $texte] = explode('|', $l, 2);
                    $checks[] = ['ok' => $etat === 'ok', 'texte' => $texte];
                }
            }
            $etats[substr(basename($f, '.done'), strlen('prepare-dist-'))] = [
                'running' => false,
                'ok' => ($lignes[1] ?? '') === 'ok',
                'end' => (int) ($lignes[0] ?? filemtime($f)),
                'checks' => $checks,
            ];
        }
        foreach (glob($this->dir . '/prepare-dist-*.running') ?: [] as $f) {
            $lignes = file($f, FILE_IGNORE_NEW_LINES) ?: [];
            $system = substr(basename($f, '.running'), strlen('prepare-dist-'));
            $debut = (int) ($lignes[0] ?? filemtime($f));
            // Plus de 30 min sans bilan ni processus : abandonnée / More than 30 min without report nor process: abandoned
            if (time() - $debut > 1800 && !$this->enCours($system)) {
                $etats[$system] = ['running' => false, 'ok' => false, 'end' => $debut, 'log' => $lignes[1] ?? '',
                    'checks' => [['ok' => false, 'texte' => 'Préparation interrompue sans bilan (voir le journal ' . ($lignes[1] ?? '') . ')']]];
                continue;
            }
            $etats[$system] = ['running' => true, 'log' => $lignes[1] ?? ''];
        }

        return $etats;
    }

    /**
     * Recopie dans le journal général les bilans pas encore journalisés (date = fin de la vérification).
     * EN: copies into the general log the reports not logged yet (date = end of the check).
     */
    public function synchroniserJournal(): int
    {
        if ($this->doctrine === null) {
            return 0;
        }
        $fichier = $this->dir . '/journal-sync.json';
        $vus = is_readable($fichier) ? (json_decode((string) file_get_contents($fichier), true) ?: []) : [];
        $em = $this->doctrine->getManager();
        $ajouts = 0;
        $nouveaux = false;
        foreach ($this->etats() as $system => $e) {
            if ($e['running'] || !isset($e['end'])) {
                continue;
            }
            $cle = $system . '|' . $e['end'];
            if (in_array($cle, $vus, true)) {
                continue;
            }
            $ko = array_column(array_filter($e['checks'] ?? [], fn ($c) => !$c['ok']), 'texte');
            $nbOk = count($e['checks'] ?? []) - count($ko);
            $detail = $e['ok']
                ? sprintf('OS : %s : vérification des dossiers et dépôts terminée, %d contrôle(s) ok', $system, $nbOk)
                : sprintf('OS : %s : vérification des dossiers et dépôts en erreur (%d ok, %d ko) : %s', $system, $nbOk, count($ko), implode(' ; ', $ko));
            $par = trim((string) @file_get_contents($this->dir . '/prepare-dist-' . $system . '.par'));
            $log = new Log($par !== '' ? mb_substr($par, 0, 255) : 'repo-manager', $e['ok'] ? 'Vérification' : 'Erreur',
                self::MODULE_JOURNAL, mb_strlen($detail) > 255 ? mb_substr($detail, 0, 254) . '…' : $detail);
            $log->setDate((new \DateTimeImmutable('@' . $e['end']))->setTimezone(new \DateTimeZone(date_default_timezone_get())));
            $vus[] = $cle;
            $nouveaux = true;
            // Déjà dans le journal (registre perdu) : pas de doublon / Already in the log (registry lost): no duplicate
            if ($em->getRepository(Log::class)->findOneBy(['Module' => self::MODULE_JOURNAL, 'Date' => $log->getDate(), 'Details' => $log->getDetails()])) {
                continue;
            }
            $em->persist($log);
            $ajouts++;
        }
        if ($nouveaux) {
            $em->flush();
            @file_put_contents($fichier, json_encode(array_slice($vus, -500)));
        }

        return $ajouts;
    }

    /** Supprime les indicateurs d'une distribution (suppression de la distribution) / Removes the markers of a distribution */
    public function oublier(string $system): void
    {
        if (preg_match('/^[A-Za-z0-9._-]+$/', $system)) {
            @unlink($this->dir . '/prepare-dist-' . $system . '.done');
            @unlink($this->dir . '/prepare-dist-' . $system . '.running');
            @unlink($this->dir . '/prepare-dist-' . $system . '.par');
        }
    }

    private function enCours(string $system): bool
    {
        $needle = 'prepare_dist --distname ' . $system;
        foreach (glob('/proc/[0-9]*/cmdline') ?: [] as $c) {
            $cmd = @file_get_contents($c);
            if ($cmd && str_contains(str_replace("\0", ' ', $cmd), $needle)) {
                return true;
            }
        }

        return false;
    }
}
