<?php

namespace App\Tests;

use App\Entity\Compte;
use App\Entity\Debs;
use App\Entity\KeyringRapport;
use App\Entity\OS;
use App\Entity\Ordinateur;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Page « Clés et certificats du serveur », pages /visu/keyring/* des postes et paquet cerebro-keyring.
 * L'outil root est remplacé par un faux script qui note ses appels ; l'état vient de tests/fixtures/cles-status.json.
 */
class ClesTest extends WebTestCase
{
    private const DIST = 'Ubuntu_Noble_24.04';
    private string $dossier;
    private string $appels;

    protected function setUp(): void
    {
        $this->dossier = sys_get_temp_dir() . '/cerebro-cles-test-' . getmypid();
        @mkdir($this->dossier, 0770, true);
        $this->appels = $this->dossier . '/appels.log';
        @unlink($this->appels);
        @unlink($this->dossier . '/job.json');
        $outil = $this->dossier . '/faux-outil';
        file_put_contents($outil, "#!/bin/sh\necho \"\$*\" >> " . escapeshellarg($this->appels) . "\n");
        chmod($outil, 0755);
        foreach (['CEREBRO_KEYS_VAR' => $this->dossier, 'CEREBRO_KEYS_TOOL' => $outil, 'CEREBRO_KEYS_SUDO' => '', 'CEREBRO_KEYS_ADOPTION' => '100'] as $k => $v) {
            $_SERVER[$k] = $_ENV[$k] = $v;
        }
        $this->ecrireEtat();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        foreach (['CEREBRO_KEYS_VAR', 'CEREBRO_KEYS_TOOL', 'CEREBRO_KEYS_SUDO', 'CEREBRO_KEYS_ADOPTION'] as $k) {
            unset($_SERVER[$k], $_ENV[$k]);
        }
        array_map('unlink', glob($this->dossier . '/*') ?: []);
        @rmdir($this->dossier);
    }

    private function ecrireEtat(?callable $modifier = null): array
    {
        $etat = json_decode((string) file_get_contents(__DIR__ . '/fixtures/cles-status.json'), true);
        if ($modifier) {
            $etat = $modifier($etat);
        }
        file_put_contents($this->dossier . '/status.json', json_encode($etat));

        return $etat;
    }

    private function client(): KernelBrowser
    {
        static::ensureKernelShutdown();
        $client = static::createClient();
        $client->loginUser($this->admin());

        return $client;
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    private function admin(): Compte
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $compte = $em->getRepository(Compte::class)->findOneBy(['identifiant' => 'cles-admin']);
        if (!$compte) {
            $compte = (new Compte())->setIdentifiant('cles-admin')->setSource(Compte::SOURCE_LOCAL)->setSuperAdmin(true);
            $em->persist($compte);
            $em->flush();
        }

        return $compte;
    }

    /** Attend que le faux outil (lancé en arrière-plan) ait noté son appel */
    private function appels(): string
    {
        for ($i = 0; $i < 30 && !is_file($this->appels); $i++) {
            usleep(100000);
        }

        return is_file($this->appels) ? (string) file_get_contents($this->appels) : '';
    }

    private function poster(KernelBrowser $client, string $route, array $champs): void
    {
        $client->request('GET', '/admin/cles/');
        $jeton = $client->getCrawler()->filter('input[name="_token"]')->first()->attr('value');
        $client->request('POST', $route, $champs + ['_token' => $jeton]);
    }

    public function testPageAfficheLEtat(): void
    {
        $client = $this->client();
        $client->request('GET', '/admin/cles/');
        $this->assertResponseIsSuccessful();
        $html = (string) $client->getResponse()->getContent();
        $this->assertStringContainsString('Paquet cerebro-keyring des postes', $html);
        $this->assertStringContainsString('Certificat HTTPS de Cerebro', $html);
        $this->assertStringContainsString('Clé GPG des dépôts custom', $html);
        $this->assertStringContainsString('Préparer une nouvelle clé', $html);

        $this->assertStringNotContainsString('Publier en stable', $html);
        $this->assertSelectorExists('select[name="digest"] option[value="sha512"]');

        $client->request('GET', '/admin/cles/postes');
        $this->assertResponseIsSuccessful();
    }

