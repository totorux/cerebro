<?php

namespace App\Controller;

use Doctrine\Persistence\ManagerRegistry;
use App\Entity\Services;
use App\Entity\Applications;
use App\Entity\Partages;
use App\Entity\Utilisateurs;
use App\Form\ServicesType;
use App\Repository\ServicesRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use App\Service\ActionLogger; // Pour Log
#[Route(path: '/admin/services')]
class ServicesController extends AbstractController
{
    use \App\Controller\Traits\TraductionTrait;

    public function __construct(private readonly ManagerRegistry $managerRegistry)
    {
    }

    #[Route(path: '/', name: 'services_index', methods: ['GET'])]
    public function index(ServicesRepository $servicesRepository): Response
    {
        $repo_services = $this->managerRegistry->getRepository(Services::class);
        $idsrv = $repo_services->findOneBy(array('Nom' => 'EnAttente'));
        if ( empty($idsrv)){
          $entityManager = $this->managerRegistry->getManager();
          $service = new Services();
          $service = $service->setNom('EnAttente');
          $entityManager->persist($service);
          $entityManager->flush();
        }
        return $this->render('services/index.html.twig', [
            'services' => $servicesRepository->findAll(),
        ]);
    }

    #[Route(path: '/new', name: 'services_new', methods: ['GET', 'POST'])]
    public function new(Request $request, ActionLogger $logger): Response
    {
        $service = new Services();
        $form = $this->createForm(ServicesType::class, $service);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager = $this->managerRegistry->getManager();
            $entityManager->persist($service);
            $entityManager->flush();
            // Debut log
            $site = $service->getNom();
            $logger->logf(
                'Ajout',            // action : Ajout, Modification, Suppression, Mise à jour
                'Gestion des services', 'Service : %s', $site);
            // Fin log
            return $this->redirectToRoute('services_index');
        }

