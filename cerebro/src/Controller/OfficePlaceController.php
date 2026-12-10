<?php

namespace App\Controller;

use App\Entity\OfficePlace;
use App\Entity\Ordinateur;
use App\Entity\Printer;
use App\Form\OfficePlaceType;
use App\Repository\OfficePlaceRepository;
use App\Service\ActionLogger;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route(path: '/admin/office')]
class OfficePlaceController extends AbstractController
{
    use \App\Controller\Traits\TraductionTrait;

    /** Lieu de transit : ses imprimantes ne sont jamais envoyées aux postes / Transit place: its printers are never sent */
    public const EN_ATTENTE = 'EnAttente';
    #[Route(path: '/', name: 'app_office_place_index', methods: ['GET'])]
    public function index(OfficePlaceRepository $officePlaceRepository): Response
    {
        return $this->render('office_place/index.html.twig', [
            'office_places' => $officePlaceRepository->findAll(),
        ]);
    }

    #[Route(path: '/new', name: 'app_office_place_new', methods: ['GET', 'POST'])]
    public function new(Request $request, OfficePlaceRepository $officePlaceRepository): Response
    {
        $officePlace = new OfficePlace();
        $form = $this->createForm(OfficePlaceType::class, $officePlace);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $officePlaceRepository->add($officePlace);
            return $this->redirectToRoute('app_office_place_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('office_place/new.html.twig', [
            'office_place' => $officePlace,
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/{id}', name: 'app_office_place_show', methods: ['GET'])]
    public function show(OfficePlace $officePlace, EntityManagerInterface $em): Response
    {
        // Listes de la fenêtre « Attribuer » : tous les éléments, avec leur lieu actuel
        // EN: lists of the "Assign" window: every item, with its current place
        return $this->render('office_place/show.html.twig', [
            'office_place' => $officePlace,
            'en_attente' => strcasecmp((string) $officePlace->getName(), self::EN_ATTENTE) === 0,
            'toutes_imprimantes' => $em->getRepository(Printer::class)->findBy([], ['Name' => 'ASC']),
            'tous_postes' => $em->getRepository(Ordinateur::class)->findBy([], ['Nom' => 'ASC']),
        ]);
    }

    /**
     * Attribution des imprimantes ou des postes d'un lieu (fenêtre à double liste de la fiche du lieu).
     * Un élément ajouté quitte son lieu actuel ; un élément retiré passe dans le lieu EnAttente (créé s'il manque).
     * EN: assignment of the printers or computers of a place. An added item leaves its current place;
     *     a removed item goes to the EnAttente place (created when missing).
     */
    #[Route(path: '/{id}/attribuer/{type}', name: 'app_office_place_attribuer', methods: ['POST'], requirements: ['type' => 'imprimantes|postes'])]
    public function attribuer(Request $request, OfficePlace $officePlace, string $type, EntityManagerInterface $em, ActionLogger $logger): Response
    {
        // Retour sur la page d'où vient la fenêtre (fiche ou modification) / Back to the page the window came from
        $retour = $this->redirectToRoute($request->request->get('retour') === 'edit' ? 'app_office_place_edit' : 'app_office_place_show',
            ['id' => $officePlace->getId()], Response::HTTP_SEE_OTHER);
        if (!$this->isCsrfTokenValid('attribuer_' . $type . $officePlace->getId(), $request->request->get('_token'))) {
            return $retour;
        }
        if (strcasecmp((string) $officePlace->getName(), self::EN_ATTENTE) === 0) {
            $this->addFlash('warning', $this->t('Le lieu EnAttente reçoit les éléments retirés des autres lieux : attribuez-les depuis leur nouveau lieu.'));

            return $retour;
        }
        $classe = $type === 'imprimantes' ? Printer::class : Ordinateur::class;
        $choisis = array_map('intval', (array) $request->request->all('ids'));
        $actuels = $type === 'imprimantes' ? $officePlace->getPrinters()->toArray() : $officePlace->getOrdinateurs()->toArray();
        $idsActuels = array_map(fn ($e) => $e->getId(), $actuels);

        $ajoutes = $retires = [];
        foreach ($choisis ? $em->getRepository($classe)->findBy(['id' => $choisis]) : [] as $e) {
            if (!in_array($e->getId(), $idsActuels, true)) {
                $e->setOffice($officePlace);
                $ajoutes[] = $type === 'imprimantes' ? $e->getName() : $e->getNom();
            }
        }
        $aRetirer = array_filter($actuels, fn ($e) => !in_array($e->getId(), $choisis, true));
        if ($aRetirer) {
            $attente = $em->getRepository(OfficePlace::class)->findOneBy(['Name' => self::EN_ATTENTE]);
            if ($attente === null) {
                $attente = (new OfficePlace())->setName(self::EN_ATTENTE);
                $em->persist($attente);
            }
            foreach ($aRetirer as $e) {
                $e->setOffice($attente);
                $retires[] = $type === 'imprimantes' ? $e->getName() : $e->getNom();
            }
        }
        if (!$ajoutes && !$retires) {
            return $retour;
        }
        $em->flush();

        $libelle = $type === 'imprimantes' ? 'Imprimantes' : 'Postes';
        $logger->logf('Modification', 'Lieux / bureaux', '%s du lieu %s : ajoutés %s ; retirés vers EnAttente %s', $libelle, $officePlace->getName(),
            $ajoutes ? implode(', ', $ajoutes) : 'aucun', $retires ? implode(', ', $retires) : 'aucun');
        $this->addFlash('success', $this->t($type === 'imprimantes'
            ? '%lieu% : %a% imprimante(s) ajoutée(s), %r% retirée(s) (placées dans EnAttente).'
            : '%lieu% : %a% poste(s) ajouté(s), %r% retiré(s) (placés dans EnAttente).',
            ['%lieu%' => $officePlace->getName(), '%a%' => count($ajoutes), '%r%' => count($retires)]));

        return $retour;
    }

    #[Route(path: '/{id}/edit', name: 'app_office_place_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, OfficePlace $officePlace, OfficePlaceRepository $officePlaceRepository, EntityManagerInterface $em): Response
    {
        $form = $this->createForm(OfficePlaceType::class, $officePlace);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $officePlaceRepository->add($officePlace);
            return $this->redirectToRoute('app_office_place_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('office_place/edit.html.twig', [
            'office_place' => $officePlace,
            'form' => $form->createView(),
            // Attribution des imprimantes et des postes, comme sur la fiche / Assignment, as on the place page
            'en_attente' => strcasecmp((string) $officePlace->getName(), self::EN_ATTENTE) === 0,
            'toutes_imprimantes' => $em->getRepository(Printer::class)->findBy([], ['Name' => 'ASC']),
            'tous_postes' => $em->getRepository(Ordinateur::class)->findBy([], ['Nom' => 'ASC']),
        ]);
    }

    #[Route(path: '/{id}', name: 'app_office_place_delete', methods: ['DELETE'])]
    public function delete(Request $request, OfficePlace $officePlace, OfficePlaceRepository $officePlaceRepository): Response
    {
        if ($this->isCsrfTokenValid('delete'.$officePlace->getId(), $request->request->get('_token'))) {
            $officePlaceRepository->remove($officePlace);
        }

        return $this->redirectToRoute('app_office_place_index', [], Response::HTTP_SEE_OTHER);
    }
}
