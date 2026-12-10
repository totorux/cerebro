<?php

namespace App\Controller;

use Doctrine\Persistence\ManagerRegistry;
use App\Entity\UtilisateursTse;
use App\Entity\Utilisateurs;
use App\Form\UtilisateursTseType;
use App\Form\UtilisateursTseTypeEdit;
use App\Repository\UtilisateursRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use App\Service\ActionLogger; // Pour Log
#[Route(path: '/admin/utilisateurs-tse')]
class UtilisateursTseController extends AbstractController
{
    public function __construct(private readonly ManagerRegistry $managerRegistry)
    {
    }

    #[Route(path: '/', name: 'utilisateurs_tse_index', methods: ['GET'])]
    public function index(UtilisateursRepository $utilisateursRepository): Response
    {
        // On repart de Utilisateurs (et non de UtilisateursTse) afin de
        // conserver dans la liste les utilisateurs qui n'ont pas encore de
        // ligne d'attribution individuelle, mais qui héritent des serveurs TSE
        // de leur(s) Service(s) (voir le twig).
        return $this->render('utilisateurs_tse/index.html.twig', [
            'utilisateurs' => $utilisateursRepository->findBy([], ['Login' => 'ASC']),
        ]);
    }

    #[Route(path: '/new', name: 'utilisateurs_tse_new', methods: ['GET', 'POST'])]
    public function new(Request $request, ActionLogger $logger): Response
    {
        $utilisateursTse = new UtilisateursTse();
        $form = $this->createForm(UtilisateursTseType::class, $utilisateursTse);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager = $this->managerRegistry->getManager();
            $entityManager->persist($utilisateursTse);
            $entityManager->flush();

            // Debut log
            $attNames = [];
            foreach ($utilisateursTse->getTse() as $attr) {
                $attNames[] = $attr->getNomServeur();
            }
            $att = implode(', ', $attNames);
            $user = $utilisateursTse->getUtilisateurs()->getLogin();
            $logger->logf(
                'Ajout',            // action : Ajout, Modification, Suppression
                'Attribution TSE', 'User : %s : %s', $user, $att);
            // Fin log
            
            return $this->redirectToRoute('utilisateurs_tse_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('utilisateurs_tse/new.html.twig', [
            'utilisateurs_tse' => $utilisateursTse,
            'form' => $form->createView(),
        ]);
    }

    /**
     * Édition des accès TSE individuels d'un utilisateur, à partir de son id.
     * Si l'utilisateur n'a pas encore de ligne UtilisateursTse, elle est
     * créée à la volée (et persistée uniquement si le formulaire est validé).
     */
    #[Route(path: '/utilisateur/{id}', name: 'utilisateurs_tse_edit_user', methods: ['GET', 'POST'])]
    public function editByUser(Request $request, Utilisateurs $utilisateur, ActionLogger $logger): Response
    {
        $utilisateursTse = $utilisateur->getUtilisateursTse();
        $isNew = false;

        if (!$utilisateursTse) {
            $utilisateursTse = new UtilisateursTse();
            $utilisateursTse->setUtilisateurs($utilisateur);
            $isNew = true;
        }

        $form = $this->createForm(UtilisateursTseTypeEdit::class, $utilisateursTse);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager = $this->managerRegistry->getManager();
            if ($isNew) {
                $entityManager->persist($utilisateursTse);
            }
            $entityManager->flush();

            // Debut log
            $attNames = [];
            foreach ($utilisateursTse->getTse() as $attr) {
                $attNames[] = $attr->getNomServeur();
            }
            $att = implode(', ', $attNames);
            $user = $utilisateursTse->getUtilisateurs()->getLogin();
            $logger->logf(
                $isNew ? 'Ajout' : 'Modification',
                'Attribution TSE', 'User : %s : %s', $user, $att);
            // Fin log

            return $this->redirectToRoute('utilisateurs_tse_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('utilisateurs_tse/edit.html.twig', [
            'utilisateurs_tse' => $utilisateursTse,
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/{id}', name: 'utilisateurs_tse_show', methods: ['GET'])]
    public function show(UtilisateursTse $utilisateursTse): Response
    {
        return $this->render('utilisateurs_tse/show.html.twig', [
            'utilisateurs_tse' => $utilisateursTse,
        ]);
    }

    #[Route(path: '/{id}/edit', name: 'utilisateurs_tse_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, UtilisateursTse $utilisateursTse, ActionLogger $logger): Response
    {
        $form = $this->createForm(UtilisateursTseTypeEdit::class, $utilisateursTse);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->managerRegistry->getManager()->flush();

            // Debut log
            $attNames = [];
            foreach ($utilisateursTse->getTse() as $attr) {
                $attNames[] = $attr->getNomServeur();
            }
            $att = implode(', ', $attNames);
            $user = $utilisateursTse->getUtilisateurs()->getLogin();
            $logger->logf(
                'Modification',            // action : Ajout, Modification, Suppression
                'Attribution TSE', 'User : %s : %s', $user, $att);
            // Fin log

            return $this->redirectToRoute('utilisateurs_tse_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('utilisateurs_tse/edit.html.twig', [
            'utilisateurs_tse' => $utilisateursTse,
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/{id}', name: 'utilisateurs_tse_delete', methods: ['POST'])]
    public function delete(Request $request, UtilisateursTse $utilisateursTse, ActionLogger $logger): Response
    {
        if ($this->isCsrfTokenValid('delete'.$utilisateursTse->getId(), $request->request->get('_token'))) {
            $entityManager = $this->managerRegistry->getManager();
            $entityManager->remove($utilisateursTse);
            $entityManager->flush();
            // Debut log
            $attNames = [];
            foreach ($utilisateursTse->getTse() as $attr) {
                $attNames[] = $attr->getNomServeur();
            }
            $att = implode(', ', $attNames);
            $user = $utilisateursTse->getUtilisateurs()->getLogin();
            $logger->logf(
                'Suppression',            // action : Ajout, Modification, Suppression
                'Attribution TSE', 'User : %s', $user, $att);
            // Fin log
        }

        return $this->redirectToRoute('utilisateurs_tse_index', [], Response::HTTP_SEE_OTHER);
    }
}
