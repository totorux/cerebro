<?php

namespace App\Service;

use App\Entity\Debs;
use App\Entity\GestionsRep;
use App\Entity\KeyringRapport;
use App\Entity\Log;
use App\Entity\OS;
use App\Entity\Ordinateur;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Clés et certificats du serveur, paquet cerebro-keyring des postes.
 *
 * Tout ce qui touche aux clés privées est fait par l'outil root /var/repo/cerebro-keys (sudo, opérations
 * détachées). Ce service ne lit que ce que l'outil publie sans secret : status.json (état), job.json et
 * job.log (dernière opération), dans var/cerebro-keys/. Il tient aussi les signalements des postes
 * (KeyringRapport) pour le taux d'adoption, et inscrit le paquet dans la gestion des debs.
 *
 * EN: server keys and certificates, cerebro-keyring package. Private keys are only handled by the root tool;
 *     this service reads its secret-free state, keeps the computers' reports and registers the package.
 */
class CerebroKeys
{
    public const PAQUET = 'cerebro-keyring';

    /** Commandes de l'outil lançables depuis Cerebro / Tool commands that Cerebro may start */
    public const COMMANDES = [
        'init', 'keyring-build', 'gpg-prepare', 'gpg-diffuse', 'gpg-switch', 'gpg-cleanup', 'gpg-abort', 'gpg-emergency',
        'https-prepare', 'https-diffuse', 'https-switch', 'https-cleanup', 'https-abort', 'https-emergency', 'https-renew',
        'trust-add', 'trust-remove', 'ssh-test', 'ssh-rotate',
    ];

    private string $dossier;
    private string $outil;
    private string $sudo;

    public function __construct(
        private readonly ManagerRegistry $doctrine,
        private readonly DistributionRemovalStatus $suppressions,
        private readonly RepoManagerActivite $activite,
        string $kernelProjectDir,
    ) {
        $this->dossier = self::env('CEREBRO_KEYS_VAR', $kernelProjectDir . '/var/cerebro-keys');
        $this->outil = self::env('CEREBRO_KEYS_TOOL', '/var/repo/cerebro-keys');
        $this->sudo = self::env('CEREBRO_KEYS_SUDO', 'sudo', true);
    }

    private static function env(string $nom, string $defaut, bool $videAutorise = false): string
    {
        $v = $_SERVER[$nom] ?? $_ENV[$nom] ?? getenv($nom);
        if ($v === false || $v === null || (!$videAutorise && $v === '')) {
            return $defaut;
        }

        return (string) $v;
    }

    public function seuil(): int
    {
        return max(0, min(100, (int) self::env('CEREBRO_KEYS_ADOPTION', '100')));
    }

    public function joursActivite(): int
    {
        return max(1, (int) self::env('CEREBRO_KEYS_ADOPTION_DAYS', '60'));
    }

    // ------------------------------------------------------------------ journal global / global log

    /** Libellés des événements de l'historique de l'outil / Labels of the tool history events */
    public const EVENEMENTS = [
        'preparation' => 'Préparation', 'diffusion' => 'Diffusion', 'bascule' => 'Bascule faite', 'termine' => 'Terminée',
        'annule' => 'Annulée', 'urgence' => 'Urgence', 'built' => 'Paquet construit', 'init' => 'Création du paquet',
        'ca-created' => 'AC interne créée', 'renouvellement' => 'Renouvellement', 'renouvellement-auto' => 'Renouvellement automatique',
        'ancre-ajoutee' => 'Autorité ajoutée', 'ancre-retiree' => 'Autorité retirée', 'rotation' => 'Changement de clé',
    ];

