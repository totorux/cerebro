<?php

namespace App\Controller;

use Doctrine\Persistence\ManagerRegistry;
use App\Entity\ImprimantesModeles;
use App\Form\ImprimantesModelesType;
use App\Repository\ImprimantesModelesRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use App\Service\ActionLogger; // Pour Log
#[Route(path: '/admin/imprimantes-modeles')]
class ImprimantesModelesController extends AbstractController
{
    public function __construct(private readonly ManagerRegistry $managerRegistry)
    {
    }

    #[Route(path: '/', name: 'imprimantes_modeles_index', methods: ['GET'])]
    public function index(ImprimantesModelesRepository $imprimantesModelesRepository): Response
    {
        return $this->render('imprimantes_modeles/index.html.twig', [
            'imprimantes_modeles' => $imprimantesModelesRepository->findAll(),
        ]);
    }

    #[Route(path: '/new', name: 'imprimantes_modeles_new', methods: ['GET', 'POST'])]
    public function new(Request $request, ActionLogger $logger): Response
    {
        $imprimantesModele = new ImprimantesModeles();
        $form = $this->createForm(ImprimantesModelesType::class, $imprimantesModele);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager = $this->managerRegistry->getManager();
            $entityManager->persist($imprimantesModele);
            $entityManager->flush();
            // Debut log
            $attNames = [];
            foreach ($imprimantesModele->getImprimantesPilotes() as $attr) {
                $attNames[] = $attr;
            }
            $att = implode(', ', $attNames);
            $user = $imprimantesModele->getRef();
            $logger->logf(
                'Ajout',            // action : Ajout, Modification, Suppression, Mise à jour
                'Gestion des modeles', 'Modèle : %s', $user, $att);
            // Fin log
            if ($form->getClickedButton() && 'saveAndAdd' === $form->getClickedButton()->getName()) {
                $idmodel = $form->getData()->getId();
                return $this->redirectToRoute('imprimantes_pilotes_newpilote', array('modele' => $idmodel));
            }
            else {
                return $this->redirectToRoute('imprimantes_modeles_index', [], Response::HTTP_SEE_OTHER);
            }
        }

        return $this->render('imprimantes_modeles/new.html.twig', [
            'imprimantes_modele' => $imprimantesModele,
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/{id}', name: 'imprimantes_modeles_show', methods: ['GET'])]
    public function show(ImprimantesModeles $imprimantesModele): Response
    {
        return $this->render('imprimantes_modeles/show.html.twig', [
            'imprimantes_modele' => $imprimantesModele,
        ]);
    }

    #[Route(path: '/{id}/edit', name: 'imprimantes_modeles_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, ImprimantesModeles $imprimantesModele, ActionLogger $logger): Response
    {
        // Valeurs avant modification, pour le journal / Values before change, for the log
        $avant = ['ref' => $imprimantesModele->getRef(), 'os' => $imprimantesModele->getOs()?->getSystem()];
        $form = $this->createForm(ImprimantesModelesType::class, $imprimantesModele);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->managerRegistry->getManager()->flush();
            // Journal : ce qui a changé (référence, OS) / Log: what changed
            $changements = [];
            if ($avant['ref'] !== $imprimantesModele->getRef()) {
                $changements[] = sprintf('référence %s → %s', $avant['ref'], $imprimantesModele->getRef());
            }
            if ($avant['os'] !== $imprimantesModele->getOs()?->getSystem()) {
                $changements[] = sprintf('OS %s → %s', $avant['os'], $imprimantesModele->getOs()?->getSystem());
            }
            $logger->logf('Modification', 'Gestion des modeles', 'Modèle %s : %s', $imprimantesModele->getRef(),
                $changements ? implode(' ; ', $changements) : 'aucun changement');
            return $this->redirectToRoute('imprimantes_modeles_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('imprimantes_modeles/edit.html.twig', [
            'imprimantes_modele' => $imprimantesModele,
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/{id}', name: 'imprimantes_modeles_delete', methods: ['POST'])]
    public function delete(Request $request, ImprimantesModeles $imprimantesModele, ActionLogger $logger): Response
    {
        if ($this->isCsrfTokenValid('delete'.$imprimantesModele->getId(), $request->request->get('_token'))) {
            // Configurations relevées avant la suppression (elles partent avec le modèle) / Configurations noted before removal
            $configurations = array_map(fn ($p) => (string) $p->getNom(), $imprimantesModele->getImprimantesPilotes()->toArray());
            $ref = $imprimantesModele->getRef();
            $os = $imprimantesModele->getOs()?->getSystem();
            $entityManager = $this->managerRegistry->getManager();
            $entityManager->remove($imprimantesModele);
            $entityManager->flush();
            $logger->logf('Suppression', 'Gestion des modeles', 'Modèle %s (%s) supprimé avec ses configurations : %s', $ref, $os,
                $configurations ? implode(', ', $configurations) : 'aucune');
        }

        return $this->redirectToRoute('imprimantes_modeles_index', [], Response::HTTP_SEE_OTHER);
    }
}
