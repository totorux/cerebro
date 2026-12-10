<?php

namespace App\Controller;

use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Routing\Attribute\Route;
use App\Entity\Utilisateurs;
use App\Entity\Sshkey;
use App\Entity\UtilisateursToken;
use App\Entity\Token;
use App\Entity\Ordinateur;
use App\Entity\ContactHoraire;
use App\Entity\Partages;
use App\Entity\UtilisateursPartages;
use App\Entity\Applications;
use App\Entity\UtilisateursApplications;
use App\Entity\Ipsite;
use App\Entity\UtilisateursTse;
use App\Entity\ServeursTSE;
use App\Entity\ServeurStatut;
use App\Entity\Certificate;
use App\Entity\GestionsRep;
use App\Entity\OS;
use App\Entity\Debs;
use App\Entity\Vpn;
use App\Entity\Printer;
use App\Entity\OfficePlace;
use App\Entity\Services;
use App\Entity\UtilisateursDesktop;
use App\Entity\DesktopConf;
use App\Repository\ServeurStatutRepository;
use App\Repository\FincanceNonAdRepository;
use App\Repository\IpsiteRepository;
use App\Repository\ServeursTSERepository;
use App\Repository\CertificateRepository;
use App\Repository\SshkeyRepository;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use App\Controller\Traits\GestionConnexionDistanteTrait;

class VisuController extends AbstractController
{
    use \App\Controller\Traits\TraductionTrait;

    use GestionConnexionDistanteTrait;
    private $params;

    public function __construct(ParameterBagInterface $params, private readonly ManagerRegistry $managerRegistry)
    {
      $this->params = $params;
    }
    /** Site du dépôt principal (REPO_MAIN_SITE du .env) / Main repository site (REPO_MAIN_SITE in the .env) */
    private function sitePrincipal(): string
    {
        return (string) $this->params->get('cerebro.site_principal');
    }

    /**
     * ID du groupe (Services) "EnAttente" : les ressources rattachées à ce groupe
     * ne sont jamais héritées par ses membres (seule une attribution explicite compte).
     */
    private function idGroupeEnAttente(): ?int
    {
        $groupe = $this->managerRegistry->getRepository(Services::class)->findOneBy(['Nom' => 'EnAttente']);
        return $groupe ? $groupe->getId() : null;
    }

    /**
     * ID du bureau (OfficePlace) "EnAttente" : les imprimantes de ce bureau
     * ne sont jamais héritées par ses ordinateurs.
     */
    private function idBureauEnAttente(): ?int
    {
        $bureau = $this->managerRegistry->getRepository(OfficePlace::class)->findOneBy(['Name' => 'EnAttente']);
        return $bureau ? $bureau->getId() : null;
    }

    #[Route(path: '/visu/token/{Login}', name: 'visu_token', methods: ['GET'])]
    public function visu_token($Login){
        # On récupère l'ID de l'utilisateur
        $repo_utilisateur = $this->managerRegistry->getRepository(Utilisateurs::class);
        $idutilisateur = $repo_utilisateur->findOneBy(array('Login' => $Login));
        if ( $idutilisateur ){
        // On récupère l'id des tokens
        $repo_attoken = $this->managerRegistry->getRepository(UtilisateursToken::class);
        $tokens = $repo_attoken->findOneBy(array('Utilisateur' => $idutilisateur))?->getToken() ?? [];
        }
        else {
          $Login = "ERREUR: Utilisateur: $Login";
          $tokens = "Non Renseigné sur CEREBRO";
        }
        return $this->render('visu/token.html.twig', [
          'login' => $Login,
          'tokens' => $tokens,
      ]);
    }

    #[Route(path: '/visu/imp_token/{key_serial}/{u2f_key}/{luk_key}', name: 'imp_token', methods: ['GET'])]
    public function imp_token($key_serial,$u2f_key,$luk_key){
        # On récupère l'ID du token avec le serial : key_serial
        $result = $this->managerRegistry->getRepository(Token::class)->createQueryBuilder('o')
           ->select('o.id')
           ->where('o.numSerie LIKE :serial')
           ->setParameter('serial', "%$key_serial")
           ->getQuery()
           ->getResult();
        $idtoken = array_column($result, 'id');

        // Token inconnu de Cerebro (installation neuve, numéro de série non saisi) : rien à enregistrer
        // EN: token unknown to Cerebro (new installation, serial number not entered): nothing to store
        $updatetokeninfo = $idtoken ? $this->managerRegistry->getRepository(Token::class)->find($idtoken[0]) : null;
        if ($updatetokeninfo) {
            $updatetokeninfo->setU2f($u2f_key);
            $updatetokeninfo->setLuks($luk_key);
            $this->managerRegistry->getManager()->flush();
        }
        return $this->render('visu/imp_token.html.twig', [
          'key_serial' => $key_serial,
          'u2f_key' => $u2f_key,
          'luk_key' => $luk_key,
      ]);
    }

      #[Route(path: '/visu/imp/{nompc}', name: 'visu_imprimante', methods: ['GET'])]
      public function visu_imprimante($nompc){
          $nompc = $this->nomPoste((string) $nompc);
          $chk=0;
          $ordinateur = null;
          $chkgroupe = "0";
          # On récupère l'ID de l'utilisateur
          $repo_pc = $this->managerRegistry->getRepository(Ordinateur::class);
          $idpc = $repo_pc->findOneBy(array('Nom' => $nompc));
          # On récupère l'ID du groupe EnAttente
          // Bureau (OfficePlace) EnAttente : ses imprimantes ne sont jamais héritées
          $idbureauenattente = $this->idBureauEnAttente();
          if ( $idpc ){
            // On met à jour la date et l'IP de contact du PC
            $entityManager = $this->managerRegistry->getManager();
            $updatdate = $entityManager->getRepository(Ordinateur::class)->find($idpc);
            date_default_timezone_set('Europe/Paris');
            $dateStr=date("Y-m-d H:i:s");
            $timezone = 'Europe/Paris';
            $date = new \DateTime($dateStr, new \DateTimeZone('Europe/Paris'));
            $updatdate->setContactDate($date);
            $request = Request::createFromGlobals();
            $ip = $request->getClientIp();
            if($ip == 'unknown'){
                $ip = $_SERVER['REMOTE_ADDR'];
            }
            $updatdate->setIpAdress($ip);
            $entityManager->flush();
            // Statistique : un contact de plus pour l'heure en cours (graphique de l'accueil)
            $this->managerRegistry->getRepository(ContactHoraire::class)->compter();
            // On récupère les Imprimantes Attribué a l'ordinateur
            $repoOrdinateur = $this->managerRegistry->getRepository(Ordinateur::class);
            $ordinateur = $repoOrdinateur->find($idpc);
            $pcprints = $ordinateur->getPrinters();
            // On récupère les Imprimantes Attribué aux bureaux de l'ordinateur
            // Récupération de l'ID du Service
            $idoffice = $idpc->getOffice();
            $servprints = array();
            $chkgroupe = "0";
                if ( $idoffice && $idoffice->getId() !== $idbureauenattente ){
                  $repo_attimp = $this->managerRegistry->getRepository(Printer::class);
                  $tmpservprints = $repo_attimp->findBy(array('Office' => $idoffice));
                  $chkgroupe = "1";
                  $servprints = array_merge($servprints, $tmpservprints);
                }

          }
          else {
            $chk=1;
            $nompc = "ERREUR: Ordinateur: $nompc";
            $pcprints = "Non Renseigné";
            $servprints = "sur CEREBRO";
            $chkgroupe = $chkgroupe;
          }
          return $this->render('visu/imp.html.twig', [
            'ordinateur' => $ordinateur,
            'chk' => $chk,
            'nompc' => $nompc,
            'pcprints' => $pcprints,
            'servprints' => $servprints,
            'chkgroupe' => $chkgroupe,
        ]);
      }

