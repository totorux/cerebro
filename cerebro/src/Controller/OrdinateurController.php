<?php

namespace App\Controller;

use Doctrine\Persistence\ManagerRegistry;
use App\Entity\Ordinateur;
use App\Form\OrdinateurType;
use App\Form\OrdinateurToPrinterType;
use App\Form\OrdinateurToPrinterNewType;
use App\Repository\OrdinateurRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use App\Service\ActionLogger; // Pour Log
use App\Service\ClePoste;
#[Route(path: '/admin/ordinateur')]
class OrdinateurController extends AbstractController
{
    public function __construct(private readonly ManagerRegistry $managerRegistry)
    {
    }

    #[Route(path: '/', name: 'ordinateur_index', methods: ['GET'])]
    public function index(OrdinateurRepository $ordinateurRepository): Response
    {
        return $this->render('ordinateur/index.html.twig', [
            'ordinateurs' => $ordinateurRepository->findAll(),
        ]);
    }

    #[Route(path: '/new', name: 'ordinateur_new', methods: ['GET', 'POST'])]
    public function new(Request $request, ActionLogger $logger): Response
    {
        $ordinateur = new Ordinateur();
        $form = $this->createForm(OrdinateurType::class, $ordinateur);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager = $this->managerRegistry->getManager();
            $entityManager->persist($ordinateur);
            $entityManager->flush();
            // Debut log
            $attNames = [];
            foreach ($ordinateur->getUtilisateurs() as $attr) {
                $attNames[] = $attr->getNom();
            }
            $log_user = implode(', ', $attNames);

            $office = $ordinateur->getOffice();
            $log_service = (is_object($office) && method_exists($office, 'getNom')) ? $office->getNom() : '';

            $log_name = $ordinateur->getNom();
            $log_inv = $ordinateur->getNumS();
            if ($ordinateur->getLoked() == 1) {
                $log_ver = "VERROUILLÉ";
            }
            else {
                $log_ver = "";
            }
            
            $logger->logf(
                'Ajout',            // action : Ajout, Modification, Suppression, Mise à jour
                'Gestion des postes', 'User : %s _ %s : %s : %s : %s', $log_inv, $log_name, $log_ver, $log_user, $log_service);
            // Fin log
            return $this->redirectToRoute('ordinateur_index');
        }

