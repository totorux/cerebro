<?php

namespace App\Controller;

use Doctrine\Persistence\ManagerRegistry;
use App\Entity\Printer;
use App\Form\PrinterType;
use App\Form\PrinterToComputerType;
use App\Repository\PrinterRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use App\Service\ActionLogger; // Pour Log
use App\Service\AffectationImprimante;
#[Route(path: '/admin/printer')]
class PrinterController extends AbstractController
{
    use Traits\TraductionTrait;

    public function __construct(private readonly ManagerRegistry $managerRegistry)
    {
    }

    #[Route(path: '/', name: 'app_printer_index', methods: ['GET'])]
    public function index(PrinterRepository $printerRepository, AffectationImprimante $affectation): Response
    {
        $printers = $printerRepository->findAll();

        return $this->render('printer/index.html.twig', [
            'printers' => $printers,
            // Postes qui reçoivent chaque imprimante (directs, par le lieu) / Computers receiving each printer
            'affectations' => $affectation->nombres($printers),
        ]);
    }

    #[Route(path: '/new', name: 'app_printer_new', methods: ['GET', 'POST'])]
    public function new(Request $request, PrinterRepository $printerRepository, ActionLogger $logger): Response
    {
        $printer = new Printer();
        $form = $this->createForm(PrinterType::class, $printer);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager = $this->managerRegistry->getManager();
            $InventoryNumber = str_replace(" ","_",$form->get('InventoryNumber')->getviewData());
            $printer->setInventoryNumber($InventoryNumber);
            $Name = str_replace(" ","_",$form->get('Name')->getviewData());
            $printer->setName($Name);
            $entityManager->persist($printer);
            $entityManager->flush();
            // Debut log
            $log_i_num = $printer->getInventoryNumber();
            $log_nom = $printer->getName();
            $log_model = $printer->getModel()?->getRef() ?? '-';
            $log_service = $printer->getOffice()?->getName() ?? '-';
            if ($printer->getPublished() == 1 ) {
                $log_pub = "Publié";
            }
            else {
                $log_pub = "Non publié";
            }
            $logger->logf(
                'Ajout',            // action : Ajout, Modification, Suppression, Mise à jour
                'Gestion des imprimantes', 'Printer : %s : %s : %s : %s : %s', $log_i_num, $log_nom, $log_model, $log_service, $log_pub);
            // Fin log
            $printerRepository->add($printer);
            return $this->redirectToRoute('app_printer_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('printer/new.html.twig', [
            'printer' => $printer,
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/{id}', name: 'app_printer_show', methods: ['GET'])]
    public function show(Printer $printer): Response
    {
        return $this->render('printer/show.html.twig', [
            'printer' => $printer,
        ]);
    }

    #[Route(path: '/{id}/edit', name: 'app_printer_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Printer $printer, PrinterRepository $printerRepository, ActionLogger $logger): Response
    {
        $form = $this->createForm(PrinterType::class, $printer);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Debut log
            $log_i_num = $printer->getInventoryNumber();
            $log_nom = $printer->getName();
            $log_model = $printer->getModel()?->getRef() ?? '-';
            $log_service = $printer->getOffice()?->getName() ?? '-';
            if ($printer->getPublished() == 1 ) {
                $log_pub = "Publié";
            }
            else {
                $log_pub = "Non publié";
            }
            $logger->logf(
                'Modification',            // action : Ajout, Modification, Suppression, Mise à jour
                'Gestion des imprimantes', 'Printer : %s : %s : %s : %s : %s', $log_i_num, $log_nom, $log_model, $log_service, $log_pub);
            // Fin log
            $printerRepository->add($printer);
            return $this->redirectToRoute('app_printer_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('printer/edit.html.twig', [
            'printer' => $printer,
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/{id}/to_computer', name: 'app_printer_to_comp_edit', methods: ['GET', 'POST'])]
    public function app_printer_to_comp_edit(Request $request, Printer $printer, PrinterRepository $printerRepository, ActionLogger $logger, AffectationImprimante $affectation): Response
    {
        // Fiche de l'imprimante : caractéristiques à gauche, affectation aux postes à droite
        // EN: printer page: details on the left, assignment to computers on the right
        $avant = [];
        foreach ($printer->getComputer() as $o) {
            $avant[$o->getId()] = $o;
        }
        $form = $this->createForm(PrinterToComputerType::class, $printer);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $printerRepository->add($printer);
            $apres = [];
            foreach ($printer->getComputer() as $o) {
                $apres[$o->getId()] = $o;
            }
            // Journal : chaque ajout et chaque retrait / Log: every addition and every removal
            $ajouts = array_diff_key($apres, $avant);
            $retraits = array_diff_key($avant, $apres);
            foreach ($ajouts as $o) {
                $logger->logf('Attribution', 'Gestion des imprimantes', 'Imprimante : %s : %s : Ordinateur : %s %s',
                    $printer->getInventoryNumber(), $printer->getName(), $o->getNumS(), $o->getNom());
            }
            foreach ($retraits as $o) {
                $logger->logf('Suppression', 'Gestion des imprimantes', 'Imprimante : %s : %s : Ordinateur retiré : %s %s',
                    $printer->getInventoryNumber(), $printer->getName(), $o->getNumS(), $o->getNom());
            }
            if ($ajouts || $retraits) {
                $this->addFlash('success', $this->t('%name% : %ajouts% poste(s) ajouté(s), %retraits% retiré(s).', [
                    '%name%' => $printer->getName(), '%ajouts%' => count($ajouts), '%retraits%' => count($retraits),
                ]));
            } else {
                $this->addFlash('info', $this->t('Aucun changement d\'affectation.'));
            }

            return $this->redirectToRoute('app_printer_to_comp_edit', ['id' => $printer->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('printer/editcomputer.html.twig', [
            'printer' => $printer,
            'form' => $form->createView(),
            'affectation' => $affectation->pour($printer),
        ]);
    }

    #[Route(path: '/{id}', name: 'app_printer_delete', methods: ['DELETE'])]
    public function delete(Request $request, Printer $printer, PrinterRepository $printerRepository, ActionLogger $logger): Response
    {
        if ($this->isCsrfTokenValid('delete'.$printer->getId(), $request->request->get('_token'))) {
            // Debut log
            $log_i_num = $printer->getInventoryNumber();
            $log_nom = $printer->getName();
            
            $log_model = $printer->getModel()?->getRef() ?? '-';
            $log_service = $printer->getOffice()?->getName() ?? '-';
            $logger->logf(
                'Suppression',            // action : Ajout, Modification, Suppression, Mise à jour
                'Gestion des imprimantes', 'Printer : %s : %s : %s : %s', $log_i_num, $log_nom, $log_model, $log_service);
            // Fin log
            $printerRepository->remove($printer);
        }

        return $this->redirectToRoute('app_printer_index', [], Response::HTTP_SEE_OTHER);
    }
}
