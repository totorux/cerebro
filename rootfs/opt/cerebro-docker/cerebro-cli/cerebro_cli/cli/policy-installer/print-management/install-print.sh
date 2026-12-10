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
ppd_dir="$policy_tmp/ppd"
echo "$policy_name::$user;$computer_name;$visulogin;$cerebro_server_url;$cert;$logfile;`date +%Y-%m-%d" at "%Hh%M`"

# Function

# Script

log "Start `date +%Y-%m-%d" at "%Hh%M`" $debug_var "install-$policy_name"

showtitle "install-$policy_name"

if [ ! -L $policy_admin/admin-print.sh ]
then
	ln -s $policy_installer/$policy_name/admin-print.sh $policy_admin/admin-print.sh
fi

if [ ! -L /usr/bin/cerebro_printer-whitelist ]
then
	ln -s $policy_installer/$policy_name/cerebro-printer-whitelist.sh /usr/bin/cerebro_printer-whitelist
fi

if [ ! -e $ppd_dir ]
then
	mkdir -p $ppd_dir
	chmod -R 777 $ppd_dir
fi
if [ ! -e /usr/share/cups/model ]
then
	mkdir -p /usr/share/cups/model
fi
log "End `date +%Y-%m-%d" at "%Hh%M`" $debug_var "install-$policy_name"
