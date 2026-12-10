<?php

namespace App\Security;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Règles des mots de passe des comptes locaux de Cerebro (un seul endroit pour les changer) :
 * longueur minimale (CEREBRO_PASSWORD_MIN_LENGTH, 12 par défaut), au moins un chiffre
 * et au moins un caractère spécial.
 *
 * Utilisées par les formulaires (CompteType, MotDePasseType) et par la commande
 * cerebro:admin:init (premier administrateur). Les mots de passe déjà enregistrés ne sont
 * pas vérifiés à la connexion : les règles s'appliquent au prochain changement.
 */
final class PolitiqueMotDePasse
{
    public const LONGUEUR_DEFAUT = 12;
    /** Bornes de CEREBRO_PASSWORD_MIN_LENGTH (une valeur hors bornes est ramenée dans l'intervalle) */
    public const LONGUEUR_PLANCHER = 8;
    public const LONGUEUR_PLAFOND = 128;

    private readonly int $longueurMin;

    public function __construct(
        #[Autowire('%cerebro.password_min_length%')] int|string|null $longueurMin = self::LONGUEUR_DEFAUT,
    ) {
        $longueur = is_numeric($longueurMin) ? (int) $longueurMin : self::LONGUEUR_DEFAUT;
        $this->longueurMin = max(self::LONGUEUR_PLANCHER, min(self::LONGUEUR_PLAFOND, $longueur));
    }

    public function getLongueurMin(): int
    {
        return $this->longueurMin;
    }

    /** Textes d'aide des champs de mot de passe (traduits par les formulaires, paramètre %longueur%) */
    public const AIDE = '%longueur% caractères minimum, dont au moins un chiffre et un caractère spécial (ex. ! ? @ # - _ .).';
    public const AIDE_COMPTE_CREATION = 'Comptes locaux uniquement : %longueur% caractères minimum, dont au moins un chiffre et un caractère spécial (ex. ! ? @ # - _ .).';
    public const AIDE_COMPTE_MODIFICATION = 'Comptes locaux uniquement : %longueur% caractères minimum, dont au moins un chiffre et un caractère spécial (ex. ! ? @ # - _ .). Laisser vide pour ne pas le changer.';

    /** Paramètres des textes d'aide (help_translation_parameters des formulaires) */
    public function parametres(): array
    {
        return ['%longueur%' => $this->longueurMin];
    }

    /** Texte d'aide en français (console, journaux) */
    public function resume(): string
    {
        return strtr(self::AIDE, $this->parametres());
    }

    /** @return Constraint[] */
    public function contraintes(): array
    {
        return [
            new Assert\Length(
                min: $this->longueurMin,
                max: 4096,
                minMessage: 'Le mot de passe doit faire au moins {{ limit }} caractères.',
            ),
            new Assert\Regex(
                pattern: '/\d/',
                message: 'Le mot de passe doit contenir au moins un chiffre.',
            ),
            // Caractère spécial : ni lettre (accentuée comprise), ni chiffre, ni espace
            new Assert\Regex(
                pattern: '/[^\p{L}\p{N}\s]/u',
                message: 'Le mot de passe doit contenir au moins un caractère spécial (ex. ! ? @ # - _ .).',
            ),
        ];
    }
}
