<?php

namespace App\Controller\Traits;

use App\Entity\Vpn;
use App\Service\ActionLogger;
use App\Service\IpManuelleService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Process\Process;

trait GestionConnexionDistanteTrait
{
    /** Erreurs du script des serveurs VPN pendant la requête, affichées en message / VPN servers script errors, shown as messages */
    private array $erreursScript = [];

    /**
     * Lance /tools/gestion_symfony_proxy.sh (action, catégorie, login, mot de passe, OS, IP).
     * Code retour : 0 fait ; 2 fait sur le serveur mais fichier non récupéré ; 1 refusé (réponse du serveur sur la sortie d'erreur).
     * EN: runs the VPN servers script. Exit code: 0 done; 2 done on the server but file not fetched; 1 refused.
     */
    private function lancerScript(array $arguments): Process
    {
        $process = new Process(array_map('strval', $arguments));
        // ssh + scp vers plusieurs serveurs : au-delà des 60 s par défaut / ssh + scp to several servers: beyond the 60 s default
        $process->setTimeout(180);
        try {
            $process->run();
        } catch (\Symfony\Component\Process\Exception\ProcessTimedOutException $e) {
            $this->erreursScript[] = ['code' => 1, 'message' => $this->t('Serveur VPN : pas de réponse dans le délai (%action% %categorie%).', ['%action%' => $arguments[1] ?? '', '%categorie%' => $arguments[2] ?? ''])];

            return $process;
        }
        $code = $process->getExitCode();
        if ($code !== 0) {
            $detail = trim($process->getErrorOutput()) ?: trim($process->getOutput());
            $mdp = (string) ($arguments[4] ?? '');
            if (strlen($mdp) >= 4) {
                $detail = str_replace($mdp, '********', $detail);
            }
            $this->erreursScript[] = ['code' => $code, 'message' => $detail !== '' ? $detail : sprintf('%s %s : code %d', $arguments[1] ?? '', $arguments[2] ?? '', $code)];
        }

        return $process;
    }

    /** Action faite sur le serveur (code 0, ou 2 : fichier non récupéré) / Action done on the server */
    private function scriptReussi(Process $process): bool
    {
        return in_array($process->getExitCode(), [0, 2], true);
    }

    /** Messages des erreurs du script (rouge : refusé ; orange : fichier non récupéré) / Script error messages */
    private function afficherErreursScript(): void
    {
        foreach ($this->erreursScript as $e) {
            $this->addFlash($e['code'] === 2 ? 'warning' : 'danger', $this->t('Serveur VPN : %detail%', ['%detail%' => $e['message']]));
        }
        $this->erreursScript = [];
    }

    /**
     * Point d'entrée générique pour maj_vpn / maj_wg_pc / maj_wg_gsm.
     * $ip et $zenOs proviennent de la recherche automatique (base externe), ou null si indisponible.
     */
    private function traiterMajConnexion(
        Vpn $vpn,
        string $type,
        string $categorie,
        string $login,
        ?string $ip,
        ?string $zenOs,
        ActionLogger $logger,
        ?string $ipExistante = null
    ): JsonResponse {
        if ($ip === null || $ip === '') {
            $entityManager = $this->managerRegistry->getManager();
            $entityManager->flush(); // conserve un éventuel commentaire déjà posé

            return new JsonResponse([
                'status'      => 'ip_manquante',
                'type'        => $type,
                'vpnId'       => $vpn->getId(),
                'message'     => $vpn->getCommentaires() ?: $this->t('Aucune IP disponible.'),
                'ipExistante' => $ipExistante,
                // Système d'exploitation demandé seulement pour OpenVPN (fichier .ovpn ou .conf) ; pas pour WireGuard
                // EN: operating system asked for OpenVPN only (.ovpn or .conf file); not for WireGuard
                'osRequis'    => $categorie === 'vpn',
            ]);
        }

        return $this->finaliserMaj($vpn, $categorie, $login, $ip, $zenOs, $logger);
    }

