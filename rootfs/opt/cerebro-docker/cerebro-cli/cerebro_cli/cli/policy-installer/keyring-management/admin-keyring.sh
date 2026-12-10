#!/bin/bash
# cerebro-keyring côté poste : confiance HTTPS envers Cerebro, secours, signalement de la version.
# Compatible avec un serveur Cerebro ancien : sans /visu/keyring/capabilities (404), rien ne change.
# EN: cerebro-keyring on the computer: HTTPS trust towards Cerebro, rescue, version report.
#     Compatible with an older Cerebro server: without /visu/keyring/capabilities (404), nothing changes.

# Source
if [ ! -e /cerebro_cli/cli/cerebro-config ]
then
	echo 'ERROR : File : /cerebro_cli/cli/cerebro-config not existe or no access'
	exit 0
else
	source /cerebro_cli/cli/cerebro-config
fi

# Vars
policy_name='keyring-management'
policy_tmp="/cerebro_cli/tmp/keyring"
policy_lock=$policy_tmp/lock
caps_file=$policy_tmp/capabilities
config_file=/cerebro_cli/cli/cerebro-config
echo "$policy_name::$computer_name;$cerebro_server_url;$cert;$logfile;`date +%Y-%m-%d" at "%Hh%M`"

# Function

# Valeur d'une capacité annoncée par le serveur / Capability announced by the server
cap() {
	[ -s "$caps_file" ] && sed -n "s/^$1=//p" "$caps_file" | head -n 1
}

# Capacités du serveur (cache 1 h, rafraîchi en lancement manuel) : une nouvelle version de cerebro-keyring
# (renouvellement d'urgence) est vue dans l'heure. Ancien serveur (404) : « legacy »
# EN: server capabilities (1 h cache, refreshed on manual run): a new cerebro-keyring version (emergency
#     renewal) is seen within the hour. Older server (404): "legacy"
load_capabilities() {
	if [ -s "$caps_file" ] && [ "$CEREBRO_MANUAL_RUN" != "1" ] && [ -z "`find "$caps_file" -mmin +60 2>/dev/null`" ]
	then
		return 0
	fi
	[ "$server_join" == "1" ] || return 0
	if cerebro_wget -q -O "$caps_file.tmp" "$cerebro_server_url/visu/keyring/capabilities" && grep -q '^cerebro_keyring=1' "$caps_file.tmp"
	then
		mv "$caps_file.tmp" "$caps_file"
		log "Server capabilities: `tr '\n' ' ' < $caps_file`" $debug_var $policy_name
	else
		rm -f "$caps_file.tmp"
		echo "legacy=1" > "$caps_file"
		log "Server without cerebro-keyring support: previous behaviour kept" $debug_var $policy_name
	fi
}

# Le fichier de confiance permet-il de joindre Cerebro ? / Does this trust file reach Cerebro?
trust_ok() {
	[ -s "$1" ] || return 1
	CEREBRO_WGET_CA="$1" cerebro_wget -q -O /dev/null "$cerebro_server_url/visu/visu_srv_statut"
}

set_cert() {
	sed -i "s%^cert=.*%cert=\"$1\"%" "$config_file"
	cert="$1"
}

# Confiance HTTPS : fichier de cerebro-keyring dès qu'il valide le serveur, retour à l'ancien sinon
# (l'ancien fichier n'est jamais supprimé)
# EN: HTTPS trust: cerebro-keyring file as soon as it validates the server, back to the previous one otherwise
trust_switch() {
	[ "$server_join" == "1" ] || return 0
	if [ -s "$keyring_bundle" ] && [ "$cert" != "$keyring_bundle" ]
	then
		if trust_ok "$keyring_bundle"
		then
			echo "$cert" > $policy_tmp/cert.previous
			set_cert "$keyring_bundle"
			log "HTTPS trust: now $keyring_bundle (previous: `cat $policy_tmp/cert.previous`)" 1 $policy_name
		else
			log "HTTPS trust: $keyring_bundle does not validate Cerebro yet, $cert kept" $debug_var $policy_name
		fi
	elif [ "$cert" == "$keyring_bundle" ] && ! trust_ok "$keyring_bundle"
	then
		prev="`cat $policy_tmp/cert.previous 2>/dev/null`"
		if [ -n "$prev" ] && trust_ok "$prev"
		then
			set_cert "$prev"
			log "HTTPS trust: back to $prev ($keyring_bundle missing or no longer valid)" 1 $policy_name
		fi
	fi
}