      #[Route(path: '/visu/part/{Login}', name: 'visu_partage', methods: ['GET'])]
      public function visu_partage($Login){
        $chk=0;
        # On récupère l'ID de l'utilisateur
        $repo_utilisateur = $this->managerRegistry->getRepository(Utilisateurs::class);
        $idutilisateur = $repo_utilisateur->findOneBy(array('Login' => $Login));
        $servparts = array();
          if ( $idutilisateur ){
            $partperso = $idutilisateur->getPartagePerso();
          // On récupère les partages attribué à l'utilisateur
            $repo_UtilisateursPartages = $this->managerRegistry->getRepository(UtilisateursPartages::class);
            $utilparts = $repo_UtilisateursPartages->findOneBy(array('Utilisateur' => $idutilisateur))?->getPartages() ?? [];

            # On récupère l'ID du groupe EnAttente
            // Groupe (Services) EnAttente : ses ressources ne sont jamais héritées
            $idenattenteId = $this->idGroupeEnAttente();

          // On récupère les partages attribué aux groupes de l'utilisateur

            $servicesliste = $repo_utilisateur->findOneBy(array('Login' => $Login))->getService();
            $servparts = array();
            foreach ( $servicesliste as $key => $idservice) {
              if ( $idservice->getId() !== $idenattenteId ){
                $repo_part = $this->managerRegistry->getRepository(Partages::class);
                $tmpservparts = $repo_part->findBy(array('IdService' => $idservice));
                $servparts = array_merge($servparts, $tmpservparts);
              }
            }
        }
        else {
          $chk=1;
          $Login = "ERREUR: Utilisateur: $Login";
          $utilparts = "Non Renseigné";
          $servparts = "sur CEREBRO";
          $partperso = "0";
        }
        return $this->render('visu/part.html.twig', [
          'chk' => $chk,
          'login' => $Login,
          'utilparts' => $utilparts,
          'servparts' => $servparts,
          'partperso' => $partperso,
      ]);
    }

    #[Route(path: '/visu/vpn/{Login}', name: 'visu_vpn', methods: ['GET'])]
    public function visu_vpn($Login){
      return $this->render('visu/vpn.html.twig', [
        'login' => $Login,
    ]);
    }

    /**
     * Clé publique d'un poste (corps de la requête, PEM). Premier arrivé : la première est retenue, une autre
     * est mise en attente (409, alerte sur la fiche de l'ordinateur). Réponses : enregistree, identique, en_attente.
     * EN: computer public key (request body, PEM). First come: the first one is kept, another one is pending (409).
     */
    #[Route(path: '/visu/cle-poste/{nompc}', name: 'visu_cle_poste', methods: ['POST'])]
    public function visu_cle_poste(string $nompc, \Symfony\Component\HttpFoundation\Request $request, \App\Service\ClePoste $clePoste, \App\Service\ActionLogger $logger): \Symfony\Component\HttpFoundation\Response
    {
        $nompc = $this->nomPoste($nompc);
        $texte = static fn (string $t, int $code) => new \Symfony\Component\HttpFoundation\Response($t . "\n", $code, ['Content-Type' => 'text/plain; charset=UTF-8']);
        $ordinateur = $this->managerRegistry->getRepository(Ordinateur::class)->findOneBy(['Nom' => $nompc]);
        if ($ordinateur === null) {
            return $texte('poste_inconnu', 404);
        }
        $etat = $clePoste->recevoir($ordinateur, substr((string) $request->getContent(), 0, 8192));
        if ($etat === \App\Service\ClePoste::INVALIDE) {
            return $texte('cle_invalide', 400);
        }
        if ($etat !== \App\Service\ClePoste::IDENTIQUE) {
            $this->managerRegistry->getManager()->flush();
            $logger->logf($etat === \App\Service\ClePoste::ENREGISTREE ? 'Ajout' : 'Erreur', 'Gestion des ordinateurs',
                $etat === \App\Service\ClePoste::ENREGISTREE ? 'Ordinateur : %s : clé de chiffrement des mots de passe enregistrée (%s)'
                    : 'Ordinateur : %s : autre clé de chiffrement reçue (%s), en attente d\'acceptation',
                $nompc, substr((string) ($etat === \App\Service\ClePoste::ENREGISTREE ? $ordinateur->getCleMdpEmpreinte() : \App\Service\ClePoste::empreinte((string) $ordinateur->getCleMdpAttente())), 0, 16));
        }

        return $texte($etat, $etat === \App\Service\ClePoste::EN_ATTENTE ? 409 : 200);
    }

    /**
     * Mots de passe du changement manuel chiffrés pour un poste (sa clé publique), si l'utilisateur y est autorisé
     * EN: manual change passwords encrypted for a computer (its public key), when the user is allowed on it
     */
    #[Route(path: '/visu/mdp/{Login}/{nompc}', name: 'visu_mdp_chiffre', methods: ['GET'])]
    public function visu_mdp_chiffre(string $Login, string $nompc, \App\Service\MotDePasseChangement $changementMdp, \App\Service\ClePoste $clePoste): \Symfony\Component\HttpFoundation\Response
    {
        $nompc = $this->nomPoste($nompc);
        $texte = static fn (string $t, int $code) => new \Symfony\Component\HttpFoundation\Response($t . "\n", $code, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'no-store']);
        $ordinateur = $this->managerRegistry->getRepository(Ordinateur::class)->findOneBy(['Nom' => $nompc]);
        $utilisateur = $this->managerRegistry->getRepository(Utilisateurs::class)->findOneBy(['Login' => $Login]);
        if ($ordinateur === null || $ordinateur->getCleMdp() === null || $utilisateur === null) {
            return $texte('inconnu', 404);
        }
        if (!$ordinateur->getUtilisateurs()->contains($utilisateur)) {
            return $texte('acces_refuse', 403);
        }
        $mdp = $changementMdp->pourPoste($utilisateur);
        if ($mdp === null) {
            return $texte('aucun', 404);
        }
        $chiffre = $clePoste->chiffrer($ordinateur, $Login, $mdp['nouveau'], $mdp['ancien']);

