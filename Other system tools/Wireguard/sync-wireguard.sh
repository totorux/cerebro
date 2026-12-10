#!/bin/bash
# ===================================================================
# Script : sync-wireguard.sh
# Rôle   : Script maître WireGuard (YAML = vérité)
# ===================================================================

set -Eeuo pipefail

##############################################################################
# CONFIG
##############################################################################
DEBUG="${DEBUG:-1}" # 1 = logs détaillés (niveau DEBUG, dans le fichier uniquement), 0 = INFO/WARN/ERROR
WG_DIR="/etc/wireguard"
CONFIG_FILE="$WG_DIR/clients.yaml"
CONFIG_FILE_WG="$WG_DIR/wg0.conf"
KEY_DIR="$WG_DIR/keys"
CLIENT_CONF_DIR="$WG_DIR/clients"
FIREWALL_SCRIPT="$WG_DIR/wg-firewall.sh"
IPTABLES_SAVE_FILE="/etc/iptables/rules.v4"
LOG_FILE="/var/log/wireguard.log"
ALERT_MAIL="admin@exemple.com"
APACHE_GALERIE="/var/www/html/wg"
LOCK_FILE="/var/run/wireguard.lock"
LOCK_TIMEOUT=30

START_TS=$(date +%s)

##############################################################################
# LOGGING
##############################################################################
if [ ! -e "$LOG_FILE" ]; then
  touch "$LOG_FILE"
  chown root:root "$LOG_FILE"
  chmod 640 "$LOG_FILE"
fi

# Format : date [NIVEAU] [SYNC][pid] message
# Le PID permet de suivre une exécution précise dans le log partagé avec wireguard-client.sh.
# Les messages DEBUG vont uniquement dans le fichier (pas à l'écran).
log() {
  local LEVEL="$1"
  local MSG="$2"
  local LINE
  LINE="$(date '+%Y-%m-%d %H:%M:%S') [$LEVEL] [SYNC][$$] $MSG"
  if [[ "$LEVEL" == "DEBUG" ]]; then
    if [[ "$DEBUG" == "1" ]]; then echo "$LINE" >> "$LOG_FILE"; fi
    return 0
  fi
  echo "$LINE" | tee -a "$LOG_FILE"
}

send_alert() {
  local message="$1"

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
    echo "— Script WireGuard Sync"
  } | /usr/sbin/sendmail "$ALERT_MAIL" 2>/dev/null \
    && log "DEBUG" "Alerte envoyée à $ALERT_MAIL" \
    || log "WARN" "Impossible d'envoyer l'alerte à $ALERT_MAIL (sendmail en échec)"
}

die() {
  log "ERROR" "$1"
  send_alert "$1"
  exit 1
}

