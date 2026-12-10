<?php
/**
 * Génère le .env.local de Symfony à partir des variables d'environnement du conteneur
 * (elles-mêmes issues du .env Docker). Appelé par l'entrypoint à chaque démarrage.
 *
 * Usage : php generate-env-local.php /var/www/cerebro/.env.local
 *
 * EN: generates the Symfony .env.local from the container environment variables
 * (themselves coming from the Docker .env). Called by the entrypoint on each start.
 */

$dest = $argv[1] ?? null;
if (!$dest) {
    fwrite(STDERR, "Usage : php generate-env-local.php <fichier>\n");
    exit(1);
}

function env(string $name, ?string $default = null): ?string
{
    $v = getenv($name);
    return ($v === false || $v === '') ? $default : $v;
}

/** Valeur entre guillemets pour le format .env de Symfony (aucune interprétation). / Quoted value for the Symfony .env format (no interpretation). */
function quote(string $v): string
{
    if (strpos($v, "'") === false) {
        return "'" . $v . "'"; // apostrophes : rien n'est interprété
    }
    // contient une apostrophe : guillemets doubles, on neutralise \ " $ / contains an apostrophe: double quotes, \ " $ escaped
    return '"' . str_replace(['\\', '"', '$'], ['\\\\', '\\"', '\\$'], $v) . '"';
}

$status = env('CEREBRO_STATUS', 'prod');

// URL de connexion : identifiants encodés (un @, : ou / dans le mot de passe ne casse plus l'URL)
// EN: connection URL: encoded credentials (an @, : or / in the password no longer breaks the URL)
$mariadbVersion = env('MARIADB_VERSION', '11.4');
if (preg_match('/^\d+\.\d+$/', $mariadbVersion)) {
    $mariadbVersion .= '.0';
}
$databaseUrl = sprintf(
    'mysql://%s:%s@%s:%s/%s?serverVersion=%s-MariaDB&charset=utf8mb4',
    rawurlencode((string) env('CEREBRO_MYSQL_LOGIN', 'cerebro')),
    rawurlencode((string) env('CEREBRO_MYSQL_PASSWORD', '')),
    env('MARIADB_SERVER', 'cerebrodb-git'),
    env('MARIADB_PORT', '3306'),
    rawurlencode((string) env('CEREBRO_MYSQL_DB', 'cerebro')),
    $mariadbVersion
);

$vars = [
    'APP_ENV' => $status,
    'APP_DEBUG' => $status === 'dev' ? '1' : '0',
    'APP_SECRET' => env('APP_SECRET', ''),
    'DATABASE_URL' => $databaseUrl,
    'LOCALDOMAINE' => env('LOCALDOMAINE', '@' . env('CEREBRO_DOMAIN', '')),
    'CEREBRO_DOMAIN' => env('CEREBRO_DOMAIN', ''),
    'CEREBRO_URL' => env('CEREBRO_URL', ''),
    'DEFAULT_URI' => 'https://' . env('CEREBRO_URL', 'localhost') . (env('CEREBRO_DOMAIN') ? '.' . env('CEREBRO_DOMAIN') : ''),
    // Connexion : ldap, local ou mixte (contrôlé par l'entrypoint) / Sign-in: ldap, local or mixte (checked by the entrypoint)
    'CEREBRO_AUTH_MODE' => env('CEREBRO_AUTH_MODE', 'ldap'),
    // Longueur minimale des mots de passe locaux (contrôlée par l'entrypoint) / Minimum length of local passwords (checked by the entrypoint)
    'CEREBRO_PASSWORD_MIN_LENGTH' => env('CEREBRO_PASSWORD_MIN_LENGTH', '12'),
    // Langue par défaut de l'interface (contrôlée par l'entrypoint) / Default interface language (checked by the entrypoint)
    'CEREBRO_LOCALE' => env('CEREBRO_LOCALE', 'fr'),
    // Adresse publique du code source (lien de la page « À propos ») / Public source code address (About page link)
    'CEREBRO_SOURCE_URL' => env('CEREBRO_SOURCE_URL', ''),
    // Site du dépôt principal (« Réseau - site ») / Main repository site ("Network - site")
    'REPO_MAIN_SITE' => env('REPO_MAIN_SITE', 'PRINCIPAL'),
    // Partage personnel des postes : serveur SMB et domaine (déduits du domaine par l'entrypoint)
    // EN: computers' personal share: SMB server and domain (derived from the domain by the entrypoint)
    'SMB_PERSO_SERVER' => env('SMB_PERSO_SERVER', 'm-smb.' . env('CEREBRO_DOMAIN', 'localdomain')),
    'SMB_DOMAIN' => env('SMB_DOMAIN', explode('.', (string) env('CEREBRO_DOMAIN', ''))[0]),
    // Clés et certificats : seuil d'adoption (%) avant une bascule, et période d'activité des postes (jours)
    // EN: keys and certificates: adoption threshold (%) before a switch, and computer activity period (days)
    'CEREBRO_KEYS_ADOPTION' => env('CEREBRO_KEYS_ADOPTION', '100'),
    'CEREBRO_KEYS_ADOPTION_DAYS' => env('CEREBRO_KEYS_ADOPTION_DAYS', '60'),
    // Changement de mot de passe : envoi en clair autorisé aux postes sans clé (transition) / plain sending to keyless computers
    'CEREBRO_MDP_EN_CLAIR' => env('CEREBRO_MDP_EN_CLAIR', '1'),
];
// CEREBRO_ADMIN_* (premier administrateur) : volontairement absentes de .env.local / (first administrator): deliberately left out of .env.local

// Toutes les variables EXTERNAL_* (LDAP, base externe, plages VPN...) / All EXTERNAL_* variables (LDAP, external database, VPN ranges...)
$all = getenv();
ksort($all);
foreach ($all as $name => $value) {
    if (strpos($name, 'EXTERNAL_') === 0) {
        // Ancienne syntaxe des filtres LDAP (Symfony 4) : {username} -> {user_identifier} / Old LDAP filter syntax (Symfony 4)
        if (strpos($name, 'EXTERNAL_AUTH_LDAP_') === 0) {
            $value = str_replace('{username}', '{user_identifier}', $value);
        }
        $vars[$name] = $value;
    }
}

$out = "# Généré par l'entrypoint Docker le " . date('Y-m-d H:i:s') . " à partir du .env Docker.\n"
     . "# NE PAS MODIFIER : modifier le .env Docker puis recréer le conteneur.\n"
     . "# EN: generated by the Docker entrypoint from the Docker .env. DO NOT EDIT: edit the Docker .env then recreate the container.\n";
foreach ($vars as $name => $value) {
    $out .= $name . '=' . quote((string) $value) . "\n";
}

$tmp = $dest . '.tmp';
if (file_put_contents($tmp, $out) === false || !rename($tmp, $dest)) {
    fwrite(STDERR, "Cannot write: $dest\n");
    exit(1);
}
echo "=> $dest generated (" . count($vars) . " variables)\n";
