<?php

namespace App\Service;

use App\Entity\OS;

/**
 * Lignes APT à mettre sur un poste pour une distribution, comme les écrit cerebro-cli (module repository) :
 * copie de l'archive publique (signée par Ubuntu / Debian) et dépôt custom (signé par la clé de Cerebro, trousseau
 * du paquet cerebro-keyring). Serveurs : REPO_STABLE_URL / REPO_TESTING_URL + CEREBRO_DOMAIN (.env Docker).
 * EN: APT lines to put on a computer for a distribution, as cerebro-cli (repository module) writes them: copy of the
 *     public archive (signed by Ubuntu / Debian) and custom repository (signed by the Cerebro key, cerebro-keyring
 *     package keyring). Servers: REPO_STABLE_URL / REPO_TESTING_URL + CEREBRO_DOMAIN (Docker .env).
 */
class DepotsPoste
{
    /** Trousseau installé par cerebro-keyring / Keyring installed by cerebro-keyring */
    public const TROUSSEAU = '/usr/share/keyrings/cerebro-archive-keyring.gpg';

    private const FAMILLES = [
        'ubuntu' => [
            'composants' => 'main restricted universe multiverse',
            'suites' => ['', '-updates', '-security', '-backports'],
            'securite' => null, // sécurité incluse dans l'archive / security included in the archive
            'cache_securite' => null, // apt-cacher-ng : sécurité servie par /ubuntu / security served by /ubuntu
        ],
        'debian' => [
            'composants' => 'main contrib non-free non-free-firmware',
            'suites' => ['', '-updates', '-backports'],
            'securite' => 'local-security', // dépôt séparé / separate repository
            'cache_securite' => 'debian-security',
        ],
    ];

    private ?array $env = null;

    public function __construct(private readonly string $envFile = '/etc/cerebro/cerebro.env')
    {
    }

    /** Nom du serveur de dépôt (stable ou testing) / Repository server name (stable or testing) */
    public function hote(string $branche): string
    {
        $court = $this->variable($branche === 'testing' ? 'REPO_TESTING_URL' : 'REPO_STABLE_URL')
            ?: ($branche === 'testing' ? 'repo-testing' : 'repo-stable');
        $domaine = $this->variable('CEREBRO_DOMAIN');

        return $domaine !== '' && !str_contains($court, '.') ? $court . '.' . $domaine : $court;
    }

    /**
     * Identifiant des pages /visu (CEREBRO_RECUP_LOGIN, vide si elles ne sont pas protégées) ; le mot de passe
     * n'est jamais lu ici (wget --ask-password le demande sur le poste).
     * EN: /visu pages login (empty when unprotected); the password is never read here.
     */
    public function identifiantVisu(): string
    {
        return $this->variable('CEREBRO_RECUP_LOGIN');
    }

    /**
     * Lignes sources.list (null si le nom de la distribution n'est pas Famille_NomDeCode_Version)
     * EN: sources.list lines (null when the distribution name is not Family_Codename_Version)
     *
     * @return list<string>|null
     */
    public function lignes(OS $os, string $branche): ?array
    {
        $famille = strtolower(explode('_', (string) $os->getSystem())[0]);
        $code = $os->getNomDeCode();
        if ($code === null || $code === '' || !isset(self::FAMILLES[$famille])) {
            return null;
        }
        $f = self::FAMILLES[$famille];
        $base = 'http://' . $this->hote($branche) . '/' . $famille;
        $lignes = [];
        foreach ($f['suites'] as $suite) {
            $lignes[] = sprintf('deb %s/local %s%s %s', $base, $code, $suite, $f['composants']);
        }
        if ($f['securite'] !== null) {
            $lignes[] = sprintf('deb %s/%s %s-security %s', $base, $f['securite'], $code, $f['composants']);
        }
        $lignes[] = sprintf('deb [signed-by=%s] %s/local-custom-%s %s custom', self::TROUSSEAU, $base, $code, $code);

        return $lignes;
    }

    /**
     * Adresse du cache apt-cacher-ng de Cerebro (nom du serveur Cerebro, port APT_CACHE_PORT, 19999 par défaut)
     * EN: Cerebro apt-cacher-ng cache address (Cerebro server name, APT_CACHE_PORT port, 19999 by default)
     */
    public function hoteCache(?string $hoteRequete = null): string
    {
        $court = $this->variable('CEREBRO_URL');
        $domaine = $this->variable('CEREBRO_DOMAIN');
        $hote = $court !== '' ? ($domaine !== '' && !str_contains($court, '.') ? $court . '.' . $domaine : $court) : (string) $hoteRequete;

        return $hote . ':' . ($this->variable('APT_CACHE_PORT') ?: '19999');
    }

    /**
     * Lignes sources.list par le cache apt-cacher-ng : archive publique Ubuntu / Debian complète (toutes les mises
     * à jour, sans tri stable / testing), plus la ligne custom de Cerebro (dépôt stable, signed-by).
     * EN: sources.list lines through the apt-cacher-ng cache: full public archive (all updates, no stable / testing
     *     sorting), plus the Cerebro custom line (stable repository, signed-by).
     *
     * @return list<string>|null
     */
    public function lignesCache(OS $os, ?string $hoteRequete = null): ?array
    {
        $famille = strtolower(explode('_', (string) $os->getSystem())[0]);
        $code = $os->getNomDeCode();
        if ($code === null || $code === '' || !isset(self::FAMILLES[$famille])) {
            return null;
        }
        $f = self::FAMILLES[$famille];
        $base = 'http://' . $this->hoteCache($hoteRequete);
        $lignes = [];
        foreach ($f['suites'] as $suite) {
            $lignes[] = sprintf('deb %s/%s %s%s %s', $base, $famille, $code, $suite, $f['composants']);
        }
        if ($f['cache_securite'] !== null) {
            $lignes[] = sprintf('deb %s/%s %s-security %s', $base, $f['cache_securite'], $code, $f['composants']);
        }
        $stable = $this->lignes($os, 'stable');
        $lignes[] = end($stable);

        return $lignes;
    }

    private function variable(string $nom): string
    {
        $val = getenv($nom);
        if ($val !== false && $val !== '') {
            return trim($val);
        }
        if ($this->env === null) {
            $this->env = [];
            if (is_readable($this->envFile)) {
                foreach (file($this->envFile, FILE_IGNORE_NEW_LINES) ?: [] as $l) {
                    if (preg_match('/^export (REPO_[A-Z_]+|CEREBRO_DOMAIN|CEREBRO_RECUP_LOGIN|CEREBRO_URL|APT_CACHE_PORT)=(.*)$/', $l, $m)) {
                        // Valeurs simples (noms d'hôte) : guillemets de printf %q retirés / Simple values: %q quotes removed
                        $this->env[$m[1]] = trim(stripcslashes(preg_replace("/^\\$?'(.*)'$/s", '$1', $m[2])));
                    }
                }
            }
        }

        return $this->env[$nom] ?? '';
    }
}
