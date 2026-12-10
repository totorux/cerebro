<?php

namespace App\Controller;

use App\Entity\UtilisateursToken;
use App\Form\UtilisateursTokenType;
use App\Form\UtilisateursTokenEditType;
use App\Repository\UtilisateursTokenRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route(path: '/admin/utilisateurs-token')]
class UtilisateursTokenController extends AbstractController
{
    #[Route(path: '/', name: 'app_utilisateurs_token_index', methods: ['GET'])]
    public function index(UtilisateursTokenRepository $utilisateursTokenRepository): Response
    {
        return $this->render('utilisateurs_token/index.html.twig', [
            'utilisateurs_tokens' => $utilisateursTokenRepository->findAll(),
        ]);
    }

    #[Route(path: '/new', name: 'app_utilisateurs_token_new', methods: ['GET', 'POST'])]
    public function new(Request $request, UtilisateursTokenRepository $utilisateursTokenRepository): Response
    {
        $utilisateursToken = new UtilisateursToken();
        $form = $this->createForm(UtilisateursTokenType::class, $utilisateursToken);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $utilisateursTokenRepository->add($utilisateursToken);
            return $this->redirectToRoute('app_utilisateurs_token_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('utilisateurs_token/new.html.twig', [
            'utilisateurs_token' => $utilisateursToken,
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/{id}', name: 'app_utilisateurs_token_show', methods: ['GET'])]
    public function show(UtilisateursToken $utilisateursToken): Response
    {
        return $this->render('utilisateurs_token/show.html.twig', [
            'utilisateurs_token' => $utilisateursToken,
        ]);
    }

    #[Route(path: '/{id}/edit', name: 'app_utilisateurs_token_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, UtilisateursToken $utilisateursToken, UtilisateursTokenRepository $utilisateursTokenRepository): Response
    {
        $form = $this->createForm(UtilisateursTokenEditType::class, $utilisateursToken);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $utilisateursTokenRepository->add($utilisateursToken);
            return $this->redirectToRoute('app_utilisateurs_token_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('utilisateurs_token/edit.html.twig', [
            'utilisateurs_token' => $utilisateursToken,
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/{id}', name: 'app_utilisateurs_token_delete', methods: ['POST'])]
    public function delete(Request $request, UtilisateursToken $utilisateursToken, UtilisateursTokenRepository $utilisateursTokenRepository): Response
    {
        if ($this->isCsrfTokenValid('delete'.$utilisateursToken->getId(), $request->request->get('_token'))) {
            $utilisateursTokenRepository->remove($utilisateursToken);
        }

        return $this->redirectToRoute('app_utilisateurs_token_index', [], Response::HTTP_SEE_OTHER);
    }
}
