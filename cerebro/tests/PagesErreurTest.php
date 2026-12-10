<?php

namespace App\Tests;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Environment;

/**
 * Pages d'erreur de production (404, 500, autres codes) : page autonome au thème de la connexion, sans détail technique.
 * EN: production error pages (404, 500, other codes): standalone page with the login theme, no technical detail.
 */
class PagesErreurTest extends KernelTestCase
{
    /** @return iterable<string, array{int, string, string}> */
    public static function pages(): iterable
    {
        yield '404' => [404, '@Twig/Exception/error404.html.twig', 'Page introuvable'];
        yield '500' => [500, '@Twig/Exception/error500.html.twig', 'Une erreur s&#039;est produite'];
        yield '405 (générique)' => [405, '@Twig/Exception/error.html.twig', 'Action non autorisée à cette adresse'];
        yield '418 (générique, code inconnu)' => [418, '@Twig/Exception/error.html.twig', 'Une erreur s&#039;est produite'];
    }

    /** @dataProvider pages */
    #[\PHPUnit\Framework\Attributes\DataProvider('pages')]
    public function testPageErreur(int $code, string $template, string $titre): void
    {
        self::bootKernel();
        $requete = Request::create('/admin/une/page');
        $requete->setLocale('fr');
        static::getContainer()->get(RequestStack::class)->push($requete);

        $html = static::getContainer()->get(Environment::class)->render($template, ['status_code' => $code, 'status_text' => '']);

        $this->assertStringContainsString('<title>CEREBRO : ' . $titre, $html);
        $this->assertStringContainsString('cerebro-erreur-code', $html);
        $this->assertStringContainsString('>' . $code . '<', $html);
        $this->assertStringContainsString('cerebro-icone.svg', $html, 'habillage de la page de connexion');
        $this->assertStringNotContainsString('main-sidebar', $html, 'page autonome : pas de menu');
        if ($code === 500) {
            $this->assertStringContainsString('/admin/une/page', $html, 'référence : adresse demandée');
        }
    }
}