    /**
     * Point d'entrée générique pour la soumission de la modale (IP + OS saisis manuellement).
     */
    private function traiterMajConnexionManuelle(
        Request $request,
        Vpn $vpn,
        string $type,
        string $categorie,
        string $login,
        ActionLogger $logger,
        IpManuelleService $ipManuelleService
    ): JsonResponse {
        $ipManuelle = trim((string) $request->request->get('ip_manuelle', ''));
        $osManuel = $request->request->get('os_manuel', '');

        if ($ipManuelle === '') {
            return new JsonResponse(['status' => 'ip_vide']);
        }

        // OS seulement pour OpenVPN ; ignoré pour WireGuard / OS for OpenVPN only; ignored for WireGuard
        if ($categorie !== 'vpn') {
            $osManuel = null;
        } elseif (!in_array($osManuel, ['UBUNTU', 'WINDOWS'], true)) {
            return new JsonResponse([
                'status'  => 'os_invalide',
                'message' => $this->t("Veuillez sélectionner un système d'exploitation."),
            ]);
        }

        $utilisateur = $vpn->getIdUtilisateurs();

        $conflit = $ipManuelleService->trouverConflitIp($type, $ipManuelle, $utilisateur->getId());
        if ($conflit !== null) {
            return new JsonResponse([
                'status'  => 'ip_deja_utilisee',
                'message' => $this->t("L'adresse IP %ip% est déjà utilisée par %login%.", ['%ip%' => $ipManuelle, '%login%' => $conflit->getLogin()]),
            ]);
        }

        $ipManuelleService->attribuerIp($type, $utilisateur, $ipManuelle);
        $vpn->setCommentaires("IP saisie manuellement.");

        return $this->finaliserMaj($vpn, $categorie, $login, $ipManuelle, $osManuel, $logger);
    }

    private function finaliserMaj(
        Vpn $vpn,
        string $categorie,
        string $login,
        string $ip,
        ?string $zenOs,
        ActionLogger $logger
    ): JsonResponse {
        $entityManager = $this->managerRegistry->getManager();

        $os = ($zenOs === "UBUNTU") ? "Linux" : "Windows";

        // Si rien n'est encore configuré pour cette catégorie, on crée directement
        // (pas de "remove" sur une configuration qui n'existe pas encore).
        switch ($categorie) {
            case 'vpn':
                $dejaActif = $vpn->getAccesVPN() == 1;
                break;
            case 'wggsm':
                $dejaActif = $vpn->getWGGSM() == 1;
                break;
            case 'wgpc':
                $dejaActif = $vpn->getWGPC() == 1;
                break;
            default:
                $dejaActif = false;
        }
        $action = $dejaActif ? 'maj' : 'creation';

        $process = $this->lancerScript(['/tools/gestion_symfony_proxy.sh', $action, $categorie, $login, "0", $os, $ip]);

        $fileUrl = null;
        $succes = $this->scriptReussi($process);

        if (!$succes) {
            // Refusé par le serveur : l'accès n'est pas marqué actif, la réponse du serveur est affichée
            // EN: refused by the server: the access is not marked active, the server answer is shown
            $erreur = end($this->erreursScript);
            $this->erreursScript = [];
            $logger->logf('Erreur', 'Attribution VPN / Proxy', 'User : %s : %s %s : %s', $login,
                $action === 'creation' ? 'Création' : 'Régénération', $categorie, $erreur['message'] ?? 'ERREUR');
            $entityManager->flush();

            return new JsonResponse([
                'status' => 'erreur',
                'message' => $this->t('Serveur VPN : %detail%', ['%detail%' => $erreur['message'] ?? '']),
            ]);
        } else {
            // Le script a réussi -> on marque la connexion comme active
            // et on construit l'URL publique du fichier généré (le cas échéant)
            switch ($categorie) {
                case 'vpn':
                    $vpn->setAccesVPN(true);
                    break;
                case 'wggsm':
                    $vpn->setWGGSM(true);
                    $vpn->setDateCreationWGGSM(new \DateTime());
                    $fileUrl = '/ovpn/wggsm_' . $login . '.png';
                    break;
                case 'wgpc':
                    $vpn->setWGPC(true);
                    $vpn->setDateCreationWGPC(new \DateTime());
                    $fileUrl = '/ovpn/wgpc_' . $login . '.conf';
                    break;
            }
        }

        if ($process->getExitCode() === 2) {
            // Fait sur le serveur, mais fichier non récupéré : message orange après le rechargement
            // EN: done on the server but file not fetched: orange message after reload
            $fileUrl = null;
            $this->afficherErreursScript();
        }

        $libelles = [
            'vpn'   => 'OpenVPN',
            'wggsm' => 'WireGuard GSM',
            'wgpc'  => 'WireGuard PC',
        ];
        $libelleCategorie = $libelles[$categorie] ?? $categorie;
        $libelleAction = $action === 'creation' ? 'Création' : 'Régénération';
        $statut = $succes ? 'OK' : 'ERREUR';

        $logger->logf(
            $action === 'creation' ? 'Ajout' : 'Mise à jour',
            'Attribution VPN / Proxy', 'User : %s : %s %s : %s', $login, $libelleAction, $libelleCategorie, $statut);

        $entityManager->flush();

        return new JsonResponse([
            'status'  => 'ok',
            'message' => $this->t('Mise à jour effectuée avec succès.'),
            'fileUrl' => $fileUrl,
        ]);
    }
}
