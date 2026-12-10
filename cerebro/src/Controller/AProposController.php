<?php

namespace App\Controller;

use App\Service\CerebroVersion;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Page « À propos » : version, licence et composants tiers. Réservée aux utilisateurs connectés.
 * EN: About page: version, licence and third-party components. Signed-in users only.
 */
class AProposController extends AbstractController
{
    #[Route(path: '/a-propos', name: 'a_propos', methods: ['GET'])]
    public function index(CerebroVersion $version): Response
    {
        return $this->render('a_propos/index.html.twig', [
            'texte_licence' => $version->getTexteLicence(),
            'composants' => $version->getComposants(),
        ]);
    }

    #[Route(path: '/a-propos/LICENSE', name: 'a_propos_licence', methods: ['GET'])]
    public function licence(CerebroVersion $version): Response
    {
        $texte = $version->getTexteLicence();
        if ($texte === null) {
            throw $this->createNotFoundException('LICENSE');
        }

        return new Response($texte, 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="LICENSE"',
        ]);
    }
}
