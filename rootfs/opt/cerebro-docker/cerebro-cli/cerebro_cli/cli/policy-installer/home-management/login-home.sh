#!/bin/bash
# Source
if [ ! -e /cerebro_cli/cli/cerebro-config ]
then
	echo 'ERROR : File : /cerebro_cli/cli/cerebro-config not existe or no access'
else
	source /cerebro_cli/cli/cerebro-config
fi

# Vars
policy_name='home-management_login-home'
policy_tmp="/cerebro_cli/tmp/home"
url="$cerebro_server_url\/visu"
file="$policy_tmp/home-$user.cfg"
home_tmp_change="$policy_folder_user_tmp/change-home.tmp"

user=`who | grep tty1 | awk '{ print $1 }'`

# Function

# Script
if [ -e $home_tmp_change ]
then
	sleep 7
	if  [ -e $policy_folder_tmp/late/start_late ]
	then
		log "Start" $debug_var "Waiting : $sleeping_run_late s !!"
		sleep $sleeping_run_late
		sudo $cerebro_cli_folder/cli/policy-run-late.sh $user
		log "-" $debug_var "After policy-run-late"
		sleep 15
		log "-" $debug_var "Installing home : start - 01"
		log "Installing home : start - 01"
		$cerebro_cli_folder/bin/user_home_manage $user
		log "-" $debug_var "Installing home : done - 01"
		if [ -e $policy_folder_tmp/late/start_late ]
		then
			rm $policy_folder_tmp/late/start_late
		fi
	else
		log "-" $debug_var "Installing home : start - 02"
		$cerebro_cli_folder/bin/user_home_manage $user
		log "-" $debug_var "Installing home : done - 02"
	fi
	log "End " $debug_var "$policy_name"
fi
removing $home_tmp_change
