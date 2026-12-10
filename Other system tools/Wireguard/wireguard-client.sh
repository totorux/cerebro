#!/bin/bash
# ===================================================================
# Script : wireguard-client.sh
# Rôle   : Gestion des clients WireGuard (CRUD)
# ===================================================================

set -Eeuo pipefail

##############################################################################
# CONFIG
##############################################################################
APP_ENV=prod # dev or prod
DEBUG="${DEBUG:-1}" # 1 = logs détaillés (niveau DEBUG, dans le fichier uniquement), 0 = INFO/WARN/ERROR
WG_DIR="/etc/wireguard"
CONFIG_FILE="$WG_DIR/clients.yaml"
KEY_DIR="$WG_DIR/keys"
CLIENT_DIR="$WG_DIR/clients"
LOG_FILE="/var/log/wireguard.log"
WIREGUARD_SCRIPT="$WG_DIR/sync-wireguard.sh"
ALERT_MAIL="admin@exemple.com"
# Réseaux qui doivent passer par le tunnel côté client (AllowedIPs des .conf).
# L'IP du serveur dans le tunnel y est ajoutée automatiquement (voir plus bas),
# mais pas le reste du réseau du tunnel : pas d'échange entre clients par défaut.
# Le réseau du tunnel lui-même est lu dans clients.yaml (global.subnet).
ALLOWED_NETWORKS="192.168.0.0/24"
APACHE_GALERIE="/var/www/html/wg"
CEREBRO_CLIENT_DIR="/home/cerebro/clients"
LOCK_FILE="/var/run/wireguard.lock"
LOCK_TIMEOUT=30

START_TS=$(date +%s)
SCRIPT_ARGS="$*"

##############################################################################
# LOGGING
##############################################################################
if [ ! -e "$LOG_FILE" ]; then
    touch "$LOG_FILE"
    chown root:root "$LOG_FILE"
    chmod 640 "$LOG_FILE"
fi

# Format : date [NIVEAU] [CLIENT][pid] message
# Le PID permet de suivre une exécution précise dans le log partagé avec sync-wireguard.sh.
# Les messages DEBUG vont uniquement dans le fichier (pas à l'écran).
log() {
  local LEVEL="$1"
  local MSG="$2"
  local LINE
  LINE="$(date '+%Y-%m-%d %H:%M:%S') [$LEVEL] [CLIENT][$$] $MSG"
  if [[ "$LEVEL" == "DEBUG" ]]; then
    if [[ "$DEBUG" == "1" ]]; then echo "$LINE" >> "$LOG_FILE"; fi
    return 0
  fi
  echo "$LINE" | tee -a "$LOG_FILE"
}

send_alert() {
  local message="$1"

  if [ "$APP_ENV" == "prod" ]; then
    {
      echo "To: $ALERT_MAIL"
      echo "Subject: WIREGUARD : ERROR"
      echo
      echo "Bonjour,"
      echo
      echo "Une erreur WireGuard a été détectée :"
      echo
      echo "$message"
      echo
      echo "— Script WireGuard Client"
    } | /usr/sbin/sendmail "$ALERT_MAIL" 2>/dev/null \
      && log "DEBUG" "Alerte envoyée à $ALERT_MAIL" \
      || log "WARN" "Impossible d'envoyer l'alerte à $ALERT_MAIL (sendmail en échec)"
  else
    log "INFO" "[DEV] sendmail $ALERT_MAIL -> $message"
  fi
}

die() {
  log "ERROR" "$1"
  send_alert "$1"
  exit 1
}

