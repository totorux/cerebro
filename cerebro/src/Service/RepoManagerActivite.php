<?php

namespace App\Service;

/**
 * Action de repo-manager.sh en cours sur les dépôts (« -c --cerebro_action … »), d'après les processus réels
 * (lecture de /proc) : un dépôt resté « en construction » en base après un arrêt brutal ne bloque donc pas tout.
 * Sert à verrouiller les boutons de la page des dépôts tant qu'une action tourne.
 *
 * EN: repo-manager.sh action currently running on the repositories, from the real processes (/proc):
 *     a repository left "being built" in the database after a crash does not block everything.
 */
class RepoManagerActivite
{
    private string $proc;

    public function __construct()
    {
        $this->proc = $_SERVER['CEREBRO_PROC_DIR'] ?? $_ENV['CEREBRO_PROC_DIR'] ?? '/proc';
    }

    /**
     * Action en cours, ou null.
     *
     * « debut » : heure de démarrage du processus (null si illisible).
     * EN: "debut": process start time (null when unreadable).
     *
     * @return array{action: string, system: string, debut: ?\DateTimeImmutable}|null
     */
    public function actionEnCours(): ?array
    {
        foreach (glob($this->proc . '/[0-9]*/cmdline') ?: [] as $fichier) {
            $cmd = @file_get_contents($fichier);
            if ($cmd === false || $cmd === '') {
                continue;
            }
            $cmd = str_replace("\0", ' ', $cmd);
            if (str_contains($cmd, 'repo-manager.sh') && preg_match('/--cerebro_action\s+\'?([A-Za-z_]+)/', $cmd, $a)) {
                preg_match('/--distname\s+\'?([A-Za-z0-9._-]+)/', $cmd, $d);

                return ['action' => $a[1], 'system' => $d[1] ?? '-', 'debut' => $this->debutProcessus(dirname($fichier))];
            }
        }

        return null;
    }

    /**
     * Démarrage d'un processus : champ 22 de /proc/<pid>/stat (tops d'horloge depuis le démarrage du système)
     * + « btime » de /proc/stat. Lisible par www-data pour un processus root.
     * EN: process start: field 22 of /proc/<pid>/stat (clock ticks since boot) + "btime" of /proc/stat.
     */
    private function debutProcessus(string $dossier): ?\DateTimeImmutable
    {
        $stat = @file_get_contents($dossier . '/stat');
        $systeme = @file_get_contents($this->proc . '/stat');
        if ($stat === false || $systeme === false || !preg_match('/^btime\s+(\d+)/m', $systeme, $b)) {
            return null;
        }
        // Le nom du programme (2e champ, entre parenthèses) peut contenir des espaces / The command name may contain spaces
        $champs = preg_split('/\s+/', trim(substr($stat, (int) strrpos($stat, ')') + 1)));
        $tops = $champs[19] ?? null; // champ 22 = 20e après « pid (comm) » / field 22 = 20th after "pid (comm)"
        if ($tops === null || !ctype_digit($tops)) {
            return null;
        }
        $hz = (int) ($_SERVER['CEREBRO_CLK_TCK'] ?? 100);

        return (new \DateTimeImmutable('@' . ((int) $b[1] + intdiv((int) $tops, max(1, $hz)))))
            ->setTimezone(new \DateTimeZone(date_default_timezone_get()));
    }
}
