<?php

namespace App\Controller;

use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Ldap\Ldap;
use App\Entity\Utilisateurs;
use App\Entity\Ordinateur;
use App\Entity\Services;
use App\Entity\OfficePlace;
use App\Entity\Token;
use App\Service\ActionLogger; // Pour Log
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use App\Controller\Traits\GestionConnexionDistanteTrait;

class ImportController extends AbstractController
{
    use \App\Controller\Traits\TraductionTrait;

    use GestionConnexionDistanteTrait;
    private $params;

    public function __construct(ParameterBagInterface $params, private readonly ManagerRegistry $managerRegistry)
    {
      $this->params = $params;
    }

    private function executeExternalQuery(string $sqlParamKey, array $params = []): array
    {
        try {
            $dsn = sprintf(
                'mysql:host=%s;dbname=%s;charset=%s',
                $this->params->get('external_db_host'),
                $this->params->get('external_db_name'),
                $this->params->get('external_db_charset')
            );

            $pdo = new \PDO(
                $dsn,
                $this->params->get('external_db_user'),
                $this->params->get('external_db_password'),
                [
                    \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                    \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
                ]
            );

            $sql = $this->params->get($sqlParamKey);

            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);

            return $stmt->fetchAll();

        } catch (\PDOException $e) {
            throw new \RuntimeException('Erreur de connexion à la base externe : ' . $e->getMessage());
        }
    }


    private function executeExternalLdapQuery(string $filterParamKey, array $filterParams = [], array $attributes = []): array
    {
        try {
            // Chiffrement facultatif : none (défaut, valeur vide comprise), ssl (ldaps) ou tls (StartTLS)
            $encryption = strtolower(trim((string) $this->params->get('external_ldap_encryption'))) ?: 'none';
            if (!in_array($encryption, ['none', 'ssl', 'tls'], true)) {
                throw new \InvalidArgumentException(sprintf('EXTERNAL_LDAP_ENCRYPTION doit valoir none, ssl ou tls (valeur : %s)', $encryption));
            }
            $ldap = Ldap::create('ext_ldap', [
                'host' => $this->params->get('external_ldap_server'),
                'port' => $this->params->get('external_ldap_port'),
                'encryption' => $encryption,
            ]);

            $ldap->bind(
                $this->params->get('external_ldap_user'),
                $this->params->get('external_ldap_password')
            );

            $baseDn = $this->params->get('external_ldap_domaine');
            $filterTemplate = $this->params->get($filterParamKey);
            $filter = $this->buildLdapFilter($filterTemplate, $filterParams);

            $query = $ldap->query($baseDn, $filter, [
                'filter' => $attributes ?: ['*'],
            ]);

            $results = $query->execute();

            // Retourne un tableau d'objets Entry (utilisables avec ->getAttribute())
            return iterator_to_array($results);

        } catch (\Exception $e) {
            throw new \RuntimeException('Erreur de connexion à la base LDAP externe : ' . $e->getMessage());
        }
    }

    /**
     * Liste d'attributs LDAP à lire : ceux du .env (séparés par des virgules, guillemets tolérés)
     * plus ceux dont le code a besoin.
     */
    private function ldapAttributes(string $paramKey, array $required): array
    {
        $configured = (array) $this->params->get($paramKey);
        $configured = array_map(static fn ($a) => trim((string) $a, " '\""), $configured);

        return array_values(array_unique(array_filter(array_merge($required, $configured))));
    }

    /**
     * Remplace les placeholders (:cle) dans le filtre LDAP par leurs valeurs, en échappant correctement.
     */
    private function buildLdapFilter(string $template, array $params): string
    {
        foreach ($params as $key => $value) {
            $escaped = ldap_escape($value, '', LDAP_ESCAPE_FILTER);
            $template = str_replace(':' . $key, $escaped, $template);
        }

        return $template;
    }

    /**
     * Transforme le résultat brut ldap_get_entries en tableau propre [ ['attr' => 'valeur', ...], ... ]
     */
    private function formatLdapEntries(array $entries, array $attributes): array
    {
        $result = [];
        $count = $entries['count'] ?? 0;

        for ($i = 0; $i < $count; $i++) {
            $entry = $entries[$i];
            $row = [];

            $attrsToExtract = $attributes ?: array_filter(array_keys($entry), fn($k) => !is_numeric($k) && $k !== 'count' && $k !== 'dn');

            foreach ($attrsToExtract as $attr) {
                $attrLower = strtolower($attr);
                if (isset($entry[$attrLower])) {
                    $row[$attr] = $entry[$attrLower]['count'] === 1
                        ? $entry[$attrLower][0]
                        : array_slice($entry[$attrLower], 0, $entry[$attrLower]['count']);
                }
            }

            $result[] = $row;
        }

        return $result;
    }


    #[Route(path: '/admin/import', name: 'import')]
    public function index(ActionLogger $logger)
    {
      // Aucune source externe définie (annuaire ni base externe) : rien à importer
      // EN: no external source defined (directory nor external database): nothing to import
      if (trim((string) $this->params->get('external_ldap_server')) === '' && trim((string) $this->params->get('external_db_host')) === '') {
          $this->addFlash('warning', $this->t('Aucune source externe définie (annuaire ou base externe) : import impossible.'));

          return $this->redirectToRoute('admin');
      }
      // Debut log
      $logger->logf(
        'Import',            // action : Ajout, Modification, Suppression
        'Import', 'ExternalDB / AD');
      // Fin log
      $repo_Services = $this->managerRegistry->getRepository(Services::class);
      $idsrv = $repo_Services->findOneBy(['Nom' => 'EnAttente']);

      if (empty($idsrv)) {
          $entityManager = $this->managerRegistry->getManager();

          $service = new Services();
          $service->setNom('EnAttente');

          $entityManager->persist($service);
          $entityManager->flush();
      }

      // Gestion des Services
      $repo_Services = $this->managerRegistry->getRepository(Services::class);

      $results = $this->executeExternalLdapQuery(
          'external_ldap_groupe_filter',
          [], // filterParams
          $this->ldapAttributes('external_ldap_groupe_attribut', ['sAMAccountName'])
      );

      $entityManager = $this->managerRegistry->getManager();
      $new_services = [];

      foreach ($results as $entry) {
          $samAccountName = $entry->getAttribute('sAMAccountName');

          if (empty($samAccountName)) {
              continue;
          }

          $smblogin = $samAccountName[0];

          $idpc = $repo_Services->findOneBy(['Nom' => $smblogin]);

          if (empty($idpc)) {
              $service = new Services();
              $service->setNom($smblogin);

              $entityManager->persist($service);

              $new_services[] = $smblogin;
          }
      }

      $entityManager->flush();

      // Gestion des utilisateurs

      $new_users = array();
      $repo_users = $this->managerRegistry->getRepository(Utilisateurs::class);


      $results = $this->executeExternalLdapQuery(
          'external_ldap_user_filter',
          [],
          $this->ldapAttributes('external_ldap_user_attribut', ['sAMAccountName', 'displayName'])
      );
      $entityManager = $this->managerRegistry->getManager();
      $new_users = [];

      foreach ($results as $entry) {
          $sAMAccountName = $entry->getAttribute('sAMAccountName');
          $displayName = $entry->getAttribute('displayName');

          if (empty($sAMAccountName)) {
              continue;
          }

          $login = $sAMAccountName[0];

          $idpc = $repo_users->findOneBy(['Login' => $login]);

          if (empty($idpc)) {
              $nom = !empty($displayName) ? $displayName[0] : $login;

              $user = new Utilisateurs();
              $user->setLogin($login);
              $user->setNom($nom);
              $user->setPartagePerso(1);

              $entityManager->persist($user);

              $new_users[] = $login;
          }
      }

      $entityManager->flush();

      // Connection a ExternalDB

      $famCode = 'ordi'; // votre variable du contrôleur
      $zen_ordinateur = $this->executeExternalQuery(
          'external_pc_inventory',
          ['fam_code' => $famCode]
      );

      $famCode = 'toke';
      $zen_tk = $this->executeExternalQuery(
          'external_token',
          ['fam_code' => $famCode]
      );

      // Fin connection a ExternalDB

      // Gestion des pcs

      $new_pcs = array();
      $new_pcs_err = array();
      $repo_pcs = $this->managerRegistry->getRepository(Ordinateur::class);

      $results = $this->executeExternalLdapQuery(
          'external_ldap_pc_filter',
          [],
          $this->ldapAttributes('external_ldap_pc_attribut', ['cn'])
      );

      $repo_OfficePlace = $this->managerRegistry->getRepository(OfficePlace::class);
      $i = 0;

      foreach( $results as $entry ) {
        // Récupération des information du poste si nom identique
        $smblogin = $entry->getAttribute('cn')[0];
        $smblogin_maj = mb_strtoupper($smblogin);
        $smblogin_min = mb_strtolower($smblogin);
        $idpc = $repo_pcs->findOneBy(array('Nom' => $smblogin));
        $idpc_maj = $repo_pcs->findOneBy(array('Nom' => $smblogin_maj));
        $idpc_min = $repo_pcs->findOneBy(array('Nom' => $smblogin_min));
        if ( empty($idpc) && empty($idpc_maj) && empty($idpc_min)){
          $found_key = array_search($smblogin, array_column($zen_ordinateur, 'nom'));
          $found_key_maj = array_search($smblogin_maj, array_column($zen_ordinateur, 'nom'));
          $found_key_min = array_search($smblogin_min, array_column($zen_ordinateur, 'nom'));
          if ($found_key === false && $found_key_maj === false && $found_key_min === false){
            $new_pcs_err[$i] = "$smblogin";
          }
          else {
            // Récupération dans ExternalDB du numS
            if ($found_key !== false){
              $numS = $zen_ordinateur[$found_key]['num_int'];
              $login = $smblogin;
            }
            if ($found_key_maj !== false){
              $numS = $zen_ordinateur[$found_key_maj]['num_int'];
              $login = $smblogin;
            }
            if ($found_key_min !== false){
              $numS = $zen_ordinateur[$found_key_min]['num_int'];
              $login = $smblogin;
            }
            // Recherche si numéro d'inventaire déjà dans Cerebro. ********
            if ($repo_pcs->findby(array('numS' => $numS))) {
              // Si oui ....
              $UC_tab = [];
              foreach ($repo_pcs->findby(array('numS' => $numS)) as $UCs){
                $UC_tab[] = $UCs->getId();
              }
              if (count($UC_tab) == 1) {
                dump($repo_pcs);
                $UC_ID=$repo_pcs->findOneBy(array('numS' => $numS));
                $UC_NOM=$repo_pcs->findOneBy(array('numS' => $numS))->getNom();
                if ("$UC_NOM" != "$login") {
                  // Mise à jour de la fiche Cerebro
                  $UC_ID=$repo_pcs->findOneBy(array('numS' => $numS));
                  $ordinateur = $repo_pcs->find($UC_ID);
                  $entityManager = $this->managerRegistry->getManager();
                  $ordinateur = $ordinateur->setNom($login);
                  $entityManager->persist($ordinateur);
                  $entityManager->flush();

                  // Debut log
                  $logger->logf(
                      'Mise à jour',            // action : Ajout, Modification, Suppression, Mise à jour
                      'Import', 'PC unique : %s - %s & %s', $numS, $login, $UC_ID);
                  // Fin log
                  $new_pcs[$i] = "$login";
                }
              }
              else {
                $UC_tab = [];
                foreach ($repo_pcs->findby(array('numS' => $numS)) as $UCs){
                  $UC_tab[] = $UCs->getId();
                }
                $UC_tab = array_unique($UC_tab);
                $last_id = end($UC_tab);
                foreach ($repo_pcs->findby(array('numS' => $numS)) as $UCs){
                  $Local_ID = $UCs->getId();
                  if ($last_id == $Local_ID) {
                    // Mise à jour de la fiche Cerebro du dernier enregistrement
                    $ordinateur = $repo_pcs->find($last_id);
                    $entityManager = $this->managerRegistry->getManager();
                    $ordinateur = $ordinateur->setNom($login);
                    $entityManager->persist($ordinateur);
                    $entityManager->flush();

                    // Debut log
                    $logger->logf(
                        'Mise à jour',            // action : Ajout, Modification, Suppression, Mise à jour
                        'Import', 'PC premier : %s - %s & %s', $numS, $login, $last_id);
                      // Fin log
                    $new_pcs[$i] = "$login";
                  }
                  else {
                    $entityManager = $this->managerRegistry->getManager();
                    $ordinateur_rm = $repo_pcs->find($Local_ID);
                    $entityManager->remove($ordinateur_rm);
                    $entityManager->flush();

                    // Debut log
                    $logger->logf(
                        'Suppression',            // action : Ajout, Modification, Suppression, Mise à jour
                        'Import', 'PC : %s - %s & %s', $numS, $login, $Local_ID);
                    // Fin log
                    $new_pcs[$i] = "$login";
                  }
                }
              }
            }
            else {
              // Si non on écrit en base
              $OfficePlace = $repo_OfficePlace->findOneBy(array('Name' => 'EnAttente'));
              $entityManager = $this->managerRegistry->getManager();
              $ordinateur = new ordinateur();
              $ordinateur = $ordinateur->setNom($login);
              $ordinateur = $ordinateur->setNumS($numS);
              $ordinateur = $ordinateur->setOffice($OfficePlace);
              $entityManager->persist($ordinateur);
              $entityManager->flush();
              $new_pcs[$i] = "$login";
            }
          }
          $i++;
          ;
        }
      }
      // Gestion des tokens

      $nv_tokens = array();
      $repo_token = $this->managerRegistry->getRepository(Token::class);

      $i = 0;
      foreach ($zen_tk as $tokens) {
        $tk_num = $tokens['num_int'];
        $tk_serial = $tokens['serial'];
        $tk_marque = $tokens['marque'];
        $tk_modele = $tokens['modele'];
        $idtk = $repo_token->findOneBy(array('numSerie' => "$tk_num - $tk_serial"));
        if ( empty($idtk)){
          $entityManager = $this->managerRegistry->getManager();
          $token = new token();
          $token = $token->setNumSerie("$tk_num - $tk_serial");
          $token = $token->setModel("$tk_marque $tk_modele");
          $token = $token->setU2f("Not setup");
          $token = $token->setLuks("Not setup");
          $token = $token->setLost(0);
          $date = date('Y-m-d');
          $token = $token->setCeatedAt(\DateTime::createFromFormat('Y-m-d', "$date"));
          $token = $token->setExpireAt(\DateTime::createFromFormat('Y-m-d', "$date"));
          $entityManager->persist($token);
          $entityManager->flush();
          $nv_tokens[$i] = "$tk_num $tk_serial";
        $i++;
        }
     }

      return $this->render('import/index.html.twig', [
          'new_services' => $new_services,
          'new_users' => $new_users,
          'new_pcs' => $new_pcs,
          'new_pcs_err' => $new_pcs_err,
          'nv_token' => $nv_tokens,
      ]);
      }
}