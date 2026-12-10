<?php

namespace App\Service;

use App\Entity\Applications;
use App\Entity\Certificate;
use App\Entity\Debs;
use App\Entity\DesktopConf;
use App\Entity\GestionsRep;
use App\Entity\GroupeAcces;
use App\Entity\ImprimantesModeles;
use App\Entity\ImprimantesPilotes;
use App\Entity\Ipsite;
use App\Entity\Log;
use App\Entity\OfficePlace;
use App\Entity\Ordinateur;
use App\Entity\OS;
use App\Entity\Partages;
use App\Entity\Printer;
use App\Entity\Serveurs;
use App\Entity\ServeursTSE;
use App\Entity\Services;
use App\Entity\Sshkey;
use App\Entity\Token;
use App\Entity\Utilisateurs;
use App\Entity\UtilisateursApplications;
use App\Entity\UtilisateursDesktop;
use App\Entity\UtilisateursPartages;
use App\Entity\UtilisateursToken;
use App\Entity\UtilisateursTse;
use App\Entity\Vpn;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Données de démonstration : une collectivité fictive, la « Communauté du Val de Brume » (aucun lien avec une
 * organisation réelle). Toujours les mêmes données pour une même graine : captures d'écran, développement et tests.
 *
 * Contenu (taille moyenne) : 3 sites, 7 bureaux, 8 services + EnAttente, 60 utilisateurs, 40 postes, 2 OS,
 * 3 modèles et 12 imprimantes, 2 serveurs de fichiers et leurs partages, applications, réglages de bureau, accès TSE,
 * VPN, tokens, certificats, clés SSH, journal et statistiques de contact des postes.
 * Le groupe EnAttente illustre la règle de non-héritage : un partage rattaché à EnAttente n'est servi qu'à
 * l'utilisateur qui l'a reçu explicitement.
 *
 * EN: demo data: a fictitious local authority ("Communauté du Val de Brume", unrelated to any real organisation).
 *     Same data for the same seed: screenshots, development and tests.
 */
class DonneesDemo
{
    /** Utilisateurs fictifs de référence (tests) / Reference fictitious users (tests) */
    public const LOGIN_EXEMPLE = 'amartin';
    public const POSTE_EXEMPLE = 'VB-FIN-01';
    public const LOGIN_EN_ATTENTE = 'nouveau.agent1';

    private const PRENOMS = ['Alice', 'Bruno', 'Camille', 'David', 'Élodie', 'François', 'Gaëlle', 'Hugo', 'Inès', 'Julien',
        'Karine', 'Louis', 'Manon', 'Nicolas', 'Océane', 'Pierre', 'Quentin', 'Rose', 'Sophie', 'Thomas', 'Ursule',
        'Valentin', 'Wendy', 'Xavier', 'Yasmine', 'Zoé', 'Adrien', 'Bérénice', 'Cédric', 'Diane'];
    private const NOMS = ['Martin', 'Bernard', 'Dubois', 'Thomas', 'Robert', 'Richard', 'Petit', 'Durand', 'Leroy', 'Moreau',
        'Simon', 'Laurent', 'Lefebvre', 'Michel', 'Garcia', 'David', 'Bertrand', 'Roux', 'Vincent', 'Fournier',
        'Morel', 'Girard', 'André', 'Mercier', 'Blanc', 'Guérin', 'Boyer', 'Garnier', 'Chevalier', 'François'];

    /** Services : nom => [préfixe des postes, bureau, nombre d'utilisateurs] */
    private const SERVICES = [
        'Direction' => ['DIR', 'SIEGE_ETAGE2', 5],
        'Finances' => ['FIN', 'SIEGE_ETAGE1', 8],
        'Ressources humaines' => ['RH', 'SIEGE_ETAGE1', 6],
        'Services techniques' => ['TEC', 'ATELIERS', 10],
        'Urbanisme' => ['URB', 'ANNEXE_PORT', 7],
        'Culture' => ['CUL', 'MEDIATHEQUE', 9],
        'Informatique' => ['INF', 'SIEGE_RDC', 5],
        'Accueil' => ['ACC', 'SIEGE_RDC', 7],
    ];

