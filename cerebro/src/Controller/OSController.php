<?php

namespace App\Controller;

use Doctrine\Persistence\ManagerRegistry;
use App\Entity\OS;
use App\Form\OSType;
use App\Repository\OSRepository;
use App\Entity\GestionsRep;
use App\Entity\Debs;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Filesystem\Exception\IOExceptionInterface;
use Symfony\Component\Filesystem\Filesystem;
use App\Service\ActionLogger; // Pour Log
use App\Service\DistributionRemovalStatus;
use App\Service\DistributionPreparation;
use App\Service\AutoUpdatePlanning;
use App\Service\PaquetsSupprimes;
use App\Service\RessourcesOs;
use App\Service\DepotsPoste;
use App\Service\CerebroKeys;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

#[Route(path: 'admin/os')]
class OSController extends AbstractController
{
    use \App\Controller\Traits\TraductionTrait;

    public function __construct(private readonly ManagerRegistry $managerRegistry)
    {
    }

    public function import_repo($repo, $action, $sys_id)
    {
      $repo_GestionsRep = $this->managerRegistry->getRepository(GestionsRep::class);
      $entityManager = $this->managerRegistry->getManager();
      $repo_Os = $this->managerRegistry->getRepository(OS::class);
      if ( in_array( $action, array('update_testing', 'update_stable' ))) {
        $sys_id2 = NULL;
      }
      else {
        $sys_id2 = $repo_Os->find($sys_id);
      }
      $idrep = $repo_GestionsRep->findOneBy(array('Action' => $action, 'System' => $sys_id2));
      if ( empty($idrep) ){
        $GestionsRep = new GestionsRep();
        $GestionsRep = $GestionsRep->setRepo($repo);
        $GestionsRep = $GestionsRep->setAction($action);
        $GestionsRep = $GestionsRep->setStatus(1);
        $GestionsRep = $GestionsRep->setMaj(1);
        $GestionsRep = $GestionsRep->setDate(new \DateTime());
        $GestionsRep = $GestionsRep->setSystem($sys_id2);
        $entityManager->persist($GestionsRep);
      }
      $entityManager->flush();
    }
    #[Route(path: '/', name: 'o_s_index', methods: ['GET'])]
    public function index(OSRepository $oSRepository, DistributionRemovalStatus $removalStatus, DistributionPreparation $preparation, AutoUpdatePlanning $planning, PaquetsSupprimes $paquetsSupprimes, DepotsPoste $depotsPoste, CerebroKeys $cles, Request $requete): Response
    {
        // Paquets à supprimer : conflits avec les programmes, par distribution / Packages to remove: conflicts with programs, per distribution
        $conflits = [];
        foreach ($oSRepository->findAll() as $o) {
            $conflits[$o->getId()] = $paquetsSupprimes->conflits($o->getPaquetsSupprimer());
        }
        // Bilans de vérification pas encore recopiés dans le journal général / Reports not copied into the general log yet
        try {
            $preparation->synchroniserJournal();
        } catch (\Throwable) {
        }
        $scripts = [];
        $orphelins = [];
        $systemes = array_map(fn ($o) => (string) $o->getSystem(), $oSRepository->findAll());
        foreach ($planning->scripts() as $sc) {
            if ($sc['dist'] !== null && in_array($sc['dist'], $systemes, true)) {
                $scripts[$sc['dist']][] = $sc;
            } else {
                $orphelins[] = $sc;
            }
        }
        $preparations = $preparation->etats();
        // Dépôts à mettre sur un poste et paquet cerebro-keyring (clé du dépôt custom) par distribution
        // EN: repositories to put on a computer and cerebro-keyring package (custom repository key) per distribution
        $depots = [];
        $debsDir = (string) $this->getParameter('debs_directory');
        foreach ($oSRepository->findAll() as $o) {
            $fichier = $cles->fichierPaquet($debsDir, (string) $o->getSystem());
            $depots[$o->getId()] = [
                'stable' => $depotsPoste->lignes($o, 'stable'),
                'testing' => $depotsPoste->lignes($o, 'testing'),
                'cache' => $depotsPoste->lignesCache($o, $requete->getHost()),
                'keyring' => $fichier !== null ? basename($fichier) : null,
                'keyring_sha256' => $fichier !== null ? hash_file('sha256', $fichier) : null,
                'code' => $o->getNomDeCode(),
            ];
        }

        return $this->render('os/index.html.twig', [
            'os' => $oSRepository->findAll(),
            'removals' => $removalStatus->getRemovals(),
            'preparations' => $preparations,
            'preparation_en_cours' => count(array_filter($preparations, fn ($e) => $e['running'])) > 0,
            'scripts' => $scripts,
            'scripts_orphelins' => $orphelins,
            'conflits_paquets' => $conflits,
            'depots_poste' => $depots,
            'trousseau' => DepotsPoste::TROUSSEAU,
            'identifiant_visu' => $depotsPoste->identifiantVisu(),
            'jour_defaut' => AutoUpdatePlanning::normaliserJour((string) ($planning->env()['AUTO_UPDATE_DAY'] ?? '4')) ?? '4',
            'heure_defaut' => AutoUpdatePlanning::normaliserHeure((string) ($planning->env()['AUTO_UPDATE_TIME'] ?? '')) ?? '21:00',
        ]);
    }

