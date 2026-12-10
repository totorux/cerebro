#!/bin/bash
# Source
if [ ! -e /cerebro_cli/cli/cerebro-config ]
then
	echo 'ERROR : File : /cerebro_cli/cli/cerebro-config not existe or no access'
else
	source /cerebro_cli/cli/cerebro-config
fi

# Vars
policy_name='acces-management'
policy_tmp="/cerebro_cli/tmp/acces"
policy_lock=$policy_tmp/lock
url="$cerebro_server_url/visu"
file="$policy_tmp/acces-$computer_name.cfg"
filetmp="$policy_tmp/acces-$computer_name-tmp.cfg"
echo "$policy_name::$user;$computer_name;$visulogin;$cerebro_server_url;$cert;$logfile;`date +%Y-%m-%d" at "%Hh%M`"
if [ -e $policy_folder_tmp/man_run ]
then
	CEREBRO_MANUAL_RUN=`cat $policy_folder_tmp/man_run`
else
	CEREBRO_MANUAL_RUN="0"
fi

# Function

action () {
	if [ -e $filetmp ]
	then
		log "Start `date +%Y-%m-%d" at "%Hh%M`" $debug_var "admin-$policy_name"

		showtitle "admin-$policy_name"

		for sub_policy in SSHKEY LOKED USERS
		do
			extract_conf $sub_policy "$filetmp" "$policy_tmp/$sub_policy-tmp"
		done
			# Manage ssh key "SSHKEY"
				sub_policy="SSHKEY"
				sub_policy_tmp_file="$policy_tmp/$sub_policy-tmp"
				sub_policy_file="$policy_tmp/$sub_policy"
				log "$sub_policy" $debug_var "admin-$policy_name-$sub_policy"
				if [ -e "$sub_policy_tmp_file" ]
				then
					if [ `grep $sub_policy $filetmp | wc -l` -gt 0 ]
					then
						if [ -e "$sub_policy_file" ]
						then
							if sub_policy_config_update "$sub_policy_tmp_file" "$sub_policy_file" $sub_policy
							then
								if [ -e /root/.ssh/authorized_keys ]
								then
									rm /root/.ssh/authorized_keys
								else
									mkdir /root/.ssh
								fi
								while read line
								do
									log "update $sub_policy" $debug_var "admin-$policy_name-$sub_policy" 
									echo $line >> /root/.ssh/authorized_keys
								done <<< `grep $sub_policy $filetmp | sed "s/$sub_policy%#%//g"`
							fi
						else
							mv $sub_policy_tmp_file $sub_policy_file
							if [ -e /root/.ssh/authorized_keys ]
							then
								rm /root/.ssh/authorized_keys
							else
								mkdir /root/.ssh
							fi
							while read line
							do
								log "update $sub_policy" $debug_var "admin-$policy_name-$sub_policy" 
								echo $line >> /root/.ssh/authorized_keys
							done <<< `grep $sub_policy $filetmp | sed "s/$sub_policy%#%//g"`
						fi
						cp $sub_policy_tmp_file $sub_policy_tmp_file-back
						removing $sub_policy_tmp_file
					fi
				fi
			# Manage loked "LOKED"
			
				sub_policy="LOKED"
				sub_policy_tmp_file="$policy_tmp/$sub_policy-tmp"
				sub_policy_file="$policy_tmp/$sub_policy"
				log "$sub_policy" $debug_var "admin-$policy_name-$sub_policy"
				if [ -e "$sub_policy_tmp_file" ]
				then
					if [ `grep $sub_policy $filetmp | wc -l` -gt 0 ]
					then
						if [ -e "$sub_policy_file" ]
						then
							if sub_policy_config_update "$sub_policy_tmp_file" "$sub_policy_file" $sub_policy
							then
								if [ `grep $sub_policy $filetmp | sed "s/$sub_policy%#%//g"` -eq 1 ]
								then
									log "locking computer !!" $debug_var "admin-$policy_name-$sub_policy"
									mv /etc/sssd/sssd.conf $policy_tmp/sssd_backup
									service sssd restart
									service sddm restart
								else
									if [ ! -e /etc/sssd/sssd.conf ]
									then
										log "unlocking computer !!" $debug_var "admin-$policy_name-$sub_policy"
										mv $policy_tmp/sssd_backup /etc/sssd/sssd.conf
										service sssd restart
										service sddm restart
									fi
								fi
							fi
						else
							mv $sub_policy_tmp_file $sub_policy_file
							if [ `grep $sub_policy $filetmp | sed "s/$sub_policy%#%//g"` -eq 1 ]
							then
								log "locking computer !!" $debug_var "admin-$policy_name-$sub_policy"
								mv /etc/sssd/sssd.conf $policy_tmp/sssd_backup
								service sssd restart
								service sddm restart
							else
								if [ ! -e /etc/sssd/sssd.conf ]
								then
									log "unlocking computer !!" $debug_var "admin-$policy_name-$sub_policy"
									mv $policy_tmp/sssd_backup /etc/sssd/sssd.conf
									service sssd restart
									service sddm restart
								fi
							fi
						fi
						removing $sub_policy_tmp_file
					fi
				fi
			# Manage user access "USERS"

				sub_policy="USERS"
				users_list=""
				sssd_conf="/etc/sssd/sssd.conf"
				sub_policy_tmp_file="$policy_tmp/$sub_policy-tmp"
				sub_policy_file="$policy_tmp/$sub_policy"
				log "$sub_policy" $debug_var "admin-$policy_name-$sub_policy"
				if [ -e "$sub_policy_tmp_file" ]
				then
					if [ `grep $sub_policy $filetmp | wc -l` -gt 0 ]
					then
						if [ -e "$sub_policy_file" ]
						then
							if sub_policy_config_update "$sub_policy_tmp_file" "$sub_policy_file" $sub_policy
							then
								if [ -e $sssd_conf ]
								then
									while read line
									do
										log "update $sub_policy" $debug_var "admin-$policy_name - $sub_policy - $line"
										users_list="$users_list$line "
									done <<< `grep $sub_policy $filetmp | sed "s/$sub_policy%#%//g"`
									users_list="`echo $users_list | sed 's/ /, /g'`"
									sed "s%simple_allow_users.*%simple_allow_users = $users_list%" -i $sssd_conf
#									service sssd restart
								else
									log "sssd not configurated !!" 1 "admin-$policy_name-$sub_policy"
								fi
							fi
							mv $sub_policy_tmp_file $sub_policy_file
						else
							mv $sub_policy_tmp_file $sub_policy_file
							if [ -e $sssd_conf ]
							then
								while read line
								do
									log "setup $sub_policy" $debug_var " admin-$policy_name - $sub_policy - $line" 
									users_list="$users_list$line "
								done <<< `grep $sub_policy $filetmp | sed "s/$sub_policy%#%//g"`
								users_list="`echo $users_list | sed 's/ /, /g'`"
								sed "s%simple_allow_users.*%simple_allow_users = $users_list%" -i $sssd_conf
#								service sssd restart
							else
								log "sssd not configurated !!" 1 "admin-$policy_name-$sub_policy"
							fi
						fi
						removing $sub_policy_tmp_file
					fi
				fi
		mv $filetmp $file
		log "End `date +%Y-%m-%d" at "%Hh%M`" $debug_var "admin-$policy_name"
	fi
	removing $filetmp
}

