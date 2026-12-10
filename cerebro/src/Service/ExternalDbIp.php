<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;

/**
 * Base externe ExternalDB : mot de passe d'un login (proxy) et IP d'un accès distant (OpenVPN, WireGuard).
 * Ne lève jamais d'exception : en cas d'échec, « raison » dit pourquoi (base injoignable, requête en erreur,
 * plage non configurée, login absent, aucune IP dans la plage) et « detail » donne le message technique.
 * La connexion est ouverte une seule fois par requête ; un échec de connexion n'est pas retenté (pas de double attente).
 * EN: ExternalDB external database: password of a login (proxy) and IP of a remote access (OpenVPN, WireGuard).
 *     Never throws: on failure, "raison" says why and "detail" holds the technical message.
 *     The connection is opened once per request; a failed connection is not retried (no double wait).
 */
class ExternalDbIp
{
    public const INJOIGNABLE = 'injoignable';
    public const ERREUR_SQL = 'erreur_sql';
    public const MOTIF_VIDE = 'motif_vide';
    public const LOGIN_ABSENT = 'login_absent';
    public const AUCUNE_IP = 'aucune_ip';
    public const NON_CONFIGUREE = 'non_configuree';
    public const ANCIEN_ABSENT = 'ancien_absent';

    /** Délai de connexion (secondes) / Connection timeout (seconds) */
    private const DELAI = 5;

    private ?\PDO $pdo = null;
    private ?string $echecConnexion = null;

    public function __construct(private readonly ParameterBagInterface $params)
    {
    }

    /**
     * Mot de passe du login (pass_mess, sinon pass_win). Sert au proxy, pas à la recherche d'IP.
     * EN: login password (pass_mess, else pass_win). Used by the proxy, not by the IP lookup.
     *
     * @return array{mdp: ?string, raison: ?string, detail: string}
     */
    public function motDePasse(string $login): array
    {
        try {
            $pdo = $this->connexion();
        } catch (\Throwable $e) {
            return ['mdp' => null, 'raison' => self::INJOIGNABLE, 'detail' => $this->detail($e)];
        }
        try {
            $ligne = $this->premiere($pdo, 'external_sql_user_by_login_mess', ['login' => $login]);
            if ($ligne && ($ligne['pass_mess'] ?? '') !== '') {
                return ['mdp' => (string) $ligne['pass_mess'], 'raison' => null, 'detail' => ''];
            }
            $ligne = $this->premiere($pdo, 'external_sql_user_by_login_win', ['login' => $login]);
            if ($ligne && ($ligne['pass_win'] ?? '') !== '') {
                return ['mdp' => (string) $ligne['pass_win'], 'raison' => null, 'detail' => ''];
            }

            return ['mdp' => null, 'raison' => self::LOGIN_ABSENT, 'detail' => ''];
        } catch (\Throwable $e) {
            return ['mdp' => null, 'raison' => self::ERREUR_SQL, 'detail' => $this->detail($e)];
        }
    }

    /**
     * Nouveau et ancien mot de passe d'un login pour le changement manuel (pass_mess / pass_mess_old).
     * « raison » : non_configuree (hôte ou requêtes vides), injoignable, erreur_sql, login_absent
     * (pas de nouveau mot de passe), ancien_absent (pas d'ancien mot de passe).
     * EN: new and old password of a login for the manual change. "raison" says why they are not usable.
     *
     * @return array{nouveau: ?string, ancien: ?string, raison: ?string, detail: string}
     */
    public function motsDePasseChangement(string $login): array
    {
        $echec = static fn (string $raison, string $detail = '') => ['nouveau' => null, 'ancien' => null, 'raison' => $raison, 'detail' => $detail];
        foreach (['external_db_host', 'external_sql_user_by_login_mess', 'external_sql_user_by_login_mess_old'] as $p) {
            if (trim((string) ($this->params->has($p) ? $this->params->get($p) : '')) === '') {
                return $echec(self::NON_CONFIGUREE, strtoupper($p) . ' non renseigné');
            }
        }
        try {
            $pdo = $this->connexion();
        } catch (\Throwable $e) {
            return $echec(self::INJOIGNABLE, $this->detail($e));
        }
        try {
            $nouveau = $this->premiere($pdo, 'external_sql_user_by_login_mess', ['login' => $login]);
            if (!$nouveau || (string) ($nouveau['pass_mess'] ?? '') === '') {
                return $echec(self::LOGIN_ABSENT);
            }
            $ancien = $this->premiere($pdo, 'external_sql_user_by_login_mess_old', ['login' => $login]);
            if (!$ancien || (string) ($ancien['pass_mess_old'] ?? '') === '') {
                return $echec(self::ANCIEN_ABSENT);
            }

            return ['nouveau' => (string) $nouveau['pass_mess'], 'ancien' => (string) $ancien['pass_mess_old'], 'raison' => null, 'detail' => ''];
        } catch (\Throwable $e) {
            return $echec(self::ERREUR_SQL, $this->detail($e));
        }
    }

