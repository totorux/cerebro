#!/bin/bash
# Source
if [ ! -e /cerebro_cli/cli/cerebro-config ]
then
	echo 'ERROR : File : /cerebro_cli/cli/cerebro-config not existe or no access'
else
	source /cerebro_cli/cli/cerebro-config
fi

# Vars
policy_name='repository-management'
policy_tmp="/cerebro_cli/tmp/repository"
url="$cerebro_server_url\/visu"
file="$policy_tmp/repository-$computer_name.cfg"
echo "$policy_name::$user;$computer_name;$visulogin;$cerebro_server_url;$cert;$logfile;`date +%Y-%m-%d" at "%Hh%M`"

# Function

# Script

log "Start `date +%Y-%m-%d" at "%Hh%M`" $debug_var "install-$policy_name"

showtitle "install-$policy_name"

if [ ! -L $policy_admin/admin-repository.sh ]
then
	ln -s $policy_installer/$policy_name/admin-repository.sh $policy_admin/admin-repository.sh
fi

if [ ! -e $policy_tmp ]
then
	mkdir -p $policy_tmp
	chmod -R 777 $policy_tmp
fi

log "End `date +%Y-%m-%d" at "%Hh%M`" $debug_var "install-$policy_name"
