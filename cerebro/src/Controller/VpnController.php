<?php

namespace App\Controller;

use Doctrine\Persistence\ManagerRegistry;
use Symfony\Contracts\Service\Attribute\Required;
use App\Entity\Vpn;
use App\Entity\Utilisateurs;
use App\Entity\WgPartage;
use App\Form\VpnType;
use App\Form\VpnEditType;
use App\Repository\VpnRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Process\Process;
use App\Service\ActionLogger; // Pour Log
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use App\Controller\Traits\GestionConnexionDistanteTrait;
use App\Service\IpManuelleService;
use App\Service\WgPartageService;
use App\Service\ExternalDbIp;
use Symfony\Component\HttpFoundation\JsonResponse;

#[Route(path: '/admin/vpn')]
class VpnController extends AbstractController
{
    use \App\Controller\Traits\TraductionTrait;

  use GestionConnexionDistanteTrait;
  private $params;

  /** @var WgPartageService|null Liens de partage WG GSM (injecté via setWgPartageService) */
  private $wgPartageService;

  public function __construct(ParameterBagInterface $params, private readonly ManagerRegistry $managerRegistry)
  {
    $this->params = $params;
  }

  /**
   * Appelé automatiquement par Symfony (autowiring) grâce à l'annotation @required.
   */
  #[Required]
  public function setWgPartageService(WgPartageService $wgPartageService): void
  {
    $this->wgPartageService = $wgPartageService;
  }

  /**
   * Base externe ExternalDB (injectée via setExternalDb) / ExternalDB external database (injected via setExternalDb)
   */
  private ?ExternalDbIp $externalDb = null;

  #[Required]
  public function setExternalDb(ExternalDbIp $externalDb): void
  {
    $this->externalDb = $externalDb;
  }

  /** Plage IP (motif LIKE) et libellé de chaque accès / IP range (LIKE pattern) and label of each access */
  private const ACCES_EXTERNALDB = [
    'vpn'   => ['external_ovpn_ip', 'OpenVPN'],
    'wgpc'  => ['external_wgpc_ip', 'WireGuard PC'],
    'wggsm' => ['external_wggsm_ip', 'WireGuard GSM'],
  ];

  /**
   * Raison d'un échec ExternalDB, en texte source (traduit pour l'écran, tel quel dans le journal)
   * EN: reason of a ExternalDB failure, as source text (translated on screen, as is in the log)
   */
  private const RAISONS_EXTERNALDB = [
    ExternalDbIp::INJOIGNABLE  => 'Base ExternalDB injoignable : IP %acces% à saisir manuellement.',
    ExternalDbIp::ERREUR_SQL   => 'Erreur de requête sur la base ExternalDB : IP %acces% à saisir manuellement.',
    ExternalDbIp::MOTIF_VIDE   => 'Plage IP %acces% non configurée : IP à saisir manuellement.',
    ExternalDbIp::LOGIN_ABSENT => 'Login %login% introuvable dans ExternalDB : IP %acces% à saisir manuellement.',
    ExternalDbIp::AUCUNE_IP    => 'Aucune IP %motif% dans ExternalDB pour %login% : IP %acces% à saisir manuellement.',
  ];

  /**
   * IP ExternalDB d'un accès (vpn, wgpc, wggsm), sans condition de mot de passe. En cas d'échec, la raison est
   * journalisée (si $journaliser) et renvoyée traduite dans « message ».
   * EN: ExternalDB IP of an access, with no password condition. On failure, the reason is logged (if $journaliser)
   *     and returned translated in "message".
   *
   * @return array{ip: ?string, os: ?string, lignes: list<array<string, mixed>>, raison: ?string, detail: string, message: ?string}
   */
  private function ipExternalDb(string $login, string $categorie, ActionLogger $logger, bool $journaliser = true): array
  {
    [$cle, $libelle] = self::ACCES_EXTERNALDB[$categorie];
    $motif = (string) $this->params->get($cle);
    $resultat = $this->externalDb->rechercherIp($login, $motif);
    $resultat['message'] = null;
    if ($resultat['raison'] === null) {
      return $resultat;
    }
    $valeurs = ['%acces%' => $libelle, '%login%' => $login, '%motif%' => $motif];
    $texte = self::RAISONS_EXTERNALDB[$resultat['raison']];
    $resultat['message'] = $this->t($texte, $valeurs);
    if ($journaliser) {
      $logger->logf('Erreur', 'Attribution VPN / Proxy', 'User : %s : %s : IP non trouvée : %s%s',
        $login, $libelle, strtr($texte, $valeurs), $resultat['detail'] !== '' ? ' (' . $resultat['detail'] . ')' : '');
    }

    return $resultat;
  }

