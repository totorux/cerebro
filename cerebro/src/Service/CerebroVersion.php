<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Kernel;

/**
 * Version de Cerebro, licence et composants tiers (page « À propos », bas du menu).
 *
 * La version « année.mois.build » est calculée par l'entrypoint Docker au démarrage d'une nouvelle image et écrite
 * dans var/version.json ; sans ce fichier (poste de développement hors Docker), la version vaut « dev ».
 *
 * EN: Cerebro version, licence and third-party components (About page, menu footer).
 *     The "year.month.build" version is computed by the Docker entrypoint when a new image starts and written to
 *     var/version.json; without that file (development outside Docker), the version is "dev".
 */
class CerebroVersion
{
    public const LICENCE = 'AGPL-3.0-or-later';
    public const LICENCE_COURTE = 'AGPL-3.0';
    public const COPYRIGHT = 'Benoit Schneider & contributeurs de Cerebro';
    public const ANNEE = '2026';

    /** Licences des bibliothèques web (VERSIONS.txt ne les donne pas) / Web library licences (not in VERSIONS.txt) */
    private const LICENCES_WEB = [
        '@fontsource/source-sans-3' => 'OFL-1.1',
        '@fortawesome/fontawesome-free' => 'MIT, CC-BY-4.0, OFL-1.1',
        'admin-lte' => 'MIT',
        'bootstrap' => 'MIT',
        'bootstrap-icons' => 'MIT',
        'bootstrap4-duallistbox' => 'Apache-2.0',
        'chart.js' => 'MIT',
        'jquery' => 'MIT',
        'jszip' => 'MIT OR GPL-3.0-or-later',
        'overlayscrollbars' => 'MIT',
        'pdfmake' => 'MIT',
        'select2' => 'MIT',
        'select2-bootstrap-5-theme' => 'MIT',
    ];

    private ?array $info = null;

    public function __construct(
        #[Autowire('%kernel.project_dir%')] private readonly string $projectDir,
        #[Autowire('%cerebro.source_url%')] private readonly ?string $sourceUrl = '',
    ) {
    }

    /** @return array{version: string, date: string, commit: string} */
    private function info(): array
    {
        if ($this->info === null) {
            $lu = @json_decode((string) @file_get_contents($this->projectDir . '/var/version.json'), true);
            $lu = is_array($lu) ? $lu : [];
            $this->info = [
                'version' => trim((string) ($lu['version'] ?? '')) ?: 'dev',
                'date' => trim((string) ($lu['date'] ?? '')),
                'commit' => trim((string) ($lu['commit'] ?? '')),
            ];
        }

        return $this->info;
    }

    public function getVersion(): string
    {
        return $this->info()['version'];
    }

    /** Date de construction de l'image / Image build date */
    public function getDateConstruction(): ?\DateTimeImmutable
    {
        $date = $this->info()['date'];
        if ($date === '') {
            return null;
        }
        try {
            return new \DateTimeImmutable($date);
        } catch (\Exception) {
            return null;
        }
    }

    /** Commit Git (court), si fourni à la construction / Short Git commit, when given at build time */
    public function getCommit(): ?string
    {
        $c = $this->info()['commit'];

        return preg_match('/^[0-9a-f]{7,40}$/i', $c) ? substr($c, 0, 12) : null;
    }

    public function getPhp(): string
    {
        return PHP_VERSION;
    }

    public function getSymfony(): string
    {
        return Kernel::VERSION;
    }

    public function getLicence(): string
    {
        return self::LICENCE;
    }

    public function getLicenceCourte(): string
    {
        return self::LICENCE_COURTE;
    }

    public function getCopyright(): string
    {
        return 'Copyright (C) ' . self::ANNEE . ' ' . self::COPYRIGHT;
    }

    /** Adresse du code source (CEREBRO_SOURCE_URL), ou null / Source code address, or null */
    public function getSourceUrl(): ?string
    {
        $url = trim((string) $this->sourceUrl);

        return preg_match('#^https?://[^\s"<>]+$#i', $url) ? $url : null;
    }

    /** Texte complet de la licence (fichier LICENSE de l'image ou du dépôt), ou null / Full licence text, or null */
    public function getTexteLicence(): ?string
    {
        foreach (['/opt/cerebro/LICENSE', $this->projectDir . '/LICENSE', \dirname($this->projectDir) . '/LICENSE'] as $f) {
            if (is_file($f) && is_readable($f)) {
                $texte = (string) file_get_contents($f);
                if (trim($texte) !== '') {
                    return $texte;
                }
            }
        }

        return null;
    }

    /**
     * Composants tiers : dépendances PHP de production (composer.lock) et bibliothèques web (VERSIONS.txt).
     * EN: third-party components: production PHP dependencies (composer.lock) and web libraries (VERSIONS.txt).
     *
     * @return list<array{nom: string, version: string, licence: string, type: string}>
     */
    public function getComposants(): array
    {
        $liste = [];
        $lock = @json_decode((string) @file_get_contents($this->projectDir . '/composer.lock'), true);
        foreach ((is_array($lock) ? ($lock['packages'] ?? []) : []) as $p) {
            if (!isset($p['name'])) {
                continue;
            }
            $liste[] = [
                'nom' => (string) $p['name'],
                'version' => ltrim((string) ($p['version'] ?? ''), 'v'),
                'licence' => implode(' OR ', (array) ($p['license'] ?? [])) ?: '?',
                'type' => 'PHP',
            ];
        }

        $versions = @file($this->projectDir . '/public/assets/vendor/VERSIONS.txt', FILE_IGNORE_NEW_LINES) ?: [];
        foreach ($versions as $ligne) {
            // « +-- admin-lte@4.10.0 », « `-- @fontsource/source-sans-3@5.3.1 »
            $ligne = trim(ltrim($ligne, " \t+|`-"));
            if (!preg_match('/^(@?[a-z0-9][\w.\/-]*)@([0-9][\w.+-]*)$/i', $ligne, $m)) {
                continue;
            }
            $nom = $m[1];
            $licence = self::LICENCES_WEB[$nom] ?? (str_starts_with($nom, 'datatables.net') ? 'MIT' : '?');
            $liste[] = ['nom' => $nom, 'version' => $m[2], 'licence' => $licence, 'type' => 'web'];
        }

        usort($liste, fn ($a, $b) => [$a['type'], $a['nom']] <=> [$b['type'], $b['nom']]);

        return $liste;
    }
}
