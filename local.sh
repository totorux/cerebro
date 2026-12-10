#!/usr/bin/env bash
# Cerebro sur un poste de développement, sans Komodo (docker-compose.yml + docker-compose.local.yml)
# EN: Cerebro on a workstation, without Komodo (docker-compose.yml + docker-compose.local.yml)
#
#   cp env.local.example .env
#   ./local.sh init       dossiers ./local-data, mots de passe manquants, construction de l'image
#                         EN: ./local-data folders, missing passwords, image build
#   ./local.sh up         démarre / starts (https://localhost:8443 avec les ports par défaut / default ports)
#   ./local.sh demo       données de démonstration (base vide) / demonstration data (empty database)
# Tout en une fois depuis un clone / All at once from a clone: ./install.sh --dev [--demo]
#
# Langue des messages : français si la langue du système commence par « fr », anglais sinon (CEREBRO_LANG=fr|en).
# EN: messages in French when the system language starts with "fr", English otherwise (CEREBRO_LANG=fr|en).
# Linux, macOS, Windows (WSL ou Git Bash), avec Docker Engine ou Docker Desktop / with Docker Engine or Desktop.
set -euo pipefail
cd "$(dirname "$0")"
export MSYS_NO_PATHCONV=1   # Git Bash : ne pas transformer « /CN=… » ou « /etc/… » en chemins Windows

ENV_FILE=.env
DATA=./local-data

dc() { docker compose -f docker-compose.yml -f docker-compose.local.yml "$@"; }

LANGUE="${CEREBRO_LANG:-${LC_ALL:-${LC_MESSAGES:-${LANG:-en}}}}"
case "$LANGUE" in fr*|FR*) FR=1 ;; *) FR=0 ;; esac
# Message dans la langue choisie : t "français" "English" / Message in the chosen language
t() { if [ "$FR" = "1" ]; then printf '%s' "$1"; else printf '%s' "$2"; fi; }
say() { t "$1" "$2"; echo; }
err() { t "$1" "$2" >&2; echo >&2; }

# Valeur d'une variable du .env (sans l'exécuter) / Value of a .env variable (without running it)
env_get() {
    sed -n "s/^$1=//p" "$ENV_FILE" | tail -n 1 | sed -e "s/^'\(.*\)'\$/\1/" -e 's/^"\(.*\)"$/\1/'
}
# Remplace ou ajoute une variable du .env (portable : sans « sed -i ») / Sets a .env variable (portable: no "sed -i")
env_set() {
    awk -v k="$1" -v v="$2" 'BEGIN{d=0} $0 ~ "^"k"=" {print k"="v; d=1; next} {print} END{if(!d) print k"="v}' \
        "$ENV_FILE" > "$ENV_FILE.tmp" && mv "$ENV_FILE.tmp" "$ENV_FILE"
}
random_pw() { LC_ALL=C tr -dc 'A-Za-z0-9' < /dev/urandom | head -c "${1:-24}"; }

need_env() {
    if [ ! -f "$ENV_FILE" ]; then
        err "Pas de .env : copiez d'abord le modèle du poste :  cp env.local.example .env" "No .env: copy the workstation template first:  cp env.local.example .env"
        exit 1
    fi
    # Garde-fou : ne jamais lancer ce script avec le .env du serveur / Safety: never run this script with the server .env
    if [ "$(env_get COMPOSE_PROJECT_NAME)" != "cerebro-local" ] && [ "${CEREBRO_LOCAL_FORCE:-0}" != "1" ]; then
        err "Ce .env ne ressemble pas à celui d'un poste (COMPOSE_PROJECT_NAME n'est pas cerebro-local)." "This .env does not look like a workstation one (COMPOSE_PROJECT_NAME is not cerebro-local)."
        err "Partez de env.local.example, ou mettez CEREBRO_LOCAL_FORCE=1 si c'est voulu." "Start from env.local.example, or set CEREBRO_LOCAL_FORCE=1 if you really mean it."
        exit 1
    fi
}

