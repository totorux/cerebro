<?php

namespace App\Controller;

use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Doctrine\Persistence\ManagerRegistry;
use App\Entity\Certificate;
use App\Form\CertificateType;
use App\Repository\CertificateRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use App\Service\ActionLogger; // Pour Log
#[Route(path: '/admin/certificate')]
class CertificateController extends AbstractController
{
    public function __construct(private readonly ManagerRegistry $managerRegistry)
    {
    }

    #[Route(path: '/', name: 'certificate_index', methods: ['GET'])]
    public function index(CertificateRepository $certificateRepository): Response
    {
        return $this->render('certificate/index.html.twig', [
            'certificates' => $certificateRepository->findAll(),
        ]);
    }

    #[Route(path: '/new', name: 'certificate_new', methods: ['GET', 'POST'])]
    public function new(Request $request, ActionLogger $logger): Response
    {
        $certificate = new Certificate();
        $form = $this->createForm(CertificateType::class, $certificate);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {

            $file = $form->get('Fichier')->getData();
            $fileName = $file->getClientOriginalName();
            try {
                $file->move(
                    $this->getParameter('cert_directory'),
                    $fileName
                );
            } catch (FileException $e) {
            }

            $entityManager = $this->managerRegistry->getManager();
            $certificate->setFichier($fileName);
            $entityManager->persist($certificate);
            $entityManager->flush();
            // Debut log
            $log_nom = $certificate->getNom();
            $log_file = $certificate->getFichier();
            $logger->logf(
                'Ajout',            // action : Ajout, Modification, Suppression, Mise à jour
                'Gestion des certificats', 'Nom : %s : %s', $log_nom, $log_file);
            // Fin log
            return $this->redirectToRoute('certificate_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('certificate/new.html.twig', [
            'certificate' => $certificate,
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/{id}', name: 'certificate_show', methods: ['GET'])]
    public function show(Certificate $certificate): Response
    {
        return $this->render('certificate/show.html.twig', [
            'certificate' => $certificate,
        ]);
    }

    #[Route(path: '/{id}/edit', name: 'certificate_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Certificate $certificate, ActionLogger $logger): Response
    {
        $form = $this->createForm(CertificateType::class, $certificate);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->managerRegistry->getManager()->flush();

            return $this->redirectToRoute('certificate_index', [], Response::HTTP_SEE_OTHER);
        }
            // Debut log
            $log_nom = $certificate->getNom();
            $log_file = $certificate->getFichier();
            $logger->logf(
                'Modification',            // action : Ajout, Modification, Suppression, Mise à jour
                'Gestion des certificats', 'Nom : %s : %s', $log_nom, $log_file);
            // Fin log
        return $this->render('certificate/edit.html.twig', [
            'certificate' => $certificate,
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/{id}', name: 'certificate_delete', methods: ['POST'])]
    public function delete(Request $request, Certificate $certificate, ActionLogger $logger): Response
    {
        if ($this->isCsrfTokenValid('delete'.$certificate->getId(), $request->request->get('_token'))) {
            $entityManager = $this->managerRegistry->getManager();
            $entityManager->remove($certificate);
            $entityManager->flush();
            // Debut log
            $log_nom = $certificate->getNom();
            $log_file = $certificate->getFichier();
            $logger->logf(
                'Suppression',            // action : Ajout, Modification, Suppression, Mise à jour
                'Gestion des certificats', 'Nom : %s : %s', $log_nom, $log_file);
            // Fin log
        }

        return $this->redirectToRoute('certificate_index', [], Response::HTTP_SEE_OTHER);
    }
}
