<?php

namespace App\Controller;

use App\Entity\Log;
use App\Form\LogType;
use App\Repository\LogRepository;
use App\Service\CerebroKeys;
use App\Service\DistributionPreparation;
use App\Service\WarmNightlyStatus;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route(path: '/admin/log')]
class LogController extends AbstractController
{
    #[Route(path: '/', name: 'app_log_index', methods: ['GET'])]
    public function index(LogRepository $logRepository, CerebroKeys $cles, DistributionPreparation $preparation, WarmNightlyStatus $nuit): Response
    {
        // Événements des clés et certificats (construction de cerebro-keyring, rotations…) pas encore recopiés
        // EN: keys and certificates events (cerebro-keyring builds, rotations…) not copied yet
        try {
            $cles->synchroniserJournal();
        } catch (\Throwable) {
        }
        // Bilans de vérification des distributions / Distribution check reports
        try {
            $preparation->synchroniserJournal();
            $nuit->synchroniserJournal();
        } catch (\Throwable) {
        }
        return $this->render('log/index.html.twig', [
            'logs' => $logRepository->findBy([], ['Date' => 'DESC']),
        ]);
    }

    #[Route(path: '/new', name: 'app_log_new', methods: ['GET', 'POST'])]
    public function new(Request $request, LogRepository $logRepository): Response
    {
        $log = new Log();
        $form = $this->createForm(LogType::class, $log);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $logRepository->add($log);
            return $this->redirectToRoute('app_log_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('log/new.html.twig', [
            'log' => $log,
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/{id}', name: 'app_log_show', methods: ['GET'])]
    public function show(Log $log): Response
    {
        return $this->render('log/show.html.twig', [
            'log' => $log,
        ]);
    }

    #[Route(path: '/{id}/edit', name: 'app_log_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Log $log, LogRepository $logRepository): Response
    {
        $form = $this->createForm(LogType::class, $log);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $logRepository->add($log);
            return $this->redirectToRoute('app_log_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('log/edit.html.twig', [
            'log' => $log,
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/{id}', name: 'app_log_delete', methods: ['POST'])]
    public function delete(Request $request, Log $log, LogRepository $logRepository): Response
    {
        if ($this->isCsrfTokenValid('delete'.$log->getId(), $request->request->get('_token'))) {
            $logRepository->remove($log);
        }

        return $this->redirectToRoute('app_log_index', [], Response::HTTP_SEE_OTHER);
    }
}
