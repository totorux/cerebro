<?php

namespace App\Tests;

use App\Entity\Compte;
use App\Entity\Debs;
use App\Entity\OS;
use App\Entity\ServeurStatut;
use App\Service\AutoUpdatePlanning;
use App\Service\CerebroCliBuilder;
use App\Service\DistributionPreparation;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Page des systèmes (préparation d'une distribution, scripts auto-update téléversés et planifiés)
 * et construction du paquet cerebro-cli selon les menus actifs.
 */
class DistributionsTest extends WebTestCase
{
    private const DIST = 'Ubuntu_Testdist_99.04';

    private string $debs;

    /** État d'origine de « Statut de Cerebro », remis en fin de test / Original state, restored after the test */
    private ?array $statutOrigine = null;
    /** Script « de l'image » créé par le test (absent du dépôt) / "image" script created by the test (not in the repo) */
    private ?string $scriptImageCree = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->debs = dirname(__DIR__) . '/public/debs';
        @mkdir($this->debs . '/' . self::DIST, 0755, true);
    }

    protected function tearDown(): void
    {
        if ($this->statutOrigine !== null) {
            $em = $this->em();
            $st = $em->getRepository(ServeurStatut::class)->find(1);
            $st->setMenusVisibles($this->statutOrigine[0])->setOpenvpn($this->statutOrigine[1])->setWGPC($this->statutOrigine[2]);
            $em->flush();
            $this->statutOrigine = null;
        }
        $p = new AutoUpdatePlanning($this->debs, '/nonexistent');
        @unlink($p->dossier() . '/auto-update-99.04.sh');
        @unlink($p->dossier() . '/planning.json');
        foreach (glob($this->debs . '/' . self::DIST . '/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($this->debs . '/' . self::DIST);
        if ($this->scriptImageCree !== null) {
            @unlink($this->scriptImageCree);
            $this->scriptImageCree = null;
        }
        parent::tearDown();
    }

    // ------------------------------------------------------------------ journal général / general log

    public function testBilanDeVerificationRecopieDansLeJournal(): void
    {
        $this->client();
        $dir = dirname(__DIR__) . '/var/repo-manager';
        @mkdir($dir, 0775, true);
        $fin = time() - 120;
        file_put_contents($dir . '/prepare-dist-' . self::DIST . '.done', "$fin\nerror\nok|Dossier des paquets\nko|Cache apt-cacher-ng : /x introuvable\n");
        file_put_contents($dir . '/prepare-dist-' . self::DIST . '.par', "cles-admin\n");
        /** @var DistributionPreparation $p */
        $p = static::getContainer()->get(DistributionPreparation::class);
        $this->assertSame(1, $p->synchroniserJournal());
        $this->assertSame(0, $p->synchroniserJournal(), 'recopié une seule fois');
        @unlink($dir . '/journal-sync.json');
        $this->assertSame(0, $p->synchroniserJournal(), 'registre perdu (conteneur recréé) : pas de doublon');
        $log = $this->em()->getRepository(\App\Entity\Log::class)->findOneBy(['Module' => DistributionPreparation::MODULE_JOURNAL, 'Action' => 'Erreur'], ['id' => 'DESC']);
        $this->assertNotNull($log);
        $this->assertSame('cles-admin', $log->getUser());
        $this->assertStringContainsString(self::DIST . ' : vérification des dossiers et dépôts en erreur (1 ok, 1 ko) : Cache apt-cacher-ng', $log->getDetails());
        $this->assertSame($fin, $log->getDate()->getTimestamp(), 'date = fin de la vérification');
        $p->oublier(self::DIST);
        $this->assertFileDoesNotExist($dir . '/prepare-dist-' . self::DIST . '.par');
        $this->em()->remove($log);
        $this->em()->flush();
    }

    public function testTacheDeNuitSurLaPageDesDepots(): void
    {
        $client = $this->client();
        $dir = dirname(__DIR__) . '/var/repo-manager';
        @mkdir($dir, 0775, true);
        @unlink($dir . '/warm-nightly.journal');
        @unlink($dir . '/warm-nightly.running');
        @unlink($dir . '/warm-nightly.done');
        $this->em()->getConnection()->executeStatement("DELETE FROM log WHERE module = 'Statut des dépôts' AND user = 'repo-manager'");
        $client->request('GET', '/admin/gestions/rep/');
        $this->assertSelectorExists('.cerebro-nuit [data-etat="jamais"]');
        // Bilan réussi / Successful report
        $fin = time() - 3600;
        file_put_contents($dir . '/warm-nightly.done', "$fin\nok\n" . ($fin - 720) . "\nok|Mirroring apt-cacher-ng : 3 min\nok|Préchauffage Ubuntu_Noble_24.04 : 12 fichier(s) téléchargé(s), 40 s\nok|Nettoyage du cache : 5200 Mo -> 4800 Mo\n");
        $client->request('GET', '/admin/gestions/rep/');
        $html = (string) $client->getResponse()->getContent();
        $this->assertSelectorExists('.cerebro-nuit [data-etat="ok"]');
        // Même fuseau que l'affichage (twig.timezone) / same time zone as the display
        $affiche = (new \DateTimeImmutable('@' . $fin))->setTimezone(new \DateTimeZone('Europe/Paris'))->format('d/m/Y H:i');
        $this->assertStringContainsString('Dernière exécution le ' . $affiche, $html);
        $this->assertStringContainsString('(12 min)', $html);
        $this->assertStringContainsString('tout s&#039;est bien passé.', $html);
        $compter = fn () => (int) $this->em()->getConnection()->fetchOne("SELECT COUNT(*) FROM log WHERE module = 'Statut des dépôts' AND details LIKE 'Préchauffage de nuit terminé en 12 min%'");
        $this->assertSame(1, $compter(), 'recopié dans le journal');
        $client->request('GET', '/admin/gestions/rep/');
        @unlink($dir . '/warm-nightly.journal');
        $client->request('GET', '/admin/log/');
        $this->assertSame(1, $compter(), 'une seule fois, même registre perdu');
        // Bilan en erreur / Failed report
        $fin += 86400 - 3600 * 2;  // nuit suivante / next night
        $fin = min($fin, time() - 60);
        file_put_contents($dir . '/warm-nightly.done', "$fin\nerror\n" . ($fin - 60) . "\nok|Mirroring apt-cacher-ng : 1 min\nko|Préchauffage Ubuntu_Noble_24.04 : 3 fichier(s) impossible(s) à télécharger sur 15\n");
        $client->request('GET', '/admin/gestions/rep/');
        $this->assertSelectorExists('.cerebro-nuit [data-etat="erreur"]');
        $this->assertSelectorTextContains('.cerebro-nuit', '1 problème(s)');
        $this->assertSame(1, (int) $this->em()->getConnection()->fetchOne("SELECT COUNT(*) FROM log WHERE module = 'Statut des dépôts' AND action = 'Erreur' AND details LIKE '%impossible(s) à télécharger%'"));
        // En cours, puis trop ancien / Running, then too old
        file_put_contents($dir . '/warm-nightly.running', (string) time());
        $client->request('GET', '/admin/gestions/rep/');
        $this->assertSelectorExists('.cerebro-nuit [data-etat="en_cours"]');
        unlink($dir . '/warm-nightly.running');
        $vieux = time() - 40 * 3600;
        file_put_contents($dir . '/warm-nightly.done', "$vieux\nok\n" . ($vieux - 60) . "\nok|Mirroring apt-cacher-ng : 1 min\n");
        $client->request('GET', '/admin/gestions/rep/');
        $this->assertSelectorExists('.cerebro-nuit [data-etat="retard"]');
        foreach (['done', 'journal'] as $x) {
            @unlink($dir . '/warm-nightly.' . $x);
        }
        $this->em()->getConnection()->executeStatement("DELETE FROM log WHERE module = 'Statut des dépôts' AND user = 'repo-manager'");
    }

    public function testRetentionDuJournal(): void
    {
        $this->client();
        $em = $this->em();
        $vieux = (new \App\Entity\Log('test', 'Ajout', 'Test rétention', 'vieux'))->setDate(new \DateTimeImmutable('-400 days'));
        $recent = (new \App\Entity\Log('test', 'Ajout', 'Test rétention', 'récent'))->setDate(new \DateTimeImmutable('-10 days'));
        $em->persist($vieux);
        $em->persist($recent);
        $em->flush();
        $app = new \Symfony\Bundle\FrameworkBundle\Console\Application(static::$kernel);
        $t = new \Symfony\Component\Console\Tester\CommandTester($app->find('cerebro:journal:purger'));
        $t->execute(['--jours' => '365', '--dry-run' => true]);
        $this->assertMatchesRegularExpression('/[1-9]\d* entrée\(s\) seraient supprimées/', $t->getDisplay());
        $t->execute(['--jours' => '0']);
        $this->assertStringContainsString('Rétention illimitée', $t->getDisplay());
        $t->execute(['--jours' => '365']);
        $this->assertStringContainsString('supprimée(s)', $t->getDisplay());
        $em->clear();
        $restants = array_map(fn ($l) => $l->getDetails(), $em->getRepository(\App\Entity\Log::class)->findBy(['Module' => 'Test rétention']));
        $this->assertSame(['récent'], $restants);
        $t->execute(['--jours' => 'abc']);
        $this->assertSame(\Symfony\Component\Console\Command\Command::INVALID, $t->getStatusCode());
        foreach ($em->getRepository(\App\Entity\Log::class)->findBy(['Module' => 'Test rétention']) as $l) {
            $em->remove($l);
        }
        $em->flush();
    }

    // ------------------------------------------------------------------ planification / scheduling

    public function testNormalisationDesJoursEtHeures(): void
    {
        $this->assertSame('5', AutoUpdatePlanning::normaliserJour('vendredi'));
        $this->assertSame('1-5', AutoUpdatePlanning::normaliserJour('lundi-vendredi'));
        $this->assertSame('1,3,5', AutoUpdatePlanning::normaliserJour('Mon, wed,fri'));
        $this->assertSame('*', AutoUpdatePlanning::normaliserJour('*'));
        $this->assertNull(AutoUpdatePlanning::normaliserJour('bientôt'));
        $this->assertSame('09:10', AutoUpdatePlanning::normaliserHeure('9h10'));
        $this->assertNull(AutoUpdatePlanning::normaliserHeure('25:00'));
        $this->assertTrue(AutoUpdatePlanning::jourCorrespond('5-7', 0));
        $this->assertTrue(AutoUpdatePlanning::jourCorrespond('7', 0));
        $this->assertFalse(AutoUpdatePlanning::jourCorrespond('1-5', 6));
        $this->assertSame('lundi à vendredi', AutoUpdatePlanning::libelleJour('1-5'));
    }

    public function testControleDuScriptTeleverse(): void
    {
        $p = new AutoUpdatePlanning($this->debs, '/nonexistent');
        $ok = "#!/bin/bash\ndists=\"" . self::DIST . "\"\necho ok\n";
        $this->assertSame([], $p->controler('auto-update-99.04.sh', $ok, self::DIST)['erreurs']);
        $this->assertNotEmpty($p->controler('../x.sh', $ok, self::DIST)['erreurs'], 'nom refusé');
        $this->assertNotEmpty($p->controler('a.sh', "echo pas de shebang\n", self::DIST)['erreurs']);
        $this->assertNotEmpty($p->controler('a.sh', "#!/bin/bash\nif then fi\n", self::DIST)['erreurs'], 'syntaxe');
        $this->assertNotEmpty($p->controler('a.sh', "#!/bin/bash\r\necho\r\n", self::DIST)['erreurs'], 'CRLF');
        $this->assertNotEmpty($p->controler('a.sh', "#!/bin/bash\ndists=\"Ubuntu_Noble_24.04\"\n", self::DIST)['erreurs'], 'autre distribution');
        $this->assertNotEmpty($p->controler('a.sh', "#!/bin/bash\necho\n", self::DIST)['avertissements'], 'pas de ligne dists');
    }

    public function testPlanificationEtLancement(): void
    {
        // Aucun script auto-update n'est livré dans public/debs (ils sont déposés sur le serveur) : créé ici s'il manque
        // EN: no auto-update script ships in public/debs (they are put on the server): created here when missing
        $image = $this->debs . '/auto-update-24.04.sh';
        if (!is_file($image)) {
            file_put_contents($image, "#!/bin/bash\ndists=\"Ubuntu_Noble_24.04\"\n");
            $this->scriptImageCree = $image;
        }
        $env = tempnam(sys_get_temp_dir(), 'env');
        file_put_contents($env, "export AUTO_UPDATE_SCRIPT=auto-update-24.04.sh\nexport AUTO_UPDATE_DAY=5\nexport AUTO_UPDATE_TIME=09:10\n");
        $p = new AutoUpdatePlanning($this->debs, $env);
        $p->enregistrer('auto-update-99.04.sh', "#!/bin/bash\ndists=\"" . self::DIST . "\"\n", '1-5', '21:30', true, 'test');
        $scripts = array_column($p->scripts(), null, 'nom');
        $this->assertSame(self::DIST, $scripts['auto-update-99.04.sh']['dist']);
        $this->assertSame('pousse', $scripts['auto-update-99.04.sh']['source']);
        // Script de l'image planifié par le .env / Image script scheduled by the .env
        $this->assertSame('env', $scripts['auto-update-24.04.sh']['planif']);
        $this->assertSame('5', $scripts['auto-update-24.04.sh']['jour']);
        $mercredi = new \DateTimeImmutable('2026-11-04 21:30:00');
        $this->assertSame(['auto-update-99.04.sh'], array_column($p->aLancer($mercredi), 'nom'));
        $vendredi = new \DateTimeImmutable('2026-11-06 09:10:00');
        $this->assertSame(['auto-update-24.04.sh'], array_column($p->aLancer($vendredi), 'nom'));
        $p->planifier('auto-update-99.04.sh', '*', '21:30', false);
        $this->assertSame([], $p->aLancer($mercredi), 'désactivé');
        $this->assertSame(['auto-update-99.04.sh'], $p->oublierDistribution(self::DIST));
        @unlink($env);
    }

    // ------------------------------------------------------------------ page des systèmes / systems page

    public function testPageDesSystemesEtTeleversement(): void
    {
        $client = $this->client();
        $os = $this->os();
        $client->request('GET', '/admin/os/');
        $this->assertResponseIsSuccessful();
        $html = (string) $client->getResponse()->getContent();
        $this->assertStringContainsString('Vérifier / compléter', $html);
        $this->assertStringContainsString('Téléverser un script auto-update', $html);

        $tmp = tempnam(sys_get_temp_dir(), 'au');
        file_put_contents($tmp, "#!/bin/bash\ndists=\"" . self::DIST . "\"\necho test\n");
        $crawler = $client->request('GET', '/admin/os/');
        $token = $crawler->filter('form[action$="/admin/os/' . $os->getId() . '/auto-update"] input[name=_token]')->attr('value');
        $client->request('POST', '/admin/os/' . $os->getId() . '/auto-update',
            ['_token' => $token, 'jour' => 'jeudi', 'heure' => '20:15', 'actif' => '1'],
            ['script' => new UploadedFile($tmp, 'auto-update-99.04.sh', 'text/x-shellscript', null, true)]);
        $this->assertResponseRedirects('/admin/os/');
        $client->followRedirect();
        $html = (string) $client->getResponse()->getContent();
        $this->assertStringContainsString('auto-update-99.04.sh enregistré', $html);
        $this->assertStringContainsString('exécuté jeudi à 20:15', $html);
        $this->assertFileExists($this->debs . '/auto-update.d/auto-update-99.04.sh');
        $this->assertFileExists($this->debs . '/auto-update.d/.htaccess');
        $this->assertMatchesRegularExpression('#<option value="4" selected>jeudi</option>#', $html, 'jour affiché par son nom');
        $this->assertStringNotContainsString('name="jour" class="form-control', $html, 'plus de saisie du numéro');

        // Un seul script par distribution : un 2e nom remplace le 1er / One script per distribution
        $crawler = $client->request('GET', '/admin/os/');
        $token = $crawler->filter('form[action$="/admin/os/' . $os->getId() . '/auto-update"] input[name=_token]')->attr('value');
        $client->request('POST', '/admin/os/' . $os->getId() . '/auto-update',
            ['_token' => $token, 'jour' => '1-5', 'heure' => '06:00', 'actif' => '1'],
            ['script' => new UploadedFile($tmp, 'auto-update-99-bis.sh', 'text/x-shellscript', null, true)]);
        $client->followRedirect();
        $html = (string) $client->getResponse()->getContent();
        $this->assertStringContainsString('remplace auto-update-99.04.sh', $html);
        $this->assertFileDoesNotExist($this->debs . '/auto-update.d/auto-update-99.04.sh');
        /** @var AutoUpdatePlanning $p */
        $p = static::getContainer()->get(AutoUpdatePlanning::class);
        $this->assertSame(['auto-update-99-bis.sh'], array_column(array_filter($p->scripts(), fn ($s) => $s['dist'] === self::DIST), 'nom'));
        $this->assertStringContainsString('<option value="1-5" selected>du lundi au vendredi</option>', $html);
        $p->oublierDistribution(self::DIST);
        @unlink($tmp);
    }

    public function testImageMasqueeParLeScriptTeleverse(): void
    {
        $d = sys_get_temp_dir() . '/au1-' . getmypid();
        @mkdir($d . '/auto-update.d', 0755, true);
        file_put_contents($d . '/auto-update-24.04.sh', "#!/bin/bash\ndists=\"Ubuntu_Noble_24.04\"\n");
        file_put_contents($d . '/auto-update-22.04.sh', "#!/bin/bash\ndists=\"Ubuntu_Jammy_22.04\"\n");
        $p = new AutoUpdatePlanning($d, '/nonexistent');
        $r = $p->enregistrer('noble-maison.sh', "#!/bin/bash\necho\n", '5', '22:00', true, 'test', 'Ubuntu_Noble_24.04');
        $this->assertSame(['auto-update-24.04.sh'], $r);
        $noms = array_column($p->scripts(), 'nom');
        sort($noms);
        $this->assertSame(['auto-update-22.04.sh', 'noble-maison.sh'], $noms, 'image Noble masquée, Jammy intacte');
        $this->assertSame(['noble-maison.sh'], array_column($p->aLancer(new \DateTimeImmutable('2026-11-06 22:00')), 'nom'));
        $p->revenirImage('noble-maison.sh');
        $noms = array_column($p->scripts(), 'nom');
        sort($noms);
        $this->assertSame(['auto-update-22.04.sh', 'auto-update-24.04.sh'], $noms, 'retrait : l\'image revient');
        shell_exec('rm -rf ' . escapeshellarg($d));
    }

    public function testNomDeDistributionControle(): void
    {
        $this->assertTrue(DistributionPreparation::nomValide('Ubuntu_Noble_24.04'));
        $this->assertTrue(DistributionPreparation::nomValide('Debian_Trixie_13'));
        $this->assertFalse(DistributionPreparation::nomValide('Ubuntu 24.04'));
        $this->assertFalse(DistributionPreparation::nomValide('noble'));
    }

    // ------------------------------------------------------------------ cerebro-cli

    public function testModulesSelonLesMenus(): void
    {
        $this->client();
        $this->statut(['imprimantes', 'partages', 'vpn', 'certificats', 'applications', 'debs'], openvpn: false, wgpc: true);
        /** @var CerebroCliBuilder $b */
        $b = static::getContainer()->get(CerebroCliBuilder::class);
        $m = $b->modules();
        $this->assertTrue($m['print']['inclus']);
        $this->assertTrue($m['wireguard']['inclus']);
        $this->assertFalse($m['openvpn']['inclus'], 'type OpenVPN inactif');
        $this->assertFalse($m['home']['inclus'], 'menu Bureau masqué');
        $this->assertFalse($m['token']['inclus'], 'menu Tokens masqué');
        $this->assertTrue($m['acces']['inclus'], 'socle toujours inclus');
        $d = $b->dependances($m);
        $this->assertContains('cups-client', $d['depends']);
        $this->assertContains('wireguard-tools', $d['depends']);
        $this->assertNotContains('openvpn', $d['depends']);
        $this->assertContains('autofs', $d['depends']);
        $this->assertNotContains('libpam-u2f', $d['depends'], 'menu Tokens masqué');

        $this->statut(['tokens'], openvpn: false, wgpc: false);
        $this->assertContains('libpam-u2f', $b->dependances($b->modules())['depends'], 'token actif : libpam-u2f en Depends');
    }

    public function testNumerotationAnneeMois(): void
    {
        $this->client();
        /** @var CerebroCliBuilder $b */
        $b = static::getContainer()->get(CerebroCliBuilder::class);
        $this->assertMatchesRegularExpression('/^2031\.03\.\d+$/', $b->prochaineVersion(new \DateTimeImmutable('2031-03-15')));
        $this->assertSame('2031.03.1', $b->prochaineVersion(new \DateTimeImmutable('2031-03-15')), 'nouveau mois : build 1');
        $this->assertMatchesRegularExpression('/^' . date('Y\.m') . '\.\d+$/', $b->prochaineVersion());
        $this->assertTrue(version_compare('2026.11.1', '86.4', '>'), 'supérieure aux anciennes versions');
        $this->assertSame(0, (int) shell_exec('dpkg --compare-versions 2026.11.1 gt 86.4; echo $?'), 'dpkg : mise à jour depuis 86.x');
    }

    public function testConstructionDuPaquet(): void
    {
        $client = $this->client();
        $this->os();
        $this->statut(['certificats', 'debs'], openvpn: true, wgpc: false);
        /** @var CerebroCliBuilder $b */
        $b = static::getContainer()->get(CerebroCliBuilder::class);
        $version = $b->prochaineVersion();
        $crawler = $client->request('GET', '/admin/cerebro-cli/');
        $this->assertResponseIsSuccessful();
        $token = $crawler->filter('form[action$="/admin/cerebro-cli/construire"] input[name=_token]')->attr('value');
        $client->request('POST', '/admin/cerebro-cli/construire', ['_token' => $token]);
        $this->assertResponseRedirects('/admin/cerebro-cli/');
        $client->followRedirect();
        $this->assertStringContainsString('cerebro-cli ' . $version . ' construit', (string) $client->getResponse()->getContent());

        // Téléchargement (sans symfony/mime : type fixé) / Download (no symfony/mime: fixed type)
        ob_start();
        $client->request('GET', '/admin/cerebro-cli/telecharger/' . $version);
        ob_end_clean();
        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Content-Type', 'application/vnd.debian.binary-package');
        $this->assertStringContainsString('cerebro-cli_' . $version . '_all.deb', (string) $client->getResponse()->headers->get('Content-Disposition'));
        $client->request('GET', '/admin/cerebro-cli/');
        $this->assertStringContainsString('cerebro-cli ' . $version . ' (modules', (string) $client->getResponse()->getContent(), 'historique issu du journal général');

        $deb = $this->debs . '/' . self::DIST . '/cerebro-cli_' . $version . '_all.deb';
        $this->assertFileExists($deb);
        $control = shell_exec('dpkg-deb -f ' . escapeshellarg($deb));
        $this->assertStringContainsString('Version: ' . $version, $control);
        $this->assertStringContainsString('libnss3-tools', $control);
        $this->assertStringNotContainsString('autofs', $control, 'partages masqués : pas d\'autofs');
        $this->assertStringNotContainsString('openvpn', $control, 'menu VPN masqué');
        $contenu = shell_exec('dpkg-deb -c ' . escapeshellarg($deb));
        $this->assertStringContainsString('certificate-management/admin-certificate.sh', $contenu);
        $this->assertStringNotContainsString('token-management', $contenu, 'menu Tokens masqué');
        $this->assertStringContainsString('acces-management/admin-acces.sh', $contenu);
        $this->assertStringNotContainsString('print-management', $contenu);
        $this->assertStringNotContainsString('share-management', $contenu);
        $this->assertStringNotContainsString('.gitkeep', $contenu);
        $this->assertStringContainsString('./cerebro_cli/cli/policy-admin/', $contenu, 'dossiers vides présents');
        $tmp = sys_get_temp_dir() . '/cli-' . getmypid();
        shell_exec('rm -rf ' . escapeshellarg($tmp) . '; dpkg-deb -e ' . escapeshellarg($deb) . ' ' . escapeshellarg($tmp));
        $preinst = (string) file_get_contents($tmp . '/preinst');
        $this->assertStringContainsString('modules_inclus="acces password keyring certificate repository"', $preinst);
        $this->assertStringContainsString('pam_u2f_cleanup', $preinst, 'retrait sûr du module token');
        shell_exec('rm -rf ' . escapeshellarg($tmp));
        // Inscrit dans la gestion des debs / Registered in the debs management
        $em = $this->em();
        $os = $em->getRepository(OS::class)->findOneBy(['System' => self::DIST]);
        $this->assertNotNull($em->getRepository(Debs::class)->findOneBy(['Name' => 'cerebro-cli', 'Version' => $version, 'System' => $os]));
    }

    /**
     * Mise à jour automatique des postes (cerebro-desktop-update) : absente par défaut, incluse et activée avec ses
     * réglages, valeurs dangereuses refusées, réglages gardés quand on change les dépôts.
     * EN: automatic computer update: missing by default, included and enabled with its settings, unsafe values refused.
     */
    public function testMiseAJourDesPostesDansLePaquet(): void
    {
        $client = $this->client();
        $this->os();
        $this->statut(['debs'], openvpn: false, wgpc: false);
        /** @var CerebroCliBuilder $b */
        $b = static::getContainer()->get(CerebroCliBuilder::class);
        $fichier = dirname(__DIR__) . '/var/cerebro-cli/options.json';
        $avant = @file_get_contents($fichier);
        try {
            @unlink($fichier);
            $this->assertSame('non', $b->options()['desktop_update'], 'absente par défaut');
            $this->assertNotContains('fping', $b->dependances($b->modules())['depends']);
            $crawler = $client->request('GET', '/admin/cerebro-cli/');
            $this->assertSelectorExists('input[name=desktop_update][value=non][checked]');
            $token = $crawler->filter('form[action$="/admin/cerebro-cli/desktop-update"] input[name=_token]')->attr('value');

            // Mail obligatoire, valeur avec guillemet refusée : rien n'est enregistré / Mail required, quote refused
            $client->request('POST', '/admin/cerebro-cli/desktop-update', ['_token' => $token, 'desktop_update' => 'auto', 'reglages' => ['from_admin_mail' => '']]);
            $this->assertSame('non', $b->options()['desktop_update']);
            $client->request('POST', '/admin/cerebro-cli/desktop-update', ['_token' => $token, 'desktop_update' => 'auto',
                'reglages' => ['from_admin_mail' => 'alertes@exemple.fr', 'url_etat_depot' => "https://x.exemple.fr/'; rm -rf /"]]);
            $this->assertSame('non', $b->options()['desktop_update'], 'injection refusée');

            $client->request('POST', '/admin/cerebro-cli/desktop-update', ['_token' => $token, 'desktop_update' => 'auto', 'reglages' => [
                'from_admin_mail' => 'alertes@exemple.fr', 'jours_recherche' => ['4', '2', '9'], 'heures_soir_liste' => '21 22',
                'hote_interne' => 'intranet.exemple.fr', 'url_etat_depot' => 'https://x.exemple.fr/{version}/repo-status/{type}', 'free_space_limit' => '8G']]);
            $this->assertResponseRedirects('/admin/cerebro-cli/');
            $o = $b->options();
            $this->assertSame('auto', $o['desktop_update']);
            $this->assertSame('2 4', $o['reglages']['jours_recherche']);
            $this->assertContains('fping', $b->dependances($b->modules())['depends']);

            // Changer les dépôts garde la mise à jour des postes / Changing repositories keeps the computer update
            $b->enregistrerOptions('unique');
            $this->assertSame('auto', $b->options()['desktop_update']);
            $b->enregistrerOptions('multi');

            $r = $b->construire('test');
            $this->assertSame('auto', $r['desktop_update']);
            $deb = $r['fichier'];
            $this->assertStringContainsString('fping', (string) shell_exec('dpkg-deb -f ' . escapeshellarg($deb) . ' Depends'));
            $tmp = sys_get_temp_dir() . '/du-' . getmypid();
            shell_exec('rm -rf ' . escapeshellarg($tmp) . '; dpkg-deb -x ' . escapeshellarg($deb) . ' ' . escapeshellarg($tmp));
            $this->assertFileExists($tmp . '/cerebro_cli/desktop-update/cerebro-desktop-update');
            $this->assertSame("auto\n", file_get_contents($tmp . '/cerebro_cli/cli/desktop-update.mode'));
            $conf = (string) file_get_contents($tmp . '/cerebro_cli/cli/desktop-update.conf');
            $this->assertStringContainsString("to_admin_mail='alertes@exemple.fr'", $conf);
            $this->assertStringContainsString("jours_recherche='2 4'", $conf);
            $this->assertStringContainsString("url_etat_depot='https://x.exemple.fr/{version}/repo-status/{type}'", $conf);
            // Le script lit ces réglages : syntaxe du fichier vérifiée par bash / The script reads them: bash syntax check
            exec('bash -n ' . escapeshellarg($tmp . '/cerebro_cli/cli/desktop-update.conf'), $out, $rc);
            $this->assertSame(0, $rc);
            shell_exec('rm -rf ' . escapeshellarg($tmp));

            // Retirée : ni script ni réglages dans le paquet suivant / Removed: neither script nor settings
            $client->request('POST', '/admin/cerebro-cli/desktop-update', ['_token' => $token, 'desktop_update' => 'non', 'reglages' => ['from_admin_mail' => 'alertes@exemple.fr']]);
            $this->assertSame('non', $b->options()['desktop_update'], (string) $client->getResponse()->getContent());
            $r = $b->construire('test');
            $contenu = (string) shell_exec('dpkg-deb -c ' . escapeshellarg($r['fichier']));
            $this->assertStringNotContainsString('desktop-update', $contenu);
        } finally {
            $avant === false ? @unlink($fichier) : file_put_contents($fichier, $avant);
        }
    }

    /** Dépôts des postes (plusieurs selon le site / unique) : réglé sur la page, fixé dans le paquet à sa construction */
    public function testDepotsDesPostesFixesDansLePaquet(): void
    {
        $client = $this->client();
        $this->os();
        $this->statut(['debs'], openvpn: false, wgpc: false);
        /** @var CerebroCliBuilder $b */
        $b = static::getContainer()->get(CerebroCliBuilder::class);
        $fichier = dirname(__DIR__) . '/var/cerebro-cli/options.json';
        $avant = @file_get_contents($fichier);
        try {
            @unlink($fichier);
            $this->assertSame('multi', $b->options()['depots'], 'par défaut : fonctionnement historique');
            $crawler = $client->request('GET', '/admin/cerebro-cli/');
            $this->assertSelectorExists('input[name=depots][value=multi][checked]');
            $token = $crawler->filter('form[action$="/admin/cerebro-cli/options"] input[name=_token]')->attr('value');

            $client->request('POST', '/admin/cerebro-cli/options', ['_token' => $token, 'depots' => 'inconnu']);
            $this->assertResponseRedirects('/admin/cerebro-cli/');
            $this->assertSame('multi', $b->options()['depots'], 'valeur inconnue refusée');

            $client->request('POST', '/admin/cerebro-cli/options', ['_token' => $token, 'depots' => 'unique']);
            $this->assertResponseRedirects('/admin/cerebro-cli/');
            $this->assertSame('unique', $b->options()['depots']);
            $crawler = $client->followRedirect();
            $this->assertSelectorExists('input[name=depots][value=unique][checked]');

            // Construction : fichier repo-mode dans le paquet, mode gardé dans l'historique
            $version = $b->prochaineVersion();
            $token = $crawler->filter('form[action$="/admin/cerebro-cli/construire"] input[name=_token]')->attr('value');
            $client->request('POST', '/admin/cerebro-cli/construire', ['_token' => $token]);
            $this->assertResponseRedirects('/admin/cerebro-cli/');
            $deb = $this->debs . '/' . self::DIST . '/cerebro-cli_' . $version . '_all.deb';
            $this->assertFileExists($deb);
            $mode = shell_exec('dpkg-deb --fsys-tarfile ' . escapeshellarg($deb) . ' | tar -xO ./cerebro_cli/cli/repo-mode');
            $this->assertSame("unique\n", $mode);
            $this->assertSame('unique', $b->historique()[0]['depots']);
            $client->request('GET', '/admin/cerebro-cli/');
            $this->assertSelectorTextContains('.cli', 'dépôt unique');
        } finally {
            $avant === false ? @unlink($fichier) : file_put_contents($fichier, $avant);
        }
    }

    // ------------------------------------------------------------------ outils / helpers

    private function client(): KernelBrowser
    {
        static::ensureKernelShutdown();
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $compte = $em->getRepository(Compte::class)->findOneBy(['identifiant' => 'cles-admin']);
        if (!$compte) {
            $compte = (new Compte())->setIdentifiant('cles-admin')->setSource(Compte::SOURCE_LOCAL)->setSuperAdmin(true);
            $em->persist($compte);
            $em->flush();
        }
        $client->loginUser($compte);

        return $client;
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    private function os(): OS
    {
        $em = $this->em();
        $os = $em->getRepository(OS::class)->findOneBy(['System' => self::DIST]);
        if (!$os) {
            $os = (new OS())->setSystem(self::DIST);
            $em->persist($os);
            $em->flush();
        }

        return $os;
    }

    private function statut(array $menus, bool $openvpn, bool $wgpc): void
    {
        $em = $this->em();
        $s = $em->getRepository(ServeurStatut::class)->find(1);
        if (!$s) {
            $this->markTestSkipped('pas de ligne ServeurStatut dans la base de test');
        }
        $this->statutOrigine ??= [$s->getMenusVisibles(), (bool) $s->getOpenvpn(), (bool) $s->getWGPC()];
        $s->setMenusVisibles($menus)->setOpenvpn($openvpn)->setWGPC($wgpc);
        $em->flush();
    }
}
