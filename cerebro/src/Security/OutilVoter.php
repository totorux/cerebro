<?php

namespace App\Security;

use App\Entity\Compte;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Droits sur les outils de Cerebro, dans le code et les gabarits :
 *   is_granted('OUTIL_LECTURE', 'vpn.gestion')        consultation (ou modification) d'une page
 *   is_granted('OUTIL_MODIFICATION', 'vpn.gestion')   modification d'une page
 *   is_granted('OUTIL_LECTURE', 'debs')               au moins une page de la rubrique
 *
 * @extends Voter<string, string>
 */
class OutilVoter extends Voter
{
    public const LECTURE = 'OUTIL_LECTURE';
    public const MODIFICATION = 'OUTIL_MODIFICATION';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array($attribute, [self::LECTURE, self::MODIFICATION], true)
            && is_string($subject)
            && (in_array($subject, Outils::cles(), true) || Outils::estRubrique($subject));
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $compte = $token->getUser();
        if (!$compte instanceof Compte || !$compte->isActif()) {
            return false;
        }

        return $attribute === self::MODIFICATION ? $compte->peutModifier($subject) : $compte->peutConsulter($subject);
    }
}
