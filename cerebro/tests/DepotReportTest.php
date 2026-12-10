<?php

namespace App\Tests;

use App\Entity\Compte;
use App\Entity\Ordinateur;
use App\Service\DonneesDemo;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Dépôt signalé par les postes (cerebro-cli, /visu/depot/report) et affichage dans la liste et la fiche des ordinateurs.
 * EN: repository reported by the computers and display in the computer list and record.
 */
class DepotReportTest extends WebTestCase
{
    public function testSignalementEtAffichage(): void
    {
        $client = static::createClient();
        $demo = static::getContainer()->get(DonneesDemo::class);
        $em = static::getContainer()->get(EntityManagerInterface::class);
        if ($demo->baseVide()) {
            $demo->charger();
        }
        $poste = $em->getRepository(Ordinateur::class)->findOneBy(['Nom' => DonneesDemo::POSTE_EXEMPLE]);
        if ($poste === null) {
            $this->markTestSkipped('Base de test remplie par d\'autres données que la démonstration.');
        }

        // Signalement du poste / Computer report
        $client->request('GET', '/visu/depot/report?host=' . DonneesDemo::POSTE_EXEMPLE . '&type=testing&depot=http://repo-testing.exemple.fr/ubuntu/local&site=PORT&mode=multi');
        $this->assertResponseIsSuccessful();
        $this->assertSame("OK\n", $client->getResponse()->getContent());
        $em->clear();
        $poste = $em->getRepository(Ordinateur::class)->findOneBy(['Nom' => DonneesDemo::POSTE_EXEMPLE]);
        $this->assertSame('testing', $poste->getRepoType());
        $this->assertSame('http://repo-testing.exemple.fr/ubuntu/local', $poste->getRepoDepot());
        $this->assertSame('PORT', $poste->getRepoSite());
        $this->assertSame('multi', $poste->getRepoMode());
        $this->assertGreaterThan(new \DateTime('-1 minute'), $poste->getRepoDate());

        // Valeurs invalides ignorées, poste inconnu, nom invalide / Invalid values ignored, unknown computer, invalid name
        $client->request('GET', '/visu/depot/report?host=' . DonneesDemo::POSTE_EXEMPLE . '&type=stable&depot=javascript:alert(1)&site=<b>&mode=autre');
        $em->clear();
        $poste = $em->getRepository(Ordinateur::class)->findOneBy(['Nom' => DonneesDemo::POSTE_EXEMPLE]);
        $this->assertSame('stable', $poste->getRepoType());
        $this->assertNull($poste->getRepoDepot());
        $this->assertNull($poste->getRepoSite());
        $this->assertNull($poste->getRepoMode());
        $client->request('GET', '/visu/depot/report?host=POSTE-INCONNU&type=stable');
        $this->assertSame("UNKNOWN\n", $client->getResponse()->getContent());
        $client->request('GET', '/visu/depot/report?host=bad/name');
        $this->assertResponseStatusCodeSame(400);

        // Affichage / Display
        $client->request('GET', '/visu/depot/report?host=' . DonneesDemo::POSTE_EXEMPLE . '&type=testing&depot=http://repo-testing.exemple.fr/ubuntu/local&site=PORT&mode=multi');
        $compte = $em->getRepository(Compte::class)->findOneBy(['identifiant' => 'demo-admin'])
            ?? (new Compte())->setIdentifiant('demo-admin')->setSource(Compte::SOURCE_LOCAL)->setSuperAdmin(true);
        $em->persist($compte);
        $em->flush();
        $client->loginUser($compte);
        $crawler = $client->request('GET', '/admin/ordinateur/');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('#filtreDepot');
        $ligne = $crawler->filter('tr[data-depot]')->reduce(fn ($tr) => str_contains($tr->text(), DonneesDemo::POSTE_EXEMPLE));
        $this->assertSame('testing', $ligne->attr('data-depot'));
        $badge = $ligne->filter('.cerebro-depot');
        $this->assertSame('testing', trim($badge->text()));
        $this->assertStringContainsString('repo-testing.exemple.fr', (string) $badge->attr('title'), 'détails dans la bulle');
        $this->assertStringContainsString('PORT', (string) $badge->attr('title'));
        $this->assertStringNotContainsString('repo-testing.exemple.fr', $ligne->text(), 'seul le badge est visible');
        $this->assertGreaterThan(0, $crawler->filter('tr[data-depot="aucun"]')->count(), 'postes neufs : non remonté');

        $client->request('GET', '/admin/ordinateur/' . $poste->getId());
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'repo-testing.exemple.fr');
    }
}
