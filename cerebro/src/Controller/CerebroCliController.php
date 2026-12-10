<?php

namespace App\Controller;

use App\Repository\LogRepository;
use App\Service\ActionLogger;
use App\Service\CerebroCliBuilder;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Paquet cerebro-cli des postes, construit avec les modules des menus actifs de Cerebro
 * EN: clients' cerebro-cli package, built with the modules of the active Cerebro menus
 */
#[Route(path: '/admin/cerebro-cli')]
class CerebroCliController extends AbstractController
{
    use Traits\TraductionTrait;

    public const MODULE_JOURNAL = 'Paquet cerebro-cli';

    #[Route(path: '/', name: 'cerebro_cli_index', methods: ['GET'])]
    public function index(CerebroCliBuilder $builder, LogRepository $logs): Response
    {
        $modules = $builder->modules();

        return $this->render('cerebro_cli/index.html.twig', [
            'modules' => $modules,
            // Historique conservé par le journal général (rétention JOURNAL_RETENTION_JOURS) / Kept by the general log
            'journal' => $logs->findBy(['Module' => self::MODULE_JOURNAL], ['Date' => 'DESC'], 8),
            'dependances' => $builder->dependances($modules),
            'modele' => $builder->modeleVersion(),
            'prochaine' => $builder->prochaineVersion(),
            'historique' => $builder->historique(),
            'options' => $builder->options(),
            'depots' => CerebroCliBuilder::DEPOTS,
            'desktop_update' => CerebroCliBuilder::DESKTOP_UPDATE,
            'desktop_update_reglages' => CerebroCliBuilder::DESKTOP_UPDATE_REGLAGES,
        ]);
    }

    /**
     * Réglages du prochain paquet (dépôts des postes). S'appliquent aux postes avec le paquet suivant.
     * EN: settings of the next package (computers' repositories), applied to the computers with the next package.
     */
    #[Route(path: '/options', name: 'cerebro_cli_options', methods: ['POST'])]
    public function options(Request $request, CerebroCliBuilder $builder, ActionLogger $logger): Response
    {
        if (!$this->isCsrfTokenValid('cerebro_cli_options', $request->request->get('_token'))) {
            return $this->redirectToRoute('cerebro_cli_index', [], Response::HTTP_SEE_OTHER);
        }
        $depots = (string) $request->request->get('depots');
        $avant = $builder->options()['depots'];
        try {
            $builder->enregistrerOptions($depots);
        } catch (\InvalidArgumentException $e) {
            $this->addFlash('danger', $e->getMessage());

            return $this->redirectToRoute('cerebro_cli_index', [], Response::HTTP_SEE_OTHER);
        }
        if ($depots !== $avant) {
            $logger->logf('Modification', self::MODULE_JOURNAL, 'Dépôts des postes : %s (au prochain paquet)', CerebroCliBuilder::DEPOTS[$depots]);
            $this->addFlash('success', $this->t('Dépôts des postes : %mode%. Construisez un nouveau paquet pour l\'appliquer aux postes.',
                ['%mode%' => $this->t(CerebroCliBuilder::DEPOTS[$depots])]));
        }

        return $this->redirectToRoute('cerebro_cli_index', [], Response::HTTP_SEE_OTHER);
    }

