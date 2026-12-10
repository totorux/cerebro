<?php

namespace App\Tests;

use App\Entity\Applications;
use App\Entity\Compte;
use App\Entity\Partages;
use App\Entity\ServeurStatut;
use App\Entity\Services;
use App\Entity\Utilisateurs;
use App\Service\DonneesDemo;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Utilisateurs d'un groupe attribués depuis la page du groupe : l'ajout garde les autres groupes,
 * le retrait n'enlève que ce groupe.
 * EN: users of a group assigned from the group page: adding keeps the other groups, removing only this one.
 */
class AttributionGroupeTest extends WebTestCase
{
    /** Configurations du poste affichées seulement si la section « Bureau » du menu l'est / Shown only with the menu section */
    public function testConfigurationsSelonLeMenu(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $groupe = $em->getRepository(Services::class)->findOneBy([]);
        if ($groupe === null) {
            $this->markTestSkipped('Base de test sans groupe.');
        }
        // Statut du serveur (menus masqués) créé pour le test s'il manque / Server status created for the test when missing
        $cree = $em->getRepository(ServeurStatut::class)->find(1) === null;
        if ($cree) {
            $em->getConnection()->executeStatement('INSERT INTO serveur_statut (id, statuts) VALUES (1, 0)');
        }
        $statut = $em->getRepository(ServeurStatut::class)->find(1);
        $avant = $statut->getMenusMasques();
        $compte = $em->getRepository(Compte::class)->findOneBy(['identifiant' => 'test-attribution-groupe'])
            ?? (new Compte())->setIdentifiant('test-attribution-groupe')->setSource(Compte::SOURCE_LOCAL)->setSuperAdmin(true);
        $em->persist($compte);
        $statut->setMenusMasques(array_values(array_diff($avant, ['bureau'])));
        $em->flush();
        $client->loginUser($compte);
        try {
            $client->request('GET', '/admin/services/' . $groupe->getId() . '/edit');
            $this->assertStringContainsString('Configurations du poste', (string) $client->getResponse()->getContent());
            $statut = $em->getRepository(ServeurStatut::class)->find(1);
            $statut->setMenusMasques(array_merge($avant, ['bureau']));
            $em->flush();
            $client->request('GET', '/admin/services/' . $groupe->getId() . '/edit');
            $this->assertStringNotContainsString('Configurations du poste', (string) $client->getResponse()->getContent());
        } finally {
            if ($cree) {
                $em->getConnection()->executeStatement('DELETE FROM serveur_statut WHERE id = 1');
            } else {
                $statut = $em->getRepository(ServeurStatut::class)->find(1);
                $statut->setMenusMasques($avant);
                $em->flush();
            }
        }
    }

    public function testAjoutEtRetrait(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $demo = static::getContainer()->get(DonneesDemo::class);
        if ($demo->baseVide()) {
            $demo->charger();
        }
        $groupes = array_values(array_filter($em->getRepository(Services::class)->findAll(), fn ($g) => $g->getUtilisateurs()->count() >= 2));
        if (count($groupes) < 2) {
            $this->markTestSkipped('Base de test sans les données de démonstration.');
        }
        [$groupe, $autre] = $groupes;
        $idGroupe = $groupe->getId();
        $membres = array_map(fn ($u) => $u->getId(), $groupe->getUtilisateurs()->toArray());
        $retire = $membres[0];
        $ajoute = null;
        foreach ($autre->getUtilisateurs() as $u) {
            if (!in_array($u->getId(), $membres, true)) {
                $ajoute = $u;
                break;
            }
        }
        $this->assertNotNull($ajoute, 'un utilisateur hors du groupe');
        $idAjoute = $ajoute->getId();
        $groupesAjoute = array_map(fn ($g) => $g->getId(), $ajoute->getService()->toArray());

        $compte = $em->getRepository(Compte::class)->findOneBy(['identifiant' => 'test-attribution-groupe'])
            ?? (new Compte())->setIdentifiant('test-attribution-groupe')->setSource(Compte::SOURCE_LOCAL)->setSuperAdmin(true);
        $em->persist($compte);
        $em->flush();
        $client->loginUser($compte);
        $em->clear();

        try {
            $crawler = $client->request('GET', '/admin/services/' . $idGroupe . '/edit');
            $this->assertResponseIsSuccessful();
            $form = $crawler->filter('#attribuer-utilisateurs form')->form();
            $ids = array_merge(array_slice($membres, 1), [$idAjoute]);
            $client->request('POST', $form->getUri(), ['_token' => $form->get('_token')->getValue(), 'ids' => $ids]);
            $this->assertResponseRedirects('/admin/services/' . $idGroupe . '/edit');

            $em->clear();
            $g = $em->getRepository(Services::class)->find($idGroupe);
            $dans = array_map(fn ($u) => $u->getId(), $g->getUtilisateurs()->toArray());
            sort($dans);
            sort($ids);
            $this->assertSame($ids, $dans, 'membres du groupe');
            $apres = array_map(fn ($x) => $x->getId(), $em->getRepository(Utilisateurs::class)->find($idAjoute)->getService()->toArray());
            foreach ($groupesAjoute as $id) {
                $this->assertContains($id, $apres, 'autres groupes gardés');
            }
        } finally {
            $em->clear();
            $g = $em->getRepository(Services::class)->find($idGroupe);
            $em->getRepository(Utilisateurs::class)->find($idAjoute)?->removeService($g);
            $em->getRepository(Utilisateurs::class)->find($retire)?->addService($g);
            $em->flush();
        }
    }