##############################################################################
# LOCK (anti double exécution) — verrou COMMUN avec wireguard-client.sh
##############################################################################
# On attend que le verrou se libère (au lieu de sortir en silence), et on
# sort en erreur si le délai est dépassé.
# WG_LOCK_HELD évite un blocage si wireguard-client.sh appelle ce script.
if [[ -z "${WG_LOCK_HELD:-}" ]]; then
  exec 200>"$LOCK_FILE"
  if ! flock -n 200; then
    log "INFO" "Verrou $LOCK_FILE occupé par une autre exécution, attente (max ${LOCK_TIMEOUT}s)"
    if ! flock -w "$LOCK_TIMEOUT" 200; then
      log "ERROR" "Verrou toujours pris après ${LOCK_TIMEOUT}s, synchronisation annulée"
      echo "Verrou WireGuard occupé depuis plus de ${LOCK_TIMEOUT}s, synchronisation annulée." >&2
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
on_error() {
  local RC="$1" LINE="$2" CMD="$3"
  log "ERROR" "Échec (code $RC) ligne $LINE${FUNCNAME[1]:+ dans ${FUNCNAME[1]}()} : $CMD"
}
on_exit() {
  local RC=$?
  local DUR=$(( $(date +%s) - START_TS ))
  if [[ $RC -eq 0 ]]; then
    log "INFO" "Synchronisation WireGuard terminée avec succès en ${DUR}s"
  else
    log "ERROR" "Synchronisation WireGuard interrompue EN ERREUR (code $RC) après ${DUR}s"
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
PARENT="$(ps -o comm= -p "$PPID" 2>/dev/null | tr -d ' ' || true)"
log "INFO" "Début de la synchronisation WireGuard"
log "DEBUG" "Contexte : utilisateur=$CALLER, processus parent=${PARENT:-?}, DEBUG=$DEBUG"

##############################################################################
# CALCULS D'ADRESSES IPv4 (sans dépendance externe)
##############################################################################
ip2int() { local IFS=.; local a b c d; read -r a b c d <<< "$1"; echo $(( (a << 24) + (b << 16) + (c << 8) + d )); }
int2ip() { echo "$(( ($1 >> 24) & 255 )).$(( ($1 >> 16) & 255 )).$(( ($1 >> 8) & 255 )).$(( $1 & 255 ))"; }
prefix_mask() { echo $(( (0xFFFFFFFF << (32 - $1)) & 0xFFFFFFFF )); }
# "10.66.80.1/23" -> "10.66.80.0/23"
network_of() {
  local MASK; MASK=$(prefix_mask "${1#*/}")
  echo "$(int2ip $(( $(ip2int "${1%/*}") & MASK )))/${1#*/}"
}
# Adresse IPv4 (avec préfixe) portée par l'interface, ex: "10.66.80.1/23"
iface_cidr() {
  ip -4 -o addr show dev "$1" 2>/dev/null | awk '{ print $4; exit }'
}

##############################################################################
# CONFIGURATION PRINCIPAL
##############################################################################

if [ ! -e "$CONFIG_FILE" ]; then
  log "INFO" "Fichier de configuration $CONFIG_FILE non trouvé !!"
  if [ ! -e "$CONFIG_FILE_WG" ]; then
    log "ERROR" "Fichier de configuration $CONFIG_FILE_WG non trouvé !! WireGuard est il configuré ??"
    exit 1
  else
    log "INFO" "Fichier de configuration $CONFIG_FILE non configuré !!"
    echo "Nous allons renseigner les informations de configuration global !!"
    echo "Renseigner l'adresse public :"
    read PUBLIC_IP
    echo "Renseigner le DNS interne :"
    read DNS
    echo "Routes par défaut :"
    read ROUTES
    IFACE_CIDR="$(iface_cidr wg0)"
    DEFAULT_SUBNET=""
    [[ -n "$IFACE_CIDR" ]] && DEFAULT_SUBNET="$(network_of "$IFACE_CIDR")"
    echo "Réseau du tunnel (CIDR)${DEFAULT_SUBNET:+ [$DEFAULT_SUBNET]} :"
    read SUBNET
    SUBNET="${SUBNET:-$DEFAULT_SUBNET}"
    PORT="$( { grep ListenPort "$CONFIG_FILE_WG" || true; } | awk -F " = " '{ print $NF }')"
    cat > "$CONFIG_FILE" <<EOF
# /etc/wireguard/clients.yaml
global:
  server_public_ip: "$PUBLIC_IP" # Adresse Public
  dns: "$DNS" # DNS
  server_port: $PORT # Port
  server_interface: "wg0" # Interphace
  subnet: "$SUBNET" # Réseau dans le VPN
  default_routes: ["$ROUTES"] # Routes par default
# Exemple client:
#clients:
#  - name: login
#    ip: ip_tunel/32
#    routes:
#      - 192.168.2.5/32
#      - 192.168.5.0/24
#    inherit_global_routes: true
#    allow_client_to_client: false   # true = peut joindre tous les tunnels, ou [login1, login2]
EOF
    log "INFO" "Fichier $CONFIG_FILE créé (port=$PORT, dns=$DNS, réseau=$SUBNET, routes=$ROUTES)"
    log "INFO" "Éditer le fichier de configuration : \"$CONFIG_FILE\" pour plus de configuration !!"
  fi
fi

##############################################################################
# PRÉREQUIS
##############################################################################
for cmd in wg yq ip iptables iptables-save; do
  command -v "$cmd" &>/dev/null || die "Commande requise manquante: $cmd"
done

[[ -f "$CONFIG_FILE" ]] || die "clients.yaml introuvable"

mkdir -p "$KEY_DIR" "$CLIENT_CONF_DIR"

##############################################################################
# CHARGEMENT GLOBAL
##############################################################################
SERVER_INTERFACE=$(yq -r '.global.server_interface' "$CONFIG_FILE")
VPN_CIDR=$(yq -r '.global.vpn_cidr' "$CONFIG_FILE")
GLOBAL_ROUTES=$(yq -r '.global.default_routes[]?' "$CONFIG_FILE" | tr '\n' ' ')
GLOBAL_DNS=$(yq -r '.global.dns' "$CONFIG_FILE")
CLIENTS=$(yq -r '.clients[]?.name' "$CONFIG_FILE")
NB_CLIENTS=$(wc -w <<< "$CLIENTS" | tr -d ' ')
NB_GLOBAL_ROUTES=$(wc -w <<< "$GLOBAL_ROUTES" | tr -d ' ')

[[ "$SERVER_INTERFACE" == "null" ]] && die "server_interface absent du YAML"
ip link show "$SERVER_INTERFACE" &>/dev/null || die "Interface $SERVER_INTERFACE inexistante"

log "INFO" "Configuration : interface $SERVER_INTERFACE, $NB_CLIENTS client(s), $NB_GLOBAL_ROUTES route(s) globale(s)"
log "DEBUG" "  DNS=$GLOBAL_DNS, routes globales : ${GLOBAL_ROUTES:-aucune}"
log "DEBUG" "  clients : $(tr '\n' ' ' <<< "$CLIENTS")"

DUPLICATES=$( { sort <<< "$CLIENTS" | uniq -d; } || true)
if [[ -n "$DUPLICATES" ]]; then
  log "WARN" "Client(s) présent(s) plusieurs fois dans $CONFIG_FILE : $(tr '\n' ' ' <<< "$DUPLICATES")— leurs routes risquent d'être mal calculées"
fi

##############################################################################
# 🔍 VÉRIFICATION / AUTO-CORRECTION CONFIG SERVEUR
##############################################################################
log "INFO" "Vérification configuration serveur WireGuard"

SERVER_PRIV_PRESENT=$(wg show "$SERVER_INTERFACE" private-key &>/dev/null && echo yes || echo no)
[[ "$SERVER_PRIV_PRESENT" == "no" ]] && die "Clé privée serveur absente"

SERVER_PORT_ACTUAL=$(wg show "$SERVER_INTERFACE" listen-port)
SERVER_PUB_KEY=$(wg show "$SERVER_INTERFACE" public-key)
log "DEBUG" "Serveur : port d'écoute réel=$SERVER_PORT_ACTUAL, clé publique=$SERVER_PUB_KEY"

for FIELD in server_port server_public_key; do
  if [[ "$(yq -r ".global.$FIELD" "$CONFIG_FILE")" == "null" ]]; then
    case "$FIELD" in
      server_port)
        yq -y -i ".global.server_port = $SERVER_PORT_ACTUAL" "$CONFIG_FILE"
        log "WARN" "server_port absent → ajouté ($SERVER_PORT_ACTUAL)"
        ;;
      server_public_key)
        yq -y -i ".global.server_public_key = \"$SERVER_PUB_KEY\"" "$CONFIG_FILE"
        log "WARN" "server_public_key absent → ajouté"
        ;;
    esac
  fi
