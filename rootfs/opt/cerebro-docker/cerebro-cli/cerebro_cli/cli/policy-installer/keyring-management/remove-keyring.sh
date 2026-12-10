#!/bin/bash
# Source
if [ ! -e /cerebro_cli/cli/cerebro-config ]
then
	echo 'ERROR : File : /cerebro_cli/cli/cerebro-config not existe or no access'
else
	source /cerebro_cli/cli/cerebro-config
fi

# Vars
policy_name='keyring-management'
policy_tmp="/cerebro_cli/tmp/keyring"

# Script

log "Start `date +%Y-%m-%d" at "%Hh%M`" $debug_var "remove-$policy_name"
showtitle "remove-$policy_name"

if [ -L $policy_admin/admin-keyring.sh ]
then
	rm $policy_admin/admin-keyring.sh
fi
# Le fichier de confiance HTTPS précédent est remis s'il avait été remplacé par celui de cerebro-keyring
# EN: the previous HTTPS trust file is restored if it had been replaced by the cerebro-keyring one
if [ -s $policy_tmp/cert.previous ] && [ "$cert" == "$keyring_bundle" ]
then
	prev="`cat $policy_tmp/cert.previous`"
	sed -i "s%^cert=.*%cert=\"$prev\"%" /cerebro_cli/cli/cerebro-config
	log "HTTPS trust file restored: $prev" $debug_var "remove-$policy_name"
fi
rm -rf $policy_tmp

log "End `date +%Y-%m-%d" at "%Hh%M`" $debug_var "remove-$policy_name"
