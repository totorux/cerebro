<?php

namespace App\Controller;

use Doctrine\Persistence\ManagerRegistry;
use App\Entity\Token;
use App\Form\TokenType;
use App\Repository\TokenRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route(path: '/admin/token')]
class TokenController extends AbstractController
{
    public function __construct(private readonly ManagerRegistry $managerRegistry)
    {
    }

    #[Route(path: '/', name: 'token_index', methods: ['GET'])]
    public function index(TokenRepository $tokenRepository): Response
    {
        return $this->render('token/index.html.twig', [
            'tokens' => $tokenRepository->findAll(),
        ]);
    }

    #[Route(path: '/new', name: 'token_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $token = new Token();
        $form = $this->createForm(TokenType::class, $token);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager = $this->managerRegistry->getManager();
            $entityManager->persist($token);
            $entityManager->flush();

            return $this->redirectToRoute('token_index');
        }

        return $this->render('token/new.html.twig', [
            'token' => $token,
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/{id}', name: 'token_show', methods: ['GET'])]
    public function show(Token $token): Response
    {
        return $this->render('token/show.html.twig', [
            'token' => $token,
        ]);
    }

    #[Route(path: '/{id}/edit', name: 'token_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Token $token): Response
    {
        $form = $this->createForm(TokenType::class, $token);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager = $this->managerRegistry->getManager();
            date_default_timezone_set('Europe/Paris');
            $dateStr=date("Y-m-d H:i:s");
            $timezone = 'Europe/Paris';
            $date = new \DateTime($dateStr, new \DateTimeZone('Europe/Paris'));
            $token->setLostdate($date);
            $entityManager->flush();
            return $this->redirectToRoute('token_index', [
                'id' => $token->getId(),
            ]);
        }

        return $this->render('token/edit.html.twig', [
            'token' => $token,
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/{id}', name: 'token_delete', methods: ['DELETE'])]
    public function delete(Request $request, Token $token): Response
    {
        if ($this->isCsrfTokenValid('delete'.$token->getId(), $request->request->get('_token'))) {
            $entityManager = $this->managerRegistry->getManager();
            $entityManager->remove($token);
            $entityManager->flush();
        }

        return $this->redirectToRoute('token_index');
    }
}
