#!/bin/bash
# Source
if [ ! -e /cerebro_cli/cli/cerebro-config ]
then
	echo 'ERROR : File : /cerebro_cli/cli/cerebro-config not existe or no access'
else
	source /cerebro_cli/cli/cerebro-config
fi

# Vars
version_policy=1
policy_name='wireguard-management'
policy_tmp="/cerebro_cli/tmp/wireguard"
url="$cerebro_server_url\/visu"
file="$policy_tmp/wireguard-$user.cfg"
echo "$policy_name::$user;$computer_name;$visulogin;$cerebro_server_url;$cert;$logfile;`date +%Y-%m-%d" at "%Hh%M`"

# Function

# Script

log "Start `date +%Y-%m-%d" at "%Hh%M`" $debug_var "install-$policy_name"

if [ `dpkg -l | grep -E 'wireguard-tools|^ii  wireguard ' | wc -l` -gt 0 ]
then
	showtitle "install-$policy_name"

	if [ ! -L $policy_admin/admin-wireguard.sh ]
	then
		ln -s $policy_installer/$policy_name/admin-wireguard.sh $policy_admin/admin-wireguard.sh
	fi

	if [ ! -e $policy_tmp ]
	then
		mkdir -p $policy_tmp
		chown root:root $policy_tmp
		chmod 700 $policy_tmp
	fi

	if [ ! -e /etc/wireguard ]
	then
		mkdir -p /etc/wireguard
	fi
	chown root:root /etc/wireguard
	chmod 700 /etc/wireguard
else
	log "ERROR" $debug_var "install-$policy_name : wireguard-tools not installed !!!"
fi

log "End `date +%Y-%m-%d" at "%Hh%M`" $debug_var "install-$policy_name"
