<?php

namespace App\Twig;

use Twig\Attribute\AsTwigFunction;
use App\Entity\Vpn;
use App\Entity\WgPartage;
use App\Service\WgPartageService;

/**
 * Expose dans Twig le dernier lien de partage d'un VPN :
 *   {% set partage = wg_partage_dernier(vpn) %}
 */
class WgPartageExtension
{
    /** @var WgPartageService */
    private $partageService;

    public function __construct(WgPartageService $partageService)
    {
        $this->partageService = $partageService;
    }

    #[AsTwigFunction(name: 'wg_partage_dernier')]
    public function dernier(Vpn $vpn, string $type = WgPartage::TYPE_GSM): ?WgPartage
    {
        return $this->partageService->getDernier($vpn, $type);
    }
}
