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
policy_name="admin-apps-management"
policy="APPS"
policy_tmp="/cerebro_cli/tmp/apps"
policy_lock=$policy_tmp/lock
url="$cerebro_server_url/visu"
main_file="$policy_tmp/apps-$user.cfg"
filetmp="$policy_tmp/apps-$user-tmp.cfg"
apps_script_folder="$policy_tmp/scripts"
apps_script_url="https://$cerebrosrv/app"
apps_tmp_inst="$policy_folder_user_tmp/inst-apps.tmp"
apps_tmp_rem="$policy_folder_user_tmp/rem-apps.tmp"
# Paquets à supprimer de la distribution (admin/os/ dans Cerebro), traités par user_app_manage à l'ouverture de session
# EN: packages to remove for the distribution (admin/os/ in Cerebro), handled by user_app_manage at login
debs_tmp_suppr="$policy_folder_user_tmp/suppr-paquets.tmp"
manual_run_stat
echo "$policy_name::$user;$computer_name;$visulogin;$cerebro_server_url;$cert;$logfile;--$CEREBRO_MANUAL_RUN--`date +%Y-%m-%d" at "%Hh%M`"

# Function

install_apps() {
	app=$1
	apps=`echo $app | awk -F "%#%" '{ print $3 }'`
	user=`echo $app | awk -F "%#%" '{ print $2 }'`
	apps_script=`echo $app | awk -F "%#%" '{ print $4 }'`
	download_file "$apps_script_folder/$apps_script" "$apps_script_url/$apps_script"
	if [ -e "$apps_script_folder/$apps_script" ]
	then
		log "$policy_name" $debug_var "App : $apps setup for install"
		chmod +x "$apps_script_folder/$apps_script"
		echo "$app" >> $main_file
		echo "$app" >> $apps_tmp_inst
	else
		log "$policy_name" $debug_var "App : $apps - File : $apps_script_folder/$apps_script not found"
	fi
}

remove_apps() {
	app=$1
	apps=`echo $app | awk -F "%#%" '{ print $3 }'`
	user=`echo $app | awk -F "%#%" '{ print $2 }'`
	apps_script=`echo $app | awk -F "%#%" '{ print $4 }'`
	if [ -e $apps_script_folder/$apps_script ]
	then
		log "$policy_name" $debug_var "App : $apps setup for remove"
		sed -i "/$apps_script/d" $main_file
		echo "$app" >> $apps_tmp_rem
	fi
}

apps_debs_kept() {
	# Paquets installés par les programmes attribués (ligne debs="…" de leur script) : jamais supprimés par la liste
	# EN: packages installed by the assigned programs (debs="…" line of their script): never removed by the list
	local line script
	[ -s "$main_file" ] || return 0
	while read -r line
	do
		script=`echo "$line" | awk -F "%#%" '{ print $4 }'`
		if [ -n "$script" ] && [ -e "$apps_script_folder/$script" ]
		then
			grep "debs=" "$apps_script_folder/$script" | awk -F '"' '{ print $2 }' | tr ' ' '\n'
		fi
	done < "$main_file" | sed '/^$/d' | sort -u
}

prepare_debs_removal() {
	# Liste DEBSREM de la distribution du poste (nom de code) -> paquets réellement installés, hors programmes attribués
	# EN: DEBSREM list of the computer's distribution (codename) -> packages actually installed, assigned programs excluded
	local conf="$policy_folder_tmp/$user.cfg" list pkg kept
	removing "$debs_tmp_suppr"
	conf_ready "$conf" || return 0
	list=`grep "^DEBSREM%#%$os_release%#%" "$conf" | head -1 | awk -F "%#%" '{ print $3 }'`
	[ -n "$list" ] || return 0
	kept=`apps_debs_kept`
	for pkg in $list
	do
		if ! [[ "$pkg" =~ ^[a-z0-9][a-z0-9+.-]+(:[a-z0-9]+)?$ ]]
		then
			log "$policy_name" $debug_var "Packages to remove : invalid name ignored $pkg"
		elif echo "$kept" | grep -qx -- "$pkg"
		then
			log "$policy_name" $debug_var "Packages to remove : $pkg kept (used by an assigned program)"
		elif dpkg-query -W -f='${db:Status-Abbrev}' "$pkg" 2>/dev/null | grep -q '^ii'
		then
			log "$policy_name" $debug_var "Packages to remove : $pkg setup for remove"
			echo "$pkg" >> "$debs_tmp_suppr"
		fi
	done
}