    /**
     * Recopie dans le journal global (Journal d'utilisation) les événements de l'historique de l'outil pas encore recopiés :
     * construction de cerebro-keyring, rotations, renouvellements… y compris ceux lancés par la tâche planifiée.
     * Les événements déjà recopiés sont mémorisés dans var/cerebro-keys/journal-sync.json.
     *
     * EN: copies into the global log the tool history events not copied yet (cerebro-keyring builds, rotations,
     *     renewals… including those started by the scheduled task). Copied events are remembered in journal-sync.json.
     *
     * @return int nombre d'événements ajoutés / number of events added
     */
    public function synchroniserJournal(?array $etat = null): int
    {
        $etat ??= $this->etat();
        $historique = $etat['history'] ?? [];
        if (!$historique) {
            return 0;
        }
        $fichier = $this->dossier . '/journal-sync.json';
        $vus = is_readable($fichier) ? (json_decode((string) file_get_contents($fichier), true) ?: []) : [];
        $em = $this->doctrine->getManager();
        $ajouts = 0;
        $nouveaux = false;
        // Du plus ancien au plus récent / From the oldest to the newest
        foreach (array_reverse($historique) as $e) {
            $cle = md5(($e['date'] ?? '') . '|' . ($e['type'] ?? '') . '|' . ($e['event'] ?? '') . '|' . ($e['detail'] ?? ''));
            if (in_array($cle, $vus, true)) {
                continue;
            }
            $evenement = self::EVENEMENTS[$e['event'] ?? ''] ?? ($e['event'] ?? '');
            $detail = '[' . strtoupper((string) ($e['type'] ?? '')) . '] ' . $evenement . (($e['detail'] ?? '') !== '' ? ' : ' . $e['detail'] : '');
            $log = new Log(
                mb_substr((string) (($e['by'] ?? '') !== '' ? $e['by'] : 'cerebro-keys'), 0, 255),
                in_array($e['event'] ?? '', ['built', 'init', 'ca-created'], true) ? 'Création' : 'Modification',
                'Clés et certificats',
                mb_strlen($detail) > 255 ? mb_substr($detail, 0, 254) . '…' : $detail,
            );
            try {
                $log->setDate((new \DateTimeImmutable((string) ($e['date'] ?? 'now')))->setTimezone(new \DateTimeZone(date_default_timezone_get())));
            } catch (\Exception) {
            }
            $vus[] = $cle;
            // Déjà dans le journal (registre perdu, ex. conteneur recréé) : pas de doublon
            // EN: already in the log (registry lost, e.g. container recreated): no duplicate
            if ($em->getRepository(Log::class)->findOneBy(['Module' => 'Clés et certificats', 'Date' => $log->getDate(), 'Details' => $log->getDetails()])) {
                $nouveaux = true;
                continue;
            }
            $em->persist($log);
            $ajouts++;
        }
        if ($ajouts || $nouveaux) {
            $em->flush();
            @file_put_contents($fichier, json_encode(array_slice($vus, -300)));
        }

        return $ajouts;
    }

    // ------------------------------------------------------------------ état / state

    /** État publié par l'outil (null : jamais calculé) / State published by the tool */
    public function etat(): ?array
    {
        $f = $this->dossier . '/status.json';
        if (!is_readable($f)) {
            return null;
        }
        $d = json_decode((string) file_get_contents($f), true);

        return is_array($d) ? $d : null;
    }

    /** Dernière opération : action, state (starting, running, ok, error, interrompu), message */
    public function operation(): ?array
    {
        $f = $this->dossier . '/job.json';
        if (!is_readable($f)) {
            return null;
        }
        $j = json_decode((string) file_get_contents($f), true);
        if (!is_array($j)) {
            return null;
        }
        if (($j['state'] ?? '') === 'running' && !empty($j['pid']) && !$this->processusVivant((int) $j['pid'])) {
            $j['state'] = 'interrompu';
        }
        // Lancée mais jamais démarrée (sudo refusé, outil absent) / Started but never began
        if (($j['state'] ?? '') === 'starting' && time() - (int) ($j['started'] ?? 0) > 60) {
            $j['state'] = 'interrompu';
        }

        return $j;
    }

    public function enCours(): bool
    {
        return in_array($this->operation()['state'] ?? '', ['starting', 'running'], true);
    }

