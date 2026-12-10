<?php

namespace App\Twig;

use Symfony\Component\Translation\TranslatorBagInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFilter;

/**
 * Traduction du journal à l'affichage : {{ log.Action|journal_trans }}
 *
 * Le journal est enregistré en français (ActionLogger). Dans une autre langue, chaque texte est :
 *   1. traduit tel quel s'il figure dans le catalogue (« Ajout », « Gestion des services »…) ;
 *   2. sinon reconnu d'après les clés à paramètres du catalogue (« Création du groupe %nom% »,
 *      « User : %s : %s »…) : les valeurs sont reprises, et traduites elles aussi si elles
 *      figurent dans le catalogue (« actif », « aucun droit »…).
 * Un texte inconnu (données saisies, ancienne entrée) est affiché tel quel.
 *
 * EN: translates the log (stored in French) into the reader's language when displayed.
 */
class JournalExtension
{
    /** @var array<string, list<array{0: string, 1: list<string>, 2: string}>> motifs par langue */
    private array $motifs = [];

    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    #[AsTwigFilter(name: 'journal_trans')]
    public function traduire(?string $texte): string
    {
        $texte = (string) $texte;
        $langue = $this->translator->getLocale();
        if ($texte === '' || str_starts_with($langue, 'fr') || !$this->translator instanceof TranslatorBagInterface) {
            return $texte;
        }
        $catalogue = $this->translator->getCatalogue($langue);
        // Domaine « journal » d'abord : sens propre au journal (« Modification » = mise à jour)
        if ($catalogue->defines($texte, 'journal')) {
            return $catalogue->get($texte, 'journal');
        }
        if ($catalogue->defines($texte)) {
            return $catalogue->get($texte);
        }
        foreach ($this->motifs($langue) as [$regex, $noms, $traduction]) {
            if (!preg_match($regex, $texte, $m)) {
                continue;
            }
            $resultat = $traduction;
            foreach ($noms as $i => $nom) {
                $valeur = $this->valeur($m[$i + 1], $catalogue);
                if ($nom === '%s' || $nom === '%d') {
                    // Paramètre positionnel : on remplace la première occurrence restante
                    $pos = strpos($resultat, $nom);
                    if ($pos !== false) {
                        $resultat = substr_replace($resultat, $valeur, $pos, 2);
                    }
                } else {
                    $resultat = str_replace($nom, $valeur, $resultat);
                }
            }

            return $resultat;
        }

        return $texte;
    }

    /** Valeur d'un paramètre : traduite si elle (ou chacun de ses éléments « a, b ») est au catalogue */
    private function valeur(string $valeur, $catalogue): string
    {
        if ($valeur === '' || $catalogue->defines($valeur)) {
            return $valeur === '' ? '' : $catalogue->get($valeur);
        }
        if (str_contains($valeur, ', ')) {
            return implode(', ', array_map(
                static fn (string $v) => $catalogue->defines($v) ? $catalogue->get($v) : $v,
                explode(', ', $valeur)
            ));
        }

        return $valeur;
    }

    /** Clés à paramètres du catalogue, transformées en expressions régulières (la plus précise d'abord) */
    private function motifs(string $langue): array
    {
        if (isset($this->motifs[$langue])) {
            return $this->motifs[$langue];
        }
        $motifs = [];
        foreach ($this->translator->getCatalogue($langue)->all('messages') as $cle => $traduction) {
            $cle = (string) $cle;
            if (!str_contains($cle, '%')) {
                continue;
            }
            $morceaux = preg_split('/(%[a-z_0-9]+%|%[sd])/i', $cle, -1, PREG_SPLIT_DELIM_CAPTURE);
            $regex = '';
            $noms = [];
            $fixe = '';
            foreach ($morceaux as $i => $morceau) {
                if ($i % 2 === 1) {
                    $regex .= '(.*?)';
                    $noms[] = $morceau;
                } else {
                    $regex .= preg_quote($morceau, '/');
                    $fixe .= $morceau;
                }
            }
            // Clé sans texte fixe significatif (« %s - %s ») : trop générale pour être reconnue
            if ($noms === [] || !preg_match('/\pL{2,}/u', $fixe)) {
                continue;
            }
            $motifs[] = ['/^' . $regex . '$/su', $noms, (string) $traduction, mb_strlen($fixe)];
        }
        usort($motifs, static fn ($a, $b) => $b[3] <=> $a[3]);

        return $this->motifs[$langue] = array_map(static fn ($m) => [$m[0], $m[1], $m[2]], $motifs);
    }
}