    public function testDepotsVerrouillesPendantUneAction(): void
    {
        // Faux /proc : repo-manager.sh en cours / Fake /proc: repo-manager.sh running
        $proc = $this->dossier . '/proc';
        @mkdir($proc . '/4242', 0777, true);
        file_put_contents($proc . '/4242/cmdline', implode("\0", ['/bin/bash', '/var/repo/repo-manager.sh', '-c', '--cerebro_action', 'update_testing_custom', '--distname', 'Ubuntu_Noble_24.04']));
        $_SERVER['CEREBRO_PROC_DIR'] = $_ENV['CEREBRO_PROC_DIR'] = $proc;
        try {
            $client = $this->client();
            $client->request('GET', '/admin/gestions/rep/');
            $this->assertResponseIsSuccessful();
            $html = (string) $client->getResponse()->getContent();
            $this->assertStringContainsString('Action en cours : update_testing_custom Ubuntu_Noble_24.04', $html);
            $this->assertSelectorNotExists('a.cerebro-btn-maj');
            // Lancement direct refusé / Direct start refused
            $client->request('GET', '/admin/gestions/rep/update_testing/-/management/');
            $this->assertResponseRedirects('/admin/gestions/rep/');
            $client->followRedirect();
            $this->assertStringContainsString('Une action est déjà en cours sur les dépôts', (string) $client->getResponse()->getContent());
        } finally {
            unset($_SERVER['CEREBRO_PROC_DIR'], $_ENV['CEREBRO_PROC_DIR']);
            unlink($proc . '/4242/cmdline');
            rmdir($proc . '/4242');
            rmdir($proc);
        }
        // Sans action en cours : boutons de nouveau disponibles / Without running action: buttons available again
        $client = $this->client();
        $client->request('GET', '/admin/gestions/rep/');
        $this->assertStringNotContainsString('Action en cours :', (string) $client->getResponse()->getContent());
    }

    public function testChaqueEtapeDeRotationSAffiche(): void
    {
        foreach (['gpg' => ['preparation', 'diffusion', 'bascule'], 'https' => ['preparation', 'diffusion', 'bascule']] as $type => $phases) {
            foreach ($phases as $phase) {
                $this->ecrireEtat(function ($e) use ($type, $phase) {
                    $e['rotation'] = ['type' => $type, 'phase' => $phase, 'emergency' => $phase === 'diffusion', 'reason' => 'test',
                        'started' => date('c'), 'phase_at' => date('c'), 'old' => [], 'new' => [], 'transparent' => false, 'target_version' => 12];

                    return $e;
                });
                $client = $this->client();
                $client->request('GET', '/admin/cles/');
                $this->assertResponseIsSuccessful("$type $phase");
            }
        }
        // Opération en cours : rafraîchissement automatique
        file_put_contents($this->dossier . '/job.json', json_encode(['action' => 'gpg-diffuse', 'state' => 'starting', 'started' => time()]));
        $client = $this->client();
        $client->request('GET', '/admin/cles/');
        $this->assertSelectorExists('meta[http-equiv="refresh"]');
    }

    public function testActionLanceLOutil(): void
    {
        $client = $this->client();
        $this->poster($client, '/admin/cles/action', ['action' => 'gpg-prepare']);
        $this->assertResponseRedirects('/admin/cles/');
        $this->assertStringContainsString('job gpg-prepare --by=cles-admin', $this->appels());

        // Hachage choisi transmis à l'outil / Chosen hash passed to the tool
        unlink($this->appels);
        @unlink($this->dossier . '/job.json');
        $client = $this->client();
        $this->poster($client, '/admin/cles/action', ['action' => 'https-prepare', 'mode' => 'ca', 'digest' => 'sha384']);
        $this->assertStringContainsString('job https-prepare --mode=ca --digest=sha384', $this->appels());
    }

