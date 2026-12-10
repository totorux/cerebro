<?php

namespace App\Service;

use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * État des suppressions de distributions (repo-manager.sh -r), d'après les indicateurs :
 *   var/repo-manager/remove-dist-<système>.running : début (epoch), journal
 *   var/repo-manager/remove-dist-<système>.done    : fin (epoch), ok|error, résumé, journal
 * Écrits par Cerebro au lancement (OSController::delete) puis par repo-manager.sh (remove_dist_status).
 * Tant qu'une suppression est en cours, aucune reconstruction de dépôt ne doit être lancée.
 */
class DistributionRemovalStatus
{
    private $dir;

    public function __construct(KernelInterface $kernel, private readonly ?TranslatorInterface $translator = null)
    {
        $this->dir = $kernel->getProjectDir() . '/var/repo-manager';
    }

    public function getDir(): string
    {
        return $this->dir;
    }

    /** Suppressions en cours + terminées dans les dernières 24 h */
    public function getRemovals(): array
    {
        $removals = [];
        foreach (glob($this->dir . '/remove-dist-*.running') ?: [] as $file) {
            $lines = file($file, FILE_IGNORE_NEW_LINES) ?: [];
            $start = (int) ($lines[0] ?? filemtime($file));
            $system = substr(basename($file, '.running'), strlen('remove-dist-'));
            // Indicateur "en cours" sans processus repo-manager.sh correspondant (script jamais lancé,
            // refusé par sudo, arrêt du conteneur...) : la suppression n'est plus active, on ne bloque plus rien.
            // 2 min de grâce au démarrage, le temps que sudo lance le script.
            if (time() - $start > 120 && !$this->isProcessAlive($system)) {
                $removals[] = [
                    'system' => $system,
                    'running' => false,
                    'stale' => true,
                    'end' => filemtime($file),
                    'ok' => false,
                    'summary' => $this->t('la suppression ne tourne plus sur le serveur et n\'a laissé aucun bilan (script non lancé ou interrompu)'),
                    'log' => $lines[1] ?? '',
                ];
                continue;
            }
            $removals[] = [
                'system' => $system,
                'running' => true,
                'start' => $start,
                'minutes' => intdiv(time() - $start, 60),
                'log' => $lines[1] ?? '',
            ];
        }
        foreach (glob($this->dir . '/remove-dist-*.done') ?: [] as $file) {
            $lines = file($file, FILE_IGNORE_NEW_LINES) ?: [];
            $end = (int) ($lines[0] ?? filemtime($file));
            if (time() - $end > 86400) {
                continue;
            }
            $removals[] = [
                'system' => substr(basename($file, '.done'), strlen('remove-dist-')),
                'running' => false,
                'stale' => false,
                'end' => $end,
                'ok' => ($lines[1] ?? '') === 'ok',
                'summary' => $lines[2] ?? '',
                'log' => $lines[3] ?? '',
            ];
        }
        return $removals;
    }

    /** Première suppression en cours, ou null */
    public function getRunning(): ?array
    {
        foreach ($this->getRemovals() as $r) {
            if ($r['running']) {
                return $r;
            }
        }
        return null;
    }

    /** Un processus "repo-manager.sh -r --distname <système>" tourne-t-il ? (lecture de /proc, sans dépendance) */
    public function isProcessAlive(string $system): bool
    {
        $needle = 'repo-manager.sh -r --distname ' . $system;
        foreach (glob('/proc/[0-9]*/cmdline') ?: [] as $cmdline) {
            $cmd = @file_get_contents($cmdline);
            if ($cmd !== false && $cmd !== '' && strpos(str_replace("\0", ' ', $cmd), $needle) !== false) {
                return true;
            }
        }
        return false;
    }

    /** Masque un bilan (terminé, en échec ou abandonné) : supprime ses indicateurs */
    public function acknowledge(string $system): void
    {
        if (!preg_match('/^[A-Za-z0-9._-]+$/', $system)) {
            return;
        }
        @unlink($this->dir . '/remove-dist-' . $system . '.done');
        if (!$this->isProcessAlive($system)) {
            @unlink($this->dir . '/remove-dist-' . $system . '.running');
        }
    }

    /** Message à afficher quand une action est refusée pendant une suppression */
    public function blockedMessage(array $running): string
    {
        return $this->t(
            "Suppression de la distribution %system% en cours (depuis %minutes% min) : la reconstruction des dépôts est bloquée jusqu'à la fin.",
            ['%system%' => $running['system'], '%minutes%' => $running['minutes']]);
    }

    private function t(string $texte, array $parametres = []): string
    {
        return $this->translator ? $this->translator->trans($texte, $parametres) : strtr($texte, array_map('strval', $parametres));
    }

    /** Marque le début d'une suppression (avant le lancement de repo-manager.sh) */
    public function markRunning(string $system, string $logFile): void
    {
        if (!is_dir($this->dir)) {
            @mkdir($this->dir, 0775, true);
        }
        @unlink($this->dir . '/remove-dist-' . $system . '.done');
        @file_put_contents($this->dir . '/remove-dist-' . $system . '.running', time() . "\n" . $logFile . "\n");
    }
}
