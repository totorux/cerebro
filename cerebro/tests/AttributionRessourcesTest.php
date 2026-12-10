<?php

namespace App\Tests;

use App\Entity\Applications;
use App\Entity\Compte;
use App\Entity\OfficePlace;
use App\Entity\Ordinateur;
use App\Entity\Partages;
use App\Entity\Printer;
use App\Entity\ImprimantesModeles;
use App\Entity\Serveurs;
use App\Entity\ServeursTSE;
use App\Entity\Utilisateurs;
use App\Service\AttributionUtilisateurs;
use App\Service\DonneesDemo;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Fiches imprimante / partage / application / serveur TSE : colonne d'attribution dans les listes, ajout et retrait
 * depuis la fiche, et suppression de la ressource sans toucher aux utilisateurs ni aux postes.
 * EN: printer / share / application / TSE pages: assignment column, add and remove from the page, and deleting the
 *     resource without touching users or computers.
 */
class AttributionRessourcesTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    /** @var list<array{string, int}> ressources créées, supprimées en fin de test / created resources, removed at the end */
    private array $creees = [];

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $demo = static::getContainer()->get(DonneesDemo::class);
        if ($demo->baseVide()) {
            $demo->charger();
        }
        if ($this->em->getRepository(Utilisateurs::class)->count([]) < 2 || $this->em->getRepository(Ordinateur::class)->count([]) < 2) {
            $this->markTestSkipped('Base de test sans les données de démonstration.');
        }
        $compte = $this->em->getRepository(Compte::class)->findOneBy(['identifiant' => 'test-attribution-ressources'])
            ?? (new Compte())->setIdentifiant('test-attribution-ressources')->setSource(Compte::SOURCE_LOCAL)->setSuperAdmin(true);
        $this->em->persist($compte);
        $this->em->flush();
        $this->client->loginUser($compte);
    }

    /** Nettoyage même si le test échoue : la base de test reste propre / cleanup even on failure */
    protected function tearDown(): void
    {
        $this->em->clear();
        foreach ($this->creees as [$classe, $id]) {
            if ($r = $this->em->find($classe, $id)) {
                $this->em->remove($r);
            }
        }
        $this->em->flush();
        parent::tearDown();
    }

    private function cree(object $r): int
    {
        $this->em->persist($r);
        $this->em->flush();
        $this->creees[] = [$r::class, $r->getId()];

        return $r->getId();
    }

    public function testListesAvecColonneAttribution(): void
    {
        foreach (['/admin/partages/' => 'partages_fiche', '/admin/applications/' => 'applications_fiche', '/admin/serveurs/t/s/e/' => 'serveurs_t_s_e_fiche'] as $url => $route) {
            $this->client->request('GET', $url);
            $this->assertResponseIsSuccessful($url);
            $this->assertSelectorExists('th.cerebro-gauche', $url);
        }
        $crawler = $this->client->request('GET', '/admin/printer/');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('th.cerebro-gauche');
        // Plus de bouton chaîne dans les actions / no more chain button in the actions
        $this->assertSame(0, $crawler->filter('.cerebro-actions .fa-link')->count());
        // Le nom ouvre la fiche / the name opens the page
        $this->assertGreaterThan(0, $crawler->filter('td a.btn-outline-primary[href$="/to_computer"]')->count());
    }

    public function testPartageAttribuerRetirerPuisSupprimer(): void
    {
        [$u1, $u2] = $this->em->getRepository(Utilisateurs::class)->findBy([], ['Login' => 'ASC'], 2);
        $nbUtilisateurs = $this->em->getRepository(Utilisateurs::class)->count([]);
        $partage = (new Partages())->setNomPartage('zz-test-attribution')->setArguments('0')
            ->setServeur($this->em->getRepository(Serveurs::class)->findOneBy([]));
        $id = $this->cree($partage);

        // Partage sans service : « Aucune attribution » dans la liste / share without service: badge in the list
        $this->client->request('GET', '/admin/partages/');
        $this->assertStringContainsString('Aucune attribution', $this->ligne('zz-test-attribution'));

        $this->enregistrer('/admin/partages/' . $id . '/fiche', [$u1->getId(), $u2->getId()]);
        $attendus = [$u1->getId(), $u2->getId()];
        sort($attendus);
        $this->assertSame($attendus, $this->directs(Partages::class, $id));

        $this->enregistrer('/admin/partages/' . $id . '/fiche', [$u2->getId()]);
        $this->assertSame([$u2->getId()], $this->directs(Partages::class, $id));

        // Suppression : le lien part, l'utilisateur reste / delete: the link goes, the user stays
        $crawler = $this->client->request('GET', '/admin/partages/');
        $form = $crawler->filter('form[action="/admin/partages/' . $id . '"]')->form();
        $this->client->submit($form);
        $this->em->clear();
        $this->assertNull($this->em->getRepository(Partages::class)->find($id));
        $this->assertSame($nbUtilisateurs, $this->em->getRepository(Utilisateurs::class)->count([]));
        $this->assertNotNull($this->em->getRepository(Utilisateurs::class)->find($u2->getId()));
    }

    public function testApplicationEtServeurTse(): void
    {
        $u = $this->em->getRepository(Utilisateurs::class)->findOneBy([], ['Login' => 'ASC']);
        foreach ([Applications::class => '/admin/applications/', ServeursTSE::class => '/admin/serveurs/t/s/e/'] as $classe => $base) {
            $r = $classe === Applications::class
                ? (new Applications())->setNom('zz-test-app')->setScripts('zz.sh')
                : (new ServeursTSE())->setNomServeur('ZZ-TEST-TSE')->setIPServeur('10.99.0.9');
            $id = $this->cree($r);
            $this->enregistrer($base . $id . '/fiche', [$u->getId()]);
            $this->assertSame([$u->getId()], $this->directs($classe, $id), $classe);
            $this->enregistrer($base . $id . '/fiche', []);
            $this->assertSame([], $this->directs($classe, $id), $classe);
        }
    }

    public function testImprimanteAffecterPuisSupprimer(): void
    {
        $postes = $this->em->getRepository(Ordinateur::class)->findBy([], ['id' => 'ASC'], 2);
        $nbPostes = $this->em->getRepository(Ordinateur::class)->count([]);
        $lieu = $this->em->getRepository(OfficePlace::class)->findOneBy([]);
        $modele = $this->em->getRepository(ImprimantesModeles::class)->findOneBy([]);
        if ($lieu === null || $modele === null) {
            $this->markTestSkipped('Base de test sans lieu ni modèle.');
        }
        $id = $this->cree((new Printer())->setInventoryNumber('ZZ-TEST')->setName('ZZ_TEST')->setOffice($lieu)->setModel($modele)->setPublished(false));

        $crawler = $this->client->request('GET', '/admin/printer/' . $id . '/to_computer');
        $this->assertResponseIsSuccessful();
        $form = $crawler->selectButton('Enregistrer')->form();
        $form['printer_to_computer[Computer]']->select(array_map(fn ($o) => (string) $o->getId(), $postes));
        $this->client->submit($form);
        $this->assertResponseRedirects('/admin/printer/' . $id . '/to_computer');
        $this->em->clear();
        $this->assertCount(2, $this->em->find(Printer::class, $id)->getComputer());

        $crawler = $this->client->request('GET', '/admin/printer/');
        $this->client->submit($crawler->filter('form[action="/admin/printer/' . $id . '"]')->form());
        $this->em->clear();
        $this->assertNull($this->em->find(Printer::class, $id));
        $this->assertSame($nbPostes, $this->em->getRepository(Ordinateur::class)->count([]));
    }

    /** Envoie la liste des utilisateurs attribués depuis la fiche / submits the assigned users from the page */
    private function enregistrer(string $url, array $ids): void
    {
        $crawler = $this->client->request('GET', $url);
        $this->assertResponseIsSuccessful($url);
        $form = $crawler->selectButton('Enregistrer')->form();
        $champ = $form['attribution_utilisateurs[utilisateurs]'];
        $ids ? $champ->select(array_map('strval', $ids)) : $form->remove('attribution_utilisateurs[utilisateurs]');
        $this->client->submit($form);
        $this->assertResponseRedirects($url);
        $this->em->clear();
    }

    /** @return list<int> */
    private function directs(string $classe, int $id): array
    {
        $ids = array_map(fn ($u) => $u->getId(), static::getContainer()->get(AttributionUtilisateurs::class)->directs($this->em->find($classe, $id)));
        sort($ids);

        return $ids;
    }

    private function ligne(string $texte): string
    {
        foreach ($this->client->getCrawler()->filter('tbody tr') as $tr) {
            if (str_contains($tr->textContent, $texte)) {
                return $tr->textContent;
            }
        }

        return '';
    }
}
