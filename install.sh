#!/usr/bin/env bash
# Installation de Cerebro depuis un clone Git, sans Komodo : poste de développement ou serveur
# EN: Cerebro installation from a Git clone, without Komodo: development workstation or server
#
#   git clone <dépôt / repository> cerebro && cd cerebro
#   ./install.sh                         questions une à une / questions one by one
#   ./install.sh --dev --demo            poste avec démonstration / workstation with the demonstration data
#   ./install.sh --server --domain example.org --name cerebro [--demo] [--data /home/cerebro]
#   ./install.sh demo                    démonstration dans une installation existante (base vide)
#                                        EN: demonstration data into an existing installation (empty database)
#
# Langue des messages : français si la langue du système commence par « fr », anglais sinon ; --lang fr|en ou
# CEREBRO_LANG pour forcer. Les options existent en français et en anglais (--serveur / --server…).
# EN: messages in French when the system language starts with "fr", English otherwise; --lang fr|en or
#     CEREBRO_LANG to force it. Options exist in French and English (--serveur / --server…).
#
# Poste : délègue à local.sh (image construite depuis la copie, code monté, mode dev, ./local-data).
# Serveur : image construite ici puis docker-compose.yml seul, comme une Stack Komodo (mode prod, données dans --data).
# EN: workstation: hands over to local.sh (image built from the working copy, code mounted, dev mode, ./local-data).
#     Server: image built here, then docker-compose.yml alone, like a Komodo Stack (prod mode, data in --data).
# Prérequis / Requirements: Docker with "docker compose", bash. Server: run as root (or docker group member with
# write access to the data folder).
set -euo pipefail
cd "$(dirname "$0")"
export MSYS_NO_PATHCONV=1   # Git Bash : ne pas transformer « /etc/… » en chemins Windows / keep "/etc/…" as is

ENV_FILE=.env
MODE="" DEMO="" DOMAINE="" NOM="" DONNEES="" SSH_PORT="" OUI=0 ACTION=install
LANGUE="${CEREBRO_LANG:-${LC_ALL:-${LC_MESSAGES:-${LANG:-en}}}}"

# Option --lang lue avant tout message / --lang read before any message
for a in "$@"; do
    case "$a" in --lang=*) LANGUE="${a#--lang=}" ;; esac
done
prev=""
for a in "$@"; do
    [ "$prev" = "--lang" ] && LANGUE="$a"
    prev="$a"
done
case "$LANGUE" in fr*|FR*) FR=1 ;; *) FR=0 ;; esac

# Message dans la langue choisie : t "français" "English" / Message in the chosen language
t() { if [ "$FR" = "1" ]; then printf '%s' "$1"; else printf '%s' "$2"; fi; }
say() { t "$1" "$2"; echo; }
err() { t "$1" "$2" >&2; echo >&2; }

usage() {
    if [ "$FR" = "1" ]; then
        cat <<USAGE
Utilisation : ./install.sh [options]   installe Cerebro depuis ce clone
              ./install.sh demo        charge la démonstration dans une installation existante (base vide)
Options :
  --dev                      poste de développement (local.sh : code monté, mode dev, https://localhost:8443)
  --serveur | --server       serveur sans Komodo (mode prod, ports 80/443, données dans --donnees)
  --demo / --sans-demo       charger (ou non) les données de démonstration (organisation fictive)
  --domaine | --domain <d>   domaine de l'organisation (défaut exemple.fr)
  --nom | --name <nom>       nom court du serveur Cerebro (serveur ; adresse https://<nom>.<domaine>, défaut cerebro)
  --donnees | --data <dir>   dossier des données du serveur (défaut /home/cerebro)
  --ssh-port <port>          serveur : port de l'hôte pour le SSH du conteneur (défaut 2222 : le 22 sert à l'hôte)
  --oui | --yes              aucune question : valeurs par défaut pour tout ce qui n'est pas donné
  --lang fr|en               langue des messages
USAGE
    else
        cat <<USAGE
Usage: ./install.sh [options]          install Cerebro from this clone
       ./install.sh demo               load the demonstration data into an existing installation (empty database)
Options:
  --dev                      development workstation (local.sh: code mounted, dev mode, https://localhost:8443)
  --server | --serveur       server without Komodo (prod mode, ports 80/443, data in --data)
  --demo / --no-demo         load (or not) the demonstration data (fictitious organisation)
  --domain | --domaine <d>   organisation domain (default exemple.fr)
  --name | --nom <name>      short name of the Cerebro server (server; URL https://<name>.<domain>, default cerebro)
  --data | --donnees <dir>   server data folder (default /home/cerebro)
  --ssh-port <port>          server: host port of the container SSH (default 2222: 22 is usually the host's own SSH)
  --yes | --oui              no question: defaults for everything not given
  --lang fr|en               message language
USAGE
    fi
}

while [ $# -gt 0 ]; do
    case "$1" in
        demo)        ACTION=demo ;;
        --dev)       MODE=dev ;;
        --serveur|--server) MODE=serveur ;;
        --demo)      DEMO=1 ;;
        --sans-demo|--no-demo) DEMO=0 ;;
        --domaine|--domain) DOMAINE="${2:?--domain <domain>}"; shift ;;
        --nom|--name)   NOM="${2:?--name <name>}"; shift ;;
        --donnees|--data) DONNEES="${2:?--data <dir>}"; shift ;;
        --ssh-port)  SSH_PORT="${2:?--ssh-port <port>}"; shift ;;
        --oui|--yes|-y) OUI=1 ;;
        --lang)      shift ;;
        --lang=*)    ;;
        -h|--help|--aide) usage; exit 0 ;;
        *) err "Option inconnue : $1" "Unknown option: $1"; usage >&2; exit 1 ;;
    esac
    shift
