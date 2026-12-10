<?php

namespace App\Controller;

use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Doctrine\Persistence\ManagerRegistry;
use App\Entity\Debs;
use App\Entity\OS;
use App\Entity\GestionsRep;
use App\Form\DebsType;
use App\Repository\DebsRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Filesystem\Exception\IOExceptionInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;
use App\Service\ActionLogger; // Pour Log
use App\Service\DistributionRemovalStatus;

#[Route(path: '/admin/debs')]
class DebsController extends AbstractController
{
    use \App\Controller\Traits\TraductionTrait;

    public function __construct(private readonly ManagerRegistry $managerRegistry)
    {
    }

    #[Route(path: '/', name: 'app_debs_index', methods: ['GET'])]
    public function index(DebsRepository $debsRepository): Response
    {
        return $this->render('debs/index.html.twig', [
            'debs' => $debsRepository->findAll(),
        ]);
    }

    /**
     * Page de nettoyage : bilan (simulation) des anciennes versions qui seraient supprimées.
     * Déclarée avant les routes "/{id}" pour ne pas être capturée par app_debs_show.
     */
    #[Route(path: '/nettoyage', name: 'app_debs_clean_preview', methods: ['GET'])]
    public function cleanPreview(DebsRepository $debsRepository, DistributionRemovalStatus $removalStatus): Response
    {
        $building = $this->managerRegistry->getRepository(GestionsRep::class)->findOneBy(['Status' => '0']) !== null
            || $removalStatus->getRunning() !== null;

        $process = $this->runRepoManagerClean(true);
        $output = trim($process->getOutput());
        $error = $process->isSuccessful() ? null : trim($process->getErrorOutput() . "\n" . $output);

        // Fiches Cerebro par "distribution/fichier", pour afficher nom, version et date
        $known = [];
        foreach ($debsRepository->findAll() as $deb) {
            if ($deb->getSystem()) {
                $known[$deb->getSystem()->getSystem() . '/' . $deb->getFile()] = $deb;
            }
        }

        $debsDirectory = $this->getParameter('debs_directory');
        $files = [];
        $summaries = [];
        $totalSize = 0;
        foreach (preg_split('/\R/', $output) as $line) {
            // Sortie de repo-manager.sh -p --dry_run 1 (anglais ; ancien format français accepté)
            if (preg_match('/^(?:would remove:|supprimerait :) (.+)$/', $line, $m)) {
                $path = trim($m[1]);
                $size = is_file($debsDirectory . '/' . $path) ? filesize($debsDirectory . '/' . $path) : 0;
                $totalSize += $size;
                $parts = explode('/', $path, 2);
                $files[] = [
                    'system' => $parts[0],
                    'file' => $parts[1] ?? $path,
                    'size' => $size,
                    'deb' => $known[$path] ?? null,
                ];
            } elseif (preg_match('/^(\S+?) ?: (\d+) (?:file|fichier)/', $line, $m)) {
                $summaries[$m[1]] = (int) $m[2];
            }
        }

        return $this->render('debs/clean.html.twig', [
            'files' => $files,
            'summaries' => $summaries,
            'total_size' => $totalSize,
            'error' => $error,
            'building' => $building,
        ]);
    }

