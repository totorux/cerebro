<?php

namespace App\Controller;

use Doctrine\Persistence\ManagerRegistry;
use App\Entity\GestionsRep;
use App\Entity\OS;
use App\Form\GestionsRepType;
use App\Repository\GestionsRepRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use App\Service\ActionLogger; // Pour Log
use App\Service\WarmNightlyStatus;
use App\Service\DistributionRemovalStatus;
use App\Service\DureeActionsDepots;
use App\Service\RepoManagerActivite;

#[Route(path: '/admin/gestions/rep')]
class GestionsRepController extends AbstractController
{
    use Traits\TraductionTrait;

    public function __construct(private readonly ManagerRegistry $managerRegistry)
    {
    }

    #[Route(path: '/', name: 'gestions_rep_index', methods: ['GET'])]
    public function index(GestionsRepRepository $gestionsRepRepository, DistributionRemovalStatus $removalStatus, RepoManagerActivite $activite, WarmNightlyStatus $nuit, DureeActionsDepots $durees): Response
    {
        // Bilan de la tâche de nuit recopié dans le journal général / Nightly report copied into the general log
        try {
            $nuit->synchroniserJournal();
        } catch (\Throwable) {
        }
        $enCours = $activite->actionEnCours();
        $running_maj=0;
        $repo = $this->managerRegistry->getRepository(GestionsRep::class);
        $running = $repo->findOneBy(array('maj' => '1'));
        if ($running) {
          $running_maj=1;
        }
        else {
          $running_maj=0;
        }
        $running = $repo->findOneBy(array('Status' => '0'));
        if ($running) {
          $running_status=1;
        }
        else {
          $running_status=0;
        }
        return $this->render('gestions_rep/index.html.twig', [
            'gestions_reps' => $gestionsRepRepository->findAll(),
            'running_maj' => $running_maj,
            'running_status' => $running_status,
            'removal_running' => $removalStatus->getRunning(),
            // Action de repo-manager.sh en cours : tous les boutons sont verrouillés jusqu'à la fin
            'action_en_cours' => $enCours,
            // Heure de fin estimée (durées réelles des dernières exécutions) / Estimated end time (actual durations of the last runs)
            'action_estimation' => $enCours ? $durees->estimer($enCours['action'], $enCours['system'], $enCours['debut']) : null,
            'maintenant' => new \DateTimeImmutable(),
            // Dernière tâche de nuit (mirroring, préchauffage, nettoyage du cache) / Last nightly job
            'nuit' => $nuit->etat(),
        ]);
    }

    #[Route(path: '/new', name: 'gestions_rep_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $gestionsRep = new GestionsRep();
        $form = $this->createForm(GestionsRepType::class, $gestionsRep);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager = $this->managerRegistry->getManager();
            $entityManager->persist($gestionsRep);
            $entityManager->flush();

