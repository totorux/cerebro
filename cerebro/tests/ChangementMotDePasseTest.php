<?php

namespace App\Tests;

use App\Entity\Compte;
use App\Entity\Log;
use App\Entity\Utilisateurs;
use App\Service\MotDePasseChangement;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Changement manuel du mot de passe : base externe non configurée (env de test) → saisie de l'admin, chiffrée,
 * envoyée au poste, effacée à l'acquittement ; changement automatique masqué (« à venir »).
 * EN: manual password change: external database not configured (test env) → admin entry, encrypted, sent to
 *     the computer, erased on acknowledgment; automatic change hidden ("coming soon").
 */
class ChangementMotDePasseTest extends WebTestCase
{
    private const NOUVEAU = 'Nouv eau&<2>"';
    private const ACTUEL = 'Actuel&1';

    public function testControleSaisie(): void
    {
        $this->assertNotNull(MotDePasseChangement::erreurSaisie('', 'a', 'a'));
        $this->assertNotNull(MotDePasseChangement::erreurSaisie('a', 'b', 'c'));
        $this->assertNotNull(MotDePasseChangement::erreurSaisie('a', 'a', 'a'));
        $this->assertNotNull(MotDePasseChangement::erreurSaisie('a', 'b%#%c', 'b%#%c'));
        $this->assertNotNull(MotDePasseChangement::erreurSaisie('a', "b\nc", "b\nc"));
        $this->assertNull(MotDePasseChangement::erreurSaisie('a', 'b', 'b'));
    }

    private function client(): array
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $u = $em->getRepository(Utilisateurs::class)->findOneBy([], ['id' => 'ASC']);
        if ($u === null) {
            $this->markTestSkipped('Aucun utilisateur dans la base de test.');
        }
        $u->setNvMdp(false);
        $u->setMdpChangement(null)->setMdpChangementDate(null);
        $compte = $em->getRepository(Compte::class)->findOneBy(['identifiant' => 'test-mdp'])
            ?? (new Compte())->setIdentifiant('test-mdp')->setSource(Compte::SOURCE_LOCAL)->setSuperAdmin(true);
        $em->persist($compte);
        $em->flush();
        $client->loginUser($compte);

        return [$client, $em, $u];
    }

    private function envoyer(KernelBrowser $client, Utilisateurs $u, array $valeurs): void
    {
        $crawler = $client->request('GET', '/admin/utilisateurs/' . $u->getId() . '/edit');
        $form = $crawler->filter('input[name="utilisateurs[NvMdp]"]')->ancestors()->filter('form')->form();
        $form['utilisateurs[NvMdp]']->tick();
        foreach ($valeurs as $champ => $v) {
            $form['utilisateurs[' . $champ . ']'] = $v;
        }
        $client->submit($form);
    }

    public function testParcoursComplet(): void
    {
        [$client, $em, $u] = $this->client();
        $id = $u->getId();
        $login = $u->getLogin();

        // Fiche : changement automatique « à venir », sans champ / Record: automatic change "coming soon", no field
        $crawler = $client->request('GET', '/admin/utilisateurs/' . $id . '/edit');
        $this->assertCount(0, $crawler->filter('input[name="utilisateurs[ChgtMdpAuto]"]'));
        $this->assertStringContainsString('À venir', $crawler->filter('input[name="utilisateurs[NvMdp]"]')->ancestors()->filter('form')->text());
        $this->assertStringContainsString('Base externe non configurée', $crawler->filter('#bloc-changement-mdp')->text());

        // Case cochée sans saisie : refus / Switch on without entry: refused
        $this->envoyer($client, $u, []);
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Saisissez le mot de passe actuel et le nouveau.');
        $em->clear();
        $this->assertFalse((bool) $em->find(Utilisateurs::class, $id)->getNvMdp());

        // Saisie correcte : enregistrée chiffrée / Valid entry: stored encrypted
        $this->envoyer($client, $u, ['MdpActuel' => self::ACTUEL, 'MdpNouveau' => self::NOUVEAU, 'MdpConfirmation' => self::NOUVEAU]);
        $this->assertResponseRedirects();
        $em->clear();
        $u = $em->find(Utilisateurs::class, $id);
        $this->assertTrue($u->getNvMdp());
        $this->assertNotNull($u->getMdpChangement());
        $this->assertStringNotContainsString('Actuel', $u->getMdpChangement());

        // Configuration du poste : mots de passe bruts, plus de ligne AUTOPWD / Computer config: raw passwords, no AUTOPWD
        $client->request('GET', '/visu/user_all/' . $login);
        $conf = (string) $client->getResponse()->getContent();
        $this->assertStringContainsString('PWD%#%' . $login . '%#%1%#%' . self::NOUVEAU . '%#%' . self::ACTUEL . '%#%', $conf);
        $this->assertStringNotContainsString('AUTOPWD', $conf);

        // Échec sur le poste : indicateur gardé, journal / Failure on the computer: flag kept, log
        $client->request('GET', '/visu/mdpok/' . $login . '?etat=echec&raison=ecryptfs_ancien_refuse&poste=PC01');
        $em->clear();
        $this->assertTrue($em->find(Utilisateurs::class, $id)->getNvMdp());
        $log = $em->getRepository(Log::class)->findOneBy([], ['id' => 'DESC']);
        $this->assertStringContainsString('non appliqué sur le poste PC01 : ecryptfs', (string) $log->getDetails());

        // Succès : indicateur à 0, saisie effacée / Success: flag reset, entry erased
        $client->request('GET', '/visu/mdpok/' . $login . '?poste=PC01');
        $em->clear();
        $u = $em->find(Utilisateurs::class, $id);
        $this->assertFalse((bool) $u->getNvMdp());
        $this->assertNull($u->getMdpChangement());
        $client->request('GET', '/visu/user_all/' . $login);
        $this->assertStringContainsString('PWD%#%' . $login . '%#%0%#%', (string) $client->getResponse()->getContent());

        // Liste : plus de colonne « Auto mot de passe » / List: no more "Auto password" column
        $crawler = $client->request('GET', '/admin/utilisateurs/');
        $this->assertStringNotContainsString('Auto mot de passe', $crawler->filter('thead')->text());
    }
}
