<?php

namespace App\Tests;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use App\Entity\Compte;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Routing\RouterInterface;

/**
 * Test de fumée : affiche chaque page GET (connecté en administrateur) et vérifie
 * qu'aucune ne renvoie d'erreur 500, sur une base vide ou remplie (données de démonstration : cerebro:demo, DemoTest).
 *
 * Lancement : DATABASE_URL=... bin/phpunit tests/SmokeTest.php
 */
class SmokeTest extends WebTestCase
{
    /** Routes à effet de bord (scripts, SSH, sudo, écriture) : non appelées */
    private const EXCLUES = [
        'app_logout', 'app_debsmultirem_clear', 'gestions_rep_management', 'import', 'set_depotsite_status',
        'set_deb_status', 'set_repo_status', 'vpn_proxy', 'app_debs_clean_preview', 'pc_upgrade', 'changer_langue',
    ];

    /**
     * Échecs connus, sans rapport avec la migration :
     *  - données factices : identifiants inexistants, base externe / LDAP absents dans l'environnement de test ;
     *  - anomalies déjà présentes dans la version Symfony 4.4 (voir MIGRATION.md).
     */
    private const CONNUES = [
        // base externe (inventaire) injoignable en test
        'vpn_edit',
        // données factices : service hors de la liste autorisée, pas de statut de dépôt pour la distribution
        'partages_edit', 'app_debs_delete',
        // pages /visu appelées avec des valeurs inexistantes (renvoient une erreur 500 au lieu d'un 404)
        'imp_token', 'depotsite_status', 'get_repo_status', 'app_upload_debs',
        // anomalies antérieures : template visu/mdp.html.twig absent, page « nouveau log » inutilisable
        'app_log_new',
    ];

    /** Valeurs des paramètres d'URL */
    private const PARAMS = [
        'id' => '1', 'idutil' => '1', 'Login' => 'login_1', 'nompc' => 'nom_1', 'modele' => '1',
        'action' => 'add', 'system' => '1', 'key_serial' => 'serial_1', 'u2f_key' => 'u2f_1', 'luk_key' => 'luks_1',
        'IniSite' => 'site_1', 'StatusID' => '1', 'repotype' => 'stable', 'InventoryNumber' => '1',
        'token' => 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', 'name' => 'name_1', 'verion' => '1', 'repstatus' => '1', 'type' => 'qr',
    ];

    public function testToutesLesPagesGet(): void
    {
        $client = static::createClient();
        $client->catchExceptions(true);
        $client->loginUser($this->superAdmin());

        /** @var RouterInterface $router */
        $router = static::getContainer()->get(RouterInterface::class);
        $erreurs = [];
        $resultats = [];

        foreach ($router->getRouteCollection()->all() as $nom => $route) {
            if (str_starts_with($nom, '_') || in_array($nom, self::EXCLUES, true)) {
                continue;
            }
            $methodes = $route->getMethods();
            if ($methodes !== [] && !in_array('GET', $methodes, true)) {
                continue;
            }
            $params = [];
            foreach ($route->compile()->getPathVariables() as $var) {
                $params[$var] = self::PARAMS[$var] ?? '1';
            }
            try {
                $url = $router->generate($nom, $params);
            } catch (\Throwable $e) {
                $erreurs[] = "$nom : génération d'URL impossible : " . $e->getMessage();
                continue;
            }

            $client->request('GET', $url);
            $code = $client->getResponse()->getStatusCode();
            $resultats[] = sprintf('%3d %s %s', $code, $nom, $url);
            if ($code >= 500 && !in_array($nom, self::CONNUES, true)) {
                $contenu = $client->getResponse()->getContent();
                preg_match('/<title>(.*?)<\/title>/s', (string) $contenu, $m);
                $erreurs[] = sprintf('%s %s -> %d : %s', $nom, $url, $code, trim(html_entity_decode($m[1] ?? substr((string) $contenu, 0, 300))));
            }
        }

        file_put_contents(dirname(__DIR__) . '/var/smoke-results.txt', implode("\n", $resultats) . "\n");
        $this->assertSame([], $erreurs, implode("\n", $erreurs));
    }

