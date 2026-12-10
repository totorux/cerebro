#!/bin/bash
# ===================================================================
# Script : wireguard-status.sh
# Rôle   : État des clients WireGuard
#   sans argument : clients actifs + résumé
#   avec un login : détail complet (YAML, peer, iptables, fichiers)
# ===================================================================

LOGIN="${1:-}"
WG_DIR="/etc/wireguard"
CONFIG_FILE="$WG_DIR/clients.yaml"
KEY_DIR="$WG_DIR/keys"
CLIENT_DIR="$WG_DIR/clients"
CEREBRO_CLIENT_DIR="/home/cerebro/clients"
ACTIVE_DELAY=180   # secondes sans handshake avant de considérer un client hors ligne
IFACE=$(yq -r '.global.server_interface // "wg0"' "$CONFIG_FILE" 2>/dev/null || echo "wg0")
TUNNEL_SUBNET=$(yq -r '.global.subnet // empty' "$CONFIG_FILE" 2>/dev/null)
NOW=$(date +%s)

showtitle () {
# Show text in # frame
	cadre=""
	nbd=$((${#1}+4))
	w=0
	while [ $w -lt $nbd ]
	do
		w=$(($w+1))
		cadre="#$cadre"
	done
	echo ""
	echo $cadre
	echo "# $1 #"
	echo "$cadre"
	echo ""
}

human_duration() {
  local S="$1"
  if   (( S < 60 ));    then echo "${S} s"
  elif (( S < 3600 ));  then echo "$((S / 60)) min $((S % 60)) s"
  elif (( S < 86400 )); then echo "$((S / 3600)) h $(((S % 3600) / 60)) min"
  else                       echo "$((S / 86400)) j $(((S % 86400) / 3600)) h"
  fi
}

human_bytes() {
  awk -v b="$1" 'BEGIN { if (b >= 1073741824) printf "%.2f Go", b / 1073741824; else printf "%.2f Mo", b / 1048576 }'
}

count_words() {
  wc -w <<< "$1" | tr -d ' '
}

# Détail d'un peer à partir de "wg show dump" (comparaison exacte de la clé)
peer_info() {
  local PUB="$1" LINE ENDPOINT ALLOWED HANDSHAKE RX TX KEEPALIVE
  LINE=$(wg show "$IFACE" dump 2>/dev/null | awk -v k="$PUB" 'NR > 1 && $1 == k')
  if [[ -z "$LINE" ]]; then
    echo "❌ Peer absent de l'interface $IFACE"
    echo "   → lancer 'sync-wireguard.sh' ou 'wireguard-client.sh reload <login>'"
    return 1
  fi
  read -r _ _ ENDPOINT ALLOWED HANDSHAKE RX TX KEEPALIVE <<< "$LINE"
  echo "🌐 IP autorisée    : $ALLOWED"
  echo "📡 Endpoint        : $ENDPOINT"
  echo "🔄 Reçus           : $(human_bytes "$RX")"
  echo "📤 Envoyés         : $(human_bytes "$TX")"
  if [[ "$HANDSHAKE" -eq 0 ]]; then
    echo "⏱  Dernier contact : jamais"
  else
    echo "⏱  Dernier contact : il y a $(human_duration $((NOW - HANDSHAKE)))"
  fi
  echo "💓 Keepalive       : $KEEPALIVE"
}

##############################################################################
# SANS ARGUMENT : clients actifs
##############################################################################
if [[ -z "$LOGIN" ]]; then
  # Table clé publique -> login, construite une seule fois
  declare -A NAMES
  for f in "$KEY_DIR"/*/public.key; do
    [[ -f "$f" ]] && NAMES["$(cat "$f")"]="$(basename "$(dirname "$f")")"
  done

  NB_PEERS=0; NB_ACTIVE=0; NB_NEVER=0
  while read -r PUB TS; do
    [[ -z "$PUB" ]] && continue
    NB_PEERS=$((NB_PEERS + 1))
    if [[ "$TS" -eq 0 ]]; then NB_NEVER=$((NB_NEVER + 1)); continue; fi

    AGE=$((NOW - TS))
    (( AGE >= ACTIVE_DELAY )) && continue

    NB_ACTIVE=$((NB_ACTIVE + 1))
    USERNAME="${NAMES[$PUB]:-}"
    if [[ -n "$USERNAME" ]]; then
      showtitle "Utilisateur : $USERNAME"
      echo "🟢 $USERNAME : actif (contact il y a $(human_duration "$AGE"))"
    else
      showtitle "Peer inconnu"
      echo "⚠  Clé $PUB sans dossier dans $KEY_DIR"
    fi
    peer_info "$PUB"
  done < <(wg show "$IFACE" latest-handshakes 2>/dev/null)

  NB_YAML=$(count_words "$(yq -r '.clients[]?.name' "$CONFIG_FILE" 2>/dev/null)")
  showtitle "Résumé ($IFACE)"
  echo "🟢 Actifs (contact < ${ACTIVE_DELAY}s) : $NB_ACTIVE"
  echo "🔌 Peers chargés sur $IFACE         : $NB_PEERS (dont $NB_NEVER jamais connecté(s))"
  echo "📄 Clients dans clients.yaml       : $NB_YAML"
  if [[ "$NB_PEERS" -ne "$NB_YAML" ]]; then
    echo "⚠  Le nombre de peers et de clients YAML diffère : lancer 'sync-wireguard.sh' (les écarts sont détaillés dans /var/log/wireguard.log)"
  fi
  exit 0
fi

##############################################################################
# AVEC UN LOGIN : détail complet
##############################################################################
showtitle "Utilisateur : $LOGIN"

if [[ ! -f "$KEY_DIR/$LOGIN/public.key" ]]; then
  echo "❌ Utilisateur $LOGIN non configuré (pas de clé dans $KEY_DIR/$LOGIN)"
  if yq -e ".clients[]? | select(.name==\"$LOGIN\")" "$CONFIG_FILE" &>/dev/null; then
    echo "⚠  Il est pourtant présent dans clients.yaml"
  fi
  exit 1
fi

PUB=$(cat "$KEY_DIR/$LOGIN/public.key")
LAST_HAND=$(wg show "$IFACE" latest-handshakes 2>/dev/null | awk -v k="$PUB" '$1 == k { print $2 }')
if [[ -z "$LAST_HAND" ]]; then
  echo "❌ $LOGIN : peer non chargé sur $IFACE"
elif [[ "$LAST_HAND" -eq 0 ]]; then
  echo "⚪ $LOGIN : jamais connecté"
elif (( NOW - LAST_HAND < ACTIVE_DELAY )); then
  echo "🟢 $LOGIN : ACTIF (contact il y a $(human_duration $((NOW - LAST_HAND))))"
else
  echo "🔴 $LOGIN : OFFLINE (dernier contact il y a $(human_duration $((NOW - LAST_HAND))))"
fi
echo "🔑 Clé publique    : $PUB"

# --- Configuration YAML ---
showtitle "Configuration (clients.yaml)"
if ! yq -e ".clients[]? | select(.name==\"$LOGIN\")" "$CONFIG_FILE" &>/dev/null; then
  echo "❌ $LOGIN absent de clients.yaml (clés présentes mais client non déclaré)"
  IP_ADRESSE=""
  EXPECTED=""
else
  IP_ADRESSE=$(yq -r ".clients[] | select(.name==\"$LOGIN\") | .ip" "$CONFIG_FILE")
  IP_ADRESSE="${IP_ADRESSE%%/*}"
  INHERIT=$(yq -r ".clients[] | select(.name==\"$LOGIN\") | .inherit_global_routes" "$CONFIG_FILE")
  CLIENT_ROUTES=$(yq -r ".clients[] | select(.name==\"$LOGIN\") | .routes[]?" "$CONFIG_FILE" | tr '\n' ' ')
  GLOBAL_ROUTES=$(yq -r '.global.default_routes[]?' "$CONFIG_FILE" | tr '\n' ' ')
  if [[ "$INHERIT" == "true" || "$INHERIT" == "null" ]]; then
    ROUTES="$GLOBAL_ROUTES $CLIENT_ROUTES"; GLOBAL_STATE="incluses"
  else
    ROUTES="$CLIENT_ROUTES"; GLOBAL_STATE="ignorées"
  fi
  # Tunnels que ce client peut joindre (true = tous, liste = ceux-là)
  C2C_RAW=$(yq -r ".clients[] | select(.name==\"$LOGIN\") | .allow_client_to_client | if type == \"array\" then \"list:\" + (map(tostring) | join(\" \")) else tostring end" "$CONFIG_FILE" | head -n 1)
  C2C_TARGETS=""; C2C_TXT="aucun (isolation par défaut)"
  case "$C2C_RAW" in
    true) C2C_TARGETS="$TUNNEL_SUBNET"; C2C_TXT="TOUS ($TUNNEL_SUBNET)" ;;
    list:*)
      C2C_TXT=""
      for T in ${C2C_RAW#list:}; do
        [[ "$T" == "$LOGIN" ]] && continue
        TIP=$(yq -r ".clients[] | select(.name==\"$T\") | .ip" "$CONFIG_FILE" | head -n 1)
        if [[ -z "$TIP" || "$TIP" == "null" ]]; then C2C_TXT+="${C2C_TXT:+, }$T (⚠ introuvable)"; continue; fi
        C2C_TARGETS+="${C2C_TARGETS:+ }${TIP%%/*}/32"
        C2C_TXT+="${C2C_TXT:+, }$T (${TIP%%/*})"
      done ;;
  esac
  NC=$(count_words "$C2C_TARGETS")
  # Clients qui peuvent joindre celui-ci
  REACHABLE_BY=$(yq -r ".clients[]? | select(.name != \"$LOGIN\") | select(.allow_client_to_client == true or ((.allow_client_to_client | type) == \"array\" and (.allow_client_to_client | index(\"$LOGIN\") != null))) | .name" "$CONFIG_FILE" | tr '\n' ' ')
  EXPECTED=$(( NC + 1 + $(count_words "$ROUTES") + 1 ))

  echo "🌐 IP                : $IP_ADRESSE (réseau du tunnel : ${TUNNEL_SUBNET:-non défini})"
  echo "🧬 Héritage global   : $INHERIT (routes globales $GLOBAL_STATE : $(count_words "$GLOBAL_ROUTES"))"
  echo "🛣  Routes spécifiques : $(count_words "$CLIENT_ROUTES")"
  for NET in $CLIENT_ROUTES; do echo "     - $NET"; done
  echo "🔗 Peut joindre      : ${C2C_TXT:-aucun}"
  echo "👥 Joignable par     : ${REACHABLE_BY:-personne}"
  echo "🧮 Règles attendues  : $NC ACCEPT tunnels + 1 DROP isolation + $(count_words "$ROUTES") ACCEPT routes + 1 DROP final = $EXPECTED"
  if [[ "$INHERIT" == *$'\n'* ]]; then
    echo "⚠  $LOGIN apparaît plusieurs fois dans clients.yaml"
  fi
fi

# --- Peer WireGuard ---
showtitle "Peer WireGuard ($IFACE)"
peer_info "$PUB"

# --- Règles iptables ---
showtitle "Règles iptables (WG-FILTER)"
if [[ -n "$IP_ADRESSE" ]]; then
  RULES=$(iptables -S WG-FILTER 2>/dev/null | grep -F -- "-A WG-FILTER -s $IP_ADRESSE/32 ")
  if [[ -z "$RULES" ]]; then
    echo "❌ Aucune règle pour $IP_ADRESSE : lancer 'wireguard-client.sh reload $LOGIN' ou 'sync-wireguard.sh'"
  else
    echo "$RULES"
    echo ""
    NB_ACCEPT=$(grep -c -- '-j ACCEPT' <<< "$RULES")
    NB_DROP=$(grep -c -- '-j DROP' <<< "$RULES")
    NB_TOTAL=$((NB_ACCEPT + NB_DROP))
    echo "Total : $NB_ACCEPT ACCEPT + $NB_DROP DROP = $NB_TOTAL (attendu : $EXPECTED)"
    if [[ "$NB_TOTAL" -ne "$EXPECTED" ]]; then
      echo "⚠  Écart avec la configuration : lancer 'wireguard-client.sh reload $LOGIN'"
    fi
    if [[ "$NB_DROP" -ne 2 ]]; then
      echo "⚠  $NB_DROP règle(s) DROP au lieu de 2 (isolation + final)"
    fi
    if [[ "$(tail -n 1 <<< "$RULES")" != *"-s $IP_ADRESSE/32 -j DROP" ]]; then
      echo "⚠  Le DROP final n'est pas la dernière règle : les ACCEPT placés après ne servent à rien"
    fi
    # L'isolation doit venir juste après les ACCEPT vers les tunnels autorisés
    if [[ "$(sed -n "$((NC + 1))p" <<< "$RULES")" != *"-d $TUNNEL_SUBNET -j DROP" ]]; then
      echo "⚠  L'isolation entre tunnels n'est pas à sa place (ou absente) : lancer 'wireguard-client.sh reload $LOGIN'"
    fi
  fi

  # Règles communes nécessaires aux échanges entre tunnels
  if ! iptables -S WG-FILTER 2>/dev/null | grep -q -- "--ctstate RELATED,ESTABLISHED -j ACCEPT"; then
    echo "⚠  Règle RELATED,ESTABLISHED absente de WG-FILTER : lancer 'sync-wireguard.sh'"
  fi
  if [[ -n "$C2C_TARGETS$REACHABLE_BY" ]]; then
    if iptables -t nat -S WG-NAT 2>/dev/null | grep -qF -- "-s $TUNNEL_SUBNET -d $TUNNEL_SUBNET -j MASQUERADE"; then
      echo "✅ NAT entre tunnels actif"
    else
      echo "⚠  NAT entre tunnels absent : les connexions entre tunnels échoueront, lancer 'sync-wireguard.sh'"
    fi
  fi
else
  echo "(IP inconnue, pas de vérification)"
fi

# --- Fichiers ---
showtitle "Fichiers"
for F in "$KEY_DIR/$LOGIN/private.key" "$KEY_DIR/$LOGIN/public.key" "$CLIENT_DIR/$LOGIN.conf" "$CLIENT_DIR/$LOGIN.png" "$CEREBRO_CLIENT_DIR/$LOGIN.conf" "$CEREBRO_CLIENT_DIR/$LOGIN.png"; do
  if [[ -f "$F" ]]; then
    echo "✅ $F ($(stat -c '%a %U' "$F"), modifié le $(date -r "$F" '+%d/%m/%Y %H:%M'))"
  else
    echo "❌ $F absent"
  fi
done
if [[ -f "$CLIENT_DIR/$LOGIN.conf" && -n "$IP_ADRESSE" ]]; then
  CONF_IP=$(awk -F ' = ' '/^Address/ { print $2 }' "$CLIENT_DIR/$LOGIN.conf")
  if [[ "${CONF_IP%%/*}" != "$IP_ADRESSE" ]]; then
    echo "⚠  Le .conf indique Address = $CONF_IP alors que le YAML indique $IP_ADRESSE : lancer 'wireguard-client.sh reload $LOGIN'"
  fi
fi
