<?php

namespace App\Service;

/**
 * Scripts auto-update des distributions : ceux de l'image (public/debs/auto-update-*.sh, recopiés à chaque démarrage)
 * et ceux téléversés depuis la page des systèmes (public/debs/auto-update.d/, conservés : ils remplacent la version
 * de l'image du même nom), avec la planification de chacun (jour et heure) dans auto-update.d/planning.json.
 *
 * Sans planification enregistrée, un script garde celle du .env (AUTO_UPDATE_SCRIPT, AUTO_UPDATE_DAY, AUTO_UPDATE_TIME).
 * Le lancement est fait chaque minute par /opt/cerebro-docker/bin/auto-update-tick.php (cron root) : une modification
 * de la planification s'applique sans redémarrer le conteneur.
 *
 * Classe sans dépendance Symfony : elle est aussi utilisée par le script cron.
 *
 * EN: auto-update scripts of the distributions: image ones (public/debs, copied on each start) and the ones uploaded
 *     from the systems page (public/debs/auto-update.d/, kept: they replace the image version of the same name), with
 *     the schedule (day and time) of each in auto-update.d/planning.json. Without a saved schedule, a script keeps the
 *     .env one. Started every minute by auto-update-tick.php (root cron): changes apply without restarting the container.
 */
class AutoUpdatePlanning
{
    public const MOTIF_NOM = '/^[A-Za-z0-9][A-Za-z0-9._-]{0,80}\.sh$/';
    public const TAILLE_MAX = 2 * 1024 * 1024;

    private const JOURS = [
        'lundi' => 1, 'lun' => 1, 'monday' => 1, 'mon' => 1,
        'mardi' => 2, 'mar' => 2, 'tuesday' => 2, 'tue' => 2,
        'mercredi' => 3, 'mer' => 3, 'wednesday' => 3, 'wed' => 3,
        'jeudi' => 4, 'jeu' => 4, 'thursday' => 4, 'thu' => 4,
        'vendredi' => 5, 'ven' => 5, 'friday' => 5, 'fri' => 5,
        'samedi' => 6, 'sam' => 6, 'saturday' => 6, 'sat' => 6,
        'dimanche' => 0, 'dim' => 0, 'sunday' => 0, 'sun' => 0,
    ];

    private string $debs;
    private string $dossier;

    public function __construct(string $debsDir, private readonly string $envFile = '/etc/cerebro/cerebro.env')
    {
        $this->debs = rtrim($debsDir, '/');
        $this->dossier = $this->debs . '/auto-update.d';
    }

    public function dossier(): string
    {
        return $this->dossier;
    }

    // ------------------------------------------------------------------ jours et heures / days and times

    /**
     * Jour(s) au format cron (0-7, liste, plage, *) ou noms français / anglais ; null si invalide.
     * EN: day(s) in cron format or French / English names; null when invalid.
     */
    public static function normaliserJour(string $jour): ?string
    {
        $j = strtolower(preg_replace('/\s+/', '', $jour));
        $j = preg_replace_callback('/[a-zéû]+/u', fn ($m) => (string) (self::JOURS[$m[0]] ?? $m[0]), $j);

        return preg_match('/^(\*|[0-7](-[0-7])?(,[0-7](-[0-7])?)*)$/', $j) ? $j : null;
    }

    /** HH:MM (« 9h10 » accepté) ; null si invalide / HH:MM; null when invalid */
    public static function normaliserHeure(string $heure): ?string
    {
        $h = str_replace(['h', 'H'], ':', preg_replace('/\s+/', '', $heure));
        if (!preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', $h, $m)) {
            return null;
        }

        return sprintf('%02d:%02d', (int) $m[1], (int) $m[2]);
    }

    /** Le jour de la semaine $dow (0 = dimanche) correspond-il à la spécification ? */
    public static function jourCorrespond(string $spec, int $dow): bool
    {
        if ($spec === '*') {
            return true;
        }
        foreach (explode(',', $spec) as $part) {
            [$a, $b] = array_pad(explode('-', $part), 2, null);
            $a = (int) $a % 7;
            $b = $b === null ? $a : (int) $b;
            // 7 = dimanche ; une plage « 5-7 » couvre vendredi, samedi, dimanche
            if ($b === 7 && $dow === 0) {
                return true;
            }
            if ($dow >= $a && $dow <= ($b === 7 ? 6 : $b)) {
                return true;
            }
        }

        return false;
    }