# Script
# PAM filter (screen unlock, sudo, polkit...): see pam_skip_services
if pam_service_skipped
then
	exit 0
fi
# Login: discard a start_late left for another user before it makes the
# script take the "run late" branch below
if [ -n "$PAM_USER" ]
then
	late_cleanup_stale
fi
log "contains $office_ip_16_network $ip16 || contains $office_ip_24_network $ip24 || [ ! -e $policy_folder_tmp/first_run/$user" $debug_var $policy_name
if [ -e $policy_folder_tmp/late/start_late ]
then
	log "Run late access" $debug_var $policy_name
	if [ "$user" != "$local_other_root" ] && [ "$user" != "root" ]
	then
		log "Start" $debug_var "admin-$policy_name - $user"
		chk_cerebro $policy_name
		if [ -e $filetmp ]
		then
			rm $filetmp
		fi
		if [ $server_join == 1 ]
		then
			log "$policy_name" $debug_var "Checking for configuration update"
			download_conf
			echo "pc_change $pc_change" >> $policy_folder_user_tmp/conf_downloaded
			echo "user_change $user_change">> $policy_folder_user_tmp/conf_downloaded
			chmod 777 $policy_folder_user_tmp/conf_downloaded
# 			touch $policy_folder_user_tmp/conf_downloaded
		else
			log "$policy_name" $debug_var "Server unreachable!"
			exit 0
		fi
	fi
elif vpn_up
then
	log "VPN is UP (OpenVPN or WireGuard)" 1 $policy_name
	echo "$user" > $policy_folder_tmp/late/start_late
	chmod 777 $policy_folder_tmp/late/start_late
	exit 0
elif contains "$office_ip_16_network" "$ip16" || contains "$office_ip_24_network" "$ip24" || [ ! -e $policy_folder_tmp/first_run/$user ]
then
	log "DEBUG Office network" $debug_var $policy_name
	if [ "$user" != "$local_other_root" ] && [ "$user" != "root" ]
	then
	log "Start" $debug_var "admin-$policy_name - $user"
	chk_cerebro $policy_name
		if [ -e $filetmp ]
		then
			rm $filetmp
		fi
		if [ $server_join == 1 ]
		then
			log "$policy_name" $debug_var "Checking for configuration update"
			download_conf
			echo "pc_change $pc_change" >> $policy_folder_user_tmp/conf_downloaded
			echo "user_change $user_change">> $policy_folder_user_tmp/conf_downloaded
			chmod 777 $policy_folder_user_tmp/conf_downloaded
# 			touch $policy_folder_user_tmp/conf_downloaded
		else
			log "$policy_name" $debug_var "Server unreachable!"
			exit 0
		fi
	fi
fi
if [ $CEREBRO_MANUAL_RUN -eq 1 ]
then
	download_conf
fi
if [ ! -s $policy_folder_tmp/$computer_name.cfg ]
then
	# Aucune configuration du poste valide (jamais reçue, ou rejetée) : rien n'est appliqué ni écrasé, le
	# fichier d'accès en place reste la référence. EN: no valid computer configuration: nothing applied or overwritten.
	log "No valid configuration for $computer_name: access settings kept" 1 $policy_name
elif [ $CEREBRO_MANUAL_RUN -eq 1 ]
then
	touch $policy_lock
	cat $policy_folder_tmp/$computer_name.cfg | grep -E 'LOKED|USERS|SSHKEY' > $filetmp
	action
elif [ $pc_change -eq 1 ]
then
	if [ ! -e $policy_lock ]
	then
		touch $policy_lock
		cat $policy_folder_tmp/$computer_name.cfg | grep -E 'LOKED|USERS|SSHKEY' > $filetmp
		action
	fi
fi
removing $policy_lock
exit 0
