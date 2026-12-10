<?php

namespace App\Service;

use App\Entity\Ordinateur;

/**
 * Clé publique RSA de chaque poste, pour chiffrer les mots de passe qui lui sont transmis (changement manuel)
 * et vérifier la signature de ses retours. Confiance au premier arrivé : la première clé reçue pour un nom de
 * poste est retenue ; une clé différente reçue ensuite est mise en attente (alerte), l'admin peut l'accepter.
 * Chiffrement : RSA-OAEP (SHA-1, compatible « openssl pkeyutl -pkeyopt rsa_padding_mode:oaep » côté poste).
 * EN: RSA public key of each computer, to encrypt the passwords sent to it and check the signature of its
 *     feedback. First-come trust: the first key received for a computer name is kept; a different key received
 *     later is pending (alert), the admin can accept it. Encryption: RSA-OAEP (SHA-1, same as openssl pkeyutl).
 */
class ClePoste
{
    public const ENREGISTREE = 'enregistree';
    public const IDENTIQUE = 'identique';
    public const EN_ATTENTE = 'en_attente';
    public const INVALIDE = 'invalide';

    /** Taille minimale de la clé (bits) / Minimum key size (bits) */
    private const BITS_MIN = 2048;
    /** Validité d'un message chiffré (secondes) / Encrypted message validity (seconds) */
    public const VALIDITE = 600;

    /** Empreinte SHA-256 (hexadécimal) de la clé, null si ce n'est pas une clé RSA publique d'au moins 2048 bits
     *  EN: SHA-256 fingerprint (hex) of the key, null when it is not an RSA public key of at least 2048 bits */
    public static function empreinte(string $pem): ?string
    {
        $cle = @openssl_pkey_get_public($pem);
        if ($cle === false) {
            return null;
        }
        $d = openssl_pkey_get_details($cle);
        if (!$d || ($d['type'] ?? null) !== OPENSSL_KEYTYPE_RSA || ($d['bits'] ?? 0) < self::BITS_MIN) {
            return null;
        }

        return hash('sha256', $d['key']);
    }

    /**
     * Clé envoyée par un poste : enregistrée (première), identique, mise en attente (différente) ou invalide
     * EN: key sent by a computer: registered (first), identical, pending (different) or invalid
     */
    public function recevoir(Ordinateur $o, string $pem): string
    {
        $pem = trim($pem) . "\n";
        $empreinte = self::empreinte($pem);
        if ($empreinte === null) {
            return self::INVALIDE;
        }
        if ($o->getCleMdp() === null) {
            $o->setCleMdp($pem)->setCleMdpEmpreinte($empreinte)->setCleMdpDate(new \DateTime());
            $o->setCleMdpAttente(null)->setCleMdpAttenteDate(null);

            return self::ENREGISTREE;
        }
        if ($o->getCleMdpEmpreinte() === $empreinte) {
            return self::IDENTIQUE;
        }
        $o->setCleMdpAttente($pem)->setCleMdpAttenteDate(new \DateTime());

        return self::EN_ATTENTE;
    }

    /** Accepte la clé en attente (réinstallation du poste) / Accepts the pending key (computer reinstalled) */
    public function accepterAttente(Ordinateur $o): bool
    {
        $pem = $o->getCleMdpAttente();
        $empreinte = $pem !== null ? self::empreinte($pem) : null;
        if ($empreinte === null) {
            return false;
        }
        $o->setCleMdp($pem)->setCleMdpEmpreinte($empreinte)->setCleMdpDate(new \DateTime());
        $o->setCleMdpAttente(null)->setCleMdpAttenteDate(null);

        return true;
    }

    /**
     * Adoption des clés sur le parc actif (contact avec Cerebro dans les $jours derniers jours) : postes avec clé,
     * avec une autre clé en attente, sans clé. Sert à savoir quand passer CEREBRO_MDP_EN_CLAIR à 0.
     * EN: key adoption over the active computers: with a key, with another key pending, without a key.
     *
     * @param iterable<Ordinateur> $ordinateurs
     */
    public static function parc(iterable $ordinateurs, int $jours): array
    {
        $depuis = new \DateTime('-' . $jours . ' days');
        $lignes = [];
        $inactifs = 0;
        $compte = ['avec' => 0, 'attente' => 0, 'sans' => 0];
        foreach ($ordinateurs as $o) {
            if ((string) $o->getNom() === '') {
                continue;
            }
            if (!$o->getContactDate() || $o->getContactDate() < $depuis) {
                $inactifs++;
                continue;
            }
            $etat = $o->getCleMdp() === null ? 'sans' : ($o->getCleMdpAttente() !== null ? 'attente' : 'avec');
            $compte[$etat]++;
            $lignes[] = ['ordinateur' => $o, 'etat' => $etat];
        }
        // Problèmes d'abord (attente, sans), puis par nom / Problems first, then by name
        $ordre = ['attente' => 0, 'sans' => 1, 'avec' => 2];
        usort($lignes, fn ($a, $b) => [$ordre[$a['etat']], strtolower((string) $a['ordinateur']->getNom())] <=> [$ordre[$b['etat']], strtolower((string) $b['ordinateur']->getNom())]);
        $total = count($lignes);
        $avecCle = $compte['avec'] + $compte['attente'];

        return [
            'lignes' => $lignes, 'total' => $total, 'avec' => $compte['avec'], 'attente' => $compte['attente'], 'sans' => $compte['sans'],
            'pourcent' => $total > 0 ? round($avecCle * 100 / $total, 1) : null, 'complet' => $total > 0 && $compte['sans'] === 0,
            'inactifs' => $inactifs, 'jours' => $jours,
        ];
    }

    /** Refuse la clé en attente / Rejects the pending key */
    public function refuserAttente(Ordinateur $o): void
    {
        $o->setCleMdpAttente(null)->setCleMdpAttenteDate(null);
    }

    /**
     * Mots de passe chiffrés pour ce poste (base64), lignes : expiration, login, nouveau, ancien ; null si
     * impossible (pas de clé, message trop long pour RSA-OAEP).
     * EN: passwords encrypted for this computer (base64), lines: expiry, login, new, old; null when impossible.
     */
    public function chiffrer(Ordinateur $o, string $login, string $nouveau, string $ancien): ?string
    {
        $cle = $o->getCleMdp() !== null ? @openssl_pkey_get_public($o->getCleMdp()) : false;
        if ($cle === false) {
            return null;
        }
        $clair = implode("\n", [time() + self::VALIDITE, $login, $nouveau, $ancien]) . "\n";
        $ok = openssl_public_encrypt($clair, $chiffre, $cle, OPENSSL_PKCS1_OAEP_PADDING);
        sodium_memzero($clair);

        return $ok ? base64_encode($chiffre) : null;
    }

    /**
     * Signature SHA-256 d'un message par la clé du poste (base64 ou base64url)
     * EN: SHA-256 signature of a message by the computer key (base64 or base64url)
     */
    public function signatureValide(Ordinateur $o, string $message, string $signature): bool
    {
        $cle = $o->getCleMdp() !== null ? @openssl_pkey_get_public($o->getCleMdp()) : false;
        $brute = base64_decode(strtr($signature, '-_', '+/'), true);
        if ($cle === false || $brute === false || $brute === '') {
            return false;
        }

        return openssl_verify($message, $brute, $cle, OPENSSL_ALGO_SHA256) === 1;
    }
}
