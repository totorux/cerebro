<?php

namespace App\Tests;

use App\Entity\Compte;
use App\Entity\Ordinateur;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Liste des ordinateurs : la vérification des accès utilisateurs ouvre /visu/user_all de chaque utilisateur du
 * poste (avec ?poste=), et non plus /visu/loginpc.
 * EN: computer list: the user access check opens /visu/user_all for each user of the computer.
 */
class OrdinateurListeVisuTest extends WebTestCase
{
    public function testLiensUserAll(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $pc = null;
        foreach ($em->getRepository(Ordinateur::class)->findAll() as $o) {
            if (count($o->getUtilisateurs()) > 0) {
                $pc = $o;
                break;
            }
        }
        if ($pc === null) {
            $this->markTestSkipped('Base de test sans poste attribué.');
        }
        $compte = $em->getRepository(Compte::class)->findOneBy(['identifiant' => 'test-liste-visu'])
            ?? (new Compte())->setIdentifiant('test-liste-visu')->setSource(Compte::SOURCE_LOCAL)->setSuperAdmin(true);
        $em->persist($compte);
        $em->flush();
        $client->loginUser($compte);

        $crawler = $client->request('GET', '/admin/ordinateur/');
        $this->assertResponseIsSuccessful();
        $this->assertCount(0, $crawler->filter('a[href*="/visu/loginpc/"]'));
        foreach ($pc->getUtilisateurs() as $u) {
            $lien = '/visu/user_all/' . rawurlencode($u->getLogin()) . '?poste=' . rawurlencode($pc->getNom());
            $this->assertGreaterThan(0, $crawler->filter('a[href="' . $lien . '"]')->count(), $lien);
        }
    }
}
