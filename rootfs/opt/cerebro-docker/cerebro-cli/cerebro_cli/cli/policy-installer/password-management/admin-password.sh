#!/bin/bash
# Changement manuel du mot de passe demandé dans Cerebro (ligne PWD de la configuration de l'utilisateur) :
#  - dossier personnel ecryptfs : phrase de chiffrement ré-emballée de l'ancien vers le nouveau mot de passe ;
#  - compte local Linux (/etc/passwd) : mot de passe changé (chpasswd) ;
#  - compte de l'annuaire sans ecryptfs : rien à changer sur le poste.
# Appelé :
#  - juste avant pam_ecryptfs (PAM, /etc/security/password-before-ecryptfs, mot de passe tapé sur l'entrée
#    standard) : si ce mot de passe, accepté par l'annuaire, n'ouvre pas le dossier chiffré, la clé est
#    ré-emballée vers lui avant que pam_ecryptfs l'utilise : le dossier se monte dès cette connexion ;
#  - après un échec de connexion (PAM, /etc/security/password-change, sddm relancé ensuite) ;
#  - à l'ouverture de session (policy_exec_all_user). Mots de passe passés par l'entrée standard, jamais en
# argument ni dans les journaux. Retour à Cerebro : /visu/mdpok (succès) ou ?etat=echec&raison=… .
# EN: manual password change requested in Cerebro (PWD line): ecryptfs rewrap, local account (chpasswd), nothing
#     for a directory account without ecryptfs. Called after a failed login (PAM) and at session opening.
#     Passwords go through stdin, never as arguments nor in logs. Feedback to Cerebro: /visu/mdpok.

# Déclenchement : sans argument depuis PAM = après un échec de connexion (pam_exec password-change) ;
# avec l'utilisateur en argument = ouverture de session (run_policy, lui aussi lancé pendant l'étape PAM auth)
# EN: trigger: no argument from PAM = after a failed login; user as argument = session opening (run_policy)
if [ "`basename "$0"`" == "password-before-ecryptfs" ]
then
	declenchement="avant_ecryptfs"
elif [ -z "$1" ] && [ "$PAM_TYPE" == "auth" ]
then
	declenchement="echec"
else
	declenchement="session"
fi

# Avant ecryptfs : mot de passe tapé lu sur l'entrée standard (pam_exec expose_authtok). Sortie immédiate,
# sans réseau, si pas de dossier chiffré ou si ce mot de passe l'ouvre déjà (cas de toutes les connexions
# ordinaires). EN: before ecryptfs: typed password read on stdin; immediate exit, without network, when there is
# no encrypted folder or when this password already opens it (every ordinary login).
if [ "$declenchement" == "avant_ecryptfs" ]
then
	tape=""
	IFS= read -r -d '' tape
	wrapped="/home/.ecryptfs/$PAM_USER/.ecryptfs/wrapped-passphrase"
	if [ -z "$PAM_USER" ] || [ -z "$tape" ] || [ ! -f "$wrapped" ]
	then
		exit 0
	fi
	if printf '%s\n' "$tape" | ecryptfs-unwrap-passphrase "$wrapped" - > /dev/null 2>&1
	then
		exit 0
	fi
	# Seulement à l'écran de connexion (root) : pas au déverrouillage, lancé avec les droits de l'utilisateur
	# EN: only on the login screen (root): not at screen unlock, run with the user's rights
	if [ "`id -u`" -ne 0 ]
	then
		exit 0
	fi
fi

# Source
if [ ! -e /cerebro_cli/cli/cerebro-config ]
then
	echo 'ERROR : File : /cerebro_cli/cli/cerebro-config not existe or no access'
else
	source /cerebro_cli/cli/cerebro-config
fi