# Secours : quand apt ne peut plus valider le dépôt custom (nouvelle clé GPG) et que le serveur propose une
# version plus récente, cerebro-keyring est téléchargé par HTTPS (canal resté fiable) et installé.
# EN: rescue: when apt can no longer validate the custom repository and the server offers a newer version,
#     cerebro-keyring is downloaded over HTTPS (still trusted channel) and installed.
rescue() {
	local adv inst deb host
	[ "`cap rescue`" == "1" ] || return 0
	adv="`cap version`"
	[ -n "$adv" ] || return 0
	inst="`keyring_version`"
	if [ -n "$inst" ] && dpkg --compare-versions "$inst" ge "$adv"
	then
		return 0
	fi
	host="`repo_host`"
	[ -n "$host" ] || return 0
	# Trousseau installé, sinon clés apt actuelles / Installed keyring, otherwise current apt keys
	custom_inrelease_valid "$host" "$keyring_file" /etc/apt/trusted.gpg /etc/apt/trusted.gpg.d/*.gpg
	case $? in
		0) return 0 ;;                     # apt l'installera normalement / apt will install it normally
		2) log "Rescue: custom repository unreachable, nothing done" $debug_var $policy_name; return 0 ;;
	esac
	log "Rescue: custom repository no longer validated, downloading cerebro-keyring $adv from Cerebro (HTTPS)" 1 $policy_name
	deb="$policy_tmp/cerebro-keyring.deb"
	rm -f "$deb"
	if cerebro_wget -q -O "$deb" "$cerebro_server_url/visu/keyring/latest.deb?dist=$os_release" \
		&& [ "`dpkg-deb -f "$deb" Package 2>/dev/null`" == "cerebro-keyring" ]
	then
		if dpkg -i "$deb" >> $logfile 2>&1
		then
			log "Rescue: cerebro-keyring `dpkg-deb -f "$deb" Version` installed" 1 $policy_name
		else
			log "Rescue: installation of cerebro-keyring failed" 1 $policy_name
		fi
	else
		log "Rescue: cerebro-keyring could not be downloaded" 1 $policy_name
	fi
	rm -f "$deb"
}

# Signalement à Cerebro (une fois par jour, ou dès qu'une valeur change)
# EN: report to Cerebro (once a day, or as soon as a value changes)
report() {
	local version cli gpg_fprs https trust sources values
	[ "`cap report`" == "1" ] || return 0
	[ "$server_join" == "1" ] || return 0
	version="`keyring_version`"
	cli="`dpkg-query -W -f='${Version}' cerebro-cli 2>/dev/null`"
	gpg_fprs=""
	if [ -s "$keyring_file" ] && command -v gpg > /dev/null 2>&1
	then
		gpg_fprs="`gpg --batch --no-tty --with-colons --show-keys "$keyring_file" 2>/dev/null | awk -F: '$1=="pub"{p=1;next} $1=="fpr"&&p{print $10;p=0}' | tr '\n' ' '`"
	fi
	https=""
	if command -v openssl > /dev/null 2>&1
	then
		https="`echo | timeout 10 openssl s_client -connect $cerebrosrv:443 -servername $cerebrosrv 2>/dev/null | openssl x509 -noout -fingerprint -sha256 2>/dev/null | sed 's/.*=//; s/://g'`"
	fi
	[ "$cert" == "$keyring_bundle" ] && trust="keyring" || trust="legacy"
	grep -q 'signed-by=/usr/share/keyrings/cerebro-archive-keyring.gpg' /etc/apt/sources.list 2>/dev/null && sources="signed" || sources="plain"
	values="host=$computer_name&version=$version&cli=$cli&gpg=`echo $gpg_fprs | sed 's/ /%20/g'`&https=$https&trust=$trust&sources=$sources"
	if [ "$CEREBRO_MANUAL_RUN" != "1" ] && [ -s $policy_tmp/report.stamp ] && [ "`cat $policy_tmp/report.stamp`" == "$values" ] \
		&& [ -z "`find $policy_tmp/report.stamp -mmin +1440 2>/dev/null`" ]
	then
		return 0
	fi
	if cerebro_wget -q -O /dev/null "$cerebro_server_url/visu/keyring/report?$values"
	then
		echo "$values" > $policy_tmp/report.stamp
		log "Report sent: cerebro-keyring ${version:-none}, trust $trust, sources $sources" $debug_var $policy_name
	fi
}

# Script

if [ "$keyring_mode" == "off" ]
then
	log "keyring_mode=off: nothing done" $debug_var $policy_name
	exit 0
fi
mkdir -p $policy_tmp
chmod 700 $policy_tmp
if [ -e $policy_lock ] && [ -z "`find $policy_lock -mmin +30 2>/dev/null`" ]
then
	log "Already running" $debug_var $policy_name
	exit 0
fi
touch $policy_lock
log "Start" $debug_var "admin-$policy_name"
load_capabilities
# Le fichier de confiance de cerebro-keyring est utilisé dès qu'il est installé, même face à un ancien serveur
# EN: the cerebro-keyring trust file is used as soon as it is installed, even with an older server
trust_switch
if [ "`cap cerebro_keyring`" == "1" ]
then
	rescue
	# Après un secours, le fichier de confiance a pu changer / After a rescue the trust file may have changed
	trust_switch
	report
fi
log "End" $debug_var "admin-$policy_name"
removing $policy_lock
exit 0
