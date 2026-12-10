<?php

namespace App\Twig;

use App\Entity\Compte;
use App\Security\Outils;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFunction;

/**
 * Droits par outil dans les gabarits :
 *   outil_route('vpn_index')  -> 'vpn' (outil d'une route, pour masquer les entrées du menu)
 *   cerebro_droits_js()       -> JSON lu par cerebro.js pour masquer les liens et formulaires
 *                                de modification des outils en consultation seule
 */
class DroitsExtension
{
    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly Security $security,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[AsTwigFunction(name: 'outil_route')]
    public function outilRoute(string $route, array $parametres = []): ?string
    {
        try {
            return Outils::pourChemin($this->urlGenerator->generate($route, $parametres));
        } catch (\Throwable) {
            return null;
        }
    }

    #[AsTwigFunction(name: 'outil_libelle')]
    public function outilLibelle(string $outil): string
    {
        return $this->translator->trans(Outils::libelle($outil));
    }

    /**
     * Sections de la page « Groupes et droits », dans l'ordre et les blocs du menu latéral :
     * [{cle, bloc, libelle, icone, pages: [clés]}]
     */
    #[AsTwigFunction(name: 'outil_rubriques')]
    public function outilRubriques(): array
    {
        return array_map(fn (array $s) => [
            'cle' => $s['cle'],
            'bloc' => $this->translator->trans($s['bloc']),
            'libelle' => $this->translator->trans($s['libelle']),
            'icone' => $s['icone'],
            'pages' => $s['pages'],
        ], Outils::sections());
    }

    #[AsTwigFunction(name: 'outil_champ')]
    public function outilChamp(string $outil): string
    {
        return Outils::champ($outil);
    }

    #[AsTwigFunction(name: 'outil_icone')]
    public function outilIcone(string $outil): string
    {
        return Outils::icone($outil);
    }

    /** Le compte connecté a-t-il au moins un droit de consultation ? */
    #[AsTwigFunction(name: 'a_des_droits')]
    public function aDesDroits(): bool
    {
        $compte = $this->security->getUser();
        if (!$compte instanceof Compte) {
            return false;
        }
        foreach (Outils::cles() as $cle) {
            if ($compte->peutConsulter($cle)) {
                return true;
            }
        }

        return false;
    }

    #[AsTwigFunction(name: 'cerebro_droits_js', isSafe: ['html'])]
    public function droitsJs(): string
    {
        $compte = $this->security->getUser();
        $droits = [];
        foreach (Outils::cles() as $cle) {
            $droits[$cle] = $compte instanceof Compte ? $compte->getDroit($cle) : null;
        }

        return json_encode([
            'motifs' => Outils::motifsJs(),
            'modification' => Outils::CHEMINS_MODIFICATION_JS,
            'droits' => $droits,
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
    }
}
