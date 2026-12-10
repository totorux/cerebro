<?php

namespace App\Tests;

use App\Entity\Compte;
use App\EventSubscriber\SessionExpireeSubscriber;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Session expirée : témoin posé à la connexion, retiré à la déconnexion ; message sur la page de connexion
 * (une seule fois) et réponse JSON 401 pour les appels en arrière-plan.
 * EN: expired session: marker set at login, removed at logout; message on the login page (once), 401 JSON for XHR.
 */
class SessionExpireeTest extends WebTestCase
{
    private const MDP = 'MotDePasseTest-2026';

    public function testTemoinPoseALaConnexionEtRetireALaDeconnexion(): void
    {
        // Mode local pour ce test (connexion par formulaire) / local mode for this test
        static::ensureKernelShutdown();
        $mode = $_ENV['CEREBRO_AUTH_MODE'] ?? null;
        $_SERVER['CEREBRO_AUTH_MODE'] = $_ENV['CEREBRO_AUTH_MODE'] = 'local';
        try {
            $this->connexionDeconnexion();
        } finally {
            static::ensureKernelShutdown();
            $_SERVER['CEREBRO_AUTH_MODE'] = $_ENV['CEREBRO_AUTH_MODE'] = $mode ?? 'ldap';
        }
    }

    private function connexionDeconnexion(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $compte = $em->getRepository(Compte::class)->findOneBy(['identifiant' => 't-session'])
            ?? (new Compte())->setIdentifiant('t-session')->setSource(Compte::SOURCE_LOCAL)->setSuperAdmin(true);
        $compte->setActif(true);
        $compte->setMotDePasse(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($compte, self::MDP));
        $em->persist($compte);
        $em->flush();

        $crawler = $client->request('GET', '/login');
        $client->submit($crawler->filter('form')->form(['_username' => 't-session', '_password' => self::MDP]));
        $this->assertNotNull($client->getCookieJar()->get(SessionExpireeSubscriber::TEMOIN), 'témoin posé à la connexion');

        $client->request('GET', '/logout');
        $this->assertNull($client->getCookieJar()->get(SessionExpireeSubscriber::TEMOIN), 'témoin retiré à la déconnexion');
    }

    public function testMessageQuandLaSessionAExpire(): void
    {
        $client = static::createClient();
        // Témoin présent mais aucune session : la session a expiré / marker present, no session: expired
        $client->getCookieJar()->set(new Cookie(SessionExpireeSubscriber::TEMOIN, '1', null, '/', 'localhost'));
        $client->request('GET', '/admin/applications/');
        $this->assertResponseRedirects('/login');
        $client->followRedirect();
        $this->assertSelectorTextContains('.alert-warning', 'Votre session a expiré');
        $this->assertSelectorTextContains('.alert-warning', 'vous reviendrez sur la page demandée');
        $this->assertNull($client->getCookieJar()->get(SessionExpireeSubscriber::TEMOIN), 'message une seule fois');

        // Rechargement : plus de message / reload: no more message
        $client->request('GET', '/login');
        $this->assertSelectorNotExists('.alert-warning');
    }

    public function testFormulaireEnvoyeApresExpiration(): void
    {
        $client = static::createClient();
        $client->getCookieJar()->set(new Cookie(SessionExpireeSubscriber::TEMOIN, '1', null, '/', 'localhost'));
        $client->request('POST', '/admin/partages/1/fiche');
        $this->assertResponseRedirects('/login');
        $client->followRedirect();
        $this->assertSelectorTextContains('.alert-warning', 'n\'a pas été enregistré');
    }

    public function testSansTemoinPasDeMessage(): void
    {
        $client = static::createClient();
        $client->request('GET', '/admin/applications/');
        $this->assertResponseRedirects('/login');
        $client->followRedirect();
        $this->assertSelectorNotExists('.alert-warning');
    }

    public function testAppelEnArrierePlan(): void
    {
        $client = static::createClient();
        $client->getCookieJar()->set(new Cookie(SessionExpireeSubscriber::TEMOIN, '1', null, '/', 'localhost'));
        $client->xmlHttpRequest('POST', '/admin/applications/1/fiche', [], [], ['HTTP_ACCEPT' => 'application/json']);
        $this->assertResponseStatusCodeSame(401);
        $json = json_decode((string) $client->getResponse()->getContent(), true);
        $this->assertSame('session_expiree', $json['erreur']);
        $this->assertStringContainsString('session a expiré', $json['message']);
    }
}