            return $this->redirectToRoute('gestions_rep_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('gestions_rep/new.html.twig', [
            'gestions_rep' => $gestionsRep,
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/{id}', name: 'gestions_rep_show', methods: ['GET'])]
    public function show(GestionsRep $gestionsRep): Response
    {
        return $this->render('gestions_rep/show.html.twig', [
            'gestions_rep' => $gestionsRep,
        ]);
    }

    #[Route(path: '/{id}/edit', name: 'gestions_rep_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, GestionsRep $gestionsRep): Response
    {
        $form = $this->createForm(GestionsRepType::class, $gestionsRep);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->managerRegistry->getManager()->flush();

            return $this->redirectToRoute('gestions_rep_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('gestions_rep/edit.html.twig', [
            'gestions_rep' => $gestionsRep,
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/{id}', name: 'gestions_rep_delete', methods: ['POST'])]
    public function delete(Request $request, GestionsRep $gestionsRep): Response
    {
        if ($this->isCsrfTokenValid('delete'.$gestionsRep->getId(), $request->request->get('_token'))) {
            $entityManager = $this->managerRegistry->getManager();
            $entityManager->remove($gestionsRep);
            $entityManager->flush();
        }

        return $this->redirectToRoute('gestions_rep_index', [], Response::HTTP_SEE_OTHER);
    }


        #[Route(path: '/{action}/{system}/management/', name: 'gestions_rep_management', methods: ['GET', 'POST'])]
        public function management(GestionsRepRepository $gestionsRepRepository, $action, $system, ActionLogger $logger, DistributionRemovalStatus $removalStatus, RepoManagerActivite $activite): Response
        {
          // Une seule action à la fois : refusée tant qu'une autre tourne (page ouverte avant le verrouillage, double clic...)
          // EN: one action at a time: refused while another one is running
          if ($enCours = $activite->actionEnCours()) {
            $this->addFlash('warning', $this->t('Une action est déjà en cours sur les dépôts (%action% %system%) : attendez la fin.', ['%action%' => $enCours['action'], '%system%' => $enCours['system']]));
            return $this->redirectToRoute('gestions_rep_index', [], Response::HTTP_SEE_OTHER);
          }
          // Aucune reconstruction de dépôt pendant la suppression d'une distribution
          if ($running = $removalStatus->getRunning()) {
            $this->addFlash('warning', $removalStatus->blockedMessage($running));
            return $this->redirectToRoute('gestions_rep_index', [], Response::HTTP_SEE_OTHER);
          }

          if ( $system == "-" ){
            $system_id = NULL;
          }
          else {
            $reposys = $this->managerRegistry->getRepository(OS::class);
            $system_id = $reposys->findOneBy(array('System' => $system))->getId();
          }
          $repo = $this->managerRegistry->getRepository(GestionsRep::class);
          $depostat = $repo->findOneBy(array('Action' => $action, 'System' => $system_id))->getStatus();
          $depomaj = $repo->findOneBy(array('Action' => $action, 'System' => $system_id))->getMaj();
          $iddepostat = $repo->findOneBy(array('Action' => $action, 'System' => $system_id));
          if ($depomaj == 1) {
            $maj = 0;
          }
          else {
            $maj = 1;
          }
          if ($depostat == 1) {
            $status = 0;
          }
          else {
            $status = 1;
          }
          $entityManager = $this->managerRegistry->getManager();
          $updatedepotstatus = $entityManager->getRepository(GestionsRep::class)->find($iddepostat);
          $updatedepotstatus->setStatus($status);
          $updatedepotstatus->setMaj($maj);
          $entityManager->flush();
          // Debut log
          if ( $system == "-" ){
            $log_dist = "Global";
          }
          else {
            $log_dist = $repo->findOneBy(array('Action' => $action, 'System' => $system_id))->getSystem()->getSystem();
          }
          $log_repo = $repo->findOneBy(array('Action' => $action, 'System' => $system_id))->getRepo();
          $logger->logf(
              'Mise à jour',            // action : Ajout, Modification, Suppression, Mise à jour
              'Gestion des repositorys', '%s - %s', $log_dist, $log_repo);
            // Fin log
          error_log('=== DEBUT LANCEMENT PROCESS: action=' . $action . ' system=' . $system . ' ===');

          $logDir = '/var/log/repo-manager';
          $logFile = $logDir . '/' . date('Y-m-d_His') . '_' . $action . '_' . $system . '.log';

          $cmd = 'setsid sudo /var/repo/repo-manager.sh -c --cerebro_action '
              . escapeshellarg($action)
              . ' --distname ' . escapeshellarg($system)
              . ' > ' . escapeshellarg($logFile) . ' 2>&1 < /dev/null &';

          exec($cmd);

          error_log('=== FIN LANCEMENT (exec natif), cmd=' . $cmd . ' ===');
          
          return $this->redirectToRoute('gestions_rep_index', [], Response::HTTP_SEE_OTHER);
        }
}
