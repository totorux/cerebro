#!/bin/bash
# Source
if [ ! -e /cerebro_cli/cli/cerebro-config ]
then
	echo 'ERROR : File : /cerebro_cli/cli/cerebro-config not existe or no access'
else
	source /cerebro_cli/cli/cerebro-config
fi

# Vars
policy_name='acces-management'
policy_tmp="/cerebro_cli/tmp/acces"
url="$cerebro_server_url\/visu"
file="$policy_tmp/acces-.cfg"
echo "$policy_name::$user;$computer_name;$visulogin;$cerebro_server_url;$cert;$logfile;`date +%Y-%m-%d" at "%Hh%M`"

# Function

# Script

log "Start `date +%Y-%m-%d" at "%Hh%M`" $debug_var "remove-$policy_name"

showtitle "remove-$policy_name"

if [ -L $policy_admin/admin-acces.sh ]
then
	rm $policy_admin/admin-acces.sh
fi
if [ -L /etc/security/$policy_name ]
then
	rm /etc/security/$policy_name
	sed "%auth    optional        pam_exec.so     /etc/security/$policy_name%d" -i /etc/pam.d/common-auth
fi
if [ ! -e $policy_tmp ]
then
	rm -rf $policy_tmp
fi

log "End `date +%Y-%m-%d" at "%Hh%M`" $debug_var "remove-$policy_name"
