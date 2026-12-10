#!/bin/bash

# Vars

arg="$1"

# cerebro_main_configuration_file="/cerebro_cli/cli/cerebro-config"
source /cerebro_cli/cli/cerebro-config

# Functions

showtitle () {
# Show text in # frame
	cadre=""
	nbd=$((${#1}+4))
	i=0
	while [ $i -lt $nbd ]
	do
		i=$(($i+1))
		cadre="#$cadre"
	done
	echo ""
	echo $cadre
	echo "# $1 #"
	echo $cadre
	echo ""
}

empty(){
	value=$1
	if [ ${#value} -gt 0 ]
	then
		return 1
	else
		return 0
	fi
}

usage(){
	showtitle "Usage :"
	echo "
"
}

show_policy_summary(){
	if [ -e "$policy_folder_tmp/last_policy_status" ]
	then
		cat "$policy_folder_tmp/last_policy_status"
	fi
}

# Script
if [ "$(whoami)" != "root" ]
then
	echo "Merci de d'utiliser sudo !"
	exit 1
else
	select_user
	case $arg in
		-y* | -Y* | -o* | -O* )
			if [ ${#user[@]} -eq 1 ]
			then
				# Check the server BEFORE touching anything: if it does not answer,
				# the configuration of this computer must not change.
				if ! server_reachable_now reload-all-force
				then
					showtitle "Cerebro server unreachable - configuration unchanged"
					exit 1
				fi
				if [ -e $policy_folder_tmp/late/start_late ]
				then
					removing $policy_folder_tmp/late/start_late
				fi
				showtitle "Manual run for $user"
				CEREBRO_MANUAL_RUN=0
				echo "$CEREBRO_MANUAL_RUN" > $policy_folder_tmp/man_run
				# The .cfg files are no longer removed here (they were lost if the
				# download then failed): removing first_run forces a full pass, and
				# download_conf replaces the files only with a valid download.
				removing $cerebro_cli_folder/tmp/first_run/$user
				/bin/bash $cerebro_cli_folder/cli/policy-run.sh $user -man
				showtitle "$user"
				runuser -l $user -c "/cerebro_cli/bin/cerebro_user_policy.sh"
				CEREBRO_MANUAL_RUN=0
				echo "$CEREBRO_MANUAL_RUN" > $policy_folder_tmp/man_run
				showtitle "Configuration Reloaded"
				show_policy_summary
			else
				CEREBRO_MANUAL_RUN=0
				echo "$CEREBRO_MANUAL_RUN" > $policy_folder_tmp/man_run
				showtitle "User note setup !"
				exit 0
			fi
		;;
		*)
			if [ ${#user} -gt 0 ]
			then
				echo "For start for $user, answer y/N ?"
				read ans
				case $ans in
					Y*|y*|O*|o*)
						# Check the server BEFORE touching anything: if it does not answer,
						# the configuration of this computer must not change.
						if ! server_reachable_now reload-all-force
						then
							showtitle "Cerebro server unreachable - configuration unchanged"
							exit 1
						fi
						if [ -e $policy_folder_tmp/late/start_late ]
						then
							removing $policy_folder_tmp/late/start_late
						fi
						showtitle "Manual run for $user"
						CEREBRO_MANUAL_RUN=0
						echo "$CEREBRO_MANUAL_RUN" > $policy_folder_tmp/man_run
						# The .cfg files are no longer removed here (they were lost if the
						# download then failed): removing first_run forces a full pass, and
						# download_conf replaces the files only with a valid download.
						removing $cerebro_cli_folder/tmp/first_run/$user
						/bin/bash $cerebro_cli_folder/cli/policy-run.sh $user -man
						showtitle "$user"
						runuser -l $user -c "/cerebro_cli/bin/cerebro_user_policy.sh"
						CEREBRO_MANUAL_RUN=0
						echo "$CEREBRO_MANUAL_RUN" > $policy_folder_tmp/man_run
						showtitle "Configuration Reloaded"
						show_policy_summary
					;;
					*)
						showtitle "Execution abroad ..."
						exit 1
					;;
				esac
			else
				CEREBRO_MANUAL_RUN=0
				echo "$CEREBRO_MANUAL_RUN" > $policy_folder_tmp/man_run
				showtitle "User note setup !"
				exit 0
			fi
		;;
	esac

fi