cmd_init() {
    need_env
    # Mots de passe locaux manquants / Missing local passwords
    for k in MARIADB_ROOT_PASSWORD CEREBRO_MYSQL_PASSWORD; do
        [ -n "$(env_get "$k")" ] || { env_set "$k" "$(random_pw 24)"; say "=> $k généré dans .env" "=> $k generated in .env"; }
    done
    if [ -z "$(env_get CEREBRO_ADMIN_PASSWORD)" ]; then
        # Règles des comptes locaux : 12 caractères mini, un chiffre, un caractère spécial
        env_set CEREBRO_ADMIN_PASSWORD "$(random_pw 14)-7"
        say "=> CEREBRO_ADMIN_PASSWORD généré dans .env" "=> CEREBRO_ADMIN_PASSWORD generated in .env"
    fi
    # Compte des postes (/visu, /ovpn) : nécessaire pour tester cerebro-cli et les pages /visu/keyring en local
    # EN: computers account (/visu, /ovpn): needed to test cerebro-cli and the /visu/keyring pages locally
    [ -n "$(env_get CEREBRO_RECUP_LOGIN)" ] || env_set CEREBRO_RECUP_LOGIN recup
    [ -n "$(env_get CEREBRO_RECUP_PWD)" ] || { env_set CEREBRO_RECUP_PWD "$(random_pw 20)"; say "=> CEREBRO_RECUP_PWD généré dans .env" "=> CEREBRO_RECUP_PWD generated in .env"; }
    chmod 600 "$ENV_FILE" 2>/dev/null || true
    # Dossiers des volumes / Volume folders
    for d in public repo ssh ssh-user ssh-www-data apt-cacher cert gnupg echange logs/apache2 cron init-db \
             etat/repo-manager etat/cerebro-cli etat/cerebro-keys etat/version sauvegardes; do
        mkdir -p "$DATA/$d"
    done
    # Monté comme fichier dans le conteneur : doit exister avant le démarrage (sinon Docker crée un dossier)
    [ -f "$DATA/cron/cerebro" ] || : > "$DATA/cron/cerebro"
    say "=> construction de l'image depuis la copie de travail (quelques minutes la première fois)" "=> building the image from the working copy (a few minutes the first time)"
    dc build cerebro
    # Certificat HTTPS, clé GPG des dépôts et clé SSH : créés par le conteneur à son premier démarrage
    echo
    say "Prêt. Démarrer avec :  ./local.sh up" "Ready. Start with:  ./local.sh up"
    say "Pour partir d'une copie de la base de production : déposer le .sql ou .sql.gz dans $DATA/init-db" "To start from a copy of the production database: put the .sql or .sql.gz in $DATA/init-db"
    say "avant le premier démarrage (importé seulement dans une base vide), ou plus tard : ./local.sh db-import <fichier>" "before the first start (imported only into an empty database), or later: ./local.sh db-import <file>"
}

cmd_up() {
    need_env
    [ -d "$DATA/cert" ] || { err "Lancez d'abord ./local.sh init" "Run ./local.sh init first"; exit 1; }
    dc up -d "$@"
    echo
    say "Cerebro      : https://localhost:$(env_get CEREBRO_HTTPS_PORT)  (certificat auto-signé créé au premier démarrage : l'accepter dans le navigateur)" \
        "Cerebro      : https://localhost:$(env_get CEREBRO_HTTPS_PORT)  (self-signed certificate created on the first start: accept it in the browser)"
    say "Console SQL  : ./local.sh db   (la base n'est joignable que par Cerebro, comme sur le serveur)" "SQL console  : ./local.sh db   (the database is only reachable by Cerebro, as on the server)"
    say "Connexion    : $(env_get CEREBRO_ADMIN_LOGIN) / mot de passe : CEREBRO_ADMIN_PASSWORD dans .env" "Login        : $(env_get CEREBRO_ADMIN_LOGIN) / password: CEREBRO_ADMIN_PASSWORD in .env"
    say "Démarrage    : ./local.sh logs   (le premier démarrage passe les migrations de la base)" "Start log    : ./local.sh logs   (the first start runs the database migrations)"
    say "Clés         : https://localhost:$(env_get CEREBRO_HTTPS_PORT)/admin/cles/   (ou ./local.sh keys status)" "Keys         : https://localhost:$(env_get CEREBRO_HTTPS_PORT)/admin/cles/   (or ./local.sh keys status)"
}

# Page /visu vue par un poste (compte CEREBRO_RECUP_*), depuis le conteneur
# EN: /visu page as seen by a computer (CEREBRO_RECUP_* account), from inside the container
cmd_visu() {
    need_env
    local path="${1:?$(t "utilisation : ./local.sh visu <chemin>   ex. keyring/capabilities" "usage: ./local.sh visu <path>   e.g. keyring/capabilities")}"
    shift
    dc exec -T cerebro sh -c 'curl -sk -u "$CEREBRO_RECUP_LOGIN:$CEREBRO_RECUP_PWD" "$@" "https://localhost/visu/$0"' "$path" "$@"
}