    /** Journal de la dernière opération (fin) / Last operation log (tail) */
    public function journal(int $lignes = 80): string
    {
        $f = $this->dossier . '/job.log';
        if (!is_readable($f)) {
            return '';
        }
        $tout = file($f, FILE_IGNORE_NEW_LINES) ?: [];

        return implode("\n", array_slice($tout, -$lignes));
    }

    private function processusVivant(int $pid): bool
    {
        if (!function_exists('posix_kill')) {
            return true;
        }
        // Processus root : EPERM (1) veut dire qu'il existe / Root process: EPERM (1) means it exists
        return posix_kill($pid, 0) || posix_get_last_error() === 1;
    }

    /** Recalcule l'état (rapide, synchrone) / Refreshes the state (quick, synchronous) */
    public function rafraichir(): bool
    {
        if ($this->enCours()) {
            return false;
        }
        $cmd = ($this->sudo !== '' ? $this->sudo . ' ' : '') . escapeshellarg($this->outil) . ' status > /dev/null 2>&1';
        exec($cmd, $sortie, $code);

        return $code === 0;
    }

    /**
     * Lance une opération détachée de l'outil root.
     * EN: starts a detached operation of the root tool.
     *
     * @param array<string, string> $options --nom=valeur
     */
    public function lancer(string $commande, array $options, string $par): void
    {
        if (!in_array($commande, self::COMMANDES, true)) {
            throw new \InvalidArgumentException('Commande inconnue : ' . $commande);
        }
        if ($this->enCours()) {
            throw new \RuntimeException('Une opération sur les clés est déjà en cours.');
        }
        $this->preparerDossier();
        $options['by'] = $par;
        $args = '';
        foreach ($options as $nom => $valeur) {
            if (!preg_match('/^[a-z-]+$/', $nom)) {
                continue;
            }
            $args .= ' ' . escapeshellarg('--' . $nom . '=' . str_replace(["\n", "\r"], ' ', (string) $valeur));
        }
        @unlink($this->dossier . '/job.json');
        file_put_contents($this->dossier . '/job.json', json_encode(['action' => $commande, 'state' => 'starting', 'started' => time(), 'by' => $par]));
        $cmd = 'setsid ' . ($this->sudo !== '' ? $this->sudo . ' ' : '') . escapeshellarg($this->outil) . ' job ' . escapeshellarg($commande) . $args
            . ' > ' . escapeshellarg($this->dossier . '/job.log') . ' 2>&1 < /dev/null &';
        exec($cmd);
    }

    /** Dossier où Cerebro dépose les fichiers téléversés pour l'outil / Upload folder for the tool */
    public function dossierDepot(): string
    {
        $this->preparerDossier();
        $d = $this->dossier . '/upload';
        if (is_dir($d)) {
            foreach (glob($d . '/*') ?: [] as $f) {
                @unlink($f);
            }
        } else {
            mkdir($d, 0770, true);
        }

        return $d;
    }

    private function preparerDossier(): void
    {
        if (!is_dir($this->dossier)) {
            @mkdir($this->dossier, 0770, true);
        }
    }

    // ------------------------------------------------------------------ postes / computers

