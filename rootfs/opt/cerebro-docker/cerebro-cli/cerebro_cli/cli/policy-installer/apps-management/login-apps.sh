#!/bin/bash
# Source
if [ ! -e /cerebro_cli/cli/cerebro-config ]
then
	echo 'ERROR : File : /cerebro_cli/cli/cerebro-config not existe or no access'
else
	source /cerebro_cli/cli/cerebro-config
fi

# Vars
policy_name='apps-management_login-apps'
policy_tmp="/cerebro_cli/tmp/apps"
url="$cerebro_server_url\/visu"
main_file="$policy_tmp/apps-$user.cfg"

user=`who | grep tty1 | awk '{ print $1 }'`

# Function

# Script

sleep 7
log "Start" $debug_var "$policy_name"
if  [ -e $policy_folder_tmp/late/start_late ]
then
	log "Start" $debug_var "Waiting : $sleeping_run_late s !!"
	sleep $sleeping_run_late
	sudo $cerebro_cli_folder/cli/policy-run-late.sh $user
	log "-" $debug_var "After policy-run-late"
	sleep 15
	log "-" $debug_var "Installing apps : start - 01"
	log "Installing apps : start - 01"
	sudo $cerebro_cli_folder/bin/user_app_manage $user
	log "-" $debug_var "Installing apps : done - 01"
	if [ -e $policy_folder_tmp/late/start_late ]
	then
		rm $policy_folder_tmp/late/start_late
	fi
else
	log "-" $debug_var "Installing apps : start - 02"
	sudo $cerebro_cli_folder/bin/user_app_manage $user
	log "-" $debug_var "Installing apps : done - 02"
fi
log "End" $debug_var "$policy_name"
