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
policy_name='share-management'
policy_tmp="/cerebro_cli/tmp/share"
policy_lock=$policy_tmp/lock
url="$cerebro_server_url/visu"
main_file="$policy_tmp/share-$user.cfg"
main_filetmp="$policy_tmp/share-$user-tmp.cfg"
autofs_restart=0
autofs_conf_folder="/etc/auto.master.d"
user_autofs_conf_file="$autofs_conf_folder/$user.autofs"
user_smb_conf_file="$autofs_conf_folder/$user.smb"
user_share_folder="/$translate_server/$user"

echo "$policy_name::$user;$computer_name;$visulogin;$cerebro_server_url;$cert;$logfile;`date +%Y-%m-%d" at "%Hh%M`"

# Function

write_usr_smb () {
	in_file=$1
	out_file=$2
	if [ `wc -l $in_file | awk '{ print $1 }'` -gt 0 ]
	then
		# Fresh private temp file: the old /tmp/share.tmp (777, appended with
		# >>) kept the lines of a previous aborted run, so removed shares
		# stayed in the autofs map and their shortcuts were never cleaned.
		share_tmp=`mktemp $policy_tmp/share-map.XXXXXX`
		while read line
		do
			server=`echo $line | awk -F "%#%" '{ print $4 }'`
			share_name=`echo $line | awk -F "%#%" '{ print $3 }'`
			share_type=`echo $line | awk -F "%#%" '{ print $5 }' | awk '{ print $1 }'`
			share_arg=`echo $line | awk -F "%#%" '{ print $5 }' | awk '{ print $2 }'`
			if [ ${#server} -gt 0 ] && [ ${#share_name} -gt 0 ] && [ ${#share_type} -gt 0 ] && [ ${#share_arg} -gt 0 ]
			then
				log "$policy_name" $debug_var "Setup $share_name"
				echo "$share_name\ $translate_on\ $server -fstype=$share_type,$share_arg ://$server/$share_name" >> $share_tmp
			fi
		done <<< `cat $in_file`
		mv $share_tmp $out_file
		mv $in_file $main_file
		autofs_restart=1
	else
		autofs_restart=0
	fi
}


# Script
if [ ! -e $policy_lock ]
then
	touch $policy_lock
	if [ -e $main_filetmp ]
	then
		log "Start" $debug_var "admin-$policy_name"

		showtitle "admin-$policy_name"
	# 	if [ -e $main_filetmp ]
	# 	then
	# 		rm $main_filetmp
	# 	fi
	# 	for sub_policy in SHARE
	# 	do
	# 		extract_conf $sub_policy "$main_filetmp" "$main_filetmp"
	# 	done
		
		# Cheking user acces
		if ! access_list_ready
		then
			log "ERROR $policy_name" $debug_var "Access list not available, nothing changed for $user"
		elif [ `cat $users_acces_conf_file | grep $user | wc -l` -eq 1 ]
		then
			log "$policy_name" $debug_var "User allowed $user"
			if [ ! -e $autofs_conf_folder ]
			then
				mkdir -p $autofs_conf_folder
				chown -R root: $autofs_conf_folder
			fi
			if [ ! -e $user_share_folder ]
			then
				mkdir -p $user_share_folder
			fi
			if [ ! -e $user_autofs_conf_file ]
			then
				log "$policy_name" $debug_var "Setup autofs for : $user"
				echo "$user_share_folder $user_smb_conf_file --ghost,--timeout=30" > $user_autofs_conf_file
			fi
			if [ ! -e $user_smb_conf_file ]
			then
				# Setup
				log "$policy_name" $debug_var "Setup autofs-smb for : $user"
				write_usr_smb $main_filetmp $user_smb_conf_file
			else
				# Update
				if file_compare "$main_filetmp" "$main_file"
				then
					log "$policy_name" $debug_var "Update autofs-smb for : $user"
					write_usr_smb $main_filetmp $user_smb_conf_file
					# write_usr_smb rewrites the whole map from the new
					# configuration: removed shares are dropped there.
				fi
			fi
			chown $user:root $user_smb_conf_file
			chmod 644 $user_smb_conf_file
		else
			log "$policy_name" $debug_var "No access for user $user, removing SHARE acces to user : $user"
			removing $user_smb_conf_file
			removing $main_file
		fi
		log "End" $debug_var "admin-$policy_name"
	fi

	# Remove All share
	if conf_ready "$policy_folder_tmp/$user.cfg" && [ `cat $policy_folder_tmp/$user.cfg | grep SHARE | wc -l` -eq 0 ] && [ `cat $user_smb_conf_file | wc -l` -gt 0 ]
	then
		log "Start" $debug_var "admin-$policy_name"
		log "$policy_name" $debug_var "Removing all SHARE acces to user : $user"
		removing $user_smb_conf_file
		removing $main_file
		autofs_restart=1
		log "End" $debug_var "admin-$policy_name"
	fi

	# restarting autofs

	if [ $autofs_restart -eq 1 ]
	then
		sleep 1
		service autofs restart
		log "$policy_name" $debug_var "Restarting autofs"
	fi
fi
removing $policy_lock
removing $main_filetmp