##############################################################################
# LOCK (anti double exécution) — verrou COMMUN avec sync-wireguard.sh
##############################################################################
# On attend que le verrou se libère (au lieu de sortir en silence), et on
# sort en erreur si le délai est dépassé, pour que l'appelant le sache.
# WG_LOCK_HELD évite un blocage si un script appelle l'autre.
if [[ -z "${WG_LOCK_HELD:-}" ]]; then
  exec 200>"$LOCK_FILE"
  if ! flock -n 200; then
    log "INFO" "Verrou $LOCK_FILE occupé par une autre exécution, attente (max ${LOCK_TIMEOUT}s) : $SCRIPT_ARGS"
    if ! flock -w "$LOCK_TIMEOUT" 200; then
      log "ERROR" "Verrou toujours pris après ${LOCK_TIMEOUT}s, abandon : $SCRIPT_ARGS"
      echo "Verrou WireGuard occupé depuis plus de ${LOCK_TIMEOUT}s, opération annulée : $SCRIPT_ARGS" >&2
      exit 1
    fi
    log "INFO" "Verrou obtenu après $(( $(date +%s) - START_TS ))s d'attente"
  fi
  export WG_LOCK_HELD=1
else
  log "DEBUG" "Verrou déjà détenu par le processus appelant (WG_LOCK_HELD)"
fi

##############################################################################
# TRAPS : ligne exacte en cas d'échec + bilan de fin
##############################################################################
# Avec "set -e", le script s'arrête à la première commande en échec. Sans ce
# trap, l'arrêt est silencieux : on logue la ligne, la fonction et la commande.
on_error() {
  local RC="$1" LINE="$2" CMD="$3"
  log "ERROR" "Échec (code $RC) ligne $LINE${FUNCNAME[1]:+ dans ${FUNCNAME[1]}()} : $CMD"
}
on_exit() {
  local RC=$?
  local DUR=$(( $(date +%s) - START_TS ))
  if [[ $RC -eq 0 ]]; then
    log "INFO" "Fin OK en ${DUR}s : $SCRIPT_ARGS"
  else
    log "ERROR" "Fin EN ERREUR (code $RC) en ${DUR}s : $SCRIPT_ARGS"
  fi
}
trap 'on_error $? $LINENO "$BASH_COMMAND"' ERR
trap on_exit EXIT

# Toute sortie d'erreur d'une commande (stderr) est recopiée dans le log
exec 2> >(while read -r line; do log "ERROR" "$line"; done)

##############################################################################
# CONTEXTE D'EXÉCUTION
##############################################################################
CALLER="${SUDO_USER:-$(id -un)}"
ORIGIN="${SSH_CLIENT:-}"; ORIGIN="${ORIGIN%% *}"   # IP de la machine appelante si lancé via ssh
PARENT="$(ps -o comm= -p "$PPID" 2>/dev/null | tr -d ' ' || true)"
log "INFO" "Début : $0 $SCRIPT_ARGS"
log "DEBUG" "Contexte : utilisateur=$CALLER, appelant=${ORIGIN:-local}, processus parent=${PARENT:-?}, APP_ENV=$APP_ENV, DEBUG=$DEBUG"

##############################################################################
# PRÉREQUIS
##############################################################################
for cmd in yq wg qrencode iptables; do
  command -v "$cmd" &>/dev/null || die "Commande manquante: $cmd"
done

[[ -f "$CONFIG_FILE" ]] || die "clients.yaml introuvable ($CONFIG_FILE)"

mkdir -p "$KEY_DIR" "$CLIENT_DIR" "$CEREBRO_CLIENT_DIR"
touch "$LOG_FILE"
chmod 640 "$LOG_FILE"

if [ "$APP_ENV" == "dev" ]; then
  log "INFO" "DEV MODE !!!"
fi

##############################################################################
# CONFIG ISSUE DU YAML
##############################################################################
SERVER_INTERFACE=$(yq -r '.global.server_interface' "$CONFIG_FILE")
SERVER_ENDPOINT="$(yq -r '.global.server_public_ip' "$CONFIG_FILE"):$(yq -r '.global.server_port' "$CONFIG_FILE")"
SERVER_DNS="$(yq -r '.global.dns' "$CONFIG_FILE")"
VPN_CIDR=$(yq -r '.global.vpn_cidr' "$CONFIG_FILE")