done

SERVER_PORT=$(yq -r '.global.server_port' "$CONFIG_FILE")
if [[ "$SERVER_PORT" != "$SERVER_PORT_ACTUAL" ]]; then
  log "WARN" "server_port du YAML ($SERVER_PORT) différent du port réel de $SERVER_INTERFACE ($SERVER_PORT_ACTUAL) : les .conf clients utilisent celui du YAML"
fi
# Réseau du tunnel (global.subnet) : ajouté depuis l'adresse de l'interface s'il manque
IFACE_CIDR="$(iface_cidr "$SERVER_INTERFACE")"
TUNNEL_SUBNET="$(yq -r '.global.subnet // empty' "$CONFIG_FILE")"
if [[ -z "$TUNNEL_SUBNET" ]]; then
  [[ -n "$IFACE_CIDR" ]] || die "global.subnet absent de $CONFIG_FILE et aucune adresse IPv4 sur $SERVER_INTERFACE pour le déduire"
  TUNNEL_SUBNET="$(network_of "$IFACE_CIDR")"
  yq -y -i ".global.subnet = \"$TUNNEL_SUBNET\"" "$CONFIG_FILE"
  log "WARN" "subnet absent → ajouté ($TUNNEL_SUBNET, déduit de l'adresse $IFACE_CIDR de $SERVER_INTERFACE)"