        return $chiffre !== null ? $texte($chiffre, 200) : $texte('trop_long', 422);
    }

    /**
     * Retour du poste après le changement manuel : succès (indicateur remis à 0, saisie effacée) ou échec
     * (?etat=echec&raison=…, indicateur gardé pour une nouvelle tentative). ?poste= : nom du poste, pour le journal.
     * EN: computer feedback after the manual change: success (flag reset, entry erased) or failure (flag kept).
     */
    #[Route(path: '/visu/mdpok/{Login}', name: 'visu_mdpok', methods: ['GET'])]
    public function visu_mdpok($Login, \Symfony\Component\HttpFoundation\Request $request, \App\Service\MotDePasseChangement $changementMdp, \App\Service\ActionLogger $logger, \App\Service\ClePoste $clePoste){
      $idutilisateur = $this->managerRegistry->getRepository(Utilisateurs::class)->findOneBy(array('Login' => $Login));
      // Nom envoyé par le poste (signé tel quel) et nom enregistré (nom court si « hostname » donne le nom complet)
      // EN: name sent by the computer (signed as is) and stored name (short name if hostname gives the FQDN)
      $posteRecu = preg_replace('/[^A-Za-z0-9._-]/', '', (string) $request->query->get('poste', '')) ?: '?';
      $poste = $this->nomPoste($posteRecu);
      // Poste avec une clé : retour signé obligatoire (« mdpok|login|poste|etat|raison|horodatage », 10 min)
      // EN: computer with a key: signed feedback required
      $ordinateur = $this->managerRegistry->getRepository(Ordinateur::class)->findOneBy(['Nom' => $poste]);
      if ($idutilisateur !== null && $ordinateur !== null && $ordinateur->getCleMdp() !== null) {
          $ts = (int) $request->query->get('ts', 0);
          $message = implode('|', ['mdpok', $Login, $posteRecu, (string) $request->query->get('etat', 'ok'), (string) $request->query->get('raison', ''), (string) $ts]);
          if (abs(time() - $ts) > \App\Service\ClePoste::VALIDITE || !$clePoste->signatureValide($ordinateur, $message, (string) $request->query->get('sig', ''))) {
              $logger->logf('Erreur', 'Gestion des utilisateurs', 'Utilisateur : %s : retour de changement de mot de passe refusé (signature du poste %s absente ou invalide)', $Login, $poste);
              $idutilisateur = null;
          }
      }
      // Utilisateur inconnu : rien à acquitter / Unknown user: nothing to acknowledge
      $mdpstat = null;
      if ($idutilisateur !== null) {
          if ($request->query->get('etat') === 'echec') {
              $raison = (string) $request->query->get('raison', '');
              $logger->logf('Erreur', 'Gestion des utilisateurs', 'Utilisateur : %s : changement de mot de passe non appliqué sur le poste %s : %s',
                  $Login, $poste, \App\Service\MotDePasseChangement::RAISONS_POSTE[$raison] ?? 'raison inconnue');
          } else {
              $idutilisateur->setNvMdp(0);
              $changementMdp->effacerSaisie($idutilisateur);
              $logger->logf('Mise à jour', 'Gestion des utilisateurs', 'Utilisateur : %s : changement de mot de passe appliqué sur le poste %s', $Login, $poste);
          }
          $this->managerRegistry->getManager()->flush();
          $mdpstat = $idutilisateur->getNvMdp();
      }
      $nvmdp = "NVMDP";
      $acmdp = "ACMDP";
      return $this->render('visu/mdp.html.twig', [
        'login' => $Login,
        'mdpstat' => $mdpstat,
        'nvmdp' => $nvmdp,
        'acmdp' => $acmdp,
    ]);
    }

    #[Route(path: '/visu/ipsite/depot-ip', name: 'visu_ipsite', methods: ['GET'])]
     public function visu_ipsite(IpsiteRepository $ipsiteRepository): Response
     {
         return $this->render('visu/ipsite.html.twig', [
             'ipsites' => $ipsiteRepository->findAll(),
         ]);
     }

    #[Route(path: '/visu/depotsite_status/{IniSite}', name: 'depotsite_status', methods: ['GET'])]
    public function depotsite_status($IniSite){
      # On récupère le status du dépôt
      // Site du poste comparé au site du dépôt principal (REPO_MAIN_SITE) ; site inconnu : dépôt principal
      // EN: computer site compared with the main repository site (REPO_MAIN_SITE); unknown site: main repository
      $repo_site = $this->managerRegistry->getRepository(IpSite::class);
      $site = $repo_site->findOneBy(array('IniSite' => $IniSite));
      $principal = $repo_site->findOneBy(array('IniSite' => $this->sitePrincipal()));
      if ( $site && $principal && $site->getStatusID() == $principal->getStatusID() ) {
        $depostat = 1;
      }
      else {
        $depostat = 0;
      }
      return $this->render('visu/depot_status.html.twig', [
        'inisite' => $IniSite,
        'depostat' => $depostat,
    ]);
    }

    #[Route(path: '/visu/set_depotsite_status/{IniSite}/{StatusID}', name: 'set_depotsite_status', methods: ['GET'])]
    public function set_depotsite_status($IniSite,$StatusID){
      # On récupère l'ID du dépot
      $repo_site = $this->managerRegistry->getRepository(IpSite::class);
      $idsite = $repo_site->findOneBy(array('IniSite' => $IniSite));
      if ( !$idsite ) {
        // Site absent de « Réseau - site » : rien à mettre à jour / Site missing from "Network - site": nothing to update
        return $this->render('visu/depot_status.html.twig', ['inisite' => $IniSite, 'depostat' => 0]);
      }
      $depostat = $idsite->getRepoStatus();
      if ($depostat == 1) {
        $status = 0;
      }
      else {
        $status = 1;
      }
      $entityManager = $this->managerRegistry->getManager();
      $updatedepotstatus = $entityManager->getRepository(IpSite::class)->find($idsite);
      if ( $StatusID == 0 )
      {
        $principal = $repo_site->findOneBy(array('IniSite' => $this->sitePrincipal()));
        $statusidPam = $principal ? $principal->getStatusID() : $StatusID;
        $updatedepotstatus->setStatusID($statusidPam);
      }
      else {
        $updatedepotstatus->setStatusID($StatusID);
        $statusidPam=$StatusID;
        $status = 1;
      }
      $updatedepotstatus->setRepoStatus($status);
      $entityManager->flush();
      return $this->render('visu/depot_status.html.twig', [
        'inisite' => $IniSite,
        'depostat' => $status,
    ]);
    }

    #[Route(path: '/visu/set_deb_status/{system}/{name}/{verion}/{repstatus}', name: 'set_deb_status', methods: ['GET'])]
    public function set_deb_status($system, $name, $verion, $repstatus){
      if ( $system == "-" ){
        $system_id = NULL;
      }
      else {
        $reposys = $this->managerRegistry->getRepository(OS::class);
        $system_id = $reposys->findOneBy(array('System' => $system))->getId();
      }
      $repo = $this->managerRegistry->getRepository(Debs::class);
      $debid = $repo->findOneBy(array('System' => $system_id, 'Name' => $name, 'Version' => $verion))->getId();
      if ($repstatus == 0) {
        $status = 0;
      }
      else {
        $status = 1;
      }
      $entityManager = $this->managerRegistry->getManager();
      $updatedebstatus = $entityManager->getRepository(Debs::class)->find($debid);
      $updatedebstatus->setRepochk($status);
      $entityManager->flush();
      return $this->render('visu/deb_status.html.twig', [
        'system' => $system,
        'name' => $name,
        'verion' => $verion,
        'status' => $status,
    ]);
    }

    #[Route(path: '/visu/set_repo_status/{action}/{system}', name: 'set_repo_status', methods: ['GET'])]
    public function set_repo_status($action, $system){
      if ( $system == "-" ){
        $system_id = NULL;
      }
      else {
        $reposys = $this->managerRegistry->getRepository(OS::class);
        $system_id = $reposys->findOneBy(array('System' => $system))->getId();
      }
      $repo = $this->managerRegistry->getRepository(GestionsRep::class);
      if ( is_null($system_id) ){
        $depostat = $repo->findOneBy(array('Action' => $action))->getStatus();
        $iddepostat = $repo->findOneBy(array('Action' => $action));
        $depomaj = $repo->findOneBy(array('Action' => $action))->getMaj();
      }
      else {
        $depostat = $repo->findOneBy(array('Action' => $action, 'System' => $system_id))->getStatus();
        $iddepostat = $repo->findOneBy(array('Action' => $action, 'System' => $system_id));
        $depomaj = $repo->findOneBy(array('Action' => $action, 'System' => $system_id))->getMaj();
      }
      $maj = 0;
      if ($depostat == 1) {
        $status = 0;
      }
      else {
        $status = 1;
      }
      $entityManager = $this->managerRegistry->getManager();
      $updatedepotstatus = $entityManager->getRepository(GestionsRep::class)->find($iddepostat);
      $updatedepotstatus->setStatus($status);
      $updatedepotstatus->setMaj($maj);
      $updatedepotstatus->setDate(new \DateTime());
      $entityManager->flush();
      return $this->render('visu/depot_status.html.twig', [
        'inisite' => $action,
        'depostat' => $status,
    ]);
    }

    #[Route(path: '/visu/get_repo_status/{action}/{system}', name: 'get_repo_status', methods: ['GET'])]
    public function get_repo_status($action, $system){
      if ( $system == "-" ){
        $system_id = NULL;
      }
      else {
        $os = $this->managerRegistry->getRepository(OS::class)->findOneBy(array('System' => $system));
        $system_id = $os ? $os->getId() : NULL;
      }
      $repo = $this->managerRegistry->getRepository(GestionsRep::class);
      // Aucun dépôt enregistré pour cette action / ce système (installation neuve) : date vide
      // EN: no repository recorded for this action / system (new installation): empty date
      $etat = ($system == "-" || $system_id) ? $repo->findOneBy(array('Action' => $action, 'System' => $system_id)) : null;
      $depodate = ($etat && $etat->getDate()) ? $etat->getDate()->format('Ymdhis') : '';
      return $this->render('visu/depot_status_get.html.twig', [
        'date' => $depodate,
    ]);
    }

     #[Route(path: '/visu/loginpc/{nompc}', name: 'visu_loginpc', methods: ['GET'])]
     public function visu_loginpc($nompc){
          $nompc = $this->nomPoste((string) $nompc);

         # On récupère l'ID du PC
         $repo_pc = $this->managerRegistry->getRepository(Ordinateur::class);
         $pcutils = $repo_pc->findOneBy(array('Nom' => $nompc));
         if ( $pcutils ) {
           $pcutils = $repo_pc->findOneBy(array('Nom' => $nompc))->getUtilisateurs();
           if ( $pcutils ){
             $chk=0;
           }
           else {
             $chk=1;
             $pcutils = "ERREUR: Ordinateur: $nompc non Renseigné sur CEREBRO";
           }
         }
         else {
           $chk=1;
           $pcutils = "ERREUR: Ordinateur: $nompc non Renseigné sur CEREBRO";
         }
         return $this->render('visu/pcutil.html.twig', [
           'chk' => $chk,
           'pc' => $nompc,
           'pcutils' => $pcutils,
       ]);
     }

     #[Route(path: '/visu/app/{Login}', name: 'visu_application', methods: ['GET'])]
     public function visu_application($Login){
       $chk=0;
       # On récupère l'ID de l'utilisateur
       $repo_utilisateur = $this->managerRegistry->getRepository(Utilisateurs::class);
       $idutilisateur = $repo_utilisateur->findOneBy(array('Login' => $Login));
       if ( $idutilisateur ){
            $partperso = $idutilisateur->getPartagePerso();
            $servapps = array();
           // On récupère les applications attribué à l'utilisateur
             $repo_UtilisateursApplications = $this->managerRegistry->getRepository(UtilisateursApplications::class);
             $utilapps = $repo_UtilisateursApplications->findOneBy(array('Utilisateur' => $idutilisateur))?->getApplications() ?? [];
             # On récupère l'ID du groupe EnAttente
             // Groupe (Services) EnAttente : ses ressources ne sont jamais héritées
             $idenattenteId = $this->idGroupeEnAttente();

           // On récupère les applications attribué aux groupes de l'utilisateur
             $servicesliste = $repo_utilisateur->findOneBy(array('Login' => $Login))->getService();
             foreach ( $servicesliste as $key => $idservice) {
               if ( $idservice->getId() !== $idenattenteId ){
                 $repo_app = $this->managerRegistry->getRepository(Applications::class);
                 $tmpservapps = $repo_app->MyfindByServices($idservice);
                 $servapps = array_merge($servapps, $tmpservapps);
               }
             }
           }
       else {
         $chk=1;
         $Login = "ERREUR: Utilisateur: $Login";
         $utilapps = "Non Renseigné";
         $servapps = "sur CEREBRO";
       }
       return $this->render('visu/app.html.twig', [
         'chk' => $chk,
         'login' => $Login,
         'utilapps' => $utilapps,
         'servapps' => $servapps,
     ]);
     }

      #[Route(path: '/visu/desktop/{Login}', name: 'visu_desktop', methods: ['GET'])]
      public function visu_desktop($Login){
        $chk=0;
        # On récupère l'ID de l'utilisateur
        $repo_utilisateur = $this->managerRegistry->getRepository(Utilisateurs::class);
        $idutilisateur = $repo_utilisateur->findOneBy(array('Login' => $Login));
        if ( $idutilisateur ){
              $servdesk = array();
            // On récupère les configurations attribué à l'utilisateur
              $repo_UtilisateursDesktop = $this->managerRegistry->getRepository(UtilisateursDesktop::class);
              $utilDesktop = $repo_UtilisateursDesktop->findOneBy(array('Utilisateur' => $idutilisateur))?->getDesktopConf() ?? [];
              # On récupère l'ID du groupe EnAttente
              // Groupe (Services) EnAttente : ses ressources ne sont jamais héritées
              $idenattenteId = $this->idGroupeEnAttente();

            // On récupère les configurations attribué aux groupes de l'utilisateur
              $servicesliste = $repo_utilisateur->findOneBy(array('Login' => $Login))->getService();
              foreach ( $servicesliste as $key => $idservice) {
                if ( $idservice->getId() !== $idenattenteId ){
                  $repo_DesktopConf = $this->managerRegistry->getRepository(DesktopConf::class);
                  $tmpservdesk = $repo_DesktopConf->MyfindByServices($idservice);
                  $servdesk = array_merge($servdesk, $tmpservdesk);
                }
              }
            }
        else {
          $chk=1;
          $Login = "ERREUR: Utilisateur: $Login";
          $utildesktop = "Non Renseigné";
          $servdesk = "sur CEREBRO";
        }
        return $this->render('visu/utildesktop.html.twig', [
          'chk' => $chk,
          'login' => $Login,
          'utildesktops' => $utilDesktop,
          'servdesks' => $servdesk,
      ]);
      }

     #[Route(path: '/visu/tse/{Login}', name: 'visu_tse', methods: ['GET'])]
     public function visu_tse($Login){
       $chk=0;
       # On récupère l'ID de l'utilisateur
       $repo_utilisateur = $this->managerRegistry->getRepository(Utilisateurs::class);
       $idutilisateur = $repo_utilisateur->findOneBy(array('Login' => $Login));
       if ( $idutilisateur ){
            $servtse = array();
           // On récupère les accéés attribué à l'utilisateur
             $repo_utiltse = $this->managerRegistry->getRepository(UtilisateursTse::class);
             $utiltses = $repo_utiltse->findOneBy(array('Utilisateurs' => $idutilisateur))?->getTse() ?? [];
             # On récupère l'ID du groupe EnAttente
             // Groupe (Services) EnAttente : ses ressources ne sont jamais héritées
             $idenattenteId = $this->idGroupeEnAttente();

           // On récupère les partages attribué aux groupes de l'utilisateur
             $servicesliste = $repo_utilisateur->findOneBy(array('Login' => $Login))->getService();
             $servtses = array();
             foreach ( $servicesliste as $key => $idservice) {
               if ( $idservice->getId() !== $idenattenteId ){
                 $repo_tse = $this->managerRegistry->getRepository(ServeursTSE::class);
                 $tmpservtse = $repo_tse->MyfindByGroupe($idservice);
                 $servtses = array_merge($servtses, $tmpservtse);
               }
             }
           }
       else {
         $chk=1;
         $Login = "ERREUR: Utilisateur: $Login";
         $utiltses = "Non Renseigné";
         $servtses = "sur CEREBRO";
       }
       return $this->render('visu/tse.html.twig', [
         'chk' => $chk,
         'login' => $Login,
         'utiltses' => $utiltses,
         'servtses' => $servtses,
     ]);
     }

     #[Route(path: '/visu/srv_tse', name: 'visu_srv_tse', methods: ['GET'])]
      public function visu_srv_tse(ServeursTSERepository $serveursTSERepository): Response
      {
         return $this->render('visu/srv_tse.html.twig', [
         'serveurs_t_s_es' => $serveursTSERepository->findAll(),
       ]);
       }

       #[Route(path: '/visu/lock/{nompc}', name: 'visu_lock_pc', methods: ['GET'])]
        public function visu_lock_pc($nompc){
          $nompc = $this->nomPoste((string) $nompc);

            # On récupère l'ID du PC
            $repo_pc = $this->managerRegistry->getRepository(Ordinateur::class);
            $loked = $repo_pc->findOneBy(array('Nom' => $nompc))?->getLoked();
            if ( $loked ){
              $chk=0;
            }
            else {
              $chk=1;
              $loked = "ERREUR: Ordinateur: $nompc non Renseigné sur CEREBRO";
            }
            return $this->render('visu/locke.html.twig', [
              'chk' => $chk,
              'loked' => $loked,
          ]);
        }

       #[Route(path: '/visu/visu_fin_non_ad', name: 'visu_fin_non_ad', methods: ['GET'])]
        public function visu_fin_non_ad(FincanceNonAdRepository $fincanceNonAdRepository): Response
        {
            return $this->render('visu/visu_fin_non_ad.html.twig', [
                'fincance_non_ads' => $fincanceNonAdRepository->findAll(),
            ]);
        }

        #[Route(path: '/visu/certificate', name: 'visu_certificate', methods: ['GET'])]
         public function visu_certificate(CertificateRepository $CertificateRepository): Response
         {
             return $this->render('visu/visu_certificate.html.twig', [
                 'certificates' => $CertificateRepository->findAll(),
             ]);
         }

         #[Route(path: '/visu/ssh', name: 'visu_ssh', methods: ['GET'])]
          public function visu_ssh(SshkeyRepository $SshkeyRepository): Response
          {
              return $this->render('visu/ssh.html.twig', [
                  'sshs' => $SshkeyRepository->findAll(),
              ]);
          }

        #[Route(path: '/visu/visu_srv_statut', name: 'serveur_statut', methods: ['GET'])]
         public function visu_srv_statut(ServeurStatutRepository $serveurStatutRepository): Response
        {
            return $this->render('visu/visu_srv_statut.html.twig', [
                'serveur_statuts' => $serveurStatutRepository->findAll(),
            ]);
        }

      #[Route(path: '/visu/upgrade/{nompc}', name: 'pc_upgrade', methods: ['GET'])]
      public function pc_upgrade($nompc){
          $nompc = $this->nomPoste((string) $nompc);
        # On récupère l'ID de l'utilisateur
        $repo_pc = $this->managerRegistry->getRepository(Ordinateur::class);
        $idpc = $repo_pc->findOneBy(array('Nom' => $nompc));
        $entityManager = $this->managerRegistry->getManager();
        $updatdate = $entityManager->getRepository(Ordinateur::class)->find($idpc);
        date_default_timezone_set('Europe/Paris');
        $dateStr=date("Y-m-d H:i:s");
        $timezone = 'Europe/Paris';
        $date = new \DateTime($dateStr, new \DateTimeZone('Europe/Paris'));
        $updatdate->setLastupgradeDate($date);
        $entityManager->flush();
        return $this->render('visu/upgrade_date.html.twig');
    }

      #[Route(path: '/visu/pc_all/{nompc}', name: 'pc_all', methods: ['GET'])]
      public function pc_all($nompc){
          $nompc = $this->nomPoste((string) $nompc);
          # On récupère l'ID de l'utilisateur
          $repo_pc = $this->managerRegistry->getRepository(Ordinateur::class);
          $idpc = $repo_pc->findOneBy(array('Nom' => $nompc));
          # On récupère l'ID du groupe EnAttente
          // Bureau (OfficePlace) EnAttente : ses imprimantes ne sont jamais héritées
          $idbureauenattente = $this->idBureauEnAttente();
          // Poste inconnu (pas encore importé) : pas d'ordinateur à passer au modèle, au lieu d'une erreur 500
          // EN: unknown computer (not imported yet): no computer for the template, instead of a 500 error
          $ordinateur = null;
          $user_chk = 1;
          $start_hash=random_int(00000, 99999);
          $hash_sum=random_int(00000, 99999);
          $end_hash=$start_hash+$hash_sum;
// Certificate, ssh key, site_ip, cerebro status.
          $CertificateRepository = $this->managerRegistry->getRepository(Certificate::class);
          $SshkeyRepository = $this->managerRegistry->getRepository(Sshkey::class);
          $ipsiteRepository = $this->managerRegistry->getRepository(Ipsite::class);
          $serveurStatutRepository = $this->managerRegistry->getRepository(ServeurStatut::class);
          if ( $idpc ){
          // Récupération de l'ID du Service
              $idservice = $idpc->getServices();
          // On met à jour la date et l'IP de contact du PC
            $entityManager = $this->managerRegistry->getManager();
            $updatdate = $entityManager->getRepository(Ordinateur::class)->find($idpc);
            date_default_timezone_set('Europe/Paris');
            $dateStr=date("Y-m-d H:i:s");
            $timezone = 'Europe/Paris';
            $date = new \DateTime($dateStr, new \DateTimeZone('Europe/Paris'));
            $updatdate->setContactDate($date);
            $request = Request::createFromGlobals();
            $ip = $request->getClientIp();
            if($ip == 'unknown'){
              $ip = $_SERVER['REMOTE_ADDR'];
            }
            $updatdate->setIpAdress($ip);
            $entityManager->flush();
            // Statistique : un contact de plus pour l'heure en cours (graphique de l'accueil)
            $this->managerRegistry->getRepository(ContactHoraire::class)->compter();
// Printer
            $printer_chk=0;
            // On récupère les Imprimantes Attribué a l'ordinateur
            $repoOrdinateur = $this->managerRegistry->getRepository(Ordinateur::class);
            $ordinateur = $repoOrdinateur->find($idpc);
            $pcprints = $ordinateur->getPrinters();
            // On récupère les Imprimantes Attribué aux bureaux de l'ordinateur
            // Récupération de l'ID du Service
            $idoffice = $idpc->getOffice();
            $servprints = array();
            $chkgroupe = "0";
            if ( $idoffice && $idoffice->getId() !== $idbureauenattente ){
              $repo_attimp = $this->managerRegistry->getRepository(Printer::class);
              $tmpservprints = $repo_attimp->findBy(array('Office' => $idoffice));
              $chkgroupe = "1";
              $servprints = array_merge($servprints, $tmpservprints);
            }

// Loked
            $pc_loked = $repo_pc->findOneBy(array('Nom' => $nompc))->getLoked();
            $loked_chk=0;
// Users
            $pc_users = $repo_pc->findOneBy(array('Nom' => $nompc))->getUtilisateurs();
            if ( $pc_users ){
              $user_chk=0;
            }
          }
          else {
            $start_hash=$start_hash;
            $hash_sum=$hash_sum;
            $end_hash=$start_hash;
            $printer_chk=1;
            $nompc = "ERREUR: Ordinateur: $nompc";
            $pcprints = "Non Renseigné";
            $servprints = "sur CEREBRO";
            $chkgroupe = "-";
            $user_chk=1;
            $pc_users = "ERREUR: Ordinateur: $nompc non Renseigné sur CEREBRO";
            $loked_chk=1;
            $pc_loked = "ERREUR: Ordinateur: $nompc non Renseigné sur CEREBRO";
          }
          return $this->render('visu/pc_all.html.twig', [
            'ordinateur' => $ordinateur,
            'start_hash' => $start_hash,
            'hash_sum' => $hash_sum,
            'end_hash' => $end_hash,
            'printer_chk' => $printer_chk,
            'nompc' => $nompc,
            'pcprints' => $pcprints,
            'servprints' => $servprints,
            'chkgroupe' => $chkgroupe,
            'user_chk' => $user_chk,
            'pc' => $nompc,
            'pc_users' => $pc_users,
            'loked_chk' => $loked_chk,
            'pc_loked' => $pc_loked,
            'certificates' => $CertificateRepository->findAll(),
            'sshs' => $SshkeyRepository->findAll(),
            'ipsites' => $ipsiteRepository->findAll(),
            'serveur_statuts' => $serveurStatutRepository->findAll(),
        ]);
      }

      #[Route(path: '/visu/user_all/{Login}', name: 'user_all', methods: ['GET'])]
      public function user_all($Login, \App\Service\MotDePasseChangement $changementMdp, \Symfony\Component\HttpFoundation\Request $request){

        $share_chk=0;
        # On récupère l'ID de l'utilisateur
        $repo_utilisateur = $this->managerRegistry->getRepository(Utilisateurs::class);
        $idutilisateur = $repo_utilisateur->findOneBy(array('Login' => $Login));
        $servparts = array();
        $start_hash=random_int(00000, 99999);
        $hash_sum=random_int(00000, 99999);
        $end_hash=$start_hash+$hash_sum;
        $serveurStatutRepository = $this->managerRegistry->getRepository(ServeurStatut::class);
          if ( $idutilisateur ){
            # On récupère l'ID du groupe EnAttente
            // Groupe (Services) EnAttente : ses ressources ne sont jamais héritées.
            // Comparaison par ID (et non avec le bureau EnAttente, qui est une autre table)
            $idenattenteId = $this->idGroupeEnAttente();

            // On récupère une seule fois la liste des services de l'utilisateur
            $servicesliste = $idutilisateur->getService();

// Share
            $partperso = $idutilisateur->getPartagePerso();
          // On récupère les partages attribué à l'utilisateur
            $repo_UtilisateursPartages = $this->managerRegistry->getRepository(UtilisateursPartages::class);
            $utilparts = $repo_UtilisateursPartages->findOneBy(array('Utilisateur' => $idutilisateur));
            if ($utilparts){
              $utilparts = $utilparts->getPartages();
            }

          // On récupère les partages attribué aux groupes de l'utilisateur, en excluant EnAttente
            $servparts = array();
            foreach ( $servicesliste as $key => $idservice) {
              if ( $idservice->getId() !== $idenattenteId ){
                $repo_part = $this->managerRegistry->getRepository(Partages::class);
                $tmpservparts = $repo_part->findBy(array('IdService' => $idservice));
                $servparts = array_merge($servparts, $tmpservparts);
              }
            }

// Token
          $repo_attoken = $this->managerRegistry->getRepository(UtilisateursToken::class);
          $tokens = $repo_attoken->findOneBy(array('Utilisateur' => $idutilisateur));
          if ($tokens) {
            $tokens = $tokens->getToken();
            $token_chk=0;
          }
          else {
            $token_chk=1;
            $tokens = "";
          }

// VPN + WGPC

        $repo_vpn = $this->managerRegistry->getRepository(Vpn::class);
        $vpn_acces = $repo_vpn->findOneBy(array('IdUtilisateurs' => $idutilisateur));
        if ($vpn_acces) {
          if ($vpn_acces->getAccesVPN()) {
            $vpn_update = $vpn_acces->getUpdatedAt();
            $vpn_chk = 0;
          }
          else {
            $vpn_chk = 1;
            $vpn_update = "";
          }

          if ($vpn_acces->getWGPC()) {
            $wgpc_update = $vpn_acces->getDateCreationWGPC();
            $wgpc_chk = 0;
          }
          else {
            $wgpc_chk = 1;
            $wgpc_update = "";
          }
        }
        else {
          $vpn_chk = 1;
          $vpn_update = "";
          $wgpc_chk = 1;
          $wgpc_update = "";
        }

// DesktopConf

        $desk_chk=0;
        $servdesk = array();
      // On récupère les configurations attribué à l'utilisateur
        $repo_UtilisateursDesktop = $this->managerRegistry->getRepository(UtilisateursDesktop::class);
        $utilDesktop = $repo_UtilisateursDesktop->findOneBy(array('Utilisateur' => $idutilisateur));
        if ($utilDesktop) {
          $utilDesktop = $utilDesktop->getDesktopConf();
        }

      // On récupère les configurations attribué aux groupes de l'utilisateur, en excluant EnAttente
        foreach ( $servicesliste as $key => $idservice) {
          if ( $idservice->getId() !== $idenattenteId ){
            $repo_DesktopConf = $this->managerRegistry->getRepository(DesktopConf::class);
            $tmpservdesk = $repo_DesktopConf->MyfindByServices($idservice);
            $servdesk = array_merge($servdesk, $tmpservdesk);
          }
        }

// Apps

       $apps_chk=0;
       $servapps = array();
      // On récupère les applications attribué à l'utilisateur
        $repo_UtilisateursApplications = $this->managerRegistry->getRepository(UtilisateursApplications::class);
        $utilapps = $repo_UtilisateursApplications->findOneBy(array('Utilisateur' => $idutilisateur));
        if ($utilapps){
          $utilapps = $utilapps->getApplications();
        }
      // On récupère les applications attribué aux groupes de l'utilisateur, en excluant EnAttente
        foreach ( $servicesliste as $key => $idservice) {
          if ( $idservice->getId() !== $idenattenteId ){
            $repo_app = $this->managerRegistry->getRepository(Applications::class);
            $tmpservapps = $repo_app->MyfindByServices($idservice);
            $servapps = array_merge($servapps, $tmpservapps);
          }
        }

// Password change

          // Mots de passe de la base externe, sinon saisie chiffrée de l'admin ; aucun : rien à appliquer (indicateur 0)
          // EN: external database passwords, otherwise the admin's encrypted entry; none: nothing to apply (flag 0)
          $pourPoste = $changementMdp->pourPoste($idutilisateur);
          $mdpstat = $pourPoste !== null ? '1' : '0';
          $nvmdp = $pourPoste['nouveau'] ?? "0";
          $acmdp = $pourPoste['ancien'] ?? "0";
          // Poste à jour (?poste=, clé enregistrée) : seulement « CHIFFRE », le poste demande ensuite /visu/mdp
          // chiffré pour lui ; poste sans clé : en clair si CEREBRO_MDP_EN_CLAIR (transition), sinon rien.
          // EN: up-to-date computer (key registered): only "CHIFFRE", the computer then asks /visu/mdp encrypted for
          //     it; keyless computer: plain if CEREBRO_MDP_EN_CLAIR (transition), otherwise nothing.
          if ($pourPoste !== null) {
              $posteCle = $this->managerRegistry->getRepository(Ordinateur::class)->findOneBy(['Nom' => $this->nomPoste((string) $request->query->get('poste', ''))]);
              if ($posteCle !== null && $posteCle->getCleMdp() !== null) {
                  $nvmdp = 'CHIFFRE';
                  $acmdp = '';
              } elseif (!$this->params->get('cerebro_mdp_en_clair')) {
                  $mdpstat = '0';
                  $nvmdp = $acmdp = '0';
              }
          }
          // Changement automatique : à venir, plus envoyé (sa ligne AUTOPWD faussait la lecture de PWD sur le poste)
          // EN: automatic change: coming soon, no longer sent (its AUTOPWD line broke the PWD reading on the computer)
          $autopwd = '0';

        }
        else {
          $share_chk=1;
          $Login = "ERREUR: Utilisateur: $Login";
          $utilparts = "Non Renseigné";
          $servparts = "sur CEREBRO";
          $partperso = "0";
          $token_chk=1;
          $tokens = "Non Renseigné sur CEREBRO";
          $desk_chk=1;
          $utilDesktop="";
          $servdesk="";
          $apps_chk=1;
          $utilapps = "Non Renseigné";
          $servapps = "sur CEREBRO";
          $mdpstat = '0';
          $autopwd = '0';
          $nvmdp = "0";
          $acmdp = "0";
          $vpn_chk = "0";
          $vpn_update = "0";
          $wgpc_chk = "0";
          $wgpc_update = "0";
        }
        return $this->render('visu/user_all.html.twig', [
          'start_hash' => $start_hash,
          'hash_sum' => $hash_sum,
          'end_hash' => $end_hash,
          'share_chk' => $share_chk,
          'login' => $Login,
          'utilparts' => $utilparts,
          'servparts' => $servparts,
          'partperso' => $partperso,
          'token_chk' => $token_chk,
          'tokens' => $tokens,
          'desk_chk' => $desk_chk,
          'utildesktops' => $utilDesktop,
          'servdesks' => $servdesk,
          'apps_chk' => $apps_chk,
          'utilapps' => $utilapps,
          'servapps' => $servapps,
          'mdpstat' => $mdpstat,
          'autopwd' => $autopwd,
          'nvmdp' => $nvmdp,
          'acmdp' => $acmdp,
          'vpn_chk' => $vpn_chk,
          'vpn_update' => $vpn_update,
          'wgpc_chk' => $wgpc_chk,
          'wgpc_update' => $wgpc_update,
          'serveur_statuts' => $serveurStatutRepository->findAll(),
          'paquets_supprimer' => $apps_chk == 0 ? $this->paquetsASupprimer() : [],
      ]);
    }

    /**
     * Paquets à supprimer par distribution (admin/os/), indexés par nom de code : le poste garde la ligne de son
     * « lsb_release -c » (cerebro-cli, module programmes). Les anciens clients ignorent la ligne DEBSREM.
     * EN: packages to remove per distribution, indexed by codename: the computer keeps the line of its own codename.
     * @return array<string, list<string>>
     */
    private function paquetsASupprimer(): array
    {
        $liste = [];
        foreach ($this->managerRegistry->getRepository(OS::class)->findAll() as $os) {
            $code = $os->getNomDeCode();
            if ($code !== null && preg_match('/^[a-z0-9]+$/', $code) && $os->getPaquetsSupprimer() !== []) {
                $liste[$code] = array_values(array_unique(array_merge($liste[$code] ?? [], $os->getPaquetsSupprimer())));
            }
        }
        ksort($liste);

        return $liste;
    }

      #[Route(path: '/visu/computerinfo/{nompc}/{repotype}', name: 'computerinfo', methods: ['GET'])]
      public function computerinfo($nompc, $repotype){
          $nompc = $this->nomPoste((string) $nompc);
        $repo_pc = $this->managerRegistry->getRepository(Ordinateur::class);
        $idpc = $repo_pc->findOneBy(array('Nom' => $nompc));
        // Poste inconnu de Cerebro : rien à enregistrer / Computer unknown to Cerebro: nothing to store
        if ($idpc) {
            $idpc->setRepoType($repotype);
            $this->managerRegistry->getManager()->flush();
        }
        return $this->render('visu/upgrade_date.html.twig');
    }

    /**
     * Signalement du dépôt d'un poste (cerebro-cli, module des dépôts) :
     * /visu/depot/report?host=…&type=stable|testing|officiel|proxy&depot=http://…&site=…&mode=multi|unique
     * Poste inconnu de Cerebro : rien à enregistrer (réponse UNKNOWN, sans erreur).
     * EN: computer repository report; unknown computer: nothing stored (UNKNOWN answer, no error).
     */
    #[Route(path: '/visu/depot/report', name: 'visu_depot_report', methods: ['GET'])]
    public function depotReport(\Symfony\Component\HttpFoundation\Request $request): \Symfony\Component\HttpFoundation\Response
    {
        $texte = fn (string $corps, int $code = 200) => new \Symfony\Component\HttpFoundation\Response($corps . "\n", $code, ['Content-Type' => 'text/plain']);
        $q = $request->query;
        $hote = trim((string) $q->get('host', ''));
        if (!preg_match('/^[A-Za-z0-9._-]{1,255}$/', $hote)) {
            return $texte('ERROR host', 400);
        }
        $hote = $this->nomPoste($hote);
        $ordinateur = $this->managerRegistry->getRepository(Ordinateur::class)->findOneBy(['Nom' => $hote]);
        if ($ordinateur === null) {
            return $texte('UNKNOWN');
        }
        $nettoyer = fn (string $champ, string $motif, int $max) => preg_match($motif, $v = trim((string) $q->get($champ, ''))) ? mb_substr($v, 0, $max) : null;
        $type = $nettoyer('type', '/^[A-Za-z0-9_-]{1,30}$/', 30);
        if ($type !== null) {
            $ordinateur->setRepoType($type);
        }
        $ordinateur->setRepoDepot($nettoyer('depot', '#^https?://[A-Za-z0-9._:/~%+-]{1,240}$#', 255))
            ->setRepoSite($nettoyer('site', '/^[A-Za-z0-9 ._-]{1,100}$/', 100))
            ->setRepoMode(in_array($q->get('mode'), ['multi', 'unique'], true) ? $q->get('mode') : null)
            ->setRepoDate(new \DateTime());
        $this->managerRegistry->getManager()->flush();

        return $texte('OK');
    }

      #[Route(path: '/visu/printerinfo/{InventoryNumber}', name: 'printerinfo', methods: ['GET'])]
      public function printerinfo($InventoryNumber){
        $repo_print = $this->managerRegistry->getRepository(Printer::class);
        $idimp = $repo_print->findOneBy(array('InventoryNumber' => $InventoryNumber));
        $entityManager = $this->managerRegistry->getManager();
        if ($idimp){
          $printer = $entityManager->getRepository(Printer::class)->find($idimp);
        }
        else {
          $printer = "-";
        }
        $repo_ordi = $this->managerRegistry->getRepository(Ordinateur::class);
        $idord = $repo_ordi->findOneBy(array('numS' => $InventoryNumber));
        $entityManager = $this->managerRegistry->getManager();
        if ($idord){
          $ordinateur = $entityManager->getRepository(Ordinateur::class)->find($idord);
        }
        else {
          $ordinateur = "-";
        }
        return $this->render('visu/imp_computer.html.twig',[
          'printer' => $printer,
          'ordinateur' => $ordinateur
        ]);
    }


    /**
     * Nom du poste tel qu'enregistré dans Cerebro. Un poste dont « hostname » renvoie le nom complet
     * (poste.domaine.fr) est retrouvé par son nom court (poste) quand le nom complet est inconnu.
     * EN: computer name as stored in Cerebro; a computer whose hostname returns the FQDN is found by its short name.
     */
    private function nomPoste(string $nom): string
    {
        $repo = $this->managerRegistry->getRepository(Ordinateur::class);
        if ($nom === '' || !str_contains($nom, '.') || $repo->findOneBy(['Nom' => $nom]) !== null) {
            return $nom;
        }
        $court = strstr($nom, '.', true);

        return $court !== '' && $court !== false && $repo->findOneBy(['Nom' => $court]) !== null ? $court : $nom;
    }
}