done

# --- Outils / Helpers --------------------------------------------------------------------------------------------
env_get() {
    sed -n "s/^$1=//p" "$ENV_FILE" | tail -n 1 | sed -e "s/^'\(.*\)'\$/\1/" -e 's/^"\(.*\)"$/\1/'
}
# Fichier temporaire en 600 : le .env contient les mots de passe / Temporary file in 600: .env holds the passwords
env_set() {
    ( umask 077
      awk -v k="$1" -v v="$2" 'BEGIN{d=0} $0 ~ "^"k"=" {print k"="v; d=1; next} {print} END{if(!d) print k"="v}' \
          "$ENV_FILE" > "$ENV_FILE.tmp" ) && mv "$ENV_FILE.tmp" "$ENV_FILE"
}
random_pw() { LC_ALL=C tr -dc 'A-Za-z0-9' < /dev/urandom | head -c "${1:-24}" || true; }

# Question avec valeur par défaut (aucune question avec --yes) / Question with a default (none with --yes)
ask() {
    local question="$1" defaut="$2" reponse
    if [ "$OUI" = "1" ] || [ ! -t 0 ]; then echo "$defaut"; return; fi
    read -r -p "$question [$defaut] " reponse
    echo "${reponse:-$defaut}"
}
ask_yn() {
    local reponse
    reponse="$(ask "$1 ($(t o/n y/n))" "$2")"
    case "$reponse" in o|O|oui|y|Y|yes|1) echo 1 ;; *) echo 0 ;; esac
}

need_docker() {
    command -v docker > /dev/null || { err "Docker est nécessaire : https://docs.docker.com/engine/install/" "Docker is required: https://docs.docker.com/engine/install/"; exit 1; }
    docker compose version > /dev/null 2>&1 || { err "L'extension « compose » de Docker est nécessaire (docker compose)." "The Docker « compose » plugin is required (docker compose)."; exit 1; }
    docker info > /dev/null 2>&1 || { err "Docker ne répond pas : démarrez-le, ou lancez ce script en root / membre du groupe docker." "Docker does not answer: start it, or run this script as root / docker group member."; exit 1; }
}

# Version de l'image : tag Git, sinon commit / Image version: Git tag, otherwise commit
version_git() {
    # safe.directory : clone appartenant à un autre compte que celui de sudo / clone owned by another account than sudo's
    git -c safe.directory="$PWD" describe --tags --always --dirty 2>/dev/null | tr '/' '-' || echo local
}

# --- Serveur : commandes Docker sur docker-compose.yml seul / Server: Docker commands on docker-compose.yml alone ---
dcs() { docker compose -f docker-compose.yml "$@"; }

