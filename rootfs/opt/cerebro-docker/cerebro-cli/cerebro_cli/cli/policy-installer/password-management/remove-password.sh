#!/bin/bash
# Source
if [ ! -e /cerebro_cli/cli/cerebro-config ]
then
	echo 'ERROR : File : /cerebro_cli/cli/cerebro-config not existe or no access'
else
	source /cerebro_cli/cli/cerebro-config
fi

# Vars
policy_name='password-management'
policy_tmp="/cerebro_cli/tmp/password"
url="$cerebro_server_url/visu/mdpok/$user"
file="$policy_tmp/password-$user.cfg"
echo "$policy_name::$user;$computer_name;$visulogin;$cerebro_server_url;$cert;$logfile;`date +%Y-%m-%d" at "%Hh%M`"

# Function

# Script

log "Start `date +%Y-%m-%d" at "%Hh%M`" $debug_var "remove-$policy_name"

showtitle "remove-$policy_name"

if [ -L $policy_admin/admin-password.sh ]
then
	rm $policy_admin/admin-password.sh
fi

if [ ! -e $policy_tmp ]
then
	rm -rf $policy_tmp
fi
sed -i "/auth    \[default=ignore\]                pam_exec.so seteuid \/etc\/security\/password-change/d" /etc/pam.d/common-auth
sed -i '/pam_exec.so quiet expose_authtok \/etc\/security\/password-before-ecryptfs/d' /etc/pam.d/common-auth
if [ -L /etc/security/password-before-ecryptfs ]
then
	rm /etc/security/password-before-ecryptfs
fi
if [ -L /etc/security/password-change ]
then
	rm /etc/security/password-change
fi
sed -i "s%auth    [success=2 default=ignore]      pam_sss.so use_first_pass%auth    [success=1 default=ignore]      pam_sss.so use_first_pass%g" /etc/pam.d/common-auth

log "End `date +%Y-%m-%d" at "%Hh%M`" $debug_var "remove-$policy_name"
