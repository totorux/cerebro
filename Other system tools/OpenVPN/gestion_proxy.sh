#!/bin/bash

##############################################################################
#                                                                            #
# Description : Gestion des accès OpenVPN (création, renouvellement,         #
#               révocation, liste)                                           #
# OS          : Linux                                                        #
# Licence     : GPLv3                                                        #
# Version     : 2.0.0                                                        #
# Author      : Schneider Benoit <bschneider CHEZ maestria.fr>               #
#                                                                            #
##############################################################################

# Variables (surchargeables par l'environnement, pratique pour les tests)

APP_ENV="${APP_ENV:-dev}"                                   # dev ou prod
easy_rsa_path="${EASY_RSA_PATH:-/usr/share/easy-rsa}"
openvpnconf="${OPENVPN_CCD:-/etc/openvpn/ccd}"
usersvpnconffolder="${USERS_CONF_DIR:-/tmp/conf_vpn}"
log="${LOG_FILE:-/var/log/gestion_vpn.log}"
dns="192.168.0.25"
nomfqdn="openvpn.exemple.com"
domaine_vpn="exemple.fr"
srvip_linux="192.168.20.1"
sauvegarde_script="/outils/sauvegarde_proxy.sh"

action="${1:-}"
util="${2:-}"
os="${3:-}"
ip="${4:-}"

# Les fichiers générés contiennent des clés privées : personne d'autre ne lit
umask 077

##############################################################################
# Affichage / journal
##############################################################################

horodatage () { date +%Y-%m-%d_%H-%M-%S; }

journal () { echo "$(horodatage) - $*" >> "$log"; }

affichetitre () {
	local cadre
	cadre=$(printf '#%.0s' $(seq 1 $((${#1} + 4))))
	printf '\n%s\n# %s #\n%s\n\n' "$cadre" "$1" "$cadre"
	journal "$1"
}

info () {
	echo "INFO : $1"
	journal "INFO : $1"
}

erreur () {
	printf '\n#######################################\nERREUR : %s\n#######################################\n\n' "$1" >&2
	journal "ERREUR : $1"
}

question () { printf '\nQuestion : %s ?\n' "$1"; }

##############################################################################
# Validations
##############################################################################

valider_util () {
	if [[ ! "$1" =~ ^[A-Za-z0-9][A-Za-z0-9._-]*$ ]]; then
		erreur "Login '$1' invalide (lettres, chiffres, . _ - uniquement)"
		return 1
	fi
}

valider_os () {
	case "$1" in
		w|l) return 0 ;;
		*) erreur "Système '$1' invalide (w = Windows, l = Linux)"; return 1 ;;
	esac
}

valider_ip () {
	local ip=$1 os=$2 o
	if [[ ! "$ip" =~ ^([0-9]{1,3})\.([0-9]{1,3})\.([0-9]{1,3})\.([0-9]{1,3})$ ]]; then
		erreur "Adresse IP '$ip' invalide"
		return 1
	fi
	for o in "${BASH_REMATCH[@]:1}"; do
		if [ "$o" -gt 255 ]; then
			erreur "Adresse IP '$ip' invalide"
			return 1
		fi
	done
	# En Windows, l'IP serveur est IP+1 : le dernier octet ne peut pas valoir 255
	if [ "$os" == "w" ] && [ "${BASH_REMATCH[4]}" -ge 255 ]; then
		erreur "Pour Windows, le dernier octet doit être inférieur à 255"
		return 1
	fi
	if [ "$ip" == "$srvip_linux" ]; then
		erreur "$ip est l'adresse du serveur VPN"
		return 1
	fi
}

normaliser_os () {
	case "$1" in
		w*|W*) echo w ;;
		l*|L*) echo l ;;
		*) echo "$1" ;;
	esac
}

