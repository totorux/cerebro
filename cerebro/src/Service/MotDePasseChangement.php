<?php

namespace App\Service;

use App\Entity\Utilisateurs;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Changement manuel du mot de passe d'un utilisateur, appliqué par cerebro-cli sur le poste
 * (ré-emballage ecryptfs, compte local). Mots de passe pris dans la base externe s'ils y sont ;
 * sinon saisis par l'admin, gardés chiffrés (clé dérivée d'APP_SECRET) jusqu'à l'acquittement du poste.
 * EN: manual password change of a user, applied by cerebro-cli on the computer (ecryptfs rewrap, local account).
 *     Passwords taken from the external database when there; otherwise entered by the admin, kept encrypted
 *     (key derived from APP_SECRET) until the computer acknowledges.
 */
class MotDePasseChangement
{
    public const SOURCE_EXTERNE = 'externe';
    public const SOURCE_SAISIE = 'saisie';

    /** Raisons d'échec renvoyées par le poste (/visu/mdpok?etat=echec&raison=…) / Failure reasons sent by the computer */
    public const RAISONS_POSTE = [
        'mots_de_passe_vides' => 'mots de passe absents de la configuration reçue',
        'ecryptfs_ancien_refuse' => 'ecryptfs : le mot de passe actuel ne déverrouille pas le dossier personnel',
        'ecryptfs_reemballage' => 'ecryptfs : ré-emballage refusé',
        'chpasswd' => 'compte local : chpasswd a échoué',
        'acces_refuse' => 'utilisateur non autorisé sur ce poste',
        'cle_absente' => 'mots de passe chiffrés reçus mais clé du poste absente ou non acceptée',
        'dechiffrement' => 'mots de passe chiffrés illisibles ou expirés',
    ];

    public function __construct(
        private readonly ExternalDbIp $externalDb,
        #[Autowire('%kernel.secret%')] private readonly string $secret,
    ) {
    }

    /**
     * Mots de passe de la base externe (raison si inutilisables) / External database passwords (reason if unusable)
     *
     * @return array{nouveau: ?string, ancien: ?string, raison: ?string, detail: string}
     */
    public function sourceExterne(string $login): array
    {
        return $this->externalDb->motsDePasseChangement($login);
    }

    /** Libellé d'une raison de la base externe / Label of an external database reason */
    public static function libelleRaison(?string $raison): string
    {
        return match ($raison) {
            ExternalDbIp::NON_CONFIGUREE => 'base externe non configurée',
            ExternalDbIp::INJOIGNABLE => 'base externe injoignable',
            ExternalDbIp::ERREUR_SQL => 'erreur de requête sur la base externe',
            ExternalDbIp::LOGIN_ABSENT => 'aucun nouveau mot de passe pour ce login dans la base externe',
            ExternalDbIp::ANCIEN_ABSENT => 'aucun ancien mot de passe pour ce login dans la base externe',
            default => (string) $raison,
        };
    }

    /**
     * Contrôle d'une saisie : null si correcte, sinon le message (texte source à traduire)
     * EN: checks an entry: null when valid, otherwise the message (source text to translate)
     */
    public static function erreurSaisie(string $actuel, string $nouveau, string $confirmation): ?string
    {
        if ($actuel === '' || $nouveau === '') {
            return 'Saisissez le mot de passe actuel et le nouveau.';
        }
        if ($nouveau !== $confirmation) {
            return 'La confirmation ne correspond pas au nouveau mot de passe.';
        }
        if ($nouveau === $actuel) {
            return 'Le nouveau mot de passe doit être différent de l\'actuel.';
        }
        // Transport ligne par ligne, champs séparés par %#% / Line-based transport, %#%-separated fields
        foreach ([$actuel, $nouveau] as $m) {
            if (preg_match('/[\r\n\x00]/', $m) || str_contains($m, '%#%')) {
                return 'Les mots de passe ne peuvent contenir ni retour à la ligne ni la suite « %#% ».';
            }
        }

        return null;
    }

    /** Enregistre une saisie chiffrée / Stores an encrypted entry */
    public function enregistrerSaisie(Utilisateurs $u, string $actuel, string $nouveau): void
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $clair = json_encode(['actuel' => $actuel, 'nouveau' => $nouveau], JSON_THROW_ON_ERROR);
        $u->setMdpChangement(base64_encode($nonce . sodium_crypto_secretbox($clair, $nonce, $this->cle())));
        $u->setMdpChangementDate(new \DateTime());
        sodium_memzero($clair);
    }

    public function effacerSaisie(Utilisateurs $u): void
    {
        $u->setMdpChangement(null);
        $u->setMdpChangementDate(null);
    }

    /**
     * Saisie déchiffrée (null si absente ou illisible, par ex. APP_SECRET changé)
     * EN: decrypted entry (null when missing or unreadable, e.g. APP_SECRET changed)
     *
     * @return array{actuel: string, nouveau: string}|null
     */
    public function saisie(Utilisateurs $u): ?array
    {
        $brut = base64_decode((string) $u->getMdpChangement(), true);
        if ($brut === false || strlen($brut) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            return null;
        }
        $clair = sodium_crypto_secretbox_open(substr($brut, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($brut, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $this->cle());
        $donnees = $clair === false ? null : json_decode($clair, true);

        return is_array($donnees) && isset($donnees['actuel'], $donnees['nouveau']) ? $donnees : null;
    }

    /**
     * Mots de passe à envoyer au poste (configuration de l'utilisateur), ou null : rien à appliquer
     * EN: passwords to send to the computer (user configuration), or null: nothing to apply
     *
     * @return array{nouveau: string, ancien: string, source: string}|null
     */
    public function pourPoste(Utilisateurs $u): ?array
    {
        if (!$u->getNvMdp()) {
            return null;
        }
        $externe = $this->sourceExterne((string) $u->getLogin());
        if ($externe['raison'] === null) {
            return ['nouveau' => $externe['nouveau'], 'ancien' => $externe['ancien'], 'source' => self::SOURCE_EXTERNE];
        }
        $saisie = $this->saisie($u);

        return $saisie !== null ? ['nouveau' => $saisie['nouveau'], 'ancien' => $saisie['actuel'], 'source' => self::SOURCE_SAISIE] : null;
    }

    private function cle(): string
    {
        return sodium_crypto_generichash('cerebro-mdp-changement|' . $this->secret, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
    }
}
