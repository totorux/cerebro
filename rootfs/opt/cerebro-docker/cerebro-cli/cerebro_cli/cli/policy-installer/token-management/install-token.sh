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
url="$cerebro_server_url/visu"
file="$policy_tmp/token-$user.cfg"
echo "$policy_name::$user;$computer_name;$visulogin;$cerebro_server_url;$cert;$logfile;`date +%Y-%m-%d" at "%Hh%M`"

# Function

# Script

log "Start" $debug_var "install-$policy_name"
if [ `dpkg -l | grep libpam-u2f | wc -l` -eq 1 ]
then
	showtitle "install-$policy_name"

	if [ ! -L /etc/security/u2f ]
	then
		ln -s $policy_installer/$policy_name/admin-token.sh /etc/security/u2f

		if [ ! -e $policy_tmp ]
		then
			mkdir -p $policy_tmp
			chmod -R 777 $policy_tmp
		fi
		touch $U2F_mapping_file
		sed -i "s%pam_mount.so%pam_mount.so\nauth    required        pam_exec.so     /etc/security/u2f\nauth    required        pam_u2f.so      debug appid=pam://$u2f_domain origin=pam://$u2f_domain authfile=$U2F_mapping_file%g" /etc/pam.d/common-auth
	# 	sed -i "s%auth    sufficient      pam_unix.so nullok%auth    \[success=2 default=ignore\]      pam_unix.so nullok_secure%g" /etc/pam.d/common-auth
		sed -i "s%.*pam_unix.so nullok.*%auth    \[success=9 default=ignore\]      pam_unix.so nullok_secure%g" /etc/pam.d/common-auth
	# 	sed -i 's%\[success=2 default=ignore\]%sufficient%g' /etc/pam.d/common-auth
	fi
else
	log "ERROR" $debug_var "install-$policy_name : libpam-u2f not installed !!!"
fi
log "End" $debug_var "install-$policy_name"