        return $this->render('services/new.html.twig', [
            'service' => $service,
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/{id}', name: 'services_show', methods: ['GET'])]
    public function show(Services $service): Response
    {
        return $this->render('services/show.html.twig', [
            'service' => $service,
        ]);
    }

    #[Route(path: '/{id}/edit', name: 'services_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Services $service, ActionLogger $logger): Response
    {
        $form = $this->createForm(ServicesType::class, $service);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->managerRegistry->getManager()->flush();
            // Debut log
            $site = $service->getNom();
            $logger->logf(
                'Modification',            // action : Ajout, Modification, Suppression, Mise à jour
                'Gestion des services', 'Service : %s', $site);
            // Fin log
            return $this->redirectToRoute('services_index', [
                'id' => $service->getId(),
            ]);
        }

        return $this->render('services/edit.html.twig', [
            'service' => $service,
            'form' => $form->createView(),
            // Fenêtre « Attribuer » : tous les utilisateurs, avec leurs groupes / "Assign" window: every user, with groups
            'tous_utilisateurs' => $this->managerRegistry->getRepository(Utilisateurs::class)->findBy([], ['Nom' => 'ASC']),
            'tous_partages' => $this->managerRegistry->getRepository(Partages::class)->findBy([], ['NomPartage' => 'ASC']),
            'toutes_applications' => $this->managerRegistry->getRepository(Applications::class)->findBy([], ['Nom' => 'ASC']),
        ]);
    }

    /** Droit de la rubrique concernée, en plus de celui des services / Right of the rubric concerned, besides services */
    private const DROITS_ATTRIBUTION = ['utilisateurs' => 'global.services', 'partages' => 'partages.attribution', 'applications' => 'applications.attribution'];

    /**
     * Utilisateurs, partages ou applications d'un groupe (fenêtres à double liste de la page du groupe).
     *   - utilisateurs, applications : plusieurs groupes possibles ; l'ajout garde les autres, le retrait n'enlève que celui-ci ;
     *   - partages : un seul groupe par partage ; l'ajout le déplace de son groupe actuel, le retrait le laisse sans groupe.
     * EN: users, shares or applications of a group. Users and applications can be in several groups; a share
     *     belongs to one group only (added: moved from its group; removed: left without group).
     */
    #[Route(path: '/{id}/attribuer/{type}', name: 'services_attribuer', methods: ['POST'], defaults: ['type' => 'utilisateurs'], requirements: ['type' => 'utilisateurs|partages|applications'])]
    public function attribuer(Request $request, Services $service, string $type, ActionLogger $logger): Response
    {
        $retour = $this->redirectToRoute('services_edit', ['id' => $service->getId()], Response::HTTP_SEE_OTHER);
        if (!$this->isCsrfTokenValid('attribuer_' . $type . $service->getId(), $request->request->get('_token'))) {
            return $retour;
        }
        if (!$this->isGranted('OUTIL_MODIFICATION', self::DROITS_ATTRIBUTION[$type])) {
            $this->addFlash('danger', $this->t('Vous n\'avez pas le droit de modifier cette attribution.'));

            return $retour;
        }
        $choisis = array_map('intval', (array) $request->request->all('ids'));
        $ajoutes = $retires = [];
        switch ($type) {
            case 'utilisateurs':
                $classe = Utilisateurs::class;
                $actuels = $service->getUtilisateurs()->toArray();
                $dans = fn ($e) => $e->getService()->contains($service);
                $ajouter = fn ($e) => $e->addService($service);
                $retirer = fn ($e) => $e->removeService($service);
                $nom = fn ($e) => (string) $e->getNom();
                break;
            case 'applications':
                $classe = Applications::class;
                $actuels = $service->getApplications()->toArray();
                $dans = fn ($e) => $e->getIdServices()->contains($service);
                $ajouter = fn ($e) => $e->addIdService($service);
                $retirer = fn ($e) => $e->removeIdService($service);
                $nom = fn ($e) => (string) $e->getNom();
                break;
            default:
                $classe = Partages::class;
                $actuels = $service->getPartages()->toArray();
                $dans = fn ($e) => $e->getIdService() === $service;
                $ajouter = fn ($e) => $e->setIdService($service);
                $retirer = fn ($e) => $e->setIdService(null);
                $nom = fn ($e) => (string) $e->getNomPartage();
        }
        foreach ($choisis ? $this->managerRegistry->getRepository($classe)->findBy(['id' => $choisis]) : [] as $e) {
            if (!$dans($e)) {
                $ajouter($e);
                $ajoutes[] = $nom($e);
            }
        }
        foreach ($actuels as $e) {
            if (!in_array($e->getId(), $choisis, true)) {
                $retirer($e);
                $retires[] = $nom($e);
            }
        }
        if (!$ajoutes && !$retires) {
            return $retour;
        }
        $this->managerRegistry->getManager()->flush();
        $libelles = ['utilisateurs' => 'Utilisateurs', 'partages' => 'Partages', 'applications' => 'Applications'];
        $logger->logf('Modification', 'Gestion des services', '%s du groupe %s : ajoutés %s ; retirés %s', $libelles[$type], $service->getNom(),
            $ajoutes ? implode(', ', $ajoutes) : 'aucun', $retires ? implode(', ', $retires) : 'aucun');
        $messages = [
            'utilisateurs' => '%groupe% : %a% utilisateur(s) ajouté(s), %r% retiré(s).',
            'partages' => '%groupe% : %a% partage(s) ajouté(s), %r% retiré(s).',
            'applications' => '%groupe% : %a% application(s) ajoutée(s), %r% retirée(s).',
        ];
        $this->addFlash('success', $this->t($messages[$type], ['%groupe%' => $service->getNom(), '%a%' => count($ajoutes), '%r%' => count($retires)]));

        return $retour;
    }

    #[Route(path: '/{id}', name: 'services_delete', methods: ['DELETE'])]
    public function delete(Request $request, Services $service, ActionLogger $logger): Response
    {
        if ($this->isCsrfTokenValid('delete'.$service->getId(), $request->request->get('_token'))) {
            $entityManager = $this->managerRegistry->getManager();
            $entityManager->remove($service);
            $entityManager->flush();
            // Debut log
            $site = $service->getNom();
            $logger->logf(
                'Suppression',            // action : Ajout, Modification, Suppression, Mise à jour
                'Gestion des services', 'Service : %s', $site);
            // Fin log
        }

        return $this->redirectToRoute('services_index');
    }
}
