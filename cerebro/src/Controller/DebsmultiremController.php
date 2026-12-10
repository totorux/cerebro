<?php

namespace App\Controller;

use Doctrine\Persistence\ManagerRegistry;
use App\Entity\Debsmultirem;
use App\Entity\Debs;
use App\Entity\OS;
use App\Entity\GestionsRep;
use App\Form\DebsmultiremType;
use App\Repository\DebsmultiremRepository;
use App\Repository\DebsRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Filesystem\Exception\IOExceptionInterface;
use Symfony\Component\Filesystem\Filesystem;
use App\Service\ActionLogger; // Pour Log
#[Route(path: '/admin/debsmultirem')]
class DebsmultiremController extends AbstractController
{
    public function __construct(private readonly ManagerRegistry $managerRegistry)
    {
    }

    #[Route(path: '/', name: 'app_debsmultirem_index', methods: ['GET'])]
    public function index(DebsmultiremRepository $debsmultiremRepository): Response
    {
        return $this->render('debsmultirem/index.html.twig', [
            'debsmultirems' => $debsmultiremRepository->findAll(),
        ]);
    }

    #[Route(path: '/new', name: 'app_debsmultirem_new', methods: ['GET', 'POST'])]
    public function new(Request $request, DebsmultiremRepository $debsmultiremRepository): Response
    {
        $debsmultirem = new Debsmultirem();
        $form = $this->createForm(DebsmultiremType::class, $debsmultirem);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $debsmultiremRepository->add($debsmultirem);
            $debs_debsmultirem = $form->get('Debs')->getData();
            return $this->redirectToRoute('app_debsmultirem_clear', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('debsmultirem/new.html.twig', [
            'debsmultirem' => $debsmultirem,
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/clear', name: 'app_debsmultirem_clear', methods: ['GET'])]
    public function clear(Request $request, DebsRepository $debsRepository, DebsmultiremRepository $debsmultiremRepository, ActionLogger $logger): Response
    {
        $repo_debsmultirem = $this->managerRegistry->getRepository(Debsmultirem::class);
        $iddebsmultirems = $repo_debsmultirem->findAll();
        foreach ( $iddebsmultirems as $key => $iddebsmultirem ){
          $iddebs = $repo_debsmultirem->findOneBy(array('id' => $iddebsmultirem))->getDebs();
          foreach ($iddebs as $key => $iddeb) {
              $repo_debs = $this->managerRegistry->getRepository(Debs::class);
              $deb = $repo_debs->find(array('id' => $iddeb));
              $file = $repo_debs->findOneBy(array('id' => $iddeb))->getFile();
              $pkg = $repo_debs->findOneBy(array('id' => $iddeb))->getName();
              $pkg_vers = $repo_debs->findOneBy(array('id' => $iddeb))->getVersion();
              $os_id = $repo_debs->findOneBy(array('id' => $iddeb))->getSystem();
              $repo_OS = $this->managerRegistry->getRepository(OS::class);
              $system = $repo_OS->findOneBy(array('id' => $os_id))->getSystem();
              $debs_directory = $this->getParameter('debs_directory');
              $filesystem = new Filesystem();
              try {
                $filesystem->remove("$debs_directory/$system/$file");
              } catch (IOExceptionInterface $exception) {
                echo "An error occurred while creating your directory at ".$exception->getPath();
              }
              $debsRepository->remove($deb);
  // Mise à jour de la base pour update_testing_custom pour indiqué que le répo n'est plus à jour
              $action = "update_testing_custom" ;
              $repo = $this->managerRegistry->getRepository(GestionsRep::class);
              $iddepostat = $repo->findOneBy(array('Action' => $action, 'System' => $os_id));
              $depomaj = $repo->findOneBy(array('Action' => $action, 'System' => $os_id))->getMaj();
              $maj = 1;
              $entityManager = $this->managerRegistry->getManager();
              $updatedepotstatus = $entityManager->getRepository(GestionsRep::class)->find($iddepostat);
              $updatedepotstatus->setMaj($maj);
              $debsmultiremRepository->remove($iddebsmultirem);

              $action = "remove_testing_deb" ;
                // Debut log
                $logger->logf(
                    'Suppression',            // action : Ajout, Modification, Suppression, Mise à jour
                    'Gestion des packages - multi', 'Package : %s - %s : %s', $system, $pkg, $pkg_vers);
                // Fin log
              // Lancement détaché : avec Process::start(), le processus était tué à la fin de la requête
              // (destructeur de Process), le script n'avait donc pas le temps de supprimer le paquet.
              $logDir = '/var/log/repo-manager';
              $logFile = $logDir . '/' . date('Y-m-d_His') . '_' . $action . '_' . $system . '_' . $pkg . '.log';
              $cmd = 'setsid sudo /var/repo/repo-manager.sh -c --cerebro_action ' . escapeshellarg($action)
                  . ' --distname ' . escapeshellarg($system)
                  . ' --package ' . escapeshellarg($pkg)
                  . ' --package_vers ' . escapeshellarg($pkg_vers)
                  . ' > ' . escapeshellarg($logFile) . ' 2>&1 < /dev/null &';
              exec($cmd);
              error_log('repo-manager lancé : ' . $cmd);
          }
        }
        return $this->redirectToRoute('app_debs_index', [], Response::HTTP_SEE_OTHER);
    }

    #[Route(path: '/{id}', name: 'app_debsmultirem_show', methods: ['GET'])]
    public function show(Debsmultirem $debsmultirem): Response
    {
        return $this->render('debsmultirem/show.html.twig', [
            'debsmultirem' => $debsmultirem,
        ]);
    }

    #[Route(path: '/{id}/edit', name: 'app_debsmultirem_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Debsmultirem $debsmultirem, DebsmultiremRepository $debsmultiremRepository): Response
    {
        $form = $this->createForm(DebsmultiremType::class, $debsmultirem);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $debsmultiremRepository->add($debsmultirem);
            return $this->redirectToRoute('app_debsmultirem_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('debsmultirem/edit.html.twig', [
            'debsmultirem' => $debsmultirem,
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/{id}', name: 'app_debsmultirem_delete', methods: ['POST'])]
    public function delete(Request $request, Debsmultirem $debsmultirem, DebsmultiremRepository $debsmultiremRepository): Response
    {
        if ($this->isCsrfTokenValid('delete'.$debsmultirem->getId(), $request->request->get('_token'))) {
            $debsmultiremRepository->remove($debsmultirem);
        }

        return $this->redirectToRoute('app_debsmultirem_index', [], Response::HTTP_SEE_OTHER);
    }
}