    public static function libelleJour(string $spec): string
    {
        $noms = [0 => 'dimanche', 1 => 'lundi', 2 => 'mardi', 3 => 'mercredi', 4 => 'jeudi', 5 => 'vendredi', 6 => 'samedi', 7 => 'dimanche'];
        if ($spec === '*') {
            return 'tous les jours';
        }

        return preg_replace_callback('/\d/', fn ($m) => $noms[(int) $m[0]], str_replace(['-', ','], [' à ', ', '], $spec));
    }

    // ------------------------------------------------------------------ liste / list

    /**
     * Tous les scripts : nom, distribution visée, source, chemin exécuté, planification.
     *
     * @return list<array{nom: string, dist: ?string, source: string, chemin: string, image: bool, pousse: ?array, jour: ?string, heure: ?string, actif: bool, planif: string}>
     */
    public function scripts(): array
    {
        $planning = $this->planning();
        $env = $this->env();
        $envScripts = preg_split('/[\s,]+/', trim((string) ($env['AUTO_UPDATE_SCRIPT'] ?? '')), -1, PREG_SPLIT_NO_EMPTY);
        $envJour = self::normaliserJour((string) ($env['AUTO_UPDATE_DAY'] ?? '4')) ?? '4';
        $envHeure = self::normaliserHeure((string) ($env['AUTO_UPDATE_TIME'] ?? '')) ?? null;

        $noms = [];
        foreach (glob($this->debs . '/auto-update-*.sh') ?: [] as $f) {
            $noms[basename($f)] = true;
        }
        foreach (glob($this->dossier . '/*.sh') ?: [] as $f) {
            $noms[basename($f)] = true;
        }
        foreach (array_keys($planning['scripts'] ?? []) as $n) {
            $noms[$n] = true;
        }
        ksort($noms);
        $executions = $this->dernieresExecutions();

        $liste = [];
        foreach (array_keys($noms) as $nom) {
            $pousseFichier = $this->dossier . '/' . $nom;
            $imageFichier = $this->debs . '/' . $nom;
            $chemin = is_file($pousseFichier) ? $pousseFichier : (is_file($imageFichier) ? $imageFichier : null);
            if ($chemin === null) {
                continue;
            }
            $p = $planning['scripts'][$nom] ?? null;
            if ($p !== null) {
                $jour = $p['jour'] ?? null;
                $heure = $p['heure'] ?? null;
                $actif = (bool) ($p['actif'] ?? false);
                $planif = 'page';
            } elseif (in_array($nom, $envScripts, true)) {
                $jour = $envJour;
                $heure = $envHeure;
                $actif = $heure !== null;
                $planif = $heure !== null ? 'env' : 'env-hasard';
            } else {
                $jour = null;
                $heure = null;
                $actif = false;
                $planif = 'aucune';
            }
            $liste[] = [
                'nom' => $nom,
                // Script téléversé : distribution de la page où il a été déposé / uploaded: distribution of the page used
                'dist' => (is_file($pousseFichier) ? ($p['pousse']['dist'] ?? null) : null) ?? self::distributionDe($chemin),
                'source' => is_file($pousseFichier) ? (is_file($imageFichier) ? 'pousse-remplace' : 'pousse') : 'image',
                'chemin' => $chemin,
                'image' => is_file($imageFichier),
                'pousse' => is_file($pousseFichier) ? ($p['pousse'] ?? ['date' => filemtime($pousseFichier)]) : null,
                'jour' => $jour,
                'heure' => $heure,
                'actif' => $actif,
                'planif' => $planif,
                'remplace' => [],
                'execution' => $executions[$nom] ?? null,
            ];
        }

        return self::unParDistribution($liste);
    }

    /** Journal des exécutions écrit par auto-update-tick.php / Run log written by auto-update-tick.php */
    public function fichierExecutions(): string
    {
        return $this->debs . '/log/auto-update-executions.log';
    }