    /**
     * Mise à jour automatique des postes (cerebro-desktop-update) : inclusion, activation et réglages du prochain paquet.
     * EN: automatic computer update: inclusion, activation and settings of the next package.
     */
    #[Route(path: '/desktop-update', name: 'cerebro_cli_desktop_update', methods: ['POST'])]
    public function desktopUpdate(Request $request, CerebroCliBuilder $builder, ActionLogger $logger): Response
    {
        if (!$this->isCsrfTokenValid('cerebro_cli_desktop_update', $request->request->get('_token'))) {
            return $this->redirectToRoute('cerebro_cli_index', [], Response::HTTP_SEE_OTHER);
        }
        $mode = (string) $request->request->get('desktop_update');
        $reglages = $request->request->all('reglages');
        // Jours cochés (1 = lundi … 7 = dimanche) : liste triée « 1 3 5 » / Checked days: sorted list
        $jours = is_array($reglages['jours_recherche'] ?? null) ? $reglages['jours_recherche'] : [];
        $jours = array_values(array_unique(array_filter(array_map('intval', $jours), fn ($j) => $j >= 1 && $j <= 7)));
        sort($jours);
        $reglages['jours_recherche'] = implode(' ', $jours);
        $reglages = array_map(fn ($v) => is_array($v) ? '' : (string) $v, $reglages);
        $avant = $builder->options();
        try {
            $builder->enregistrerDesktopUpdate($mode, $reglages);
        } catch (\InvalidArgumentException $e) {
            $this->addFlash('danger', $this->t($e->getMessage()));

            return $this->redirectToRoute('cerebro_cli_index', [], Response::HTTP_SEE_OTHER);
        }
        $apres = $builder->options();
        $changes = [];
        if ($apres['desktop_update'] !== $avant['desktop_update']) {
            $changes[] = CerebroCliBuilder::DESKTOP_UPDATE[$mode];
        }
        foreach ($apres['reglages'] as $cle => $v) {
            if ($v !== ($avant['reglages'][$cle] ?? '')) {
                $changes[] = $cle . ' = ' . ($v === '' ? '(vide)' : $v);
            }
        }
        if ($changes) {
            $logger->logf('Modification', self::MODULE_JOURNAL, 'Mise à jour automatique des postes : %s (au prochain paquet)', implode(' ; ', $changes));
            $this->addFlash('success', $this->t('Mise à jour automatique des postes enregistrée. Construisez un nouveau paquet pour l\'appliquer aux postes.'));
        }

        return $this->redirectToRoute('cerebro_cli_index', [], Response::HTTP_SEE_OTHER);
    }

    #[Route(path: '/construire', name: 'cerebro_cli_construire', methods: ['POST'])]
    public function construire(Request $request, CerebroCliBuilder $builder, ActionLogger $logger): Response
    {
        if (!$this->isCsrfTokenValid('cerebro_cli', $request->request->get('_token'))) {
            return $this->redirectToRoute('cerebro_cli_index', [], Response::HTTP_SEE_OTHER);
        }
        $user = $this->getUser();
        try {
            $r = $builder->construire($user ? $user->getUserIdentifier() : '?');
        } catch (\RuntimeException $e) {
            $logger->logf('Erreur', self::MODULE_JOURNAL, 'Construction de cerebro-cli refusée : %s', $e->getMessage());
            $this->addFlash('danger', $e->getMessage());

            return $this->redirectToRoute('cerebro_cli_index', [], Response::HTTP_SEE_OTHER);
        }
        $logger->logf('Création', self::MODULE_JOURNAL, 'cerebro-cli %s (modules : %s ; dépôts : %s ; mise à jour des postes : %s ; déposé pour : %s)', $r['version'],
            implode(', ', $r['modules']), $r['depots'] === 'unique' ? 'unique' : 'plusieurs selon le site', $r['desktop_update'], $r['distributions'] ? implode(', ', $r['distributions']) : 'aucune distribution');
        $this->addFlash($r['distributions'] ? 'success' : 'warning', $this->t('cerebro-cli %version% construit.', ['%version%' => $r['version']]) . "\n"
            . implode("\n", array_map(fn ($c) => '✓ ' . $c, $r['controles'])) . "\n"
            . ($r['distributions']
                ? $this->t('Déposé dans les debs de : %dists%. Mettez à jour le dépôt custom testing pour le diffuser aux postes de test.', ['%dists%' => implode(', ', $r['distributions'])])
                : $this->t('Aucune distribution prête : paquet non déposé (vérifiez la page des systèmes).')));

        return $this->redirectToRoute('cerebro_cli_index', [], Response::HTTP_SEE_OTHER);
    }

    #[Route(path: '/telecharger/{version}', name: 'cerebro_cli_telecharger', methods: ['GET'], requirements: ['version' => '[0-9][0-9.]*'])]
    public function telecharger(string $version, CerebroCliBuilder $builder): Response
    {
        $f = $builder->fichier($version);
        if ($f === null) {
            throw $this->createNotFoundException();
        }

        // Type fixé : symfony/mime n'est pas installé (pas de détection) / Fixed type: symfony/mime is not installed
        return (new BinaryFileResponse($f, 200, ['Content-Type' => 'application/vnd.debian.binary-package']))->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, basename($f));
    }
}