serveur_wait() {
    local max="${1:-900}" t=0 code
    t "Attente de Cerebro (premier démarrage : migrations de la base, certificat, clés)" "Waiting for Cerebro (first start: database migrations, certificate, keys)"
    while [ "$t" -lt "$max" ]; do
        code="$(dcs exec -T cerebro curl -sk -o /dev/null -w '%{http_code}' https://localhost/login 2>/dev/null || true)"
        if [ "$code" = "200" ]; then say " prêt" " ready"; return 0; fi
        printf '.'; sleep 5; t=$((t + 5))
    done
    echo
    err "Cerebro ne répond pas après ${max} s : docker compose logs -f cerebro" "Cerebro does not answer after ${max}s: docker compose logs -f cerebro"
    return 1
}

serveur_demo() {
    serveur_wait
    if dcs exec -T -u www-data -w /var/www/cerebro cerebro php bin/console cerebro:demo --no-interaction; then
        say "=> données de démonstration chargées (exemples : utilisateur amartin, poste VB-FIN-01)" "=> demonstration data loaded (examples: user amartin, computer VB-FIN-01)"
    else
        err "Démonstration non chargée : la base doit être vide." "Demonstration data not loaded: the database must be empty."
        return 1
    fi
    # Démonstration : Symfony en prod (pas de barre de débogage ni de pages d'erreur détaillées)
    # EN: demo: Symfony in prod (no debug toolbar, no detailed error pages)
    if [ "$(env_get CEREBRO_STATUS)" != "prod" ]; then
        env_set CEREBRO_STATUS prod
        say "=> CEREBRO_STATUS=prod (Symfony en production), redémarrage de Cerebro" "=> CEREBRO_STATUS=prod (Symfony in production), restarting Cerebro"
        dcs up -d cerebro
        serveur_wait
    fi
}

# --- Démonstration seule sur une installation existante / Demo only on an existing installation -----------------
if [ "$ACTION" = "demo" ]; then
    [ -f "$ENV_FILE" ] || { err "Pas de .env : installez d'abord (./install.sh)." "No .env: install first (./install.sh)."; exit 1; }
    need_docker
    if [ "$(env_get COMPOSE_PROJECT_NAME)" = "cerebro-local" ]; then
        export CEREBRO_LANG="$LANGUE"
        exec ./local.sh demo
    fi
    serveur_demo
    exit $?
fi

# --- Installation ------------------------------------------------------------------------------------------------
if [ -f "$ENV_FILE" ]; then
    err "Un .env existe déjà : Cerebro est déjà installé depuis ce dossier." "A .env already exists: Cerebro is already installed from this folder."
    err "  démarrer / arrêter : ./local.sh up|down (poste)  ou  docker compose up -d|down (serveur)" "  start / stop : ./local.sh up|down (workstation)  or  docker compose up -d|down (server)"
    err "  démonstration      : ./install.sh demo   (base vide seulement)" "  demo data    : ./install.sh demo   (empty database only)"
    err "  réinstaller        : déplacer d'abord le .env (le dossier des données et la base sont gardés)" "  reinstall    : move .env away first (the data folder and the database are kept)"
    exit 1
fi
need_docker

if [ -z "$MODE" ]; then
    case "$(ask "$(t "Installer sur un poste de développement (dev) ou un serveur (serveur) ?" "Install on a development workstation (dev) or a server (server)?")" dev)" in
        serveur|server|s) MODE=serveur ;;
        *) MODE=dev ;;
    esac
fi
[ -n "$DEMO" ] || DEMO="$(ask_yn "$(t "Charger les données de démonstration (organisation fictive) ?" "Load the demonstration data (fictitious organisation)?")" n)"
[ -n "$DOMAINE" ] || DOMAINE="$(ask "$(t "Domaine de l'organisation ?" "Organisation domain?")" exemple.fr)"
case "$DOMAINE" in *.*) ;; *) err "Domaine invalide : $DOMAINE (ex. exemple.fr)" "Invalid domain: $DOMAINE (e.g. example.org)"; exit 1 ;; esac
# DC=exemple,DC=fr
BASE_DN="$(echo "$DOMAINE" | awk -F. '{for(i=1;i<=NF;i++) printf "%sDC=%s", (i>1?",":""), $i}')"