    /**
     * Nettoyage réel des anciennes versions des debs custom : repo-manager.sh -p
     * (garde la plus récente + une ancienne par paquet, jamais une version publiée)
     */
    #[Route(path: '/nettoyage', name: 'app_debs_clean', methods: ['POST'])]
    public function clean(Request $request, DebsRepository $debsRepository, ActionLogger $logger, DistributionRemovalStatus $removalStatus): Response
    {
        if (!$this->isCsrfTokenValid('debs_clean', $request->request->get('_token'))) {
            $this->addFlash('danger', $this->t('Jeton invalide, nettoyage non lancé.'));
            return $this->redirectToRoute('app_debs_clean_preview', [], Response::HTTP_SEE_OTHER);
        }

        // Pas de nettoyage pendant la suppression d'une distribution
        if ($running = $removalStatus->getRunning()) {
            $this->addFlash('warning', $removalStatus->blockedMessage($running));
            return $this->redirectToRoute('app_debs_clean_preview', [], Response::HTTP_SEE_OTHER);
        }
        // Pas de nettoyage pendant la reconstruction d'un dépôt
        if ($this->managerRegistry->getRepository(GestionsRep::class)->findOneBy(['Status' => '0'])) {
            $this->addFlash('warning', $this->t('Une mise à jour de dépôt est en cours, relancez le nettoyage plus tard.'));
            return $this->redirectToRoute('app_debs_clean_preview', [], Response::HTTP_SEE_OTHER);
        }

        // Exécution synchrone : la page affiche "Nettoyage en cours" jusqu'à la redirection
        $process = $this->runRepoManagerClean(false);
        $output = trim($process->getOutput());

        if (!$process->isSuccessful()) {
            $this->addFlash('danger', $this->t('Échec du nettoyage :') . "\n" . trim($process->getErrorOutput() . "\n" . $output));
            return $this->redirectToRoute('app_debs_clean_preview', [], Response::HTTP_SEE_OTHER);
        }

        $removed = $this->removeSupersededOrphans($debsRepository);
        $logger->logf(
            'Suppression',                 // action : Ajout, Modification, Suppression, Mise à jour
            'Gestion des packages', 'Nettoyage des anciennes versions : %s', str_replace("\n", ' | ', $output));

        $this->addFlash('success', $this->t('Nettoyage effectué :') . "\n"
            . ($output !== '' ? $output : $this->t('Aucune distribution à traiter.'))
            . "\n" . $this->t('%count% entrée(s) retirée(s) de la liste.', ['%count%' => $removed]));

        return $this->redirectToRoute('app_debs_index', [], Response::HTTP_SEE_OTHER);
    }

    private function runRepoManagerClean(bool $dryRun): Process
    {
        $cmd = ['sudo', '/var/repo/repo-manager.sh', '-p', '--quiet', '1'];
        if ($dryRun) {
            $cmd[] = '--dry_run';
            $cmd[] = '1';
        }
        $process = new Process($cmd);
        $process->setTimeout(600);
        $process->run();

        return $process;
    }

    /**
     * Retire de la base les debs dont le fichier a été supprimé par le nettoyage
     * (fichier absent ET une autre version du même paquet, sur la même distribution, a encore son fichier).
     * Les entrées "problème d'upload" d'un paquet sans autre version ne sont pas touchées.
     */
    private function removeSupersededOrphans(DebsRepository $debsRepository): int
    {
        $debsDirectory = $this->getParameter('debs_directory');
        $present = [];
        $missing = [];
        foreach ($debsRepository->findAll() as $deb) {
            if (!$deb->getSystem()) {
                continue;
            }
            $system = $deb->getSystem()->getSystem();
            $key = $system . '|' . $deb->getName();
            if (is_file($debsDirectory . '/' . $system . '/' . $deb->getFile())) {
                $present[$key] = true;
            } else {
                $missing[$key][] = $deb;
            }
        }
        $entityManager = $this->managerRegistry->getManager();
        $removed = 0;
        foreach ($missing as $key => $debs) {
            if (!isset($present[$key])) {
                continue;
            }
            foreach ($debs as $deb) {
                $entityManager->remove($deb);
                $removed++;
            }
        }
        $entityManager->flush();

        return $removed;
    }