    /**
     * Dernière exécution de chaque script : lignes « D|nom|début » (verrou obtenu, script lancé) et
     * « F|nom|fin|code de retour », en secondes epoch. Fin absente ou plus ancienne que le début : en cours.
     * EN: last run of each script: "D|name|start" and "F|name|end|exit code" lines; no end yet: running.
     *
     * @return array<string, array{debut: \DateTimeImmutable, fin: ?\DateTimeImmutable, code: ?int, duree: ?int, etat: string}>
     */
    public function dernieresExecutions(): array
    {
        $fichier = $this->fichierExecutions();
        if (!is_file($fichier) || !is_readable($fichier)) {
            return [];
        }
        $debuts = $fins = [];
        foreach (file($fichier, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $ligne) {
            $c = explode('|', $ligne);
            if ($c[0] === 'D' && count($c) >= 3 && ctype_digit($c[2])) {
                $debuts[$c[1]] = (int) $c[2];
            } elseif ($c[0] === 'F' && count($c) >= 4 && ctype_digit($c[2])) {
                $fins[$c[1]] = [(int) $c[2], (int) $c[3]];
            }
        }
        $tz = new \DateTimeZone(date_default_timezone_get());
        $resultat = [];
        foreach ($debuts as $nom => $debut) {
            $fin = $fins[$nom] ?? null;
            $terminee = $fin !== null && $fin[0] >= $debut;
            $resultat[$nom] = [
                'debut' => (new \DateTimeImmutable('@' . $debut))->setTimezone($tz),
                'fin' => $terminee ? (new \DateTimeImmutable('@' . $fin[0]))->setTimezone($tz) : null,
                'code' => $terminee ? $fin[1] : null,
                'duree' => $terminee ? $fin[0] - $debut : null,
                // Sans fin après 12 h (redémarrage du conteneur pendant l'exécution) : interrompue
                // EN: no end after 12 h (container restarted during the run): interrupted
                'etat' => $terminee ? ($fin[1] === 0 ? 'ok' : 'erreur') : (time() - $debut > 43200 ? 'interrompue' : 'en-cours'),
            ];
        }

        return $resultat;
    }

    /**
     * Un seul script par distribution : le téléversé (le plus récent) l'emporte sur celui de l'image ; les autres ne
     * sont ni affichés ni lancés, et réapparaissent si le script retenu est retiré.
     * EN: one script per distribution: the (newest) uploaded one wins over the image one; the others are neither shown
     *     nor started, and come back when the chosen script is removed.
     */
    private static function unParDistribution(array $liste): array
    {
        $rang = fn (array $s) => [$s['pousse'] !== null ? 1 : 0, (int) ($s['pousse']['date'] ?? 0)];
        $retenu = [];
        foreach ($liste as $i => $s) {
            if ($s['dist'] === null) {
                continue;
            }
            $j = $retenu[$s['dist']] ?? null;
            if ($j === null || $rang($s) > $rang($liste[$j])) {
                $retenu[$s['dist']] = $i;
            }
        }
        $sortie = [];
        foreach ($liste as $i => $s) {
            if ($s['dist'] !== null && $retenu[$s['dist']] !== $i) {
                $liste[$retenu[$s['dist']]]['remplace'][] = $s['nom'];
            }
        }
        foreach ($liste as $i => $s) {
            if ($s['dist'] === null || $retenu[$s['dist']] === $i) {
                $sortie[] = $s;
            }
        }

        return $sortie;
    }

    /** Distribution écrite dans le script (dists="Ubuntu_Noble_24.04") / Distribution written in the script */
    public static function distributionDe(string $fichier): ?string
    {
        $debut = (string) @file_get_contents($fichier, false, null, 0, 65536);

        return preg_match('/^\s*dists=["\']?([A-Za-z]+_[A-Za-z]+_[0-9.]+)["\']?\s*$/m', $debut, $m) ? $m[1] : null;
    }

    // ------------------------------------------------------------------ modifications / changes

    /**
     * Enregistre un script téléversé (déjà contrôlé par controler()).
     * EN: saves an uploaded script (already checked by controler()).
     */
    /**
     * Le script devient le seul de la distribution : les autres scripts téléversés pour elle sont supprimés, celui de
     * l'image n'est plus lancé. Renvoie les noms des scripts remplacés.
     * EN: the script becomes the only one of the distribution: other uploaded ones are deleted, the image one is no
     *     longer started. Returns the names of the replaced scripts.
     *
     * @return list<string>
     */
    public function enregistrer(string $nom, string $contenu, string $jour, string $heure, bool $actif, string $par, ?string $dist = null): array
    {
        $remplaces = [];
        if ($dist !== null) {
            foreach ($this->scripts() as $s) {
                if ($s['dist'] === $dist && $s['nom'] !== $nom) {
                    $remplaces[] = $s['nom'];
                }
                if ($s['dist'] === $dist) {
                    array_push($remplaces, ...array_diff($s['remplace'], [$nom]));
                }
            }
            $remplaces = array_values(array_unique($remplaces));
        }
        $this->preparerDossier();
        $planning = $this->planning();
        foreach ($remplaces as $r) {
            if (is_file($this->dossier . '/' . $r)) {
                @unlink($this->dossier . '/' . $r);
                unset($planning['scripts'][$r]);
            }
        }
        $this->sauver($planning);
        $tmp = $this->dossier . '/.' . $nom . '.tmp';
        file_put_contents($tmp, $contenu);
        chmod($tmp, 0755);
        rename($tmp, $this->dossier . '/' . $nom);
        $planning = $this->planning();
        $planning['scripts'][$nom] = [
            'jour' => $jour, 'heure' => $heure, 'actif' => $actif,
            'pousse' => ['date' => time(), 'par' => $par, 'sha256' => hash('sha256', $contenu), 'taille' => strlen($contenu), 'dist' => $dist],
        ];
        $this->sauver($planning);

        return $remplaces;
    }

    public function planifier(string $nom, string $jour, string $heure, bool $actif): void
    {
        $planning = $this->planning();
        $planning['scripts'][$nom] = array_merge($planning['scripts'][$nom] ?? [], ['jour' => $jour, 'heure' => $heure, 'actif' => $actif]);
        $this->sauver($planning);
    }

    /** Supprime la version téléversée : la version de l'image (si elle existe) reprend / Removes the uploaded version */
    public function revenirImage(string $nom): void
    {
        @unlink($this->dossier . '/' . $nom);
        $planning = $this->planning();
        unset($planning['scripts'][$nom]['pousse']);
        if (!is_file($this->debs . '/' . $nom)) {
            unset($planning['scripts'][$nom]);
        }
        $this->sauver($planning);
    }

    /** Distribution supprimée : ses scripts téléversés et leur planification disparaissent / Distribution removed */
    public function oublierDistribution(string $dist): array
    {
        $retires = [];
        foreach ($this->scripts() as $s) {
            if ($s['dist'] === $dist && $s['pousse'] !== null) {
                @unlink($this->dossier . '/' . $s['nom']);
                $retires[] = $s['nom'];
            }
        }
        if ($retires) {
            $planning = $this->planning();
            foreach ($retires as $n) {
                unset($planning['scripts'][$n]);
            }
            $this->sauver($planning);
        }

        return $retires;
    }

    /**
     * Contrôle d'un fichier téléversé : liste d'erreurs (vide = accepté) et avertissements.
     * EN: checks an uploaded file: list of errors (empty = accepted) and warnings.
     *
     * @return array{erreurs: list<string>, avertissements: list<string>}
     */
    public function controler(string $nom, string $contenu, ?string $dist): array
    {
        $erreurs = [];
        $avert = [];
        if (!preg_match(self::MOTIF_NOM, $nom)) {
            $erreurs[] = 'Nom de fichier refusé : lettres, chiffres, point, tiret et souligné, terminé par .sh (ex. auto-update-26.04.sh).';
        }
        if (strlen($contenu) === 0 || strlen($contenu) > self::TAILLE_MAX) {
            $erreurs[] = 'Fichier vide ou trop gros (2 Mo au plus).';
        }
        if (!str_starts_with($contenu, '#!')) {
            $erreurs[] = 'Ce n\'est pas un script : la première ligne doit commencer par #! (ex. #!/bin/bash).';
        }
        if (str_contains($contenu, "\r\n")) {
            $erreurs[] = 'Fins de ligne Windows (CRLF) : enregistrez le fichier au format Unix (LF).';
        }
        if (!$erreurs) {
            $tmp = tempnam(sys_get_temp_dir(), 'au');
            file_put_contents($tmp, $contenu);
            exec('bash -n ' . escapeshellarg($tmp) . ' 2>&1', $sortie, $code);
            @unlink($tmp);
            if ($code !== 0) {
                $erreurs[] = 'Erreur de syntaxe bash : ' . implode(' ', array_slice(array_map(fn ($l) => preg_replace('#^\S+: #', '', $l), $sortie), 0, 3));
            }
        }
        if (!$erreurs && $dist !== null) {
            $tmp = tempnam(sys_get_temp_dir(), 'au');
            file_put_contents($tmp, $contenu);
            $ecrite = self::distributionDe($tmp);
            @unlink($tmp);
            if ($ecrite === null) {
                $avert[] = 'Le script ne contient pas de ligne dists="…" : impossible de vérifier qu\'il vise bien ' . $dist . '.';
            } elseif ($ecrite !== $dist) {
                $erreurs[] = 'Le script vise ' . $ecrite . ' (ligne dists="…") et non ' . $dist . '.';
            }
        }

        return ['erreurs' => $erreurs, 'avertissements' => $avert];
    }

    // ------------------------------------------------------------------ exécution (cron) / execution

    /**
     * Scripts à lancer à l'instant donné (actifs, jour et heure correspondants).
     * EN: scripts to start at the given time (active, matching day and time).
     *
     * @return list<array> scripts (voir scripts())
     */
    public function aLancer(\DateTimeInterface $quand): array
    {
        $dow = (int) $quand->format('w');
        $hm = $quand->format('H:i');

        return array_values(array_filter($this->scripts(), fn ($s) => $s['actif'] && $s['heure'] === $hm
            && $s['jour'] !== null && self::jourCorrespond($s['jour'], $dow)));
    }

    // ------------------------------------------------------------------ interne / internal

    public function planning(): array
    {
        $f = $this->dossier . '/planning.json';
        $p = is_readable($f) ? json_decode((string) file_get_contents($f), true) : null;

        return is_array($p) ? $p + ['scripts' => []] : ['scripts' => []];
    }

    private function sauver(array $planning): void
    {
        $this->preparerDossier();
        $tmp = $this->dossier . '/.planning.json.tmp';
        file_put_contents($tmp, json_encode($planning, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        rename($tmp, $this->dossier . '/planning.json');
    }

    private function preparerDossier(): void
    {
        if (!is_dir($this->dossier)) {
            mkdir($this->dossier, 0755, true);
        }
        // Scripts et planification non téléchargeables par le web / Scripts and schedule not downloadable from the web
        if (!is_file($this->dossier . '/.htaccess')) {
            file_put_contents($this->dossier . '/.htaccess', "Require all denied\n");
        }
    }

    /** Variables AUTO_UPDATE_* de /etc/cerebro/cerebro.env (ou de l'environnement) */
    public function env(): array
    {
        $env = [];
        foreach (['AUTO_UPDATE_SCRIPT', 'AUTO_UPDATE_DAY', 'AUTO_UPDATE_TIME'] as $v) {
            $val = getenv($v);
            if ($val !== false) {
                $env[$v] = $val;
            }
        }
        if (is_readable($this->envFile)) {
            foreach (file($this->envFile, FILE_IGNORE_NEW_LINES) ?: [] as $l) {
                if (preg_match('/^export (AUTO_UPDATE_[A-Z_]+)=(.*)$/', $l, $m)) {
                    $env[$m[1]] = self::deQuote($m[2]);
                }
            }
        }

        return $env;
    }

    /** Décodage simple du format printf %q de bash / Simple decoding of bash printf %q */
    private static function deQuote(string $v): string
    {
        if (preg_match("/^\\$'(.*)'$/s", $v, $m)) {
            return stripcslashes($m[1]);
        }
        if (preg_match("/^'(.*)'$/s", $v, $m)) {
            return $m[1];
        }

        return preg_replace('/\\\\(.)/', '$1', $v);
    }
}