if [ "$MODE" = "dev" ]; then
    # ---- Poste de développement : modèle env.local.example puis local.sh / Workstation: env.local.example then local.sh ----
    cp env.local.example "$ENV_FILE"
    chmod 600 "$ENV_FILE" 2>/dev/null || true
    if [ "$DOMAINE" != "exemple.fr" ]; then
        ( umask 077; sed -e "s/DC=exemple,DC=fr/$BASE_DN/g" -e "s/dc=exemple,dc=fr/$(echo "$BASE_DN" | sed 's/DC=/dc=/g')/g" \
            -e "s/exemple\.fr/$DOMAINE/g" "$ENV_FILE" > "$ENV_FILE.tmp" ) && mv "$ENV_FILE.tmp" "$ENV_FILE"
    fi
    env_set APP_SECRET "$(random_pw 64)"
    # Démonstration : Symfony en prod dès le premier démarrage / Demo: Symfony in prod from the first start
    [ "$DEMO" = "1" ] && env_set CEREBRO_STATUS prod
    export CEREBRO_LANG="$LANGUE"
    ./local.sh init
    ./local.sh up
    if [ "$DEMO" = "1" ]; then
        ./local.sh demo
    else
        ./local.sh wait
    fi
    echo
    say "Cerebro est prêt : https://localhost:$(env_get CEREBRO_HTTPS_PORT)" "Cerebro is ready: https://localhost:$(env_get CEREBRO_HTTPS_PORT)"
    [ "$DEMO" = "1" ] && say "  démonstration : Symfony en prod (CEREBRO_STATUS=prod ; dev pour développer, puis ./local.sh up)" \
        "  demo: Symfony in prod (CEREBRO_STATUS=prod; dev to develop, then ./local.sh up)"
    say "  identifiant : $(env_get CEREBRO_ADMIN_LOGIN)   mot de passe : CEREBRO_ADMIN_PASSWORD dans .env" "  login: $(env_get CEREBRO_ADMIN_LOGIN)   password: CEREBRO_ADMIN_PASSWORD in .env"
    say "  commandes courantes : ./local.sh help" "  everyday commands: ./local.sh help"
    exit 0
fi

