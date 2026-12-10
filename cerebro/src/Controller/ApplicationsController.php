<?php

namespace App\Controller;

use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Doctrine\Persistence\ManagerRegistry;
use App\Entity\Applications;
use App\Form\ApplicationsType;
use App\Form\ApplicationsTypeEdit;
use App\Repository\ApplicationsRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\String\Slugger\AsciiSlugger;
use App\Service\ActionLogger; // Pour Log
use App\Service\AttributionUtilisateurs;
#[Route(path: '/admin/applications')]
class ApplicationsController extends AbstractController
{
    use Traits\TraductionTrait;
    use Traits\FicheAttributionTrait;

    public function __construct(private readonly ManagerRegistry $managerRegistry)
    {
    }

    #[Route(path: '/', name: 'applications_index', methods: ['GET'])]
    public function index(ApplicationsRepository $applicationsRepository, AttributionUtilisateurs $attribution): Response
    {
        $liste = $applicationsRepository->findAll();

        return $this->render('applications/index.html.twig', [
            'applications' => $liste,
            // Utilisateurs qui y ont accès (directs, par le service) / users who have access (direct, via service)
            'attributions' => $attribution->nombres($liste),
        ]);
    }

    #[Route(path: '/new', name: 'applications_new', methods: ['GET', 'POST'])]
    public function new(Request $request, ActionLogger $logger): Response
    {
        $application = new Applications();
        $form = $this->createForm(ApplicationsType::class, $application);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {

            $file = $form->get('Scripts')->getData();
            $fileName = $file->getClientOriginalName();
            try {
                $file->move(
                    $this->getParameter('app_directory'),
                    $fileName
                );
            } catch (FileException $e) {
            }

            $entityManager = $this->managerRegistry->getManager();
            $application->setScripts($fileName);
            $entityManager->persist($application);
            $entityManager->flush();
            // Debut log
            $app_name = $application->getNom();
            $logger->logf(
                'Ajout',            // action : Ajout, Modification, Suppression
                'Gestion des applications', 'Application : %s', $app_name);
            // Fin log
            return $this->redirectToRoute('applications_index');
        }

        return $this->render('applications/new.html.twig', [
            'application' => $application,
            'form' => $form->createView(),
        ]);
    }

    /** Fiche et attribution aux utilisateurs / details and user assignment */
    #[Route(path: '/{id}/fiche', name: 'applications_fiche', methods: ['GET', 'POST'])]
    public function fiche(Request $request, Applications $application, AttributionUtilisateurs $attribution, ActionLogger $logger): Response
    {
        return $this->ficheAttribution($request, $application, $attribution, $logger, 'applications/fiche.html.twig', 'applications_fiche', 'Gestion des applications', 'Application : ' . $application->getNom());
    }

    #[Route(path: '/{id}', name: 'applications_show', methods: ['GET'])]
    public function show(Applications $application): Response
    {
        return $this->render('applications/show.html.twig', [
            'application' => $application,
        ]);
    }

    #[Route(path: '/{id}/edit', name: 'applications_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Applications $application, ActionLogger $logger): Response
    {
        $app_nomfichier = $application->getScripts();
        $form = $this->createForm(ApplicationsTypeEdit::class, $application);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var UploadedFile $uploadedFile */
            $uploadedFile = $form['Scripts']->getData();
            if ($uploadedFile) {
              $destination = $this->getParameter('app_directory');
              $originalFilename = pathinfo($uploadedFile->getClientOriginalName(), PATHINFO_FILENAME);
              $newFilename = (new AsciiSlugger())->slug($originalFilename)->lower().".sh";
              $uploadedFile->move(
                $destination,
                $newFilename
              );
              $application->setScripts($newFilename);
            }
            $this->managerRegistry->getManager()->flush();
            // Debut log
            $app_name = $application->getNom();
            $logger->logf(
                'Modification',            // action : Ajout, Modification, Suppression
                'Gestion des applications', 'Application : %s', $app_name);
            // Fin log
            return $this->redirectToRoute('applications_index');
        }

        return $this->render('applications/edit.html.twig', [
            'application' => $application,
            'form' => $form->createView(),
            'app_nomfichier' => $app_nomfichier,
        ]);
    }

    #[Route(path: '/{id}', name: 'applications_delete', methods: ['DELETE'])]
    public function delete(Request $request, Applications $application, ActionLogger $logger): Response
    {
        if ($this->isCsrfTokenValid('delete'.$application->getId(), $request->request->get('_token'))) {
            // Debut log
            $app_name = $application->getNom();
            $logger->logf(
                'Suppression',            // action : Ajout, Modification, Suppression
                'Gestion des applications', 'Application : %s', $app_name);
            // Fin log
            $entityManager = $this->managerRegistry->getManager();
            $entityManager->remove($application);
            $entityManager->flush();
        }

        return $this->redirectToRoute('applications_index');
    }
}
