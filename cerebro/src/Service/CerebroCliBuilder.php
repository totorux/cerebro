<?php

namespace App\Service;

use App\Entity\Debs;
use App\Entity\GestionsRep;
use App\Entity\OS;
use App\Entity\ServeurStatut;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * Construction du paquet cerebro-cli des postes à partir du modèle livré dans l'image (/opt/cerebro-docker/cerebro-cli),
 * avec les seuls modules correspondant aux menus actifs de Cerebro (page « Statut de Cerebro ») :
 * fichiers des modules, dépendances Debian, script preinst qui désactive sur les postes les modules retirés.
 * Le paquet est déposé dans public/debs/<distribution> et inscrit dans la gestion des debs (custom testing à mettre à jour).
 *
 * EN: builds the clients' cerebro-cli package from the template shipped in the image, with only the modules matching
 *     the active Cerebro menus: module files, Debian dependencies, preinst disabling removed modules on the clients.
 *     The package is dropped into public/debs/<distribution> and registered in the debs management.
 */
class CerebroCliBuilder
{
    public const PAQUET = 'cerebro-cli';

    /** Dépendances du socle (policy-run, rapports, dépôts, cerebro-keyring) / Core dependencies */
    public const SOCLE_DEPENDS = ['bash', 'wget', 'gpgv', 'gpg', 'openssl', 'ca-certificates', 'incron', 'sudo', 'iproute2'];
    public const SOCLE_RECOMMENDS = ['cerebro-keyring', 'kdialog', 'network-manager'];

    /**
     * Dépôts des postes, fixé dans le paquet à sa construction (fichier cerebro_cli/cli/repo-mode) :
     *   multi  : fonctionnement historique, le poste cherche son site dans « Réseaux des dépôts » (OTHERSITEIP) ;
     *   unique : le poste utilise toujours le dépôt configuré (stable_repo / testing_repo), sans recherche de site.
     * EN: computers' repositories, fixed in the package at build time: multi (historical, site lookup) or unique.
     */
    public const DEPOTS = [
        'multi' => 'Plusieurs dépôts, choisis automatiquement selon le site',
        'unique' => 'Dépôt unique (celui configuré sur le poste)',
    ];
    public const DEPOTS_DEFAUT = 'multi';

    /**
     * Mise à jour automatique des postes (cerebro-desktop-update), fichier cerebro_cli/cli/desktop-update.mode :
     *   non    : script retiré du paquet (désactivé sur les postes qui l'avaient) ;
     *   manuel : script livré, activé sur le poste par « cerebro-desktop-update -ia » ;
     *   auto   : script livré et activé à l'installation du paquet (sans remettre à zéro un poste déjà activé).
     * EN: automatic computer update: non (removed, disabled on the computers), manuel (shipped, enabled by hand),
     *     auto (shipped and enabled when the package is installed).
     */
    public const DESKTOP_UPDATE = [
        'non' => 'Non incluse dans le paquet',
        'manuel' => 'Incluse, activée à la main sur chaque poste (cerebro-desktop-update -ia)',
        'auto' => 'Incluse et activée à l\'installation du paquet',
    ];
    public const DESKTOP_UPDATE_DEFAUT = 'non';
    public const DESKTOP_UPDATE_DOSSIER = 'cerebro_cli/desktop-update';
    public const DESKTOP_UPDATE_DEPENDS = ['fping', 'bc'];
    public const DESKTOP_UPDATE_RECOMMENDS = ['kdialog', 'libnotify-bin'];