fi
[[ "$TUNNEL_SUBNET" =~ ^[0-9]+\.[0-9]+\.[0-9]+\.[0-9]+/[0-9]+$ ]] || die "global.subnet invalide dans $CONFIG_FILE : '$TUNNEL_SUBNET'"
if [[ -n "$IFACE_CIDR" && "$(network_of "$IFACE_CIDR")" != "$(network_of "$TUNNEL_SUBNET")" ]]; then
  log "WARN" "global.subnet ($TUNNEL_SUBNET) ne correspond pas à l'adresse de $SERVER_INTERFACE ($IFACE_CIDR)"
fi
log "DEBUG" "Réseau du tunnel : $TUNNEL_SUBNET (adresse de $SERVER_INTERFACE : ${IFACE_CIDR:-aucune})"

YAML_PUB_KEY=$(yq -r '.global.server_public_key' "$CONFIG_FILE")
if [[ "$YAML_PUB_KEY" != "$SERVER_PUB_KEY" ]]; then
  log "WARN" "server_public_key du YAML différente de la clé réelle de $SERVER_INTERFACE"
fi

##############################################################################
# 🔁 SYNCHRONISATION DES PEERS
##############################################################################
log "INFO" "Synchronisation des peers WireGuard"

# Retrouve le login d'une clé publique via le dossier keys/ (pour les peers absents du YAML)
key_owner() {
  local f
  for f in "$KEY_DIR"/*/public.key; do
    [[ -f "$f" ]] || continue
    if [[ "$(cat "$f")" == "$1" ]]; then basename "$(dirname "$f")"; return 0; fi
  done
  echo "inconnu"
}

EXISTING_PEERS=$(wg show "$SERVER_INTERFACE" peers)
log "DEBUG" "$(wc -w <<< "$EXISTING_PEERS" | tr -d ' ') peer(s) actuellement chargé(s) sur $SERVER_INTERFACE"
YAML_KEYS=""
NB_ADDED=0; NB_UPDATED=0; NB_UNCHANGED=0

for CLIENT in $CLIENTS; do
  CLIENT_IP=$(yq -r ".clients[] | select(.name==\"$CLIENT\") | .ip" "$CONFIG_FILE")
  CLIENT_IP="${CLIENT_IP%%/*}"
  CLIENT_KEY="$KEY_DIR/$CLIENT/public.key"

  [[ -f "$CLIENT_KEY" ]] || die "Clé publique absente pour $CLIENT ($CLIENT_KEY)"

  PUB_KEY=$(cat "$CLIENT_KEY")
  YAML_KEYS+="$PUB_KEY"$'\n'

  if ! grep -qxF -- "$PUB_KEY" <<< "$EXISTING_PEERS"; then
    log "DEBUG" "exec : wg set $SERVER_INTERFACE peer $PUB_KEY allowed-ips $CLIENT_IP/32"
    wg set "$SERVER_INTERFACE" peer "$PUB_KEY" allowed-ips "$CLIENT_IP/32"
    log "INFO" "Peer $CLIENT ajouté ($CLIENT_IP)"
    NB_ADDED=$((NB_ADDED + 1))
  else
    CURRENT_ALLOWED=$(wg show "$SERVER_INTERFACE" allowed-ips | { grep -F -- "$PUB_KEY" || true; } | awk '{print $2}' | awk -F '/' '{print $1}')
    if [[ "$CURRENT_ALLOWED" != "$CLIENT_IP" ]]; then
      log "DEBUG" "exec : wg set $SERVER_INTERFACE peer $PUB_KEY allowed-ips $CLIENT_IP/32"
      wg set "$SERVER_INTERFACE" peer "$PUB_KEY" allowed-ips "$CLIENT_IP/32"
      log "INFO" "Peer $CLIENT mis à jour : IP ${CURRENT_ALLOWED:-aucune} -> $CLIENT_IP"
      NB_UPDATED=$((NB_UPDATED + 1))
    else
      log "DEBUG" "Peer $CLIENT déjà à jour ($CLIENT_IP)"
      NB_UNCHANGED=$((NB_UNCHANGED + 1))
    fi
  fi
done

# Peers chargés dans WireGuard mais absents du YAML (signalés, pas supprimés)
NB_ORPHANS=0
for PEER in $(wg show "$SERVER_INTERFACE" peers); do
  if ! grep -qxF -- "$PEER" <<< "$YAML_KEYS"; then
    log "WARN" "Peer présent sur $SERVER_INTERFACE mais absent du YAML (non supprimé) : $PEER (login : $(key_owner "$PEER"))"
    NB_ORPHANS=$((NB_ORPHANS + 1))
  fi
done

log "INFO" "Peers : $NB_ADDED ajouté(s), $NB_UPDATED mis à jour, $NB_UNCHANGED inchangé(s), $NB_ORPHANS hors YAML"

# Sauvegarde de la configuration WireGuard :
# - interface montée par wg-quick : "wg-quick save" conserve la section
#   [Interface] (Address, PostUp, DNS...) que "wg showconf" supprimerait
# - sinon (wg setconf, systemd-networkd...) : format WireGuard pur
if systemctl is-enabled --quiet "wg-quick@$SERVER_INTERFACE" 2>/dev/null; then
  wg-quick save "$SERVER_INTERFACE"
  log "INFO" "WireGuard sauvegardé via 'wg-quick save $SERVER_INTERFACE' (wg-quick@$SERVER_INTERFACE actif)"
else
  wg showconf "$SERVER_INTERFACE" > "$CONFIG_FILE_WG"
  log "INFO" "WireGuard sauvegardé via 'wg showconf' dans $CONFIG_FILE_WG (wg-quick@$SERVER_INTERFACE non actif)"
fi

##############################################################################
# 🧱 FIREWALL IPTABLES
##############################################################################
log "INFO" "Reconstruction complète du firewall WireGuard"

# Le script est d'abord construit en mémoire (FW), ce qui permet de loguer
# librement sans risquer d'écrire les logs dans le fichier généré.
FW=()
FW+=("#!/bin/bash")
FW+=("set -e")
# Retire TOUS les sauts existants vers WG-FILTER (évite un échec de -X si doublon)
FW+=("while iptables -D FORWARD -i $SERVER_INTERFACE -j WG-FILTER 2>/dev/null; do :; done")
FW+=("iptables -F WG-FILTER 2>/dev/null || true")
FW+=("iptables -X WG-FILTER 2>/dev/null || true")
FW+=("iptables -N WG-FILTER")
# En tête de FORWARD : aucune règle ACCEPT ajoutée plus tard ne peut court-circuiter le filtrage
FW+=("iptables -I FORWARD 1 -i $SERVER_INTERFACE -j WG-FILTER")
# Réponses aux connexions déjà autorisées : indispensable pour les échanges
# entre tunnels (sinon la réponse de la cible tombe sur sa propre isolation)
FW+=("iptables -A WG-FILTER -m conntrack --ctstate RELATED,ESTABLISHED -j ACCEPT")

# NAT des échanges entre tunnels : la cible voit l'IP du serveur, qui est déjà
# dans son AllowedIPs (aucun changement de config côté cible).
FW+=("while iptables -t nat -D POSTROUTING -o $SERVER_INTERFACE -j WG-NAT 2>/dev/null; do :; done")
FW+=("iptables -t nat -F WG-NAT 2>/dev/null || true")
FW+=("iptables -t nat -X WG-NAT 2>/dev/null || true")
FW+=("iptables -t nat -N WG-NAT")
FW+=("iptables -t nat -A POSTROUTING -o $SERVER_INTERFACE -j WG-NAT")
FW+=("iptables -t nat -A WG-NAT -s $TUNNEL_SUBNET -d $TUNNEL_SUBNET -j MASQUERADE")

# Login -> IP, pour résoudre les listes "allow_client_to_client: [login, ...]"
declare -A CLIENT_IPS
for CLIENT in $CLIENTS; do
  CLIENT_IPS["$CLIENT"]=$(yq -r ".clients[] | select(.name==\"$CLIENT\") | .ip" "$CONFIG_FILE" | head -n 1)
done

EXPECTED_RULES=1   # la règle RELATED,ESTABLISHED
NB_C2C_CLIENTS=0
for CLIENT in $CLIENTS; do
  CLIENT_IP=$(yq -r ".clients[] | select(.name==\"$CLIENT\") | .ip" "$CONFIG_FILE")
  CLIENT_ROUTES=$(yq -r ".clients[] | select(.name==\"$CLIENT\") | .routes[]?" "$CONFIG_FILE" | tr '\n' ' ')
  INHERIT=$(yq -r ".clients[] | select(.name==\"$CLIENT\") | .inherit_global_routes" "$CONFIG_FILE")

  if [[ "$INHERIT" == "true" || "$INHERIT" == "null" ]]; then
    ROUTES="$GLOBAL_ROUTES $CLIENT_ROUTES"
    GLOBAL_STATE="incluses"
  else
    ROUTES="$CLIENT_ROUTES"
    GLOBAL_STATE="ignorées"
  fi

  # Tunnels joignables par ce client :
  #   allow_client_to_client: true             -> tous
  #   allow_client_to_client: [login1, login2] -> seulement ceux-là
  #   absent / false                           -> aucun (isolation)
  C2C_RAW=$(yq -r ".clients[] | select(.name==\"$CLIENT\") | .allow_client_to_client | if type == \"array\" then \"list:\" + (map(tostring) | join(\" \")) else tostring end" "$CONFIG_FILE" | head -n 1)
  C2C_TARGETS=""
  case "$C2C_RAW" in
    true)
      C2C_TARGETS="$TUNNEL_SUBNET"
      log "INFO" "Tunnels joignables par $CLIENT : TOUS ($TUNNEL_SUBNET)"
      ;;
    list:*)
      C2C_NAMES=""
      for T in ${C2C_RAW#list:}; do
        [[ "$T" == "$CLIENT" ]] && continue
        TIP="${CLIENT_IPS[$T]:-}"
        if [[ -z "$TIP" || "$TIP" == "null" ]]; then
          log "WARN" "allow_client_to_client de $CLIENT : client '$T' introuvable dans le YAML, ignoré"
          continue
        fi
        C2C_TARGETS+="${C2C_TARGETS:+ }${TIP%%/*}/32"
        C2C_NAMES+="${C2C_NAMES:+, }$T (${TIP%%/*})"
      done
      log "INFO" "Tunnels joignables par $CLIENT : ${C2C_NAMES:-aucun (liste vide ou invalide)}"
      ;;
  esac
  [[ -n "$C2C_TARGETS" ]] && NB_C2C_CLIENTS=$((NB_C2C_CLIENTS + 1))

  # Ordre : ACCEPT tunnels autorisés -> DROP isolation (avant les routes, pour
  # qu'une route large ne la contourne pas) -> ACCEPT routes -> DROP final.
  # Le trafic vers l'IP du serveur passe par INPUT et n'est pas concerné.
  NC=0
  for NET in $C2C_TARGETS; do
    FW+=("iptables -A WG-FILTER -s $CLIENT_IP -d $NET -j ACCEPT")
    NC=$((NC + 1))
  done
  FW+=("iptables -A WG-FILTER -s $CLIENT_IP -d $TUNNEL_SUBNET -j DROP")

  N=0
  for NET in $ROUTES; do
    FW+=("iptables -A WG-FILTER -s $CLIENT_IP -d $NET -j ACCEPT")
    N=$((N + 1))
  done
  FW+=("iptables -A WG-FILTER -s $CLIENT_IP -j DROP")
  EXPECTED_RULES=$((EXPECTED_RULES + NC + 1 + N + 1))

  log "DEBUG" "Firewall $CLIENT ($CLIENT_IP) : inherit_global_routes=$INHERIT → $NB_GLOBAL_ROUTES globale(s) $GLOBAL_STATE + $(wc -w <<< "$CLIENT_ROUTES" | tr -d ' ') spécifique(s) = $NC ACCEPT tunnels + 1 DROP isolation + $N ACCEPT routes + 1 DROP final"
  if [[ $N -eq 0 ]]; then
    log "WARN" "Aucune route pour $CLIENT ($CLIENT_IP) : tout son trafic sera bloqué (DROP)"
  fi
done

printf '%s\n' "${FW[@]}" > "$FIREWALL_SCRIPT"
chmod +x "$FIREWALL_SCRIPT"
log "INFO" "Script firewall généré : $FIREWALL_SCRIPT ($EXPECTED_RULES règle(s) WG-FILTER pour $NB_CLIENTS client(s))"

bash "$FIREWALL_SCRIPT"

# Vérification : nombre de règles réellement présentes dans WG-FILTER
ACTUAL_RULES=$(iptables -S WG-FILTER 2>/dev/null | grep -c '^-A WG-FILTER' || true)
if [[ "$ACTUAL_RULES" -eq "$EXPECTED_RULES" ]]; then
  log "INFO" "Firewall appliqué : $ACTUAL_RULES règle(s) présentes dans WG-FILTER (attendu : $EXPECTED_RULES)"
else
  log "WARN" "Firewall appliqué mais $ACTUAL_RULES règle(s) présentes dans WG-FILTER au lieu de $EXPECTED_RULES attendues"
fi
if iptables -t nat -C WG-NAT -s "$TUNNEL_SUBNET" -d "$TUNNEL_SUBNET" -j MASQUERADE 2>/dev/null; then
  log "INFO" "NAT entre tunnels actif ($NB_C2C_CLIENTS client(s) autorisé(s) à joindre d'autres tunnels)"
else
  log "WARN" "NAT entre tunnels absent de la table nat : les connexions entre tunnels échoueront"
fi
if [[ "$(iptables -S FORWARD 2>/dev/null | awk '/^-A/ { print; exit }')" == "-A FORWARD -i $SERVER_INTERFACE -j WG-FILTER" ]]; then
  log "DEBUG" "Saut FORWARD -> WG-FILTER bien placé en tête de chaîne"
else
  log "WARN" "Le saut FORWARD -> WG-FILTER n'est pas en tête de la chaîne FORWARD"
fi

iptables-save > "$IPTABLES_SAVE_FILE"
log "INFO" "Règles iptables sauvegardées dans $IPTABLES_SAVE_FILE"

##############################################################################
# NETTOYAGE GALERIE APACHE
##############################################################################

if [ -e "$APACHE_GALERIE" ]; then
  rm -f "$APACHE_GALERIE"/*.png 2>/dev/null || true
  if compgen -G "$CLIENT_CONF_DIR/*.png" > /dev/null; then
    cp "$CLIENT_CONF_DIR"/*.png "$APACHE_GALERIE"/
    log "DEBUG" "Galerie Apache synchronisée : $(ls "$CLIENT_CONF_DIR"/*.png | wc -l) QR code(s) copié(s) vers $APACHE_GALERIE"
  else
    log "DEBUG" "Aucun QR code à copier dans la galerie Apache"
  fi
else
  log "DEBUG" "Galerie $APACHE_GALERIE absente, synchronisation ignorée"
fi

##############################################################################
# FIN (bilan logué par on_exit)
##############################################################################