# Calculs d'adresses IPv4 (sans dépendance externe)
ip2int() { local IFS=.; local a b c d; read -r a b c d <<< "$1"; echo $(( (a << 24) + (b << 16) + (c << 8) + d )); }
int2ip() { echo "$(( ($1 >> 24) & 255 )).$(( ($1 >> 16) & 255 )).$(( ($1 >> 8) & 255 )).$(( $1 & 255 ))"; }
prefix_mask() { echo $(( (0xFFFFFFFF << (32 - $1)) & 0xFFFFFFFF )); }
# Vrai si l'IP ($1) appartient au réseau CIDR ($2)
ip_in_subnet() {
  local MASK; MASK=$(prefix_mask "${2#*/}")
  (( ( $(ip2int "${1%%/*}") & MASK ) == ( $(ip2int "${2%/*}") & MASK ) ))
}

# Réseau du tunnel : global.subnet dans clients.yaml (obligatoire)
TUNNEL_SUBNET="$(yq -r '.global.subnet // empty' "$CONFIG_FILE")"
[[ "$TUNNEL_SUBNET" =~ ^[0-9]+\.[0-9]+\.[0-9]+\.[0-9]+/[0-9]+$ ]] \
  || die "global.subnet absent ou invalide dans $CONFIG_FILE (ex: subnet: 10.66.80.0/23) — sync-wireguard.sh peut l'ajouter automatiquement"

# IP du serveur dans le tunnel : global.server_tunnel_ip, sinon 1re adresse du réseau
WG_SERVER_IP="$(yq -r '.global.server_tunnel_ip // empty' "$CONFIG_FILE")"
if [[ -z "$WG_SERVER_IP" ]]; then
  MASK=$(prefix_mask "${TUNNEL_SUBNET#*/}")
  WG_SERVER_IP=$(int2ip $(( ( $(ip2int "${TUNNEL_SUBNET%/*}") & MASK ) + 1 )))
fi

ALLOWED_IPS="$ALLOWED_NETWORKS, $WG_SERVER_IP/32"
log "DEBUG" "Config : interface=$SERVER_INTERFACE, endpoint=$SERVER_ENDPOINT, dns=$SERVER_DNS, réseau du tunnel=$TUNNEL_SUBNET, IP serveur tunnel=$WG_SERVER_IP"

##############################################################################
# USAGE
##############################################################################
usage() {
  log "WARN" "Arguments invalides : '$SCRIPT_ARGS'"
  echo "Usage:"
  echo "  $0 add <login> <ip>"
  echo "  $0 remove <login>"
  echo "  $0 reload <login>      # recharge un client (IP, routes, conf)"
  echo "  $0 reload-all          # recharge tous les clients"
  echo ""
  echo "Logs détaillés : DEBUG=1 (défaut) / DEBUG=0 pour les désactiver, ex: DEBUG=0 $0 reload-all"
  exit 1
}

##############################################################################
# HELPERS
##############################################################################
client_exists() {
  yq -e ".clients[]? | select(.name == \"$1\")" "$CONFIG_FILE" &>/dev/null
}

# Compare l'IP sans masque : "10.66.80.12" et "10.66.80.12/32" sont la même IP
ip_used() {
  yq -e ".clients[]? | select((.ip | split(\"/\")[0]) == \"$1\")" "$CONFIG_FILE" &>/dev/null
}

ip_owner() {
  yq -r ".clients[]? | select((.ip | split(\"/\")[0]) == \"$1\") | .name" "$CONFIG_FILE" | tr '\n' ' '
}

count_words() {
  wc -w <<< "$1" | tr -d ' '
}

# Exécute une commande système (prod) ou la simule (dev), avec trace dans le log
run() {
  if [ "$APP_ENV" == "prod" ]; then
    local RC=0
    log "DEBUG" "exec : $*"
    "$@" || RC=$?
    if [[ $RC -ne 0 ]]; then
      log "ERROR" "Commande en échec (code $RC) : $*"
      return "$RC"
    fi
  else
    log "INFO" "[DEV] $*"
  fi
}