    /**
     * Réglages de cerebro-desktop-update modifiables sur la page : variable du script => [libellé, motif, défaut].
     * Écrits dans cerebro_cli/cli/desktop-update.conf ; le motif interdit guillemets et caractères du shell.
     * EN: cerebro-desktop-update settings editable on the page: script variable => [label, pattern, default].
     */
    public const DESKTOP_UPDATE_REGLAGES = [
        'from_admin_mail' => ['Mail des alertes', '/^([A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+)?$/', ''],
        'jours_recherche' => ['Jours de recherche des mises à jour', '/^([1-7]( [1-7])*)?$/', '1 2 3'],
        'heures_soir_liste' => ['Heures des installations du soir', '/^(([0-9]|1[0-9]|2[0-3])( ([0-9]|1[0-9]|2[0-3]))*)?$/', '20 21 22 23'],
        'reseaux_vpn' => ['Réseaux VPN (débuts d\'adresse)', '/^([0-9]{1,3}(\.[0-9]{1,3}){0,3})?( [0-9]{1,3}(\.[0-9]{1,3}){0,3})*$/', '10.8.0'],
        'reseaux_internes' => ['Réseaux internes en plus de cerebro-config', '/^([0-9]{1,3}(\.[0-9]{1,3}){0,3})?( [0-9]{1,3}(\.[0-9]{1,3}){0,3})*$/', ''],
        'hote_interne' => ['Hôte interne (test du VPN)', '/^[A-Za-z0-9.-]*$/', ''],
        'url_etat_depot' => ['État des dépôts (adresse, « on » autorise)', '#^(https?://[A-Za-z0-9._~:/?&=%{}+-]+)?$#', ''],
        'free_space_limit' => ['Espace libre minimal sur /home', '/^([0-9]{1,3}G)?$/', '5G'],
        'sddm_theme' => ['Thème SDDM (dossier)', '#^(/[A-Za-z0-9._/-]+)?$#', ''],
        'sddm_fond_normal' => ['Fond SDDM habituel', '/^[A-Za-z0-9._-]*$/', ''],
        'sddm_fond_maj' => ['Fond SDDM pendant la mise à jour', '/^[A-Za-z0-9._-]*$/', ''],
        'paquets_reconfig_libreoffice' => ['Paquets à reconfigurer après LibreOffice', '/^[a-z0-9.+ -]*$/', ''],
        'langue' => ['Langue forcée (fr, en ou vide)', '/^(fr|en)?$/', ''],
    ];

    /**
     * Modules du client : libellé, condition d'activation, dépendances.
     *   menu    : clé de ServeurStatut::MENUS (null = toujours inclus)
     *   vpn     : type de VPN qui doit aussi être actif (getOpenvpn, getWGPC)
     *   raison  : pourquoi le module est toujours inclus
     * EN: client modules: label, activation condition, dependencies.
     */
    public const MODULES = [
        'acces' => ['libelle' => 'Accès au poste (comptes autorisés, clés SSH, verrouillage)', 'menu' => null,
            'raison' => 'socle : ouverture de session (PAM)', 'depends' => [], 'recommends' => [], 'suggests' => []],
        'password' => ['libelle' => 'Contrôle du mot de passe', 'menu' => null,
            'raison' => 'socle', 'depends' => [], 'recommends' => [], 'suggests' => []],
        // Retrait sûr : le preinst enlève les lignes PAM U2F et rétablit pam_unix avant que dpkg ne supprime le module.
        // EN: safe removal: the preinst removes the U2F PAM lines and restores pam_unix before dpkg removes the module.
        'token' => ['libelle' => 'Clés de sécurité (U2F)', 'menu' => 'tokens',
            'depends' => ['libpam-u2f'], 'recommends' => [], 'suggests' => []],
        'keyring' => ['libelle' => 'Confiance cerebro-keyring (clé des dépôts, certificat HTTPS)', 'menu' => null,
            'raison' => 'socle : confiance HTTPS envers Cerebro', 'depends' => [], 'recommends' => [], 'suggests' => []],
        'certificate' => ['libelle' => 'Certificats (système, navigateurs)', 'menu' => 'certificats',
            'depends' => ['libnss3-tools'], 'recommends' => [], 'suggests' => []],
        'print' => ['libelle' => 'Imprimantes (CUPS)', 'menu' => 'imprimantes',
            'depends' => ['cups-client'], 'recommends' => ['cups'], 'suggests' => []],
        'share' => ['libelle' => 'Partages réseau (autofs, SMB)', 'menu' => 'partages',
            'depends' => ['autofs', 'cifs-utils'], 'recommends' => [], 'suggests' => []],
        'openvpn' => ['libelle' => 'VPN OpenVPN', 'menu' => 'vpn', 'vpn' => 'Openvpn',
            'depends' => ['openvpn'], 'recommends' => [], 'suggests' => []],
        'wireguard' => ['libelle' => 'VPN WireGuard (postes)', 'menu' => 'vpn', 'vpn' => 'WGPC',
            'depends' => ['wireguard-tools'], 'recommends' => [], 'suggests' => []],
        'home' => ['libelle' => 'Configuration du bureau (KDE Plasma)', 'menu' => 'bureau',
            'depends' => [], 'recommends' => [], 'suggests' => ['plasma-desktop']],
        'apps' => ['libelle' => 'Applications attribuées', 'menu' => 'applications',
            'depends' => [], 'recommends' => ['qdbus-qt6 | qdbus-qt5'], 'suggests' => []],
        'repository' => ['libelle' => 'Dépôts APT (sources, dépôt du site)', 'menu' => 'debs',
            'depends' => [], 'recommends' => [], 'suggests' => []],
    ];

