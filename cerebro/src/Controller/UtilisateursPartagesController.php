<?php

namespace App\Controller;

use Doctrine\Persistence\ManagerRegistry;
use App\Entity\UtilisateursPartages;
use App\Entity\Utilisateurs;
use App\Form\UtilisateursPartagesType;
use App\Form\UtilisateursPartagesTypeEdit;
use App\Repository\UtilisateursRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use App\Service\ActionLogger; // Pour Log
#[Route(path: '/admin/utilisateurs-partages')]
class UtilisateursPartagesController extends AbstractController
{
    public function __construct(private readonly ManagerRegistry $managerRegistry)
    {
    }

    #[Route(path: '/', name: 'utilisateurs_partages_index', methods: ['GET'])]
    public function index(UtilisateursRepository $utilisateursRepository): Response
    {
        // On repart de Utilisateurs (et non de UtilisateursPartages) afin de
        // conserver dans la liste les utilisateurs qui n'ont pas encore de
        // ligne d'attribution individuelle, mais qui héritent des partages
        // de leur(s) Service(s) (voir le twig).
        return $this->render('utilisateurs_partages/index.html.twig', [
            'utilisateurs' => $utilisateursRepository->findBy([], ['Login' => 'ASC']),
        ]);
    }

    #[Route(path: '/new', name: 'utilisateurs_partages_new', methods: ['GET', 'POST'])]
    public function new(Request $request, ActionLogger $logger): Response
    {
        $utilisateursPartage = new UtilisateursPartages();
        $form = $this->createForm(UtilisateursPartagesType::class, $utilisateursPartage);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager = $this->managerRegistry->getManager();
            $entityManager->persist($utilisateursPartage);
            $entityManager->flush();

            // Debut log
            $attNames = [];
            foreach ($utilisateursPartage->getPartages() as $attr) {
                $attNames[] = $attr->getNomPartage();
            }
            $att = implode(', ', $attNames);
            $user = $utilisateursPartage->getUtilisateur()->getLogin();
            $logger->logf(
                'Ajout',            // action : Ajout, Modification, Suppression
                'Attribution des partages', 'User : %s : %s', $user, $att);
            // Fin log

            return $this->redirectToRoute('utilisateurs_partages_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('utilisateurs_partages/new.html.twig', [
            'utilisateurs_partage' => $utilisateursPartage,
            'form' => $form->createView(),
        ]);
    }

    /**
     * Édition des partages individuels d'un utilisateur, à partir de son id.
     * Si l'utilisateur n'a pas encore de ligne UtilisateursPartages, elle est
     * créée à la volée (et persistée uniquement si le formulaire est validé).
     */
    #[Route(path: '/utilisateur/{id}', name: 'utilisateurs_partages_edit_user', methods: ['GET', 'POST'])]
    public function editByUser(Request $request, Utilisateurs $utilisateur, ActionLogger $logger): Response
    {
        $utilisateursPartage = $utilisateur->getUtilisateursPartages();
        $isNew = false;

        if (!$utilisateursPartage) {
            $utilisateursPartage = new UtilisateursPartages();
            $utilisateursPartage->setUtilisateur($utilisateur);
            $isNew = true;
        }

        $form = $this->createForm(UtilisateursPartagesTypeEdit::class, $utilisateursPartage);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager = $this->managerRegistry->getManager();
            if ($isNew) {
                $entityManager->persist($utilisateursPartage);
            }
            $entityManager->flush();

            // Debut log
            $attNames = [];
            foreach ($utilisateursPartage->getPartages() as $attr) {
                $attNames[] = $attr->getNomPartage();
            }
            $att = implode(', ', $attNames);
            $user = $utilisateursPartage->getUtilisateur()->getLogin();
            $logger->logf(
                $isNew ? 'Ajout' : 'Modification',
                'Attribution des partages', 'User : %s : %s', $user, $att);
            // Fin log

            return $this->redirectToRoute('utilisateurs_partages_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('utilisateurs_partages/edit.html.twig', [
            'utilisateurs_partage' => $utilisateursPartage,
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/{id}', name: 'utilisateurs_partages_show', methods: ['GET'])]
    public function show(UtilisateursPartages $utilisateursPartage): Response
    {
        return $this->render('utilisateurs_partages/show.html.twig', [
            'utilisateurs_partage' => $utilisateursPartage,
        ]);
    }

    #[Route(path: '/{id}/edit', name: 'utilisateurs_partages_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, UtilisateursPartages $utilisateursPartage, ActionLogger $logger): Response
    {
        $form = $this->createForm(UtilisateursPartagesTypeEdit::class, $utilisateursPartage);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->managerRegistry->getManager()->flush();

            // Debut log
            $attNames = [];
            foreach ($utilisateursPartage->getPartages() as $attr) {
                $attNames[] = $attr->getNomPartage();
            }
            $att = implode(', ', $attNames);
            $user = $utilisateursPartage->getUtilisateur()->getLogin();
            $logger->logf(
                'Modification',            // action : Ajout, Modification, Suppression
                'Attribution des partages', 'User : %s : %s', $user, $att);
            // Fin log

            return $this->redirectToRoute('utilisateurs_partages_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('utilisateurs_partages/edit.html.twig', [
            'utilisateurs_partage' => $utilisateursPartage,
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/{id}', name: 'utilisateurs_partages_delete', methods: ['POST'])]
    public function delete(Request $request, UtilisateursPartages $utilisateursPartage, ActionLogger $logger): Response
    {
        if ($this->isCsrfTokenValid('delete'.$utilisateursPartage->getId(), $request->request->get('_token'))) {
            $entityManager = $this->managerRegistry->getManager();
            $entityManager->remove($utilisateursPartage);
            $entityManager->flush();

            // Debut log
            $attNames = [];
            foreach ($utilisateursPartage->getPartages() as $attr) {
                $attNames[] = $attr->getNomPartage();
            }
            $att = implode(', ', $attNames);
            $user = $utilisateursPartage->getUtilisateur()->getLogin();
            $logger->logf(
                'Suppression',            // action : Ajout, Modification, Suppression
                'Attribution des partages', 'User : %s', $user, $att);
            // Fin log
        }

        return $this->redirectToRoute('utilisateurs_partages_index', [], Response::HTTP_SEE_OTHER);
    }
}
