<?php

namespace App\Security;

use Symfony\Component\HttpFoundation\Request;

/**
 * Catalogue des « outils » de Cerebro soumis à autorisation : une page du menu chacun,
 * regroupées par rubrique (section du menu latéral).
 *
 * Clé d'un outil : « rubrique.page » (ex. imprimantes.modeles). Droits possibles par groupe :
 *   aucun (absent) · lecture (consultation) · modification (consultation + modification).
 * Une clé de rubrique seule (ex. « imprimantes ») désigne « au moins une page de la rubrique »
 * (droit le plus élevé parmi ses pages), pratique dans les gabarits.
 *
 * Les pages appelées par les postes et les scripts (/visu, /ovpn, /ppd, /upload, /partage/wg)
 * ne sont pas concernées : elles restent protégées par Apache.
 */
final class Outils
{
    public const LECTURE = 'lecture';
    public const MODIFICATION = 'modification';

    /**
     * rubrique => [libellé, icône, pages => [page => [libellé, icône, expressions régulières des chemins]]]
     * L'ordre compte : la première expression qui correspond désigne l'outil
     * (ex. /admin/serveurs/t/s/e/ = TSE, testé avant /admin/serveurs/ = serveurs SMB).
     * Les pages hors menu suivent leur page « mère » (pilotes -> modèles, etc.).
     */
    public const RUBRIQUES = [
        'tokens' => ['Tokens', 'fa-key', [
            'attribution' => ['Attribution', 'fa-link', ['#^/admin/utilisateurs-token/#']],
            'gestion' => ['Tokens', 'fa-key', ['#^/admin/token/#']],
        ]],
        'imprimantes' => ['Imprimantes', 'fa-print', [
            'attribution' => ['Attribution', 'fa-link', [
                '#^/admin/ordinateur-imprimantes/#',
                '#^/admin/ordinateur/(computer_to_printer$|\d+/to_printer$)#',
            ]],
            'gestion' => ['Imprimantes', 'fa-print', ['#^/admin/printer/#']],
            'modeles' => ['Modèles (et pilotes)', 'fa-sliders', ['#^/admin/(imprimantes-modeles|imprimantes-pilotes)/#']],
        ]],
        'partages' => ['Partages', 'fa-folder-open', [
            'attribution' => ['Attribution', 'fa-link', ['#^/admin/utilisateurs-partages/#']],
            'gestion' => ['Partages', 'fa-folder-open', ['#^/admin/partages/#']],
        ]],
        'vpn' => ['VPN', 'fa-shield-halved', [
            'gestion' => ['VPN', 'fa-shield-halved', ['#^/admin/vpn/#']],
        ]],
        'certificats' => ['Certificats', 'fa-certificate', [
            'navigateur' => ['Navigateur', 'fa-globe', ['#^/admin/certificate/#']],
            'ssh' => ['SSH', 'fa-terminal', ['#^/admin/sshkey/#']],
            'serveur' => ['Clés du serveur', 'fa-fingerprint', ['#^/admin/cles/#']],
        ]],
        'bureau' => ['Bureau', 'fa-palette', [
            'attribution' => ['Attribution', 'fa-link', ['#^/admin/utilisateurs-desktop/#']],
            'reglages' => ['Réglages', 'fa-palette', ['#^/admin/desktop/conf/#']],
        ]],
        'applications' => ['Applications', 'fa-table-cells-large', [
            'attribution' => ['Attribution', 'fa-link', ['#^/admin/utilisateurs-applications/#']],
            'gestion' => ['Applications', 'fa-table-cells-large', ['#^/admin/applications/#']],
        ]],
        'tse' => ['Accès TSE', 'fa-display', [
            'attribution' => ['Attribution', 'fa-link', ['#^/admin/utilisateurs-tse/#']],
            'gestion' => ['Serveurs TSE', 'fa-display', ['#^/admin/serveurs/t/s/e/#']],
        ]],
        'debs' => ['Dépôts et paquets', 'fa-box-open', [
            'paquets' => ['Paquets', 'fa-box', ['#^/admin/(debs|debsmultirem)/#']],
            'depots' => ['Dépôts', 'fa-boxes-stacked', ['#^/admin/gestions/rep/#']],
            'client' => ['Paquet cerebro-cli', 'fa-cube', ['#^/admin/cerebro-cli/#']],
        ]],
        'global' => ['Parc et administration', 'fa-sitemap', [
            'utilisateurs' => ['Utilisateurs', 'fa-users', ['#^/admin/utilisateurs/#', '#^/fincance/non/ad/#']],
            'services' => ['Services', 'fa-people-group', ['#^/admin/services/#']],
            'ordinateurs' => ['Ordinateurs', 'fa-laptop', ['#^/admin/ordinateur/#']],
            'lieux' => ['Lieux / bureaux', 'fa-building', ['#^/admin/office/#']],
            'os' => ['OS pris en charge', 'fa-compact-disc', ['#^/admin/os/#']],
            'serveurs' => ['Serveurs SMB', 'fa-server', ['#^/admin/serveurs/#']],
            'reseaux' => ['Réseau - site', 'fa-network-wired', ['#^/admin/ipsite/#']],
            'journal' => ["Journal d'utilisation", 'fa-clock-rotate-left', ['#^/admin/log/#']],
            'statut' => ['Statut de Cerebro', 'fa-toggle-on', ['#^/admin/serveur/statut/#', '#^/admin/default/conf$#']],
        ]],
        'import' => ['Import AD', 'fa-file-import', [
            'ad' => ["Import depuis l'annuaire et les sources externes", 'fa-file-import', ['#^/admin/import$#']],
        ]],
        'acces' => ['Comptes Cerebro', 'fa-user-shield', [
            'comptes' => ['Comptes', 'fa-user', ['#^/admin/acces/comptes/#']],
            'groupes' => ['Groupes et droits', 'fa-users-gear', ['#^/admin/acces/groupes/#']],
        ]],
    ];