    /** Partages (un seul groupe) et applications (plusieurs groupes) / Shares (one group) and applications (several groups) */
    public function testPartagesEtApplications(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $groupes = $em->getRepository(Services::class)->findAll();
        $partage = $em->getRepository(Partages::class)->findOneBy([]);
        $app = $em->getRepository(Applications::class)->findOneBy([]);
        if (count($groupes) < 2 || $partage === null || $app === null) {
            $this->markTestSkipped('Base de test sans partage ni application.');
        }
        $groupe = null;
        foreach ($groupes as $g) {
            if ($g !== $partage->getIdService() && !$app->getIdServices()->contains($g)) {
                $groupe = $g;
                break;
            }
        }
        $this->assertNotNull($groupe);
        $idGroupe = $groupe->getId();
        $idPartage = $partage->getId();
        $groupePartageAvant = $partage->getIdService()?->getId();
        $idApp = $app->getId();
        $groupesAppAvant = array_map(fn ($g) => $g->getId(), $app->getIdServices()->toArray());
        $partagesAvant = array_map(fn ($p) => $p->getId(), $groupe->getPartages()->toArray());
        $appsAvant = array_map(fn ($a) => $a->getId(), $groupe->getApplications()->toArray());

        $compte = $em->getRepository(Compte::class)->findOneBy(['identifiant' => 'test-attribution-groupe'])
            ?? (new Compte())->setIdentifiant('test-attribution-groupe')->setSource(Compte::SOURCE_LOCAL)->setSuperAdmin(true);
        $em->persist($compte);
        $em->flush();
        $client->loginUser($compte);
        $em->clear();
        try {
            $crawler = $client->request('GET', '/admin/services/' . $idGroupe . '/edit');
            $this->assertResponseIsSuccessful();
            foreach (['partages' => array_merge($partagesAvant, [$idPartage]), 'applications' => array_merge($appsAvant, [$idApp])] as $type => $ids) {
                $form = $crawler->filter('#attribuer-' . $type . ' form')->form();
                $client->request('POST', $form->getUri(), ['_token' => $form->get('_token')->getValue(), 'ids' => $ids]);
                $this->assertResponseRedirects('/admin/services/' . $idGroupe . '/edit');
            }
            $em->clear();
            $this->assertSame($idGroupe, $em->getRepository(Partages::class)->find($idPartage)->getIdService()?->getId(), 'partage déplacé dans le groupe');
            $apres = array_map(fn ($g) => $g->getId(), $em->getRepository(Applications::class)->find($idApp)->getIdServices()->toArray());
            $this->assertContains($idGroupe, $apres, 'application ajoutée');
            foreach ($groupesAppAvant as $id) {
                $this->assertContains($id, $apres, 'autres groupes de l\'application gardés');
            }
        } finally {
            $em->clear();
            $g = $em->getRepository(Services::class)->find($idGroupe);
            $em->getRepository(Partages::class)->find($idPartage)?->setIdService($groupePartageAvant ? $em->getRepository(Services::class)->find($groupePartageAvant) : null);
            $em->getRepository(Applications::class)->find($idApp)?->removeIdService($g);
            $em->flush();
        }
    }
}
