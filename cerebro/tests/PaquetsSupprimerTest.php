<?php

namespace App\Tests;

use App\Entity\Applications;
use App\Entity\Compte;
use App\Entity\OS;
use App\Service\DonneesDemo;
use App\Service\PaquetsSupprimes;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Paquets à supprimer des postes, par distribution (admin/os/) : saisie, contrôles, conflits avec les programmes
 * et ligne DEBSREM de la configuration utilisateur lue par cerebro-cli.
 * EN: packages to remove from the computers, per distribution: input, checks, conflicts with programs and
 *     DEBSREM line of the user configuration read by cerebro-cli.
 */
class PaquetsSupprimerTest extends WebTestCase
{
    public function testLectureDeLaSaisie(): void
    {
        $r = PaquetsSupprimes::lire("thunderbird\n  Snapd , aisleriot;thunderbird\nlibfoo:i386\n\nlibre*office\ncerebro-cli");
        $this->assertSame(['thunderbird', 'snapd', 'aisleriot', 'libfoo:i386'], $r['paquets'], 'doublons retirés, minuscules');
        $this->assertSame(['libre*office'], $r['invalides'], 'pas de joker');
        $this->assertSame(['cerebro-cli'], $r['proteges']);
    }

    public function testEnregistrementConflitsEtConfiguration(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $demo = static::getContainer()->get(DonneesDemo::class);
        if ($demo->baseVide()) {
            $demo->charger();
        }
        $os = $em->getRepository(OS::class)->findOneBy(['System' => 'Ubuntu_Noble_24.04']);
        $app = $em->getRepository(Applications::class)->findOneBy(['Nom' => 'SIG urbanisme']);
        if ($os === null || $app === null) {
            $this->markTestSkipped('Base de test remplie par d\'autres données que la démonstration.');
        }
        $this->assertSame('noble', $os->getNomDeCode());

        // Script du programme avec sa ligne debs="…" / Program script with its debs="…" line
        $script = static::getContainer()->getParameter('app_directory') . '/' . basename((string) $app->getScripts());
        $cree = !is_file($script);
        $ancien = $cree ? null : file_get_contents($script);
        @mkdir(dirname($script), 0775, true);
        file_put_contents($script, "#!/bin/bash\ndebs=\"qgis aisleriot\"\n");

        try {
            $compte = $em->getRepository(Compte::class)->findOneBy(['identifiant' => 'demo-admin'])
                ?? (new Compte())->setIdentifiant('demo-admin')->setSource(Compte::SOURCE_LOCAL)->setSuperAdmin(true);
            $em->persist($compte);
            $em->flush();
            $client->loginUser($compte);

            $crawler = $client->request('GET', '/admin/os/');
            $this->assertResponseIsSuccessful();
            $form = $crawler->filter('#paquets-supprimer-' . $os->getId() . ' form')->form();

            // Nom invalide : rien n'est enregistré / Invalid name: nothing saved
            $client->submit($form, ['paquets' => "thunderbird\nlibre*office"]);
            $crawler = $client->followRedirect();
            $this->assertSelectorTextContains('.alert-danger', 'libre*office');
            $em->clear();
            $this->assertSame([], $em->getRepository(OS::class)->find($os->getId())->getPaquetsSupprimer());

            // Enregistrement, conflit signalé / Saved, conflict reported
            $form = $crawler->filter('#paquets-supprimer-' . $os->getId() . ' form')->form();
            $client->submit($form, ['paquets' => "thunderbird\naisleriot\nthunderbird"]);
            $crawler = $client->followRedirect();
            $this->assertSelectorTextContains('.alert-success', '2');
            $this->assertSelectorTextContains('.alert-warning', 'SIG urbanisme');
            $em->clear();
            $this->assertSame(['thunderbird', 'aisleriot'], $em->getRepository(OS::class)->find($os->getId())->getPaquetsSupprimer());
            $this->assertStringContainsString('1 conflit', $crawler->filter('.cerebro-paquets-supprimer')->first()->text());

            // Configuration de l'utilisateur lue par cerebro-cli / User configuration read by cerebro-cli
            $client->request('GET', '/visu/user_all/' . DonneesDemo::LOGIN_EXEMPLE);
            $this->assertStringContainsString("\nDEBSREM%#%noble%#%thunderbird aisleriot\n", (string) $client->getResponse()->getContent());
            $client->request('GET', '/visu/user_all/utilisateur-inconnu');
            $this->assertStringNotContainsString('DEBSREM', (string) $client->getResponse()->getContent());

            // Liste vidée : plus de ligne / List emptied: no line anymore
            $form = $crawler->filter('#paquets-supprimer-' . $os->getId() . ' form')->form();
            $client->submit($form, ['paquets' => '']);
            $client->followRedirect();
            $client->request('GET', '/visu/user_all/' . DonneesDemo::LOGIN_EXEMPLE);
            $this->assertStringNotContainsString('DEBSREM', (string) $client->getResponse()->getContent());
        } finally {
            $cree ? @unlink($script) : file_put_contents($script, $ancien);
        }
    }
}