  /**
   * Mot de passe ExternalDB (nécessaire au proxy seulement) ; échec journalisé si $journaliser
   * EN: ExternalDB password (needed by the proxy only); failure logged if $journaliser
   */
  private function mdpExternalDb(string $login, ActionLogger $logger, bool $journaliser): ?string
  {
    $resultat = $this->externalDb->motDePasse($login);
    if ($resultat['mdp'] === null && $journaliser) {
      $raisons = [
        ExternalDbIp::INJOIGNABLE  => 'base ExternalDB injoignable',
        ExternalDbIp::ERREUR_SQL   => 'erreur de requête sur la base ExternalDB',
        ExternalDbIp::LOGIN_ABSENT => 'login ou mot de passe introuvable dans ExternalDB',
      ];
      $logger->logf('Erreur', 'Attribution VPN / Proxy', 'User : %s : Proxy impossible : %s%s',
        $login, $raisons[$resultat['raison']] ?? $resultat['raison'], $resultat['detail'] !== '' ? ' (' . $resultat['detail'] . ')' : '');
      $this->addFlash('warning', $this->t('Proxy non activé pour %login% : mot de passe introuvable dans ExternalDB (ou base injoignable).', ['%login%' => $login]));
    }

    return $resultat['mdp'];
  }

    #[Route(path: '/', name: 'vpn_index', methods: ['GET'])]
    public function index(VpnRepository $vpnRepository): Response
    {
        return $this->render('vpn/index.html.twig', [
            'vpns' => $vpnRepository->findAll(),
        ]);
    }

/**
 * Gère l'appel au script bash pour WireGuard PC ou GSM, en fonction de
 * l'état initial (avant soumission) et de l'état demandé (après soumission).
 * Met aussi à jour l'IP sur l'utilisateur en base si une IP est trouvée.
 */
private function gererWireGuard(
    Vpn $vpn,
    Utilisateurs $utilisateur,
    string $login,
    string $categorie,
    bool $etaitActif,
    bool $estActif,
    ActionLogger $logger
): void {
    if (!$etaitActif && !$estActif) {
        // Rien à faire : ni actif avant, ni demandé maintenant
        return;
    }

    if ($etaitActif && $estActif) {
        // Rien à faire : déjà actif avant, toujours actif maintenant (pas de changement)
        return;
    }

    $entityManager = $this->managerRegistry->getManager();
    $libelle = $categorie === 'wgpc' ? 'WireGuard PC' : 'WireGuard GSM';

    if (!$estActif) {
        // Désactivation demandée
        $process = $this->lancerScript(['/tools/gestion_symfony_proxy.sh', 'remove', $categorie, $login, "0", "0", $this->ipWireGuard($utilisateur, $categorie)]);

        if (!$this->scriptReussi($process)) {
            // Refusé par le serveur : l'accès reste actif dans Cerebro (nouvel essai possible, pas de doublon au renouvellement)
            // EN: refused by the server: the access stays active in Cerebro (retry possible, no duplicate on renewal)
            $categorie === 'wgpc' ? $vpn->setWGPC(1) : $vpn->setWGGSM(1);
            $logger->logf('Erreur', 'Attribution VPN / Proxy', 'User : %s : Suppression %s : ERREUR', $login, $libelle);

            return;
        }

        if ($categorie === 'wgpc') {
            $vpn->setWGPC(0);
            $vpn->setDateCreationWGPC(null);
            $utilisateur->setIPWGPC(null);
        } else {
            $vpn->setWGGSM(0);
            $vpn->setDateCreationWGGSM(null);
            $utilisateur->setIPWGGSM(null);
        }
        $entityManager->persist($utilisateur);

        // Tunnel supprimé : les liens de partage en attente n'ont plus lieu d'être
        $this->revoquerPartagesWg($vpn, $categorie);

        $logger->logf(
            'Suppression',
            'Attribution VPN / Proxy', 'User : %s : Suppression %s : %s', $login, $libelle, 'OK');

        return;
    }

    // IP cherchée dans ExternalDB sans condition de mot de passe ; raison de l'échec journalisée
    // EN: IP looked up in ExternalDB with no password condition; failure reason logged
    $zen = $this->ipExternalDb($login, $categorie, $logger);

    if ($zen['ip'] === null) {
        // Pas d'IP : on ne peut pas activer ; la mise à jour de la fiche permettra la saisie manuelle
        // EN: no IP: cannot activate; the record update allows a manual entry
        if ($categorie === 'wgpc') {
            $vpn->setWGPC(0);
        } else {
            $vpn->setWGGSM(0);
        }
        $this->addFlash('warning', $zen['message']);

        return;
    }

    $ip = $zen['ip'];
    $os = ($zen['os'] === 'UBUNTU') ? 'Linux' : 'Windows';

    if ($categorie === 'wgpc') {
        $utilisateur->setIPWGPC($ip);
    } else {
        $utilisateur->setIPWGGSM($ip);
    }
    $entityManager->persist($utilisateur);

    $action = $etaitActif ? 'maj' : 'creation';

    $process = $this->lancerScript(['/tools/gestion_symfony_proxy.sh', $action, $categorie, $login, "0", $os, $ip]);

    if (!$this->scriptReussi($process)) {
        // Refusé par le serveur : création non faite (case décochée) ; régénération : l'accès existant reste actif
        // EN: refused by the server: no creation (box unticked); renewal: the existing access stays active
        if ($action === 'creation') {
            $categorie === 'wgpc' ? $vpn->setWGPC(0) : $vpn->setWGGSM(0);
        }
        $logger->logf('Erreur', 'Attribution VPN / Proxy', 'User : %s : %s %s : ERREUR', $login, $action === 'creation' ? 'Création' : 'Régénération', $libelle);

        return;
    }

    // Nouvelle configuration générée : un ancien lien non consulté afficherait
    // le nouveau QR code, on le révoque
    $this->revoquerPartagesWg($vpn, $categorie);

    // La date de création est mise à jour aussi bien à la création initiale
    // qu'à chaque révocation / régénération (action "maj")
    if ($categorie === 'wgpc') {
        $vpn->setDateCreationWGPC(new \DateTime());
    } else {
        $vpn->setDateCreationWGGSM(new \DateTime());
    }

    $logger->logf(
        $action === 'creation' ? 'Ajout' : 'Mise à jour',
        'Attribution VPN / Proxy', 'User : %s : %s %s : %s', $login, $action === 'creation' ? 'Création' : 'Régénération', $libelle, 'OK');
}

/** IP du tunnel connue de Cerebro (transmise au serveur à la suppression) / Tunnel IP known by Cerebro (sent to the server on removal) */
private function ipWireGuard(?Utilisateurs $utilisateur, string $categorie): string
{
    $ip = $utilisateur ? ($categorie === 'wgpc' ? $utilisateur->getIPWGPC() : $utilisateur->getIPWGGSM()) : null;

    return $ip ?: '0';
}

/**
 * Retire tous les accès de la fiche sur les serveurs (suppression de la fiche).
 * Chaque accès retiré est remis à zéro ; renvoie false si un serveur a refusé : la fiche est alors gardée
 * avec les seuls accès restants, pour un nouvel essai sans doublon.
 * EN: removes every access of the record on the servers; each removed access is reset; false if a server refused
 *     (the record is then kept with the remaining accesses only, for a retry without duplicates).
 */
private function retirerTousLesAcces(Vpn $vpn, Utilisateurs $utilisateur, string $login): bool
{
    $ok = true;
    $acces_vpn = $vpn->getAccesVPN() == 1;
    $acces_proxy = $vpn->getAccesProxy() == 1;
    $categorie = $acces_vpn && $acces_proxy ? 'vpn_proxy' : ($acces_vpn ? 'vpn' : ($acces_proxy ? 'proxy' : null));
    if ($categorie !== null) {
        if ($this->scriptReussi($this->lancerScript(['/tools/gestion_symfony_proxy.sh', 'remove', $categorie, $login, "0", "0", "0"]))) {
            $vpn->setAccesVPN(0);
            $vpn->setAccesProxy(0);
            $utilisateur->setIPOVPN(null);
        } else {
            $ok = false;
        }
    }
    foreach (['wgpc' => $vpn->getWGPC() == 1, 'wggsm' => $vpn->getWGGSM() == 1] as $cat => $actif) {
        if (!$actif) {
            continue;
        }
        if ($this->scriptReussi($this->lancerScript(['/tools/gestion_symfony_proxy.sh', 'remove', $cat, $login, "0", "0", $this->ipWireGuard($utilisateur, $cat)]))) {
            if ($cat === 'wgpc') {
                $vpn->setWGPC(0)->setDateCreationWGPC(null);
                $utilisateur->setIPWGPC(null);
            } else {
                $vpn->setWGGSM(0)->setDateCreationWGGSM(null);
                $utilisateur->setIPWGGSM(null);
                $this->revoquerPartagesWg($vpn, 'wggsm');
            }
        } else {
            $ok = false;
        }
    }

    return $ok;
}

/**
 * Accès dont l'option est désactivée dans « Statut de Cerebro » : absents du formulaire, ils seraient lus comme
 * décochés et supprimés sur les serveurs. On garde leur valeur d'avant.
 * EN: accesses whose option is disabled in "Statut de Cerebro" are not in the form and would read as unticked
 *     (removed on the servers): their previous value is kept.
 */
private function garderAccesMasques(Vpn $vpn, array $avant): void
{
    $statut = $this->managerRegistry->getRepository(\App\Entity\ServeurStatut::class)->findOneBy([]);
    if (!$statut?->getOpenvpn()) {
        $vpn->setAccesVPN($avant['vpn']);
    }
    if (!$statut?->getProxy()) {
        $vpn->setAccesProxy($avant['proxy']);
    }
    if (!$statut?->getWGPC()) {
        $vpn->setWGPC($avant['wgpc']);
    }
    if (!$statut?->getWGGSM()) {
        $vpn->setWGGSM($avant['wggsm']);
    }
}

/**
 * Révoque les liens de partage non consultés du tunnel WireGuard GSM.
 * Sans effet pour WG PC (pas de lien de partage pour l'instant).
 *
 * getId() === null : VPN en cours de création (new(), avant flush) -> aucun lien
 * ne peut exister, et Doctrine refuserait une entité sans identifiant dans la requête.
 */
private function revoquerPartagesWg(Vpn $vpn, string $categorie): void
{
    if ($categorie === 'wggsm' && $vpn->getId() !== null && $this->wgPartageService !== null) {
        $this->wgPartageService->revoquer($vpn, WgPartage::TYPE_GSM);
    }
}

