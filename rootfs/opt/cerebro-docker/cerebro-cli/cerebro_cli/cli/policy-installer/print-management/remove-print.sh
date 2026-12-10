#!/bin/bash
# Source
if [ ! -e /cerebro_cli/cli/cerebro-config ]
then
	echo 'ERROR : File : /cerebro_cli/cli/cerebro-config not existe or no access'
else
	source /cerebro_cli/cli/cerebro-config
fi

# Vars
policy_name='print-management'
policy_tmp="/cerebro_cli/tmp/print"
url="$cerebro_server_url\/visu"
file="$policy_tmp/print-$computer_name.cfg"
echo "$policy_name::$user;$computer_name;$visulogin;$cerebro_server_url;$cert;$logfile;`date +%Y-%m-%d" at "%Hh%M`"

# Function

# Script

log "Start `date +%Y-%m-%d" at "%Hh%M`" $debug_var "remove-$policy_name"

showtitle "remove-$policy_name"

removing $policy_admin/admin-print.sh
removing /usr/bin/cerebro-printer-whitelist.sh
if [ ! -e $policy_tmp ]
then
	rm -rf $policy_tmp
fi

log "End `date +%Y-%m-%d" at "%Hh%M`" $debug_var "remove-$policy_name"