# Supprime les règles de la chaîne WG-FILTER dont la SOURCE est l'IP donnée.
# Ne touche ni aux règles où l'IP apparaît en destination (règles d'autres
# clients), ni aux autres chaînes (INPUT, FORWARD...).
purge_client_rules() {
  local SRC="${1%%/*}/32"
  local RULES rule N=0
  RULES=$( { iptables -S WG-FILTER 2>/dev/null || true; } | { grep -F -- "-A WG-FILTER -s $SRC " || true; } )
  if [[ -z "$RULES" ]]; then
    log "DEBUG" "Aucune règle WG-FILTER existante pour $SRC, rien à purger"
    return 0
  fi
  while read -r rule; do
    run iptables ${rule/#-A/-D}
    N=$((N + 1))
  done <<< "$RULES"
  log "INFO" "$N ancienne(s) règle(s) WG-FILTER supprimée(s) pour $SRC"
}

# Calcule les routes autorisées d'un client dans la variable ROUTES, et logue le détail
compute_routes() {
  local LOGIN="$1"
  local CLIENT_ROUTES GLOBAL_ROUTES INHERIT GLOBAL_STATE
  CLIENT_ROUTES=$(yq -r ".clients[] | select(.name==\"$LOGIN\") | .routes[]?" "$CONFIG_FILE" | tr '\n' ' ')
  GLOBAL_ROUTES=$(yq -r '.global.default_routes[]?' "$CONFIG_FILE" | tr '\n' ' ')
  INHERIT=$(yq -r ".clients[] | select(.name==\"$LOGIN\") | .inherit_global_routes" "$CONFIG_FILE")

  if [[ "$INHERIT" == *$'\n'* ]]; then
    log "WARN" "Le client '$LOGIN' apparaît plusieurs fois dans $CONFIG_FILE : les routes globales risquent d'être ignorées"
  fi

  if [[ "$INHERIT" == "true" || "$INHERIT" == "null" ]]; then
    ROUTES="$GLOBAL_ROUTES $CLIENT_ROUTES"
    GLOBAL_STATE="incluses"
  else
    ROUTES="$CLIENT_ROUTES"
    GLOBAL_STATE="ignorées"
  fi

  log "INFO" "Routes de $LOGIN : inherit_global_routes=$INHERIT → $(count_words "$GLOBAL_ROUTES") globale(s) $GLOBAL_STATE + $(count_words "$CLIENT_ROUTES") spécifique(s) = $(count_words "$ROUTES") route(s)"
  log "DEBUG" "  routes globales     : ${GLOBAL_ROUTES:-aucune}"
  log "DEBUG" "  routes spécifiques  : ${CLIENT_ROUTES:-aucune}"
  if [[ -z "${ROUTES// /}" ]]; then
    log "WARN" "Aucune route pour $LOGIN : tout son trafic sera bloqué (DROP)"
  fi

  compute_c2c_targets "$LOGIN"
}

# Tunnels que le client a le droit de joindre (variable C2C_TARGETS, liste de CIDR) :
#   allow_client_to_client: true             -> tous les tunnels (réseau du tunnel)
#   allow_client_to_client: [login1, login2] -> seulement ces tunnels
#   absent / false                           -> aucun (isolation par défaut)
compute_c2c_targets() {
  local LOGIN="$1" RAW T TIP NAMES=""
  C2C_TARGETS=""
  RAW=$(yq -r ".clients[] | select(.name==\"$LOGIN\") | .allow_client_to_client | if type == \"array\" then \"list:\" + (map(tostring) | join(\" \")) else tostring end" "$CONFIG_FILE" | head -n 1)
  case "$RAW" in
    true)
      C2C_TARGETS="$TUNNEL_SUBNET"
      log "INFO" "Tunnels joignables par $LOGIN : TOUS ($TUNNEL_SUBNET, via NAT du serveur)"
      ;;
    list:*)
      for T in ${RAW#list:}; do
        if [[ "$T" == "$LOGIN" ]]; then continue; fi
        TIP=$(yq -r ".clients[] | select(.name==\"$T\") | .ip" "$CONFIG_FILE" | head -n 1)
        if [[ -z "$TIP" || "$TIP" == "null" ]]; then
          log "WARN" "allow_client_to_client de $LOGIN : client '$T' introuvable dans $CONFIG_FILE, ignoré"
          continue
        fi
        C2C_TARGETS+="${C2C_TARGETS:+ }${TIP%%/*}/32"
        NAMES+="${NAMES:+, }$T (${TIP%%/*})"
      done
      log "INFO" "Tunnels joignables par $LOGIN : ${NAMES:-aucun (liste vide ou invalide)}"
      ;;
    *)
      log "DEBUG" "Échanges avec les autres tunnels bloqués pour $LOGIN (isolation par défaut)"
      ;;
  esac
}

