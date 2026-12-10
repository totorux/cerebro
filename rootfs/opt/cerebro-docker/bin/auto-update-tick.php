<?php
/**
 * Lancé chaque minute par cron (root) : démarre les scripts auto-update dont le jour et l'heure correspondent
 * (planification de la page des systèmes, sinon celle du .env). Les scripts tournent l'un après l'autre
 * (verrou commun : ils partagent /tmp/list.mail) ; sortie dans public/debs/log/cron_auto_update.log.
 *
 *   auto-update-tick.php            lancement normal (cron)
 *   auto-update-tick.php --list     affiche la planification
 *   auto-update-tick.php --run X.sh lance un script tout de suite (même verrou, même journal)
 *
 * EN: run every minute by cron (root): starts the auto-update scripts whose day and time match (systems page
 *     schedule, otherwise the .env one). Scripts run one after the other (shared lock: they share /tmp/list.mail).
 */

$app = getenv('CEREBRO_APP_DIR') ?: '/var/www/cerebro';
require $app . '/vendor/autoload.php';

use App\Service\AutoUpdatePlanning;

// Fuseau du .env (TZ) : cron ne transmet pas l'environnement du conteneur / .env time zone: cron does not pass the environment
$tz = getenv('TZ') ?: '';
$envFile = getenv('CEREBRO_ENV_FILE') ?: '/etc/cerebro/cerebro.env';
if ($tz === '' && is_readable($envFile) && preg_match("/^export TZ='?([A-Za-z0-9_\\/+-]+)'?$/m", (string) file_get_contents($envFile), $m)) {
    $tz = $m[1];
}
if ($tz === '' && is_readable('/etc/timezone')) {
    $tz = trim((string) file_get_contents('/etc/timezone'));
}
@date_default_timezone_set($tz !== '' ? $tz : 'Europe/Paris');

$debs = $app . '/public/debs';
$planning = new AutoUpdatePlanning($debs, getenv('CEREBRO_ENV_FILE') ?: '/etc/cerebro/cerebro.env');
$log = $debs . '/log/cron_auto_update.log';
@mkdir(dirname($log), 0755, true);

// Début (verrou obtenu), fin et code de retour de chaque exécution, affichés sur la page des systèmes
// EN: start (lock obtained), end and exit code of each run, shown on the systems page
$executions = $planning->fichierExecutions();

$lancer = function (array $s) use ($log, $executions): void {
    $nom = $s['nom'];
    $script = 'debut=$(date +%s); echo "D|' . $nom . '|$debut" >> ' . escapeshellarg($executions) . ';'
        . ' echo "=== $(date "+%F %T") === ' . $nom . ' (' . ($s['source'] === 'image' ? 'image' : 'téléversé') . ')";'
        . ' /bin/bash ' . escapeshellarg($s['chemin']) . '; code=$?; fin=$(date +%s);'
        . ' echo "F|' . $nom . '|$fin|$code" >> ' . escapeshellarg($executions) . ';'
        . ' echo "=== $(date "+%F %T") === fin ' . $nom . ' : code $code, $(( (fin - debut) / 60 )) min";'
        // 400 dernières lignes gardées / last 400 lines kept
        . ' if [ "$(wc -l < ' . escapeshellarg($executions) . ')" -gt 500 ]; then tail -n 400 ' . escapeshellarg($executions)
        . ' > ' . escapeshellarg($executions . '.tmp') . ' && mv -f ' . escapeshellarg($executions . '.tmp') . ' ' . escapeshellarg($executions) . '; fi';
    // Verrou commun (attente jusqu'à 12 h) : un script à la fois / Shared lock (waits up to 12 h): one script at a time
    $cmd = sprintf(
        'nohup flock -w 43200 /run/cerebro-auto-update.lock bash -c %s >> %s 2>&1 < /dev/null &',
        escapeshellarg($script),
        escapeshellarg($log)
    );
    exec($cmd);
};

$args = array_slice($argv, 1);
if (($args[0] ?? '') === '--list') {
    foreach ($planning->scripts() as $s) {
        printf("%-28s %-22s %-16s %s %s\n", $s['nom'], $s['dist'] ?? '?', $s['source'],
            $s['actif'] ? AutoUpdatePlanning::libelleJour((string) $s['jour']) . ' ' . $s['heure'] : 'non planifié', '(' . $s['planif'] . ')');
    }
    exit(0);
}
if (($args[0] ?? '') === '--run') {
    foreach ($planning->scripts() as $s) {
        if ($s['nom'] === ($args[1] ?? '')) {
            $lancer($s);
            echo "started: {$s['nom']} ({$s['chemin']}), output in $log\n";
            exit(0);
        }
    }
    fwrite(STDERR, "unknown script: " . ($args[1] ?? '') . "\n");
    exit(1);
}

foreach ($planning->aLancer(new DateTimeImmutable('now')) as $s) {
    $lancer($s);
}
