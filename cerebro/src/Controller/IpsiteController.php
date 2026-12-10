<?php

namespace App\Controller;

use Doctrine\Persistence\ManagerRegistry;
use App\Entity\Ipsite;
use App\Form\IpsiteType;
use App\Repository\IpsiteRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use App\Service\ActionLogger; // Pour Log
#[Route(path: '/admin/ipsite')]
class IpsiteController extends AbstractController
{
    public function __construct(private readonly ManagerRegistry $managerRegistry)
    {
    }

    #[Route(path: '/', name: 'ipsite_index', methods: ['GET'])]
    public function index(IpsiteRepository $ipsiteRepository): Response
    {
        // Site du dépôt principal (REPO_MAIN_SITE du .env) / Main repository site (REPO_MAIN_SITE in the .env)
        $principal = $this->managerRegistry->getRepository(IpSite::class)->findOneBy(array('IniSite' => $this->getParameter('cerebro.site_principal')));
        $statusidPam = $principal ? $principal->getStatusID() : 1;
        return $this->render('ipsite/index.html.twig', [
            'ipsites' => $ipsiteRepository->findAll(),
            'statusidPam' => $statusidPam,
        ]);
    }

    // Ajouter ", ActionLogger $logger" pour les logs !!
    #[Route(path: '/new', name: 'ipsite_new', methods: ['GET', 'POST'])]
    public function new(Request $request, ActionLogger $logger): Response
    {
        $ipsite = new Ipsite();
        $form = $this->createForm(IpsiteType::class, $ipsite);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager = $this->managerRegistry->getManager();
            $entityManager->persist($ipsite);
            $entityManager->flush();
            
            // Debut log
            $site = $ipsite->getIniSite();
            $logger->logf(
                'Ajout',            // action : Ajout, Modification, Suppression, Mise à jour
                'Gestion des sites', 'Site : %s', $site);
            // Fin log

            // Autre cas !!

            return $this->redirectToRoute('ipsite_index');
        }

        return $this->render('ipsite/new.html.twig', [
            'ipsite' => $ipsite,
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/{id}', name: 'ipsite_show', methods: ['GET'])]
    public function show(Ipsite $ipsite): Response
    {
        return $this->render('ipsite/show.html.twig', [
            'ipsite' => $ipsite,
        ]);
    }

    #[Route(path: '/{id}/edit', name: 'ipsite_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Ipsite $ipsite, ActionLogger $logger): Response
    {
        $form = $this->createForm(IpsiteType::class, $ipsite);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->managerRegistry->getManager()->flush();

            // Debut log
            $logger->logf(
                'Modification',            // action : Ajout, Modification, Suppression
                'Gestion des sites', 'Site : %s - %s', $ipsite->getIniSite(), $ipsite->getIpSite());
            // Fin log

            return $this->redirectToRoute('ipsite_index');
        }

        return $this->render('ipsite/edit.html.twig', [
            'ipsite' => $ipsite,
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/{id}', name: 'ipsite_delete', methods: ['DELETE'])]
    public function delete(Request $request, Ipsite $ipsite, ActionLogger $logger): Response
    {
        if ($this->isCsrfTokenValid('delete'.$ipsite->getId(), $request->request->get('_token'))) {
            // Debut log
            $site = $ipsite->getIniSite();
            $logger->logf(
                'Suppression',            // action : Ajout, Modification, Suppression
                'Gestion des sites', 'Site : %s', $site);
            // Fin log
            $entityManager = $this->managerRegistry->getManager();
            $entityManager->remove($ipsite);
            $entityManager->flush();
        }

        return $this->redirectToRoute('ipsite_index');
    }
}