    #[Route(path: '/new', name: 'app_debs_new', methods: ['GET', 'POST'])]
    public function new(Request $request, DebsRepository $debsRepository, ActionLogger $logger, DistributionRemovalStatus $removalStatus): Response
    {
        $deb = new Debs();
        $form = $this->createForm(DebsType::class, $deb);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {

            $system_id = $form->get('System')->getviewData();
            $reposys = $this->managerRegistry->getRepository(OS::class);
            $system = $reposys->findOneBy(array('id' => $system_id))->getSystem();
            $file = $form->get('File')->getData();
            $fileName = $file->getClientOriginalName();
            $debs_directory = $this->getParameter('debs_directory');
            try {
                $file->move(
                    "$debs_directory/$system",
                    $fileName
                );
            } catch (FileException $e) {
            }
            $entityManager = $this->managerRegistry->getManager();
            list($name,$version)=explode('_',$fileName);
            $deb->setDate(new \DateTime());
            $deb->setName($name);
            $deb->setVersion($version);
            $deb->setFile($fileName);
            $entityManager->persist($deb);
            $entityManager->flush();
// Mise à jour de la base pour update_testing_custom pour indiqué que le répo n'est plus à jour
            $action = "update_testing_custom" ;
            $repo = $this->managerRegistry->getRepository(GestionsRep::class);
            $iddepostat = $repo->findOneBy(array('Action' => $action, 'System' => $system_id));
            $maj = 1;
            $entityManager = $this->managerRegistry->getManager();
            $updatedepotstatus = $entityManager->getRepository(GestionsRep::class)->find($iddepostat);
            $updatedepotstatus->setMaj($maj);
            $entityManager->flush();
            // Debut log
            $log_deb_name = $deb->getName();
            $log_deb_vers = $deb->getVersion();
            $log_deb_os = $deb->getSystem()->getSystem();
            $logger->logf(
                'Ajout',            // action : Ajout, Modification, Suppression, Mise à jour
                'Gestion des packages', 'Package : %s - %s : %s', $log_deb_os, $log_deb_name, $log_deb_vers);
            // Fin log
            $debsRepository->add($deb);
            if ($form->getClickedButton() && 'saveAndAdd' === $form->getClickedButton()->getName()) {
                return $this->redirectToRoute('app_debs_new', [], Response::HTTP_SEE_OTHER);
            }
            elseif ($form->getClickedButton() && 'saveAndConstruct' === $form->getClickedButton()->getName()) {
                $action = "update_testing_custom" ;
                // Pas de reconstruction pendant la suppression d'une distribution : le deb est enregistré,
                // la construction se relancera depuis la page des dépôts une fois la suppression terminée
                if ($running = $removalStatus->getRunning()) {
                    $this->addFlash('warning', $this->t('Deb enregistré.') . ' ' . $removalStatus->blockedMessage($running));
                    return $this->redirectToRoute('gestions_rep_index', [], Response::HTTP_SEE_OTHER);
                }
                // Même lancement que le bouton « Mettre à jour » de la page des dépôts (état, journal,
                // repo-manager.sh détaché). L'ancien mécanisme (fichier déposé dans /var/repo/incron,
                // surveillé par systemd) n'existe pas dans le conteneur : la construction ne partait jamais.
                return $this->redirectToRoute('gestions_rep_management', ['action' => $action, 'system' => $system], Response::HTTP_SEE_OTHER);
            }
            else {
                return $this->redirectToRoute('app_debs_index', [], Response::HTTP_SEE_OTHER);
            }
        }

        return $this->render('debs/new.html.twig', [
            'deb' => $deb,
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/{id}', name: 'app_debs_show', methods: ['GET'])]
    public function show(Debs $deb): Response
    {
        return $this->render('debs/show.html.twig', [
            'deb' => $deb,
        ]);
    }

    #[Route(path: '/{id}/edit', name: 'app_debs_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Debs $deb, DebsRepository $debsRepository): Response
    {
        $form = $this->createForm(DebsType::class, $deb);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $debsRepository->add($deb);
            return $this->redirectToRoute('app_debs_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('debs/edit.html.twig', [
            'deb' => $deb,
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/{id}', name: 'app_debs_delete', methods: ['POST'])]
    public function delete(Request $request, Debs $deb, DebsRepository $debsRepository, $id, ActionLogger $logger): Response
    {
        if ($this->isCsrfTokenValid('delete'.$deb->getId(), $request->request->get('_token'))) {
            $repo_debs = $this->managerRegistry->getRepository(Debs::class);
            $file = $repo_debs->findOneBy(array('id' => $id))->getFile();
            $pkg = $repo_debs->findOneBy(array('id' => $id))->getName();
            $pkg_vers = $repo_debs->findOneBy(array('id' => $id))->getVersion();
            $os_id = $repo_debs->findOneBy(array('id' => $id))->getSystem();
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
            // Debut log
            $log_deb_name = $deb->getName();
            $log_deb_vers = $deb->getVersion();
            $log_deb_os = $deb->getSystem()->getSystem();
            $logger->logf(
                'Suppression',            // action : Ajout, Modification, Suppression, Mise à jour
                'Gestion des packages', 'Package : %s - %s : %s', $log_deb_os, $log_deb_name, $log_deb_vers);
            // Fin log
            $entityManager->flush();
            $action = "remove_testing_deb" ;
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

        return $this->redirectToRoute('app_debs_index', [], Response::HTTP_SEE_OTHER);
    }
}
