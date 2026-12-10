<?php

namespace App\Tests;

use App\Entity\Compte;
use App\Entity\Ordinateur;
use App\Entity\Utilisateurs;
use App\Service\MotDePasseChangement;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Mots de passe chiffrés par poste, de bout en bout avec l'outil openssl utilisé par cerebro-cli :
 * clé envoyée (premier arrivé, autre clé en attente), configuration « CHIFFRE », déchiffrement par
 * « openssl pkeyutl », retour signé par « openssl dgst ». Clair gardé pour les postes sans clé (transition).
 * EN: per-computer encrypted passwords, end to end with the openssl tool used by cerebro-cli.
 */
class ClePosteTest extends WebTestCase
{
    private string $dossier;

    protected function setUp(): void
    {
        $this->dossier = sys_get_temp_dir() . '/cle-poste-test-' . getmypid();
        @mkdir($this->dossier, 0700);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dossier . '/*') ?: []);
        @rmdir($this->dossier);
        // Valeur du .env remise (et non supprimée : les tests suivants en ont besoin) / .env value restored, not removed
        $_ENV['CEREBRO_MDP_EN_CLAIR'] = $_SERVER['CEREBRO_MDP_EN_CLAIR'] = '1';
        parent::tearDown();
    }

    /** Commande openssl comme sur le poste / openssl command as on the computer */
    private function openssl(string $commande, string $entree = ''): string
    {
        $p = proc_open($commande, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $tubes);
        fwrite($tubes[0], $entree);
        fclose($tubes[0]);
        $sortie = stream_get_contents($tubes[1]);
        proc_close($p);

        return (string) $sortie;
    }

    private function cle(string $nom): string
    {
        $k = $this->dossier . '/' . $nom . '.key';
        $this->openssl('openssl genpkey -algorithm RSA -pkeyopt rsa_keygen_bits:3072 -out ' . escapeshellarg($k));

        return $this->openssl('openssl pkey -in ' . escapeshellarg($k) . ' -pubout');
    }

    public function testDeBoutEnBout(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $pc = $em->getRepository(Ordinateur::class)->findOneBy([], ['id' => 'ASC']);
        $u = $em->getRepository(Utilisateurs::class)->findOneBy([], ['id' => 'ASC']);
        if ($pc === null || $u === null) {
            $this->markTestSkipped('Base de test sans ordinateur ou utilisateur.');
        }
        $pc->setCleMdp(null)->setCleMdpEmpreinte(null)->setCleMdpDate(null)->setCleMdpAttente(null)->setCleMdpAttenteDate(null);
        if (!$pc->getUtilisateurs()->contains($u)) {
            $pc->addUtilisateur($u);
        }
        $u->setNvMdp(true);
        static::getContainer()->get(MotDePasseChangement::class)->enregistrerSaisie($u, 'Actuel&1', 'Nouv eau"2');
        $em->flush();
        $nom = $pc->getNom();
        $login = $u->getLogin();

        // Poste sans clé : clair (transition) / Keyless computer: plain (transition)
        $client->request('GET', '/visu/user_all/' . $login . '?poste=' . $nom);
        $this->assertStringContainsString('PWD%#%' . $login . '%#%1%#%Nouv eau"2%#%Actuel&1%#%', (string) $client->getResponse()->getContent());

        // Clé : premier arrivé, identique, autre clé en attente / Key: first come, identical, other key pending
        $pub = $this->cle('poste');
        $client->request('POST', '/visu/cle-poste/' . $nom, [], [], ['CONTENT_TYPE' => 'text/plain'], $pub);
        $this->assertSame("enregistree\n", $client->getResponse()->getContent());
        $client->request('POST', '/visu/cle-poste/' . $nom, [], [], ['CONTENT_TYPE' => 'text/plain'], $pub);
        $this->assertSame("identique\n", $client->getResponse()->getContent());
        $client->request('POST', '/visu/cle-poste/' . $nom, [], [], ['CONTENT_TYPE' => 'text/plain'], $this->cle('intrus'));
        $this->assertResponseStatusCodeSame(409);
        $client->request('POST', '/visu/cle-poste/' . $nom, [], [], ['CONTENT_TYPE' => 'text/plain'], 'pas une clé');
        $this->assertResponseStatusCodeSame(400);

        // Configuration : seulement « CHIFFRE » pour ce poste, clair sans ?poste= (transition)
        // EN: config: only "CHIFFRE" for this computer, plain without ?poste= (transition)
        $client->request('GET', '/visu/user_all/' . $login . '?poste=' . $nom);
        $conf = (string) $client->getResponse()->getContent();
        $this->assertStringContainsString('PWD%#%' . $login . '%#%1%#%CHIFFRE%#%%#%', $conf);
        $this->assertStringNotContainsString('Nouv eau', $conf);

        // Mots de passe chiffrés, déchiffrés comme sur le poste / Encrypted passwords, decrypted as on the computer
        $client->request('GET', '/visu/mdp/' . $login . '/' . $nom);
        $this->assertResponseIsSuccessful();
        $clair = $this->openssl('base64 -d | openssl pkeyutl -decrypt -inkey ' . escapeshellarg($this->dossier . '/poste.key') . ' -pkeyopt rsa_padding_mode:oaep', (string) $client->getResponse()->getContent());
        $lignes = explode("\n", $clair);
        $this->assertGreaterThan(time(), (int) $lignes[0]);
        $this->assertSame([$login, 'Nouv eau"2', 'Actuel&1'], array_slice($lignes, 1, 3));

        // Retour non signé refusé, signé accepté / Unsigned feedback refused, signed accepted
        $client->request('GET', '/visu/mdpok/' . $login . '?poste=' . $nom . '&etat=ok');
        $em->clear();
        $this->assertTrue($em->find(Utilisateurs::class, $u->getId())->getNvMdp());
        $ts = time();
        $sig = rtrim(strtr(base64_encode($this->openssl('openssl dgst -sha256 -sign ' . escapeshellarg($this->dossier . '/poste.key'), "mdpok|$login|$nom|ok||$ts")), '+/', '-_'), '=');
        $client->request('GET', '/visu/mdpok/' . $login . '?poste=' . $nom . '&etat=ok&raison=&ts=' . $ts . '&sig=' . $sig);
        $em->clear();
        $this->assertFalse((bool) $em->find(Utilisateurs::class, $u->getId())->getNvMdp());

        // Fiche de l'ordinateur : alerte et acceptation de la clé en attente / Computer page: alert and acceptance
        $compte = $em->getRepository(Compte::class)->findOneBy(['identifiant' => 'test-cle'])
            ?? (new Compte())->setIdentifiant('test-cle')->setSource(Compte::SOURCE_LOCAL)->setSuperAdmin(true);
        $em->persist($compte);
        $em->flush();
        $client->loginUser($compte);
        $pc = $em->find(Ordinateur::class, $pc->getId());
        $empreinteAvant = $pc->getCleMdpEmpreinte();
        $crawler = $client->request('GET', '/admin/ordinateur/' . $pc->getId());
        $this->assertStringContainsString('Une autre clé a été reçue', $crawler->filter('body')->text());
        $client->submit($crawler->selectButton('Accepter la nouvelle clé')->form());
        $em->clear();
        $pc = $em->find(Ordinateur::class, $pc->getId());
        $this->assertNotSame($empreinteAvant, $pc->getCleMdpEmpreinte());
        $this->assertNull($pc->getCleMdpAttente());
    }

    /** Clé en attente acceptée depuis la page d'édition du poste / Pending key accepted from the computer edit page */
    public function testAccepterDepuisEdition(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $pc = $em->getRepository(Ordinateur::class)->findOneBy([], ['id' => 'ASC']);
        if ($pc === null) {
            $this->markTestSkipped('Base de test sans ordinateur.');
        }
        $ancienne = $this->cle('ancienne');
        $nouvelle = $this->cle('nouvelle');
        $pc->setCleMdp($ancienne)->setCleMdpEmpreinte(\App\Service\ClePoste::empreinte($ancienne))->setCleMdpDate(new \DateTime())
            ->setCleMdpAttente($nouvelle)->setCleMdpAttenteDate(new \DateTime());
        $compte = $em->getRepository(Compte::class)->findOneBy(['identifiant' => 'test-cle'])
            ?? (new Compte())->setIdentifiant('test-cle')->setSource(Compte::SOURCE_LOCAL)->setSuperAdmin(true);
        $em->persist($compte);
        $em->flush();
        $client->loginUser($compte);

        $crawler = $client->request('GET', '/admin/ordinateur/' . $pc->getId() . '/edit');
        $this->assertStringContainsString('Une autre clé a été reçue', $crawler->filter('#cle-mdp')->text());
        $client->submit($crawler->filter('#cle-mdp')->selectButton('Accepter la nouvelle clé')->form());
        $this->assertResponseRedirects('/admin/ordinateur/' . $pc->getId() . '/edit#cle-mdp');
        $em->clear();
        $pc = $em->find(Ordinateur::class, $pc->getId());
        $this->assertSame(\App\Service\ClePoste::empreinte($nouvelle), $pc->getCleMdpEmpreinte());
        $this->assertNull($pc->getCleMdpAttente());
    }

    /** Tableau d'adoption des clés / Key adoption table */
    public function testTableauAdoption(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $postes = $em->getRepository(Ordinateur::class)->findBy([], ['id' => 'ASC'], 2);
        if (count($postes) < 2) {
            $this->markTestSkipped('Il faut deux ordinateurs dans la base de test.');
        }
        [$avec, $sans] = $postes;
        $pem = $this->cle('tableau');
        foreach ($postes as $o) {
            $o->setContactDate(new \DateTime())->setCleMdp(null)->setCleMdpEmpreinte(null)->setCleMdpAttente(null);
        }
        $avec->setCleMdp($pem)->setCleMdpEmpreinte(\App\Service\ClePoste::empreinte($pem))->setCleMdpDate(new \DateTime());
        $compte = $em->getRepository(Compte::class)->findOneBy(['identifiant' => 'test-cle'])
            ?? (new Compte())->setIdentifiant('test-cle')->setSource(Compte::SOURCE_LOCAL)->setSuperAdmin(true);
        $em->persist($compte);
        $em->flush();
        $client->loginUser($compte);

        $crawler = $client->request('GET', '/admin/cles/chiffrement-mdp');
        $this->assertResponseIsSuccessful();
        $texte = $crawler->filter('body')->text();
        $this->assertStringContainsString('Clé acceptée : 1', $texte);
        $this->assertMatchesRegularExpression('/Sans clé : [1-9]/', $texte);
        $this->assertStringContainsString('Transition : CEREBRO_MDP_EN_CLAIR=1', $texte);
        // Postes sans clé avant ceux qui en ont une / Keyless computers before those with a key
        $noms = $crawler->filter('table.cles-mdp tbody td:first-child')->each(fn ($n) => $n->text());
        $this->assertLessThan(array_search($avec->getNom(), $noms, true), array_search($sans->getNom(), $noms, true));
        $this->assertCount(1, $client->request('GET', '/admin/cles/')->filter('a[href$="/admin/cles/chiffrement-mdp"]'));
    }

    /** Envoi en clair interdit : rien pour un poste sans clé / Plain sending forbidden: nothing for a keyless computer */
    public function testClairInterdit(): void
    {
        $_ENV['CEREBRO_MDP_EN_CLAIR'] = $_SERVER['CEREBRO_MDP_EN_CLAIR'] = '0';
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $u = $em->getRepository(Utilisateurs::class)->findOneBy([], ['id' => 'ASC']);
        $u->setNvMdp(true);
        static::getContainer()->get(MotDePasseChangement::class)->enregistrerSaisie($u, 'Actuel&1', 'Nouv eau"2');
        $em->flush();
        $client->request('GET', '/visu/user_all/' . $u->getLogin());
        $this->assertStringContainsString('PWD%#%' . $u->getLogin() . '%#%0%#%', (string) $client->getResponse()->getContent());
        $u = $em->find(Utilisateurs::class, $u->getId());
        $u->setNvMdp(false)->setMdpChangement(null);
        $em->flush();
    }
}