# Règles communes à tous les clients, normalement posées par sync-wireguard.sh :
# - les réponses aux connexions déjà autorisées passent (indispensable pour les
#   échanges entre tunnels : sans elle, la réponse de la cible tombe sur son isolation)
# - le NAT des échanges entre tunnels (la cible voit l'IP du serveur)
ensure_common_rules() {
  if ! iptables -C WG-FILTER -m conntrack --ctstate RELATED,ESTABLISHED -j ACCEPT 2>/dev/null; then
    run iptables -I WG-FILTER 1 -m conntrack --ctstate RELATED,ESTABLISHED -j ACCEPT
    log "WARN" "Règle RELATED,ESTABLISHED absente de WG-FILTER : ajoutée en tête (lancer sync-wireguard.sh pour tout reconstruire)"
  fi
  if [[ -n "${C2C_TARGETS:-}" ]] && ! iptables -t nat -C WG-NAT -s "$TUNNEL_SUBNET" -d "$TUNNEL_SUBNET" -j MASQUERADE 2>/dev/null; then
    log "WARN" "NAT entre tunnels absent : lancer sync-wireguard.sh, sinon les connexions vers les autres tunnels échoueront"
  fi
}

# Pose, pour l'IP donnée et dans cet ordre :
#   1. ACCEPT vers les tunnels autorisés (C2C_TARGETS)
#   2. DROP vers le reste du réseau du tunnel (isolation) : une route large
#      (ex: 10.66.0.0/16) ne peut pas rouvrir l'accès aux autres tunnels
#   3. ACCEPT par route de $ROUTES
#   4. DROP final
# Le trafic vers l'IP du serveur passe par la chaîne INPUT et n'est pas concerné.
apply_client_rules() {
  local IP="$1"
  local NET N=0 NC=0
  ensure_common_rules
  for NET in ${C2C_TARGETS:-}; do
    run iptables -A WG-FILTER -s "$IP" -d "$NET" -j ACCEPT
    NC=$((NC + 1))
  done
  run iptables -A WG-FILTER -s "$IP" -d "$TUNNEL_SUBNET" -j DROP
  for NET in $ROUTES; do
    run iptables -A WG-FILTER -s "$IP" -d "$NET" -j ACCEPT
    N=$((N + 1))
  done
  run iptables -A WG-FILTER -s "$IP" -j DROP
  log "INFO" "Firewall : $NC ACCEPT vers tunnels + 1 DROP isolation + $N ACCEPT routes + 1 DROP final posées pour $IP"
}

