<?php

namespace App\Tests;

use App\Entity\Compte;
use App\Entity\ImprimantesModeles;
use App\Entity\ImprimantesPilotes;
use App\Entity\Log;
use App\Entity\OS;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Ajout de plusieurs configurations à un modèle d'imprimante en une fois, refus ligne par ligne,
 * et journal détaillé des modifications du modèle.
 * EN: several configurations added to a printer model at once, per-row rejections, detailed model change log.
 */
class ConfigurationsImprimanteTest extends WebTestCase
{
    private function ppd(string $nom, string $contenu): UploadedFile
    {
        $f = tempnam(sys_get_temp_dir(), 'ppd');
        file_put_contents($f, $contenu);

        return new UploadedFile($f, $nom, 'application/octet-stream', null, true);
    }

    public function testAjoutMultipleEtJournal(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $os = $em->getRepository(OS::class)->findOneBy([]);
        if ($os === null) {
            $this->markTestSkipped('Base de test sans OS.');
        }
        $modele = (new ImprimantesModeles())->setRef('TEST-CONF')->setNom('0')->setOs($os);
        $em->persist($modele);
        $existant = (new ImprimantesPilotes())->setModeles($modele)->setNom('NB')->setPpd('TEST-CONF-x-NB.ppd')->setHash('x');
        $em->persist($existant);
        $compte = $em->getRepository(Compte::class)->findOneBy(['identifiant' => 'test-configurations'])
            ?? (new Compte())->setIdentifiant('test-configurations')->setSource(Compte::SOURCE_LOCAL)->setSuperAdmin(true);
        $em->persist($compte);
        $em->flush();
        $id = $modele->getId();
        $client->loginUser($compte);
        $em->clear();
        $dossier = static::getContainer()->getParameter('ppd_directory');

        try {
            // Page : une ligne vide au départ, pas de nombre maximal / Page: one empty row, no maximum
            $crawler = $client->request('GET', '/admin/imprimantes-pilotes/modele/' . $id);
            $this->assertResponseIsSuccessful();
            $this->assertCount(1, $crawler->filter('.cerebro-ligne-config'));
            $token = $crawler->filter('#form-configurations input[name=_token]')->attr('value');

            $valide = "*PPD-Adobe: \"4.3\"\n*NickName: \"Test\"\n";
            $client->request('POST', '/admin/imprimantes-pilotes/modele/' . $id, [
                '_token' => $token,
                'noms' => ['Couleur', 'NB', 'Faux', 'Recto verso', '', 'Bac4'],
            ], ['ppds' => [
                $this->ppd('couleur.ppd', $valide),
                $this->ppd('nb.ppd', $valide),        // nom déjà pris / name already used
                $this->ppd('faux.ppd', "pas un ppd"), // pas un PPD / not a PPD
                $this->ppd('duplex.ppd', $valide),
                $this->ppd('vide.ppd', $valide),      // ligne sans nom : ignorée / no name: ignored
                $this->ppd('bac4.ppd', $valide),      // plus de maximum : ajoutée / no maximum: added
            ]]);
            $this->assertResponseRedirects('/admin/imprimantes-modeles/' . $id);
            $crawler = $client->followRedirect();
            $html = (string) $client->getResponse()->getContent();
            $this->assertStringContainsString('3 configuration(s) ajoutée(s)', $html);
            $this->assertStringContainsString('« NB » existe déjà', $html);
            $this->assertStringContainsString('« faux.ppd » n&#039;est pas un fichier PPD', $html);
            $this->assertStringNotContainsString('nombre maximal', $html);

            $em->clear();
            $noms = array_map(fn ($p) => $p->getNom(), $em->getRepository(ImprimantesPilotes::class)->findBy(['Modeles' => $id], ['Nom' => 'ASC']));
            $this->assertSame(['Bac4', 'Couleur', 'NB', 'Recto_verso'], $noms);
            $this->assertSame(4, $em->getRepository(ImprimantesModeles::class)->find($id)->getNbConfigurations());
            $this->assertFileExists($dossier . '/TEST-CONF-' . $os->getSystem() . '-Couleur.ppd');

            // Toujours possible d'en ajouter / still possible to add more
            $crawler = $client->request('GET', '/admin/imprimantes-pilotes/modele/' . $id);
            $this->assertCount(1, $crawler->filter('#form-configurations'));

            // Modifier une configuration depuis cette page, puis retour sur la page / Edit a configuration, back to the page
            $em->clear();
            $couleur = $em->getRepository(ImprimantesPilotes::class)->findOneBy(['Modeles' => $id, 'Nom' => 'Couleur']);
            $lien = $crawler->filter('a[href*="/admin/imprimantes-pilotes/' . $couleur->getId() . '/edit"]');
            $this->assertCount(1, $lien);
            $crawler = $client->request('GET', $lien->attr('href'));
            $nom = $crawler->filter('input[name$="[Nom]"]');
            $form = $nom->ancestors()->filter('form')->form();
            $form[$nom->attr('name')] = 'Couleur_A4';
            $client->submit($form);
            $this->assertResponseRedirects('/admin/imprimantes-pilotes/modele/' . $id);

            // Supprimer une configuration depuis cette page, puis retour sur la page / Delete one, back to the page
            $crawler = $client->request('GET', '/admin/imprimantes-pilotes/modele/' . $id);
            $nb = $em->getRepository(ImprimantesPilotes::class)->findOneBy(['Modeles' => $id, 'Nom' => 'NB']);
            $suppr = $crawler->filter('#supprimer-configuration-' . $nb->getId())->form();
            $client->submit($suppr);
            $this->assertResponseRedirects('/admin/imprimantes-pilotes/modele/' . $id);
            $em->clear();
            $noms = array_map(fn ($p) => $p->getNom(), $em->getRepository(ImprimantesPilotes::class)->findBy(['Modeles' => $id], ['Nom' => 'ASC']));
            $this->assertSame(['Bac4', 'Couleur_A4', 'Recto_verso'], $noms);

            // Modification du modèle : plus de champ « bacs », journal avec avant → après / Model edit: no trays field
            $crawler = $client->request('GET', '/admin/imprimantes-modeles/' . $id . '/edit');
            $this->assertCount(0, $crawler->filter('input[name$="[Numbac]"]'));
            $ref = $crawler->filter('input[name$="[Ref]"]');
            $form = $ref->ancestors()->filter('form')->form();
            $form[$ref->attr('name')] = 'TEST-CONF2';
            $client->submit($form);
            $em->clear();
            $derniere = $em->getRepository(Log::class)->findOneBy([], ['id' => 'DESC']);
            $this->assertStringContainsString('référence TEST-CONF → TEST-CONF2', (string) $derniere->getDetails());
        } finally {
            $em->clear();
            foreach ($em->getRepository(ImprimantesPilotes::class)->findBy(['Modeles' => $id]) as $p) {
                @unlink($dossier . '/' . $p->getPpd());
                $em->remove($p);
            }
            if ($m = $em->getRepository(ImprimantesModeles::class)->find($id)) {
                $em->remove($m);
            }
            $em->flush();
        }
    }
}
