<?php

namespace App\Controller;

use Doctrine\Persistence\ManagerRegistry;
use App\Entity\ServeurStatut;
use App\Form\ServeurStatutType;
use App\Repository\ServeurStatutRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use App\Service\ActionLogger; // Pour Log
#[Route(path: '/admin/serveur/statut')]
class ServeurStatutController extends AbstractController
{
    public function __construct(private readonly ManagerRegistry $managerRegistry)
    {
    }

    private const LOG_MODULE = 'Gestion statut serveur';

    private const LIBELLES_STATUT = [
        0 => 'Hors ligne',
        1 => 'En production',
        3 => 'Mise à jour',
    ];

    #[Route(path: '/', name: 'serveur_statut_index', methods: ['GET'])]
    public function index(ServeurStatutRepository $serveurStatutRepository): Response
    {
        // Les variables globe_* sont fournies par App\Twig\StatutGlobalsExtension
        return $this->render('serveur_statut/index.html.twig', [
            'serveur_statuts' => $serveurStatutRepository->findAll(),
        ]);
    }

    #[Route(path: '/new', name: 'serveur_statut_new', methods: ['GET', 'POST'])]
    public function new(Request $request, ActionLogger $logger): Response
    {
        $serveurStatut = new ServeurStatut();
        $form = $this->createForm(ServeurStatutType::class, $serveurStatut);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager = $this->managerRegistry->getManager();
            $entityManager->persist($serveurStatut);
            $entityManager->flush();

            $etat = $this->etatStatut($serveurStatut);
            $logger->logf('Ajout', self::LOG_MODULE, 'Statut serveur : %s | VPN actifs : %s | Menus masqués : %s', $etat['statut'], implode(', ', array_keys(array_filter($etat['vpn']))) ?: 'aucun', implode(', ', array_keys(array_filter($etat['menus'], function ($visible) { return !$visible; }))) ?: 'aucun');

            return $this->redirectToRoute('serveur_statut_index');
        }

        return $this->render('serveur_statut/new.html.twig', [
            'serveur_statut' => $serveurStatut,
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/{id}', name: 'serveur_statut_show', methods: ['GET'])]
    public function show(ServeurStatut $serveurStatut): Response
    {
        return $this->render('serveur_statut/show.html.twig', [
            'serveur_statut' => $serveurStatut,
        ]);
    }

    #[Route(path: '/{id}/edit', name: 'serveur_statut_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, ServeurStatut $serveurStatut, ActionLogger $logger): Response
    {
        $avant = $this->etatStatut($serveurStatut);

        $form = $this->createForm(ServeurStatutType::class, $serveurStatut);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->managerRegistry->getManager()->flush();
            $apres = $this->etatStatut($serveurStatut);

            // Statut du serveur
            if ($avant['statut'] !== $apres['statut']) {
                $logger->logf('Modification', self::LOG_MODULE, 'Statut serveur : %s -> %s', $avant['statut'], $apres['statut']);
            }

            // Types de VPN gérés
            $changementsVpn = [];
            foreach ($apres['vpn'] as $libelle => $actif) {
                if ($avant['vpn'][$libelle] !== $actif) {
                    $changementsVpn[] = sprintf('%s %s', $libelle, $actif ? 'activé' : 'désactivé');
                }
            }
            if ($changementsVpn) {
                $logger->logf('Modification', self::LOG_MODULE, 'Types de VPN : %s', implode(', ', $changementsVpn));
            }

            // Menus affichés
            $changementsMenus = [];
            foreach ($apres['menus'] as $libelle => $visible) {
                if ($avant['menus'][$libelle] !== $visible) {
                    $changementsMenus[] = sprintf('%s %s', $libelle, $visible ? 'affiché' : 'masqué');
                }
            }
            if ($changementsMenus) {
                $logger->logf('Modification', self::LOG_MODULE, 'Menus : %s', implode(', ', $changementsMenus));
            }

            return $this->redirectToRoute('serveur_statut_index');
        }
        return $this->render('serveur_statut/edit.html.twig', [
            'serveur_statut' => $serveurStatut,
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/{id}', name: 'serveur_statut_delete', methods: ['DELETE'])]
    public function delete(Request $request, ServeurStatut $serveurStatut, ActionLogger $logger): Response
    {
        if ($this->isCsrfTokenValid('delete'.$serveurStatut->getId(), $request->request->get('_token'))) {
            $statut = $this->etatStatut($serveurStatut)['statut'];
            $entityManager = $this->managerRegistry->getManager();
            $entityManager->remove($serveurStatut);
            $entityManager->flush();

            $logger->logf('Suppression', self::LOG_MODULE, 'Statut serveur supprimé (était : %s)', $statut);
        }

        return $this->redirectToRoute('serveur_statut_index');
    }

    /**
     * Photographie de la configuration, pour comparer avant / après enregistrement.
     */
    private function etatStatut(ServeurStatut $serveurStatut): array
    {
        $masques = $serveurStatut->getMenusMasques();
        $menus = [];
        foreach (ServeurStatut::MENUS as $cle => $menu) {
            $menus[$menu[0]] = !in_array($cle, $masques, true);
        }

        $statut = $serveurStatut->getStatuts();

        return [
            'statut' => self::LIBELLES_STATUT[$statut] ?? (string) $statut,
            'vpn' => [
                'OpenVPN'       => (bool) $serveurStatut->getOpenvpn(),
                'Proxy'         => (bool) $serveurStatut->getProxy(),
                'WireGuard GSM' => (bool) $serveurStatut->getWGGSM(),
                'WireGuard PC'  => (bool) $serveurStatut->getWGPC(),
            ],
            'menus' => $menus,
        ];
    }

    /**
     * La colonne Details du log est limitée à 255 caractères.
     */
    private function tronquer(string $texte): string
    {
        return mb_strlen($texte) > 255 ? mb_substr($texte, 0, 252) . '...' : $texte;
    }
}