    #[Route(path: '/new', name: 'vpn_new', methods: ['GET', 'POST'])]
    public function new(Request $request, ActionLogger $logger): Response
    {
        $vpn = new Vpn();
        $form = $this->createForm(VpnType::class, $vpn);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager = $this->managerRegistry->getManager();
            $entityManager->persist($vpn);
// Écriture serveur proxy

// Récupération du login de l'utilisateur

            $id_utilisateur=$vpn->getIdUtilisateurs();
            $repo_utilisateur = $this->managerRegistry->getRepository(Utilisateurs::class);
            $utilisateur = $repo_utilisateur->find($id_utilisateur);
            $login = $utilisateur->getLogin();

// Mise en place de l'action dans le script

            $action = "creation";

// IP OpenVPN cherchée sans condition de mot de passe ; mot de passe demandé seulement pour le proxy
// EN: OpenVPN IP looked up with no password condition; password asked for the proxy only
              $acces_vpn = $vpn->getAccesVPN();
              $acces_proxy = $vpn->getAccesProxy();
              $mdp = $acces_proxy == 1 ? $this->mdpExternalDb($login, $logger, true) : null;
              if ($acces_proxy == 1 && $mdp === null) {
                // Proxy sans mot de passe impossible : accès proxy non créé / Proxy without password impossible: not created
                $vpn->setAccesProxy(0);
              }
              $mdp = $mdp ?? "0"; // comme maj_vpn : pas de mot de passe pour OpenVPN seul / like maj_vpn: no password for OpenVPN alone
              $zen = $this->ipExternalDb($login, 'vpn', $logger, $acces_vpn == 1);
              $ip = $zen['ip'] ?? "0";
              $zen_os = $zen['os'];

              if ( empty($ip)){
                $vpn->setCommentaires($acces_vpn == 1 ? $zen['message'] : "Pas d'IP VPN !");
                if ($acces_vpn == 1) {
                  $this->addFlash('warning', $zen['message']);
                }
              } else {
                // Mise à jour du champ IP_OPENVPN de l'utilisateur
                $utilisateur->setIPOVPN($ip);
                $entityManager->persist($utilisateur);
              }
              if ($zen_os == "UBUNTU") {
                  $os = "Linux";
              } else {
                  $os = "Windows";
              }
  // Mise en place des catégories où seront faite les actions

              $acces_vpn = $vpn->getAccesVPN();
              $acces_proxy = $vpn->getAccesProxy();
              $acces_wggsm = $vpn->getWGGSM();
              $acces_wgpc = $vpn->getWGPC();
              if (($acces_vpn == 1) && ($acces_proxy == 1)) {
                $categorie = "vpn_proxy";
              }
              elseif (($acces_vpn == 1) && ($acces_proxy == 0)) {
                $categorie = "vpn";
              }
              elseif (($acces_vpn == 0) && ($acces_proxy == 1)) {
                $categorie = "proxy";
              }
              else {
                $categorie = "rien";
              }

              if ( $categorie == "proxy" ){
                $vpn->setCommentaires("");
                $process = $this->lancerScript(['/tools/gestion_symfony_proxy.sh', "$action", "$categorie", "$login", "$mdp", "$os", "$ip"]);
                // Fin Écriture serveur proxy
              }
              if ( $categorie == "vpn" || $categorie == "vpn_proxy" ){
                if ($ip != "0"){
                  $process = $this->lancerScript(['/tools/gestion_symfony_proxy.sh', "$action", "$categorie", "$login", "$mdp", "$os", "$ip"]);
                  // Fin Écriture serveur proxy
                }
                else {
                  $vpn->setAccesVPN(0);
                  if ($categorie == "vpn_proxy") {
                    // Pas d'IP OpenVPN : le proxy demandé est créé seul / No OpenVPN IP: the requested proxy is created alone
                    $process = $this->lancerScript(['/tools/gestion_symfony_proxy.sh', "$action", "proxy", "$login", "$mdp", "$os", "$ip"]);
                  }
                }
              }

              // Gestion WireGuard PC / GSM (pas encore actifs avant création)
              $this->gererWireGuard($vpn, $utilisateur, $login, 'wgpc', false, $acces_wgpc == 1, $logger);
              $this->gererWireGuard($vpn, $utilisateur, $login, 'wggsm', false, $acces_wggsm == 1, $logger);

              // Debut log
            if ( $vpn->getAccesVPN() == 1 ) {
              $log_vpn = "Vpn actif";
            }
            else {
              $log_vpn = "Vpn non actif";
            }
            if ( $vpn->getAccesProxy() == 1 ) {
              $log_proxy = "Proxy actif";
            }
            else {
              $log_proxy = "Proxy non actif";
            }
            $user = $vpn->getIdUtilisateurs()->getLogin();
            $logger->logf(
                'Ajout',            // action : Ajout, Modification, Suppression
                'Attribution VPN / Proxy', 'User : %s : %s : %s', $user, $log_vpn, $log_proxy);
            // Fin log

// Fin Écriture serveur proxy
            $entityManager->flush();
            $this->afficherErreursScript();
            return $this->redirectToRoute('vpn_index');
        }