# Vars
umask 077
policy_name='password-management'
policy_tmp="/cerebro_cli/tmp/password"
policy_lock=$policy_tmp/lock
if  [ ${#user} -eq 0 ]
then
	user=$USER
fi
url="$cerebro_server_url/visu/mdpok/$user"
filetmp="$policy_tmp/password-$user-tmp.cfg"
wrapped="/home/.ecryptfs/$user/.ecryptfs/wrapped-passphrase"
# Clé du poste (mots de passe chiffrés, retours signés) / Computer key (encrypted passwords, signed feedback)
if [ -e "$policy_installer/password-management/password-key.sh" ]
then
	source "$policy_installer/password-management/password-key.sh"
fi
echo "$policy_name::$user;$computer_name;$visulogin;$cerebro_server_url;$cert;$logfile;`date +%Y-%m-%d" at "%Hh%M`"

# Functions

# Ligne PWD de la configuration : extraite par cutter_user (ouverture de session), sinon lue dans le cache
# (après un échec de connexion). Seule la ligne commençant par « PWD%#% » compte (pas AUTOPWD).
# EN: PWD line: extracted by cutter_user (session), otherwise read from the cache (after a failed login).
ligne_pwd(){
	local f
	for f in "$filetmp" "$policy_folder_tmp/$user-tmp.cfg" "$policy_folder_tmp/$user.cfg"
	do
		if [ -s "$f" ] && grep -q '^PWD%#%' "$f"
		then
			grep '^PWD%#%' "$f" | tail -n 1
			return 0
		fi
	done
	return 1
}

ecryptfs_present(){
	[ -f "$wrapped" ]
}

compte_local(){
	grep -q "^${user}:" /etc/passwd
}

# Le mot de passe $1 déverrouille-t-il la phrase ecryptfs ? / Does password $1 unwrap the ecryptfs passphrase?
deverrouille(){
	printf '%s\n' "$1" | ecryptfs-unwrap-passphrase "$wrapped" - > /dev/null 2>&1
}

# Retour à Cerebro (raison : code court, voir MotDePasseChangement::RAISONS_POSTE)
# EN: feedback to Cerebro (reason: short code)
# Signé avec la clé du poste quand Cerebro l'a acceptée (« mdpok|login|poste|etat|raison|horodatage »)
# EN: signed with the computer key once Cerebro accepted it
retour(){
	local etat="ok" raison_retour="" signature=""
	if [ "$1" != "ok" ]
	then
		etat="echec"
		raison_retour="$1"
		log "ERROR $policy_name" 1 "Password change not applied for $user : $1"
	fi
	local ts=`date +%s`
	if type cle_poste_active > /dev/null 2>&1 && cle_poste_active
	then
		signature="&ts=$ts&sig=`cle_poste_signer "mdpok|$user|$computer_name|$etat|$raison_retour|$ts"`"
	fi
	cerebro_wget -O /dev/null "$url?poste=$computer_name&etat=$etat&raison=$raison_retour$signature"
}

# Application du changement : 0 si fait (ou rien à faire), sinon 1 et code de raison dans $raison
# (pas sur la sortie : log y écrit aussi) / EN: applies the change: 0 when done, otherwise 1 and $raison set
# Ré-emballage ecryptfs de $1 (ancien) vers $2 (nouveau), vérifié / ecryptfs rewrap from $1 to $2, checked
appliquer_ecryptfs(){
	local ancien="$1" nouveau="$2"
	raison=""
	if deverrouille "$nouveau"
	then
		log "$policy_name" $debug_var "ecryptfs already wrapped with the new password for $user"
	elif deverrouille "$ancien"
	then
		# Code de sortie non fiable (0 même sur erreur d'usage) : résultat vérifié en déverrouillant
		# EN: exit code not reliable (0 even on usage error): result checked by unwrapping
		printf '%s\n%s\n' "$ancien" "$nouveau" | ecryptfs-rewrap-passphrase "$wrapped" - > /dev/null 2>&1
		if deverrouille "$nouveau"
		then
			chown "$user": "$wrapped"
			log "$policy_name" $debug_var "ecryptfs passphrase rewrapped for $user"
		else
			raison="ecryptfs_reemballage"
			return 1
		fi
	else
		raison="ecryptfs_ancien_refuse"
		return 1
	fi
	return 0
}

appliquer(){
	local nouveau="$1" ancien="$2"
	raison=""
	if ecryptfs_present
	then
		appliquer_ecryptfs "$ancien" "$nouveau" || return 1
	fi
	if compte_local
	then
		if printf '%s:%s\n' "$user" "$nouveau" | chpasswd
		then
			log "$policy_name" $debug_var "Local account password changed for $user"
		else
			raison="chpasswd"
			return 1
		fi
	elif ! ecryptfs_present
	then
		log "$policy_name" $debug_var "Directory account without ecryptfs: nothing to change on this computer for $user"
	fi
	return 0
}

# Script
if [ ! -e $policy_tmp ]
then
	mkdir -p $policy_tmp
fi
if [ ! -e $policy_lock ]
then
	touch $policy_lock
	log "Start +`whoami`+ $declenchement" $debug_var $policy_name
	# Clé envoyée à Cerebro (ouverture de session seulement : pas d'attente réseau à l'écran de connexion)
	# EN: key sent to Cerebro (session only: no network wait on the login screen)
	if [ "$declenchement" == "session" ] && type cle_poste_envoyer > /dev/null 2>&1
	then
		cle_poste_envoyer
	fi
	# Ligne PAM « avant ecryptfs » absente (ancienne installation, ou common-auth régénéré par pam-auth-update) :
	# installation du module rejouée (idempotente) / PAM line missing: module installation replayed (idempotent)
	if [ "$declenchement" == "session" ] && [ "`id -u`" -eq 0 ] && grep -q '^auth.*pam_ecryptfs.so unwrap' /etc/pam.d/common-auth \
		&& ! grep -q 'password-before-ecryptfs' /etc/pam.d/common-auth
	then
		log "$policy_name" 1 "PAM line before pam_ecryptfs missing: replaying install-password.sh"
		/bin/bash $policy_installer/$policy_name/install-password.sh > /dev/null 2>&1
	fi
	if [ "$declenchement" == "avant_ecryptfs" ]
	then
		# Configuration à jour demandée à Cerebro (la copie locale date de la session précédente), délai court
		# EN: up-to-date configuration asked to Cerebro (the local copy dates from the previous session), short delay
		ligne="`cerebro_wget -q -O - --timeout=8 --tries=1 "$url_user_conf" 2>/dev/null | grep '^PWD%#%' | tail -n 1`"
	else
		ligne="`ligne_pwd`"
	fi
	removing $filetmp
	if [ -n "$ligne" ] && [ "`echo "$ligne" | awk -F '%#%' '{ print $3 }'`" == "1" ]
	then
		showtitle "admin-$policy_name"
		nouveau="`echo "$ligne" | awk -F '%#%' '{ print $4 }'`"
		ancien="`echo "$ligne" | awk -F '%#%' '{ print $5 }'`"
		ligne=""
		# Mots de passe chiffrés pour ce poste : demandés à Cerebro et déchiffrés en mémoire
		# EN: passwords encrypted for this computer: asked to Cerebro and decrypted in memory
		echec_chiffre=""
		if [ "$nouveau" == "CHIFFRE" ]
		then
			nouveau=""
			ancien=""
			if type cle_poste_active > /dev/null 2>&1 && cle_poste_active
			then
				clair="`cle_poste_dechiffrer_mdp "$user"`"
				if [ "`echo "$clair" | sed -n 2p`" == "$user" ] && [ "`echo "$clair" | sed -n 1p`" -ge "`date +%s`" ] 2>/dev/null
				then
					nouveau="`echo "$clair" | sed -n 3p`"
					ancien="`echo "$clair" | sed -n 4p`"
				else
					echec_chiffre="dechiffrement"
				fi
				clair=""
			else
				echec_chiffre="cle_absente"
			fi
		fi
		if ! access_list_ready
		then
			log "ERROR $policy_name" $debug_var "Access list not available, nothing changed for $user"
		elif [ `grep -c -- "$user" $users_acces_conf_file` -ne 1 ]
		then
			retour "acces_refuse"
		elif [ -n "$echec_chiffre" ]
		then
			retour "$echec_chiffre"
		elif [ -z "$nouveau" ] || [ -z "$ancien" ] || [ "$nouveau" == "0" ]
		then
			retour "mots_de_passe_vides"
		elif [ "$declenchement" == "avant_ecryptfs" ]
		then
			# Clé ré-emballée de l'ancien vers le mot de passe tapé (accepté par l'annuaire), avant pam_ecryptfs ;
			# compte local : son mot de passe est déjà celui tapé (pam_unix l'a accepté), rien d'autre à faire
			# EN: key rewrapped from the old password to the typed one (accepted by the directory), before pam_ecryptfs
			log "$policy_name" $debug_var "Rewrapping ecryptfs before pam_ecryptfs for $user"
			if [ "$tape" != "$nouveau" ]
			then
				log "$policy_name" $debug_var "Typed password differs from the one in Cerebro: the typed (accepted) one is used for $user"
			fi
			if appliquer_ecryptfs "$ancien" "$tape"
			then
				retour "ok"
			else
				retour "$raison"
			fi
		else
			log "$policy_name" $debug_var "Setup new password for $user"
			if appliquer "$nouveau" "$ancien"
			then
				retour "ok"
				# Après un échec de connexion : écran de connexion relancé pour se reconnecter avec le nouveau
				# EN: after a failed login: login screen restarted to log in again with the new password
				if [ "$declenchement" == "echec" ]
				then
					service sddm restart &
				fi
			else
				retour "$raison"
			fi
		fi
		nouveau=""
		ancien=""
		log "End" $debug_var "admin-$policy_name"
	fi
	log "End" $debug_var $policy_name
fi
removing $filetmp
removing $policy_lock
exit 0
