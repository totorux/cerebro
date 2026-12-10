#!/bin/bash

if [ ! -e /cerebro_cli/cli/cerebro-config ]
then
	echo 'ERROR : File : /cerebro_cli/cli/cerebro-config not existe or no access'
else
	source /cerebro_cli/cli/cerebro-config
fi
policy_name="policy-run"

# PAM filter: pam_exec is in the "auth" stack, this script also ran on
# screen unlock, sudo/su with password, polkit...
if pam_service_skipped
then
	log "Skipped for PAM service $PAM_SERVICE" $debug_var $policy_name
	exit 0
fi

# Scripts

log "Start $policy_name `date +%Y-%m-%d" at "%Hh%M`" $debug_var $policy_name
if contains "$local_other_root" "$user"
then
	log "Cerebro not run for local administator" $debug_var $policy_name
else
	chmod 777 $logfile
	if [ ! -e $policy_folder_tmp/first_run ]
	then
		mkdir -p $policy_folder_tmp/first_run
	fi
	if [ ! -e /etc/skel/.config/autostart/cerebro_user_policy.sh.desktop ] && [ ! -e /etc/xdg/autostart/cerebro_user_policy.sh.desktop ]
	then
		log "cerebro-cli.sh not found - running gpo-install.sh" $debug_var $policy_name
		/bin/bash $policy_installer/policy-install.sh
	fi
	case $2 in
		-man*|-MAN*|-Man*)
			showtitle "Manual Running"
			CEREBRO_MANUAL_RUN=1
			echo "$CEREBRO_MANUAL_RUN" > $policy_folder_tmp/man_run
		;;
		*)
			CEREBRO_MANUAL_RUN=0
			echo "$CEREBRO_MANUAL_RUN" > $policy_folder_tmp/man_run
		;;
	esac
	set_net_opts
	# Auto-activation of modules whose prerequisite has just been installed.
	# Placed after mode detection: on manual run, man_run was still 0 when
	# sourced, and the dpkg stamp would have prevented activation.
	activate_modules

	if [ $CEREBRO_MANUAL_RUN -eq 1 ]
	then
		showtitle "Manual Running"
		# echo "For start for $user, answer y/N ?"
		# read ans
		# case $ans in
		# 	Y*|y*|O*|o*)
				showtitle "Starting ..."
				status_reset
				# Server unreachable: nothing may change on this computer
				if ! server_reachable_now $policy_name
				then
					log "Cerebro server unreachable: manual run aborted, configuration unchanged" 1 $policy_name
					echo "FAILED : Cerebro server unreachable - configuration unchanged" > "$policy_status_file"
					CEREBRO_MANUAL_RUN=0
					echo "$CEREBRO_MANUAL_RUN" > $policy_folder_tmp/man_run
					exit 0
				fi
				/bin/bash /etc/security/acces-management
				if [ ! -e $policy_folder_user_tmp/conf_downloaded ]
				then
					log "Checking for configuration update" $debug_var "policy-run"
					download_conf
				else
					user_change=`cat $policy_folder_user_tmp/conf_downloaded | grep user_change | awk '{ print $NF }'`
					pc_change=`cat $policy_folder_user_tmp/conf_downloaded | grep pc_change | awk '{ print $NF }'`
					removing "$policy_folder_user_tmp/conf_downloaded"
				fi
				# First run for this user: force a full pass through the dedicated
				# functions (right arguments, each module run once) instead of the old
				# policy_exec_all. Placed before cutter_* so that the modules' -tmp
				# files are generated. Only with valid configuration files: without
				# them the modules would read "no policy" and remove everything.
				first_run_pending=0
				if [ ! -e $policy_folder_tmp/first_run/$user ] && ! ( conf_ready $policy_folder_tmp/$user.cfg && conf_ready $policy_folder_tmp/$computer_name.cfg )
				then
					log "First run for $user postponed: configuration not available, nothing changed" 1 $policy_name
				elif [ ! -e $policy_folder_tmp/first_run/$user ]
				then
					log "First run for $user : running all policy"  $debug_var $policy_name
					user_change=1
					pc_change=1
					first_run_pending=1
				fi
				if [ $user_change -eq 1 ]
				then
					cutter_user $policy_folder_tmp/$user.cfg
				fi
				if [ $pc_change -eq 1 ]
				then
					cutter_computer $policy_folder_tmp/$computer_name.cfg
				fi
				# Repository on every pass; when pc_change=1,
				# policy_exec_all_computer handles it (avoids running it twice).
				if [ $pc_change -ne 1 ]
				then
					( run_policy admin-keyring.sh "$computer_name"; run_policy admin-repository.sh "$computer_name" ) &
				fi
				if [ $pc_change -eq 1 ]
				then
					policy_exec_all_computer
				fi
				if [ $user_change -eq 1 ]
				then
					policy_exec_all_user
				fi
				if [ $first_run_pending -eq 1 ]
				then
					log "Put $policy_folder_tmp/first_run/$user" $debug_var $policy_name
					touch $policy_folder_tmp/first_run/$user
				fi
				# VPN Case, remove if user not have VPN acces anymore
				# (not needed when user_change=1: policy_exec_all_user just did it)
				if [ `dpkg -l | grep openvpn | wc -l` -gt 0 ] && [ $pc_change -eq 1 ] && [ $user_change -ne 1 ]
				then
					run_policy admin-openvpn.sh "$user" &
				fi
				# Wireguard Case, remove if user not have Wireguard acces anymore
				if [ `dpkg -l | grep -E 'wireguard-tools|^ii  wireguard ' | wc -l` -gt 0 ] && [ $pc_change -eq 1 ] && [ $user_change -ne 1 ]
				then
					run_policy admin-wireguard.sh "$user" &
				fi
				# Manual run: wait for ALL modules started in background, then build
				# the summary shown by cerebro_conf-reload-all-force.sh.
				wait
				status_summary
				if [ -e $policy_folder_tmp/late/start_late ]
				then
					log "Delete $policy_folder_tmp/late/start_late" $debug_var $policy_name
					removing $policy_folder_tmp/late/start_late
				fi
		# 	;;
		# 	*)
		# 		showtitle "Execution abroad ..."
		# 		exit 1
		# 	;;
		# esac
	else
		late_cleanup_stale
		if vpn_up
		then
			log "VPN is UP (OpenVPN or WireGuard)" 1 $policy_name
			echo "$user" > $policy_folder_tmp/late/start_late
			chmod 777 $policy_folder_tmp/late/start_late
			exit 0
		elif contains "$office_ip_16_network" "$ip16" || contains "$office_ip_24_network" "$ip24" || [ ! -e $policy_folder_tmp/first_run/$user ]
		then
			log "DEBUG Office network -$ip16-$ip24-" $debug_var $policy_name
			if [ "$user" != "$local_other_root" ] && [ "$user" != "root" ]
			then
				log "Checking Cerebro status" $debug_var $policy_name
				chk_cerebro $policy_name
				if [ $server_join == 1 ]
				then
					if [ ! -e $policy_folder_user_tmp/conf_downloaded ]
					then
						log "Checking for configuration update" $debug_var "policy-run"
						download_conf
					else
						user_change=`cat $policy_folder_user_tmp/conf_downloaded | grep user_change | awk '{ print $NF }'`
						pc_change=`cat $policy_folder_user_tmp/conf_downloaded | grep pc_change | awk '{ print $NF }'`
						removing "$policy_folder_user_tmp/conf_downloaded"
					fi
					# First run for this user: force a full pass through the dedicated
					# functions (right arguments, each module run once) instead of the old
					# policy_exec_all. Placed before cutter_* so that the modules' -tmp
					# files are generated. Only with valid configuration files: without
					# them the modules would read "no policy" and remove everything.
					first_run_pending=0
					if [ ! -e $policy_folder_tmp/first_run/$user ] && ! ( conf_ready $policy_folder_tmp/$user.cfg && conf_ready $policy_folder_tmp/$computer_name.cfg )
					then
						log "First run for $user postponed: configuration not available, nothing changed" 1 $policy_name
					elif [ ! -e $policy_folder_tmp/first_run/$user ]
					then
						log "First run for $user : running all policy"  $debug_var $policy_name
						user_change=1
						pc_change=1
						first_run_pending=1
					fi
					if [ $user_change -eq 1 ]
					then
						cutter_user $policy_folder_tmp/$user.cfg
					fi
					if [ $pc_change -eq 1 ]
					then
						cutter_computer $policy_folder_tmp/$computer_name.cfg
					fi
					# Repository on every pass; when pc_change=1,
					# policy_exec_all_computer handles it (avoids running it twice).
					if [ $pc_change -ne 1 ]
					then
						( run_policy admin-keyring.sh "$computer_name"; run_policy admin-repository.sh "$computer_name" ) &
					fi
					if [ $pc_change -eq 1 ]
					then
						# In background: does not delay the desktop
						# (certificates, printers, repositories come right after)
						policy_exec_all_computer &
					fi
					if [ $user_change -eq 1 ]
					then
						policy_exec_all_user
					fi
					if [ $first_run_pending -eq 1 ]
					then
						log "Put $policy_folder_tmp/first_run/$user" $debug_var $policy_name
						touch $policy_folder_tmp/first_run/$user
					fi
					# VPN Case, remove if user not have VPN acces anymore
					# (not needed when user_change=1: policy_exec_all_user just did it)
					if [ `dpkg -l | grep openvpn | wc -l` -gt 0 ] && [ $pc_change -eq 1 ] && [ $user_change -ne 1 ]
					then
						run_policy admin-openvpn.sh "$user" &
					fi
					# Wireguard Case, remove if user not have Wireguard acces anymore
					if [ `dpkg -l | grep -E 'wireguard-tools|^ii  wireguard ' | wc -l` -gt 0 ] && [ $pc_change -eq 1 ] && [ $user_change -ne 1 ]
					then
						run_policy admin-wireguard.sh "$user" &
					fi
					if [ -e $policy_folder_tmp/late/start_late ]
					then
						log "Delete $policy_folder_tmp/late/start_late" $debug_var $policy_name
						removing $policy_folder_tmp/late/start_late
					fi
				else
					log "$policy_name" $debug_var "Server unreachable!"
					exit 0
				fi
			fi
			# if [ $CEREBRO_MANUAL_RUN -eq 1 ]
			# then
			# 	su -c /cerebro_cli/bin/cerebro-policy.sh $user
			# fi
		else
			if [ "$user" != "$local_other_root" ] && [ "$user" != "root" ]
			then
				log "Outside office network" 1 $policy_name
				echo "$user" > $policy_folder_tmp/late/start_late
				if [ -e $policy_folder_tmp/late/start_late ]
				then
					log "File $policy_folder_tmp/late/start_late created" $debug_var $policy_name
				else
					log "File $policy_folder_tmp/late/start_late NOT created" $debug_var $policy_name
				fi
				exit 0
			fi
		fi
	fi
fi
CEREBRO_MANUAL_RUN=0
echo "$CEREBRO_MANUAL_RUN" > $policy_folder_tmp/man_run
removing $policy_folder_user_tmp/conf_downloaded
