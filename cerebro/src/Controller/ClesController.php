<?php

namespace App\Controller;

use App\Service\ActionLogger;
use App\Service\CerebroKeys;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Clés et certificats du serveur : certificat HTTPS, clé GPG des dépôts, clé SSH de www-data,
 * paquet cerebro-keyring des postes, rotations pas à pas et renouvellements d'urgence.
 * Les opérations sont faites par l'outil root /var/repo/cerebro-keys (voir App\Service\CerebroKeys).
 *
 * EN: server keys and certificates, cerebro-keyring package, step-by-step rotations and emergency renewals.
 */
#[Route(path: '/admin/cles')]
class ClesController extends AbstractController
{
    use Traits\TraductionTrait;

    /** Actions possibles depuis la page, et commande de l'outil correspondante / Page actions and tool command */
    private const ACTIONS = [
        'init', 'keyring-build', 'gpg-prepare', 'gpg-diffuse', 'gpg-switch', 'gpg-cleanup', 'gpg-abort', 'gpg-emergency',
        'https-prepare', 'https-diffuse', 'https-switch', 'https-cleanup', 'https-abort', 'https-emergency', 'https-renew',
        'trust-remove', 'ssh-test', 'ssh-rotate',
    ];

    public function __construct(private readonly CerebroKeys $cles)
    {
    }

    #[Route(path: '/', name: 'cles_index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $etat = $this->cles->etat();
        $operation = $this->cles->operation();
        // Le résultat d'une opération n'est affiché qu'une fois (par session) ; pendant l'opération, l'encadré reste
        // EN: the result of an operation is shown only once (per session); while it runs, the box stays
        $afficherOperation = false;
        if ($operation) {
            if (in_array($operation['state'] ?? '', ['starting', 'running'], true)) {
                $afficherOperation = true;
            } else {
                $cle = ($operation['action'] ?? '') . '|' . ($operation['started'] ?? '') . '|' . ($operation['state'] ?? '');
                $session = $request->getSession();
                if ($session->get('cles_operation_vue') !== $cle) {
                    $afficherOperation = true;
                    $session->set('cles_operation_vue', $cle);
                }
            }
        }
        // Paquet publié : inscrit dans la gestion des debs (dépôts custom testing « à mettre à jour »)
        $inscrites = $etat && !$this->cles->enCours() ? $this->cles->inscrirePaquet($etat) : [];
        if ($inscrites) {
            $this->addFlash('info', $this->t('cerebro-keyring %version% ajouté aux debs de : %dists%. Mettez à jour les dépôts custom.', [
                '%version%' => $etat['package']['version'], '%dists%' => implode(', ', $inscrites),
            ]));
        }
        // Historique de l'outil recopié dans le journal global / Tool history copied into the global log
        try {
            $this->cles->synchroniserJournal($etat);
        } catch (\Throwable) {
        }
        $rotation = $etat['rotation'] ?? null;
        $cible = $rotation['target_version'] ?? ($etat['package']['version'] ?? null);

