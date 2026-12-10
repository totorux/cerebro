<?php

namespace App\Tests;

use App\Entity\Compte;
use App\Entity\Log;
use App\Entity\Vpn;
use App\Service\ExternalDbIp;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;

/**
 * Recherche d'IP dans ExternalDB : plus de condition de mot de passe, raison de l'échec connue (et journalisée),
 * saisie manuelle proposée quand la base externe est injoignable (au lieu d'une erreur 500).
 * EN: ExternalDB IP lookup: no password condition, known (and logged) failure reason, manual entry offered
 *     when the external database is unreachable (instead of a 500 error).
 */
class ExternalDbIpTest extends WebTestCase
{
    private const TABLES = ['zp_test_users', 'zp_test_pedigree', 'zp_test_ip2', 'zp_test_specpc'];

    /** Base ExternalDB simulée dans la base de test (tables zp_test_*) / ExternalDB simulated in the test database */
    private function externalDbSimule(): ExternalDbIp
    {
        static::bootKernel();
        /** @var Connection $c */
        $c = static::getContainer()->get(EntityManagerInterface::class)->getConnection();
        $p = $c->getParams();
        foreach (self::TABLES as $t) {
            $c->executeStatement("DROP TABLE IF EXISTS $t");
        }
        $c->executeStatement('CREATE TABLE zp_test_users (idx INT, login_mess VARCHAR(50), pass_mess VARCHAR(50), login_win VARCHAR(50), pass_win VARCHAR(50))');
        $c->executeStatement('CREATE TABLE zp_test_pedigree (user INT, ip VARCHAR(20), num_int VARCHAR(20))');
        $c->executeStatement('CREATE TABLE zp_test_ip2 (ip VARCHAR(20), ip_bis VARCHAR(20))');
        $c->executeStatement('CREATE TABLE zp_test_specpc (num_int VARCHAR(20), os VARCHAR(20))');
        // sanspass : connu par login_win seulement, sans mot de passe (bloqué avant) ; principal : IP principale ; vide : aucune IP
        $c->executeStatement("INSERT INTO zp_test_users VALUES (1, NULL, NULL, 'sanspass', ''), (2, 'principal', 'x', NULL, NULL), (3, 'vide', 'x', NULL, NULL)");
        $c->executeStatement("INSERT INTO zp_test_pedigree VALUES (1, '192.168.1.10', 'P1'), (2, '10.66.80.7', 'P2'), (3, '192.168.1.30', 'P3')");
        $c->executeStatement("INSERT INTO zp_test_ip2 VALUES ('192.168.1.10', '10.66.80.42')");
        $c->executeStatement("INSERT INTO zp_test_specpc VALUES ('P1', 'UBUNTU'), ('P2', 'WINDOWS')");

        return new ExternalDbIp(new ParameterBag([
            'external_db_host' => ($p['host'] ?? '127.0.0.1') . (isset($p['port']) ? ';port=' . $p['port'] : ''),
            'external_db_name' => $p['dbname'] ?? '',
            'external_db_user' => $p['user'] ?? '',
            'external_db_password' => $p['password'] ?? '',
            'external_db_charset' => 'utf8mb4',
            'external_sql_user_by_login_mess' => 'SELECT pass_mess FROM zp_test_users WHERE login_mess = :login',
            'external_sql_user_by_login_win' => 'SELECT pass_win FROM zp_test_users WHERE login_win = :login',
            'external_sql_idx_by_login_mess' => 'SELECT login_mess, idx FROM zp_test_users WHERE login_mess = :login',
            'external_sql_idx_by_login_win' => 'SELECT login_win, idx FROM zp_test_users WHERE login_win = :login',
            'external_sql_ip' => 'SELECT zp_test_ip2.ip_bis, zp_test_pedigree.num_int FROM zp_test_ip2, zp_test_pedigree WHERE zp_test_pedigree.user = :userIdx AND zp_test_ip2.ip = zp_test_pedigree.ip AND zp_test_ip2.ip_bis LIKE :ipPattern',
            'external_sql_ip_fallback' => 'SELECT zp_test_pedigree.ip AS ip_bis, zp_test_pedigree.num_int FROM zp_test_pedigree WHERE zp_test_pedigree.user = :userIdx AND zp_test_pedigree.ip LIKE :ipPattern',
            'external_sql_os' => 'SELECT os FROM zp_test_specpc WHERE num_int = :numInt',
        ]));
    }

    private const PLAGES = ['EXTERNAL_OVPN_IP' => '10.66.77.%', 'EXTERNAL_WGGSM_IP' => '10.66.79.%', 'EXTERNAL_WGPC_IP' => '10.66.80.%'];

