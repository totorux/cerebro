<?php

namespace App\Controller;

use Doctrine\Persistence\ManagerRegistry;
use App\Entity\ServeursTSE;
use App\Form\ServeursTSEType;
use App\Repository\ServeursTSERepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use App\Service\ActionLogger; // Pour Log
use App\Service\AttributionUtilisateurs;

#[Route(path: '/admin/serveurs/t/s/e')]
class ServeursTSEController extends AbstractController
{
    use Traits\TraductionTrait;
    use Traits\FicheAttributionTrait;

    public function __construct(private readonly ManagerRegistry $managerRegistry)
    {
    }

    #[Route(path: '/', name: 'serveurs_t_s_e_index', methods: ['GET'])]
    public function index(ServeursTSERepository $serveursTSERepository, AttributionUtilisateurs $attribution): Response
    {
        $liste = $serveursTSERepository->findAll();

        return $this->render('serveurs_tse/index.html.twig', [
            'serveurs_t_s_es' => $liste,
            // Utilisateurs qui y ont accès (directs, par le service) / users who have access (direct, via service)
            'attributions' => $attribution->nombres($liste),
        ]);
    }

    #[Route(path: '/new', name: 'serveurs_t_s_e_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $serveursTSE = new ServeursTSE();
        $form = $this->createForm(ServeursTSEType::class, $serveursTSE);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager = $this->managerRegistry->getManager();
            $entityManager->persist($serveursTSE);
            $entityManager->flush();

            return $this->redirectToRoute('serveurs_t_s_e_index');
        }

        return $this->render('serveurs_tse/new.html.twig', [
            'serveurs_t_s_e' => $serveursTSE,
            'form' => $form->createView(),
        ]);
    }

    /** Fiche et attribution aux utilisateurs / details and user assignment */
    #[Route(path: '/{id}/fiche', name: 'serveurs_t_s_e_fiche', methods: ['GET', 'POST'])]
    public function fiche(Request $request, ServeursTSE $serveursTSE, AttributionUtilisateurs $attribution, ActionLogger $logger): Response
    {
        return $this->ficheAttribution($request, $serveursTSE, $attribution, $logger, 'serveurs_tse/fiche.html.twig', 'serveurs_t_s_e_fiche', 'Gestion des serveurs TSE', 'Serveur TSE : ' . $serveursTSE->getNomServeur());
    }

    #[Route(path: '/{id}', name: 'serveurs_t_s_e_show', methods: ['GET'])]
    public function show(ServeursTSE $serveursTSE): Response
    {
        return $this->render('serveurs_tse/show.html.twig', [
            'serveurs_t_s_e' => $serveursTSE,
        ]);
    }

    #[Route(path: '/{id}/edit', name: 'serveurs_t_s_e_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, ServeursTSE $serveursTSE): Response
    {
        $form = $this->createForm(ServeursTSEType::class, $serveursTSE);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->managerRegistry->getManager()->flush();

            return $this->redirectToRoute('serveurs_t_s_e_index');
        }

        return $this->render('serveurs_tse/edit.html.twig', [
            'serveurs_t_s_e' => $serveursTSE,
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/{id}', name: 'serveurs_t_s_e_delete', methods: ['DELETE'])]
    public function delete(Request $request, ServeursTSE $serveursTSE, ActionLogger $logger): Response
    {
        if ($this->isCsrfTokenValid('delete'.$serveursTSE->getId(), $request->request->get('_token'))) {
            // Seuls les liens vers les utilisateurs et services sont supprimés / only links are removed
            $logger->logf('Suppression', 'Gestion des serveurs TSE', 'Serveur TSE : %s - %s',
                $serveursTSE->getNomServeur(), $serveursTSE->getIPServeur());
            $entityManager = $this->managerRegistry->getManager();
            $entityManager->remove($serveursTSE);
            $entityManager->flush();
        }

        return $this->redirectToRoute('serveurs_t_s_e_index');
    }
}
