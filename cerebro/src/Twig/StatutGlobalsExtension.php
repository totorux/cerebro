<?php

namespace App\Twig;

use App\Entity\ServeurStatut;
use Doctrine\ORM\EntityManagerInterface;
use Twig\Extension\AbstractExtension;
use Twig\Extension\GlobalsInterface;

/**
 * Variables globales Twig « globe_* » : état des serveurs affiché dans le bandeau.
 * Remplace l'ancien GlobalStatutSubscriber (Twig 3 interdit d'ajouter une variable
 * globale une fois l'environnement initialisé).
 */
class StatutGlobalsExtension extends AbstractExtension implements GlobalsInterface
{
    private ?array $globals = null;

    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function getGlobals(): array
    {
        if ($this->globals !== null) {
            return $this->globals;
        }

        try {
            $statut = $this->em->getRepository(ServeurStatut::class)->find(1);
        } catch (\Throwable) {
            $statut = null; // base indisponible : on affiche « inconnu » plutôt qu'une erreur
        }

        return $this->globals = [
            'globe_statut'  => $statut ? $statut->getStatuts() : 4,
            'globe_openvpn' => $statut ? $statut->getOpenvpn() : false,
            'globe_proxy'   => $statut ? $statut->getProxy() : false,
            'globe_wggsm'   => $statut ? $statut->getWGGSM() : false,
            'globe_wgpc'    => $statut ? $statut->getWGPC() : false,
        ];
    }
}