# Génère le .conf et le QR code du client, puis les copie pour cerebro
write_client_conf() {
  local LOGIN="$1" IP="$2"
  local PRIV_KEY SERVER_PUB_KEY CONF_FILE
  PRIV_KEY=$(cat "$KEY_DIR/$LOGIN/private.key")
  if [ "$APP_ENV" == "prod" ]; then
    SERVER_PUB_KEY=$(wg show "$SERVER_INTERFACE" public-key)
  else
    log "INFO" "[DEV] wg show $SERVER_INTERFACE public-key"
    SERVER_PUB_KEY="DEV_FAKE_SERVER_PUBKEY"
  fi

  # AllowedIPs : réseaux communs + IP du serveur + tunnels que ce client peut joindre
  local CLIENT_ALLOWED_IPS="$ALLOWED_IPS" T
  for T in ${C2C_TARGETS:-}; do CLIENT_ALLOWED_IPS+=", $T"; done

  CONF_FILE="$CLIENT_DIR/$LOGIN.conf"
  cat > "$CONF_FILE" <<EOF
[Interface]
PrivateKey = $PRIV_KEY
Address = $IP/32
DNS = $SERVER_DNS

[Peer]
PublicKey = $SERVER_PUB_KEY
Endpoint  = $SERVER_ENDPOINT
AllowedIPs = $CLIENT_ALLOWED_IPS
PersistentKeepalive = 25
EOF
  log "INFO" "Config client générée : $CONF_FILE (Address=$IP/32, Endpoint=$SERVER_ENDPOINT)"
  log "DEBUG" "  DNS=$SERVER_DNS, AllowedIPs=$CLIENT_ALLOWED_IPS, clé publique serveur=$SERVER_PUB_KEY"
  if [[ -n "${C2C_TARGETS:-}" ]]; then
    log "INFO" "AllowedIPs de $LOGIN inclut des tunnels ($C2C_TARGETS) : l'utilisateur doit réimporter sa config / rescanner le QR code"
  fi

  qrencode -o "$CLIENT_DIR/$LOGIN.png" < "$CONF_FILE"
  log "DEBUG" "QR code généré : $CLIENT_DIR/$LOGIN.png"

  cp "$CLIENT_DIR/$LOGIN".* "$CEREBRO_CLIENT_DIR"/
  chown -R cerebro: "$CEREBRO_CLIENT_DIR"
  log "DEBUG" "Fichiers copiés vers $CEREBRO_CLIENT_DIR (propriétaire cerebro)"
}

##############################################################################
# ADD CLIENT
##############################################################################
add_client() {
  local LOGIN="$1"
  local IP="${2%%/*}"   # retire un éventuel masque (/32)
  local CLIENT_PATH PUB_KEY

  log "INFO" "Ajout du client $LOGIN avec l'IP $IP"

  client_exists "$LOGIN" && die "Client '$LOGIN' existe déjà"
  if ! ip_in_subnet "$IP" "$TUNNEL_SUBNET"; then
    die "IP '$IP' hors du réseau du tunnel ($TUNNEL_SUBNET défini dans clients.yaml)"
  fi
  if [[ "$IP" == "$WG_SERVER_IP" ]]; then
    die "IP '$IP' réservée au serveur"
  fi
  if ip_used "$IP"; then
    die "IP '$IP' déjà utilisée par : $(ip_owner "$IP")"
  fi

  yq -y -i ".clients += [{name: \"$LOGIN\", ip: \"$IP\", inherit_global_routes: true}]" "$CONFIG_FILE"
  log "DEBUG" "Client ajouté dans $CONFIG_FILE (inherit_global_routes: true)"

  CLIENT_PATH="$KEY_DIR/$LOGIN"
  mkdir -p "$CLIENT_PATH"

  if [[ ! -f "$CLIENT_PATH/private.key" ]]; then
    wg genkey | tee "$CLIENT_PATH/private.key" | wg pubkey > "$CLIENT_PATH/public.key"
    chmod 600 "$CLIENT_PATH/private.key"
    log "INFO" "Clés générées pour $LOGIN dans $CLIENT_PATH"
  else
    log "INFO" "Clés existantes réutilisées pour $LOGIN ($CLIENT_PATH)"
  fi
  PUB_KEY=$(cat "$CLIENT_PATH/public.key")
  log "DEBUG" "Clé publique de $LOGIN : $PUB_KEY"

  compute_routes "$LOGIN"   # avant le .conf : il dépend des tunnels joignables
  write_client_conf "$LOGIN" "$IP"

  run wg set "$SERVER_INTERFACE" peer "$PUB_KEY" allowed-ips "$IP/32"
  log "INFO" "Peer $LOGIN activé sur $SERVER_INTERFACE ($IP/32)"

  apply_client_rules "$IP"

  log "INFO" "Client $LOGIN ajouté avec succès"
#  $WIREGUARD_SCRIPT
}

