<?php

namespace App\Controller;

use Doctrine\Persistence\ManagerRegistry;
use App\Entity\UtilisateursApplications;
use App\Entity\Utilisateurs;
use App\Form\UtilisateursApplicationsType;
use App\Form\UtilisateursApplicationsTypeEdit;
use App\Repository\UtilisateursRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use App\Service\ActionLogger; // Pour Log
#[Route(path: 'admin/utilisateurs-applications')]
class UtilisateursApplicationsController extends AbstractController
{
    public function __construct(private readonly ManagerRegistry $managerRegistry)
    {
    }

    #[Route(path: '/', name: 'utilisateurs_applications_index', methods: ['GET'])]
    public function index(UtilisateursRepository $utilisateursRepository): Response
    {
        // On repart de Utilisateurs (et non de UtilisateursApplications) afin
        // de conserver dans la liste les utilisateurs qui n'ont pas encore de
        // ligne d'attribution individuelle, mais qui héritent des applications
        // de leur(s) Service(s) (voir le twig).
        return $this->render('utilisateurs_applications/index.html.twig', [
            'utilisateurs' => $utilisateursRepository->findBy([], ['Login' => 'ASC']),
        ]);
    }

    #[Route(path: '/new', name: 'utilisateurs_applications_new', methods: ['GET', 'POST'])]
    public function new(Request $request, ActionLogger $logger): Response
    {
        $utilisateursApplication = new UtilisateursApplications();
        $form = $this->createForm(UtilisateursApplicationsType::class, $utilisateursApplication);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager = $this->managerRegistry->getManager();
            $entityManager->persist($utilisateursApplication);
            $entityManager->flush();

            // Debut log
            $attNames = [];
            foreach ($utilisateursApplication->getApplications() as $attr) {
                $attNames[] = $attr->getNom();
            }
            $att = implode(', ', $attNames);
            $user = $utilisateursApplication->getUtilisateur()->getLogin();
            $logger->logf(
                'Ajout',            // action : Ajout, Modification, Suppression, Mise à jour
                'Attribution des applications', 'User : %s : %s', $user, $att);
            // Fin log

            return $this->redirectToRoute('utilisateurs_applications_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('utilisateurs_applications/new.html.twig', [
            'utilisateurs_application' => $utilisateursApplication,
            'form' => $form->createView(),
        ]);
    }

    /**
     * Édition des applications individuelles d'un utilisateur, à partir de
     * son id. Si l'utilisateur n'a pas encore de ligne UtilisateursApplications,
     * elle est créée à la volée (et persistée uniquement si le formulaire est
     * validé).
     */
    #[Route(path: '/utilisateur/{id}', name: 'utilisateurs_applications_edit_user', methods: ['GET', 'POST'])]
    public function editByUser(Request $request, Utilisateurs $utilisateur, ActionLogger $logger): Response
    {
        $utilisateursApplication = $utilisateur->getUtilisateursApplications();
        $isNew = false;

        if (!$utilisateursApplication) {
            $utilisateursApplication = new UtilisateursApplications();
            $utilisateursApplication->setUtilisateur($utilisateur);
            $isNew = true;
        }

        $form = $this->createForm(UtilisateursApplicationsTypeEdit::class, $utilisateursApplication);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager = $this->managerRegistry->getManager();
            if ($isNew) {
                $entityManager->persist($utilisateursApplication);
            }
            $entityManager->flush();

            // Debut log
            $attNames = [];
            foreach ($utilisateursApplication->getApplications() as $attr) {
                $attNames[] = $attr->getNom();
            }
            $att = implode(', ', $attNames);
            $user = $utilisateursApplication->getUtilisateur()->getLogin();
            $logger->logf(
                $isNew ? 'Ajout' : 'Modification',
                'Attribution des applications', 'User : %s : %s', $user, $att);
            // Fin log

            return $this->redirectToRoute('utilisateurs_applications_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('utilisateurs_applications/edit.html.twig', [
            'utilisateurs_application' => $utilisateursApplication,
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/{id}', name: 'utilisateurs_applications_show', methods: ['GET'])]
    public function show(UtilisateursApplications $utilisateursApplication): Response
    {
        return $this->render('utilisateurs_applications/show.html.twig', [
            'utilisateurs_application' => $utilisateursApplication,
        ]);
    }

    #[Route(path: '/{id}/edit', name: 'utilisateurs_applications_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, UtilisateursApplications $utilisateursApplication, ActionLogger $logger): Response
    {
        $form = $this->createForm(UtilisateursApplicationsTypeEdit::class, $utilisateursApplication);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->managerRegistry->getManager()->flush();

            // Debut log
            $attNames = [];
            foreach ($utilisateursApplication->getApplications() as $attr) {
                $attNames[] = $attr->getNom();
            }
            $att = implode(', ', $attNames);
            $user = $utilisateursApplication->getUtilisateur()->getLogin();
            $logger->logf(
                'Modification',            // action : Ajout, Modification, Suppression
                'Attribution des applications', 'User : %s : %s', $user, $att);
            // Fin log

            return $this->redirectToRoute('utilisateurs_applications_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('utilisateurs_applications/edit.html.twig', [
            'utilisateurs_application' => $utilisateursApplication,
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/{id}', name: 'utilisateurs_applications_delete', methods: ['POST'])]
    public function delete(Request $request, UtilisateursApplications $utilisateursApplication, ActionLogger $logger): Response
    {
        if ($this->isCsrfTokenValid('delete'.$utilisateursApplication->getId(), $request->request->get('_token'))) {
            $entityManager = $this->managerRegistry->getManager();
            $entityManager->remove($utilisateursApplication);
            $entityManager->flush();
            // Debut log
            $attNames = [];
            foreach ($utilisateursApplication->getApplications() as $attr) {
                $attNames[] = $attr->getNom();
            }
            $att = implode(', ', $attNames);
            $user = $utilisateursApplication->getUtilisateur()->getLogin();
            $logger->logf(
                'Suppression',            // action : Ajout, Modification, Suppression
                'Attribution des applications', 'User : %s', $user, $att);
            // Fin log
        }

        return $this->redirectToRoute('utilisateurs_applications_index', [], Response::HTTP_SEE_OTHER);
    }
}
