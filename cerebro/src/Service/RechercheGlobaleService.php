<?php

namespace App\Service;

use App\Entity\Applications;
use App\Entity\Certificate;
use App\Entity\Debs;
use App\Entity\DesktopConf;
use App\Entity\ImprimantesModeles;
use App\Entity\Ipsite;
use App\Entity\OfficePlace;
use App\Entity\Ordinateur;
use App\Entity\OS;
use App\Entity\Partages;
use App\Entity\Printer;
use App\Entity\Serveurs;
use App\Entity\ServeursTSE;
use App\Entity\Services;
use App\Entity\Sshkey;
use App\Entity\Token;
use App\Entity\Utilisateurs;
use App\Entity\Vpn;
use App\Security\Outils;
use App\Security\OutilVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Recherche globale sur l'ensemble des données de Cerebro.
 *
 * - Recherche partielle (« contient »), insensible à la casse.
 * - Plusieurs mots : chaque mot doit être trouvé dans au moins un des champs
 *   (ex. « dupont compta » trouve l'utilisateur Dupont du service Compta).
 * - Les résultats sont triés par pertinence (égalité > commence par > contient).
 * - Les catégories dont la section de menu est masquée (page « Statut de Cerebro »)
 *   ne sont pas interrogées.
 *
 * Pour ajouter une catégorie : compléter getCategories().
 */
class RechercheGlobaleService
{
    /** Longueur minimale (en caractères) d'une recherche. */
    public const LONGUEUR_MIN = 2;

    /** Nombre maximum de mots pris en compte. */
    private const MOTS_MAX = 5;

    /** Nombre maximum d'éléments examinés par catégorie (au-delà : « 500+ »). */
    public const CANDIDATS_MAX = 500;

    private $em;
    private $router;

    /** @var array<string, array>|null catégories autorisées pour l'utilisateur connecté */
    private ?array $categories = null;

    public function __construct(EntityManagerInterface $em, UrlGeneratorInterface $router, private readonly ?Security $security = null)
    {
        $this->em = $em;
        $this->router = $router;
    }

    /**
     * Catégories que l'utilisateur connecté peut consulter (droits par outil). En consultation
     * seule, les résultats mènent à la fiche (_show) plutôt qu'au formulaire de modification.
     */
    private function getCategories(): array
    {
        if ($this->categories !== null) {
            return $this->categories;
        }
        $this->categories = [];
        foreach ($this->getToutesCategories() as $cle => $def) {
            $outil = Outils::pourChemin($this->genererUrl($def['index']) ?? '');
            if ($outil !== null && $this->security !== null) {
                if (!$this->security->isGranted(OutilVoter::LECTURE, $outil)) {
                    continue;
                }
                if (!$this->security->isGranted(OutilVoter::MODIFICATION, $outil)) {
                    $show = preg_replace('/_edit$/', '_show', $def['route']);
                    $def['route'] = $this->router instanceof RouterInterface && $this->router->getRouteCollection()->get($show) ? $show : $def['index'];
                }
            }
            $this->categories[$cle] = $def;
        }

        return $this->categories;
    }

    /**
     * Définition des catégories interrogées.
     *
     *  - entity   : classe Doctrine
     *  - joins    : alias => chemin de la jointure (LEFT JOIN)
     *  - fields   : champs DQL sur lesquels porte la recherche (le 1er est le champ principal)
     *  - select   : alias de sortie => expression DQL
     *  - titre    : alias utilisé comme titre ; sousTitre : alias affichés en dessous
     *  - route    : route « edit » ouverte au clic sur un résultat (paramètre id)
     *  - menu     : clé de ServeurStatut::MENUS (null = toujours visible)
     */
    private function getToutesCategories(): array
    {
        return [
            'utilisateurs' => [
                'libelle' => 'Utilisateurs', 'icone' => 'fa-user', 'menu' => null,
                'entity' => Utilisateurs::class,
                'joins' => ['s' => 'e.Service'],
                'fields' => ['e.Login', 'e.Nom', 'e.IP_OVPN', 'e.IP_WGGSM', 'e.IP_WGPC', 's.Nom'],
                'select' => ['login' => 'e.Login', 'nom' => 'e.Nom', 'ovpn' => 'e.IP_OVPN', 'wggsm' => 'e.IP_WGGSM', 'wgpc' => 'e.IP_WGPC', 'service' => 's.Nom'],
                'titre' => ['login', 'nom'], 'sousTitre' => ['service', 'ovpn', 'wggsm', 'wgpc'],
                'route' => 'utilisateurs_edit', 'index' => 'utilisateurs_index',
            ],
            'ordinateurs' => [
                'libelle' => 'Ordinateurs', 'icone' => 'fa-laptop', 'menu' => null,
                'entity' => Ordinateur::class,
                'joins' => ['s' => 'e.Service', 'o' => 'e.Office', 'u' => 'e.Utilisateurs'],
                'fields' => ['e.Nom', 'e.numS', 'e.IpAdress', 's.Nom', 'o.Name', 'u.Login', 'u.Nom'],
                'select' => ['nom' => 'e.Nom', 'num' => 'e.numS', 'ip' => 'e.IpAdress', 'service' => 's.Nom', 'site' => 'o.Name', 'utilisateur' => 'u.Login'],
                'titre' => ['nom', 'num'], 'sousTitre' => ['ip', 'service', 'site', 'utilisateur'],
                'route' => 'ordinateur_edit', 'index' => 'ordinateur_index',
            ],
            'services' => [
                'libelle' => 'Services', 'icone' => 'fa-users', 'menu' => null,
                'entity' => Services::class,
                'joins' => [],
                'fields' => ['e.Nom'],
                'select' => ['nom' => 'e.Nom'],
                'titre' => ['nom'], 'sousTitre' => [],
                'route' => 'services_edit', 'index' => 'services_index',
            ],
            'sites' => [
                'libelle' => 'Sites', 'icone' => 'fa-building', 'menu' => null,
                'entity' => OfficePlace::class,
                'joins' => [],
                'fields' => ['e.Name', 'e.Address'],
                'select' => ['nom' => 'e.Name', 'adresse' => 'e.Address'],
                'titre' => ['nom'], 'sousTitre' => ['adresse'],
                'route' => 'app_office_place_edit', 'index' => 'app_office_place_index',
            ],
            'printers' => [
                'libelle' => 'Imprimantes', 'icone' => 'fa-print', 'menu' => 'imprimantes',
                'entity' => Printer::class,
                'joins' => ['o' => 'e.Office', 'm' => 'e.Model'],
                'fields' => ['e.Name', 'e.InventoryNumber', 'e.IpAddress', 'o.Name', 'm.Nom', 'm.Ref'],
                'select' => ['nom' => 'e.Name', 'num' => 'e.InventoryNumber', 'ip' => 'e.IpAddress', 'site' => 'o.Name', 'modele' => 'm.Nom'],
                'titre' => ['nom', 'num'], 'sousTitre' => ['ip', 'site', 'modele'],
                'route' => 'app_printer_edit', 'index' => 'app_printer_index',
            ],
            'modeles' => [
                'libelle' => "Modèles d'imprimantes", 'icone' => 'fa-tags', 'menu' => 'imprimantes',
                'entity' => ImprimantesModeles::class,
                'joins' => [],
                'fields' => ['e.Nom', 'e.Ref'],
                'select' => ['nom' => 'e.Nom', 'ref' => 'e.Ref'],
                'titre' => ['nom'], 'sousTitre' => ['ref'],
                'route' => 'imprimantes_modeles_edit', 'index' => 'imprimantes_modeles_index',
            ],
            'partages' => [
                'libelle' => 'Partages', 'icone' => 'fa-folder', 'menu' => 'partages',
                'entity' => Partages::class,
                'joins' => ['sv' => 'e.Serveur', 's' => 'e.IdService'],
                'fields' => ['e.NomPartage', 'sv.NomServeur', 'sv.Adresse', 's.Nom'],
                'select' => ['nom' => 'e.NomPartage', 'serveur' => 'sv.NomServeur', 'service' => 's.Nom'],
                'titre' => ['nom'], 'sousTitre' => ['serveur', 'service'],
                'route' => 'partages_edit', 'index' => 'partages_index',
            ],
            'serveurs' => [
                'libelle' => 'Serveurs de partages', 'icone' => 'fa-hdd', 'menu' => null,
                'entity' => Serveurs::class,
                'joins' => [],
                'fields' => ['e.NomServeur', 'e.Adresse'],
                'select' => ['nom' => 'e.NomServeur', 'adresse' => 'e.Adresse'],
                'titre' => ['nom'], 'sousTitre' => ['adresse'],
                'route' => 'serveurs_edit', 'index' => 'serveurs_index',
            ],
            'vpn' => [
                'libelle' => 'VPN', 'icone' => 'fa-network-wired', 'menu' => 'vpn',
                'entity' => Vpn::class,
                'joins' => ['u' => 'e.IdUtilisateurs'],
                'fields' => ['u.Login', 'u.Nom', 'u.IP_OVPN', 'u.IP_WGGSM', 'u.IP_WGPC', 'e.commentaires'],
                'select' => ['login' => 'u.Login', 'nom' => 'u.Nom', 'commentaire' => 'e.commentaires', 'ovpn' => 'u.IP_OVPN', 'wgpc' => 'u.IP_WGPC'],
                'titre' => ['login', 'nom'], 'sousTitre' => ['ovpn', 'wgpc', 'commentaire'],
                'route' => 'vpn_edit', 'index' => 'vpn_index',
            ],
            'tse' => [
                'libelle' => 'Serveurs TSE', 'icone' => 'fa-desktop', 'menu' => 'tse',
                'entity' => ServeursTSE::class,
                'joins' => [],
                'fields' => ['e.NomServeur', 'e.IPServeur'],
                'select' => ['nom' => 'e.NomServeur', 'ip' => 'e.IPServeur'],
                'titre' => ['nom'], 'sousTitre' => ['ip'],
                'route' => 'serveurs_t_s_e_edit', 'index' => 'serveurs_t_s_e_index',
            ],
            'applications' => [
                'libelle' => 'Applications', 'icone' => 'fa-newspaper', 'menu' => 'applications',
                'entity' => Applications::class,
                'joins' => [],
                'fields' => ['e.Nom', 'e.Descriptions', 'e.Scripts'],
                'select' => ['nom' => 'e.Nom', 'description' => 'e.Descriptions'],
                'titre' => ['nom'], 'sousTitre' => ['description'],
                'route' => 'applications_edit', 'index' => 'applications_index',
            ],
            'tokens' => [
                'libelle' => 'Tokens', 'icone' => 'fa-key', 'menu' => 'tokens',
                'entity' => Token::class,
                'joins' => [],
                'fields' => ['e.numSerie', 'e.model'],
                'select' => ['num' => 'e.numSerie', 'modele' => 'e.model'],
                'titre' => ['num'], 'sousTitre' => ['modele'],
                'route' => 'token_edit', 'index' => 'token_index',
            ],
            'certificats' => [
                'libelle' => 'Certificats', 'icone' => 'fa-certificate', 'menu' => 'certificats',
                'entity' => Certificate::class,
                'joins' => [],
                'fields' => ['e.Nom', 'e.Fichier'],
                'select' => ['nom' => 'e.Nom', 'fichier' => 'e.Fichier'],
                'titre' => ['nom'], 'sousTitre' => ['fichier'],
                'route' => 'certificate_edit', 'index' => 'certificate_index',
            ],
            'sshkeys' => [
                'libelle' => 'Clés SSH', 'icone' => 'fa-lock', 'menu' => 'certificats',
                'entity' => Sshkey::class,
                'joins' => [],
                'fields' => ['e.Name'],
                'select' => ['nom' => 'e.Name'],
                'titre' => ['nom'], 'sousTitre' => [],
                'route' => 'app_sshkey_edit', 'index' => 'app_sshkey_index',
            ],
            'bureaux' => [
                'libelle' => 'Configurations bureau', 'icone' => 'fa-window-restore', 'menu' => 'bureau',
                'entity' => DesktopConf::class,
                'joins' => ['os' => 'e.Os'],
                'fields' => ['e.Name', 'e.Script', 'os.System'],
                'select' => ['nom' => 'e.Name', 'os' => 'os.System'],
                'titre' => ['nom'], 'sousTitre' => ['os'],
                'route' => 'app_desktop_conf_edit', 'index' => 'app_desktop_conf_index',
            ],
            'debs' => [
                'libelle' => 'Paquets deb', 'icone' => 'fa-box', 'menu' => 'debs',
                'entity' => Debs::class,
                'joins' => ['os' => 'e.System'],
                'fields' => ['e.Name', 'e.File', 'e.Version'],
                'select' => ['nom' => 'e.Name', 'version' => 'e.Version', 'fichier' => 'e.File', 'os' => 'os.System'],
                'titre' => ['nom', 'version'], 'sousTitre' => ['fichier', 'os'],
                'route' => 'app_debs_edit', 'index' => 'app_debs_index',
            ],
            'os' => [
                'libelle' => "Systèmes d'exploitation", 'icone' => 'fa-compact-disc', 'menu' => null,
                'entity' => OS::class,
                'joins' => [],
                'fields' => ['e.System'],
                'select' => ['nom' => 'e.System'],
                'titre' => ['nom'], 'sousTitre' => [],
                'route' => 'o_s_edit', 'index' => 'o_s_index',
            ],
            'ipsites' => [
                'libelle' => 'IP des sites', 'icone' => 'fa-map-marker-alt', 'menu' => null,
                'entity' => Ipsite::class,
                'joins' => [],
                'fields' => ['e.IniSite', 'e.IpSite'],
                'select' => ['nom' => 'e.IniSite', 'ip' => 'e.IpSite'],
                'titre' => ['nom'], 'sousTitre' => ['ip'],
                'route' => 'ipsite_edit', 'index' => 'ipsite_index',
            ],
        ];
    }

    /**
     * Liste des catégories (clé => libellé, icône) pour les filtres de l'interface.
     */
    public function getListeCategories(array $menusMasques = []): array
    {
        $liste = [];
        foreach ($this->getCategories() as $cle => $def) {
            if ($def['menu'] !== null && in_array($def['menu'], $menusMasques, true)) {
                continue;
            }
            $liste[$cle] = ['libelle' => $def['libelle'], 'icone' => $def['icone']];
        }

        return $liste;
    }

    /**
     * Découpe la saisie en mots (les guillemets permettent de grouper : "mon partage").
     *
     * @return string[]
     */
    public function decouperMots(string $recherche): array
    {
        $recherche = trim(preg_replace('/\s+/u', ' ', $recherche));
        if ($recherche === '') {
            return [];
        }

        preg_match_all('/"([^"]+)"|(\S+)/u', $recherche, $m, PREG_SET_ORDER);
        $mots = [];
        foreach ($m as $match) {
            $mot = trim(isset($match[2]) && $match[2] !== '' ? $match[2] : $match[1]);
            if ($mot !== '' && !in_array(mb_strtolower($mot), array_map('mb_strtolower', $mots), true)) {
                $mots[] = $mot;
            }
        }

        return array_slice($mots, 0, self::MOTS_MAX);
    }

    /**
     * Lance la recherche.
     *
     * @param string      $recherche     texte saisi
     * @param int         $limite        nombre max de résultats par catégorie
     * @param string|null $categorie     limiter à une seule catégorie
     * @param string[]    $menusMasques  sections de menu masquées
     *
     * @return array [
     *   'mots' => string[],
     *   'total' => int,
     *   'groupes' => [cle => ['cle','libelle','icone','total','resultats' => [...], 'index' => url]]
     * ]
     */
    public function rechercher(string $recherche, int $limite = 50, ?string $categorie = null, array $menusMasques = []): array
    {
        $mots = $this->decouperMots($recherche);
        $resultat = ['mots' => $mots, 'total' => 0, 'groupes' => []];

        if (mb_strlen(implode('', $mots)) < self::LONGUEUR_MIN) {
            return $resultat;
        }

        foreach ($this->getCategories() as $cle => $def) {
            if ($categorie !== null && $categorie !== '' && $categorie !== $cle) {
                continue;
            }
            if ($def['menu'] !== null && in_array($def['menu'], $menusMasques, true)) {
                continue;
            }

            try {
                $trouve = $this->interroger($def, $mots);
            } catch (\Throwable $e) {
                // Une table absente ou une migration non jouée ne doit pas casser toute la recherche
                continue;
            }
            if (!$trouve['total']) {
                continue;
            }

            $resultats = $this->formater($def, $trouve['lignes'], $mots);
            $total = $trouve['total'];

            $resultat['groupes'][$cle] = [
                'cle' => $cle,
                'libelle' => $def['libelle'],
                'icone' => $def['icone'],
                'total' => $total,
                'limite_atteinte' => $total >= self::CANDIDATS_MAX,
                'resultats' => array_slice($resultats, 0, $limite),
                'index' => $this->genererUrl($def['index']),
            ];
            $resultat['total'] += $total;
        }

        // Les catégories contenant les meilleures correspondances passent en premier
        uasort($resultat['groupes'], function ($a, $b) {
            $sa = $a['resultats'][0]['score'];
            $sb = $b['resultats'][0]['score'];
            return $sb <=> $sa;
        });

        return $resultat;
    }

    /**
     * Recherche en deux temps :
     *  1. ids des éléments pour lesquels CHAQUE mot apparaît dans au moins un champ
     *     (un sous-select par mot : « dupont informatique » trouve un utilisateur
     *     dont un des services est Informatique, même s'il en a plusieurs) ;
     *  2. lecture des valeurs à afficher pour ces ids (toutes les valeurs liées,
     *     pas seulement celles qui ont correspondu).
     *
     * @return array ['total' => int, 'lignes' => array]
     */
    private function interroger(array $def, array $mots): array
    {
        $qb = $this->em->createQueryBuilder()
            ->select('e.id')
            ->from($def['entity'], 'e');

        foreach ($mots as $i => $mot) {
            $sq = $this->em->createQueryBuilder()
                ->select('e' . $i . '.id')
                ->from($def['entity'], 'e' . $i);
            foreach ($def['joins'] as $alias => $chemin) {
                $sq->leftJoin($this->suffixer($chemin, $i), $alias . $i);
            }
            $ou = $sq->expr()->orX();
            foreach ($def['fields'] as $champ) {
                $ou->add('LOWER(' . $this->suffixer($champ, $i) . ') LIKE :m' . $i . " ESCAPE '!'");
            }
            $sq->where($ou);

            $qb->andWhere($qb->expr()->in('e.id', $sq->getDQL()))
               ->setParameter('m' . $i, '%' . $this->echapperLike(mb_strtolower($mot)) . '%');
        }

        $ids = array_column($qb->setMaxResults(self::CANDIDATS_MAX)->getQuery()->getScalarResult(), 'id');
        if (!$ids) {
            return ['total' => 0, 'lignes' => []];
        }

        $details = $this->em->createQueryBuilder()
            ->from($def['entity'], 'e')
            ->select('e.id AS id')
            ->where('e.id IN (:ids)')
            ->setParameter('ids', $ids);
        foreach ($def['joins'] as $alias => $chemin) {
            $details->leftJoin($chemin, $alias);
        }
        foreach ($def['select'] as $alias => $expr) {
            $details->addSelect($expr . ' AS ' . $alias);
        }

        return ['total' => count($ids), 'lignes' => $details->getQuery()->getArrayResult()];
    }

    /**
     * « s.Nom » => « s0.Nom » : alias propres à chaque sous-requête.
     */
    private function suffixer(string $expr, int $i): string
    {
        $pos = strpos($expr, '.');

        return substr($expr, 0, $pos) . $i . substr($expr, $pos);
    }

    /**
     * Regroupe les lignes par id, calcule le score et prépare l'affichage.
     */
    private function formater(array $def, array $lignes, array $mots): array
    {
        $parId = [];
        foreach ($lignes as $ligne) {
            $id = $ligne['id'];
            if (!isset($parId[$id])) {
                $parId[$id] = ['id' => $id, 'valeurs' => []];
            }
            foreach ($def['select'] as $alias => $expr) {
                $v = isset($ligne[$alias]) ? $ligne[$alias] : null;
                if ($v instanceof \DateTimeInterface) {
                    $v = $v->format('d/m/Y');
                }
                if ($v === null || $v === '' || is_bool($v)) {
                    continue;
                }
                $v = (string) $v;
                if (!isset($parId[$id]['valeurs'][$alias]) || !in_array($v, $parId[$id]['valeurs'][$alias], true)) {
                    $parId[$id]['valeurs'][$alias][] = $v;
                }
            }
        }

        $resultats = [];
        foreach ($parId as $id => $item) {
            $valeurs = $item['valeurs'];

            $titre = [];
            foreach ($def['titre'] as $alias) {
                if (!empty($valeurs[$alias])) {
                    $titre[] = implode(', ', $valeurs[$alias]);
                }
            }
            $details = [];
            foreach ($def['sousTitre'] as $alias) {
                if (!empty($valeurs[$alias])) {
                    $txt = implode(', ', array_slice($valeurs[$alias], 0, 4));
                    if (count($valeurs[$alias]) > 4) {
                        $txt .= '…';
                    }
                    $details[] = mb_strimwidth($txt, 0, 120, '…');
                }
            }

            $resultats[] = [
                'id' => $id,
                'titre' => $titre ? implode(' — ', $titre) : ('#' . $id),
                'details' => $details,
                'url' => $this->genererUrl($def['route'], ['id' => $id]),
                'score' => $this->score($valeurs, $def, $mots),
            ];
        }

        usort($resultats, function ($a, $b) {
            return [$b['score'], $a['titre']] <=> [$a['score'], $b['titre']];
        });

        return $resultats;
    }

    /**
     * Pertinence : correspondance exacte > début de mot > contient,
     * avec un bonus quand c'est le champ principal (titre) qui correspond.
     */
    private function score(array $valeurs, array $def, array $mots): int
    {
        $score = 0;
        foreach ($mots as $mot) {
            $mot = mb_strtolower($mot);
            $meilleur = 0;
            foreach ($valeurs as $alias => $liste) {
                $poids = in_array($alias, $def['titre'], true) ? 2 : 1;
                foreach ($liste as $v) {
                    $v = mb_strtolower($v);
                    if ($v === $mot) {
                        $s = 100;
                    } elseif (mb_strpos($v, $mot) === 0) {
                        $s = 60;
                    } elseif (preg_match('/[\s\-_.\/\\\\@]' . preg_quote($mot, '/') . '/u', $v)) {
                        $s = 40;
                    } elseif (mb_strpos($v, $mot) !== false) {
                        $s = 20;
                    } else {
                        $s = 0;
                    }
                    $meilleur = max($meilleur, $s * $poids);
                }
            }
            // Mot trouvé dans un champ non affiché (adresse du serveur, script…)
            $score += max($meilleur, 10);
        }

        return $score;
    }

    private function echapperLike(string $valeur): string
    {
        // Caractère d'échappement « ! » (déclaré dans la requête) : portable MySQL / PostgreSQL / SQLite
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $valeur);
    }

    private function genererUrl(string $route, array $params = []): ?string
    {
        try {
            return $this->router->generate($route, $params);
        } catch (\Throwable $e) {
            return null;
        }
    }
}
