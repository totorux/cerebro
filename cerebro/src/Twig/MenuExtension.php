<?php

namespace App\Twig;

use Twig\Attribute\AsTwigFunction;
use App\Entity\ServeurStatut;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Fournit menus_masques() aux templates : liste des sections du menu latéral
 * masquées globalement depuis la page "Statut de Cerebro".
 * Toujours disponible (contrairement à une variable globale ajoutée par un subscriber).
 */
class MenuExtension
{
    private $em;
    private $menusMasques;

    public function __construct(EntityManagerInterface $em)
    {
        $this->em = $em;
    }

    /**
     * @return string[]
     */
    #[AsTwigFunction(name: 'menus_masques')]
    public function getMenusMasques(): array
    {
        if ($this->menusMasques === null) {
            $this->menusMasques = ServeurStatut::MENUS_MASQUES_DEFAUT;
            try {
                $statut = $this->em->getRepository(ServeurStatut::class)->find(1);
                if ($statut) {
                    $this->menusMasques = $statut->getMenusMasques();
                }
            } catch (\Throwable $e) {
                // Base indisponible ou migration non jouée : on garde le menu par défaut
            }
        }

        return $this->menusMasques;
    }
}
