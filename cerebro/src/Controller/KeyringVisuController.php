<?php

namespace App\Controller;

use App\Service\CerebroKeys;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Pages appelées par les postes (cerebro-cli 86 et plus), protégées par Apache comme le reste de /visu.
 * Les anciens cerebro-cli ne les appellent pas ; les nouveaux cerebro-cli, face à un serveur qui ne les
 * a pas encore (404), restent au fonctionnement précédent.
 *
 * EN: pages called by the computers (cerebro-cli 86+), protected by Apache like the rest of /visu.
 *     A new cerebro-cli facing an older server (404) keeps the previous behaviour.
 */
class KeyringVisuController extends AbstractController
{
    public function __construct(private readonly CerebroKeys $cles)
    {
    }

    /** Ce que le serveur sait faire (clé=valeur) / What the server can do (key=value) */
    #[Route(path: '/visu/keyring/capabilities', name: 'visu_keyring_capabilities', methods: ['GET'])]
    public function capacites(): Response
    {
        return new Response($this->cles->capacites(), 200, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store']);
    }

    /**
     * Signalement d'un poste : /visu/keyring/report?host=…&version=…&cli=…&gpg=…&https=…&trust=…&sources=…
     * EN: computer report
     */
    #[Route(path: '/visu/keyring/report', name: 'visu_keyring_report', methods: ['GET', 'POST'])]
    public function rapport(Request $request): Response
    {
        $valeur = fn (string $n) => $request->query->get($n) ?? $request->request->get($n);
        $hote = trim((string) ($valeur('host') ?? ''));
        if ($hote === '' || !preg_match('/^[A-Za-z0-9._-]{1,255}$/', $hote)) {
            return new Response("ERROR host\n", 400, ['Content-Type' => 'text/plain']);
        }
        $donnees = [];
        foreach (['version', 'cli', 'gpg', 'https', 'trust', 'sources'] as $champ) {
            $donnees[$champ] = $valeur($champ);
        }
        $this->cles->enregistrerRapport($hote, $donnees, $request->getClientIp());

        return new Response("OK\n", 200, ['Content-Type' => 'text/plain']);
    }

    /**
     * Secours : dernière version de cerebro-keyring par HTTPS (quand apt ne peut plus valider le dépôt custom).
     * EN: rescue: latest cerebro-keyring over HTTPS (when apt can no longer validate the custom repository).
     */
    #[Route(path: '/visu/keyring/latest.deb', name: 'visu_keyring_latest', methods: ['GET'])]
    public function dernier(Request $request): Response
    {
        $fichier = $this->cles->fichierPaquet((string) $this->getParameter('debs_directory'), $request->query->get('dist'));
        if ($fichier === null) {
            return new Response("No cerebro-keyring package\n", 404, ['Content-Type' => 'text/plain']);
        }
        $r = new BinaryFileResponse($fichier, 200, ['Content-Type' => 'application/vnd.debian.binary-package']);
        $r->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, basename($fichier));

        return $r;
    }
}
