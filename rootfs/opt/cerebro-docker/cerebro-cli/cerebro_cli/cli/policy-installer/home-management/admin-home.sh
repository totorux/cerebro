#!/bin/bash
# Source
if [ ! -e /cerebro_cli/cli/cerebro-config ]
then
	echo 'ERROR : File : /cerebro_cli/cli/cerebro-config not existe or no access'
else
	source /cerebro_cli/cli/cerebro-config
fi

# Vars
user=$1
policy_name='home-management'
policy_tmp="/cerebro_cli/tmp/home"
policy_lock=$policy_tmp/lock
url="$cerebro_server_url/visu"
file="$policy_tmp/home-$user.cfg"
filetmp="$policy_tmp/home-$user-tmp.cfg"
home_script_url="https://$cerebrosrv/desktop"
home_script_folder="$policy_tmp/scripts"
home_tmp_change="$policy_folder_user_tmp/change-home.tmp"
manual_run_stat
home_update=0

# Function

install_home() {
	line=$1
	rule=`echo $line | awk -F "%#%" '{ print $3 }'`
	script=`echo $line | awk -F "%#%" '{ print $4 }'`
	download_file "$home_script_folder/$script" "$home_script_url/$script"
	if [ -e "$home_script_folder/$script" ]
	then
		if [ -e $file ]
		then
			if [ `cat $file | grep "$line" | wc -l` -eq 0 ]
			then
				chmod +x "$home_script_folder/$script"
				log "$policy_name" $debug_var "Setup $rule to $user"
				/bin/bash "$home_script_folder/$script" inst $user
				echo "$line" >> $file
				home_update=1
			fi
		else
			chmod +x "$home_script_folder/$script"
			log "$policy_name" $debug_var "Setup $rule to $user"
			/bin/bash "$home_script_folder/$script" inst $user
			echo "$line" >> $file
			home_update=1
		fi
	else
		log "$policy_name" $debug_var "$home_file not exist `whoami`"
	fi
}

remove_home() {
	line=$1
	rule=`echo $line | awk -F "%#%" '{ print $3 }'`
	script=`echo $line | awk -F "%#%" '{ print $4 }'`
	if [ -e "$home_script_folder/$script" ] && [ -e $file ] && [ `cat $file | grep "$line" | wc -l` -eq 01 ]
	then
		chmod +x "$home_script_folder/$script"
		log "$policy_name" $debug_var "Removing $rule to $user"
		/bin/bash "$home_script_folder/$script" rem $user
		sed "/$line/d" -i $file
		home_update=1
	else
		log "$policy_name" $debug_var "$home_file not exist `whoami`"
	fi
}

remove_all_home() {
	if [ `wc -l $file | awk '{ print $1 }'` -gt 0 ]
	then
		while read line
		do
			remove_home "$line"
		done <<< `cat $file`
	fi
}


# Script
removing $home_tmp_change
if [ ! -e $policy_lock ]
then
	touch $policy_lock
	if [ -e $filetmp ]
	then
		log "Start" $debug_var "admin-$policy_name"
	log "01 home_update $home_update" $debug_var "admin-$policy_name"
		showtitle "admin-$policy_name"

		if [ -e $policy_tmp/$sub_policy-tmp ]
		then
			rm $policy_tmp/$sub_policy-tmp
		fi
		for sub_policy in DESKCONF
		do
			extract_conf $sub_policy "$filetmp" "$policy_tmp/$sub_policy-tmp"
		done

		# Cheking user acces
		if ! access_list_ready
		then
			log "ERROR $policy_name" $debug_var "Access list not available, nothing changed for $user"
		elif [ `cat $users_acces_conf_file | grep $user | wc -l` -eq 1 ]
		then
	log "02 home_update $home_update" $debug_var "admin-$policy_name"
			log "$policy_name" $debug_var "User allowed $user"
			if [ ! -e $file ] && [ `cat $policy_tmp/$sub_policy-tmp | wc -l` -gt 0 ]
			then
	log "03 home_update $home_update" $debug_var "admin-$policy_name"
				log "$policy_name" $debug_var "Setup home for : $user"
				if [ `wc -l $policy_tmp/$sub_policy-tmp | awk '{ print $1 }'` -gt 0 ]
				then
	log "04 home_update $home_update" $debug_var "admin-$policy_name"
					while read new_home
					do
						install_home "$new_home"
					done <<< `cat $policy_tmp/$sub_policy-tmp`
				fi
			else
	log "05 home_update $home_update" $debug_var "admin-$policy_name"
				if file_compare "$policy_tmp/$sub_policy-tmp" "$file"
				then
	log "06 home_update $home_update" $debug_var "admin-$policy_name"
					log "$policy_name" $debug_var "Update home for : $user"
					echo "diff $file $policy_tmp/$sub_policy-tmp | grep \"> \" | sed 's/> //g'"
					while read new_home
					do
						install_home "$new_home"
					done <<< `diff $file $policy_tmp/$sub_policy-tmp | grep "> " | sed 's/> //g'`
	log "07 home_update $home_update" $debug_var "admin-$policy_name"
					log "$policy_name" $debug_var "Removing home for : $user"
					echo "diff $file $policy_tmp/$sub_policy-tmp | grep \"< \" | sed 's/< //g'"
					while read old_home
					do
						remove_home "$old_home"
					done <<< `diff $file $policy_tmp/$sub_policy-tmp | grep "< " | sed 's/< //g'`
	log "08 home_update $home_update" $debug_var "admin-$policy_name"
				fi
			fi
		fi
		if [ $CEREBRO_MANUAL_RUN -eq 1 ]
		then
			log "$policy_name" $debug_var "$cerebro_cli_folder/bin/user_home_manage $user"
			$cerebro_cli_folder/bin/user_home_manage $user
		fi
		removing $home_tmp_change
	fi

	# Remove All home
	if [ -e $file ] && [ ! -e $filetmp ]
	then
	log "09 home_update $home_update" $debug_var "admin-$policy_name"
		if [ ! -e $filetmp ]
		then
			log "Start" $debug_var "admin-$policy_name"
			log "$policy_name" $debug_var "Removing all home acces to user : $user"
			remove_all_home
			if [ $CEREBRO_MANUAL_RUN -eq 1 ]
			then
				log "$policy_name" $debug_var "$cerebro_cli_folder/bin/user_home_manage $user"
				$cerebro_cli_folder/bin/user_home_manage $user
			fi
			rm $file
		fi
	fi
	log "99 home_update $home_update" $debug_var "admin-$policy_name"
	if [ $home_update -eq 1 ]
	then
		touch $home_tmp_change
		chmod 777 $home_tmp_change
	fi
	log "End" $debug_var "admin-$policy_name"
fi
removing $policy_lock
removing $filetmp