        return $this->render('vpn/new.html.twig', [
            'vpn' => $vpn,
            'form' => $form->createView(),
        ]);
    }

    /**
     * Fichier d'un accès (QR code WG GSM, configuration WG PC ou OpenVPN), servi avec la connexion Cerebro.
     * Le dossier public/ovpn reste protégé par Apache (identifiants CEREBRO_RECUP_*, pour les postes) : l'interface
     * ne passe plus par lui, plus de mot de passe à saisir.
     * EN: access file (WG GSM QR code, WG PC or OpenVPN configuration), served with the Cerebro login; the public/ovpn
     *     folder stays protected by Apache for the computers, the interface no longer goes through it.
     */
    #[Route(path: '/{id}/fichier/{type}', name: 'vpn_fichier', methods: ['GET'], requirements: ['id' => '\d+', 'type' => 'qr|wgpc|ovpn'])]
    public function fichier(Request $request, Vpn $vpn, string $type): Response
    {
        $login = basename((string) $vpn->getIdUtilisateurs()?->getLogin());
        $dossier = $this->getParameter('kernel.project_dir') . '/public/ovpn/';
        $candidats = match ($type) {
            'qr' => ['wggsm_' . $login . '.png' => 'image/png'],
            'wgpc' => ['wgpc_' . $login . '.conf' => 'text/plain'],
            'ovpn' => [$login . '.ovpn' => 'application/x-openvpn-profile', $login . '.conf' => 'text/plain'],
        };
        foreach ($candidats as $nom => $typeMime) {
            if ($login !== '' && is_file($dossier . $nom)) {
                $response = new \Symfony\Component\HttpFoundation\BinaryFileResponse($dossier . $nom);
                // Type fixé (pas de dépendance à symfony/mime) / Fixed type (no symfony/mime dependency)
                $response->headers->set('Content-Type', $typeMime);
                $enLigne = $type === 'qr' && !$request->query->getBoolean('telecharger');
                $response->setContentDisposition($enLigne ? 'inline' : 'attachment', $nom);
                $response->headers->set('Cache-Control', 'no-store, private');

                return $response;
            }
        }

        throw $this->createNotFoundException($this->t('Fichier introuvable.'));
    }

    #[Route(path: '/{id}', name: 'vpn_show', methods: ['GET'])]
    public function show(Vpn $vpn): Response
    {
        return $this->render('vpn/show.html.twig', [
            'vpn' => $vpn,
        ]);
    }

    #[Route(path: '/{id}/edit', name: 'vpn_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Vpn $vpn, ActionLogger $logger): Response
    {
        $acces_vpn_ini = $vpn->getAccesVPN();
        $acces_proxy_ini = $vpn->getAccesProxy();
        $acces_wgpc_ini = $vpn->getWGPC();
        $acces_wggsm_ini = $vpn->getWGGSM();
        $form = $this->createForm(VpnEditType::class, $vpn);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager = $this->managerRegistry->getManager();
            $this->garderAccesMasques($vpn, ['vpn' => $acces_vpn_ini, 'proxy' => $acces_proxy_ini, 'wgpc' => $acces_wgpc_ini, 'wggsm' => $acces_wggsm_ini]);

// Écriture serveur proxy

// Récupération du login de l'utilisateur

            $id_utilisateur=$vpn->getIdUtilisateurs();
            $repo_utilisateur = $this->managerRegistry->getRepository(Utilisateurs::class);
            $utilisateur = $repo_utilisateur->find($id_utilisateur);
            $login = $utilisateur->getLogin();

            $acces_vpn = $vpn->getAccesVPN();
            $acces_proxy = $vpn->getAccesProxy();
            $acces_wgpc = $vpn->getWGPC();
            $acces_wggsm = $vpn->getWGGSM();
            // On verifit les changements
            $changement_vpn = 1;
            if ($acces_vpn == $acces_vpn_ini) {
              $changement_vpn = 0;
            }
            $changement_proxy = 1;
            if ($acces_proxy == $acces_proxy_ini) {
              $changement_proxy = 0;
            }

// Mot de passe : seulement pour le proxy (création) ; IP OpenVPN cherchée sans condition de mot de passe
// EN: password: for the proxy only (creation); OpenVPN IP looked up with no password condition
              $creation_proxy = $acces_proxy == 1 && $acces_proxy_ini == 0;
              $mdp = $this->mdpExternalDb($login, $logger, $creation_proxy);
              if ($creation_proxy && $mdp === null) {
                // Proxy sans mot de passe impossible : la case reste décochée / Proxy without password impossible: box stays unticked
                $vpn->setAccesProxy(0);
                $acces_proxy = 0;
                $changement_proxy = 0;
              }
              $mdp = $mdp ?? "0";
              $creation_vpn = $acces_vpn == 1 && $acces_vpn_ini == 0;
              $zen = $this->ipExternalDb($login, 'vpn', $logger, $creation_vpn);
              $zen_ips = $zen['lignes'];
              $ip = $zen['ip'] ?? "0";
              $zen_os = $zen['os'];

              if ( empty($ip)){
                $vpn->setCommentaires($creation_vpn ? $zen['message'] : "Pas d'IP VPN !");
                if ($creation_vpn) {
                  $this->addFlash('warning', $zen['message']);
                }
              } else {
                // Mise à jour du champ IP_OPENVPN de l'utilisateur
                $utilisateur->setIPOVPN($ip);
                $entityManager->persist($utilisateur);
              }
              if ($zen_os == "UBUNTU") {
                  $os = "Linux";
              } else {
                  $os = "Windows";
              }

// Mise en place des catégories où seront faite les actions
            $cr_all=0;
            $del_all=0;
            if (($changement_proxy == 0) && ($changement_vpn == 0)) {
              $action = "rien";
              $categorie = "vpn_proxy";
              $process = $this->lancerScript(['/tools/gestion_symfony_proxy.sh', "$action", "$categorie", "$login", "$mdp", "$os", "$ip"]);
            }
            if ((($acces_proxy_ini == 0) && ($acces_proxy == 1)) && (($acces_vpn_ini == 0) && ($acces_vpn == 1))){
              $cr_all=1;
              $action = "creation";
              if (empty($zen_ips)){
                $categorie = "proxy";
                $vpn->setAccesVPN(0);
                $vpn->setCommentaires($zen['message'] ?? "Pas d'IP VPN !");
              }
              else {
                $categorie = "vpn_proxy";
              }
              $process = $this->lancerScript(['/tools/gestion_symfony_proxy.sh', "$action", "$categorie", "$login", "$mdp", "$os", "$ip"]);
            }
            if ((($acces_proxy_ini == 1) && ($acces_proxy == 0)) && (($acces_vpn_ini == 1) && ($acces_vpn == 0))){
              $del_all=1;
              $action = "remove";
              $categorie = "vpn_proxy";
              $process = $this->lancerScript(['/tools/gestion_symfony_proxy.sh', "$action", "$categorie", "$login", "$mdp", "$os", "$ip"]);
              $utilisateur->setIPOVPN(null);
              $entityManager->persist($utilisateur);
            }
            if ($changement_proxy == 1) {
              if (($acces_proxy_ini == 0) && ($acces_proxy == 1) && ($cr_all == 0)){
                $action = "creation";
                $categorie = "proxy";
                $process = $this->lancerScript(['/tools/gestion_symfony_proxy.sh', "$action", "$categorie", "$login", "$mdp", "$os", "$ip"]);
              }
              if (($acces_proxy_ini == 1) && ($acces_proxy == 0) && ($del_all == 0)){
                $action = "remove";
                $categorie = "proxy";
                $process = $this->lancerScript(['/tools/gestion_symfony_proxy.sh', "$action", "$categorie", "$login", "$mdp", "$os", "$ip"]);
              }
            }
            if ($changement_vpn == 1) {
              if (($acces_vpn_ini == 0) && ($acces_vpn == 1) && ($cr_all == 0)){
                if (empty($zen_ips)){
                  $vpn->setRevDate(new \DateTime());
                  $vpn->setCommentaires($zen['message'] ?? "Pas d'IP VPN");
                  // Pas créé sur le serveur : la case ne reste pas cochée / Not created on the server: the box does not stay ticked
                  $vpn->setAccesVPN(0);
                }
                else {
                  $action = "creation";
                  $categorie = "vpn";
                  $process = $this->lancerScript(['/tools/gestion_symfony_proxy.sh', "$action", "$categorie", "$login", "$mdp", "$os", "$ip"]);
                }
              }
              if (($acces_vpn_ini == 1) && ($acces_vpn == 0) && ($del_all == 0)){
                $action = "remove";
                $categorie = "vpn";
                $vpn->setRevDate(new \DateTime());
                $process = $this->lancerScript(['/tools/gestion_symfony_proxy.sh', "$action", "$categorie", "$login", "$mdp", "$os", "$ip"]);
                $utilisateur->setIPOVPN(null);
                $entityManager->persist($utilisateur);
              }
            }
// Fin Écriture serveur proxy

            // Gestion WireGuard PC / GSM (création, mise à jour ou suppression selon les changements)
            $this->gererWireGuard($vpn, $utilisateur, $login, 'wgpc', $acces_wgpc_ini == 1, $acces_wgpc == 1, $logger);
            $this->gererWireGuard($vpn, $utilisateur, $login, 'wggsm', $acces_wggsm_ini == 1, $acces_wggsm == 1, $logger);

            // Debut log
            if ( $vpn->getAccesVPN() == 1 ) {
              $log_vpn = "Vpn actif";
            }
            else {
              $log_vpn = "Vpn non actif";
            }
            if ( $vpn->getAccesProxy() == 1 ) {
              $log_proxy = "Proxy actif";
            }
            else {
              $log_proxy = "Proxy non actif";
            }
            $user = $vpn->getIdUtilisateurs()->getLogin();
            $logger->logf(
                'Modification',            // action : Ajout, Modification, Suppression
                'Attribution VPN / Proxy', 'User : %s : %s : %s', $user, $log_vpn, $log_proxy);
            // Fin log

            $entityManager->flush();
            $this->afficherErreursScript();

            return $this->redirectToRoute('vpn_index', [
                'id' => $vpn->getId(),
            ]);
        }

        return $this->render('vpn/edit.html.twig', [
            'vpn' => $vpn,
            'form' => $form->createView(),
            'vpn_id' => $vpn->getId(),
            'utilisateur' => $vpn->getIdUtilisateurs(),
        ]);
    }

    #[Route(path: '/{id}', name: 'vpn_delete', methods: ['DELETE'])]
    public function delete(Request $request, Vpn $vpn, ActionLogger $logger): Response
    {
        if ($this->isCsrfTokenValid('delete'.$vpn->getId(), $request->request->get('_token'))) {
            $this->supprimerFiche($vpn, $logger);
        }

        return $this->redirectToRoute('vpn_index');
    }

