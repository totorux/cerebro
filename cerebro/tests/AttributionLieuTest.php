<?php

namespace App\Tests;

use App\Entity\Compte;
use App\Entity\OfficePlace;
use App\Entity\Ordinateur;
use App\Entity\Printer;
use App\Service\DonneesDemo;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Attribution des imprimantes et des postes depuis la fiche d'un lieu : un élément ajouté quitte son lieu,
 * un élément retiré passe dans EnAttente ; pas d'attribution depuis EnAttente.
 * EN: assignment of printers and computers from a place page; removed items go to EnAttente.
 */
class AttributionLieuTest extends WebTestCase
{
    public function testAjoutEtRetrait(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $demo = static::getContainer()->get(DonneesDemo::class);
        if ($demo->baseVide()) {
            $demo->charger();
        }
        $lieux = array_values(array_filter($em->getRepository(OfficePlace::class)->findAll(), fn ($l) => strcasecmp((string) $l->getName(), 'EnAttente') !== 0 && $l->getPrinters()->count() > 0 && $l->getOrdinateurs()->count() > 0));
        if (count($lieux) < 2) {
            $this->markTestSkipped('Base de test sans les données de démonstration.');
        }
        [$lieu, $autre] = $lieux;
        $idLieu = $lieu->getId();
        $impGardee = $lieu->getPrinters()->first()->getId();
        $impRetiree = $lieu->getPrinters()->count() > 1 ? $lieu->getPrinters()->get(1)->getId() : null;
        $impAjoutee = $autre->getPrinters()->first()->getId();
        $pcsLieu = array_map(fn ($o) => $o->getId(), $lieu->getOrdinateurs()->toArray());
        $pcAjoute = $autre->getOrdinateurs()->first()->getId();
        $avant = ['imp' => [$impGardee => $idLieu, $impAjoutee => $autre->getId()] + ($impRetiree ? [$impRetiree => $idLieu] : []),
                  'pc' => array_fill_keys($pcsLieu, $idLieu) + [$pcAjoute => $autre->getId()]];

        $compte = $em->getRepository(Compte::class)->findOneBy(['identifiant' => 'test-attribution'])
            ?? (new Compte())->setIdentifiant('test-attribution')->setSource(Compte::SOURCE_LOCAL)->setSuperAdmin(true);
        $em->persist($compte);
        $em->flush();
        $client->loginUser($compte);
        $em->clear();

        try {
            $crawler = $client->request('GET', '/admin/office/' . $idLieu);
            $this->assertResponseIsSuccessful();
            $this->assertCount(1, $crawler->filter('#attribuer-imprimantes select[name="ids[]"]'));
            $this->assertCount(1, $crawler->filter('#attribuer-postes select[name="ids[]"]'));

            // Imprimantes : on garde la 1re, on retire la 2e, on ajoute celle d'un autre lieu
            $form = $crawler->filter('#attribuer-imprimantes form')->form();
            $client->request('POST', $form->getUri(), ['_token' => $form->get('_token')->getValue(), 'ids' => [$impGardee, $impAjoutee]]);
            $this->assertResponseRedirects('/admin/office/' . $idLieu);
            // Postes : tous gardés + un ajouté
            $form = $crawler->filter('#attribuer-postes form')->form();
            $client->request('POST', $form->getUri(), ['_token' => $form->get('_token')->getValue(), 'ids' => array_merge($pcsLieu, [$pcAjoute])]);

            $em->clear();
            $this->assertSame($idLieu, $em->getRepository(Printer::class)->find($impAjoutee)->getOffice()->getId(), 'imprimante ajoutée');
            $this->assertSame($idLieu, $em->getRepository(Printer::class)->find($impGardee)->getOffice()->getId(), 'imprimante gardée');
            if ($impRetiree) {
                $this->assertSame(0, strcasecmp('EnAttente', (string) $em->getRepository(Printer::class)->find($impRetiree)->getOffice()->getName()), 'imprimante retirée vers EnAttente');
            }
            $this->assertSame($idLieu, $em->getRepository(Ordinateur::class)->find($pcAjoute)->getOffice()->getId(), 'poste ajouté');

            // Page de modification : mêmes fenêtres, retour sur cette page / Edit page: same windows, back to it
            $crawler = $client->request('GET', '/admin/office/' . $idLieu . '/edit');
            $this->assertResponseIsSuccessful();
            $form = $crawler->filter('#attribuer-postes form')->form();
            $this->assertSame('edit', $form->get('retour')->getValue());
            $client->request('POST', $form->getUri(), ['_token' => $form->get('_token')->getValue(), 'retour' => 'edit', 'ids' => array_merge($pcsLieu, [$pcAjoute])]);
            $this->assertResponseRedirects('/admin/office/' . $idLieu . '/edit');

                        // Pas d'attribution depuis EnAttente / No assignment from EnAttente
            $attente = $em->getRepository(OfficePlace::class)->findOneBy(['Name' => 'EnAttente']);
            $crawler = $client->request('GET', '/admin/office/' . $attente->getId());
            $this->assertCount(0, $crawler->filter('#attribuer-imprimantes'));
        } finally {
            // Remise en état / Restore
            $em->clear();
            foreach (['imp' => Printer::class, 'pc' => Ordinateur::class] as $k => $classe) {
                foreach ($avant[$k] as $id => $lieuId) {
                    $em->getRepository($classe)->find($id)?->setOffice($em->getRepository(OfficePlace::class)->find($lieuId));
                }
            }
            $em->flush();
        }
    }
}
