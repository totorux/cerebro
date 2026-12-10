<?php

namespace App\Controller;

use Doctrine\Persistence\ManagerRegistry;
use App\Entity\Partages;
use App\Form\PartagesType;
use App\Repository\PartagesRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use App\Service\ActionLogger; // Pour Log
use App\Service\AttributionUtilisateurs;
#[Route(path: '/admin/partages')]
class PartagesController extends AbstractController
{
    use Traits\TraductionTrait;
    use Traits\FicheAttributionTrait;

    public function __construct(private readonly ManagerRegistry $managerRegistry)
    {
    }

    #[Route(path: '/', name: 'partages_index', methods: ['GET'])]
    public function index(PartagesRepository $partagesRepository, AttributionUtilisateurs $attribution): Response
    {
        $liste = $partagesRepository->findAll();

        return $this->render('partages/index.html.twig', [
            'partages' => $liste,
            // Utilisateurs qui y ont accès (directs, par le service) / users who have access (direct, via service)
            'attributions' => $attribution->nombres($liste),
        ]);
    }

    #[Route(path: '/new', name: 'partages_new', methods: ['GET', 'POST'])]
    public function new(Request $request, ActionLogger $logger): Response
    {
        $partage = new Partages();
        $form = $this->createForm(PartagesType::class, $partage);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager = $this->managerRegistry->getManager();
            $entityManager->persist($partage);
            $entityManager->flush();
            // Debut log
            $log_partage_nom = $partage->getNomPartage();
            // Serveur et service peuvent être vides / may be empty
            $log_partage_serveur = $partage->getServeur()?->getNomServeur() ?? '-';
            $log_partage_services = $partage->getIdService()?->getNom() ?? '-';
            $logger->logf(
                'Ajout',            // action : Ajout, Modification, Suppression, Mise à jour
                'Gestion des partages', 'Partage : %s - %s service : %s', $log_partage_nom, $log_partage_serveur, $log_partage_services);
            // Fin log
            return $this->redirectToRoute('partages_index');
        }

        return $this->render('partages/new.html.twig', [
            'partage' => $partage,
            'form' => $form->createView(),
        ]);
    }

    /** Fiche et attribution aux utilisateurs / details and user assignment */
    #[Route(path: '/{id}/fiche', name: 'partages_fiche', methods: ['GET', 'POST'])]
    public function fiche(Request $request, Partages $partage, AttributionUtilisateurs $attribution, ActionLogger $logger): Response
    {
        return $this->ficheAttribution($request, $partage, $attribution, $logger, 'partages/fiche.html.twig', 'partages_fiche', 'Gestion des partages', 'Partage : ' . $partage->getNomPartage());
    }

    #[Route(path: '/{id}', name: 'partages_show', methods: ['GET'])]
    public function show(Partages $partage): Response
    {
        return $this->render('partages/show.html.twig', [
            'partage' => $partage,
        ]);
    }

    #[Route(path: '/{id}/edit', name: 'partages_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Partages $partage, ActionLogger $logger): Response
    {
        $form = $this->createForm(PartagesType::class, $partage);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Debut log
            $log_partage_nom = $partage->getNomPartage();
            // Serveur et service peuvent être vides / may be empty
            $log_partage_serveur = $partage->getServeur()?->getNomServeur() ?? '-';
            $log_partage_services = $partage->getIdService()?->getNom() ?? '-';
            $logger->logf(
                'Modification',            // action : Ajout, Modification, Suppression, Mise à jour
                'Gestion des partages', 'Partage : %s - %s service : %s', $log_partage_nom, $log_partage_serveur, $log_partage_services);
            // Fin log
            $this->managerRegistry->getManager()->flush();

            return $this->redirectToRoute('partages_index', [
                'id' => $partage->getId(),
            ]);
        }

        return $this->render('partages/edit.html.twig', [
            'partage' => $partage,
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/{id}', name: 'partages_delete', methods: ['DELETE'])]
    public function delete(Request $request, Partages $partage, ActionLogger $logger): Response
    {
        if ($this->isCsrfTokenValid('delete'.$partage->getId(), $request->request->get('_token'))) {
            $entityManager = $this->managerRegistry->getManager();
            $entityManager->remove($partage);
            // Debut log
            $log_partage_nom = $partage->getNomPartage();
            // Serveur et service peuvent être vides / may be empty
            $log_partage_serveur = $partage->getServeur()?->getNomServeur() ?? '-';
            $log_partage_services = $partage->getIdService()?->getNom() ?? '-';
            $logger->logf(
                'Suppression',            // action : Ajout, Modification, Suppression, Mise à jour
                'Gestion des partages', 'Partage : %s - %s service : %s', $log_partage_nom, $log_partage_serveur, $log_partage_services);
            // Fin log
            $entityManager->flush();
        }

        return $this->redirectToRoute('partages_index');
    }
}