    /**
     * Taux d'adoption d'une version du paquet sur le parc actif.
     * Parc : ordinateurs ayant contacté Cerebro pendant la période, et postes ayant signalé leur version.
     * Un ordinateur actif sans signalement (cerebro-cli 85 ou moins) compte comme non à jour.
     * EN: adoption rate of a package version over the active computers.
     */
    public function adoption(?int $cible): array
    {
        $depuis = new \DateTime('-' . $this->joursActivite() . ' days');
        $rapports = [];
        foreach ($this->doctrine->getRepository(KeyringRapport::class)->findAll() as $r) {
            $rapports[strtolower($r->getNom())] = $r;
        }
        $parc = [];
        $inactifs = 0;
        foreach ($this->doctrine->getRepository(Ordinateur::class)->findAll() as $o) {
            $nom = strtolower((string) $o->getNom());
            if ($nom === '') {
                continue;
            }
            if ($o->getContactDate() && $o->getContactDate() >= $depuis) {
                $parc[$nom] = (string) $o->getNom();
            } elseif (!isset($rapports[$nom]) || $rapports[$nom]->getDate() < $depuis) {
                $inactifs++;
            }
        }
        foreach ($rapports as $nom => $r) {
            if ($r->getDate() >= $depuis) {
                $parc[$nom] = $r->getNom();
            }
        }
        $aJour = 0;
        $retard = [];
        foreach ($parc as $cle => $nom) {
            $r = $rapports[$cle] ?? null;
            $version = $r?->getVersion();
            $ok = $r !== null && $version !== null && ($cible === null || (ctype_digit($version) && (int) $version >= $cible));
            if ($ok) {
                $aJour++;
            } else {
                $retard[] = [
                    'nom' => $nom, 'version' => $version, 'cli' => $r?->getCliVersion(), 'date' => $r?->getDate(),
                    'raison' => $r === null ? 'sans-signalement' : ($version === null ? 'paquet-absent' : 'ancienne-version'),
                ];
            }
        }
        usort($retard, fn ($a, $b) => strcmp($a['nom'], $b['nom']));
        $total = count($parc);
        $pourcent = $total > 0 ? round($aJour * 100 / $total, 1) : null;

        return [
            'cible' => $cible, 'total' => $total, 'a_jour' => $aJour, 'pourcent' => $pourcent, 'seuil' => $this->seuil(),
            'atteint' => $total === 0 || $pourcent >= $this->seuil(), 'retard' => $retard, 'inactifs' => $inactifs,
            'sans_signalement' => count(array_filter($retard, fn ($r) => $r['raison'] === 'sans-signalement')),
            'jours' => $this->joursActivite(),
        ];
    }

    /** Enregistre le signalement d'un poste / Records a computer report */
    public function enregistrerRapport(string $nom, array $donnees, ?string $ip): void
    {
        $em = $this->doctrine->getManager();
        $r = $this->doctrine->getRepository(KeyringRapport::class)->findOneBy(['nom' => $nom]) ?? new KeyringRapport($nom);
        $court = fn ($v, int $n) => $v === null || $v === '' ? null : mb_substr((string) $v, 0, $n);
        $r->setVersion($court($donnees['version'] ?? null, 32))
            ->setCliVersion($court($donnees['cli'] ?? null, 32))
            ->setGpg($court(preg_replace('/[^0-9A-Fa-f ]/', '', (string) ($donnees['gpg'] ?? '')), 2000))
            ->setHttpsVu($court(strtolower(preg_replace('/[^0-9A-Fa-f]/', '', (string) ($donnees['https'] ?? ''))), 64))
            ->setConfiance($court($donnees['trust'] ?? null, 16))
            ->setSources($court($donnees['sources'] ?? null, 16))
            ->setIp($court($ip, 64))
            ->setDate(new \DateTime());
        $em->persist($r);
        $em->flush();
    }

    /** @return KeyringRapport[] */
    public function rapports(): array
    {
        return $this->doctrine->getRepository(KeyringRapport::class)->findBy([], ['nom' => 'ASC']);
    }

    // ------------------------------------------------------------------ paquet / package