# ---- Serveur : modèle env.example, image construite ici, docker-compose.yml seul ----
# EN: server: env.example template, image built here, docker-compose.yml alone
[ -n "$NOM" ] || NOM="$(ask "$(t "Nom court du serveur Cerebro (adresse https://<nom>.$DOMAINE) ?" "Short name of the Cerebro server (URL https://<name>.$DOMAINE)?")" cerebro)"
[ -n "$DONNEES" ] || DONNEES="$(ask "$(t "Dossier des données sur ce serveur ?" "Data folder on this server?")" /home/cerebro)"
[ -n "$SSH_PORT" ] || SSH_PORT="$(ask "$(t "Port de l'hôte pour le SSH du conteneur (le 22 sert en général au SSH de l'hôte) ?" "Host port for the container SSH (22 is usually the host's own SSH)?")" 2222)"
case "$DONNEES" in /*) ;; *) err "Le dossier des données doit être un chemin absolu : $DONNEES" "The data folder must be an absolute path: $DONNEES"; exit 1 ;; esac

mkdir -p "$DONNEES" 2>/dev/null || { err "Impossible de créer $DONNEES : lancez en root (sudo ./install.sh …)." "Cannot create $DONNEES: run as root (sudo ./install.sh …)."; exit 1; }
[ -w "$DONNEES" ] || { err "$DONNEES n'est pas accessible en écriture : lancez en root (sudo ./install.sh …)." "$DONNEES is not writable: run as root (sudo ./install.sh …)."; exit 1; }
if [ -n "$(ls -A "$DONNEES/mysql-11.4" 2>/dev/null)" ]; then
    say "Note : $DONNEES/mysql-11.4 contient déjà une base : elle est gardée (la démonstration demande une base vide)." "Note: $DONNEES/mysql-11.4 already holds a database: it is kept (demo data needs an empty one)."
fi

cp env.example "$ENV_FILE"
chmod 600 "$ENV_FILE"
( umask 077; sed -e "s/DC=exemple,DC=fr/$BASE_DN/g" -e "s/exemple\.fr/$DOMAINE/g" "$ENV_FILE" > "$ENV_FILE.tmp" ) && mv "$ENV_FILE.tmp" "$ENV_FILE"
chmod 600 "$ENV_FILE"
VERSION="$(version_git)"
# Connexion par comptes locaux : l'annuaire se règle ensuite (CEREBRO_AUTH_MODE=mixte ou ldap + EXTERNAL_AUTH_LDAP_*)
# EN: local accounts login: the directory is set up afterwards
env_set CEREBRO_AUTH_MODE local
env_set CEREBRO_ADMIN_LOGIN admin
env_set CEREBRO_ADMIN_PASSWORD "$(random_pw 14)-7"
env_set CEREBRO_IMAGE "cerebro:$VERSION"
env_set APP_SECRET "$(random_pw 64)"
env_set CEREBRO_DOMAIN "$DOMAINE"
env_set CEREBRO_URL "$NOM"
env_set CEREBRO_DATA_DIR "$DONNEES"
env_set MARIADB_DATA_DIR "$DONNEES/mysql-11.4"
env_set MARIADB_INIT_DIR "$DONNEES/echange/init-db"
env_set MARIADB_ROOT_PASSWORD "$(random_pw 24)"
env_set CEREBRO_MYSQL_PASSWORD "$(random_pw 24)"
env_set CEREBRO_RECUP_PWD "$(random_pw 20)"
env_set LOCAL_SSH_USER_PASSWORD "$(random_pw 20)"
env_set CEREBRO_SSH_PORT "$SSH_PORT"
env_set EXTERNAL_AUTH_LDAP_DOMAIN_SRV ""
if [ "$DEMO" = "1" ]; then
    # Maquette : rien n'est envoyé aux serveurs VPN / proxy (adresses fictives de la démonstration), aucun mail
    # EN: mock-up: nothing sent to the VPN / proxy servers, no mail
    env_set CEREBRO_STATUS prod
    env_set CEREBRO_TOOLS_STATUS dev
    env_set EXIM_CONFIGTYPE none
fi

for d in public repo ssh ssh-user ssh-www-data apt-cacher cert gnupg echange/init-db logs/apache2 \
         etat/repo-manager etat/cerebro-cli etat/cerebro-keys etat/version sauvegardes mysql-11.4; do
    mkdir -p "$DONNEES/$d"
done

say "=> construction de l'image cerebro:$VERSION depuis ce clone (quelques minutes la première fois)" "=> building the image cerebro:$VERSION from this clone (a few minutes the first time)"
docker build -t "cerebro:$VERSION" --build-arg CEREBRO_VERSION="$VERSION" \
    --build-arg CEREBRO_COMMIT="$(git -c safe.directory="$PWD" rev-parse --short HEAD 2>/dev/null || true)" .
say "=> démarrage (base de données, puis Cerebro)" "=> starting (database, then Cerebro)"
dcs up -d
if [ "$DEMO" = "1" ]; then
    serveur_demo
else
    serveur_wait
fi

PORT="$(env_get CEREBRO_HTTPS_PORT)"
echo
say "Cerebro est prêt : https://$NOM.$DOMAINE${PORT:+:$PORT}   (certificat auto-signé : l'accepter, ou déposer le vôtre dans $DONNEES/cert)" \
    "Cerebro is ready: https://$NOM.$DOMAINE${PORT:+:$PORT}   (self-signed certificate: accept it, or put yours in $DONNEES/cert)"
say "  identifiant : admin   mot de passe : CEREBRO_ADMIN_PASSWORD dans $(pwd)/.env (à garder : chmod 600, jamais dans Git)" \
    "  login: admin   password: CEREBRO_ADMIN_PASSWORD in $(pwd)/.env (keep this file: chmod 600, never in Git)"
say "  compte des postes (/visu) : CEREBRO_RECUP_LOGIN / CEREBRO_RECUP_PWD dans .env" "  computers account (/visu): CEREBRO_RECUP_LOGIN / CEREBRO_RECUP_PWD in .env"
say "  ensuite : annuaire (CEREBRO_AUTH_MODE, EXTERNAL_AUTH_LDAP_*), messagerie (EXIM_*), serveurs VPN / proxy, puis" \
    "  next steps: directory (CEREBRO_AUTH_MODE, EXTERNAL_AUTH_LDAP_*), mail (EXIM_*), VPN / proxy servers, then"
say "              docker compose up -d   pour appliquer les changements du .env" "              docker compose up -d   to apply .env changes"
if [ "$DEMO" = "1" ]; then
    say "  maquette : Symfony en prod, CEREBRO_TOOLS_STATUS=dev et EXIM_CONFIGTYPE=none (à rétablir avant un vrai usage)" \
        "  demo mode: Symfony in prod, CEREBRO_TOOLS_STATUS=dev and EXIM_CONFIGTYPE=none (set them back before real use)"
fi
exit 0
