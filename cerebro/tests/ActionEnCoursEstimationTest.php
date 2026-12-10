<?php

namespace App\Tests;

use App\Entity\Compte;
use App\Entity\OS;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Bandeau « Action en cours » de la page des dépôts : heure de démarrage (lue dans /proc) et fin estimée d'après
 * les durées réelles des dernières exécutions (var/repo-manager/action-durations.log), ou 20 à 30 min par
 * distribution pour update_testing sans historique.
 * EN: "Action in progress" banner: start time (from /proc) and estimated end from the actual durations of the last runs.
 */
class ActionEnCoursEstimationTest extends WebTestCase
{
    private string $proc;
    private string $historique;
    private ?string $ancienHistorique = null;

    protected function setUp(): void
    {
        // Faux /proc : un repo-manager.sh update_testing démarré il y a 12 min / Fake /proc: update_testing started 12 min ago
        $this->proc = sys_get_temp_dir() . '/cerebro-proc-' . getmypid();
        @mkdir($this->proc . '/4242', 0777, true);
        $boot = time() - 1000;
        file_put_contents($this->proc . '/stat', "cpu  1 2 3\nbtime $boot\n");
        file_put_contents($this->proc . '/4242/cmdline', implode("\0", ['/bin/bash', '/var/repo/repo-manager.sh', '-c', '--cerebro_action', 'update_testing', '--distname', '-']) . "\0");
        $ticks = (1000 - 720) * 100;
        file_put_contents($this->proc . '/4242/stat', "4242 (repo manager.sh) S 1 4242 4242 0 -1 4194560 1 0 0 0 0 0 0 0 20 0 1 0 $ticks 1000 10\n");
        $_SERVER['CEREBRO_PROC_DIR'] = $this->proc;

        $this->historique = dirname(__DIR__) . '/var/repo-manager/action-durations.log';
        @mkdir(dirname($this->historique), 0775, true);
        $this->ancienHistorique = is_file($this->historique) ? file_get_contents($this->historique) : null;
        @unlink($this->historique);
    }

    protected function tearDown(): void
    {
        unset($_SERVER['CEREBRO_PROC_DIR']);
        array_map('unlink', glob($this->proc . '/4242/*') ?: []);
        @rmdir($this->proc . '/4242');
        @unlink($this->proc . '/stat');
        @rmdir($this->proc);
        $this->ancienHistorique === null ? @unlink($this->historique) : file_put_contents($this->historique, $this->ancienHistorique);
        parent::tearDown();
    }

    private ?\Symfony\Bundle\FrameworkBundle\KernelBrowser $client = null;

    private function page(): string
    {
        if ($this->client === null) {
            $this->client = static::createClient();
            $em = static::getContainer()->get(EntityManagerInterface::class);
            $compte = $em->getRepository(Compte::class)->findOneBy(['identifiant' => 'test-estimation'])
                ?? (new Compte())->setIdentifiant('test-estimation')->setSource(Compte::SOURCE_LOCAL)->setSuperAdmin(true);
            $em->persist($compte);
            $em->flush();
            $this->client->loginUser($compte);
        }
        $client = $this->client;
        $client->request('GET', '/admin/gestions/rep/');
        $this->assertResponseIsSuccessful();

        return (string) $client->getResponse()->getContent();
    }

    private static function heure(int $timestamp): string
    {
        return (new \DateTimeImmutable('@' . $timestamp))->setTimezone(new \DateTimeZone('Europe/Paris'))->format('H:i');
    }

    public function testDureesReellesDesDernieresExecutions(): void
    {
        $debut = time() - 720;
        // 45 min et 55 min ; une autre action ignorée / 45 and 55 min; another action ignored
        file_put_contents($this->historique, "update_testing|-|1000|3700\nupdate_stable|Ubuntu_Noble_24.04|1000|1100\nupdate_testing|-|5000|8300\n");
        $html = $this->page();

        $this->assertStringContainsString('Action en cours : update_testing', $html);
        $this->assertMatchesRegularExpression('/démarrée à ' . self::heure($debut) . ' \(depuis 1[12] min\)/', $html);
        $this->assertStringContainsString('fin estimée entre ' . self::heure($debut + 2700) . ' et ' . self::heure($debut + 3300), $html);
        $this->assertStringContainsString('2 dernières exécutions', $html);
        $this->assertStringContainsString('alert-info', $html);
    }

    public function testRegleSansHistoriqueEtDepassement(): void
    {
        $html = $this->page();
        $nb = max(1, count(static::getContainer()->get(EntityManagerInterface::class)->getRepository(OS::class)->findAll()));
        $this->assertStringContainsString('(' . $nb . ' distributions)', $html, '20 à 30 min par distribution sans historique');

        // Dernières exécutions de 5 min : l'action (12 min) dépasse l'estimation / 5-min runs: the 12-min action is late
        file_put_contents($this->historique, "update_testing|-|1000|1300\n");
        $html = $this->page();
        $this->assertStringContainsString('plus longue que prévu', $html);
        $this->assertStringContainsString('alert-warning', $html);
    }
}