    private string $var;

    public function __construct(
        private readonly ManagerRegistry $doctrine,
        KernelInterface $kernel,
        private readonly string $modeleDir,
        private readonly string $debsDir,
    ) {
        $this->var = $kernel->getProjectDir() . '/var/cerebro-cli';
    }

    // ------------------------------------------------------------------ choix des modules / module selection

    /**
     * Modules et état d'activation d'après la page « Statut de Cerebro ».
     *
     * @return array<string, array{libelle: string, inclus: bool, pourquoi: string, depends: list<string>, recommends: list<string>, suggests: list<string>, present: bool}>
     */
    public function modules(): array
    {
        $statut = $this->doctrine->getRepository(ServeurStatut::class)->find(1);
        $visibles = $statut ? $statut->getMenusVisibles() : array_values(array_diff(array_keys(ServeurStatut::MENUS), ServeurStatut::MENUS_MASQUES_DEFAUT));
        $liste = [];
        foreach (self::MODULES as $id => $m) {
            $present = is_dir($this->modeleDir . '/cerebro_cli/cli/policy-installer/' . $id . '-management');
            if ($m['menu'] === null) {
                $inclus = true;
                $pourquoi = $m['raison'];
            } else {
                $menu = ServeurStatut::MENUS[$m['menu']][0] ?? $m['menu'];
                $inclus = in_array($m['menu'], $visibles, true);
                $pourquoi = $inclus ? 'menu « ' . $menu . ' » actif' : 'menu « ' . $menu . ' » masqué';
                if ($inclus && isset($m['vpn'])) {
                    $getter = 'get' . $m['vpn'];
                    $vpnActif = $statut ? (bool) $statut->$getter() : false;
                    $type = $m['vpn'] === 'WGPC' ? 'WireGuard postes' : 'OpenVPN';
                    $inclus = $vpnActif;
                    $pourquoi = $vpnActif ? 'menu « VPN » et type ' . $type . ' actifs' : 'type de VPN ' . $type . ' inactif';
                }
            }
            $liste[$id] = ['libelle' => $m['libelle'], 'inclus' => $inclus && $present, 'pourquoi' => $present ? $pourquoi : 'absent du modèle',
                'depends' => $m['depends'], 'recommends' => $m['recommends'], 'suggests' => $m['suggests'], 'present' => $present];
        }

        return $liste;
    }

    /**
     * Champs Depends / Recommends / Suggests du paquet pour une sélection de modules.
     *
     * @return array{depends: list<string>, recommends: list<string>, suggests: list<string>}
     */
    public function dependances(array $modules, ?string $desktopUpdate = null): array
    {
        $d = self::SOCLE_DEPENDS;
        $r = self::SOCLE_RECOMMENDS;
        $s = [];
        if (($desktopUpdate ?? $this->options()['desktop_update']) !== 'non') {
            array_push($d, ...self::DESKTOP_UPDATE_DEPENDS);
            array_push($r, ...self::DESKTOP_UPDATE_RECOMMENDS);
        }
        foreach ($modules as $id => $m) {
            if ($m['inclus']) {
                array_push($d, ...$m['depends']);
                array_push($r, ...$m['recommends']);
                array_push($s, ...$m['suggests']);
            }
        }

        return ['depends' => array_values(array_unique($d)), 'recommends' => array_values(array_unique(array_diff($r, $d))), 'suggests' => array_values(array_unique(array_diff($s, $d, $r)))];
    }