remove_all_apps() {
	if [ `wc -l $main_file | awk '{ print $1 }'` -gt 0 ]
	then
		while read line
		do
			log "$policy_name" $debug_var "App : $line setup for remove from remove_all_apps"
			remove_apps $line
		done <<< `cat $main_file`
	fi
}


# Script
if [ ! -e $policy_lock ]
then
	touch $policy_lock
	# if [ -e $filetmp ]
	# then
		log "Start `date +%Y-%m-%d" at "%Hh%M`" $debug_var "$policy_name"

		showtitle "$policy_name"
		if [ -e $filetmp ]
		then
			cp $filetmp "$policy_tmp/$policy-tmp"
		else
			if [ -e $policy_tmp/$policy-tmp ]
			then
				rm $policy_tmp/$policy-tmp
			fi
			extract_conf $policy "$policy_folder_tmp/$user.cfg" "$policy_tmp/$policy-tmp"
		fi

		# Cheking user acces
		if ! access_list_ready
		then
			log "ERROR $policy_name" $debug_var "Access list not available, nothing changed for $user"
		elif [ `cat $users_acces_conf_file | grep $user | wc -l` -eq 1 ]
		then
			log "$policy_name" $debug_var "User allowed $user"
			if [ ! -e $main_file ] && [ `cat $policy_tmp/$policy-tmp | wc -l` -gt 0 ]
			then
	# 			showtitle Setup
				log "$policy_name" $debug_var "#### Setup apps for : $user"
				if [ `wc -l $policy_tmp/$policy-tmp | awk '{ print $1 }'` -gt 0 ]
				then
					while read new_app
					do
						install_apps $new_app
					done <<< `cat $policy_tmp/$policy-tmp`
				fi
			else
	# 			showtitle Update
				if [ -e "$policy_tmp/$policy-tmp" ] && [ -e "$main_file" ]
				then
					log "$policy_name" $debug_var "#### Update apps for : $user"
					policy_configuration_diff "$main_file" "$policy_tmp/$policy-tmp"
					i=0
					len=${#to_remove[@]}
					while [ $i -lt $len ];
					do
						log "$policy_name" $debug_var "#### remove_apps ${to_remove[$i]}"
						remove_apps "${to_remove[$i]}"
						let i++
					done
					i=0
					len=${#to_add[@]}
					while [ $i -lt $len ];
					do
						log "$policy_name" $debug_var "#### install_apps ${to_add[$i]}"
						install_apps "${to_add[$i]}"
						let i++
					done
				else
					log "$policy_name" $debug_var "#### Update error file not existe : $policy_tmp/$policy-tmp or $main_file"
				fi
			fi
			prepare_debs_removal
		else
			log "$policy_name" $debug_var "User not allowed $user"
		fi

		for files in $apps_tmp_inst $apps_tmp_rem $debs_tmp_suppr
		do
			if [ -e $files ]
			then
				chmod 777 $files
				sed -i '/^$/d' $files
				if [ `wc -l $files | awk '{ print $1 }'` -eq 0 ]
				then
					log "$policy_name" $debug_var "Nothing to do, removing file $files"
					rm $files
				fi
			fi
		done

		if [ $CEREBRO_MANUAL_RUN -eq 1 ]
		then
			log "$policy_name" $debug_var "$cerebro_cli_folder/bin/user_app_manage $user"
			$cerebro_cli_folder/bin/user_app_manage $user
		fi
		log "End `date +%Y-%m-%d" at "%Hh%M`" $debug_var "$policy_name"
	# fi

	# Remove All apps
	if conf_ready "$policy_folder_tmp/$user.cfg" && [ `cat $policy_folder_tmp/$user.cfg | grep APPS | wc -l` -eq 0 ]
	then
		log "Start `date +%Y-%m-%d" at "%Hh%M`" $debug_var "$policy_name"
		log "$policy_name" $debug_var "Removing all APPS acces to user : $user"
		remove_all_apps
		if [ $CEREBRO_MANUAL_RUN -eq 1 ]
		then
			log "$policy_name" $debug_var "$cerebro_cli_folder/bin/user_app_manage $user"
			$cerebro_cli_folder/bin/user_app_manage $user
		fi
		rm $main_file
		log "End `date +%Y-%m-%d" at "%Hh%M`" $debug_var "$policy_name"
	fi
fi
removing $policy_lock
removing $filetmp