    /**
     * Présentation des droits (page « Groupes et droits ») dans l'ordre et les blocs du menu latéral :
     * bloc => [section => [libellé, icône, clés « rubrique.page »]]. Chaque clé figure une fois.
     * Les clés (et donc les droits enregistrés) ne changent pas : seule la présentation suit le menu.
     * EN: rights layout (Groups and rights page) following the side menu blocks; keys (stored rights) are unchanged.
     */
    public const AFFICHAGE = [
        'Parc' => [
            'utilisateurs' => ['Utilisateurs', 'fa-users', ['global.utilisateurs']],
            'ordinateurs' => ['Ordinateurs', 'fa-laptop', ['global.ordinateurs']],
            'organisation' => ['Organisation', 'fa-sitemap', ['global.services', 'global.lieux', 'global.reseaux']],
            'import' => ['Import AD', 'fa-file-import', ['import.ad']],
        ],
        'Ressources attribuées' => [
            'imprimantes' => ['Imprimantes', 'fa-print', ['imprimantes.attribution', 'imprimantes.gestion', 'imprimantes.modeles']],
            'partages' => ['Partages', 'fa-folder-open', ['partages.attribution', 'partages.gestion', 'global.serveurs']],
            'applications' => ['Applications', 'fa-table-cells-large', ['applications.attribution', 'applications.gestion']],
            'bureau' => ['Bureau', 'fa-palette', ['bureau.attribution', 'bureau.reglages']],
            'tse' => ['Accès TSE', 'fa-display', ['tse.attribution', 'tse.gestion']],
        ],
        'Accès et sécurité' => [
            'vpn' => ['VPN', 'fa-shield-halved', ['vpn.gestion']],
            'tokens' => ['Tokens', 'fa-key', ['tokens.attribution', 'tokens.gestion']],
            'certificats' => ['Certificats', 'fa-certificate', ['certificats.navigateur', 'certificats.ssh']],
        ],
        'Distribution des postes' => [
            'debs' => ['Dépôts et paquets', 'fa-box-open', ['global.os', 'debs.paquets', 'debs.depots', 'debs.client']],
        ],
        'Administration' => [
            'administration' => ['Cerebro', 'fa-user-shield', ['acces.comptes', 'acces.groupes', 'certificats.serveur', 'global.statut', 'global.journal']],
        ],
    ];

    /**
     * Routes en GET qui modifient quelque chose ou n'affichent qu'un formulaire de modification :
     * elles demandent le droit de modification (toute requête autre que GET/HEAD aussi).
     */
    private const ROUTES_MODIFICATION = '/(_new|_edit|_edit_user|_newpilote|_delete|_clear|_clean|_clean_preview|_management|_removal_ack|_to_comp_edit|_to_printer_new|_to_printer_edit)$|^(import|app_default_conf|vpn_proxy)$/';

    /**
     * Côté navigateur (JavaScript) : chemins des pages de modification, pour masquer les liens
     * des outils en consultation seule. Les formulaires POST sont masqués de toute façon.
     */
    public const CHEMINS_MODIFICATION_JS = '/(new|edit|to_printer|computer_to_printer|nettoyage|clear|maj_proxy)/?$|/utilisateur/\d+/?$|/modele/[^/]+/?$|/management/?$|^/admin/import$|^/admin/default/conf$';

