#!/bin/bash
# Source
if [ ! -e /cerebro_cli/cli/cerebro-config ]
then
	echo 'ERROR : File : /cerebro_cli/cli/cerebro-config not existe or no access'
else
	source /cerebro_cli/cli/cerebro-config
fi

# Vars
policy_name='wireguard-management'
policy_tmp="/cerebro_cli/tmp/wireguard"
url="$cerebro_server_url\/visu"
file="$policy_tmp/wireguard-$user.cfg"
iface="wg0"
echo "$policy_name::$user;$computer_name;$visulogin;$cerebro_server_url;$cert;$logfile;`date +%Y-%m-%d" at "%Hh%M`"

# Function

# Script

log "Start `date +%Y-%m-%d" at "%Hh%M`" $debug_var "remove-$policy_name"

showtitle "remove-$policy_name"

if [ -L $policy_admin/admin-wireguard.sh ]
then
	rm $policy_admin/admin-wireguard.sh
fi

# Bring down and disable the wg0 tunnel if active before cleaning local state.
systemctl disable --now "wg-quick@$iface" >/dev/null 2>&1
removing "/etc/wireguard/$iface.conf"

if [ -e "$policy_tmp" ]
then
	rm -rf "$policy_tmp"
fi

log "End `date +%Y-%m-%d" at "%Hh%M`" $debug_var "remove-$policy_name"
