<?php

namespace App\Controller;

use App\Entity\Vpn;
use App\Entity\WgPartage;
use App\Service\ActionLogger;
use App\Service\WgPartageService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class WgPartageController extends AbstractController
{
    use \App\Controller\Traits\TraductionTrait;

    use \App\Controller\Traits\TraductionTrait;

    /** @var WgPartageService */
    private $partageService;

    public function __construct(WgPartageService $partageService)
    {
        $this->partageService = $partageService;
    }

    /* ------------------------------------------------------------------
     * Côté administration (même protection que le reste de /vpn)
     * ---------------------------------------------------------------- */
    /**
     * Génère un lien de partage unique pour la configuration WG GSM.
     *
     * Même préfixe que VpnController (/admin/vpn) : protégé par la règle ^/admin de security.yaml.
     */
    #[Route(path: '/admin/vpn/{id}/partage_wg_gsm', name: 'partage_wg_gsm', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function creerPartageGsm(Request $request, Vpn $vpn, ActionLogger $logger): JsonResponse
    {
        if (!$this->isCsrfTokenValid('partage_wg_gsm' . $vpn->getId(), $request->request->get('_token'))) {
            return new JsonResponse(['status' => 'error', 'message' => $this->t('Jeton CSRF invalide.')], Response::HTTP_FORBIDDEN);
        }

        $admin = $this->getUser();
        $creePar = null;
        if ($admin !== null) {
            // getUserIdentifier() depuis Symfony 5.3, getUsername() avant
            $creePar = method_exists($admin, 'getUserIdentifier') ? $admin->getUserIdentifier() : $admin->getUserIdentifier();
        }

        try {
            $resultat = $this->partageService->creer($vpn, WgPartage::TYPE_GSM, $creePar);
        } catch (\RuntimeException $e) {
            return new JsonResponse(['status' => 'error', 'message' => $this->t($e->getMessage())], Response::HTTP_BAD_REQUEST);
        }

        $url = $this->generateUrl(
            'wg_partage_afficher',
            ['token' => $resultat['token']],
            UrlGeneratorInterface::ABSOLUTE_URL
        );

        $logger->logf(
            'Création',
            'Lien de partage WG GSM', 'User : %s : nouveau lien à usage unique', $vpn->getIdUtilisateurs()->getLogin());

        return new JsonResponse([
            'status' => 'ok',
            'url' => $url,
            'creation' => $resultat['partage']->getDateCreation()->format('d/m/Y H:i'),
        ]);
    }

    /* ------------------------------------------------------------------
     * Côté public (accès anonyme, à ouvrir dans security.yaml)
     * ---------------------------------------------------------------- */
    /**
     * Consultation du lien : le premier accès affiche le QR code et désactive le lien.
     * Pas de limite de durée : seul le clic consomme le lien.
     */
    #[Route(path: '/partage/wg/{token}', name: 'wg_partage_afficher', methods: ['GET'], requirements: ['token' => '[A-Za-z0-9_-]{43}'])]
    public function afficher(Request $request, string $token, ActionLogger $logger): Response
    {
        $resultat = $this->partageService->consommer($token, $request->getClientIp());

        if ($resultat === null) {
            $response = $this->render('wg_partage/invalide.html.twig');
            $response->setStatusCode(Response::HTTP_GONE);

            return $this->durcir($response);
        }

        $logger->logf(
            'Consultation',
            'Lien de partage WG GSM', 'User : %s : lien consulté depuis %s', $resultat['partage']->getVpn()->getIdUtilisateurs()->getLogin(), $request->getClientIp());

        // Image intégrée en data URI : aucune seconde URL ne permet de la récupérer
        return $this->durcir($this->render('wg_partage/qrcode.html.twig', [
            'image' => 'data:image/png;base64,' . base64_encode($resultat['contenu']),
        ]));
    }

    private function durcir(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, private');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }
}