# Dialogue d'un cerebro-cli 86 avec ce serveur : capacités, signalement, paquet de secours
# EN: dialogue of a cerebro-cli 86 with this server: capabilities, report, rescue package
cmd_client_check() {
    need_env
    local host="${1:-poste-local-test}"
    say "== capacités" "== capabilities"
    cmd_visu keyring/capabilities
    say "== signalement en tant que $host (visible dans Clés du serveur > Postes et versions)" "== report as $host (shows up in Server keys > Computers and versions)"
    cmd_visu "keyring/report?host=$host&version=&cli=86&trust=legacy&sources=plain"
    say "== paquet de secours (/visu/keyring/latest.deb)" "== rescue package (/visu/keyring/latest.deb)"
    cmd_visu keyring/latest.deb -o /dev/null -w 'HTTP %{http_code}, %{size_download} bytes\n'
}

# Attend que Cerebro réponde (premier démarrage : migrations, certificat, clés) / Waits until Cerebro answers
cmd_wait() {
    need_env
    local max="${1:-900}" t=0 code
    t "Attente de Cerebro (premier démarrage : migrations de la base, certificat, clés)" "Waiting for Cerebro (first start: database migrations, certificate, keys)"
    while [ "$t" -lt "$max" ]; do
        code="$(dc exec -T cerebro curl -sk -o /dev/null -w '%{http_code}' https://localhost/login 2>/dev/null || true)"
        if [ "$code" = "200" ]; then say " prêt" " ready"; return 0; fi
        printf '.'; sleep 5; t=$((t + 5))
    done
    echo
    err "Cerebro ne répond pas après ${max} s : ./local.sh logs" "Cerebro does not answer after ${max}s: ./local.sh logs"
    return 1
}

# Données de démonstration (Communauté du Val de Brume, fictive) : seulement dans une base vide
# EN: demonstration data (fictitious): only into an empty database
cmd_demo() {
    need_env
    cmd_wait
    if dc exec -T -u www-data -w /var/www/cerebro cerebro php bin/console cerebro:demo --no-interaction; then
        say "=> données de démonstration chargées (exemples : utilisateur amartin, poste VB-FIN-01)" "=> demonstration data loaded (examples: user amartin, computer VB-FIN-01)"
    else
        err "Démonstration non chargée : la base doit être vide (./local.sh reset, puis up et demo)." "Demonstration data not loaded: the database must be empty (./local.sh reset, then up and demo)."
        return 1
    fi
    # Démonstration : Symfony en prod (pas de barre de débogage ni de pages d'erreur détaillées).
    # Pour développer ensuite : CEREBRO_STATUS=dev dans .env, puis ./local.sh up
    # EN: demo: Symfony in prod (no debug toolbar, no detailed error pages). To develop afterwards:
    # EN: CEREBRO_STATUS=dev in .env, then ./local.sh up
    if [ "$(env_get CEREBRO_STATUS)" != "prod" ]; then
        env_set CEREBRO_STATUS prod
        say "=> CEREBRO_STATUS=prod (Symfony en production), redémarrage de Cerebro" "=> CEREBRO_STATUS=prod (Symfony in production), restarting Cerebro"
        dc up -d cerebro
        cmd_wait
    fi
    say "   Symfony en prod ; pour développer : CEREBRO_STATUS=dev dans .env, puis ./local.sh up" \
        "   Symfony in prod; to develop: CEREBRO_STATUS=dev in .env, then ./local.sh up"
}

cmd_db_import() {
    need_env
    local f="${1:?$(t "utilisation : ./local.sh db-import fichier.sql[.gz]" "usage: ./local.sh db-import file.sql[.gz]")}"
    [ -r "$f" ] || { err "Fichier introuvable : $f" "File not found: $f"; exit 1; }
    local root db
    root="$(env_get MARIADB_ROOT_PASSWORD)"; db="$(env_get CEREBRO_MYSQL_DB)"; db="${db:-cerebro}"
    say "=> import de $f dans la base $db (son contenu actuel est remplacé)" "=> importing $f into the $db database (its current content is replaced)"
    case "$f" in
        *.gz) gunzip -c "$f" ;;
        *)    cat "$f" ;;
    esac | dc exec -T -e MYSQL_PWD="$root" cerebrodb-git mariadb -u root "$db"
    say "=> redémarrage de Cerebro (migrations mises à jour)" "=> restarting Cerebro (migrations brought up to date)"
    dc restart cerebro
}

# Console SQL dans le conteneur MariaDB (la base n'est pas joignable depuis le poste : réseau interne)
# EN: SQL console in the MariaDB container (the database is not reachable from the workstation: internal network)
cmd_db() {
    need_env
    local root db
    root="$(env_get MARIADB_ROOT_PASSWORD)"; db="$(env_get CEREBRO_MYSQL_DB)"; db="${db:-cerebro}"
    if [ -t 0 ]; then
        dc exec -e MYSQL_PWD="$root" cerebrodb-git mariadb -u root "$db" "$@"
    else
        dc exec -T -e MYSQL_PWD="$root" cerebrodb-git mariadb -u root "$db" "$@"
    fi
}

