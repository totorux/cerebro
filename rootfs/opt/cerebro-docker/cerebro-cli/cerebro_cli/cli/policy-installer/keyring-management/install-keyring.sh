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
policy_name='keyring-management'
policy_tmp="/cerebro_cli/tmp/keyring"

# Script

log "Start `date +%Y-%m-%d" at "%Hh%M`" $debug_var "install-$policy_name"
showtitle "install-$policy_name"

if [ ! -L $policy_admin/admin-keyring.sh ]
then
	ln -s $policy_installer/$policy_name/admin-keyring.sh $policy_admin/admin-keyring.sh
fi
if [ ! -e $policy_tmp ]
then
	mkdir -p $policy_tmp
	chmod 700 $policy_tmp
fi

log "End `date +%Y-%m-%d" at "%Hh%M`" $debug_var "install-$policy_name"