#[Route(path: '/{id}&{idutil}', name: 'vpn_delete_util', methods: ['POST'])]
public function delete_util(Request $request, Vpn $vpn, ActionLogger $logger): Response
{
    $idutil = $request->attributes->get('idutil');
    if ($this->isCsrfTokenValid('delete'.$vpn->getId(), $request->request->get('_token'))) {
        $this->supprimerFiche($vpn, $logger);
    }

    return $this->redirectToRoute('utilisateurs_show', array('id' => $idutil));
}

/**
 * Suppression de la fiche VPN : retrait de chaque accès sur son serveur, puis suppression de la fiche.
 * Si un serveur refuse, la fiche est gardée avec les accès restants et la réponse du serveur est affichée
 * (avant : la fiche était supprimée quand même, et l'accès restait sur le serveur → doublon à la création suivante).
 * EN: removes each access on its server, then the record; if a server refuses, the record is kept with the remaining
 *     accesses and the server answer is shown (before: deleted anyway, leaving the access on the server).
 */
private function supprimerFiche(Vpn $vpn, ActionLogger $logger): void
{
    $entityManager = $this->managerRegistry->getManager();
    $utilisateur = $vpn->getIdUtilisateurs();
    $login = $utilisateur?->getLogin() ?? '';
    $log_vpn = $vpn->getAccesVPN() == 1 ? 'Vpn actif' : 'Vpn non actif';
    $log_proxy = $vpn->getAccesProxy() == 1 ? 'Proxy actif' : 'Proxy non actif';

    if ($utilisateur !== null && !$this->retirerTousLesAcces($vpn, $utilisateur, $login)) {
        $entityManager->flush();
        $logger->logf('Erreur', 'Attribution VPN / Proxy', 'User : %s : suppression incomplète, fiche gardée', $login);
        $this->afficherErreursScript();
        $this->addFlash('warning', $this->t('Les accès de %login% n\'ont pas tous été retirés des serveurs : la fiche est gardée avec les accès restants.', ['%login%' => $login]));

        return;
    }

    // Journal AVANT la suppression : le journal enregistre aussi les changements en attente ; écrit après, il
    // recréerait la fiche (relation Utilisateurs -> Vpn en cascade)
    // EN: log BEFORE removing: logging flushes too, and after the removal it would recreate the record (cascade)
    $logger->logf('Suppression', 'Attribution VPN / Proxy', 'User : %s : %s : %s', $login, $log_vpn, $log_proxy);
    $entityManager->remove($vpn);
    $entityManager->flush();
}