    /** Outil (« rubrique.page ») correspondant à un chemin d'URL, null si aucun. */
    public static function pourChemin(string $chemin): ?string
    {
        foreach (self::RUBRIQUES as $rubrique => [, , $pages]) {
            foreach ($pages as $page => [, , $motifs]) {
                foreach ($motifs as $motif) {
                    if (preg_match($motif, $chemin)) {
                        return $rubrique . '.' . $page;
                    }
                }
            }
        }

        return null;
    }

    /** La requête demande-t-elle le droit de modification (sinon la consultation suffit) ? */
    public static function modificationRequise(Request $request): bool
    {
        if (!in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
            return true;
        }

        return (bool) preg_match(self::ROUTES_MODIFICATION, (string) $request->attributes->get('_route'));
    }

    /** Toutes les clés d'outils (« rubrique.page »), dans l'ordre du menu. @return string[] */
    public static function cles(): array
    {
        $cles = [];
        foreach (self::RUBRIQUES as $rubrique => [, , $pages]) {
            foreach (array_keys($pages) as $page) {
                $cles[] = $rubrique . '.' . $page;
            }
        }

        return $cles;
    }

    /** @return string[] clés des rubriques */
    public static function rubriques(): array
    {
        return array_keys(self::RUBRIQUES);
    }

    public static function estRubrique(string $cle): bool
    {
        return isset(self::RUBRIQUES[$cle]);
    }

    /** Clés des pages d'une rubrique. @return string[] */
    public static function pagesDe(string $rubrique): array
    {
        return array_map(static fn ($p) => $rubrique . '.' . $p, array_keys(self::RUBRIQUES[$rubrique][2] ?? []));
    }

    public static function rubriqueDe(string $cle): string
    {
        return explode('.', $cle, 2)[0];
    }

    /** Nom de champ de formulaire d'un outil (le point n'y est pas autorisé) : imprimantes__modeles */
    public static function champ(string $cle): string
    {
        return str_replace('.', '__', $cle);
    }

    /** Libellé d'une page (« Modèles (et pilotes) ») ou d'une rubrique (« Imprimantes »). */
    public static function libelle(string $cle): string
    {
        if (isset(self::RUBRIQUES[$cle])) {
            return self::RUBRIQUES[$cle][0];
        }
        [$rubrique, $page] = array_pad(explode('.', $cle, 2), 2, '');

        return self::RUBRIQUES[$rubrique][2][$page][0] ?? $cle;
    }

    /** Libellé complet, selon la présentation du menu : « Imprimantes › Modèles (et pilotes) », « Utilisateurs ». */
    public static function libelleComplet(string $cle): string
    {
        if (isset(self::RUBRIQUES[$cle])) {
            return self::RUBRIQUES[$cle][0];
        }
        $section = self::sectionDe($cle);
        if ($section === null) {
            return self::libelle(self::rubriqueDe($cle)) . ' › ' . self::libelle($cle);
        }

        return count($section['pages']) > 1 ? $section['libelle'] . ' › ' . self::libelle($cle) : self::libelle($cle);
    }

    /**
     * Sections de la page « Groupes et droits », dans l'ordre du menu.
     * @return list<array{cle: string, bloc: string, libelle: string, icone: string, pages: list<string>}>
     */
    public static function sections(): array
    {
        $sections = [];
        foreach (self::AFFICHAGE as $bloc => $liste) {
            foreach ($liste as $cle => [$libelle, $icone, $pages]) {
                $sections[] = ['cle' => $cle, 'bloc' => $bloc, 'libelle' => $libelle, 'icone' => $icone, 'pages' => $pages];
            }
        }

        return $sections;
    }

    /** Section de présentation d'une page (« rubrique.page »), ou null. */
    public static function sectionDe(string $cle): ?array
    {
        foreach (self::sections() as $section) {
            if (in_array($cle, $section['pages'], true)) {
                return $section;
            }
        }

        return null;
    }

    public static function icone(string $cle): string
    {
        if (isset(self::RUBRIQUES[$cle])) {
            return self::RUBRIQUES[$cle][1];
        }
        [$rubrique, $page] = array_pad(explode('.', $cle, 2), 2, '');

        return self::RUBRIQUES[$rubrique][2][$page][1] ?? 'fa-cube';
    }

    /**
     * Motifs de chemins de chaque outil, au format des expressions régulières JavaScript,
     * pour masquer côté navigateur les liens et formulaires non autorisés.
     *
     * @return array<string, string[]>
     */
    public static function motifsJs(): array
    {
        $motifs = [];
        foreach (self::RUBRIQUES as $rubrique => [, , $pages]) {
            foreach ($pages as $page => [, , $expressions]) {
                $motifs[$rubrique . '.' . $page] = array_map(static fn (string $e) => substr($e, 1, -1), $expressions);
            }
        }

        return $motifs;
    }
}
