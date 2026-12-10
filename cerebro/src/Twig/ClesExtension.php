<?php

namespace App\Twig;

use App\Service\CerebroKeys;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Twig\Attribute\AsTwigFunction;

/**
 * cles_alertes() : points d'attention sur les clés et certificats (expirations, incohérences, rotation en cours),
 * affichés sur l'accueil aux comptes qui peuvent consulter la page « Clés et certificats du serveur ».
 * EN: keys and certificates alerts shown on the home page to accounts allowed to read the page.
 */
class ClesExtension
{
    public function __construct(private readonly CerebroKeys $cles, private readonly AuthorizationCheckerInterface $droits)
    {
    }

    #[AsTwigFunction(name: 'cles_alertes')]
    public function alertes(): array
    {
        try {
            if (!$this->droits->isGranted('OUTIL_LECTURE', 'certificats.serveur')) {
                return [];
            }

            return $this->cles->alertes();
        } catch (\Throwable) {
            return [];
        }
    }
}
