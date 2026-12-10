<?php

namespace App\Controller;

use App\Entity\UtilisateursDesktop;
use App\Form\UtilisateursDesktopType;
use App\Form\UtilisateursDesktopTypeEdit;
use App\Repository\UtilisateursDesktopRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route(path: '/admin/utilisateurs-desktop')]
class UtilisateursDesktopController extends AbstractController
{
    #[Route(path: '/', name: 'app_utilisateurs_desktop_index', methods: ['GET'])]
    public function index(UtilisateursDesktopRepository $utilisateursDesktopRepository): Response
    {
        return $this->render('utilisateurs_desktop/index.html.twig', [
            'utilisateurs_desktops' => $utilisateursDesktopRepository->findAll(),
        ]);
    }

    #[Route(path: '/new', name: 'app_utilisateurs_desktop_new', methods: ['GET', 'POST'])]
    public function new(Request $request, UtilisateursDesktopRepository $utilisateursDesktopRepository): Response
    {
        $utilisateursDesktop = new UtilisateursDesktop();
        $form = $this->createForm(UtilisateursDesktopType::class, $utilisateursDesktop);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $utilisateursDesktopRepository->add($utilisateursDesktop);
            return $this->redirectToRoute('app_utilisateurs_desktop_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('utilisateurs_desktop/new.html.twig', [
            'utilisateurs_desktop' => $utilisateursDesktop,
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/{id}', name: 'app_utilisateurs_desktop_show', methods: ['GET'])]
    public function show(UtilisateursDesktop $utilisateursDesktop): Response
    {
        return $this->render('utilisateurs_desktop/show.html.twig', [
            'utilisateurs_desktop' => $utilisateursDesktop,
        ]);
    }

    #[Route(path: '/{id}/edit', name: 'app_utilisateurs_desktop_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, UtilisateursDesktop $utilisateursDesktop, UtilisateursDesktopRepository $utilisateursDesktopRepository): Response
    {
        $form = $this->createForm(UtilisateursDesktopTypeEdit::class, $utilisateursDesktop);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $utilisateursDesktopRepository->add($utilisateursDesktop);
            return $this->redirectToRoute('app_utilisateurs_desktop_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('utilisateurs_desktop/edit.html.twig', [
            'utilisateurs_desktop' => $utilisateursDesktop,
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/{id}', name: 'app_utilisateurs_desktop_delete', methods: ['POST'])]
    public function delete(Request $request, UtilisateursDesktop $utilisateursDesktop, UtilisateursDesktopRepository $utilisateursDesktopRepository): Response
    {
        if ($this->isCsrfTokenValid('delete'.$utilisateursDesktop->getId(), $request->request->get('_token'))) {
            $utilisateursDesktopRepository->remove($utilisateursDesktop);
        }

        return $this->redirectToRoute('app_utilisateurs_desktop_index', [], Response::HTTP_SEE_OTHER);
    }
}
