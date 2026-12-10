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
home_script_folder="$policy_tmp/scripts"

echo "$policy_name::$user;$computer_name;$visulogin;$cerebro_server_url;$cert;$logfile;`date +%Y-%m-%d" at "%Hh%M`"

# Function

# Script

log "Start `date +%Y-%m-%d" at "%Hh%M`" $debug_var "install-$policy_name"

showtitle "install-$policy_name"

if [ ! -L $policy_admin/admin-home.sh ]
then
	ln -s $policy_installer/$policy_name/admin-home.sh $policy_admin/admin-home.sh
fi
if [ ! -L $cerebro_cli_folder/bin/user_home_manage ]
then
	ln -s $policy_installer/$policy_name/user_home_manage $cerebro_cli_folder/bin/user_home_manage
fi
if [ ! -L $policy_user/login-home.sh ]
then
	ln -s $policy_installer/$policy_name/login-home.sh $policy_user/login-home.sh
fi
if [ ! -e $home_script_folder ]
then
	mkdir -p $home_script_folder
fi
if [ ! -e $policy_tmp ]
then
	mkdir -p $policy_tmp
	chmod -R 777 $policy_tmp
fi

log "End `date +%Y-%m-%d" at "%Hh%M`" $debug_var "install-$policy_name"
