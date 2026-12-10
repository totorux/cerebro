<?php

namespace App\Controller;

use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Doctrine\Persistence\ManagerRegistry;
use App\Entity\ImprimantesPilotes;
use App\Entity\ImprimantesModeles;
use App\Entity\OS;
use App\Form\ImprimantesPilotesType;
use App\Form\ImprimantesPilotesModelesType;
use App\Form\ImprimantesPilotesTypeEdit;
use App\Repository\ImprimantesPilotesRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use App\Service\ActionLogger; // Pour Log
#[Route(path: '/admin/imprimantes-pilotes')]
class ImprimantesPilotesController extends AbstractController
{
    use \App\Controller\Traits\TraductionTrait;

    public function __construct(private readonly ManagerRegistry $managerRegistry)
    {
    }

    #[Route(path: '/', name: 'imprimantes_pilotes_index', methods: ['GET'])]
    public function index(ImprimantesPilotesRepository $imprimantesPilotesRepository): Response
    {
        return $this->render('imprimantes_pilotes/index.html.twig', [
            'imprimantes_pilotes' => $imprimantesPilotesRepository->findAll(),
        ]);
    }

    #[Route(path: '/new', name: 'imprimantes_pilotes_new', methods: ['GET', 'POST'])]
    public function new(Request $request, ActionLogger $logger): Response
    {
        $imprimantesPilote = new ImprimantesPilotes();
        $form = $this->createForm(ImprimantesPilotesType::class, $imprimantesPilote);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $modele = $form->get('Modeles')->getviewData();
            $repo_model = $this->managerRegistry->getRepository(ImprimantesModeles::class);
            $ref = $repo_model->find($modele)->getRef();
            $osnum = $repo_model->find($modele)->getOs();
            $repo_os = $this->managerRegistry->getRepository(OS::class);
            $os = $repo_os->find($osnum)->getSystem();
            $piloteName = str_replace(" ","_",$form->get('Nom')->getviewData());
            $imprimante->setNumI($inum);
            $fileName = "$ref-$os-$piloteName.ppd";
            $file = $form->get('Ppd')->getData();
            $hash = hash_file('sha256', $file->getPathname());
            $imprimantesPilote->setHash($hash);
            try {
                $file->move(
                    $this->getParameter('ppd_directory'),
                    $fileName
                );
            } catch (FileException $e) {
            }
            $entityManager = $this->managerRegistry->getManager();
            $imprimantesPilote->setppd($fileName);
            $cnom = str_replace(" ","_",$form->get('Nom')->getviewData());
            $imprimantesPilote->setNom($cnom);
            $entityManager->persist($imprimantesPilote);
            $entityManager->flush();

            // Debut log
            $att = $imprimantesPilote->getNom();
            $user = $imprimantesPilote->getModeles()->getRef();
            $logger->logf(
                'Ajout',            // action : Ajout, Modification, Suppression, Mise à jour
                'Gestion des pilotes', 'Modèle : %s : %s', $user, $att);
            // Fin log

            return $this->redirectToRoute('imprimantes_modeles_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('imprimantes_pilotes/new.html.twig', [
            'imprimantes_pilote' => $imprimantesPilote,
            'form' => $form->createView(),
        ]);
    }

    /**
     * Ajout de plusieurs configurations (pilotes) à un modèle en une fois : une ligne = un nom + un fichier PPD.
     * Ligne incomplète ignorée ; nom déjà pris sur le modèle ou fichier qui n'est pas un PPD : ligne refusée avec un
     * message, les autres sont enregistrées. Fichier nommé « Ref-OS-Nom.ppd », empreinte calculée.
     * EN: adds several configurations (drivers) to a model at once: one row = a name + a PPD file. Incomplete rows are
     *     ignored; a name already used on the model or a non-PPD file rejects that row only.
     */
    #[Route(path: '/modele/{modele}', name: 'imprimantes_pilotes_newpilote', methods: ['GET', 'POST'])]
    public function newpilote(Request $request, int $modele, ActionLogger $logger): Response
    {
        $imprimantesModele = $this->managerRegistry->getRepository(ImprimantesModeles::class)->find($modele);
        if ($imprimantesModele === null) {
            throw $this->createNotFoundException();
        }
        $existants = $imprimantesModele->getImprimantesPilotes()->toArray();
        // Pas de nombre maximal : autant de configurations que nécessaire / no maximum: as many configurations as needed

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('pilotes_modele' . $modele, $request->request->get('_token'))) {
                return $this->redirectToRoute('imprimantes_pilotes_newpilote', ['modele' => $modele]);
            }
            $noms = (array) $request->request->all('noms');
            $fichiers = (array) ($request->files->all()['ppds'] ?? []);
            $pris = array_map(fn ($p) => mb_strtolower((string) $p->getNom()), $existants);
            $os = (string) $imprimantesModele->getOs()?->getSystem();
            $ref = (string) $imprimantesModele->getRef();
            $em = $this->managerRegistry->getManager();
            $ajoutes = 0;
            foreach ($noms as $i => $nom) {
                $nom = str_replace(' ', '_', trim((string) $nom));
                $fichier = $fichiers[$i] ?? null;
                if ($nom === '' || !$fichier instanceof UploadedFile) {
                    continue; // ligne incomplète / incomplete row
                }
                $ligne = $i + 1;
                if (!preg_match('/^[A-Za-z0-9._-]+$/', $nom)) {
                    $this->addFlash('danger', $this->t('Ligne %ligne% : nom « %nom% » refusé (lettres, chiffres, point, tiret et soulignement seulement).', ['%ligne%' => $ligne, '%nom%' => $nom]));
                    continue;
                }
                if (in_array(mb_strtolower($nom), $pris, true)) {
                    $this->addFlash('danger', $this->t('Ligne %ligne% : la configuration « %nom% » existe déjà sur ce modèle.', ['%ligne%' => $ligne, '%nom%' => $nom]));
                    continue;
                }
                if (!$fichier->isValid() || !str_contains((string) @file_get_contents($fichier->getPathname(), false, null, 0, 4096), '*PPD-Adobe')) {
                    $this->addFlash('danger', $this->t('Ligne %ligne% : « %fichier% » n\'est pas un fichier PPD.', ['%ligne%' => $ligne, '%fichier%' => $fichier->getClientOriginalName()]));
                    continue;
                }
                $nomFichier = "$ref-$os-$nom.ppd";
                $hash = hash_file('sha256', $fichier->getPathname());
                try {
                    $fichier->move($this->getParameter('ppd_directory'), $nomFichier);
                } catch (FileException) {
                    $this->addFlash('danger', $this->t('Ligne %ligne% : fichier « %fichier% » impossible à enregistrer.', ['%ligne%' => $ligne, '%fichier%' => $nomFichier]));
                    continue;
                }
                $pilote = (new ImprimantesPilotes())->setModeles($imprimantesModele)->setNom($nom)->setPpd($nomFichier)->setHash($hash);
                $em->persist($pilote);
                $pris[] = mb_strtolower($nom);
                $ajoutes++;
                $logger->logf('Ajout', 'Gestion des pilotes', 'Modèle %s : configuration %s ajoutée (PPD %s, empreinte %s)', $ref, $nom, $nomFichier, substr($hash, 0, 12));
            }
            $em->flush();
            if ($ajoutes > 0) {
                $this->addFlash('success', $this->t('%n% configuration(s) ajoutée(s) au modèle %ref%.', ['%n%' => $ajoutes, '%ref%' => $ref]));

                return $this->redirectToRoute('imprimantes_modeles_show', ['id' => $modele], Response::HTTP_SEE_OTHER);
            }
            if (!$this->getRequestFlashesPresent($request)) {
                $this->addFlash('warning', $this->t('Aucune configuration à ajouter : renseignez un nom et un fichier PPD par ligne.'));
            }

            return $this->redirectToRoute('imprimantes_pilotes_newpilote', ['modele' => $modele]);
        }

        return $this->render('imprimantes_pilotes/ajout_modele.html.twig', [
            'modele' => $imprimantesModele,
            'existants' => $existants,
        ]);
    }

    /** Des messages d'erreur ont-ils déjà été posés pendant cette requête ? / Were error messages already set? */
    private function getRequestFlashesPresent(Request $request): bool
    {
        return $request->hasSession() && $request->getSession()->getFlashBag()->peek('danger') !== [];
    }

    #[Route(path: '/{id}', name: 'imprimantes_pilotes_show', methods: ['GET'])]
    public function show(ImprimantesPilotes $imprimantesPilote): Response
    {
        return $this->render('imprimantes_pilotes/show.html.twig', [
            'imprimantes_pilote' => $imprimantesPilote,
        ]);
    }

    #[Route(path: '/{id}/edit', name: 'imprimantes_pilotes_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, ImprimantesPilotes $imprimantesPilote, ActionLogger $logger): Response
    {
        // Valeurs avant modification, pour le journal / Values before change, for the log
        $avant = ['nom' => $imprimantesPilote->getNom(), 'modele' => $imprimantesPilote->getModeles()?->getRef(), 'ppd' => $imprimantesPilote->getPpd(), 'hash' => $imprimantesPilote->getHash()];
        $form = $this->createForm(ImprimantesPilotesTypeEdit::class, $imprimantesPilote);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
          /** @var UploadedFile $uploadedFile */
          $cnom = str_replace(" ","_",$form->get('Nom')->getviewData());
          $imprimantesPilote->setNom($cnom);
          $uploadedFile = $form['Ppd']->getData();
          if ($uploadedFile) {
            $destination = $this->getParameter('ppd_directory');
            $modele = $form->get('Modeles')->getviewData();
            $repo_model = $this->managerRegistry->getRepository(ImprimantesModeles::class);
            $ref = $repo_model->find($modele)->getRef();
            $osnum = $repo_model->find($modele)->getOs();
            $repo_os = $this->managerRegistry->getRepository(OS::class);
            $os = $repo_os->find($osnum)->getSystem();
            $piloteName = str_replace(" ","_",$form->get('Nom')->getviewData());
            $newFilename = "$ref-$os-$piloteName.ppd";
            $hash = hash_file('sha256', $uploadedFile->getPathname());
            $imprimantesPilote->setHash($hash);
            $uploadedFile->move(
              $destination,
              $newFilename
            );
            $imprimantesPilote->setppd($newFilename);
          }
            $this->managerRegistry->getManager()->flush();
            // Journal : ce qui a changé (nom, modèle, fichier PPD) / Log: what changed
            $changements = [];
            if ($avant['nom'] !== $imprimantesPilote->getNom()) {
                $changements[] = sprintf('nom %s → %s', $avant['nom'], $imprimantesPilote->getNom());
            }
            if ($avant['modele'] !== $imprimantesPilote->getModeles()?->getRef()) {
                $changements[] = sprintf('modèle %s → %s', $avant['modele'], $imprimantesPilote->getModeles()?->getRef());
            }
            if ($avant['hash'] !== $imprimantesPilote->getHash() || $avant['ppd'] !== $imprimantesPilote->getPpd()) {
                $changements[] = sprintf('PPD %s → %s (empreinte %s)', $avant['ppd'], $imprimantesPilote->getPpd(), substr((string) $imprimantesPilote->getHash(), 0, 12));
            }
            $logger->logf('Modification', 'Gestion des pilotes', 'Modèle %s : configuration %s : %s',
                $imprimantesPilote->getModeles()?->getRef(), $imprimantesPilote->getNom(), $changements ? implode(' ; ', $changements) : 'aucun changement');
            // Retour sur la page des configurations du modèle si on en vient / Back to the model's configurations page
            if ($request->query->get('retour') === 'modele' && $imprimantesPilote->getModeles()) {
                return $this->redirectToRoute('imprimantes_pilotes_newpilote', ['modele' => $imprimantesPilote->getModeles()->getId()], Response::HTTP_SEE_OTHER);
            }
            return $this->redirectToRoute('imprimantes_modeles_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('imprimantes_pilotes/edit.html.twig', [
            'imprimantes_pilote' => $imprimantesPilote,
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/{id}', name: 'imprimantes_pilotes_delete', methods: ['POST'])]
    public function delete(Request $request, ImprimantesPilotes $imprimantesPilote, ActionLogger $logger): Response
    {
        $idModele = $imprimantesPilote->getModeles()?->getId();
        if ($this->isCsrfTokenValid('delete'.$imprimantesPilote->getId(), $request->request->get('_token'))) {
            $entityManager = $this->managerRegistry->getManager();
            $entityManager->remove($imprimantesPilote);
            // Debut log
            $att = $imprimantesPilote->getNom();
            $user = $imprimantesPilote->getModeles()->getRef();
            $logger->logf('Suppression', 'Gestion des pilotes', 'Modèle %s : configuration %s supprimée (PPD %s)', $user, $att, $imprimantesPilote->getPpd());
            // Fin log
            $entityManager->flush();
        }

        // Retour sur la page des configurations du modèle si on en vient / Back to the model's configurations page
        if ($request->request->get('retour') === 'modele' && $idModele) {
            return $this->redirectToRoute('imprimantes_pilotes_newpilote', ['modele' => $idModele], Response::HTTP_SEE_OTHER);
        }

        return $this->redirectToRoute('imprimantes_pilotes_index', [], Response::HTTP_SEE_OTHER);
    }
}
