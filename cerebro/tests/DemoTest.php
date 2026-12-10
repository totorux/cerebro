<?php

namespace App\Tests;

use App\Entity\Compte;
use App\Service\DonneesDemo;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Routing\RouterInterface;

/**
 * Tests sur les données de démonstration (commande cerebro:demo, collectivité fictive « Val de Brume ») :
 * chargées automatiquement si la base de test est vide.
 *  - toutes les pages GET, avec des paramètres qui existent (utilisateur, poste, site, OS...) : aucune erreur 500 ;
 *  - API des postes (/visu) : ressources héritées des groupes, sauf celles du groupe EnAttente (attribution explicite seule).
 *
 * Lancement : DATABASE_URL=mysql://... bin/phpunit tests/DemoTest.php (base MariaDB de test vide ou déjà en démo)
 *
 * EN: tests on the demo data (loaded automatically into an empty test database): every GET page with existing
 *     parameters, and the computers API (/visu) with the EnAttente non-inheritance rule.
 */
class DemoTest extends WebTestCase
{
    private const EXCLUES = [
        'app_logout', 'app_debsmultirem_clear', 'gestions_rep_management', 'import', 'set_depotsite_status',
        'set_deb_status', 'set_repo_status', 'vpn_proxy', 'app_debs_clean_preview', 'pc_upgrade', 'changer_langue',
        // envoient des fichiers ou pilotent des scripts système
        'app_upload_debs',
    ];
    /** Anomalies antérieures connues (voir SmokeTest) / Known earlier anomalies */
    private const CONNUES = ['vpn_edit', 'app_log_new'];
    /** Paramètres d'URL tirés des données de démonstration / URL parameters from the demo data */
    private const PARAMS = [
        'id' => '2', 'idutil' => '2', 'Login' => DonneesDemo::LOGIN_EXEMPLE, 'nompc' => DonneesDemo::POSTE_EXEMPLE, 'modele' => '1',
        'action' => 'update_testing_custom', 'system' => 'Ubuntu_Noble_24.04', 'key_serial' => '31000000', 'u2f_key' => '-', 'luk_key' => '-',
        'IniSite' => 'PORT', 'StatusID' => '7', 'repotype' => 'stable', 'InventoryNumber' => 'IMP-0001',
        'token' => 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', 'name' => 'cerebro-polices', 'verion' => '2.0.1', 'repstatus' => '1', 'type' => 'qr',
    ];

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $demo = static::getContainer()->get(DonneesDemo::class);
        $em = static::getContainer()->get(EntityManagerInterface::class);
        if ($demo->baseVide()) {
            $demo->charger();
        } elseif (!$em->getRepository(\App\Entity\Utilisateurs::class)->findOneBy(['Login' => DonneesDemo::LOGIN_EXEMPLE])) {
            $this->markTestSkipped('Base de test déjà remplie par d\'autres données que la démonstration.');
        }
    }

    public function testToutesLesPagesAvecLaDemo(): void
    {
        $this->client->catchExceptions(true);
        $this->client->loginUser($this->superAdmin());
        $router = static::getContainer()->get(RouterInterface::class);
        $erreurs = [];
        $resultats = [];
        foreach ($router->getRouteCollection()->all() as $nom => $route) {
            $methodes = $route->getMethods();
            if (str_starts_with($nom, '_') || in_array($nom, self::EXCLUES, true) || ($methodes !== [] && !in_array('GET', $methodes, true))) {
                continue;
            }
            $params = [];
            foreach ($route->compile()->getPathVariables() as $var) {
                $params[$var] = self::PARAMS[$var] ?? '1';
            }
            $url = $router->generate($nom, $params);
            $this->client->request('GET', $url);
            $code = $this->client->getResponse()->getStatusCode();
            $resultats[] = sprintf('%3d %s %s', $code, $nom, $url);
            if ($code >= 500 && !in_array($nom, self::CONNUES, true)) {
                preg_match('/<title>(.*?)<\/title>/s', (string) $this->client->getResponse()->getContent(), $m);
                $erreurs[] = sprintf('%s %s -> %d : %s', $nom, $url, $code, trim(html_entity_decode($m[1] ?? '')));
            }
        }
        file_put_contents(dirname(__DIR__) . '/var/demo-results.txt', implode("\n", $resultats) . "\n");
        $this->assertSame([], $erreurs, implode("\n", $erreurs));
    }

    public function testPartagesEtGroupeEnAttente(): void
    {
        // Partages du groupe (Direction) + attributions explicites (commun)
        $sortie = $this->visu('/visu/part/' . DonneesDemo::LOGIN_EXEMPLE);
        $this->assertStringContainsString('%#%direction%#%', $sortie);
        $this->assertStringContainsString('%#%commun%#%', $sortie);
        $this->assertStringNotContainsString('transfert-arrivees', $sortie);

        // Groupe EnAttente : son partage n'est servi qu'à l'utilisateur qui l'a reçu explicitement
        $this->assertStringContainsString('transfert-arrivees', $this->visu('/visu/part/' . DonneesDemo::LOGIN_EN_ATTENTE));
        $this->assertStringNotContainsString('transfert-arrivees', $this->visu('/visu/part/nouveau.agent2'));
        $this->assertStringNotContainsString('transfert-arrivees', $this->visu('/visu/user_all/nouveau.agent2'));
    }

    public function testImprimantesDuPoste(): void
    {
        // Poste des finances : imprimantes publiées de son bureau (SIEGE_ETAGE1)
        $sortie = $this->visu('/visu/imp/' . DonneesDemo::POSTE_EXEMPLE);
        $this->assertStringContainsString('IMP_SIEGE_ETAGE1_01', $sortie);
        $this->assertStringNotContainsString('IMP_SIEGE_RDC', $sortie);
        // Poste en attente (bureau ENATTENTE) : aucune imprimante héritée
        $this->assertStringNotContainsString('IMP_', $this->visu('/visu/imp/VB-NEUF-01'));
        // Poste inconnu (installation neuve, poste pas encore importé) : pas d'erreur
        $this->visu('/visu/imp/POSTE-INCONNU');
        $this->visu('/visu/lock/POSTE-INCONNU');
        $this->visu('/visu/computerinfo/POSTE-INCONNU/stable');
        $this->assertStringContainsString('ENDHASH', $this->visu('/visu/pc_all/POSTE-INCONNU'));
        // Poste connu : configuration complète (imprimantes de son bureau)
        $this->assertStringContainsString('IMP_SIEGE_ETAGE1_01', $this->visu('/visu/pc_all/' . DonneesDemo::POSTE_EXEMPLE));
    }

    private function visu(string $url): string
    {
        $this->client->request('GET', $url);
        $this->assertSame(200, $this->client->getResponse()->getStatusCode(), $url);

        return (string) $this->client->getResponse()->getContent();
    }

    private function superAdmin(): Compte
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $compte = $em->getRepository(Compte::class)->findOneBy(['identifiant' => 'demo-admin']);
        if ($compte === null) {
            $compte = (new Compte())->setIdentifiant('demo-admin')->setSource(Compte::SOURCE_LOCAL)->setSuperAdmin(true);
            $em->persist($compte);
            $em->flush();
        }

        return $compte;
    }
}