    // ------------------------------------------------------------------ état / state

    /**
     * Réglages du prochain paquet (var/cerebro-cli/options.json, conservé entre deux Deploy).
     * EN: settings of the next package (kept across Deploys).
     *
     * @return array{depots: string, desktop_update: string, reglages: array<string, string>}
     */
    public function options(): array
    {
        $o = json_decode((string) @file_get_contents($this->var . '/options.json'), true);
        $o = is_array($o) ? $o : [];
        $depots = isset(self::DEPOTS[$o['depots'] ?? '']) ? $o['depots'] : self::DEPOTS_DEFAUT;
        $du = isset(self::DESKTOP_UPDATE[$o['desktop_update'] ?? '']) ? $o['desktop_update'] : self::DESKTOP_UPDATE_DEFAUT;
        $reglages = [];
        foreach (self::DESKTOP_UPDATE_REGLAGES as $cle => [, $motif, $defaut]) {
            $v = $o['reglages'][$cle] ?? $defaut;
            $reglages[$cle] = is_string($v) && preg_match($motif, $v) ? $v : $defaut;
        }

        return ['depots' => $depots, 'desktop_update' => $du, 'reglages' => $reglages];
    }

    /** @throws \InvalidArgumentException valeur inconnue / unknown value */
    public function enregistrerOptions(string $depots): void
    {
        if (!isset(self::DEPOTS[$depots])) {
            throw new \InvalidArgumentException('Mode de dépôts inconnu : ' . $depots);
        }
        $this->ecrireOptions(['depots' => $depots] + $this->options());
    }

    /**
     * Mise à jour automatique des postes : mode et réglages (validés un par un).
     * EN: automatic computer update: mode and settings (each one validated).
     *
     * @param array<string, string> $reglages
     *
     * @throws \InvalidArgumentException mode inconnu ou réglage invalide (rien n'est enregistré) / nothing saved
     */
    public function enregistrerDesktopUpdate(string $mode, array $reglages): void
    {
        if (!isset(self::DESKTOP_UPDATE[$mode])) {
            throw new \InvalidArgumentException('Mode de mise à jour des postes inconnu : ' . $mode);
        }
        $propres = [];
        foreach (self::DESKTOP_UPDATE_REGLAGES as $cle => [$libelle, $motif]) {
            $v = trim(preg_replace('/\s+/', ' ', (string) ($reglages[$cle] ?? '')));
            if (!preg_match($motif, $v)) {
                throw new \InvalidArgumentException('Valeur refusée pour « ' . $libelle . ' » : ' . $v);
            }
            $propres[$cle] = $v;
        }
        if ($mode !== 'non' && $propres['from_admin_mail'] === '') {
            throw new \InvalidArgumentException('Le mail des alertes est nécessaire pour inclure la mise à jour des postes.');
        }
        $this->ecrireOptions(['desktop_update' => $mode, 'reglages' => $propres] + $this->options());
    }

