<?php

namespace App\Tests;

use App\Entity\Compte;
use App\Entity\GroupeAcces;
use App\Security\Outils;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Comptes Cerebro : modes de connexion (ldap, local, mixte), droits par outil, menu, garde-fous.
 *
 * Les tests du mode ldap demandent un annuaire de test (variables EXTERNAL_AUTH_LDAP_* et
 * ACCES_TEST_AD_LOGIN / ACCES_TEST_AD_PASSWORD) ; ils sont ignorés sinon.
 */
class AccesTest extends WebTestCase
{
    private const MDP = 'MotDePasseTest-2026';

    protected function tearDown(): void
    {
        parent::tearDown();
        unset($_SERVER['CEREBRO_AUTH_MODE'], $_ENV['CEREBRO_AUTH_MODE'], $_SERVER['CEREBRO_PASSWORD_MIN_LENGTH'], $_ENV['CEREBRO_PASSWORD_MIN_LENGTH']);
    }

    private function client(string $mode): KernelBrowser
    {
        static::ensureKernelShutdown();
        $_SERVER['CEREBRO_AUTH_MODE'] = $_ENV['CEREBRO_AUTH_MODE'] = $mode;

        return static::createClient();
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    /** Compte local de test (recréé à chaque fois), dans les groupes donnés. */
    private function compteLocal(string $identifiant, array $groupes = [], bool $superAdmin = false, bool $actif = true): Compte
    {
        $em = $this->em();
        if ($ancien = $em->getRepository(Compte::class)->findOneBy(['identifiant' => $identifiant])) {
            $em->remove($ancien);
            $em->flush();
        }
        $compte = (new Compte())->setIdentifiant($identifiant)->setSource(Compte::SOURCE_LOCAL)->setSuperAdmin($superAdmin)->setActif($actif);
        $compte->setMotDePasse(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($compte, self::MDP));
        foreach ($groupes as $groupe) {
            $compte->addGroupe($groupe);
        }
        $em->persist($compte);
        $em->flush();

        return $compte;
    }

    private function groupe(string $nom, array $droits, bool $defautAd = false): GroupeAcces
    {
        $em = $this->em();
        $groupe = $em->getRepository(GroupeAcces::class)->findOneBy(['nom' => $nom]) ?? new GroupeAcces();
        $groupe->setNom($nom)->setDroits($droits)->setDefautAd($defautAd);
        $em->persist($groupe);
        $em->flush();

        return $groupe;
    }

    private function connexion(KernelBrowser $client, string $identifiant, string $motDePasse): void
    {
        $crawler = $client->request('GET', '/login');
        $form = $crawler->selectButton('Connexion')->form(['_username' => $identifiant, '_password' => $motDePasse]);
        $client->submit($form);
    }

    private function estConnecte(KernelBrowser $client): bool
    {
        $client->request('GET', '/');

        return $client->getResponse()->getStatusCode() === 200;
    }

    public function testModeLocal(): void
    {
        $client = $this->client('local');
        $this->compteLocal('t-local', [], true);
        $this->connexion($client, 'T-Local', self::MDP); // identifiant insensible à la casse
        $this->assertTrue($this->estConnecte($client), 'compte local en mode local');

        $client = $this->client('local');
        $this->connexion($client, 't-local', 'mauvais mot de passe');
        $this->assertFalse($this->estConnecte($client), 'mauvais mot de passe refusé');

        $client = $this->client('local');
        $this->compteLocal('t-inactif', [], false, false);
        $this->connexion($client, 't-inactif', self::MDP);
        $this->assertFalse($this->estConnecte($client), 'compte désactivé refusé');
        $client->request('GET', '/login');
        $this->assertStringContainsString('désactivé', $client->getResponse()->getContent());
    }

    public function testModeLdapRefuseLesComptesLocaux(): void
    {
        $client = $this->client('ldap');
        $this->compteLocal('t-local', [], true);
        $this->connexion($client, 't-local', self::MDP);
        $this->assertFalse($this->estConnecte($client), 'compte local refusé en mode ldap');
    }

    public function testModesLdapEtMixteAvecAnnuaire(): void
    {
        $login = getenv('ACCES_TEST_AD_LOGIN') ?: ($_SERVER['ACCES_TEST_AD_LOGIN'] ?? '');
        $mdp = getenv('ACCES_TEST_AD_PASSWORD') ?: ($_SERVER['ACCES_TEST_AD_PASSWORD'] ?? '');
        if ($login === '' || $mdp === '') {
            $this->markTestSkipped('Annuaire de test non configuré (ACCES_TEST_AD_LOGIN / ACCES_TEST_AD_PASSWORD).');
        }

        // Première connexion AD : compte créé, placé dans les groupes « défaut AD »
        $client = $this->client('ldap');
        $em = $this->em();
        if ($ancien = $em->getRepository(Compte::class)->findOneBy(['identifiant' => strtolower($login)])) {
            $em->remove($ancien);
            $em->flush();
        }
        $defaut = $this->groupe('T défaut AD', ['vpn.gestion' => Outils::LECTURE], true);
        $this->connexion($client, $login, $mdp);
        $this->assertTrue($this->estConnecte($client), 'compte AD en mode ldap');
        $compte = $this->em()->getRepository(Compte::class)->findOneBy(['identifiant' => strtolower($login)]);
        $this->assertNotNull($compte, 'compte AD créé à la première connexion');
        $this->assertSame(Compte::SOURCE_AD, $compte->getSource());
        $this->assertContains('T défaut AD', $compte->getGroupes()->map(fn ($g) => $g->getNom())->toArray());
        $this->assertNotNull($compte->getDerniereConnexion());

        $client = $this->client('ldap');
        $this->connexion($client, $login, 'mauvais mot de passe');
        $this->assertFalse($this->estConnecte($client), 'mauvais mot de passe AD refusé');

        $client = $this->client('ldap');
        $this->connexion($client, $login, '');
        $this->assertFalse($this->estConnecte($client), 'mot de passe vide refusé (pas de connexion anonyme)');

        // Mode mixte : compte local et compte AD
        $client = $this->client('mixte');
        $this->compteLocal('t-local', [], true);
        $this->connexion($client, 't-local', self::MDP);
        $this->assertTrue($this->estConnecte($client), 'compte local en mode mixte');
        $client = $this->client('mixte');
        $this->connexion($client, $login, $mdp);
        $this->assertTrue($this->estConnecte($client), 'compte AD en mode mixte');

        // Mode local : compte AD refusé
        $client = $this->client('local');
        $this->connexion($client, $login, $mdp);
        $this->assertFalse($this->estConnecte($client), 'compte AD refusé en mode local');

        $this->em()->remove($this->em()->getRepository(GroupeAcces::class)->find($defaut->getId()));
        $this->em()->flush();
    }

    public function testDroitsParOutil(): void
    {
        $client = $this->client('local');
        $groupe = $this->groupe('T lecture VPN', ['vpn.gestion' => Outils::LECTURE, 'imprimantes.gestion' => Outils::MODIFICATION]);
        $compte = $this->compteLocal('t-lecteur', [$groupe]);
        $client->loginUser($compte);

        $client->request('GET', '/admin/vpn/');
        $this->assertResponseStatusCodeSame(200, 'consultation VPN');
        $client->request('GET', '/admin/vpn/new');
        $this->assertResponseStatusCodeSame(403, 'formulaire VPN sans droit de modification');
        $client->request('POST', '/admin/vpn/1/maj_vpn');
        $this->assertResponseStatusCodeSame(403, 'action POST VPN sans droit de modification');
        $client->request('GET', '/admin/printer/new');
        $this->assertResponseStatusCodeSame(200, 'modification Imprimantes › Gestions');
        $client->request('GET', '/admin/imprimantes-modeles/');
        $this->assertResponseStatusCodeSame(403, 'autre page de la même rubrique sans droit');
        $client->request('GET', '/admin/imprimantes-pilotes/');
        $this->assertResponseStatusCodeSame(403, 'les pilotes suivent la page Modèles');
        $client->request('GET', '/admin/token/');
        $this->assertResponseStatusCodeSame(403, 'tokens sans aucun droit');
        $this->assertStringContainsString('Accès refusé', $client->getResponse()->getContent());
        $client->request('GET', '/admin/acces/comptes/');
        $this->assertResponseStatusCodeSame(403, 'gestion des comptes sans droit');

        // Menu : tableau de bord, puis seulement Imprimantes et VPN (sections réduites à une page : liens directs)
        $crawler = $client->request('GET', '/');
        $this->assertResponseIsSuccessful();
        $menu = $crawler->filter('.sidebar-menu > li > a p')->each(fn ($n) => trim(preg_replace('/\s+/', ' ', $n->text())));
        $this->assertSame(['Tableau de bord', 'Imprimantes', 'VPN'], $menu);
        // Titres de blocs : seulement ceux qui ont un élément visible
        $blocs = $crawler->filter('.sidebar-menu > li.nav-header')->each(fn ($n) => trim($n->text()));
        $this->assertSame(['Ressources attribuées', 'Accès et sécurité'], $blocs);
        // Seule la page autorisée de la rubrique Imprimantes : lien direct vers la liste des imprimantes
        $this->assertCount(1, $crawler->filter('.sidebar-menu a[href="/admin/printer/"]'));
        $this->assertCount(0, $crawler->filter('.sidebar-menu .nav-treeview'));
        // Droits transmis au navigateur pour masquer les boutons
        $this->assertStringContainsString('"vpn.gestion":"lecture"', $client->getResponse()->getContent());
        // Clé de rubrique : au moins une page
        $this->assertTrue($compte->peutModifier('imprimantes'));
        $this->assertFalse($compte->peutConsulter('tokens'));
        $this->assertStringNotContainsString('aucun droit dans Cerebro', $client->getResponse()->getContent());
    }

    public function testCompteSansDroit(): void
    {
        $client = $this->client('local');
        $client->loginUser($this->compteLocal('t-sans-droit'));
        $crawler = $client->request('GET', '/');
        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('aucun droit dans Cerebro', $client->getResponse()->getContent());
        // Menu : seulement le tableau de bord (aucun bloc titré)
        $this->assertSame(['Tableau de bord'], $crawler->filter('.sidebar-menu > li')->each(fn ($n) => trim($n->text())));
        $this->assertCount(0, $crawler->filter('a[href="/admin/import"]'), 'bouton Import AD masqué');
    }

    public function testGestionDesGroupesEtGardeFous(): void
    {
        $client = $this->client('local');
        $admin = $this->compteLocal('t-admin', [], true);
        $client->loginUser($admin);

        // Création d'un groupe avec la matrice des droits
        $crawler = $client->request('GET', '/admin/acces/groupes/new');
        $this->assertResponseIsSuccessful();
        $nom = 'T groupe ' . uniqid();
        $form = $crawler->selectButton('Enregistrer')->form([
            'groupe_acces[nom]' => $nom,
            'groupe_acces[droit_vpn__gestion]' => 'modification',
            'groupe_acces[droit_global__journal]' => 'lecture',
        ]);
        $client->submit($form);
        $this->assertResponseRedirects('/admin/acces/groupes/');
        $groupe = $this->em()->getRepository(GroupeAcces::class)->findOneBy(['nom' => $nom]);
        $this->assertSame(['vpn.gestion' => 'modification', 'global.journal' => 'lecture'], $groupe->getDroits());
        $client->request('GET', '/admin/acces/groupes/');
        $this->assertResponseIsSuccessful();

        // Création d'un compte local depuis l'interface
        $crawler = $client->request('GET', '/admin/acces/comptes/new');
        $form = $crawler->selectButton('Enregistrer')->form([
            'compte[identifiant]' => 'T-Cree',
            'compte[source]' => 'local',
            'compte[actif]' => true,
            'compte[nouveauMotDePasse][first]' => self::MDP,
            'compte[nouveauMotDePasse][second]' => self::MDP,
        ]);
        $form['compte[groupes]'][0]->tick();
        if ($ancien = $this->em()->getRepository(Compte::class)->findOneBy(['identifiant' => 't-cree'])) {
            $this->em()->remove($ancien);
            $this->em()->flush();
        }
        $client->submit($form);
        $this->assertResponseRedirects('/admin/acces/comptes/');
        $cree = $this->em()->getRepository(Compte::class)->findOneBy(['identifiant' => 't-cree']);
        $this->assertNotNull($cree);
        $this->assertTrue($cree->isLocal());
        $this->assertNotSame(self::MDP, $cree->getPassword(), 'mot de passe enregistré chiffré');

        // Règles du mot de passe : 12 caractères, un chiffre, un caractère spécial
        $supprimerRegle = function (): void {
            if ($ancien = $this->em()->getRepository(Compte::class)->findOneBy(['identifiant' => 't-regle'])) {
                $this->em()->remove($ancien);
                $this->em()->flush();
            }
        };
        $supprimerRegle();
        foreach ([
            'Court-1' => 'au moins 12 caractères',
            'SansChiffre-Pas' => 'au moins un chiffre',
            'SansSpecial2026x' => 'au moins un caractère spécial',
            'Espace pas special 2026' => 'au moins un caractère spécial',
        ] as $refuse => $message) {
            $crawler = $client->request('GET', '/admin/acces/comptes/new');
            $client->submit($crawler->selectButton('Enregistrer')->form([
                'compte[identifiant]' => 't-regle', 'compte[source]' => 'local',
                'compte[nouveauMotDePasse][first]' => $refuse, 'compte[nouveauMotDePasse][second]' => $refuse,
            ]));
            $this->assertResponseStatusCodeSame(422, "« $refuse » refusé");
            $this->assertStringContainsString($message, $client->getResponse()->getContent());
        }
        $this->assertNull($this->em()->getRepository(Compte::class)->findOneBy(['identifiant' => 't-regle']));
        foreach (['Éléphant-rose2026' => 'accents et tiret', 'abcdefghij1!' => 'minimum exact'] as $accepte => $cas) {
            $supprimerRegle();
            $crawler = $client->request('GET', '/admin/acces/comptes/new');
            $client->submit($crawler->selectButton('Enregistrer')->form([
                'compte[identifiant]' => 't-regle', 'compte[source]' => 'local',
                'compte[nouveauMotDePasse][first]' => $accepte, 'compte[nouveauMotDePasse][second]' => $accepte,
            ]));
            $this->assertResponseRedirects('/admin/acces/comptes/', null, "accepté : $cas");
        }
        $supprimerRegle();

        // On ne peut pas se supprimer soi-même
        $client->request('GET', '/admin/acces/comptes/');
        $client->request('POST', '/admin/acces/comptes/' . $admin->getId() . '/delete', ['_token' => 'x']);
        $this->assertNotNull($this->em()->getRepository(Compte::class)->find($admin->getId()));

        // Un administrateur non super administrateur ne peut pas modifier un super administrateur
        $gestion = $this->groupe('T gestion comptes', ['acces.comptes' => Outils::MODIFICATION]);
        $gestionnaire = $this->compteLocal('t-gestionnaire', [$gestion]);
        $client = $this->client('local');
        $client->loginUser($gestionnaire);
        $client->request('GET', '/admin/acces/comptes/' . $admin->getId() . '/edit');
        $this->assertResponseRedirects('/admin/acces/comptes/');
        $crawler = $client->request('GET', '/admin/acces/comptes/new');
        $this->assertCount(0, $crawler->filter('input[name="compte[superAdmin]"]'), 'case super administrateur réservée');
    }

    public function testSuppressionsEtMotDePasse(): void
    {
        $client = $this->client('local');
        $admin = $this->compteLocal('t-admin', [], true);
        $groupe = $this->groupe('T à supprimer', ['vpn.gestion' => Outils::LECTURE]);
        $victime = $this->compteLocal('t-a-supprimer', [$groupe]);
        $idGroupe = $groupe->getId();
        $idVictime = $victime->getId();
        $client->loginUser($admin);

        // Suppression d'un compte (jeton lu dans la liste)
        $crawler = $client->request('GET', '/admin/acces/comptes/');
        $client->submit($crawler->filter('form[action="/admin/acces/comptes/' . $idVictime . '/delete"]')->form());
        $this->assertResponseRedirects('/admin/acces/comptes/');
        $this->assertNull($this->em()->getRepository(Compte::class)->find($idVictime), 'compte supprimé');

        // Suppression d'un groupe
        $crawler = $client->request('GET', '/admin/acces/groupes/');
        $client->submit($crawler->filter('form[action="/admin/acces/groupes/' . $idGroupe . '/delete"]')->form());
        $this->assertResponseRedirects('/admin/acces/groupes/');
        $this->assertNull($this->em()->getRepository(GroupeAcces::class)->find($idGroupe), 'groupe supprimé');

        // Changement de son propre mot de passe : règles appliquées, puis sans être déconnecté
        $crawler = $client->request('GET', '/mon-compte/mot-de-passe');
        $this->assertResponseIsSuccessful();
        $client->submit($crawler->selectButton('Enregistrer')->form([
            'mot_de_passe[actuel]' => self::MDP,
            'mot_de_passe[nouveau][first]' => 'SansSpecial2026x',
            'mot_de_passe[nouveau][second]' => 'SansSpecial2026x',
        ]));
        $this->assertResponseStatusCodeSame(422, 'nouveau mot de passe sans caractère spécial refusé');
        $crawler = $client->request('GET', '/mon-compte/mot-de-passe');
        $nouveau = 'NouveauMotDePasse-2026';
        $client->submit($crawler->selectButton('Enregistrer')->form([
            'mot_de_passe[actuel]' => self::MDP,
            'mot_de_passe[nouveau][first]' => $nouveau,
            'mot_de_passe[nouveau][second]' => $nouveau,
        ]));
        $this->assertResponseRedirects('/');
        $client->request('GET', '/admin/acces/comptes/');
        $this->assertResponseIsSuccessful('toujours connecté après le changement');

        // Les trois actions sont au journal (détail vide accepté)
        $actions = array_map(fn ($l) => $l->getAction(), $this->em()->getRepository(\App\Entity\Log::class)->findBy([], ['id' => 'DESC'], 3));
        $this->assertContains('Changement de son mot de passe', $actions);
        $this->assertContains('Suppression du groupe T à supprimer', $actions);
        $this->assertContains('Suppression du compte t-a-supprimer', $actions);
    }

    public function testLongueurMinimaleConfigurable(): void
    {
        $_SERVER['CEREBRO_PASSWORD_MIN_LENGTH'] = $_ENV['CEREBRO_PASSWORD_MIN_LENGTH'] = '16';
        $client = $this->client('local');
        $client->loginUser($this->compteLocal('t-admin', [], true));
        $crawler = $client->request('GET', '/admin/acces/comptes/new');
        $this->assertStringContainsString('16 caractères minimum', $client->getResponse()->getContent());

        $saisir = function (string $mdp) use ($client): void {
            if ($ancien = $this->em()->getRepository(Compte::class)->findOneBy(['identifiant' => 't-longueur'])) {
                $this->em()->remove($ancien);
                $this->em()->flush();
            }
            $crawler = $client->request('GET', '/admin/acces/comptes/new');
            $client->submit($crawler->selectButton('Enregistrer')->form([
                'compte[identifiant]' => 't-longueur', 'compte[source]' => 'local',
                'compte[nouveauMotDePasse][first]' => $mdp, 'compte[nouveauMotDePasse][second]' => $mdp,
            ]));
        };
        $saisir('abcdefghij1!');                 // 12 caractères : refusé avec 16
        $this->assertResponseStatusCodeSame(422);
        $this->assertStringContainsString('au moins 16 caractères', $client->getResponse()->getContent());
        $saisir('abcdefghijklmn1!');             // 16 caractères : accepté
        $this->assertResponseRedirects('/admin/acces/comptes/');

        // Valeur trop faible ramenée au plancher (8)
        $this->assertSame(8, (new \App\Security\PolitiqueMotDePasse('4'))->getLongueurMin());
        $this->assertSame(12, (new \App\Security\PolitiqueMotDePasse('douze'))->getLongueurMin());
    }

    public function testMigrationGroupeAdministrateurs(): void
    {
        // Migrations 0300 (droits par rubrique) puis 0400 (conversion par page) : toutes les pages en modification
        $this->client('local');
        $groupe = $this->em()->getRepository(GroupeAcces::class)->findOneBy(['nom' => 'Administrateurs']);
        $this->assertNotNull($groupe);
        $this->assertTrue($groupe->isDefautAd());
        $this->assertEqualsCanonicalizing(Outils::cles(), array_keys($groupe->getDroits()));
        $this->assertSame([Outils::MODIFICATION], array_values(array_unique($groupe->getDroits())));
    }

    public function testCommandeAdminInit(): void
    {
        $this->client('mixte');
        $em = $this->em();
        if ($ancien = $em->getRepository(Compte::class)->findOneBy(['identifiant' => 't-init'])) {
            $em->remove($ancien);
            $em->flush();
        }
        $application = new \Symfony\Bundle\FrameworkBundle\Console\Application(static::$kernel);
        $commande = new \Symfony\Component\Console\Tester\CommandTester($application->find('cerebro:admin:init'));

        putenv('CEREBRO_ADMIN_LOGIN=T-Init');
        putenv('CEREBRO_ADMIN_PASSWORD=court');
        $this->assertSame(1, $commande->execute([]), 'mot de passe trop court refusé');
        putenv('CEREBRO_ADMIN_PASSWORD=LongMaisSansChiffre!');
        $this->assertSame(1, $commande->execute([]), 'mot de passe sans chiffre refusé');
        $this->assertStringContainsString('au moins un chiffre', $commande->getDisplay());
        $this->assertNull($em->getRepository(Compte::class)->findOneBy(['identifiant' => 't-init']));

        putenv('CEREBRO_ADMIN_PASSWORD=' . self::MDP);
        $this->assertSame(0, $commande->execute([]));
        $this->assertStringContainsString('created (local account)', $commande->getDisplay());
        $compte = $em->getRepository(Compte::class)->findOneBy(['identifiant' => 't-init']);
        $this->assertTrue($compte->isSuperAdmin());
        $empreinte = $compte->getPassword();

        // Relancé : rien ne change, le mot de passe n'est pas écrasé
        putenv('CEREBRO_ADMIN_PASSWORD=AutreMotDePasse-2026');
        $commande->execute([]);
        $this->assertStringContainsString('already in place', $commande->getDisplay());
        $em->refresh($compte);
        $this->assertSame($empreinte, $compte->getPassword());

        // Désactivé puis rétabli ; réinitialisation du mot de passe à la demande
        $compte->setActif(false)->setSuperAdmin(false);
        $em->flush();
        putenv('CEREBRO_ADMIN_RESET_PASSWORD=1');
        $commande->execute([]);
        $em->refresh($compte);
        $this->assertTrue($compte->isActif() && $compte->isSuperAdmin());
        $this->assertNotSame($empreinte, $compte->getPassword());

        putenv('CEREBRO_ADMIN_LOGIN');
        putenv('CEREBRO_ADMIN_PASSWORD');
        putenv('CEREBRO_ADMIN_RESET_PASSWORD');
    }
}
