<?php

namespace App\Tests;

use App\Entity\Compte;
use App\Entity\OS;
use App\Service\DepotsPoste;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Page OS : dépôts à mettre sur un poste (comme cerebro-cli) et téléchargement du paquet cerebro-keyring
 * EN: OS page: repositories to put on a computer (like cerebro-cli) and cerebro-keyring package download
 */
class DepotsPosteTest extends WebTestCase
{
    private ?string $dossier = null;

    protected function tearDown(): void
    {
        if ($this->dossier !== null) {
            @unlink($this->dossier . '/status.json');
            @rmdir($this->dossier);
        }
        unset($_ENV['CEREBRO_KEYS_VAR'], $_SERVER['CEREBRO_KEYS_VAR']);
        parent::tearDown();
    }

    public function testLignes(): void
    {
        $env = tempnam(sys_get_temp_dir(), 'env');
        file_put_contents($env, "export CEREBRO_DOMAIN=exemple.fr\nexport REPO_TESTING_URL=depot-test\nexport CEREBRO_URL=cerebro\nexport APT_CACHE_PORT=3142\n");
        $d = new DepotsPoste($env);

        $ubuntu = $d->lignes((new OS())->setSystem('Ubuntu_Noble_24.04'), 'stable');
        $this->assertSame('deb http://repo-stable.exemple.fr/ubuntu/local noble main restricted universe multiverse', $ubuntu[0]);
        $this->assertContains('deb http://repo-stable.exemple.fr/ubuntu/local noble-security main restricted universe multiverse', $ubuntu);
        $this->assertSame('deb [signed-by=' . DepotsPoste::TROUSSEAU . '] http://repo-stable.exemple.fr/ubuntu/local-custom-noble noble custom', end($ubuntu));

        $debian = $d->lignes((new OS())->setSystem('Debian_Trixie_13'), 'testing');
        $this->assertContains('deb http://depot-test.exemple.fr/debian/local-security trixie-security main contrib non-free non-free-firmware', $debian);
        $this->assertStringContainsString('/debian/local-custom-trixie trixie custom', end($debian));

        $this->assertNull($d->lignes((new OS())->setSystem('Windows'), 'stable'));

        // Par le cache apt-cacher-ng : archive publique, ligne custom du dépôt stable / Through apt-cacher-ng
        $cache = $d->lignesCache((new OS())->setSystem('Ubuntu_Noble_24.04'));
        $this->assertSame('deb http://cerebro.exemple.fr:3142/ubuntu noble main restricted universe multiverse', $cache[0]);
        $this->assertContains('deb http://cerebro.exemple.fr:3142/ubuntu noble-security main restricted universe multiverse', $cache);
        $this->assertSame(end($ubuntu), end($cache));
        $cacheDebian = $d->lignesCache((new OS())->setSystem('Debian_Trixie_13'));
        $this->assertContains('deb http://cerebro.exemple.fr:3142/debian-security trixie-security main contrib non-free non-free-firmware', $cacheDebian);
        unlink($env);
    }

    public function testPageEtTelechargement(): void
    {
        // Paquet publié (état simulé) / Published package (simulated state)
        $this->dossier = sys_get_temp_dir() . '/cles-test-' . getmypid();
        @mkdir($this->dossier);
        $_ENV['CEREBRO_KEYS_VAR'] = $_SERVER['CEREBRO_KEYS_VAR'] = $this->dossier;
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $os = $em->getRepository(OS::class)->findOneBy(['System' => 'Ubuntu_Noble_24.04']);
        if ($os === null) {
            $this->markTestSkipped('Base de test sans Ubuntu_Noble_24.04.');
        }
        $debs = static::getContainer()->getParameter('debs_directory') . '/Ubuntu_Noble_24.04';
        $fichier = $debs . '/cerebro-keyring_99_all.deb';
        @mkdir($debs, 0775, true);
        $existait = is_file($fichier);
        if (!$existait) {
            file_put_contents($fichier, 'deb de test');
        }
        file_put_contents($this->dossier . '/status.json', json_encode(['package' => ['file' => 'cerebro-keyring_99_all.deb', 'published' => ['Ubuntu_Noble_24.04']]]));

        $compte = $em->getRepository(Compte::class)->findOneBy(['identifiant' => 'test-depots'])
            ?? (new Compte())->setIdentifiant('test-depots')->setSource(Compte::SOURCE_LOCAL)->setSuperAdmin(true);
        $em->persist($compte);
        $em->flush();
        $client->loginUser($compte);

        try {
            $crawler = $client->request('GET', '/admin/os/');
            $this->assertResponseIsSuccessful();
            $bloc = $crawler->filter('.cerebro-depots-poste')->reduce(fn ($n) => str_contains($n->text(), 'noble'));
            $this->assertCount(1, $bloc);
            $this->assertStringContainsString('local-custom-noble noble custom', $bloc->filter('pre[data-branche="stable"]')->text());
            $this->assertSame('/admin/os/' . $os->getId() . '/cerebro-keyring.deb', $bloc->filter('a[download]')->attr('href'));
            // Commande wget depuis le poste, avec contrôle de l'empreinte / wget command from the computer, with fingerprint check
            $commande = $bloc->filter('pre.cerebro-commande-keyring')->text(null, false);
            $this->assertStringContainsString('wget --no-check-certificate', $commande);
            $this->assertStringContainsString('/visu/keyring/latest.deb?dist=noble', $commande);
            $this->assertStringContainsString(hash_file('sha256', $fichier) . '  cerebro-keyring_99_all.deb', $commande);

            $client->request('GET', '/admin/os/' . $os->getId() . '/cerebro-keyring.deb');
            $this->assertResponseIsSuccessful();
            $this->assertStringContainsString('cerebro-keyring_99_all.deb', (string) $client->getResponse()->headers->get('Content-Disposition'));

            // Paquet pas construit : 404 / Package not built: 404
            unlink($this->dossier . '/status.json');
            $client->request('GET', '/admin/os/' . $os->getId() . '/cerebro-keyring.deb');
            $this->assertResponseStatusCodeSame(404);
        } finally {
            if (!$existait) {
                @unlink($fichier);
            }
        }
    }
}