    protected function tearDown(): void
    {
        foreach (array_keys(self::PLAGES) as $v) {
            unset($_ENV[$v], $_SERVER[$v]);
        }
        if (static::$booted) {
            $c = static::getContainer()->get(EntityManagerInterface::class)->getConnection();
            foreach (self::TABLES as $t) {
                $c->executeStatement("DROP TABLE IF EXISTS $t");
            }
        }
        parent::tearDown();
    }

    public function testRaisonsEtIpSansMotDePasse(): void
    {
        $z = $this->externalDbSimule();

        // Sans mot de passe : l'IP est trouvée quand même (IP secondaire, OS du poste)
        // EN: without password: the IP is found anyway (secondary IP, computer OS)
        $this->assertNull($z->motDePasse('sanspass')['mdp']);
        $r = $z->rechercherIp('sanspass', '10.66.80.%');
        $this->assertSame(['10.66.80.42', 'UBUNTU', null], [$r['ip'], $r['os'], $r['raison']]);

        // Repli sur l'IP principale / Fallback to the main IP
        $r = $z->rechercherIp('principal', '10.66.80.%');
        $this->assertSame(['10.66.80.7', 'WINDOWS'], [$r['ip'], $r['os']]);
        $this->assertSame('x', $z->motDePasse('principal')['mdp']);

        $this->assertSame(ExternalDbIp::AUCUNE_IP, $z->rechercherIp('vide', '10.66.80.%')['raison']);
        $this->assertSame(ExternalDbIp::LOGIN_ABSENT, $z->rechercherIp('inconnu', '10.66.80.%')['raison']);
        $this->assertSame(ExternalDbIp::LOGIN_ABSENT, $z->motDePasse('inconnu')['raison']);
        $this->assertSame(ExternalDbIp::MOTIF_VIDE, $z->rechercherIp('principal', '')['raison']);
    }

    public function testBaseInjoignable(): void
    {
        $base = ['external_db_name' => 'x', 'external_db_user' => 'x', 'external_db_password' => 'secret-zen', 'external_db_charset' => 'utf8'];
        $z = new ExternalDbIp(new ParameterBag($base + ['external_db_host' => '']));
        $this->assertSame(ExternalDbIp::INJOIGNABLE, $z->rechercherIp('a', '10.%')['raison']);
        $this->assertSame(ExternalDbIp::INJOIGNABLE, $z->motDePasse('a')['raison']);

        // Port fermé : échec rapide, sans exception, sans le mot de passe dans le détail
        // EN: closed port: fast failure, no exception, no password in the detail
        $z = new ExternalDbIp(new ParameterBag($base + ['external_db_host' => '127.0.0.1;port=1']));
        $r = $z->rechercherIp('a', '10.%');
        $this->assertSame(ExternalDbIp::INJOIGNABLE, $r['raison']);
        $this->assertStringNotContainsString('secret-zen', $r['detail']);
    }

    /** Base externe non configurée (env de test) : fenêtre de saisie manuelle avec la raison, et journal
     *  EN: external database not configured (test env): manual entry window with the reason, and log */
    public function testSaisieManuelleSiInjoignable(): void
    {
        // Plages renseignées, base externe non configurée / Ranges set, external database not configured
        foreach (self::PLAGES as $v => $plage) {
            $_ENV[$v] = $_SERVER[$v] = $plage;
        }
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $vpn = $em->getRepository(Vpn::class)->findOneBy([]);
        if ($vpn === null || $vpn->getIdUtilisateurs() === null) {
            $this->markTestSkipped('Aucune fiche VPN dans la base de test.');
        }
        $compte = $em->getRepository(Compte::class)->findOneBy(['identifiant' => 'test-externaldb'])
            ?? (new Compte())->setIdentifiant('test-externaldb')->setSource(Compte::SOURCE_LOCAL)->setSuperAdmin(true);
        $em->persist($compte);
        $em->flush();
        $client->loginUser($compte);

        foreach (['maj_wg_pc' => 'WireGuard PC', 'maj_wg_gsm' => 'WireGuard GSM', 'maj_vpn' => 'OpenVPN'] as $route => $libelle) {
            $client->request('POST', '/admin/vpn/' . $vpn->getId() . '/' . $route, [], [], ['HTTP_X-Requested-With' => 'XMLHttpRequest']);
            $this->assertResponseIsSuccessful($route);
            $json = json_decode((string) $client->getResponse()->getContent(), true);
            $this->assertSame('ip_manquante', $json['status'] ?? null, $route);
            $this->assertStringContainsString('injoignable', $json['message'], $route);
            $this->assertSame($route === 'maj_vpn', $json['osRequis'], $route);

            $log = $em->getRepository(Log::class)->findOneBy([], ['id' => 'DESC']);
            $this->assertStringContainsString($libelle . ' : IP non trouvée : Base ExternalDB injoignable', (string) $log->getDetails(), $route);
        }
    }
}