    private function ecrireOptions(array $o): void
    {
        if (!is_dir($this->var)) {
            mkdir($this->var, 0775, true);
        }
        file_put_contents($this->var . '/options.json', json_encode($o, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
    }

    /**
     * Contenu de cerebro_cli/cli/desktop-update.conf (variables du script, valeurs déjà validées sans guillemet).
     * EN: content of desktop-update.conf (script variables, already validated values without quotes).
     */
    public function desktopUpdateConf(array $reglages): string
    {
        $c = "# Réglages de cerebro-desktop-update écrits par Cerebro (page « Paquet cerebro-cli »)\n"
            . "# EN: cerebro-desktop-update settings written by Cerebro (\"cerebro-cli package\" page)\n";
        foreach (self::DESKTOP_UPDATE_REGLAGES as $cle => [, $motif]) {
            $v = (string) ($reglages[$cle] ?? '');
            if ($v === '' && in_array($cle, ['from_admin_mail', 'jours_recherche', 'heures_soir_liste', 'free_space_limit'], true)) {
                continue; // vide : valeur du script gardée / empty: script value kept
            }
            if (!preg_match($motif, $v) || str_contains($v, "'")) {
                throw new \RuntimeException('Réglage de mise à jour des postes invalide : ' . $cle);
            }
            $c .= $cle . "='" . $v . "'\n";
            if ($cle === 'from_admin_mail') {
                $c .= "to_admin_mail='" . $v . "'\n";
            }
        }

        return $c;
    }


    public function modeleVersion(): ?string
    {
        $c = @file_get_contents($this->modeleDir . '/DEBIAN/control');

        return $c && preg_match('/^Version:\s*(\S+)/m', $c, $m) ? $m[1] : null;
    }

    /** Constructions précédentes (la plus récente d'abord) / Previous builds (newest first) */
    public function historique(): array
    {
        $h = json_decode((string) @file_get_contents($this->var . '/historique.json'), true);

        return is_array($h) ? $h : [];
    }

    /**
     * Version « année.mois.build » (ex. 2026.11.1), le build repart à 1 chaque mois. Le « _ » est interdit par Debian ;
     * 2026.x reste supérieur aux anciennes versions (86, 86.1…), les postes font donc la mise à jour.
     * Les builds déjà faits sont cherchés dans l'historique, les debs inscrits et les fichiers présents (l'historique
     * ne garde que 10 entrées : un 11e build du mois ne doit pas réutiliser un numéro).
     * EN: "year.month.build" version (e.g. 2026.11.1), build restarts at 1 each month; "_" is not allowed by Debian.
     */
    public function prochaineVersion(?\DateTimeInterface $date = null): string
    {
        $base = ($date ?? new \DateTimeImmutable('now'))->format('Y.m');
        $motif = '/^' . preg_quote($base, '/') . '\.(\d+)$/';
        $vues = array_map(fn ($b) => (string) ($b['version'] ?? ''), $this->historique());
        try {
            foreach ($this->doctrine->getRepository(Debs::class)->findBy(['Name' => self::PAQUET]) as $deb) {
                $vues[] = (string) $deb->getVersion();
            }
        } catch (\Throwable) {
            // base indisponible : historique et fichiers suffisent / database unavailable: history and files are enough
        }
        foreach (array_merge(glob($this->var . '/' . self::PAQUET . '_*_all.deb') ?: [], glob($this->debsDir . '/*/' . self::PAQUET . '_*_all.deb') ?: []) as $f) {
            if (preg_match('/_([0-9][0-9.]*)_all\.deb$/', $f, $m)) {
                $vues[] = $m[1];
            }
        }
        $n = 0;
        foreach ($vues as $v) {
            if (preg_match($motif, $v, $m)) {
                $n = max($n, (int) $m[1]);
            }
        }

        return $base . '.' . ($n + 1);
    }

    public function fichier(string $version): ?string
    {
        $f = $this->var . '/' . self::PAQUET . '_' . $version . '_all.deb';

        return preg_match('/^[0-9][0-9.]*$/', $version) && is_file($f) ? $f : null;
    }

    // ------------------------------------------------------------------ construction / build

    /**
     * Construit le paquet, le contrôle, le dépose dans chaque distribution et l'inscrit.
     * EN: builds the package, checks it, drops it into each distribution and registers it.
     *
     * @return array{version: string, fichier: string, modules: list<string>, depends: string, distributions: list<string>, controles: list<string>}
     *
     * @throws \RuntimeException
     */
    public function construire(string $par): array
    {
        if (!is_dir($this->modeleDir . '/DEBIAN') || !is_dir($this->modeleDir . '/cerebro_cli')) {
            throw new \RuntimeException('Modèle du paquet introuvable : ' . $this->modeleDir);
        }
        $version = $this->prochaineVersion();
        $modules = $this->modules();
        $inclus = array_keys(array_filter($modules, fn ($m) => $m['inclus']));
        $options = $this->options();
        $depots = $options['depots'];
        $du = $options['desktop_update'];
        $dep = $this->dependances($modules, $du);
        if (!is_dir($this->var)) {
            mkdir($this->var, 0775, true);
        }
        $travail = $this->var . '/build-' . getmypid() . '-' . bin2hex(random_bytes(3));
        $controles = [];
        try {
            $racine = $travail . '/racine';
            self::copier($this->modeleDir, $racine);
            // Dossiers vides du paquet (absents de Git) et marqueurs de Git retirés / Empty package folders (not in Git), Git markers removed
            foreach (['cerebro_cli/bin', 'cerebro_cli/tmp/late', 'cerebro_cli/cli/policy-admin', 'cerebro_cli/cli/policy-user'] as $d) {
                if (!is_dir("$racine/$d")) {
                    mkdir("$racine/$d", 0755, true);
                }
            }
            foreach (self::fichiers($racine) as $f) {
                if (basename($f) === '.gitkeep') {
                    unlink($f);
                } elseif (str_starts_with((string) @file_get_contents($f, false, null, 0, 2), '#!')) {
                    // Scripts exécutables quel que soit le mode conservé par Git / Executable scripts whatever mode Git kept
                    chmod($f, 0755);
                }
            }
            // Modules non retenus retirés / Modules not selected removed
            foreach (glob($racine . '/cerebro_cli/cli/policy-installer/*-management', GLOB_ONLYDIR) ?: [] as $d) {
                if (!in_array(basename($d, '-management'), $inclus, true)) {
                    self::supprimer($d);
                }
            }
            file_put_contents($racine . '/cerebro_cli/cli/modules.list', implode("\n", $inclus) . "\n");
            // Dépôts des postes, lu par le module repository / Computers' repositories, read by the repository module
            file_put_contents($racine . '/cerebro_cli/cli/repo-mode', $depots . "\n");
            // Mise à jour automatique des postes : script et réglages, ou rien (désactivée par le postinst)
            // EN: automatic computer update: script and settings, or nothing (disabled by the postinst)
            if ($du === 'non') {
                self::supprimer($racine . '/' . self::DESKTOP_UPDATE_DOSSIER);
            } else {
                if (!is_file($racine . '/' . self::DESKTOP_UPDATE_DOSSIER . '/cerebro-desktop-update')) {
                    throw new \RuntimeException('cerebro-desktop-update absent du modèle du paquet (' . self::DESKTOP_UPDATE_DOSSIER . ')');
                }
                file_put_contents($racine . '/cerebro_cli/cli/desktop-update.mode', $du . "\n");
                file_put_contents($racine . '/cerebro_cli/cli/desktop-update.conf', $this->desktopUpdateConf($options['reglages']));
            }
            // control
            $control = (string) file_get_contents($racine . '/DEBIAN/control');
            $control = preg_replace('/^Version:.*$/m', 'Version: ' . $version, $control);
            $control = self::champ($control, 'Depends', implode(', ', $dep['depends']));
            $control = self::champ($control, 'Recommends', implode(', ', $dep['recommends']));
            $control = self::champ($control, 'Suggests', implode(', ', $dep['suggests']));
            $control = preg_replace('/^Description:.*$/m', 'Description: Cerebro desktop cli (modules: ' . implode(', ', $inclus) . ')', $control);
            file_put_contents($racine . '/DEBIAN/control', rtrim($control) . "\n");
            // preinst : liste des modules de cette version / preinst: modules of this version
            $preinst = (string) file_get_contents($racine . '/DEBIAN/preinst');
            file_put_contents($racine . '/DEBIAN/preinst', str_replace('@@MODULES@@', implode(' ', $inclus), $preinst));
            foreach (['preinst', 'postinst', 'postrm', 'prerm'] as $s) {
                if (is_file("$racine/DEBIAN/$s")) {
                    chmod("$racine/DEBIAN/$s", 0755);
                }
            }
            $controles = $this->verifier($racine, $inclus);
            $controles[] = 'Dépôts des postes : ' . self::DEPOTS[$depots];
            $controles[] = 'Mise à jour automatique des postes : ' . self::DESKTOP_UPDATE[$du];
            $sortie = $travail . '/' . self::PAQUET . '_' . $version . '_all.deb';
            self::executer(['dpkg-deb', '--root-owner-group', '-Zxz', '--build', $racine, $sortie], 'Construction du paquet');
            $info = self::executer(['dpkg-deb', '-f', $sortie, 'Package', 'Version', 'Depends'], 'Lecture du paquet');
            if (!str_contains($info, 'Version: ' . $version)) {
                throw new \RuntimeException('Paquet construit illisible : ' . $info);
            }
            $controles[] = 'Paquet lisible par dpkg-deb, version ' . $version;
            $final = $this->var . '/' . basename($sortie);
            rename($sortie, $final);
        } finally {
            self::supprimer($travail);
        }

        $distributions = $this->publier($final, $version);
        $entree = ['version' => $version, 'date' => time(), 'par' => $par, 'modules' => $inclus, 'depots' => $depots, 'desktop_update' => $du, 'depends' => implode(', ', $dep['depends']),
            'recommends' => implode(', ', $dep['recommends']), 'distributions' => $distributions, 'taille' => filesize($final)];
        $h = $this->historique();
        array_unshift($h, $entree);
        // On garde les 10 derniers paquets / The last 10 packages are kept
        foreach (array_slice($h, 10) as $vieux) {
            @unlink($this->var . '/' . self::PAQUET . '_' . $vieux['version'] . '_all.deb');
        }
        file_put_contents($this->var . '/historique.json', json_encode(array_slice($h, 0, 10), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return ['version' => $version, 'fichier' => $final, 'modules' => $inclus, 'depots' => $depots, 'desktop_update' => $du, 'depends' => $entree['depends'], 'distributions' => $distributions, 'controles' => $controles];
    }

    /**
     * Contrôles avant construction : syntaxe de tous les scripts, fichiers attendus par postinst, liens.
     * EN: checks before building: syntax of every script, files expected by postinst, links.
     *
     * @return list<string> contrôles réussis / passed checks
     *
     * @throws \RuntimeException au premier problème / on the first problem
     */
    public function verifier(string $racine, array $inclus): array
    {
        $erreurs = [];
        $scripts = 0;
        foreach (self::fichiers($racine) as $f) {
            $debut = (string) @file_get_contents($f, false, null, 0, 64);
            if (str_starts_with($debut, '#!') && preg_match('#^\#!\s*/(usr/)?bin/(env\s+)?(ba)?sh#', $debut)) {
                $scripts++;
                exec('bash -n ' . escapeshellarg($f) . ' 2>&1', $out, $code);
                if ($code !== 0) {
                    $erreurs[] = 'Syntaxe : ' . substr($f, strlen($racine)) . ' (' . implode(' ', array_slice($out, 0, 2)) . ')';
                }
                $out = [];
            }
        }
        // Fichiers dont le socle a besoin / Files the core needs
        foreach (['cerebro_cli/cli/cerebro-config-ini', 'cerebro_cli/cli/cli-config.sh', 'cerebro_cli/cli/policy-run.sh', 'cerebro_cli/cli/policy-run-late.sh',
            'cerebro_cli/cli/policy-msg.sh', 'cerebro_cli/cli/policy-installer/policy-install.sh', 'cerebro_cli/cli/policy-installer/cerebro_user_policy.sh',
            'cerebro_cli/cli/sys-bin/cerebro_conf-reload-all-force.sh', 'DEBIAN/control', 'DEBIAN/postinst', 'DEBIAN/preinst', 'DEBIAN/postrm'] as $f) {
            if (!is_file("$racine/$f")) {
                $erreurs[] = 'Fichier manquant : ' . $f;
            }
        }
        // Chaque module retenu : install, admin, remove / Each selected module: install, admin, remove
        foreach ($inclus as $m) {
            foreach (['install', 'admin', 'remove'] as $t) {
                if (!is_file("$racine/cerebro_cli/cli/policy-installer/$m-management/$t-$m.sh")) {
                    $erreurs[] = "Module $m : $t-$m.sh manquant";
                }
            }
        }
        if ($erreurs) {
            throw new \RuntimeException("Paquet non construit :\n- " . implode("\n- ", $erreurs));
        }

        return [
            $scripts . ' scripts : syntaxe bash correcte',
            'Fichiers du socle présents (policy-run, configuration, outils système, scripts dpkg)',
            count($inclus) . ' modules complets (install, admin, remove) : ' . implode(', ', $inclus),
        ];
    }

    /**
     * Dépose le paquet dans public/debs/<distribution> de chaque distribution connue et l'inscrit dans la gestion des debs.
     *
     * @return list<string> distributions
     */
    private function publier(string $fichier, string $version): array
    {
        $em = $this->doctrine->getManager();
        $dists = [];
        foreach ($this->doctrine->getRepository(OS::class)->findAll() as $os) {
            $dist = (string) $os->getSystem();
            $dir = $this->debsDir . '/' . $dist;
            if (!DistributionPreparation::nomValide($dist) || !is_dir($dir)) {
                continue;
            }
            copy($fichier, $dir . '/' . basename($fichier));
            chmod($dir . '/' . basename($fichier), 0644);
            if (!$this->doctrine->getRepository(Debs::class)->findOneBy(['Name' => self::PAQUET, 'Version' => $version, 'System' => $os])) {
                $deb = new Debs();
                $deb->setName(self::PAQUET)->setVersion($version)->setFile(basename($fichier))->setSystem($os)->setDate(new \DateTime());
                $em->persist($deb);
            }
            $rep = $this->doctrine->getRepository(GestionsRep::class)->findOneBy(['Action' => 'update_testing_custom', 'System' => $os]);
            if ($rep) {
                $rep->setStatus(true)->setMaj(true);
            }
            $dists[] = $dist;
        }
        $em->flush();

        return $dists;
    }

    // ------------------------------------------------------------------ outils / helpers

    private static function champ(string $control, string $nom, string $valeur): string
    {
        $control = preg_replace('/^' . $nom . ':.*\n?/m', '', $control);
        if ($valeur === '') {
            return $control;
        }
        // Après Architecture (ordre habituel) / After Architecture (usual order)
        return preg_replace('/^(Architecture:.*)$/m', "$1\n$nom: $valeur", $control, 1);
    }

    private static function executer(array $cmd, string $quoi): string
    {
        exec(implode(' ', array_map('escapeshellarg', $cmd)) . ' 2>&1', $out, $code);
        if ($code !== 0) {
            throw new \RuntimeException($quoi . ' : échec (' . implode(' ', array_slice($out, 0, 5)) . ')');
        }

        return implode("\n", $out);
    }

    /** @return list<string> */
    private static function fichiers(string $dir): array
    {
        $liste = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if ($f->isFile() && !$f->isLink()) {
                $liste[] = $f->getPathname();
            }
        }

        return $liste;
    }

    private static function copier(string $src, string $dst): void
    {
        mkdir($dst, 0755, true);
        foreach (new \DirectoryIterator($src) as $f) {
            if ($f->isDot()) {
                continue;
            }
            $cible = $dst . '/' . $f->getFilename();
            if ($f->isLink()) {
                symlink(readlink($f->getPathname()), $cible);
            } elseif ($f->isDir()) {
                self::copier($f->getPathname(), $cible);
                chmod($cible, $f->getPerms() & 0777);
            } else {
                copy($f->getPathname(), $cible);
                chmod($cible, $f->getPerms() & 0777);
            }
        }
    }

    private static function supprimer(string $chemin): void
    {
        if (is_link($chemin) || is_file($chemin)) {
            @unlink($chemin);

            return;
        }
        if (!is_dir($chemin)) {
            return;
        }
        foreach (new \DirectoryIterator($chemin) as $f) {
            if (!$f->isDot()) {
                self::supprimer($f->getPathname());
            }
        }
        @rmdir($chemin);
    }
}
