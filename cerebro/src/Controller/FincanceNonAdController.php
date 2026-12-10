<?php

namespace App\Controller;

use Doctrine\Persistence\ManagerRegistry;
use App\Entity\FincanceNonAd;
use App\Form\FincanceNonAdType;
use App\Repository\FincanceNonAdRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route(path: '/fincance/non/ad')]
class FincanceNonAdController extends AbstractController
{
    public function __construct(private readonly ManagerRegistry $managerRegistry)
    {
    }

    #[Route(path: '/', name: 'fincance_non_ad_index', methods: ['GET'])]
    public function index(FincanceNonAdRepository $fincanceNonAdRepository): Response
    {
        return $this->render('fincance_non_ad/index.html.twig', [
            'fincance_non_ads' => $fincanceNonAdRepository->findAll(),
        ]);
    }

    #[Route(path: '/new', name: 'fincance_non_ad_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $fincanceNonAd = new FincanceNonAd();
        $form = $this->createForm(FincanceNonAdType::class, $fincanceNonAd);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager = $this->managerRegistry->getManager();
            $entityManager->persist($fincanceNonAd);
            $entityManager->flush();

            return $this->redirectToRoute('fincance_non_ad_index');
        }

        return $this->render('fincance_non_ad/new.html.twig', [
            'fincance_non_ad' => $fincanceNonAd,
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/{id}', name: 'fincance_non_ad_show', methods: ['GET'])]
    public function show(FincanceNonAd $fincanceNonAd): Response
    {
        return $this->render('fincance_non_ad/show.html.twig', [
            'fincance_non_ad' => $fincanceNonAd,
        ]);
    }

    #[Route(path: '/{id}/edit', name: 'fincance_non_ad_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, FincanceNonAd $fincanceNonAd): Response
    {
        $form = $this->createForm(FincanceNonAdType::class, $fincanceNonAd);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->managerRegistry->getManager()->flush();

            return $this->redirectToRoute('fincance_non_ad_index');
        }

        return $this->render('fincance_non_ad/edit.html.twig', [
            'fincance_non_ad' => $fincanceNonAd,
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/{id}', name: 'fincance_non_ad_delete', methods: ['DELETE'])]
    public function delete(Request $request, FincanceNonAd $fincanceNonAd): Response
    {
        if ($this->isCsrfTokenValid('delete'.$fincanceNonAd->getId(), $request->request->get('_token'))) {
            $entityManager = $this->managerRegistry->getManager();
            $entityManager->remove($fincanceNonAd);
            $entityManager->flush();
        }

        return $this->redirectToRoute('fincance_non_ad_index');
    }
}