        return $this->render('ordinateur/new.html.twig', [
            'ordinateur' => $ordinateur,
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/computer_to_printer', name: 'app_computer_to_printer_new', methods: ['GET', 'POST'])]
    public function app_computer_to_printer_new(Request $request, OrdinateurRepository $ordinateurRepository, ActionLogger $logger): Response
    {
    // Pas de data_class, on récupère les données “brutes”
    $form = $this->createForm(OrdinateurToPrinterNewType::class);
    $form->handleRequest($request);

    if ($form->isSubmitted() && $form->isValid()) {
        // Récupérer les données du formulaire
        $data = $form->getData(); // tableau ['ordinateur' => ..., 'printers' => [...]]
        
        /** @var Ordinateur $ordinateur */
        $ordinateur = $data['ordinateur'];
        /** @var Printer[] $printers */
        $printers = $data['printers'] ?? [];

        // Réinitialiser les imprimantes existantes si besoin
        foreach ($ordinateur->getPrinters() as $existingPrinter) {
            $existingPrinter->removeComputer($ordinateur);
        }
        $ordinateur->getPrinters()->clear();

        // Ajouter les nouvelles imprimantes sélectionnées
        foreach ($printers as $printer) {
            $ordinateur->addPrinter($printer);
        }

        // Persister les changements
        $entityManager = $this->managerRegistry->getManager();
        $entityManager->persist($ordinateur);
        $entityManager->flush();
            return $this->redirectToRoute('ordinateur_imprimantes_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('ordinateur/newprinter.html.twig', [
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/{id}', name: 'ordinateur_show', methods: ['GET'])]
    public function show(Ordinateur $ordinateur): Response
    {
        return $this->render('ordinateur/show.html.twig', [
            'ordinateur' => $ordinateur,
        ]);
    }

    /**
     * Clé de chiffrement des mots de passe du poste : accepter ou refuser la clé en attente, ou oublier la clé
     * (le prochain envoi du poste sera retenu, premier arrivé).
     * EN: computer password encryption key: accept or reject the pending key, or forget the key (next one kept).
     */
    #[Route(path: '/{id}/cle-mdp/{action}', name: 'ordinateur_cle_mdp', methods: ['POST'], requirements: ['action' => 'accepter|refuser|oublier'])]
    public function cleMdp(Request $request, Ordinateur $ordinateur, string $action, ClePoste $clePoste, ActionLogger $logger): Response
    {
        if ($this->isCsrfTokenValid('cle_mdp' . $ordinateur->getId(), (string) $request->request->get('_token'))) {
            $avant = substr((string) $ordinateur->getCleMdpEmpreinte(), 0, 16);
            if ($action === 'accepter' && $clePoste->accepterAttente($ordinateur)) {
                $logger->logf('Modification', 'Gestion des ordinateurs', 'Ordinateur : %s : clé de chiffrement remplacée (%s → %s)', $ordinateur->getNom(), $avant, substr((string) $ordinateur->getCleMdpEmpreinte(), 0, 16));
            } elseif ($action === 'refuser') {
                $clePoste->refuserAttente($ordinateur);
                $logger->logf('Modification', 'Gestion des ordinateurs', 'Ordinateur : %s : clé de chiffrement en attente refusée', $ordinateur->getNom());
            } elseif ($action === 'oublier') {
                $ordinateur->setCleMdp(null)->setCleMdpEmpreinte(null)->setCleMdpDate(null)->setCleMdpAttente(null)->setCleMdpAttenteDate(null);
                $logger->logf('Suppression', 'Gestion des ordinateurs', 'Ordinateur : %s : clé de chiffrement oubliée (%s), la prochaine reçue sera retenue', $ordinateur->getNom(), $avant);
            }
            $this->managerRegistry->getManager()->flush();
        }

        // Retour à la page d'où vient la demande (fiche ou édition) / Back to the page the request came from
        if ($request->request->get('retour') === 'edit') {
            return $this->redirect($this->generateUrl('ordinateur_edit', ['id' => $ordinateur->getId()]) . '#cle-mdp');
        }

        return $this->redirectToRoute('ordinateur_show', ['id' => $ordinateur->getId()]);
    }

    #[Route(path: '/{id}/edit', name: 'ordinateur_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Ordinateur $ordinateur, ActionLogger $logger): Response
    {
        $form = $this->createForm(OrdinateurType::class, $ordinateur);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->managerRegistry->getManager()->flush();
            // Debut log
            $attNames = [];
            foreach ($ordinateur->getUtilisateurs() as $attr) {
                if ($attr !== null) {
                    $attNames[] = $attr->getNom();
                }
            }
            $log_user = implode(', ', $attNames);

            $office = $ordinateur->getOffice();
            $log_service = (is_object($office) && method_exists($office, 'getNom')) ? $office->getNom() : '';

            $log_name = $ordinateur->getNom();
            $log_inv = $ordinateur->getNumS();
            if ($ordinateur->getLoked() == 1) {
                $log_ver = "VERROUILLÉ";
            }
            else {
                $log_ver = "";
            }
            
            $logger->logf(
                'Modification',            // action : Ajout, Modification, Suppression, Mise à jour
                'Gestion des postes', 'User : %s _ %s : %s : %s : %s', $log_inv, $log_name, $log_ver, $log_user, $log_service);
            // Fin log
            return $this->redirectToRoute('ordinateur_index');
        }

        return $this->render('ordinateur/edit.html.twig', [
            'ordinateur' => $ordinateur,
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/{id}/to_printer', name: 'app_computer_to_printer_edit', methods: ['GET', 'POST'])]
    public function app_computer_to_printer_edit(Request $request, Ordinateur $ordinateur, OrdinateurRepository $ordinateurRepository, ActionLogger $logger): Response
    {
        $form = $this->createForm(OrdinateurToPrinterType::class, $ordinateur);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $ordinateurRepository->add($ordinateur, true);
            $this->managerRegistry->getManager()->flush();
            // Début log
            $log_invnum = $ordinateur->getNumS();
            $log_nom = $ordinateur->getNom();

            foreach ($ordinateur->getPrinters() as $printer) {
                // $ordinateur est une instance de App\Entity\Ordinateur
                $log_printer = $printer->getInventoryNumber();
                $log_printer_name = $printer->getName();

                $logger->logf(
                    'Attribution',            // action : Ajout, Modification, Suppression, Mise à jour
                    'Gestion des imprimantes', 'Ordinateur : %s : %s : Imprimante : %s %s', $log_invnum, $log_nom, $log_printer, $log_printer_name);
            }
            // Fin log
            return $this->redirectToRoute('ordinateur_imprimantes_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('ordinateur/editprinter.html.twig', [
            'ordinateur' => $ordinateur,
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/{id}', name: 'ordinateur_delete', methods: ['DELETE'])]
    public function delete(Request $request, Ordinateur $ordinateur, ActionLogger $logger): Response
    {
        if ($this->isCsrfTokenValid('delete'.$ordinateur->getId(), $request->request->get('_token'))) {
            $entityManager = $this->managerRegistry->getManager();
            // Debut log
            $attNames = [];
            foreach ($ordinateur->getUtilisateurs() as $attr) {
                if ($attr !== null) {
                    $attNames[] = $attr->getNom();
                }
            }
            $log_user = implode(', ', $attNames);

            $office = $ordinateur->getOffice();
            $log_service = (is_object($office) && method_exists($office, 'getNom')) ? $office->getNom() : '';

            $log_name = $ordinateur->getNom();
            $log_inv = $ordinateur->getNumS();
            if ($ordinateur->getLoked() == 1) {
                $log_ver = "VERROUILLÉ";
            }
            else {
                $log_ver = "";
            }
            
            $logger->logf(
                'Suppression',            // action : Ajout, Modification, Suppression, Mise à jour
                'Gestion des postes', 'Ordinateur : %s _ %s : %s : %s : %s', $log_inv, $log_name, $log_ver, $log_user, $log_service);
            // Fin log
            $entityManager->remove($ordinateur);
            $entityManager->flush();
        }

        return $this->redirectToRoute('ordinateur_index');
    }
}
