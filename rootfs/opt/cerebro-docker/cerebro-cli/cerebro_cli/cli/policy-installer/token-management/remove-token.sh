#!/bin/bash
# Source
if [ ! -e /cerebro_cli/cli/cerebro-config ]
then
	echo 'ERROR : File : /cerebro_cli/cli/cerebro-config not existe or no access'
else
	source /cerebro_cli/cli/cerebro-config
fi

# Vars
policy_name='token-management'
policy_tmp="/cerebro_cli/tmp/token"
url="$cerebro_server_url\/visu"
file="$policy_tmp/token-$user.cfg"
echo "$policy_name::$user;$computer_name;$visulogin;$cerebro_server_url;$cert;$logfile;`date +%Y-%m-%d" at "%Hh%M`"

# Function

# Script

log "Start `date +%Y-%m-%d" at "%Hh%M`" $debug_var "remove-$policy_name"

showtitle "remove-$policy_name"

# Lignes PAM d'abord, lien ensuite : supprimer le lien en laissant « auth required pam_exec.so /etc/security/u2f »
# bloquerait toutes les connexions. EN: PAM lines first, then the link (a dangling pam_exec line blocks every login).
ca=/etc/pam.d/common-auth
pam_ok=1
if [ -e $ca ] && grep -qE 'pam_exec\.so[[:space:]]+/etc/security/u2f|pam_u2f\.so|pam_unix\.so.*success=9' $ca
then
	cp -a $ca $ca.cerebro-token.bkp
	sed -i '\%pam_exec\.so[[:space:]]*/etc/security/u2f%d' $ca
	sed -i '/pam_u2f\.so/d' $ca
	unix_ln=`grep -n 'pam_unix\.so' $ca | grep 'success=9' | head -n 1 | cut -d: -f1`
	if [ -n "$unix_ln" ]
	then
		# Saut = nombre de RÈGLES jusqu'à pam_deny inclus (les commentaires ne comptent pas pour PAM)
		# EN: jump = number of RULES up to pam_deny included (comments do not count for PAM)
		deny_ln=`awk -v s=$unix_ln 'NR>s && /^[[:space:]]*[^#[:space:]]/ { n++; if ($0 ~ /pam_deny\.so/) { print n; exit } }' $ca`
		if [ -n "$deny_ln" ]
		then
			sed -i "${unix_ln}s%.*%auth\t[success=$deny_ln default=ignore]\tpam_unix.so nullok%" $ca
			log "$policy_name" $debug_var "pam_unix restored (success=$deny_ln)"
		else
			cp -a $ca.cerebro-token.bkp $ca
			pam_ok=0
			log "ERROR" $debug_var "remove-$policy_name : no pam_deny after pam_unix, PAM unchanged, manual check needed"
		fi
	fi
fi

if [ $pam_ok -eq 1 ]
then
	if [ -L /etc/security/u2f ] || [ -e /etc/security/u2f ]
	then
		rm -f /etc/security/u2f
	fi
	if [ -e "$policy_tmp" ]
	then
		rm -rf "$policy_tmp"
	fi
fi

log "End `date +%Y-%m-%d" at "%Hh%M`" $debug_var "remove-$policy_name"
