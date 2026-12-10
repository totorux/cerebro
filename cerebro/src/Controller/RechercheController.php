<?php

namespace App\Controller;

use App\Service\RechercheGlobaleService;
use App\Twig\MenuExtension;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Recherche globale (barre de recherche du bandeau).
 */
class RechercheController extends AbstractController
{
    use \App\Controller\Traits\TraductionTrait;

    /** Nombre de résultats par catégorie sur la page complète. */
    private const LIMITE_PAGE = 50;

    /** Nombre de résultats par catégorie dans les suggestions. */
    private const LIMITE_SUGGESTIONS = 4;

    private $recherche;
    private $menus;

    public function __construct(RechercheGlobaleService $recherche, MenuExtension $menus)
    {
        $this->recherche = $recherche;
        $this->menus = $menus;
    }

    /**
     * Ancienne URL publique : redirige vers la page protégée.
     */
    #[Route(path: '/recherche', name: 'recherche', methods: ['GET'])]
    public function index(Request $request): Response
    {
        return $this->redirectToRoute('recherche_globale', ['q' => $request->query->get('q', '')]);
    }

    /**
     * Compatibilité avec l'ancien formulaire (POST champ « recherche »).
     */
    #[Route(path: '/admin/recherche', name: 'recherche_val', methods: ['POST'])]
    public function rechercherPost(Request $request): Response
    {
        return $this->redirectToRoute('recherche_globale', [
            'q' => (string) $request->request->get('recherche', ''),
        ]);
    }

    /**
     * Page de résultats.
     */
    #[Route(path: '/admin/recherche', name: 'recherche_globale', methods: ['GET'])]
    public function rechercher(Request $request): Response
    {
        $q = trim((string) $request->query->get('q', ''));
        $categorie = (string) $request->query->get('c', '');
        $menusMasques = $this->menus->getMenusMasques();
        $categories = $this->recherche->getListeCategories($menusMasques);

        if (!isset($categories[$categorie])) {
            $categorie = '';
        }

        // Compteurs sur toutes les catégories (pour les filtres), puis filtrage éventuel
        $resultat = $this->recherche->rechercher($q, self::LIMITE_PAGE, null, $menusMasques);
        $groupes = $resultat['groupes'];
        if ($categorie !== '') {
            $groupes = array_intersect_key($groupes, [$categorie => true]);
        }

        // Un seul résultat sur une recherche précise : on ouvre directement la fiche
        if ($request->query->getBoolean('direct') && $resultat['total'] === 1) {
            $groupe = reset($resultat['groupes']);
            if ($groupe['resultats'][0]['url']) {
                return $this->redirect($groupe['resultats'][0]['url']);
            }
        }

        return $this->render('recherche/index.html.twig', [
            'recherche' => $q,
            'mots' => $resultat['mots'],
            'total' => $resultat['total'],
            'tous_groupes' => $resultat['groupes'],
            'groupes' => $groupes,
            'categorie' => $categorie,
            'categories' => $categories,
            'trop_court' => $q !== '' && mb_strlen(implode('', $resultat['mots'])) < RechercheGlobaleService::LONGUEUR_MIN,
            'limite' => self::LIMITE_PAGE,
        ]);
    }

    /**
     * Suggestions pour l'autocomplétion de la barre de recherche.
     */
    #[Route(path: '/admin/recherche/suggestions', name: 'recherche_suggestions', methods: ['GET'])]
    public function suggestions(Request $request): JsonResponse
    {
        $q = trim((string) $request->query->get('q', ''));
        $resultat = $this->recherche->rechercher($q, self::LIMITE_SUGGESTIONS, null, $this->menus->getMenusMasques());

        $groupes = [];
        foreach ($resultat['groupes'] as $groupe) {
            $items = [];
            foreach ($groupe['resultats'] as $r) {
                $items[] = [
                    'titre' => $r['titre'],
                    'details' => implode(' · ', $r['details']),
                    'url' => $r['url'],
                ];
            }
            $groupes[] = [
                'cle' => $groupe['cle'],
                'libelle' => $this->t($groupe['libelle']),
                'icone' => $groupe['icone'],
                'total' => $groupe['total'],
                'resultats' => $items,
                'plus' => $groupe['total'] > count($items)
                    ? $this->generateUrl('recherche_globale', ['q' => $q, 'c' => $groupe['cle']])
                    : null,
            ];
        }

        return new JsonResponse([
            'q' => $q,
            'mots' => $resultat['mots'],
            'total' => $resultat['total'],
            'groupes' => $groupes,
            'tout' => $this->generateUrl('recherche_globale', ['q' => $q]),
        ]);
    }
}
