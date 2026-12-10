<?php

namespace App\Security;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Ldap\Exception\ConnectionException;
use Symfony\Component\Ldap\Exception\InvalidCredentialsException;
use Symfony\Component\Ldap\Exception\LdapException;
use Symfony\Component\Ldap\LdapInterface;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;

/**
 * Vérification d'un identifiant et d'un mot de passe dans l'annuaire (LDAP / Active Directory).
 *
 * 1. connexion avec le compte de consultation (EXTERNAL_AUTH_LDAP_SEARCH_DN / _PASSWORD) ;
 * 2. recherche de l'utilisateur avec EXTERNAL_AUTH_LDAP_QUERY_STRING (qui peut imposer
 *    l'appartenance à un groupe), sinon EXTERNAL_AUTH_LDAP_FILTER ;
 * 3. connexion avec le DN trouvé et le mot de passe saisi.
 */
class AnnuaireAd
{
    public function __construct(
        private readonly LdapInterface $ldap,
        #[Autowire('%env(EXTERNAL_AUTH_LDAP_BASE_DN)%')] private readonly string $baseDn,
        #[Autowire('%env(EXTERNAL_AUTH_LDAP_SEARCH_DN)%')] private readonly string $searchDn,
        #[Autowire('%env(EXTERNAL_AUTH_LDAP_PASSWORD)%')] private readonly string $searchPassword,
        #[Autowire('%env(EXTERNAL_AUTH_LDAP_QUERY_STRING)%')] private readonly string $queryString,
        #[Autowire('%env(EXTERNAL_AUTH_LDAP_FILTER)%')] private readonly string $filter,
        #[Autowire('%env(EXTERNAL_AUTH_LDAP_KEY)%')] private readonly string $uidKey,
    ) {
    }

    /**
     * @return array{dn: string, nom: ?string}|null null si l'utilisateur est inconnu
     *         (ou hors du groupe autorisé) ou si le mot de passe est faux
     *
     * @throws CustomUserMessageAuthenticationException annuaire injoignable ou mal configuré
     */
    public function verifier(string $identifiant, string $motDePasse): ?array
    {
        // Un mot de passe vide ferait une connexion anonyme, acceptée par certains annuaires
        if ($identifiant === '' || $motDePasse === '') {
            return null;
        }

        try {
            $this->ldap->bind($this->searchDn, $this->searchPassword);
        } catch (ConnectionException) {
            throw new CustomUserMessageAuthenticationException(
                "L'annuaire (LDAP) est injoignable ou refuse le compte de consultation : connexion AD impossible pour le moment."
            );
        }

        try {
            $valeur = $this->ldap->escape($identifiant, '', LdapInterface::ESCAPE_FILTER);
            $modele = trim($this->queryString) !== '' ? $this->queryString : str_replace('{uid_key}', $this->uidKey, $this->filter);
            $requete = str_replace(['{user_identifier}', '{username}'], $valeur, $modele);
            $resultats = $this->ldap->query($this->baseDn, $requete)->execute();

            if (count($resultats) !== 1) {
                return null;
            }
            $entree = $resultats[0];
            $nom = $entree->getAttribute('displayName')[0] ?? $entree->getAttribute('cn')[0] ?? null;

            $this->ldap->bind($entree->getDn(), $motDePasse);

            return ['dn' => $entree->getDn(), 'nom' => $nom];
        } catch (InvalidCredentialsException) {
            return null;
        } catch (ConnectionException) {
            throw new CustomUserMessageAuthenticationException(
                "L'annuaire (LDAP) est injoignable : connexion AD impossible pour le moment."
            );
        } catch (LdapException) {
            throw new CustomUserMessageAuthenticationException(
                "Recherche impossible dans l'annuaire : vérifier EXTERNAL_AUTH_LDAP_BASE_DN et EXTERNAL_AUTH_LDAP_QUERY_STRING."
            );
        }
    }
}