##############################################################################
# REMOVE CLIENT
##############################################################################
remove_client() {
  local LOGIN="$1"
  local CLIENT_IP PUB_KEY

  client_exists "$LOGIN" || die "Client '$LOGIN' inexistant"

  CLIENT_IP=$(yq -r ".clients[] | select(.name==\"$LOGIN\") | .ip" "$CONFIG_FILE")
  log "INFO" "Suppression du client $LOGIN (IP $CLIENT_IP)"

  yq -y -i "del(.clients[] | select(.name == \"$LOGIN\"))" "$CONFIG_FILE"
  log "DEBUG" "Client retiré de $CONFIG_FILE"

  if [[ -f "$KEY_DIR/$LOGIN/public.key" ]]; then
    PUB_KEY=$(cat "$KEY_DIR/$LOGIN/public.key")
    run wg set "$SERVER_INTERFACE" peer "$PUB_KEY" remove
    log "INFO" "Peer $LOGIN retiré de $SERVER_INTERFACE"
  else
    log "WARN" "Clé publique introuvable pour $LOGIN : peer non retiré de $SERVER_INTERFACE (à vérifier avec 'wg show')"
  fi

  rm -rf "$KEY_DIR/$LOGIN" \
         "$CLIENT_DIR/$LOGIN.conf" \
         "$CLIENT_DIR/$LOGIN.png"
  rm -f "$CEREBRO_CLIENT_DIR/$LOGIN".* 2>/dev/null || true
  log "INFO" "Fichiers de $LOGIN supprimés (clés, .conf, .png, copie cerebro)"

  purge_client_rules "$CLIENT_IP"

  log "INFO" "Client $LOGIN supprimé"
#  $WIREGUARD_SCRIPT
}

##############################################################################
# RELOAD CLIENT (changement d'IP, de routage ou de configuration)
##############################################################################
# Réapplique la configuration d'un client existant à partir de clients.yaml,
# SANS régénérer ses clés : utile après une modification manuelle du fichier
# de configuration (IP, routes spécifiques, héritage des routes globales...).
reload_client() {
  local LOGIN="$1"
  local PUB_KEY OLD_CLIENT_IP CLIENT_IP

  client_exists "$LOGIN" || die "Client '$LOGIN' inexistant"
  [[ -f "$KEY_DIR/$LOGIN/private.key" && -f "$KEY_DIR/$LOGIN/public.key" ]] \
    || die "Clés introuvables pour '$LOGIN', utilisez 'add' pour le recréer"

  log "INFO" "Rechargement de la configuration de $LOGIN"

  PUB_KEY=$(cat "$KEY_DIR/$LOGIN/public.key")
  log "DEBUG" "Clé publique de $LOGIN : $PUB_KEY"

  # IP actuellement active côté noyau WireGuard, avant mise à jour
  if [ "$APP_ENV" == "prod" ]; then
    OLD_CLIENT_IP=$(wg show "$SERVER_INTERFACE" allowed-ips 2>/dev/null \
      | awk -v k="$PUB_KEY" '$1==k { print $2 }' | awk -F '/' '{ print $1 }')
  else
    OLD_CLIENT_IP=""
    log "INFO" "[DEV] wg show $SERVER_INTERFACE allowed-ips (lecture ancienne IP de $LOGIN)"
  fi

  # Nouvelles valeurs depuis clients.yaml
  CLIENT_IP=$(yq -r ".clients[] | select(.name==\"$LOGIN\") | .ip" "$CONFIG_FILE")
  [[ "$CLIENT_IP" == "null" || -z "$CLIENT_IP" ]] && die "IP introuvable pour $LOGIN dans $CONFIG_FILE"
  CLIENT_IP="${CLIENT_IP%%/*}"   # tolère "10.66.80.12/32" écrit à la main dans le YAML

  if [ "$APP_ENV" == "prod" ]; then
    if [[ -z "$OLD_CLIENT_IP" || "$OLD_CLIENT_IP" == "(none)" ]]; then
      log "INFO" "Peer $LOGIN absent (ou sans IP) sur $SERVER_INTERFACE : il va être recréé avec $CLIENT_IP"
      OLD_CLIENT_IP=""
    elif [[ "$OLD_CLIENT_IP" != "$CLIENT_IP" ]]; then
      log "INFO" "Changement d'IP détecté pour $LOGIN : $OLD_CLIENT_IP -> $CLIENT_IP"
    else
      log "DEBUG" "IP inchangée pour $LOGIN : $CLIENT_IP"
    fi
  fi

  # 1. Mise à jour du peer WireGuard avec l'IP autorisée
  run wg set "$SERVER_INTERFACE" peer "$PUB_KEY" allowed-ips "$CLIENT_IP/32"
  log "INFO" "Peer $LOGIN mis à jour sur $SERVER_INTERFACE ($CLIENT_IP/32)"

  # 2. Purge des anciennes règles iptables (IP actuelle, et ancienne IP si elle a changé)
  purge_client_rules "$CLIENT_IP"
  if [[ -n "$OLD_CLIENT_IP" && "$OLD_CLIENT_IP" != "$CLIENT_IP" ]]; then
    purge_client_rules "$OLD_CLIENT_IP"
  fi

  # 3. Recalcul des routes (globales + spécifiques) et recréation des règles
  compute_routes "$LOGIN"
  apply_client_rules "$CLIENT_IP"

  # 4. Régénération du fichier .conf client (Address/DNS/Endpoint/AllowedIPs à jour)
  write_client_conf "$LOGIN" "$CLIENT_IP"

  log "INFO" "Client $LOGIN rechargé avec succès"
}

