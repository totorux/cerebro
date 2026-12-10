#!/bin/bash
# Source
if [ ! -e /cerebro_cli/cli/cerebro-config ]
then
	echo 'ERROR : File : /cerebro_cli/cli/cerebro-config not existe or no access'
else
	source /cerebro_cli/cli/cerebro-config
fi

# Vars
policy_name='apps-management'
policy_tmp="/cerebro_cli/tmp/apps"
url="$cerebro_server_url\/visu"
main_file="$policy_tmp/apps-$user.cfg"
echo "$policy_name::$user;$computer_name;$visulogin;$cerebro_server_url;$cert;$logfile;`date +%Y-%m-%d" at "%Hh%M`"
apps_script_folder="$policy_tmp/scripts"

# Function

# Script

log "Start `date +%Y-%m-%d" at "%Hh%M`" $debug_var "install-$policy_name"

showtitle "install-$policy_name"

if [ ! -L $policy_admin/admin-apps.sh ]
then
	ln -s $policy_installer/$policy_name/admin-apps.sh $policy_admin/admin-apps.sh
fi
if [ ! -L $cerebro_cli_folder/bin/user_app_manage ]
then
	ln -s $policy_installer/$policy_name/user_app_manage $cerebro_cli_folder/bin/user_app_manage
fi
if [ ! -L $policy_user/login-apps.sh ]
then
	ln -s $policy_installer/$policy_name/login-apps.sh $policy_user/login-apps.sh
fi
if [ ! -e $policy_tmp ]
then
	mkdir -p $policy_tmp
	chmod -R 777 $policy_tmp
fi
if [ ! -e $apps_script_folder ]
then
	mkdir -p $apps_script_folder
fi
if [ `cat /etc/sudoers | grep "$cerebro_cli_folder/bin/user_app_manage" | wc | awk '{ print $1 }'` -eq 0 ]
then
	log "$policy_name" $debug_var "Configuration : sudo - user_app_manage"
	cp /etc/sudoers /tmp/sudoers.new
	cp /etc/sudoers /tmp/sudoers.old
	echo "ALL ALL = NOPASSWD: $cerebro_cli_folder/bin/user_app_manage" >> /tmp/sudoers.new
	visudo -c -f /tmp/sudoers.new
	if [ "$?" -eq "0" ]; then
		cp /tmp/sudoers.new /etc/sudoers
	fi
else
	log "$policy_name" $debug_var "Configuration : sudo - user_app_manage - OK"
fi

log "End `date +%Y-%m-%d" at "%Hh%M`" $debug_var "install-$policy_name"
