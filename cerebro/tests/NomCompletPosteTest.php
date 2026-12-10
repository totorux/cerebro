<?php

namespace App\Tests;

use App\Entity\Ordinateur;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Poste dont « hostname » renvoie le nom complet (poste.domaine.fr) : Cerebro le retrouve par son nom court.
 * EN: computer whose hostname returns the FQDN: Cerebro finds it by its short name.
 */
class NomCompletPosteTest extends WebTestCase
{
    public function testConfigurationParNomComplet(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $pc = null;
        foreach ($em->getRepository(Ordinateur::class)->findBy([], ['id' => 'ASC'], 50) as $o) {
            if ((string) $o->getNom() !== '' && !str_contains((string) $o->getNom(), '.')) {
                $pc = $o;
                break;
            }
        }
        if ($pc === null) {
            $this->markTestSkipped('Base de test sans ordinateur.');
        }
        $nom = $pc->getNom();

        $client->request('GET', '/visu/pc_all/' . $nom);
        $this->assertResponseIsSuccessful();
        $court = (string) $client->getResponse()->getContent();

        $client->request('GET', '/visu/pc_all/' . $nom . '.domaine.exemple');
        $this->assertResponseIsSuccessful();
        $complet = (string) $client->getResponse()->getContent();
        // Lignes de contrôle STARTHASH / ENDHASH tirées au hasard à chaque appel / Random control lines on each call
        $sansHash = static fn (string $t) => preg_replace('/^.*(STARTHASH|ENDHASH).*$/m', '', $t);
        $this->assertNotSame('', trim($sansHash($court)), 'configuration du poste vide');
        $this->assertSame($sansHash($court), $sansHash($complet));

        // Inconnu aussi en nom court : configuration vide (42 octets de contrôle, comme vu sur le poste)
        // EN: unknown as short name too: empty configuration
        $client->request('GET', '/visu/pc_all/POSTE-INEXISTANT.domaine.exemple');
        $this->assertSame('', trim($sansHash((string) $client->getResponse()->getContent())));
    }
}