    /** Bureaux : nom => [adresse, site] */
    private const BUREAUX = [
        'SIEGE_RDC' => ['1 place de la Brume, 00100 Val-de-Brume', 'PRINCIPAL'],
        'SIEGE_ETAGE1' => ['1 place de la Brume, 00100 Val-de-Brume', 'PRINCIPAL'],
        'SIEGE_ETAGE2' => ['1 place de la Brume, 00100 Val-de-Brume', 'PRINCIPAL'],
        'ANNEXE_PORT' => ['12 quai des Embruns, 00110 Port-Brume', 'PORT'],
        'ATELIERS' => ['5 chemin des Ateliers, 00110 Port-Brume', 'PORT'],
        'MEDIATHEQUE' => ['3 rue des Collines, 00120 Haut-Brume', 'COLLINES'],
    ];

    private int $graine = 42;

    public function __construct(
        private readonly EntityManagerInterface $em,
        #[Autowire('%cerebro.site_principal%')] private readonly string $sitePrincipal = 'PRINCIPAL',
    ) {
    }

    /**
     * La base ne contient-elle aucune donnée métier ? (les comptes Cerebro, les groupes de droits et les
     * enregistrements EnAttente créés à l'installation ne comptent pas)
     */
    public function baseVide(): bool
    {
        foreach ([Utilisateurs::class, Ordinateur::class, Printer::class, Partages::class, Applications::class, OS::class, Ipsite::class] as $classe) {
            if ($this->em->getRepository($classe)->count([]) > 0) {
                return false;
            }
        }

        return true;
    }

