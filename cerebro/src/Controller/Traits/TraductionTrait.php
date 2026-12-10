<?php

namespace App\Controller\Traits;

use Symfony\Contracts\Service\Attribute\Required;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Traduction des messages construits dans un contrôleur (messages flash, réponses JSON),
 * dans la langue de l'utilisateur. Le texte français sert de clé (catalogue « messages »).
 *
 *   $this->addFlash('warning', $this->t('Suppression de %system% en cours.', ['%system%' => $nom]));
 */
trait TraductionTrait
{
    private ?TranslatorInterface $traducteur = null;

    #[Required]
    public function setTraducteur(TranslatorInterface $traducteur): void
    {
        $this->traducteur = $traducteur;
    }

    /** @param array<string, scalar|null> $parametres */
    protected function t(string $texte, array $parametres = []): string
    {
        return $this->traducteur ? $this->traducteur->trans($texte, $parametres) : strtr($texte, array_map('strval', $parametres));
    }
}