##############################################################################
# RELOAD ALL (changement global : routes par défaut, endpoint, etc.)
##############################################################################
reload_all() {
  local LOGINS LOGIN TOTAL I=0
  LOGINS=$(yq -r '.clients[]?.name' "$CONFIG_FILE")
  TOTAL=$(count_words "$LOGINS")
  log "INFO" "Rechargement de tous les clients ($TOTAL)"
  for LOGIN in $LOGINS; do
    I=$((I + 1))
    log "INFO" "---- [$I/$TOTAL] $LOGIN ----"
    reload_client "$LOGIN"
  done
  log "INFO" "Rechargement de tous les clients terminé ($I/$TOTAL)"
}

##############################################################################
# MAIN
##############################################################################
case "${1:-}" in
  add)
    [[ $# -eq 3 ]] || usage
    add_client "$2" "$3"
    ;;
  remove)
    [[ $# -eq 2 ]] || usage
    remove_client "$2"
    ;;
  reload)
    [[ $# -eq 2 ]] || usage
    reload_client "$2"
    ;;
  reload-all)
    [[ $# -eq 1 ]] || usage
    reload_all
    ;;
  *)
    usage
    ;;
esac

##############################################################################
# NETTOYAGE GALERIE APACHE
##############################################################################

if [ "$APP_ENV" == "prod" ]; then
  if [ -e "$APACHE_GALERIE" ]; then
    rm -f "$APACHE_GALERIE"/*.png "$APACHE_GALERIE"/*.conf 2>/dev/null || true
    if compgen -G "$CLIENT_DIR/*" > /dev/null; then
      cp "$CLIENT_DIR"/* "$APACHE_GALERIE"/
      log "DEBUG" "Galerie Apache synchronisée : $(ls "$CLIENT_DIR" | wc -l) fichier(s) copié(s) vers $APACHE_GALERIE"
    else
      log "DEBUG" "Aucun fichier client à copier dans la galerie Apache"
    fi
  else
    log "DEBUG" "Galerie $APACHE_GALERIE absente, synchronisation ignorée"
  fi
else
  log "INFO" "[DEV] Synchro galerie Apache ($APACHE_GALERIE) ignorée"
fi