        return $this->render('cles/index.html.twig', [
            'etat' => $etat,
            'operation' => $operation,
            'afficher_operation' => $afficherOperation,
            'en_cours' => $this->cles->enCours(),
            'journal' => $this->cles->journal(),
            'alertes' => $this->cles->alertes($etat, false),
            'adoption' => $this->cles->adoption($cible !== null ? (int) $cible : null),
            'depots' => $this->depotsParDistribution($etat),
        ]);
    }

    #[Route(path: '/postes', name: 'cles_postes', methods: ['GET'])]
    public function postes(): Response
    {
        $etat = $this->cles->etat();
        $cible = $etat['rotation']['target_version'] ?? ($etat['package']['version'] ?? null);

        return $this->render('cles/postes.html.twig', [
            'etat' => $etat,
            'rapports' => $this->cles->rapports(),
            'adoption' => $this->cles->adoption($cible !== null ? (int) $cible : null),
        ]);
    }

    /**
     * Adoption des clés de chiffrement des mots de passe par les postes (quand passer CEREBRO_MDP_EN_CLAIR à 0)
     * EN: adoption of the password encryption keys by the computers (when to set CEREBRO_MDP_EN_CLAIR to 0)
     */
    #[Route(path: '/chiffrement-mdp', name: 'cles_chiffrement_mdp', methods: ['GET'])]
    public function chiffrementMdp(\Doctrine\Persistence\ManagerRegistry $doctrine): Response
    {
        return $this->render('cles/chiffrement_mdp.html.twig', [
            'parc' => \App\Service\ClePoste::parc($doctrine->getRepository(\App\Entity\Ordinateur::class)->findAll(), $this->cles->joursActivite()),
            'clair' => (bool) $this->getParameter('cerebro_mdp_en_clair'),
        ]);
    }

    #[Route(path: '/rafraichir', name: 'cles_rafraichir', methods: ['POST'])]
    public function rafraichir(Request $request): Response
    {
        if ($this->isCsrfTokenValid('cles', (string) $request->request->get('_token'))) {
            $this->cles->rafraichir()
                ? $this->addFlash('success', $this->t('État des clés et certificats mis à jour.'))
                : $this->addFlash('warning', $this->t('Impossible de mettre à jour l\'état (opération en cours, ou outil inaccessible).'));
        }

        return $this->redirectToRoute('cles_index', [], Response::HTTP_SEE_OTHER);
    }

    #[Route(path: '/action', name: 'cles_action', methods: ['POST'])]
    public function action(Request $request, ActionLogger $logger): Response
    {
        if (!$this->isCsrfTokenValid('cles', (string) $request->request->get('_token'))) {
            $this->addFlash('danger', $this->t('Jeton CSRF invalide.'));

            return $this->redirectToRoute('cles_index', [], Response::HTTP_SEE_OTHER);
        }
        $action = (string) $request->request->get('action');
        if (!in_array($action, self::ACTIONS, true)) {
            throw $this->createNotFoundException();
        }
        $options = [];
        $raison = trim((string) $request->request->get('raison'));
        $etat = $this->cles->etat();
        $rotation = $etat['rotation'] ?? null;

        // Urgence : motif et mot de confirmation obligatoires / Emergency: reason and confirmation word required
        $urgence = str_ends_with($action, '-emergency') || ($action === 'ssh-rotate' && $request->request->get('emergency') === '1');
        if ($urgence) {
            if ($raison === '' || !$this->motConfirme($request, 'URGENCE')) {
                $this->addFlash('danger', $this->t('Renouvellement d\'urgence : indiquez le motif et tapez %mot% pour confirmer.', ['%mot%' => $this->t('URGENCE')]));

                return $this->redirectToRoute('cles_index', [], Response::HTTP_SEE_OTHER);
            }
            $options['reason'] = $raison;
            if ($action === 'ssh-rotate') {
                $options['emergency'] = '1';
            }
        } elseif ($raison !== '') {
            $options['reason'] = $raison;
        }

        // Bascule : seulement quand le parc est prêt (ou forcée en connaissance de cause)
        // EN: switch: only once the computers are ready (or forced knowingly)
        $bascule = $action === 'gpg-switch' || ($action === 'https-switch' && ($rotation['phase'] ?? '') === 'diffusion');
        if ($bascule && !$this->basculeAutorisee($request, $rotation)) {
            return $this->redirectToRoute('cles_index', [], Response::HTTP_SEE_OTHER);
        }

        switch ($action) {
            case 'keyring-build':
                $options['force'] = '1';
                break;
            case 'https-prepare':
                $mode = (string) $request->request->get('mode', 'ca');
                if (!in_array($mode, ['ca', 'selfsigned'], true)) {
                    throw $this->createNotFoundException();
                }
                $options['mode'] = $mode;
                $options += $this->hachage($request);
                break;
            case 'https-emergency':
                $options += $this->hachage($request);
                break;
            case 'trust-remove':
                $options['name'] = (string) $request->request->get('name');
                break;
        }

        return $this->lancer($action, $options, $logger, $raison);
    }

    /** Dépôt de fichiers : certificat de l'entreprise (préparation ou urgence) ou autorité de confiance */
    #[Route(path: '/depot', name: 'cles_depot', methods: ['POST'])]
    public function depot(Request $request, ActionLogger $logger): Response
    {
        if (!$this->isCsrfTokenValid('cles', (string) $request->request->get('_token'))) {
            $this->addFlash('danger', $this->t('Jeton CSRF invalide.'));

            return $this->redirectToRoute('cles_index', [], Response::HTTP_SEE_OTHER);
        }
        $usage = (string) $request->request->get('usage');
        $fichiers = $request->files;
        $raison = trim((string) $request->request->get('raison'));
        if ($usage === 'https-emergency' && ($raison === '' || !$this->motConfirme($request, 'URGENCE'))) {
            $this->addFlash('danger', $this->t('Renouvellement d\'urgence : indiquez le motif et tapez %mot% pour confirmer.', ['%mot%' => $this->t('URGENCE')]));

            return $this->redirectToRoute('cles_index', [], Response::HTTP_SEE_OTHER);
        }
        $attendus = match ($usage) {
            'ca' => ['ca' => true],
            'https', 'https-emergency' => ['cert' => true, 'key' => true, 'chain' => false],
            default => throw $this->createNotFoundException(),
        };
        $recus = [];
        foreach ($attendus as $nom => $obligatoire) {
            $f = $fichiers->get($nom);
            if ($f instanceof UploadedFile && $f->isValid() && $f->getSize() > 0 && $f->getSize() < 200000) {
                $recus[$nom] = $f;
            } elseif ($obligatoire) {
                $this->addFlash('danger', $this->t('Fichier manquant ou invalide : %nom%', ['%nom%' => $nom]));

                return $this->redirectToRoute('cles_index', [], Response::HTTP_SEE_OTHER);
            }
        }
        if ($this->cles->enCours()) {
            $this->addFlash('warning', $this->t('Une opération sur les clés est déjà en cours.'));

            return $this->redirectToRoute('cles_index', [], Response::HTTP_SEE_OTHER);
        }
        $dossier = $this->cles->dossierDepot();
        foreach ($recus as $nom => $f) {
            $f->move($dossier, $nom . '.pem');
            @chmod($dossier . '/' . $nom . '.pem', 0660);
        }
        if ($usage === 'ca') {
            return $this->lancer('trust-add', ['label' => (string) $request->request->get('label', 'ca') ?: 'ca'], $logger, '');
        }
        $options = ['mode' => 'upload'];
        if ($usage === 'https-emergency') {
            $options['reason'] = $raison;
        }

        return $this->lancer($usage === 'https' ? 'https-prepare' : 'https-emergency', $options, $logger, $raison);
    }

    /** Mise à jour des dépôts custom de toutes les distributions / Update of the custom repositories of all distributions */
    #[Route(path: '/depots-custom', name: 'cles_depots_custom', methods: ['POST'])]
    public function depotsCustom(Request $request, ActionLogger $logger): Response
    {
        if ($this->isCsrfTokenValid('cles', (string) $request->request->get('_token'))) {
            // Testing seulement : la publication en stable se fait par la bascule testing -> stable de la page des dépôts
            // EN: testing only: publishing to stable is done by the testing -> stable promotion of the repositories page
            $branche = 'testing';
            try {
                $lances = $this->cles->lancerDepotsCustom($branche);
                if ($lances) {
                    $logger->logf('Mise à jour', 'Gestion des repositorys', '%s - %s', implode(', ', $lances), 'update_' . $branche . '_custom');
                    $this->addFlash('success', $this->t('Mise à jour des dépôts custom %branche% lancée : %dists%', ['%branche%' => $branche, '%dists%' => implode(', ', $lances)]));
                } else {
                    $this->addFlash('warning', $this->t('Aucun dépôt custom %branche% à lancer (déjà en cours ?).', ['%branche%' => $branche]));
                }
            } catch (\RuntimeException $e) {
                $this->addFlash('warning', $this->t($e->getMessage()));
            }
        }

        return $this->redirectToRoute('cles_index', [], Response::HTTP_SEE_OTHER);
    }

    // ------------------------------------------------------------------

    private function lancer(string $commande, array $options, ActionLogger $logger, string $raison): Response
    {
        try {
            $this->cles->lancer($commande, $options, $this->getUser()?->getUserIdentifier() ?? 'cerebro');
            $logger->logf('Modification', 'Clés et certificats', 'Opération : %s', $commande . ($raison !== '' ? ' (' . $raison . ')' : ''));
            // Pas de message ici : l'encadré « Opération … en cours » le dit déjà / No message here: the "Operation … running" box already says it
        } catch (\RuntimeException $e) {
            $this->addFlash('warning', $this->t($e->getMessage()));
        }

        return $this->redirectToRoute('cles_index', [], Response::HTTP_SEE_OTHER);
    }

    /** Hachage de signature choisi pour les certificats créés (sha256, sha384, sha512) / Chosen signature hash */
    private function hachage(Request $request): array
    {
        $d = (string) $request->request->get('digest', '');
        if ($d === '') {
            return [];
        }
        if (!in_array($d, ['sha256', 'sha384', 'sha512'], true)) {
            throw $this->createNotFoundException();
        }

        return ['digest' => $d];
    }

    private function motConfirme(Request $request, string $mot): bool
    {
        $saisi = mb_strtoupper(trim((string) $request->request->get('confirmation')));

        return $saisi !== '' && ($saisi === $mot || $saisi === mb_strtoupper($this->t($mot)));
    }

    private function basculeAutorisee(Request $request, ?array $rotation): bool
    {
        $cible = $rotation['target_version'] ?? null;
        $adoption = $this->cles->adoption($cible !== null ? (int) $cible : null);
        if ($adoption['atteint']) {
            return true;
        }
        if ($request->request->get('forcer') === '1' && $this->motConfirme($request, 'BASCULER')) {
            return true;
        }
        $this->addFlash('danger', $this->t('Bascule refusée : %ajour% poste(s) sur %total% ont la version %version% (seuil : %seuil% %). Pour forcer, cochez la case et tapez %mot%.', [
            '%ajour%' => (string) $adoption['a_jour'], '%total%' => (string) $adoption['total'], '%version%' => (string) $cible,
            '%seuil%' => (string) $adoption['seuil'], '%mot%' => $this->t('BASCULER'),
        ]));

        return false;
    }

    /**
     * Version de cerebro-keyring publiée dans chaque dépôt custom, par distribution (nom de code).
     * EN: cerebro-keyring version published in each custom repository, by distribution.
     */
    private function depotsParDistribution(?array $etat): array
    {
        $lignes = [];
        foreach ($etat['gpg']['repos'] ?? [] as $r) {
            $cle = $r['family'] . '/' . $r['codename'];
            $lignes[$cle] ??= ['famille' => $r['family'], 'codename' => $r['codename'], 'testing' => null, 'stable' => null];
            $lignes[$cle][$r['branch']] = $r;
        }
        ksort($lignes);

        return array_values($lignes);
    }
}