cmd_reset() {
    need_env
    say "Cela supprime les conteneurs ET la base locale (volume cerebro-local-mysql)." "This removes the containers AND the local database (volume cerebro-local-mysql)."
    say "./local-data (certificat, fichiers publics, sauvegardes) est gardé." "./local-data (certificate, public files, backups) is kept."
    read -r -p "$(t "Tapez « oui » pour continuer : " "Type 'yes' to continue: ")" ok
    case "$ok" in oui|yes) ;; *) say "Annulé." "Cancelled."; exit 0 ;; esac
    dc down -v
}

usage() {
    if [ "$FR" = "1" ]; then
        cat <<USAGE
Utilisation : ./local.sh <commande>
  init               dossiers ./local-data, mots de passe manquants, construction de l'image
  up                 démarre (construit l'image si elle n'existe pas)
  build              reconstruit l'image (après composer.json/lock, Dockerfile ou rootfs/), puis redémarre
  down               arrête et supprime les conteneurs (la base est gardée)
  restart            redémarre Cerebro (entrypoint à nouveau : .env, migrations, cache)
  logs               suit le journal de Cerebro
  shell              shell dans le conteneur Cerebro
  console <args>     console Symfony en www-data (ex. ./local.sh console debug:router)
  db [args]          console SQL dans la base locale (ex. ./local.sh db -e "SHOW TABLES")
  db-import <fich.>  importe une sauvegarde .sql / .sql.gz dans la base locale
  demo               charge les données de démonstration (organisation fictive ; base vide seulement) et passe Symfony en prod
  wait               attend que Cerebro réponde (premier démarrage)
  keys <commande>    outil des clés et certificats dans le conteneur (./local.sh keys help, keys status, keys init…)
  visu <chemin>      page /visu vue par un poste (ex. ./local.sh visu keyring/capabilities)
  client-check [pc]  ce que voit un cerebro-cli 86 : capacités, signalement (faux poste), paquet de secours
  reset              supprime les conteneurs et la base locale
  ps                 état des conteneurs
Les modifications du code (src, templates, translations, config, migrations, public/css, public/js) sont visibles
tout de suite : elles sont montées depuis la copie de travail, sans reconstruction.
USAGE
        return
    fi
    cat <<USAGE
Usage: ./local.sh <command>
  init               ./local-data folders, missing passwords, image build
  up                 start (builds the image if it does not exist)
  build              rebuild the image (after composer.json/lock, Dockerfile or rootfs/ changes), then restart
  down               stop and remove the containers (the database is kept)
  restart            restart Cerebro (entrypoint again: .env, migrations, cache)
  logs               follow the Cerebro log
  shell              shell in the Cerebro container
  console <args>     Symfony console as www-data (e.g. ./local.sh console debug:router)
  db [args]          SQL console in the local database (e.g. ./local.sh db -e "SHOW TABLES")
  db-import <file>   import a .sql / .sql.gz dump into the local database
  demo               load the demonstration data (fictitious organisation; empty database only) and switch Symfony to prod
  wait               wait until Cerebro answers (first start)
  keys <command>     keys and certificates tool in the container (./local.sh keys help, keys status, keys init...)
  visu <path>        /visu page as seen by a computer (e.g. ./local.sh visu keyring/capabilities)
  client-check [pc]  what a cerebro-cli 86 sees: capabilities, report (fake computer), rescue package
  reset              remove the containers and the local database
  ps                 container status
Code changes (src, templates, translations, config, migrations, public/css, public/js) are visible
immediately: they are mounted from the working copy, no rebuild needed.
USAGE
}

case "${1:-}" in
    init)      cmd_init ;;
    up)        shift; cmd_up "$@" ;;
    build)     need_env; dc build cerebro && dc up -d ;;
    down)      need_env; dc down ;;
    restart)   need_env; dc restart cerebro ;;
    logs)      need_env; dc logs -f --tail=200 cerebro ;;
    shell)     need_env; dc exec -w /var/www/cerebro cerebro bash ;;
    console)   need_env; shift; dc exec -u www-data -w /var/www/cerebro cerebro php bin/console "$@" ;;
    db)        shift; cmd_db "$@" ;;
    db-import) need_env; shift; cmd_db_import "$@" ;;
    demo)      cmd_demo ;;
    wait)      shift; cmd_wait "$@" ;;
    keys)      need_env; shift; dc exec cerebro /var/repo/cerebro-keys "$@" ;;
    visu)      shift; cmd_visu "$@" ;;
    client-check) shift; cmd_client_check "$@" ;;
    reset)     cmd_reset ;;
    ps)        need_env; dc ps ;;
    *)         usage ;;
esac