    public function testUrgenceSansConfirmationRefusee(): void
    {
        $client = $this->client();
        $this->poster($client, '/admin/cles/action', ['action' => 'gpg-emergency', 'raison' => 'clé volée', 'confirmation' => 'non']);
        $this->assertResponseRedirects('/admin/cles/');
        usleep(300000);
        $this->assertFileDoesNotExist($this->appels);

        $client = $this->client();
        $this->poster($client, '/admin/cles/action', ['action' => 'gpg-emergency', 'raison' => 'clé volée', 'confirmation' => 'urgence']);
        $this->assertStringContainsString('job gpg-emergency --reason=clé volée', $this->appels());
    }

    public function testBasculeSelonLAdoption(): void
    {
        $this->ecrireEtat(function ($e) {
            $e['rotation'] = ['type' => 'gpg', 'phase' => 'diffusion', 'emergency' => false, 'reason' => '', 'started' => date('c'),
                'phase_at' => date('c'), 'old' => ['A'], 'new' => ['B'], 'target_version' => 12];

            return $e;
        });
        $client = $this->client();
        $em = $this->em();
        foreach ($em->getRepository(KeyringRapport::class)->findAll() as $r) {
            $em->remove($r);
        }
        $pc = $em->getRepository(Ordinateur::class)->findOneBy([]);
        $pc->setContactDate(new \DateTime());
        $em->flush();
        $nom = $pc->getNom();

        // Un ordinateur actif sans signalement : bascule refusée
        $this->poster($client, '/admin/cles/action', ['action' => 'gpg-switch']);
        usleep(300000);
        $this->assertFileDoesNotExist($this->appels);

        // Forcée avec le mot de confirmation : acceptée
        $client = $this->client();
        $this->poster($client, '/admin/cles/action', ['action' => 'gpg-switch', 'forcer' => '1', 'confirmation' => 'BASCULER']);
        $this->assertStringContainsString('job gpg-switch', $this->appels());
        unlink($this->appels);
        @unlink($this->dossier . '/job.json');

        // Tous les postes actifs à jour : acceptée sans forcer
        $client = $this->client();
        $em = $this->em();
        foreach ($em->getRepository(Ordinateur::class)->findAll() as $o) {
            if ($o->getContactDate() && $o->getContactDate() > new \DateTime('-60 days')) {
                $r = (new KeyringRapport($o->getNom()))->setVersion('12');
                $em->persist($r);
            }
        }
        $em->flush();
        $this->poster($client, '/admin/cles/action', ['action' => 'gpg-switch']);
        $this->assertStringContainsString('job gpg-switch', $this->appels());
        $this->assertNotEmpty($nom);
    }

    public function testPagesDesPostes(): void
    {
        $client = $this->client();
        $client->request('GET', '/visu/keyring/capabilities');
        $this->assertResponseIsSuccessful();
        $texte = (string) $client->getResponse()->getContent();
        $this->assertStringContainsString("cerebro_keyring=1\n", $texte);
        $this->assertMatchesRegularExpression('/^version=\d+$/m', $texte);

        $client->request('GET', '/visu/keyring/report?host=poste-test-01&version=11&cli=86&gpg=ABCD%20EF01&https=aa:bb&trust=keyring&sources=signed');
        $this->assertResponseIsSuccessful();
        $r = $this->em()->getRepository(KeyringRapport::class)->findOneBy(['nom' => 'poste-test-01']);
        $this->assertSame('11', $r->getVersion());
        $this->assertSame('aabb', $r->getHttpsVu());
        $this->assertSame(['ABCD', 'EF01'], $r->getGpgListe());

        $client->request('GET', '/visu/keyring/report?host=' . urlencode('bad host;rm'));
        $this->assertResponseStatusCodeSame(400);

        // Secours : paquet servi depuis public/debs/<distribution>/
        $etat = json_decode((string) file_get_contents($this->dossier . '/status.json'), true);
        $dir = static::getContainer()->getParameter('debs_directory') . '/' . self::DIST;
        @mkdir($dir, 0755, true);
        file_put_contents($dir . '/' . $etat['package']['file'], 'faux deb');
        try {
            $client->request('GET', '/visu/keyring/latest.deb?dist=noble');
            $this->assertResponseIsSuccessful();
            $this->assertStringContainsString($etat['package']['file'], (string) $client->getResponse()->headers->get('Content-Disposition'));
        } finally {
            unlink($dir . '/' . $etat['package']['file']);
            @rmdir($dir);
        }
    }