///
    #[Route(path: '/{id}/maj_vpn', name: 'vpn_maj', methods: ['POST'])]
    public function maj_vpn(Vpn $vpn, ActionLogger $logger): JsonResponse
    {
        $utilisateur = $vpn->getIdUtilisateurs();
        if ($utilisateur === null) {
            throw $this->createNotFoundException('Utilisateur introuvable pour ce VPN.');
        }
        $login = $utilisateur->getLogin();
        $vpn->setRevDate(new \DateTime());

        // IP cherchée sans condition de mot de passe ; sans IP (base injoignable comprise) : saisie manuelle avec la raison
        // EN: IP looked up with no password condition; without IP (unreachable database included): manual entry with the reason
        $zen = $this->ipExternalDb($login, 'vpn', $logger);
        if ($zen['ip'] === null) {
            $vpn->setCommentaires($zen['message']);
        }

        return $this->traiterMajConnexion($vpn, 'vpn', 'vpn', $login, $zen['ip'], $zen['os'], $logger, $utilisateur->getIPOVPN());
    }

    #[Route(path: '/{id}/maj_vpn_ip', name: 'vpn_maj_ip', methods: ['POST'])]
    public function maj_vpn_ip(Request $request, Vpn $vpn, ActionLogger $logger, IpManuelleService $ipManuelleService): JsonResponse
    {
        $utilisateur = $vpn->getIdUtilisateurs();
        if ($utilisateur === null) {
            throw $this->createNotFoundException('Utilisateur introuvable pour ce VPN.');
        }
        $login = $utilisateur->getLogin();

        return $this->traiterMajConnexionManuelle($request, $vpn, 'vpn', 'vpn', $login, $logger, $ipManuelleService);
    }

     #[Route(path: '/{id}/maj_proxy', name: 'vpn_proxy', methods: ['GET', 'POST'])]
    public function maj_proxy(Request $request, Vpn $vpn, ActionLogger $logger): Response
    {
          $id_utilisateur=$vpn->getIdUtilisateurs();
          $repo_utilisateur = $this->managerRegistry->getRepository(Utilisateurs::class);
          $login = $repo_utilisateur->findOneBy(array('id' => $id_utilisateur))->getLogin();
          $action = "maj";
          $categorie = "proxy";
// Mot de passe ExternalDB : indispensable au proxy (l'IP OpenVPN ne sert pas ici) ; échec journalisé
// EN: ExternalDB password: required by the proxy (the OpenVPN IP is not used here); failure logged
          $mdp = $this->mdpExternalDb($login, $logger, true);
          if ($mdp === null) {
            $vpn->setCommentaires($this->t('Proxy non activé pour %login% : mot de passe introuvable dans ExternalDB (ou base injoignable).', ['%login%' => $login]));
          } else {
            $process = $this->lancerScript(['/tools/gestion_symfony_proxy.sh', "$action", "$categorie", "$login", "$mdp", "0", "0"]);
            // Accès proxy marqué actif seulement si le serveur l'a accepté (et désormais enregistré)
            // EN: proxy access marked active only when the server accepted it (and now saved)
            if ($this->scriptReussi($process) && $vpn->getAccesProxy() != 1) {
              $vpn->setAccesProxy(true);
            }
          }
            // Debut log
            if ( $vpn->getAccesVPN() == 1 ) {
              $log_vpn = "Vpn actif";
            }
            else {
              $log_vpn = "Vpn non actif";
            }
            if ( $vpn->getAccesProxy() == 1 ) {
              $log_proxy = "Proxy actif";
            }
            else {
              $log_proxy = "Proxy non actif";
            }
            $user = $vpn->getIdUtilisateurs()->getLogin();
            $logger->logf(
                'Mise à jour',            // action : Ajout, Modification, Suppression, Mise à jour
                'Attribution VPN / Proxy', 'User : %s : %s : %s', $user, $log_vpn, $log_proxy);
            // Fin log
            $this->managerRegistry->getManager()->flush();
            $this->afficherErreursScript();
            return $this->redirectToRoute('vpn_index');
    }

    #[Route(path: '/{id}/maj_wg_gsm', name: 'maj_wg_gsm', methods: ['POST'])]
    public function maj_wg_gsm(Vpn $vpn, ActionLogger $logger): JsonResponse
    {
        $utilisateur = $vpn->getIdUtilisateurs();
        if ($utilisateur === null) {
            throw $this->createNotFoundException('Utilisateur introuvable pour ce VPN.');
        }
        $login = $utilisateur->getLogin();

        // IP cherchée sans condition de mot de passe ; sans IP (base injoignable comprise) : saisie manuelle avec la raison
        // EN: IP looked up with no password condition; without IP (unreachable database included): manual entry with the reason
        $zen = $this->ipExternalDb($login, 'wggsm', $logger);
        if ($zen['ip'] !== null) {
            $utilisateur->setIPWGGSM($zen['ip']);
            $this->managerRegistry->getManager()->persist($utilisateur);
        } else {
            $vpn->setCommentaires($zen['message']);
        }

        return $this->traiterMajConnexion($vpn, 'wggsm', 'wggsm', $login, $zen['ip'], $zen['os'], $logger, $utilisateur->getIPWGGSM());
    }

    #[Route(path: '/{id}/maj_wg_gsm_ip', name: 'maj_wg_gsm_ip', methods: ['POST'])]
    public function maj_wg_gsm_ip(Request $request, Vpn $vpn, ActionLogger $logger, IpManuelleService $ipManuelleService): JsonResponse
    {
        $utilisateur = $vpn->getIdUtilisateurs();
        if ($utilisateur === null) {
            throw $this->createNotFoundException('Utilisateur introuvable pour ce VPN.');
        }
        $login = $utilisateur->getLogin();

        return $this->traiterMajConnexionManuelle($request, $vpn, 'wg_gsm', 'wggsm', $login, $logger, $ipManuelleService);
    }

    #[Route(path: '/{id}/maj_wg_pc', name: 'maj_wg_pc', methods: ['POST'])]
    public function maj_wg_pc(Vpn $vpn, ActionLogger $logger): JsonResponse
    {
        $utilisateur = $vpn->getIdUtilisateurs();
        if ($utilisateur === null) {
            throw $this->createNotFoundException('Utilisateur introuvable pour ce VPN.');
        }
        $login = $utilisateur->getLogin();

        // IP cherchée sans condition de mot de passe ; sans IP (base injoignable comprise) : saisie manuelle avec la raison
        // EN: IP looked up with no password condition; without IP (unreachable database included): manual entry with the reason
        $zen = $this->ipExternalDb($login, 'wgpc', $logger);
        if ($zen['ip'] !== null) {
            $utilisateur->setIPWGPC($zen['ip']);
            $this->managerRegistry->getManager()->persist($utilisateur);
        } else {
            $vpn->setCommentaires($zen['message']);
        }

        return $this->traiterMajConnexion($vpn, 'wgpc', 'wgpc', $login, $zen['ip'], $zen['os'], $logger, $utilisateur->getIPWGPC());
    }

    #[Route(path: '/{id}/maj_wg_pc_ip', name: 'maj_wg_pc_ip', methods: ['POST'])]
    public function maj_wg_pc_ip(Request $request, Vpn $vpn, ActionLogger $logger, IpManuelleService $ipManuelleService): JsonResponse
    {
        $utilisateur = $vpn->getIdUtilisateurs();
        if ($utilisateur === null) {
            throw $this->createNotFoundException('Utilisateur introuvable pour ce VPN.');
        }
        $login = $utilisateur->getLogin();

        return $this->traiterMajConnexionManuelle($request, $vpn, 'wg_pc', 'wgpc', $login, $logger, $ipManuelleService);
    }

    
}
