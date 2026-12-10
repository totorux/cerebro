<?php

namespace App\Tests;

use App\Entity\Compte;
use App\Entity\DesktopConf;
use App\Entity\ImprimantesModeles;
use App\Entity\OfficePlace;
use App\Entity\OS;
use App\Entity\Printer;
use App\Entity\Services;
use App\Service\DonneesDemo;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Suppression d'un OS dont des ressources sont encore attribuées : écran de choix de l'OS cible, réattribution
 * (configuration de bureau d'un groupe, modèle d'imprimante avec imprimante), suppression des ressources libres.
 * EN: removal of an OS whose resources are still assigned: target OS screen, reassignment, free resources removed.
 */
class SuppressionOsTest extends WebTestCase
{
    private const SYSTEME = 'Ubuntu_Testsuppr_99.04';

    public function testReattributionPuisSuppression(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $demo = static::getContainer()->get(DonneesDemo::class);
        if ($demo->baseVide()) {
            $demo->charger();
        }
        $cible = $em->getRepository(OS::class)->findOneBy(['System' => 'Ubuntu_Noble_24.04']);
        $groupe = $em->getRepository(Services::class)->findOneBy([]);
        $bureau = $em->getRepository(OfficePlace::class)->findOneBy([]);
        if ($cible === null || $groupe === null || $bureau === null) {
            $this->markTestSkipped('Base de test sans les données de démonstration.');
        }

        // OS à supprimer et ses ressources / OS to remove and its resources
        $os = (new OS())->setSystem(self::SYSTEME);
        $em->persist($os);
        $confGroupe = (new DesktopConf())->setName('Fond test suppression')->setSyspath('/etc/x')->setFilefield('f')->setFieldvalue('v')->setScript('s.sh')->setOs($os)->addGroupe($groupe);
        $confLibre = (new DesktopConf())->setName('Conf libre test')->setSyspath('/etc/y')->setFilefield('f')->setFieldvalue('v')->setScript('s.sh')->setOs($os);
        $modele = (new ImprimantesModeles())->setRef('T-1')->setNom('Modèle test suppression')->setOs($os);
        $modeleLibre = (new ImprimantesModeles())->setRef('T-2')->setNom('Modèle libre test')->setOs($os);
        $imprimante = (new Printer())->setInventoryNumber('INV-T')->setName('IMP_TEST_SUPPR')->setOffice($bureau)->setIpAddress('10.99.0.1')->setModel($modele)->setPublished(true);
        foreach ([$confGroupe, $confLibre, $modele, $modeleLibre, $imprimante] as $e) {
            $em->persist($e);
        }
        $em->flush();
        $id = $os->getId();
        $ids = ['conf' => $confGroupe->getId(), 'confLibre' => $confLibre->getId(), 'modele' => $modele->getId(), 'modeleLibre' => $modeleLibre->getId(), 'imprimante' => $imprimante->getId()];
        $running = static::getContainer()->getParameter('kernel.project_dir') . '/var/repo-manager/remove-dist-' . self::SYSTEME . '.running';

        try {
            $compte = $em->getRepository(Compte::class)->findOneBy(['identifiant' => 'test-suppr-os'])
                ?? (new Compte())->setIdentifiant('test-suppr-os')->setSource(Compte::SOURCE_LOCAL)->setSuperAdmin(true);
            $em->persist($compte);
            $em->flush();
            $client->loginUser($compte);
            // Entités relues depuis la base, comme dans une vraie requête / Entities read back from the database, as in a real request
            $em->clear();

            // Liste : le bouton mène à l'écran de réattribution / List: the button leads to the reassignment screen
            $crawler = $client->request('GET', '/admin/os/');
            $this->assertCount(1, $crawler->filter('a[href$="/admin/os/' . $id . '/supprimer"]'));

            // Écran : ressources attribuées seulement, OS supprimé absent de la liste / Screen: assigned resources only
            $crawler = $client->request('GET', '/admin/os/' . $id . '/supprimer');
            $this->assertResponseIsSuccessful();
            $html = (string) $client->getResponse()->getContent();
            $this->assertStringContainsString('Fond test suppression', $html);
            $this->assertStringContainsString('Modèle test suppression', $html);
            $this->assertStringNotContainsString('Conf libre test', $html);
            $this->assertCount(0, $crawler->filter('#cible option[value="' . $id . '"]'));

            // Sans OS cible : retour à l'écran, rien de supprimé / Without target: back to the screen, nothing removed
            $token = $crawler->filter('#form-supprimer-os input[name=_token]')->attr('value');
            $client->request('POST', '/admin/os/' . $id, ['_token' => $token]);
            $this->assertResponseRedirects('/admin/os/' . $id . '/supprimer');
            $em->clear();
            $this->assertNotNull($em->getRepository(OS::class)->find($id));

            // Réattribution à Noble puis suppression / Reassignment to Noble then removal
            $client->request('POST', '/admin/os/' . $id, ['_token' => $token, 'cible' => $cible->getId()]);
            $this->assertResponseRedirects('/admin/os/');
            $em->clear();
            $this->assertNull($em->getRepository(OS::class)->find($id), 'OS supprimé');
            $this->assertSame($cible->getId(), $em->getRepository(DesktopConf::class)->find($ids['conf'])?->getOs()?->getId(), 'configuration réattribuée');
            $this->assertSame($cible->getId(), $em->getRepository(ImprimantesModeles::class)->find($ids['modele'])?->getOs()?->getId(), 'modèle réattribué');
            $this->assertNotNull($em->getRepository(Printer::class)->find($ids['imprimante']), 'imprimante conservée');
            $this->assertNull($em->getRepository(DesktopConf::class)->find($ids['confLibre']), 'configuration libre supprimée');
            $this->assertNull($em->getRepository(ImprimantesModeles::class)->find($ids['modeleLibre']), 'modèle libre supprimé');
        } finally {
            @unlink($running);
            $em->clear();
            foreach ([[Printer::class, $ids['imprimante']], [DesktopConf::class, $ids['conf']], [DesktopConf::class, $ids['confLibre']], [ImprimantesModeles::class, $ids['modele']], [ImprimantesModeles::class, $ids['modeleLibre']], [OS::class, $id]] as [$classe, $cle]) {
                if ($e = $em->getRepository($classe)->find($cle)) {
                    $em->remove($e);
                    $em->flush();
                }
            }
        }
    }
}
