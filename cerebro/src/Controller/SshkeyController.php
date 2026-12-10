<?php

namespace App\Controller;

use App\Entity\Sshkey;
use App\Form\SshkeyType;
use App\Repository\SshkeyRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use App\Service\ActionLogger; // Pour Log
#[Route(path: '/admin/sshkey')]
class SshkeyController extends AbstractController
{
    #[Route(path: '/', name: 'app_sshkey_index', methods: ['GET'])]
    public function index(SshkeyRepository $sshkeyRepository): Response
    {
        return $this->render('sshkey/index.html.twig', [
            'sshkeys' => $sshkeyRepository->findAll(),
        ]);
    }

    #[Route(path: '/new', name: 'app_sshkey_new', methods: ['GET', 'POST'])]
    public function new(Request $request, SshkeyRepository $sshkeyRepository, ActionLogger $logger): Response
    {
        $sshkey = new Sshkey();
        $form = $this->createForm(SshkeyType::class, $sshkey);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $sshkeyRepository->add($sshkey);
            // Debut log
            $user = $sshkey->getName();
            $logger->logf(
                'Ajout',            // action : Ajout, Modification, Suppression, Mise à jour
                'Gestion clefs ssh', 'User : %s', $user);
            // Fin log
            return $this->redirectToRoute('app_sshkey_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('sshkey/new.html.twig', [
            'sshkey' => $sshkey,
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/{id}', name: 'app_sshkey_show', methods: ['GET'])]
    public function show(Sshkey $sshkey): Response
    {
        return $this->render('sshkey/show.html.twig', [
            'sshkey' => $sshkey,
        ]);
    }

    #[Route(path: '/{id}/edit', name: 'app_sshkey_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Sshkey $sshkey, SshkeyRepository $sshkeyRepository, ActionLogger $logger): Response
    {
        $form = $this->createForm(SshkeyType::class, $sshkey);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $sshkeyRepository->add($sshkey);
            // Debut log
            $user = $sshkey->getName();
            $logger->logf(
                'Modification',            // action : Ajout, Modification, Suppression, Mise à jour
                'Gestion clefs ssh', 'User : %s', $user);
            // Fin log
            return $this->redirectToRoute('app_sshkey_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('sshkey/edit.html.twig', [
            'sshkey' => $sshkey,
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/{id}', name: 'app_sshkey_delete', methods: ['POST'])]
    public function delete(Request $request, Sshkey $sshkey, SshkeyRepository $sshkeyRepository, ActionLogger $logger): Response
    {
        if ($this->isCsrfTokenValid('delete'.$sshkey->getId(), $request->request->get('_token'))) {
            // Debut log
            $user = $sshkey->getName();
            $logger->logf(
                'Suppression',            // action : Ajout, Modification, Suppression, Mise à jour
                'Gestion clefs ssh', 'User : %s', $user);
            // Fin log
            $sshkeyRepository->remove($sshkey);
        }

        return $this->redirectToRoute('app_sshkey_index', [], Response::HTTP_SEE_OTHER);
    }
}
