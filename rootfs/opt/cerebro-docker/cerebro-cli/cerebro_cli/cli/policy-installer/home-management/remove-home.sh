#!/bin/bash
# Source
if [ ! -e /cerebro_cli/cli/cerebro-config ]
then
	echo 'ERROR : File : /cerebro_cli/cli/cerebro-config not existe or no access'
else
	source /cerebro_cli/cli/cerebro-config
fi

# Vars
policy_name='home-management'
policy_tmp="/cerebro_cli/tmp/home"
url="$cerebro_server_url\/visu"
file="$policy_tmp/home-$user.cfg"
echo "$policy_name::$user;$computer_name;$visulogin;$cerebro_server_url;$cert;$logfile;`date +%Y-%m-%d" at "%Hh%M`"

# Function

# Script

log "Start `date +%Y-%m-%d" at "%Hh%M`" $debug_var "remove-$policy_name"

showtitle "remove-$policy_name"

if [ -L $policy_admin/admin-home.sh ]
then
	rm $policy_admin/admin-home.sh
fi

if [ ! -L $cerebro_cli_folder/bin/user_home_manage ]
then
	rm $cerebro_cli_folder/bin/user_home_manage
fi

if [ ! -L $policy_user/login-home.sh ]
then
	rm $policy_user/login-home.sh
fi

if [ ! -e $policy_tmp ]
then
	rm -rf $policy_tmp
fi

log "End `date +%Y-%m-%d" at "%Hh%M`" $debug_var "remove-$policy_name"