    public function testPaquetInscritDansLesDebs(): void
    {
        $client = $this->client();
        $em = $this->em();
        $os = $em->getRepository(OS::class)->findOneBy(['System' => self::DIST]);
        if (!$os) {
            $os = (new OS())->setSystem(self::DIST);
            $em->persist($os);
            $em->flush();
        }
        $client->request('GET', '/admin/cles/');
        $this->assertResponseIsSuccessful();
        $etat = json_decode((string) file_get_contents($this->dossier . '/status.json'), true);
        $lignes = $this->em()->getRepository(Debs::class)->findBy(['Name' => 'cerebro-keyring', 'System' => $os]);
        $this->assertCount(1, $lignes);
        $this->assertSame((string) $etat['package']['version'], $lignes[0]->getVersion());
        // Deuxième affichage : rien de plus
        $client->request('GET', '/admin/cles/');
        $this->assertCount(1, $this->em()->getRepository(Debs::class)->findBy(['Name' => 'cerebro-keyring', 'System' => $os]));
    }

    public function testAlerteSurLAccueil(): void
    {
        $this->ecrireEtat(function ($e) {
            $e['https']['active']['days_left'] = 5;

            return $e;
        });
        $client = $this->client();
        $client->request('GET', '/');
        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('Certificat HTTPS : expire dans 5 jour(s)', (string) $client->getResponse()->getContent());
    }

    public function testResultatOperationAfficheUneSeuleFois(): void
    {
        file_put_contents($this->dossier . '/job.json', json_encode(['action' => 'ssh-test', 'state' => 'ok', 'started' => time() - 30, 'ended' => time() - 5]));
        $client = $this->client();
        $client->request('GET', '/admin/cles/');
        $this->assertStringContainsString('Opération ssh-test terminée', (string) $client->getResponse()->getContent());
        $client->request('GET', '/admin/cles/');
        $html = (string) $client->getResponse()->getContent();
        $this->assertStringNotContainsString('Opération ssh-test terminée', $html);
        $this->assertStringContainsString('Dernière opération : ssh-test (terminée)', $html);
        // Une opération en cours reste affichée à chaque chargement / A running operation stays shown on every load
        file_put_contents($this->dossier . '/job.json', json_encode(['action' => 'ssh-test', 'state' => 'starting', 'started' => time()]));
        $client->request('GET', '/admin/cles/');
        $client->request('GET', '/admin/cles/');
        $this->assertStringContainsString('Opération ssh-test en démarrage', (string) $client->getResponse()->getContent());
        @unlink($this->dossier . '/job.json');
    }

    public function testHistoriqueRecopieDansLeJournalGlobal(): void
    {
        $etat = $this->ecrireEtat();
        $attendus = count($etat['history']);
        $this->assertGreaterThan(0, $attendus);
        $client = $this->client();
        $compter = fn () => (int) $this->em()->getConnection()->fetchOne("SELECT COUNT(*) FROM log WHERE module = 'Clés et certificats' AND details LIKE '[%'");
        // Même historique déjà recopié par un test précédent : on repart d'un journal vide pour ce module
        // EN: same history already copied by a previous test: start from an empty log for this module
        $this->em()->getConnection()->executeStatement("DELETE FROM log WHERE module = 'Clés et certificats' AND details LIKE '[%'");
        $avant = $compter();
        $client->request('GET', '/admin/log/');
        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('Paquet construit', (string) $client->getResponse()->getContent());
        $this->assertSame($avant + $attendus, $compter());
        // Deuxième passage (journal puis page des clés) : rien n'est recopié deux fois / Second pass: nothing copied twice
        $client->request('GET', '/admin/log/');
        $client->request('GET', '/admin/cles/');
        $this->assertSame($avant + $attendus, $compter());
        // Registre perdu (conteneur recréé) : toujours pas de doublon / Registry lost (container recreated): no duplicate
        @unlink($this->dossier . '/journal-sync.json');
        $client->request('GET', '/admin/log/');
        $this->assertSame($avant + $attendus, $compter());
    }
}
