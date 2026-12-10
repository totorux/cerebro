<?php

namespace App\Controller;

use Doctrine\Persistence\ManagerRegistry;
use App\Entity\Serveurs;
use App\Form\ServeursType;
use App\Repository\ServeursRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use App\Service\ActionLogger; // Pour Log
#[Route(path: '/admin/serveurs')]
class ServeursController extends AbstractController
{
    public function __construct(private readonly ManagerRegistry $managerRegistry)
    {
    }

    #[Route(path: '/', name: 'serveurs_index', methods: ['GET'])]
    public function index(ServeursRepository $serveursRepository): Response
    {
        return $this->render('serveurs/index.html.twig', [
            'serveurs' => $serveursRepository->findAll(),
        ]);
    }

    #[Route(path: '/new', name: 'serveurs_new', methods: ['GET', 'POST'])]
    public function new(Request $request, ActionLogger $logger): Response
    {
        $serveur = new Serveurs();
        $form = $this->createForm(ServeursType::class, $serveur);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager = $this->managerRegistry->getManager();
            $entityManager->persist($serveur);
            $entityManager->flush();
            // Debut log
            $log_nom = $serveur->getNomServeur();
            $log_address = $serveur->getAdresse();
            $log_arg = $serveur->getOptionMontage();
            $logger->logf(
                'Ajout',            // action : Ajout, Modification, Suppression, Mise à jour
                'Gestion des serveurs SMB', 'Serveur : %s - %s : %s', $log_nom, $log_address, $log_arg);
            // Fin log
            return $this->redirectToRoute('serveurs_index');
        }

        return $this->render('serveurs/new.html.twig', [
            'serveur' => $serveur,
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/{id}', name: 'serveurs_show', methods: ['GET'])]
    public function show(Serveurs $serveur): Response
    {
        return $this->render('serveurs/show.html.twig', [
            'serveur' => $serveur,
        ]);
    }

    #[Route(path: '/{id}/edit', name: 'serveurs_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Serveurs $serveur, ActionLogger $logger): Response
    {
        $form = $this->createForm(ServeursType::class, $serveur);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->managerRegistry->getManager()->flush();
            // Debut log
            $log_nom = $serveur->getNomServeur();
            $log_address = $serveur->getAdresse();
            $log_arg = $serveur->getOptionMontage();
            $logger->logf(
                'Modification',            // action : Ajout, Modification, Suppression, Mise à jour
                'Gestion des serveurs SMB', 'Serveur : %s - %s : %s', $log_nom, $log_address, $log_arg);
            // Fin log
            return $this->redirectToRoute('serveurs_index', [
                'id' => $serveur->getId(),
            ]);
        }
        return $this->render('serveurs/edit.html.twig', [
            'serveur' => $serveur,
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/{id}', name: 'serveurs_delete', methods: ['DELETE'])]
    public function delete(Request $request, Serveurs $serveur, ActionLogger $logger): Response
    {
        if ($this->isCsrfTokenValid('delete'.$serveur->getId(), $request->request->get('_token'))) {
            $entityManager = $this->managerRegistry->getManager();
            // Debut log
            $log_nom = $serveur->getNomServeur();
            $log_address = $serveur->getAdresse();
            $log_arg = $serveur->getOptionMontage();
            $logger->logf(
                'Suppression',            // action : Ajout, Modification, Suppression, Mise à jour
                'Gestion des serveurs SMB', 'Serveur : %s - %s : %s', $log_nom, $log_address, $log_arg);
            // Fin log
            $entityManager->remove($serveur);
            $entityManager->flush();
        }

        return $this->redirectToRoute('serveurs_index');
    }
}
