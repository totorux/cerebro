<?php

namespace App\Tests;

use App\Entity\Compte;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Sans source externe (annuaire ni base externe) : import masqué (accueil, barre du haut), étapes renumérotées,
 * /admin/import refusé. Avec une source : import affiché, étapes 1 à 4.
 * EN: without external source: import hidden, steps renumbered, /admin/import refused. With a source: shown, 1 to 4.
 */
class ImportAccueilTest extends WebTestCase
{
    protected function tearDown(): void
    {
        // Valeur vide du .env remise (pas supprimée) / Empty .env value restored (not removed)
        $_ENV['EXTERNAL_DB_HOST'] = $_SERVER['EXTERNAL_DB_HOST'] = '';
        parent::tearDown();
    }

    private function etapes(bool $source): array
    {
        $_ENV['EXTERNAL_DB_HOST'] = $_SERVER['EXTERNAL_DB_HOST'] = $source ? 'base.exemple' : '';
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $compte = $em->getRepository(Compte::class)->findOneBy(['identifiant' => 'test-import'])
            ?? (new Compte())->setIdentifiant('test-import')->setSource(Compte::SOURCE_LOCAL)->setSuperAdmin(true);
        $em->persist($compte);
        $em->flush();
        $client->loginUser($compte);
        $crawler = $client->request('GET', '/admin');
        $this->assertResponseIsSuccessful();

        return [
            'titres' => $crawler->filter('.card-title')->reduce(fn ($n) => $n->filter('.badge')->count() > 0)->each(fn ($n) => trim($n->text())),
            'liens_import' => $crawler->filter('a[href="/admin/import"]')->count(),
            'client' => $client,
        ];
    }

    public function testSansSourceExterne(): void
    {
        $e = $this->etapes(false);
        $this->assertSame(['1Attribuer un service', '2Attribuer les attributs', '3Préparer les attributs'], array_map(fn ($t) => str_replace(' ', '', substr($t, 0, 1)) . ltrim(substr($t, 1)), $e['titres']));
        $this->assertSame(0, $e['liens_import']);
        $e['client']->request('GET', '/admin/import');
        $this->assertResponseRedirects('/admin');
    }

    public function testAvecSourceExterne(): void
    {
        $e = $this->etapes(true);
        $this->assertSame(['1', '2', '3', '4'], array_map(fn ($t) => substr($t, 0, 1), $e['titres']));
        $this->assertStringContainsString('Importer', $e['titres'][0]);
        $this->assertSame(2, $e['liens_import']);
    }
}