    /**
     * Inscrit la version publiée du paquet dans la gestion des debs de chaque distribution
     * (comme un deb ajouté par /upload/debs) : le dépôt custom testing passe « à mettre à jour ».
     * EN: registers the published package version in the debs management of each distribution.
     *
     * @return string[] distributions mises à jour / updated distributions
     */
    public function inscrirePaquet(?array $etat = null): array
    {
        $etat ??= $this->etat();
        $p = $etat['package'] ?? null;
        if (!$p || empty($p['published'])) {
            return [];
        }
        $em = $this->doctrine->getManager();
        $maj = [];
        foreach ($p['published'] as $dist) {
            $os = $this->doctrine->getRepository(OS::class)->findOneBy(['System' => $dist]);
            if (!$os) {
                continue;
            }
            $lignes = $this->doctrine->getRepository(Debs::class)->findBy(['Name' => self::PAQUET, 'System' => $os]);
            $dejaLa = false;
            foreach ($lignes as $l) {
                if ((string) $l->getVersion() === (string) $p['version'] && $l->getFile() === $p['file']) {
                    $dejaLa = true;
                } else {
                    $em->remove($l);
                }
            }
            if ($dejaLa) {
                $em->flush();
                continue;
            }
            $deb = new Debs();
            $deb->setName(self::PAQUET)->setVersion((string) $p['version'])->setFile($p['file'])->setSystem($os)->setDate(new \DateTime());
            $em->persist($deb);
            $rep = $this->doctrine->getRepository(GestionsRep::class)->findOneBy(['Action' => 'update_testing_custom', 'System' => $os]);
            if ($rep) {
                $rep->setStatus(true)->setMaj(true);
            }
            $em->flush();
            $maj[] = $dist;
        }

        return $maj;
    }

    /**
     * Lance la mise à jour des dépôts custom (testing ou stable) de toutes les distributions, l'une après l'autre
     * (même commande que le bouton « Mettre à jour » de la page des dépôts).
     * EN: starts the update of the custom repositories (testing or stable) of all distributions, one after the other.
     *
     * @return string[] distributions lancées / started distributions
     */
    public function lancerDepotsCustom(string $branche): array
    {
        if (!in_array($branche, ['testing', 'stable'], true)) {
            throw new \InvalidArgumentException($branche);
        }
        if ($en = $this->suppressions->getRunning()) {
            throw new \RuntimeException($this->suppressions->blockedMessage($en));
        }
        if ($this->activite->actionEnCours()) {
            throw new \RuntimeException('Une action est déjà en cours sur les dépôts : attendez la fin.');
        }
        $action = 'update_' . $branche . '_custom';
        $em = $this->doctrine->getManager();
        $cmds = [];
        $lances = [];
        foreach ($this->doctrine->getRepository(GestionsRep::class)->findBy(['Action' => $action]) as $rep) {
            $os = $rep->getSystem();
            if (!$os || !$rep->getStatus()) {
                continue; // sans distribution, ou déjà en cours / no distribution, or already running
            }
            $rep->setStatus(false)->setMaj(false);
            $sys = $os->getSystem();
            $log = '/var/log/repo-manager/' . date('Y-m-d_His') . '_' . $action . '_' . $sys . '.log';
            $cmds[] = 'sudo /var/repo/repo-manager.sh -c --cerebro_action ' . escapeshellarg($action) . ' --distname ' . escapeshellarg($sys)
                . ' > ' . escapeshellarg($log) . ' 2>&1';
            $lances[] = $sys;
        }
        $em->flush();
        if ($cmds) {
            exec('setsid sh -c ' . escapeshellarg(implode('; ', $cmds)) . ' > /dev/null 2>&1 < /dev/null &');
        }

        return $lances;
    }

    // ------------------------------------------------------------------ alertes / alerts

