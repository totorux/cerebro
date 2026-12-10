<?php

namespace App\Twig;

use Twig\Attribute\AsTwigFilter;
/**
 * Filtre « surligner » : met en évidence les mots recherchés dans un texte.
 *   {{ texte|surligner(mots) }}
 * Le texte est échappé avant l'ajout des balises <mark>.
 */
class RechercheExtension
{
    #[AsTwigFilter(name: 'surligner', isSafe: ['html'])]
    public function surligner($texte, array $mots = []): string
    {
        $texte = (string) $texte;
        $mots = array_values(array_filter(array_map('strval', $mots), 'strlen'));

        if (!$mots) {
            return htmlspecialchars($texte, ENT_QUOTES, 'UTF-8');
        }

        // Les mots les plus longs d'abord pour éviter les surlignages imbriqués
        usort($mots, function ($a, $b) {
            return mb_strlen($b) <=> mb_strlen($a);
        });
        $motif = '/(' . implode('|', array_map(function ($m) {
            return preg_quote($m, '/');
        }, $mots)) . ')/iu';

        // Découpage sur le texte brut puis échappement de chaque morceau
        $morceaux = preg_split($motif, $texte, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($morceaux === false) {
            return htmlspecialchars($texte, ENT_QUOTES, 'UTF-8');
        }

        $html = '';
        foreach ($morceaux as $i => $morceau) {
            $echappe = htmlspecialchars($morceau, ENT_QUOTES, 'UTF-8');
            $html .= ($i % 2 === 1) ? '<mark>' . $echappe . '</mark>' : $echappe;
        }

        return $html;
    }
}