    /**
     * Formulaires : chaque page *_edit et *_new est soumise telle quelle (POST), puis on supprime
     * l'élément n°2 de chaque liste via son formulaire de suppression (DELETE + jeton CSRF).
     */
    public function testSoumissionDesFormulaires(): void
    {
        $client = static::createClient();
        $client->catchExceptions(true);
        $client->loginUser($this->superAdmin());
        /** @var RouterInterface $router */
        $router = static::getContainer()->get(RouterInterface::class);
        $erreurs = [];
        $resultats = [];

        foreach (['_edit', '_new', '_delete'] as $suffixe) {
            foreach ($router->getRouteCollection()->all() as $nom => $route) {
                if (!str_ends_with($nom, $suffixe) || in_array($nom, self::EXCLUES, true)) {
                    continue;
                }
                // Noyau neuf à chaque formulaire : une erreur ne doit pas fermer l'EntityManager des suivants
                static::ensureKernelShutdown();
                $client = static::createClient();
                $client->catchExceptions(true);
                $client->loginUser($this->superAdmin());
                $router = static::getContainer()->get(RouterInterface::class);
                if ($suffixe === '_delete') {
                    // Le formulaire de suppression est sur la page d'édition (ou la fiche) de l'élément 2
                    $base = substr($nom, 0, -strlen('_delete'));
                    $page = $router->getRouteCollection()->get($base . '_edit') ? $base . '_edit' : $base . '_show';
                    if (!$router->getRouteCollection()->get($page)) {
                        continue;
                    }
                    $crawler = $client->request('GET', $router->generate($page, ['id' => 2]));
                    $action = $router->generate($nom, ['id' => 2]);
                    $formulaire = $crawler->filter('form[action="' . $action . '"]');
                } else {
                    $params = [];
                    foreach ($route->compile()->getPathVariables() as $var) {
                        $params[$var] = self::PARAMS[$var] ?? '1';
                    }
                    $crawler = $client->request('GET', $router->generate($nom, $params));
                    if ($client->getResponse()->getStatusCode() >= 400) {
                        continue; // déjà signalé par le test des pages GET
                    }
                    $formulaire = $crawler->filter('form[name]');
                }
                if ($formulaire->count() === 0) {
                    $resultats[] = "--- $nom : pas de formulaire";
                    continue;
                }
                try {
                    $client->submit($formulaire->first()->form());
                } catch (\Throwable $e) {
                    $erreurs[] = "$nom : soumission impossible : " . $e->getMessage();
                    continue;
                }
                $code = $client->getResponse()->getStatusCode();
                $resultats[] = sprintf('%3d %s', $code, $nom);
                // Formulaires « nouveau » soumis vides : erreurs de saisie attendues (déjà le cas avant),
                // seules les pages d'édition et les suppressions doivent passer sans erreur
                if ($suffixe !== '_new' && !in_array($nom, self::CONNUES, true) && ($code >= 500 || $code === 405 || $code === 403)) {
                    $contenu = (string) $client->getResponse()->getContent();
                    preg_match('/<title>(.*?)<\/title>/s', $contenu, $m);
                    $erreurs[] = sprintf('%s -> %d : %s', $nom, $code, trim(html_entity_decode($m[1] ?? '')));
                }
            }
        }

        file_put_contents(dirname(__DIR__) . '/var/smoke-forms.txt', implode("\n", $resultats) . "\n");
        $this->assertSame([], $erreurs, implode("\n", $erreurs));
    }

    /** Super administrateur de test (tous les droits), créé au besoin. */
    private function superAdmin(): Compte
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $compte = $em->getRepository(Compte::class)->findOneBy(['identifiant' => 'smoke-admin']);
        if ($compte === null) {
            $compte = (new Compte())->setIdentifiant('smoke-admin')->setSource(Compte::SOURCE_LOCAL)->setSuperAdmin(true);
            $em->persist($compte);
            $em->flush();
        }

        return $compte;
    }
}
