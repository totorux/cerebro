#!/bin/bash
# Source
if [ ! -e /cerebro_cli/cli/cerebro-config ]
then
	echo 'ERROR : File : /cerebro_cli/cli/cerebro-config not existe or no access'
else
	source /cerebro_cli/cli/cerebro-config
fi

# Vars
policy_name='openvpn-management'
policy_tmp="/cerebro_cli/tmp/openvpn"
url="$cerebro_server_url\/visu"
file="$policy_tmp/openvpn-$user.cfg"
echo "$policy_name::$user;$computer_name;$visulogin;$cerebro_server_url;$cert;$logfile;`date +%Y-%m-%d" at "%Hh%M`"

# Function

# Script

log "Start `date +%Y-%m-%d" at "%Hh%M`" $debug_var "install-$policy_name"

if [ `dpkg -l | grep openvpn | wc -l` -gt 0 ]
then
	showtitle "install-$policy_name"

	if [ ! -L $policy_admin/admin-openvpn.sh ]
	then
		ln -s $policy_installer/$policy_name/admin-openvpn.sh $policy_admin/admin-openvpn.sh
	fi

	if [ ! -e $policy_tmp ]
	then
		mkdir -p $policy_tmp
		chmod -R 777 $policy_tmp
	fi
else
	log "ERROR" $debug_var "install-$policy_name : openvpn not installed !!!"
fi

log "End `date +%Y-%m-%d" at "%Hh%M`" $debug_var "install-$policy_name"