    /**
     * IP du login dans la plage $motif (motif SQL LIKE) : IP secondaire, sinon IP principale ; OS du poste.
     * EN: login IP in the $motif range (SQL LIKE pattern): secondary IP, else main IP; computer OS.
     *
     * @return array{ip: ?string, os: ?string, lignes: list<array<string, mixed>>, raison: ?string, detail: string}
     */
    public function rechercherIp(string $login, ?string $motif): array
    {
        $echec = static fn (string $raison, string $detail = '') => ['ip' => null, 'os' => null, 'lignes' => [], 'raison' => $raison, 'detail' => $detail];

        $motif = trim((string) $motif);
        if ($motif === '') {
            return $echec(self::MOTIF_VIDE);
        }
        try {
            $pdo = $this->connexion();
        } catch (\Throwable $e) {
            return $echec(self::INJOIGNABLE, $this->detail($e));
        }
        try {
            $utilisateur = $this->premiere($pdo, 'external_sql_idx_by_login_mess', ['login' => $login])
                ?: $this->premiere($pdo, 'external_sql_idx_by_login_win', ['login' => $login]);
            if (!$utilisateur || !isset($utilisateur['idx'])) {
                return $echec(self::LOGIN_ABSENT);
            }
            $parametres = ['userIdx' => $utilisateur['idx'], 'ipPattern' => $motif];
            $lignes = $this->toutes($pdo, 'external_sql_ip', $parametres)
                ?: $this->toutes($pdo, 'external_sql_ip_fallback', $parametres);
            if (!$lignes) {
                return $echec(self::AUCUNE_IP);
            }
            $requeteOs = $pdo->prepare((string) $this->params->get('external_sql_os'));
            foreach ($lignes as &$ligne) {
                $requeteOs->execute(['numInt' => $ligne['num_int'] ?? null]);
                $os = $requeteOs->fetch();
                $ligne['os'] = $os ? $os['os'] : null;
            }
            unset($ligne);

            return ['ip' => (string) $lignes[0]['ip_bis'], 'os' => $lignes[0]['os'], 'lignes' => $lignes, 'raison' => null, 'detail' => ''];
        } catch (\Throwable $e) {
            return $echec(self::ERREUR_SQL, $this->detail($e));
        }
    }

    private function connexion(): \PDO
    {
        if ($this->pdo !== null) {
            return $this->pdo;
        }
        if ($this->echecConnexion !== null) {
            throw new \RuntimeException($this->echecConnexion);
        }
        $hote = (string) $this->params->get('external_db_host');
        if ($hote === '') {
            $this->echecConnexion = 'EXTERNAL_DB_HOST non renseigné';
            throw new \RuntimeException($this->echecConnexion);
        }
        try {
            $this->pdo = new \PDO(
                sprintf('mysql:host=%s;dbname=%s;charset=%s', $hote, $this->params->get('external_db_name'), $this->params->get('external_db_charset')),
                (string) $this->params->get('external_db_user'),
                (string) $this->params->get('external_db_password'),
                [
                    \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                    \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
                    \PDO::ATTR_TIMEOUT => self::DELAI,
                ]
            );
        } catch (\Throwable $e) {
            $this->echecConnexion = $this->detail($e);
            throw new \RuntimeException($this->echecConnexion);
        }

        return $this->pdo;
    }

    /** @return array<string, mixed>|false */
    private function premiere(\PDO $pdo, string $parametre, array $valeurs): array|false
    {
        $requete = $pdo->prepare($this->requete($parametre));
        $requete->execute($valeurs);

        return $requete->fetch();
    }

    /** @return list<array<string, mixed>> */
    private function toutes(\PDO $pdo, string $parametre, array $valeurs): array
    {
        $requete = $pdo->prepare($this->requete($parametre));
        $requete->execute($valeurs);

        return $requete->fetchAll();
    }

    private function requete(string $parametre): string
    {
        $sql = trim((string) $this->params->get($parametre));
        if ($sql === '') {
            throw new \RuntimeException(strtoupper($parametre) . ' non renseigné');
        }

        return $sql;
    }

    /** Message technique court, sans le mot de passe de connexion / Short technical message, without the connection password */
    private function detail(\Throwable $e): string
    {
        $message = trim($e->getMessage());
        $mdp = (string) $this->params->get('external_db_password');
        if (strlen($mdp) >= 4) {
            $message = str_replace($mdp, '********', $message);
        }

        return mb_substr($message, 0, 200);
    }
}