    /**
     * Paquet cerebro-keyring (trousseau de la clé du dépôt custom) à installer sur un poste de la distribution
     * EN: cerebro-keyring package (custom repository key keyring) to install on a computer of the distribution
     */
    #[Route(path: '/{id}/cerebro-keyring.deb', name: 'o_s_keyring', methods: ['GET'])]
    public function keyring(OS $o, CerebroKeys $cles): Response
    {
        $fichier = $cles->fichierPaquet((string) $this->getParameter('debs_directory'), (string) $o->getSystem());
        if ($fichier === null) {
            throw $this->createNotFoundException($this->t('Paquet cerebro-keyring pas encore construit (page « Clés du serveur »).'));
        }
        $r = new BinaryFileResponse($fichier, 200, ['Content-Type' => 'application/vnd.debian.binary-package']);
        $r->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, basename($fichier));

        return $r;
    }

    /**
     * Vérifie et complète tout ce dont les scripts ont besoin pour une distribution (relançable sans risque)
     * EN: checks and completes everything the scripts need for a distribution (safe to run again)
     */
    #[Route(path: '/{id}/preparer', name: 'o_s_preparer', methods: ['POST'])]
    public function preparer(Request $request, OS $o, DistributionPreparation $preparation, ActionLogger $logger): Response
    {
        if ($this->isCsrfTokenValid('preparer' . $o->getId(), $request->request->get('_token'))) {
            if ($preparation->lancer((string) $o->getSystem(), (string) $this->getUser()?->getUserIdentifier())) {
                $logger->logf('Modification', 'Gestion des systèmes d\'exploitation', 'OS : %s (vérification des dossiers et dépôts lancée)', $o->getSystem());
                $this->addFlash('info', $this->t('Vérification de %system% lancée : dossiers, dépôts custom, cache apt-cacher-ng et cerebro-keyring. Le bilan s\'affiche ici dans quelques instants.', ['%system%' => $o->getSystem()]));
            } else {
                $this->addFlash('danger', $this->t('Nom de distribution invalide pour les scripts : %system% (attendu : Système_NomDeCode_Version, ex. Ubuntu_Noble_24.04).', ['%system%' => $o->getSystem()]));
            }
        }

        return $this->redirectToRoute('o_s_index', [], Response::HTTP_SEE_OTHER);
    }

    /**
     * Paquets à supprimer des postes de la distribution (s'ils y sont installés), appliqué par cerebro-cli à
     * l'ouverture de session. Un nom invalide ou protégé refuse tout l'enregistrement ; les conflits avec les
     * programmes sont signalés (le paquet est alors gardé pour les utilisateurs du programme).
     * EN: packages to remove from the computers of the distribution (when installed), applied by cerebro-cli at login.
     *     An invalid or protected name rejects the whole save; conflicts with programs are reported.
     */
    #[Route(path: '/{id}/paquets-supprimer', name: 'o_s_paquets_supprimer', methods: ['POST'])]
    public function paquetsSupprimer(Request $request, OS $o, PaquetsSupprimes $paquetsSupprimes, ActionLogger $logger): Response
    {
        if (!$this->isCsrfTokenValid('paquets_supprimer' . $o->getId(), $request->request->get('_token'))) {
            return $this->redirectToRoute('o_s_index', [], Response::HTTP_SEE_OTHER);
        }
        $saisie = PaquetsSupprimes::lire((string) $request->request->get('paquets', ''));
        if ($saisie['invalides'] !== []) {
            $this->addFlash('danger', $this->t('Paquets à supprimer de %system% non enregistrés : nom de paquet invalide (%noms%). Un paquet par ligne, en minuscules, sans joker.', ['%system%' => $o->getSystem(), '%noms%' => implode(', ', $saisie['invalides'])]));

            return $this->redirectToRoute('o_s_index', [], Response::HTTP_SEE_OTHER);
        }
        if ($saisie['proteges'] !== []) {
            $this->addFlash('danger', $this->t('Paquets à supprimer de %system% non enregistrés : %noms% ne peut pas être supprimé (gestion du poste par Cerebro).', ['%system%' => $o->getSystem(), '%noms%' => implode(', ', $saisie['proteges'])]));

            return $this->redirectToRoute('o_s_index', [], Response::HTTP_SEE_OTHER);
        }

        $avant = $o->getPaquetsSupprimer();
        $o->setPaquetsSupprimer($saisie['paquets']);
        $this->managerRegistry->getManager()->flush();
        if ($avant !== $saisie['paquets']) {
            $logger->logf('Modification', 'Gestion des systèmes d\'exploitation', 'Paquets à supprimer de %s : %s', $o->getSystem(),
                $saisie['paquets'] === [] ? 'aucun' : implode(' ', $saisie['paquets']));
        }

        $this->addFlash('success', $saisie['paquets'] === []
            ? $this->t('%system% : plus aucun paquet à supprimer.', ['%system%' => $o->getSystem()])
            : $this->t('%system% : %n% paquet(s) à supprimer des postes, à l\'ouverture de session suivante.', ['%system%' => $o->getSystem(), '%n%' => count($saisie['paquets'])]));
        foreach ($paquetsSupprimes->conflits($saisie['paquets']) as $paquet => $programmes) {
            $this->addFlash('warning', $this->t('%paquet% est installé par le programme %programmes% : il sera gardé sur les postes de ses utilisateurs.', ['%paquet%' => $paquet, '%programmes%' => '« ' . implode(' », « ', $programmes) . ' »']));
        }

        return $this->redirectToRoute('o_s_index', [], Response::HTTP_SEE_OTHER);
    }

    /**
     * Téléverse un script auto-update pour une distribution, avec sa planification
     * EN: uploads an auto-update script for a distribution, with its schedule
     */
    #[Route(path: '/{id}/auto-update', name: 'o_s_auto_update_upload', methods: ['POST'])]
    public function autoUpdateUpload(Request $request, OS $o, AutoUpdatePlanning $planning, ActionLogger $logger): Response
    {
        if (!$this->isCsrfTokenValid('auto_update' . $o->getId(), $request->request->get('_token'))) {
            return $this->redirectToRoute('o_s_index', [], Response::HTTP_SEE_OTHER);
        }
        $dist = (string) $o->getSystem();
        $fichier = $request->files->get('script');
        if (!$fichier || !$fichier->isValid()) {
            $this->addFlash('danger', $this->t('Aucun fichier reçu.'));

            return $this->redirectToRoute('o_s_index', [], Response::HTTP_SEE_OTHER);
        }
        $nom = (string) $fichier->getClientOriginalName();
        $contenu = (string) file_get_contents($fichier->getPathname());
        [$jour, $heure, $erreurPlanif] = $this->lirePlanif($request);
        $controle = $planning->controler($nom, $contenu, $dist);
        // Un nom déjà utilisé par le script d'une AUTRE distribution est refusé / A name used by ANOTHER distribution's script is refused
        foreach ($planning->scripts() as $sc) {
            if ($sc['nom'] === $nom && $sc['dist'] !== null && $sc['dist'] !== $dist) {
                $controle['erreurs'][] = $this->t('Le nom %nom% est déjà celui du script de %dist%.', ['%nom%' => $nom, '%dist%' => $sc['dist']]);
            }
        }
        if ($erreurPlanif) {
            $controle['erreurs'][] = $erreurPlanif;
        }
        if ($controle['erreurs']) {
            $this->addFlash('danger', $this->t('Script %nom% refusé :', ['%nom%' => $nom]) . "\n- " . implode("\n- ", array_map(fn ($e) => $this->t($e), $controle['erreurs'])));

            return $this->redirectToRoute('o_s_index', [], Response::HTTP_SEE_OTHER);
        }
        $actif = $request->request->getBoolean('actif');
        $user = $this->getUser();
        $remplaces = $planning->enregistrer($nom, $contenu, $jour, $heure, $actif, $user ? $user->getUserIdentifier() : '?', $dist);
        $logger->logf('Ajout', 'Gestion des systèmes d\'exploitation', 'Script auto-update %s pour %s (%s)', $nom, $dist,
            $actif ? AutoUpdatePlanning::libelleJour($jour) . ' ' . $heure : 'non planifié');
        $message = $this->t('Script %nom% enregistré pour %dist% : %planif%.', ['%nom%' => $nom, '%dist%' => $dist,
            '%planif%' => $actif ? $this->t('exécuté %jour% à %heure%', ['%jour%' => AutoUpdatePlanning::libelleJour($jour), '%heure%' => $heure]) : $this->t('non planifié')]);
        if ($remplaces) {
            $message .= "\n" . $this->t('Un seul script par distribution : remplace %noms%.', ['%noms%' => implode(', ', $remplaces)]);
        }
        foreach ($controle['avertissements'] as $a) {
            $message .= "\n" . $this->t($a);
        }
        $this->addFlash($controle['avertissements'] ? 'warning' : 'success', $message);

        return $this->redirectToRoute('o_s_index', [], Response::HTTP_SEE_OTHER);
    }

    /** Planification d'un script (jour, heure, actif) / Schedule of a script */
    #[Route(path: '/auto-update/{nom}/planifier', name: 'o_s_auto_update_planifier', methods: ['POST'], requirements: ['nom' => '[A-Za-z0-9][A-Za-z0-9._-]*\.sh'])]
    public function autoUpdatePlanifier(Request $request, string $nom, AutoUpdatePlanning $planning, ActionLogger $logger): Response
    {
        if ($this->isCsrfTokenValid('auto_update_' . $nom, $request->request->get('_token'))) {
            [$jour, $heure, $erreur] = $this->lirePlanif($request);
            if ($erreur) {
                $this->addFlash('danger', $erreur);
            } else {
                $actif = $request->request->getBoolean('actif');
                $planning->planifier($nom, $jour, $heure, $actif);
                $logger->logf('Modification', 'Gestion des systèmes d\'exploitation', 'Planification de %s : %s', $nom,
                    $actif ? AutoUpdatePlanning::libelleJour($jour) . ' ' . $heure : 'non planifié');
                $this->addFlash('success', $this->t('Planification de %nom% enregistrée : %planif%.', ['%nom%' => $nom,
                    '%planif%' => $actif ? $this->t('exécuté %jour% à %heure%', ['%jour%' => AutoUpdatePlanning::libelleJour($jour), '%heure%' => $heure]) : $this->t('non planifié')]));
            }
        }

        return $this->redirectToRoute('o_s_index', [], Response::HTTP_SEE_OTHER);
    }

    /** Revenir à la version de l'image (supprime la version téléversée) / Back to the image version */
    #[Route(path: '/auto-update/{nom}/image', name: 'o_s_auto_update_image', methods: ['POST'], requirements: ['nom' => '[A-Za-z0-9][A-Za-z0-9._-]*\.sh'])]
    public function autoUpdateImage(Request $request, string $nom, AutoUpdatePlanning $planning, ActionLogger $logger): Response
    {
        if ($this->isCsrfTokenValid('auto_update_' . $nom, $request->request->get('_token'))) {
            $planning->revenirImage($nom);
            $logger->logf('Suppression', 'Gestion des systèmes d\'exploitation', 'Script auto-update téléversé %s retiré', $nom);
            $this->addFlash('success', $this->t('Version téléversée de %nom% retirée.', ['%nom%' => $nom]));
        }

        return $this->redirectToRoute('o_s_index', [], Response::HTTP_SEE_OTHER);
    }

    /** @return array{0: string, 1: string, 2: ?string} jour, heure, erreur */
    private function lirePlanif(Request $request): array
    {
        $jour = AutoUpdatePlanning::normaliserJour((string) $request->request->get('jour', ''));
        $heure = AutoUpdatePlanning::normaliserHeure((string) $request->request->get('heure', ''));
        if ($jour === null) {
            return ['', '', $this->t('Jour invalide : un jour (lundi… ou 0-7), une liste « 1,3,5 », une plage « 1-5 » ou « * ».')];
        }
        if ($heure === null) {
            return ['', '', $this->t('Heure invalide : format HH:MM, ex. 21:30.')];
        }

        return [$jour, $heure, null];
    }


    /**
     * Masque le bilan d'une suppression de distribution (bouton "Masquer" de la page des systèmes)
     */
    #[Route(path: '/suppression/{system}/masquer', name: 'o_s_removal_ack', methods: ['POST'], requirements: ['system' => '[A-Za-z0-9._-]+'])]
    public function removalAck(Request $request, string $system, DistributionRemovalStatus $removalStatus): Response
    {
        if ($this->isCsrfTokenValid('removal_ack' . $system, $request->request->get('_token'))) {
            $removalStatus->acknowledge($system);
        }
        return $this->redirectToRoute('o_s_index', [], Response::HTTP_SEE_OTHER);
    }

    #[Route(path: '/new', name: 'o_s_new', methods: ['GET', 'POST'])]
    public function new(Request $request, ActionLogger $logger, DistributionPreparation $preparation): Response
    {
        $o = new OS();
        $form = $this->createForm(OSType::class, $o);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {

            $system = $form->get('System')->getviewData();
            $debs_directory = $this->getParameter('debs_directory');
            $filesystem = new Filesystem();
            try {
              // 0755 : le dossier doit être lisible par les scripts et Apache / readable by the scripts and Apache
              $filesystem->mkdir("$debs_directory/$system", 0755);
            } catch (IOExceptionInterface $exception) {
              $this->addFlash('warning', $this->t('Dossier %dossier% non créé par Cerebro : il le sera par la vérification de la distribution.', ['%dossier%' => $exception->getPath()]));
            }

            $entityManager = $this->managerRegistry->getManager();
            $entityManager->persist($o);
            $entityManager->flush();
            // Debut log
            $site = $o->getSystem();
            $logger->logf(
                'Ajout',            // action : Ajout, Modification, Suppression, Mise à jour
                'Gestion des systèmes d\'exploitation', 'OS : %s', $site);
            // Fin log
            $sys_id = $o->getId();
            $this->import_repo('Mise à jour testing', 'update_testing', "");
            $this->import_repo('Mise à jour stable', 'update_stable', "");
            $this->import_repo('Mise à jour testing custom', 'update_testing_custom', "$sys_id");
            $this->import_repo('Mise à jour stable custom', 'update_stable_custom', "$sys_id");
            // Le testing public doit être reconstruit pour inclure la nouvelle distribution / Public testing must be rebuilt to include it
            $rep = $this->managerRegistry->getRepository(GestionsRep::class)->findOneBy(['Action' => 'update_testing', 'System' => null]);
            if ($rep) {
                $rep->setMaj(true);
                $entityManager->flush();
            }
            // Dossiers, dépôts custom (vides mais signés), cache apt-cacher-ng, cerebro-keyring : en arrière-plan
            // EN: folders, custom repositories (empty but signed), apt-cacher-ng cache, cerebro-keyring: in the background
            $preparation->lancer($system, (string) $this->getUser()?->getUserIdentifier());
            $this->addFlash('info', $this->t('%system% ajouté. Préparation en cours sur le serveur (dossiers, dépôts custom, cache apt-cacher-ng, cerebro-keyring) : le bilan s\'affiche dans la liste. Pensez ensuite à mettre à jour le testing public.', ['%system%' => $system]));

            return $this->redirectToRoute('o_s_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('os/new.html.twig', [
            'o' => $o,
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/{id}', name: 'o_s_show', methods: ['GET'])]
    public function show(OS $o): Response
    {
        return $this->render('os/show.html.twig', [
            'o' => $o,
        ]);
    }

    #[Route(path: '/{id}/edit', name: 'o_s_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, OS $o, ActionLogger $logger): Response
    {
        $form = $this->createForm(OSType::class, $o);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->managerRegistry->getManager()->flush();
            // Debut log
            $site = $o->getSystem();
            $logger->logf(
                'Modification',            // action : Ajout, Modification, Suppression, Mise à jour
                'Gestion des systèmes d\'exploitation', 'OS : %s', $site);
            // Fin log
            return $this->redirectToRoute('o_s_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('os/edit.html.twig', [
            'o' => $o,
            'form' => $form->createView(),
        ]);
    }

    /**
     * Écran de suppression d'un OS dont des ressources sont encore attribuées (configurations de bureau utilisées
     * par des groupes ou des utilisateurs, modèles d'imprimantes ayant des imprimantes) : choix de l'OS qui les reprend.
     * EN: removal screen of an OS whose resources are still assigned: choice of the OS taking them over.
     */
    #[Route(path: '/{id}/supprimer', name: 'o_s_supprimer', methods: ['GET'])]
    public function supprimer(OS $o, RessourcesOs $ressources): Response
    {
        $inventaire = $ressources->inventaire($o);
        if ($inventaire['nb_attribuees'] === 0) {
            return $this->redirectToRoute('o_s_index', [], Response::HTTP_SEE_OTHER);
        }
        $autres = array_values(array_filter($this->managerRegistry->getRepository(OS::class)->findBy([], ['System' => 'ASC']), fn (OS $x) => $x->getId() !== $o->getId()));
        $homonymes = [];
        foreach ($autres as $x) {
            $homonymes[$x->getId()] = $ressources->homonymes($o, $x);
        }

        return $this->render('os/supprimer.html.twig', [
            'o' => $o,
            'inventaire' => $inventaire,
            'autres' => $autres,
            'homonymes' => $homonymes,
        ]);
    }

    #[Route(path: '/{id}', name: 'o_s_delete', methods: ['POST'])]
    public function delete(Request $request, OS $o, $id, ActionLogger $logger, DistributionRemovalStatus $removalStatus, DistributionPreparation $preparation, AutoUpdatePlanning $planning, RessourcesOs $ressources): Response
    {
        if (!$this->isCsrfTokenValid('delete'.$o->getId(), $request->request->get('_token'))) {
            return $this->redirectToRoute('o_s_index', [], Response::HTTP_SEE_OTHER);
        }
        $system = $o->getSystem();
        $entityManager = $this->managerRegistry->getManager();

        // Une seule suppression de distribution à la fois (elles parcourent les mêmes dépôts)
        if ($running = $removalStatus->getRunning()) {
            $this->addFlash('warning', $this->t('Suppression de %system% en cours, réessayez une fois terminée.', ['%system%' => $running['system']]));
            return $this->redirectToRoute('o_s_index', [], Response::HTTP_SEE_OTHER);
        }
        // Pas de suppression pendant la reconstruction d'un dépôt
        if ($this->managerRegistry->getRepository(GestionsRep::class)->findOneBy(['Status' => '0'])) {
            $this->addFlash('warning', $this->t('Une mise à jour de dépôt est en cours, réessayez une fois terminée.'));
            return $this->redirectToRoute('o_s_index', [], Response::HTTP_SEE_OTHER);
        }

        // Ressources encore attribuées (configurations de bureau, modèles d'imprimantes) : réattribuées à l'OS choisi
        // sur l'écran de suppression ; les autres partent avec l'OS.
        // EN: still-assigned resources are moved to the OS chosen on the removal screen; the others go with the OS.
        $inventaire = $ressources->inventaire($o);
        $cible = null;
        if ($inventaire['nb_attribuees'] > 0) {
            $cible = $this->managerRegistry->getRepository(OS::class)->find((int) $request->request->get('cible', 0));
            if ($cible === null || $cible->getId() === $o->getId()) {
                if ($request->request->has('cible')) {
                    $this->addFlash('danger', $this->t('Choisissez l\'OS qui reprend les ressources de %system%.', ['%system%' => $system]));
                }
                return $this->redirectToRoute('o_s_supprimer', ['id' => $o->getId()], Response::HTTP_SEE_OTHER);
            }
        }
        $deplacees = $ressources->reattribuer($o, $cible);
        if ($cible !== null) {
            $logger->logf('Modification', 'Gestion des systèmes d\'exploitation', 'Suppression de %s : ressources réattribuées à %s (configurations de bureau : %s ; modèles d\'imprimantes : %s)',
                $system, $cible->getSystem(), implode(', ', $deplacees['bureaux']) ?: 'aucune', implode(', ', $deplacees['modeles']) ?: 'aucun');
            $this->addFlash('info', $this->t('%n% ressource(s) de %system% réattribuée(s) à %cible%.', ['%n%' => count($deplacees['bureaux']) + count($deplacees['modeles']), '%system%' => $system, '%cible%' => $cible->getSystem()]));
        }

        // Paquets custom et lignes de gestion des dépôts de ce système
        $nbDebs = 0;
        foreach ($this->managerRegistry->getRepository(Debs::class)->findBy(['System' => $o]) as $deb) {
            $entityManager->remove($deb);
            $nbDebs++;
        }
        foreach ($this->managerRegistry->getRepository(GestionsRep::class)->findBy(['System' => $id]) as $rep) {
            $entityManager->remove($rep);
        }
        $entityManager->remove($o);
        $entityManager->flush();
        // Bilan de préparation et scripts auto-update téléversés de cette distribution / Preparation report and uploaded scripts
        $preparation->oublier($system);
        $planning->oublierDistribution($system);

        // Nettoyage côté serveur, détaché : cache apt-cacher-ng, dépôts publics et custom, .deb sources
        // (repo-manager.sh -r ; les paquets partagés avec une autre distribution sont conservés)
        $logDir = '/var/log/repo-manager';
        $logFile = $logDir . '/' . date('Y-m-d_His') . '_remove_dist_' . preg_replace('/[^A-Za-z0-9._-]/', '_', $system) . '.log';
        $cmd = 'setsid sudo /var/repo/repo-manager.sh -r --distname ' . escapeshellarg($system) . ' --yes 1'
            . ' > ' . escapeshellarg($logFile) . ' 2>&1 < /dev/null &';
        // Indicateur "suppression en cours", visible tout de suite sur la page des systèmes
        // (repo-manager.sh le reprend, puis le remplace par le bilan à la fin)
        $removalStatus->markRunning($system, $logFile);
        exec($cmd);
        error_log('repo-manager lancé : ' . $cmd);

        $logger->logf(
            'Suppression',                              // action : Ajout, Modification, Suppression, Mise à jour
            'Gestion des systèmes d\'exploitation', 'OS : %s (%d paquet(s) custom, nettoyage des dépôts lancé)', $system, $nbDebs);
        $this->addFlash('success', $this->t(
            '%system% supprimé de Cerebro (%count% paquet(s) custom). Le nettoyage des dépôts se poursuit sur le serveur.',
            ['%system%' => $system, '%count%' => $nbDebs]));
        return $this->redirectToRoute('o_s_index', [], Response::HTTP_SEE_OTHER);
    }
}