    /**
     * Points d'attention (accueil et page des clés) : expirations proches, incohérences, opération en cours.
     * EN: things to look at: upcoming expiries, inconsistencies, running operation.
     *
     * @return list<array{niveau: string, texte: string, params: array<string, string>}>
     */
    public function alertes(?array $etat = null, bool $avecRotation = true): array
    {
        $etat ??= $this->etat();
        if (!$etat) {
            return [];
        }
        $a = [];
        $exp = function (?array $c, string $quoi) use (&$a) {
            if ($c && $c['days_left'] !== null && $c['days_left'] <= 60) {
                $a[] = ['niveau' => $c['days_left'] <= 15 ? 'danger' : 'warning',
                    'texte' => $c['days_left'] < 0 ? '%quoi% expiré' : '%quoi% : expire dans %jours% jour(s)',
                    'params' => ['%quoi%' => $quoi, '%jours%' => (string) $c['days_left']]];
            }
        };
        $exp($etat['https']['active'] ?? null, 'Certificat HTTPS');
        $exp($etat['https']['ca'] ?? null, 'AC interne de Cerebro');
        foreach ($etat['trust'] ?? [] as $t) {
            $exp($t, 'Autorité de confiance');
        }
        foreach ($etat['gpg']['keys'] ?? [] as $k) {
            if ($k['secret'] && in_array('signe', $k['roles'], true)) {
                $exp($k, 'Clé GPG des dépôts');
            }
        }
        $messages = [
            'served-differs' => ['danger', 'Apache présente un autre certificat que celui du fichier : rechargement d\'Apache nécessaire'],
            'key-mismatch' => ['danger', 'La clé privée ne correspond pas au certificat HTTPS'],
            'active-not-anchored' => ['warning', 'Le certificat HTTPS n\'est validé par aucune autorité du paquet cerebro-keyring'],
            'no-package' => ['info', 'Le paquet cerebro-keyring n\'a pas encore été créé'],
            'repo-signature' => ['warning', 'Un dépôt custom n\'est pas signé par les clés attendues'],
            'pubkey-file-differs' => ['warning', 'Le fichier de clé publique des dépôts ne contient pas toutes les clés du paquet'],
            'no-https-cert' => ['danger', 'Aucun certificat HTTPS'],
        ];
        foreach ($etat['warnings'] ?? [] as $w) {
            if (isset($messages[$w])) {
                $a[] = ['niveau' => $messages[$w][0], 'texte' => $messages[$w][1], 'params' => []];
            }
        }
        if ($avecRotation && !empty($etat['rotation'])) {
            $r = $etat['rotation'];
            $a[] = ['niveau' => !empty($r['emergency']) ? 'danger' : 'info',
                'texte' => !empty($r['emergency']) ? 'Renouvellement d\'urgence en cours (%type%, étape %etape%)' : 'Rotation en cours (%type%, étape %etape%)',
                'params' => ['%type%' => strtoupper($r['type']), '%etape%' => ['preparation' => 'Préparation', 'diffusion' => 'Diffusion', 'bascule' => 'Bascule faite'][$r['phase']] ?? $r['phase']]];
        }

        return $a;
    }

    // ------------------------------------------------------------------ postes : capacités / computers: capabilities

    /** Réponse de /visu/keyring/capabilities (clé=valeur, lisible par bash) / bash-friendly key=value answer */
    public function capacites(): string
    {
        $etat = $this->etat();
        $lignes = [
            'cerebro_keyring=1',
            'report=1',
            'rescue=' . (!empty($etat['package']['published']) ? '1' : '0'),
            'version=' . ($etat['package']['version'] ?? ''),
            'https_sha256=' . ($etat['https']['active']['sha256'] ?? ''),
            'gpg=' . implode(' ', $etat['gpg']['signers'] ?? []),
            'emergency=' . (!empty($etat['rotation']['emergency']) ? '1' : '0'),
        ];

        return implode("\n", $lignes) . "\n";
    }

    /** Fichier du paquet à servir au secours HTTPS / Package file for the HTTPS rescue */
    public function fichierPaquet(string $debsDir, ?string $dist): ?string
    {
        $etat = $this->etat();
        $fichier = $etat['package']['file'] ?? null;
        if (!$fichier || !preg_match('/^cerebro-keyring_\d+_all\.deb$/', $fichier)) {
            return null;
        }
        $dists = $etat['package']['published'] ?? [];
        if ($dist !== null && $dist !== '') {
            // Nom complet (Ubuntu_Noble_24.04) ou nom de code (noble) / Full name or codename
            $dists = array_values(array_filter($dists, fn ($d) => strcasecmp($d, $dist) === 0 || strcasecmp(explode('_', $d)[1] ?? '', $dist) === 0)) ?: $dists;
        }
        foreach ($dists as $d) {
            $f = $debsDir . '/' . $d . '/' . $fichier;
            if (is_file($f)) {
                return $f;
            }
        }

        return null;
    }
}
