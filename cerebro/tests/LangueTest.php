<?php

namespace App\Tests;

use App\Entity\Compte;
use App\Entity\GroupeAcces;
use App\Entity\Log;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Langue de l'interface : défaut (CEREBRO_LOCALE), choix sur la page de connexion,
 * langue mémorisée dans le compte, journal et messages de validation traduits.
 */
class LangueTest extends WebTestCase
{
    protected function tearDown(): void
    {
        parent::tearDown();
        unset($_SERVER['CEREBRO_LOCALE'], $_ENV['CEREBRO_LOCALE'], $_SERVER['CEREBRO_AUTH_MODE'], $_ENV['CEREBRO_AUTH_MODE']);
    }

    private function client(string $defaut = 'fr'): KernelBrowser
    {
        static::ensureKernelShutdown();
        $_SERVER['CEREBRO_LOCALE'] = $_ENV['CEREBRO_LOCALE'] = $defaut;
        $_SERVER['CEREBRO_AUTH_MODE'] = $_ENV['CEREBRO_AUTH_MODE'] = 'local';

        return static::createClient();
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    private function compte(string $identifiant, ?string $langue, bool $superAdmin = true): Compte
    {
        $em = $this->em();
        if ($ancien = $em->getRepository(Compte::class)->findOneBy(['identifiant' => $identifiant])) {
            $em->remove($ancien);
            $em->flush();
        }
        $compte = (new Compte())->setIdentifiant($identifiant)->setSource(Compte::SOURCE_LOCAL)->setSuperAdmin($superAdmin)->setLangue($langue);
        $compte->setMotDePasse(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($compte, 'MotDePasseTest-2026'));
        $em->persist($compte);
        $em->flush();

        return $compte;
    }

    public function testLangueParDefautDeLaPageDeConnexion(): void
    {
        $client = $this->client('fr');
        $client->request('GET', '/login');
        $this->assertSelectorTextContains('button', 'Connexion');
        $this->assertSelectorExists('html[lang="fr"]');

        $client = $this->client('en');
        $client->request('GET', '/login');
        $this->assertSelectorTextContains('button', 'Sign in');
        $this->assertSelectorExists('html[lang="en"]');
    }

    public function testChoixSurLaPageDeConnexionPuisDansLeCompte(): void
    {
        // Choix sur la page de connexion (session)
        $client = $this->client('fr');
        $client->request('GET', '/langue/en', [], [], ['HTTP_REFERER' => 'http://localhost/login']);
        $this->assertResponseRedirects('http://localhost/login');
        $client->request('GET', '/login');
        $this->assertSelectorTextContains('button', 'Sign in');

        // Connexion : la langue choisie est reprise, puis enregistrée dans le compte au changement
        $compte = $this->compte('t-langue', null);
        $crawler = $client->request('GET', '/login');
        $client->submit($crawler->selectButton('Sign in')->form(['_username' => 't-langue', '_password' => 'MotDePasseTest-2026']));
        $client->followRedirect();
        $this->assertSelectorTextContains('.cerebro-titre-barre h1', 'Welcome to Cerebro');

        $client->request('GET', '/langue/fr');
        $this->em()->clear();
        $this->assertSame('fr', $this->em()->getRepository(Compte::class)->find($compte->getId())->getLangue());
        $client->request('GET', '/');
        $this->assertSelectorTextContains('.cerebro-titre-barre h1', 'Bienvenue sur Cerebro');

        // Code inconnu : ignoré
        $client->request('GET', '/langue/zz');
        $client->request('GET', '/');
        $this->assertSelectorTextContains('.cerebro-titre-barre h1', 'Bienvenue sur Cerebro');
    }

    public function testInterfaceEnAnglaisPourUnCompte(): void
    {
        $client = $this->client('fr');
        $client->loginUser($this->compte('t-anglais', 'en'));

        $crawler = $client->request('GET', '/');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('html[lang="en"]');
        $this->assertSelectorTextContains('.cerebro-titre-barre h1', 'Welcome to Cerebro');
        $menu = $crawler->filter('.sidebar-menu > li > a p')->each(fn ($n) => trim(preg_replace('/\s+/', ' ', $n->text())));
        $this->assertContains('Dashboard', $menu);
        $this->assertContains('Printers', $menu);
        $this->assertContains('Cerebro', $menu);
        $this->assertContains('Fleet', $crawler->filter('.sidebar-menu > li.nav-header')->each(fn ($n) => trim($n->text())));
        $this->assertStringContainsString('window.CEREBRO_LANGUE = "en"', $client->getResponse()->getContent());

        // Tableaux : pas de fichier de traduction DataTables en anglais
        $client->request('GET', '/admin/acces/comptes/');
        $this->assertStringContainsString('window.CEREBRO_DATATABLES_I18N = null', $client->getResponse()->getContent());
        $this->assertSelectorTextContains('h3.card-title', 'Cerebro accounts');

        // Fiche d'un groupe : libellés des rubriques et des pages traduits
        $client->request('GET', '/admin/acces/groupes/new');
        $this->assertSelectorTextContains('.cerebro-droits-form', 'Models (and drivers)');
        $this->assertSelectorTextContains('label[for="groupe_acces_defautAd"]', 'Default group for new AD accounts');
    }

    public function testJournalEtValidationDansLaLangueDeLUtilisateur(): void
    {
        $client = $this->client('fr');
        $client->loginUser($this->compte('t-anglais', 'en'));

        // Message de validation en anglais
        $crawler = $client->request('GET', '/admin/acces/comptes/new');
        $client->submit($crawler->selectButton('Save')->form([
            'compte[identifiant]' => 't-court', 'compte[source]' => 'local',
            'compte[nouveauMotDePasse][first]' => 'Court-1', 'compte[nouveauMotDePasse][second]' => 'Court-1',
        ]));
        $this->assertResponseStatusCodeSame(422);
        $this->assertStringContainsString('The password must be at least 12 characters long.', $client->getResponse()->getContent());

        // Journal et message de confirmation en anglais
        $nom = 'T langue ' . uniqid();
        $crawler = $client->request('GET', '/admin/acces/groupes/new');
        $client->submit($crawler->selectButton('Save')->form(['groupe_acces[nom]' => $nom]));
        $client->followRedirect();
        $this->assertStringContainsString("Group $nom saved.", $client->getResponse()->getContent());
        // Journal enregistré en français (langue de référence), traduit à l'affichage
        $log = $this->em()->getRepository(Log::class)->findOneBy([], ['id' => 'DESC']);
        $this->assertSame("Création du groupe $nom", $log->getAction());
        $this->assertSame('Comptes Cerebro', $log->getModule());
        $this->assertSame('aucun droit', $log->getDetails());
        $client->request('GET', '/admin/log/');
        $page = $client->getResponse()->getContent();
        $this->assertStringContainsString("Creation of group $nom", $page);
        $this->assertStringContainsString('Cerebro accounts', $page);
        $this->assertStringContainsString('no rights', $page);

        // Détail au format sprintf et valeurs connues du catalogue
        static::getContainer()->get(\App\Service\ActionLogger::class)->logf('Modification', 'Gestion des postes', 'User : %s _ %s : %s : %s : %s', 'PC1', 'poste1', 'VERROUILLÉ', 'jdupont', 'Compta');
        $client->request('GET', '/admin/log/');
        $page = $client->getResponse()->getContent();
        $this->assertStringContainsString('User: PC1 _ poste1: LOCKED: jdupont: Compta', $page);
        $this->assertStringContainsString('Computer management', $page);
        $this->assertMatchesRegularExpression('#<td>Update</td>#', $page);

        $groupe = $this->em()->getRepository(GroupeAcces::class)->findOneBy(['nom' => $nom]);
        $this->em()->remove($groupe);
        $this->em()->flush();
    }
}