# Affiche le login qui utilise déjà l'IP (en excluant éventuellement un login)
ip_utilisee_par () {
	local ip=$1 exclure=${2:-} f
	for f in "$openvpnconf"/*; do
		[ -f "$f" ] || continue
		[ "$(basename "$f")" == "$exclure" ] && continue
		if grep -qE "^ifconfig-push ${ip//./\\.}( |$)" "$f"; then
			basename "$f"
			return 0
		fi
	done
	return 1
}

##############################################################################
# Fonctions OpenVPN
##############################################################################

calcul_srvip () {
	local os=$1 ip=$2
	if [ "$os" == "w" ]; then
		echo "${ip%.*}.$(( ${ip##*.} + 1 ))"
	else
		echo "$srvip_linux"
	fi
}

# Lit l'IP et l'OS d'un utilisateur dans son fichier ccd
lire_ccd () {
	local fichier="$openvpnconf/$1" ligne
	ligne=$(grep -m1 '^ifconfig-push' "$fichier" 2>/dev/null) || return 1
	ccd_ip=$(echo "$ligne" | awk '{ print $2 }')
	if [ "$(echo "$ligne" | awk '{ print $3 }')" == "$srvip_linux" ]; then
		ccd_os=l
	else
		ccd_os=w
	fi
}

creer_cert () {
	local u=$1
	if [ "$APP_ENV" == "prod" ]; then
		( cd "$easy_rsa_path" && . ./vars > /dev/null && ./build-key --batch "$u" ) >> "$log" 2>&1 || {
			erreur "Échec de la création du certificat de $u"
			return 1
		}
	else
		journal "[DEV] cd $easy_rsa_path && . ./vars && ./build-key --batch $u"
	fi
}

revoquer_cert () {
	local u=$1
	if [ -e "$easy_rsa_path/keys/$u.crt" ]; then
		if [ "$APP_ENV" == "prod" ]; then
			# revoke-full renvoie un code d'erreur même en cas de succès
			# (la vérification finale échoue volontairement), on ne le teste pas
			( cd "$easy_rsa_path" && . ./vars > /dev/null && ./revoke-full "$u" ) >> "$log" 2>&1
		else
			journal "[DEV] cd $easy_rsa_path && . ./vars && ./revoke-full $u"
		fi
	else
		info "Aucun certificat trouvé pour $u, rien à révoquer"
	fi
}

ecrire_ccd () {
	local u=$1 os=$2 ip=$3 srvip
	srvip=$(calcul_srvip "$os" "$ip")
	if [ "$APP_ENV" == "prod" ]; then
		echo "ifconfig-push $ip $srvip" > "$openvpnconf/$u"
		chmod 644 "$openvpnconf/$u"
	else
		journal "[DEV] echo \"ifconfig-push $ip $srvip\" > $openvpnconf/$u"
	fi
}

supprimer_ccd () {
	local u=$1
	[ -e "$openvpnconf/$u" ] || return 0
	if [ "$APP_ENV" == "prod" ]; then
		rm -f "$openvpnconf/$u"
	else
		journal "[DEV] rm $openvpnconf/$u"
	fi
}

# Ajoute le contenu d'un fichier de easy-rsa (ou un contenu factice en dev)
inclure_fichier () {
	local balise=$1 source=$2 cible=$3
	echo "<$balise>" >> "$cible"
	if [ "$APP_ENV" == "prod" ]; then
		cat "$source" >> "$cible"
	else
		echo "# [DEV] contenu factice de $source" >> "$cible"
	fi
	echo "</$balise>" >> "$cible"
}

generer_conf_client () {
	local u=$1 os=$2 ext fichier
	[ -d "$usersvpnconffolder" ] || mkdir -p -m 700 "$usersvpnconffolder"

	if [ "$os" == "w" ]; then
		ext="ovpn"
		fichier="$usersvpnconffolder/$u.$ext"
		cat > "$fichier" <<EOF
client
port 1194
remote $nomfqdn
dev tun
proto udp
dhcp-option DNS $dns
persist-key
persist-tun
verb 3
remote-cert-tls server
comp-lzo
cipher BF-CBC
EOF
	else
		ext="conf"
		fichier="$usersvpnconffolder/$u.$ext"
		cat > "$fichier" <<EOF
client
port 1194
remote $nomfqdn
dev tun
proto udp
script-security 2
up /etc/openvpn/update-systemd-resolved
down /etc/openvpn/update-systemd-resolved
down-pre
dhcp-option DNS $dns
persist-key
persist-tun
verb 3
remote-cert-tls server
comp-lzo
dhcp-option DOMAIN $domaine_vpn
dhcp-option DOMAIN-ROUTE .
EOF
	fi

	inclure_fichier ca   "$easy_rsa_path/keys/ca.crt" "$fichier"
	inclure_fichier cert "$easy_rsa_path/keys/$u.crt" "$fichier"
	inclure_fichier key  "$easy_rsa_path/keys/$u.key" "$fichier"
	chmod 600 "$fichier"

	info "Fichier de configuration OpenVPN : $fichier"
}

supprimer_conf_client () {
	rm -f "$usersvpnconffolder/$1.conf" "$usersvpnconffolder/$1.ovpn"
}

sauvegarde () {
	if [ "$APP_ENV" == "prod" ]; then
		if [ -e "$sauvegarde_script" ]; then
			/bin/bash "$sauvegarde_script" >> "$log" 2>&1
		else
			journal "Script de sauvegarde $sauvegarde_script non trouvé"
		fi
	else
		journal "[DEV] /bin/bash $sauvegarde_script"
	fi
}

##############################################################################
# Actions
##############################################################################

aj_vpn () {
	local u=$1 os=$2 ip=$3 deja
	valider_util "$u" && valider_os "$os" && valider_ip "$ip" "$os" || return 1
	affichetitre "Création du VPN pour $u ($os - $ip)"

	if [ -e "$openvpnconf/$u" ]; then
		erreur "L'utilisateur $u a déjà un accès VPN (utilisez l'action u pour le renouveler)"
		return 1
	fi
	if deja=$(ip_utilisee_par "$ip"); then
		erreur "Adresse IP $ip déjà utilisée par l'utilisateur $deja"
		return 1
	fi

	sauvegarde
	creer_cert "$u" || return 1
	ecrire_ccd "$u" "$os" "$ip"
	generer_conf_client "$u" "$os"
}

# Renouvelle le certificat. Garde l'IP et l'OS actuels sauf si de nouveaux sont fournis.
maj_vpn () {
	local u=$1 nouvelle_ip=${2:-} nouvel_os=${3:-} deja
	valider_util "$u" || return 1

	if ! lire_ccd "$u"; then
		erreur "Aucun accès VPN existant pour $u (utilisez l'action c pour le créer)"
		return 1
	fi
	local ip=${nouvelle_ip:-$ccd_ip}
	local os=${nouvel_os:-$ccd_os}
	valider_os "$os" && valider_ip "$ip" "$os" || return 1

	if deja=$(ip_utilisee_par "$ip" "$u"); then
		erreur "Adresse IP $ip déjà utilisée par l'utilisateur $deja"
		return 1
	fi

	affichetitre "Renouvellement du VPN pour $u ($os - $ip)"
	sauvegarde
	revoquer_cert "$u"
	supprimer_conf_client "$u"
	creer_cert "$u" || return 1
	ecrire_ccd "$u" "$os" "$ip"
	generer_conf_client "$u" "$os"
}

sup_vpn () {
	local u=$1
	valider_util "$u" || return 1
	if [ ! -e "$openvpnconf/$u" ] && [ ! -e "$easy_rsa_path/keys/$u.crt" ]; then
		erreur "Aucun accès VPN trouvé pour $u"
		return 1
	fi
	affichetitre "Révocation du VPN pour $u"
	sauvegarde
	revoquer_cert "$u"
	supprimer_ccd "$u"
	supprimer_conf_client "$u"
	info "Accès VPN de $u révoqué"
}

liste_vpn () {
	local f u
	affichetitre "Utilisateurs avec un accès VPN"
	printf '%-20s %-16s %s\n' "LOGIN" "IP" "OS"
	for f in "$openvpnconf"/*; do
		[ -f "$f" ] || continue
		u=$(basename "$f")
		lire_ccd "$u" || continue
		printf '%-20s %-16s %s\n' "$u" "$ccd_ip" "$([ "$ccd_os" == l ] && echo Linux || echo Windows)"
	done
}

# Sélection interactive d'un utilisateur existant -> variable util
choisir_utilisateur () {
	local liste=() f
	for f in "$openvpnconf"/*; do
		[ -f "$f" ] && liste+=("$(basename "$f")")
	done
	if [ ${#liste[@]} -eq 0 ]; then
		erreur "Aucun utilisateur VPN trouvé dans $openvpnconf"
		return 1
	fi
	echo "Utilisateurs avec un accès VPN :"
	PS3="Numéro de l'utilisateur : "
	select util in "${liste[@]}"; do
		[ -n "$util" ] && return 0
		echo "Choix invalide"
	done
	return 1
}

confirmer () {
	local rep
	question "$1 o/N"
	read -r rep
	[[ "$rep" =~ ^[oO]$ ]]
}

utilisation () {
	cat <<EOF

Utilisation :

  Sans paramètre : mode interactif (le script pose les questions)

  Avec paramètres : $0 ACTION [LOGIN] [OS] [IP]

  ACTION :
    c  Création           $0 c LOGIN OS IP
    u  Renouvellement     $0 u LOGIN [NOUVELLE_IP] [OS]
                          (sans IP/OS : on garde les valeurs actuelles)
    r  Révocation         $0 r LOGIN
    l  Liste des accès    $0 l
    a  Cette aide

  OS : w = Windows, l = Linux

  Exemple (création pour jdupont sous Linux) :
    $0 c jdupont l 10.66.77.9

  Mode actuel : $APP_ENV (variable APP_ENV)

EOF
}

mode_interactif () {
	local choix ans
	affichetitre "Gestion OpenVPN - mode interactif"
	question "Que voulez-vous faire"
	echo "1 - Créer un accès VPN"
	echo "2 - Renouveler un accès VPN"
	echo "3 - Révoquer un accès VPN"
	echo "4 - Lister les accès VPN"
	read -r choix

	case "$choix" in
		1)
			question "Login de l'utilisateur"; read -r util
			question "Système d'exploitation (Linux / Windows)"; read -r ans
			os=$(normaliser_os "$ans")
			question "Adresse IP du poste dans le VPN"; read -r ip
			aj_vpn "$util" "$os" "$ip"
			;;
		2)
			choisir_utilisateur || return 1
			lire_ccd "$util"
			info "Valeurs actuelles : IP $ccd_ip - OS $ccd_os"
			question "Nouvelle IP (Entrée pour garder $ccd_ip)"; read -r ip
			if confirmer "Confirmez-vous le renouvellement du VPN de $util"; then
				maj_vpn "$util" "$ip"
			else
				echo "Action annulée"
			fi
			;;
		3)
			choisir_utilisateur || return 1
			if confirmer "Confirmez-vous la révocation du VPN de $util"; then
				sup_vpn "$util"
			else
				echo "Action annulée"
			fi
			;;
		4)
			liste_vpn
			;;
		*)
			erreur "Réponse non valide"
			return 1
			;;
	esac
}

##############################################################################
# Script
##############################################################################

if [ "$APP_ENV" == "prod" ] && [ "$EUID" -ne 0 ]; then
	echo "Ce script doit être lancé en root en mode prod." >&2
	exit 1
fi

if [ ! -e "$log" ]; then
	touch "$log" || { echo "Impossible de créer le journal $log" >&2; exit 1; }
	chmod 640 "$log"
fi

journal "gestion_vpn.sh $action $util $os $ip - DÉBUT ($APP_ENV)"

os=$(normaliser_os "$os")
code=0

case "$action" in
	c|C)      aj_vpn  "$util" "$os" "$ip" || code=1 ;;
	u|U|maj)  maj_vpn "$util" "$ip" "$os" || code=1 ;;
	r|R)      sup_vpn "$util" || code=1 ;;
	l|L)      liste_vpn ;;
	a|A|h|H|-h|--help) utilisation ;;
	"")       mode_interactif || code=1 ;;
	*)        erreur "Action '$action' inconnue"; utilisation; code=1 ;;
esac

journal "gestion_vpn.sh $action $util $os $ip - FIN (code $code)"
exit $code