    /**
     * Charge les données de démonstration (base vide uniquement).
     * @return array<string, int> nombre d'enregistrements créés par type
     */
    public function charger(int $graine = 42): array
    {
        if (!$this->baseVide()) {
            throw new \RuntimeException('La base contient déjà des données : la démonstration ne se charge que dans une base vide.');
        }
        $this->graine = $graine;
        mt_srand($graine);
        $maintenant = new \DateTimeImmutable('now');
        $n = [];

        // --- Sites, OS et dépôts ---
        $sites = [];
        foreach ([$this->sitePrincipal => '10.20.0.0/16', 'PORT' => '10.21.0.0/16', 'COLLINES' => '10.22.0.0/16'] as $code => $reseau) {
            $s = (new Ipsite())->setIniSite($code)->setIpSite($reseau)->setStatusID('7')->setRepoStatus(true);
            $this->em->persist($sites[$code] = $s);
        }
        $sites['COLLINES']->setStatusID('6')->setRepoStatus(false); // site en retard d'une synchronisation
        $n['sites'] = count($sites);

        $os = [];
        foreach (['Ubuntu_Noble_24.04', 'Debian_Trixie_13'] as $nom) {
            $this->em->persist($os[$nom] = (new OS())->setSystem($nom));
        }
        $n['os'] = count($os);
        foreach ([['Mise à jour testing', 'update_testing', null], ['Mise à jour stable', 'update_stable', null]] as [$libelle, $action, $sys]) {
            $this->em->persist($this->etatDepot($libelle, $action, null, $maintenant->modify('-2 days')));
        }
        foreach ($os as $o) {
            // Debian : dépôt testing personnalisé à reconstruire (paquet ajouté), le reste est à jour
            $this->em->persist($this->etatDepot('Mise à jour testing custom', 'update_testing_custom', $o, $maintenant->modify('-1 day'), $o->getSystem() === 'Debian_Trixie_13'));
            $this->em->persist($this->etatDepot('Mise à jour stable custom', 'update_stable_custom', $o, $maintenant->modify('-6 days')));
        }
        foreach ([['cerebro-fond-ecran', '1.2.0'], ['cerebro-polices', '2.0.1'], ['outil-inventaire', '3.4.2'], ['certificats-val-de-brume', '1.0.3']] as $i => [$paquet, $version]) {
            $this->em->persist((new Debs())->setName($paquet)->setVersion($version)->setFile("{$paquet}_{$version}_all.deb")
                ->setSystem($os['Ubuntu_Noble_24.04'])->setDate(\DateTime::createFromImmutable($maintenant->modify('-' . (3 + 5 * $i) . ' days')))->setRepochk(true));
        }
        $n['paquets'] = 4;

        // --- Groupes (services) et bureaux ---
        $services = [];
        foreach (array_keys(self::SERVICES) as $nom) {
            $this->em->persist($services[$nom] = (new Services())->setNom($nom));
        }
        $enAttente = $this->em->getRepository(Services::class)->findOneBy(['Nom' => 'EnAttente'])
            ?? (new Services())->setNom('EnAttente');
        $this->em->persist($enAttente);
        $n['services'] = count($services);

        $bureaux = [];
        foreach (self::BUREAUX as $nom => [$adresse]) {
            $this->em->persist($bureaux[$nom] = (new OfficePlace())->setName($nom)->setAddress($adresse));
        }
        $bureauEnAttente = $this->em->getRepository(OfficePlace::class)->findOneBy(['Name' => 'ENATTENTE'])
            ?? (new OfficePlace())->setName('ENATTENTE');
        $this->em->persist($bureauEnAttente);
        $n['bureaux'] = count($bureaux);

        // --- Utilisateurs et postes ---
        $utilisateurs = [];
        $parService = [];
        $logins = [];
        $k = 0;
        foreach (self::SERVICES as $nomService => [$prefixe, , $nombre]) {
            for ($i = 0; $i < $nombre; $i++, $k++) {
                $prenom = self::PRENOMS[$k % count(self::PRENOMS)];
                $nom = self::NOMS[($k * 7 + 3) % count(self::NOMS)];
                $login = $k === 0 ? self::LOGIN_EXEMPLE : $this->login($prenom, $nom, $logins);
                if ($k === 0) {
                    [$prenom, $nom] = ['Alice', 'Martin'];
                }
                $logins[$login] = true;
                $u = (new Utilisateurs())->setNom("$nom $prenom")->setLogin($login)->setPartagePerso($i % 3 !== 0)
                    ->setNvMdp(false)->setChgtMdpAuto(true)->addService($services[$nomService]);
                if ($nomService === 'Informatique' && $i < 2) {
                    $u->addService($services['Direction']); // deux informaticiens rattachés aussi à la direction
                }
                $this->em->persist($u);
                $utilisateurs[$login] = $u;
                $parService[$nomService][] = $u;
            }
        }
        // Trois arrivées pas encore affectées : groupe EnAttente uniquement
        $nouveaux = [];
        for ($i = 1; $i <= 3; $i++) {
            $u = (new Utilisateurs())->setNom("Nouvel agent $i")->setLogin("nouveau.agent$i")->setPartagePerso(false)
                ->setNvMdp(true)->setChgtMdpAuto(true)->addService($enAttente);
            $this->em->persist($u);
            $utilisateurs[$u->getLogin()] = $nouveaux[] = $u;
        }
        $n['utilisateurs'] = count($utilisateurs);

        $postes = [];
        $numero = 101;
        foreach (self::SERVICES as $nomService => [$prefixe, $bureau]) {
            $agents = $parService[$nomService];
            $nb = max(2, (int) round(count($agents) * 0.65));
            for ($i = 1; $i <= $nb; $i++) {
                $nomPoste = sprintf('VB-%s-%02d', $prefixe, $i);
                $p = (new Ordinateur())->setNumS(sprintf('INV-%04d', $numero++))->setNom($nomPoste)
                    ->setService($services[$nomService])->addService($services[$nomService])->setOffice($bureaux[$bureau])
                    ->setLoked(false)->setRepoType($i % 5 === 0 ? 'testing' : 'stable')
                    ->setIpAdress(sprintf('10.%d.%d.%d', 20 + array_search(self::BUREAUX[$bureau][1], ['PRINCIPAL', 'PORT', 'COLLINES'], true), 10 + count($postes) % 40, 20 + $i))
                    ->setContactDate(\DateTime::createFromImmutable($maintenant->modify('-' . mt_rand(5, 600) . ' minutes')))
                    ->setLastupgradeDate(\DateTime::createFromImmutable($maintenant->modify('-' . mt_rand(1, 12) . ' days')));
                foreach (array_slice($agents, ($i - 1) * 2, 2) as $agent) {
                    $p->addUtilisateur($agent);
                }
                // Dépôt signalé par cerebro-cli (un poste sur sept : signalement ancien) / Repository reported by cerebro-cli
                $type = $p->getRepoType();
                $p->setRepoDepot('http://repo-' . $type . '.exemple.fr/ubuntu/local')
                    ->setRepoSite(self::BUREAUX[$bureau][1])->setRepoMode('multi')
                    ->setRepoDate(\DateTime::createFromImmutable($maintenant->modify(count($postes) % 7 === 3 ? '-12 days' : '-' . mt_rand(5, 600) . ' minutes')));
                $this->em->persist($p);
                $postes[$nomPoste] = $p;
            }
        }
        // Postes en libre-service de la médiathèque, verrouillés hors horaires
        $postes['VB-CUL-01']->setLoked(true);
        // Deux postes importés, en attente d'affectation
        foreach ([1, 2] as $i) {
            $p = (new Ordinateur())->setNumS(sprintf('INV-%04d', 900 + $i))->setNom(sprintf('VB-NEUF-%02d', $i))
                ->setOffice($bureauEnAttente)->setLoked(false)->addUtilisateur($nouveaux[$i - 1]);
            $this->em->persist($postes[$p->getNom()] = $p);
        }
        $n['postes'] = count($postes);

        // --- Imprimantes ---
        $modeles = [];
        // Configurations (pilotes) de chaque modèle : leur nombre remplace l'ancien « nombre de bacs »
        // EN: configurations (drivers) of each model: their count replaces the former "number of trays"
        foreach ([
            ['LM-410', 'Laser monochrome A4', ['Bac1', 'Bac2']],
            ['MC-560', 'Multifonction couleur A4', ['Bac1', 'Bac2', 'Recto_verso']],
            ['GF-900', 'Copieur couleur A3', ['Bac1', 'Bac2', 'A3', 'Couleur']],
        ] as [$ref, $nom, $configurations]) {
            $m = (new ImprimantesModeles())->setRef($ref)->setNom($nom)->setOs($os['Ubuntu_Noble_24.04']);
            $this->em->persist($m);
            foreach ($configurations as $configuration) {
                $this->em->persist((new ImprimantesPilotes())->setModeles($m)->setNom($configuration)
                    ->setPpd(strtolower($ref) . '.ppd')->setHash(hash('sha256', "$ref-$configuration")));
            }
            $modeles[] = $m;
        }
        $imprimantes = [];
        $numImp = 1;
        foreach (array_keys(self::BUREAUX) as $j => $bureau) {
            foreach ([0, 1] as $i) {
                $imp = (new Printer())->setInventoryNumber(sprintf('IMP-%04d', $numImp))
                    ->setName(sprintf('IMP_%s_%02d', $bureau, $i + 1))->setIpAddress(sprintf('10.%d.250.%d', 20 + $j % 3, $numImp))
                    ->setOffice($bureaux[$bureau])->setModel($modeles[($j + $i) % 3])->setPublished(!($j === 5 && $i === 1));
                $this->em->persist($imp);
                $imprimantes[] = $imp;
                $numImp++;
            }
        }
        // Attribution directe à un poste (imprimante d'étiquettes de l'accueil)
        $imprimantes[0]->addComputer($postes['VB-ACC-01']);
        $n['imprimantes'] = count($imprimantes);

        // --- Serveurs de fichiers et partages ---
        $srv1 = (new Serveurs())->setNomServeur('FICHIERS01')->setAdresse('10.20.0.10')->setOptionMontage('vers=3.0,sec=krb5,cruid=%u');
        $srv2 = (new Serveurs())->setNomServeur('FICHIERS02')->setAdresse('10.21.0.10')->setOptionMontage('vers=3.0,sec=krb5,cruid=%u');
        $this->em->persist($srv1);
        $this->em->persist($srv2);
        $partages = [];
        foreach (self::SERVICES as $nomService => [$prefixe, $bureau]) {
            $srv = self::BUREAUX[$bureau][1] === 'PORT' ? $srv2 : $srv1;
            $this->em->persist($partages[$nomService] = (new Partages())->setNomPartage($this->slug($nomService))
                ->setServeur($srv)->setIdService($services[$nomService])->setArguments('0'));
        }
        $this->em->persist($partages['Commun'] = (new Partages())->setNomPartage('commun')->setServeur($srv1)->setArguments('0'));
        // Partage du groupe EnAttente : jamais hérité, servi seulement sur attribution explicite
        $this->em->persist($partages['Transfert'] = (new Partages())->setNomPartage('transfert-arrivees')->setServeur($srv1)
            ->setIdService($enAttente)->setArguments('0'));
        $n['partages'] = count($partages);

        // Attributions explicites (utilisateur par utilisateur)
        $up = (new UtilisateursPartages())->setUtilisateur($utilisateurs[self::LOGIN_EXEMPLE])->addPartage($partages['Commun'])->addPartage($partages['Direction']);
        $this->em->persist($up);
        $up = (new UtilisateursPartages())->setUtilisateur($nouveaux[0])->addPartage($partages['Transfert']);
        $this->em->persist($up);

        // --- Applications, bureau, TSE ---
        $applications = [];
        foreach ([
            ['Suite bureautique', 'Traitement de texte, tableur, présentation', 'suite-bureautique.sh', array_keys(self::SERVICES)],
            ['Comptabilité publique', 'Budget et mandatement', 'compta-publique.sh', ['Finances', 'Direction']],
            ['Paie et carrières', 'Gestion des agents', 'paie-carrieres.sh', ['Ressources humaines']],
            ['SIG urbanisme', 'Cadastre et autorisations d\'urbanisme', 'sig-urbanisme.sh', ['Urbanisme', 'Services techniques']],
            ['Catalogue médiathèque', 'Prêts et réservations', 'catalogue-mediatheque.sh', ['Culture']],
            ['Outils d\'administration', 'Supervision et prise en main à distance', 'outils-admin.sh', ['Informatique']],
        ] as [$nom, $description, $script, $groupes]) {
            $a = (new Applications())->setNom($nom)->setDescriptions($description)->setScripts($script);
            foreach ($groupes as $g) {
                $a->addIdService($services[$g]);
            }
            $this->em->persist($applications[$nom] = $a);
        }
        $ua = (new UtilisateursApplications())->setUtilisateur($utilisateurs[self::LOGIN_EXEMPLE])->addApplication($applications['SIG urbanisme']);
        $this->em->persist($ua);
        $n['applications'] = count($applications);

        $bureauConfs = [];
        foreach ([
            ['Fond d\'écran Val de Brume', 'fond-ecran.sh', array_keys(self::SERVICES)],
            ['Lanceurs de la médiathèque', 'lanceurs-mediatheque.sh', ['Culture']],
            ['Raccourcis métier finances', 'raccourcis-finances.sh', ['Finances']],
        ] as [$nom, $script, $groupes]) {
            $d = (new DesktopConf())->setName($nom)->setScript($script)->setOs($os['Ubuntu_Noble_24.04']);
            foreach ($groupes as $g) {
                $d->addGroupe($services[$g]);
            }
            $this->em->persist($bureauConfs[] = $d);
        }
        $ud = (new UtilisateursDesktop())->setUtilisateur($utilisateurs[self::LOGIN_EXEMPLE])->addDesktopConf($bureauConfs[2]);
        $this->em->persist($ud);
        $n['reglages_bureau'] = count($bureauConfs);

        $tse1 = (new ServeursTSE())->setNomServeur('TSE-METIER01')->setIPServeur('10.20.0.30')->addGroupe($services['Finances'])->addGroupe($services['Ressources humaines']);
        $tse2 = (new ServeursTSE())->setNomServeur('TSE-METIER02')->setIPServeur('10.20.0.31')->addGroupe($services['Urbanisme']);
        $this->em->persist($tse1);
        $this->em->persist($tse2);
        $ut = (new UtilisateursTse())->setUtilisateurs($utilisateurs[self::LOGIN_EXEMPLE])->addTse($tse2);
        $this->em->persist($ut);
        $n['serveurs_tse'] = 2;

        // --- VPN, tokens ---
        $nomades = array_merge(array_slice($parService['Direction'], 0, 3), array_slice($parService['Informatique'], 0, 4), array_slice($parService['Services techniques'], 0, 5));
        foreach ($nomades as $i => $u) {
            $v = (new Vpn())->setIdUtilisateurs($u)->setAccesVPN(true)->setAccesProxy($i % 2 === 0)
                ->setWGPC($i < 7)->setWGGSM($i >= 7)->setCommentaires($i >= 7 ? 'Tablette de terrain' : 'Ordinateur portable')
                ->setRevDate(\DateTime::createFromImmutable($maintenant->modify('+' . (90 + 30 * $i) . ' days')));
            if ($i < 7) {
                $v->setDateCreationWGPC(\DateTime::createFromImmutable($maintenant->modify('-' . (40 + $i) . ' days')));
                $u->setIPWGPC(sprintf('10.99.1.%d', 10 + $i));
            } else {
                $v->setDateCreationWGGSM(\DateTime::createFromImmutable($maintenant->modify('-' . (20 + $i) . ' days')));
                $u->setIPWGGSM(sprintf('10.99.2.%d', 10 + $i));
            }
            $this->em->persist($v);
        }
        $n['vpn'] = count($nomades);

        $porteurs = array_merge($parService['Direction'], array_slice($parService['Finances'], 0, 3));
        foreach ($porteurs as $i => $u) {
            $t = (new Token())->setModel($i % 2 ? 'Clé FIDO2 NFC' : 'Clé FIDO2 USB-C')->setNumSerie(sprintf('%08d', 31000000 + 137 * $i))
                ->setU2f('-')->setLuks('-')->setLost($i === 7)
                ->setCeatedAt(\DateTime::createFromImmutable($maintenant->modify('-' . (100 + 10 * $i) . ' days')))
                ->setExpireAt(\DateTime::createFromImmutable($maintenant->modify('+' . (700 - 30 * $i) . ' days')));
            if ($i === 7) {
                $t->setLostdate(\DateTime::createFromImmutable($maintenant->modify('-12 days')));
            }
            $this->em->persist($t);
            $this->em->persist((new UtilisateursToken())->setUtilisateur($u)->addToken($t));
        }
        $n['tokens'] = count($porteurs);

        // --- Certificats et clés SSH (fictifs : aucun fichier ni clé utilisable) ---
        $this->em->persist((new Certificate())->setNom('Autorité de certification Val de Brume')->setFichier('demo-ac-val-de-brume.crt')
            ->setDatecreation(\DateTime::createFromImmutable($maintenant->modify('-400 days')))->setDateexpiration(\DateTime::createFromImmutable($maintenant->modify('+3250 days'))));
        $this->em->persist((new Certificate())->setNom('Proxy filtrant')->setFichier('demo-proxy.crt')
            ->setDatecreation(\DateTime::createFromImmutable($maintenant->modify('-300 days')))->setDateexpiration(\DateTime::createFromImmutable($maintenant->modify('+65 days'))));
        foreach (['Équipe informatique' => 'equipe-info', 'Supervision' => 'supervision'] as $nom => $id) {
            $this->em->persist((new Sshkey())->setName($nom)->setPubkey('ssh-ed25519 ' . base64_encode(hash('sha256', "demo-$id", true) . "\0demo") . " demo-$id@val-de-brume.invalid"));
        }
        $n['certificats'] = 2;
        $n['cles_ssh'] = 2;

        // --- Droits Cerebro : deux groupes types ---
        $droitsTech = [];
        $droitsAccueil = [];
        foreach (\App\Security\Outils::cles() as $cle) {
            $rubrique = explode('.', $cle)[0];
            if (!in_array($rubrique, ['acces', 'import'], true) && $cle !== 'global.statut') {
                $droitsTech[$cle] = in_array($rubrique, ['debs', 'certificats'], true) ? \App\Security\Outils::LECTURE : \App\Security\Outils::MODIFICATION;
            }
            if (in_array($cle, ['global.utilisateurs', 'global.ordinateurs', 'imprimantes.attribution', 'imprimantes.gestion'], true)) {
                $droitsAccueil[$cle] = \App\Security\Outils::LECTURE;
            }
        }
        foreach ([['Techniciens', 'Gestion quotidienne du parc', $droitsTech], ['Accueil', 'Consultation des postes et imprimantes', $droitsAccueil]] as [$nom, $description, $droits]) {
            if (!$this->em->getRepository(GroupeAcces::class)->findOneBy(['nom' => $nom])) {
                $this->em->persist((new GroupeAcces())->setNom($nom)->setDescription($description)->setDroits($droits));
            }
        }

        // --- Journal d'utilisation ---
        $actions = [
            ['Ajout', 'Utilisateurs', 'Création de l\'utilisateur %s'],
            ['Modification', 'Ordinateurs', 'Affectation du poste %s'],
            ['Modification', 'Partages', 'Attribution du partage commun à %s'],
            ['Ajout', 'Imprimantes', 'Ajout de l\'imprimante %s'],
            ['Modification', 'VPN', 'Renouvellement de l\'accès VPN de %s'],
        ];
        $loginsListe = array_keys($utilisateurs);
        $nomsPostes = array_keys($postes);
        for ($i = 0; $i < 30; $i++) {
            [$action, $module, $modele] = $actions[$i % count($actions)];
            $objet = $module === 'Ordinateurs' ? $nomsPostes[$i % count($nomsPostes)] : ($module === 'Imprimantes' ? $imprimantes[$i % 12]->getName() : $loginsListe[($i * 5) % count($loginsListe)]);
            $log = new Log($i % 4 === 0 ? 'admin' : 'technicien.demo', $action, $module, sprintf($modele, $objet));
            $log->setDate($maintenant->modify('-' . ($i * 7 + mt_rand(0, 6)) . ' hours'));
            $this->em->persist($log);
        }
        $n['journal'] = 30;

        $this->em->flush();

        // --- Contacts des postes par heure (graphique de l'accueil), 7 derniers jours ---
        $connexion = $this->em->getConnection();
        for ($j = 6; $j >= 0; $j--) {
            $jour = $maintenant->modify("-$j days");
            $weekEnd = (int) $jour->format('N') >= 6;
            for ($h = 0; $h < 24; $h++) {
                if ($j === 0 && $h > (int) $maintenant->format('G')) {
                    break;
                }
                $base = ($h >= 8 && $h <= 18) ? ($weekEnd ? 4 : 30) : 2;
                $connexion->executeStatement(
                    'INSERT INTO contact_horaire (jour, heure, nb) VALUES (:jour, :heure, :nb) ON DUPLICATE KEY UPDATE nb = :nb',
                    ['jour' => $jour->format('Y-m-d'), 'heure' => $h, 'nb' => $base + mt_rand(0, $base)]
                );
            }
        }

        return $n;
    }

    private function etatDepot(string $libelle, string $action, ?OS $os, \DateTimeImmutable $date, bool $aReconstruire = false): GestionsRep
    {
        return (new GestionsRep())->setRepo($libelle)->setAction($action)->setStatus(true)->setMaj($aReconstruire)
            ->setSystem($os)->setDate(\DateTime::createFromImmutable($date));
    }

    /** Identifiant « pnom » unique, sans accents / Unique "fsurname" login, without accents */
    private function login(string $prenom, string $nom, array $pris): string
    {
        $base = strtolower($this->sansAccents(mb_substr($prenom, 0, 1) . $nom));
        $base = preg_replace('/[^a-z]/', '', $base);
        $login = $base;
        for ($i = 2; isset($pris[$login]) || $login === self::LOGIN_EXEMPLE; $i++) {
            $login = $base . $i;
        }

        return $login;
    }

    private function slug(string $texte): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($this->sansAccents($texte))), '-');
    }

    private function sansAccents(string $texte): string
    {
        return strtr($texte, ['é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'É' => 'E', 'à' => 'a', 'â' => 'a', 'î' => 'i', 'ï' => 'i',
            'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'Ç' => 'C', 'ë' => 'e', "'" => '']);
    }
}
