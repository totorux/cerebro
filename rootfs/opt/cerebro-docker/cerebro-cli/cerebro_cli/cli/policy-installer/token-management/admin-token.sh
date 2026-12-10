#!/bin/bash
# Source
if [ ! -e /cerebro_cli/cli/cerebro-config ]
then
	echo 'ERROR : File : /cerebro_cli/cli/cerebro-config not existe or no access'
else
	source /cerebro_cli/cli/cerebro-config
fi

# Vars
if [ ${#PAM_USER} -gt 0 ]
then
	user=$PAM_USER
else
	user=$1
fi
policy_name='token-management'
policy_tmp="/cerebro_cli/tmp/token"
policy_lock=$policy_tmp/lock
url="$cerebro_server_url/visu"
file="$policy_tmp/token-$user.cfg"
filetmp="$policy_tmp/token-$user-tmp.cfg"
today=`date +%F`
echo "$policy_name::$user;$computer_name;$visulogin;$cerebro_server_url;$cert;$logfile;`date +%Y-%m-%d" at "%Hh%M`"

# Function

remove_token() {
	u2fauth=`echo $1 | awk -F '%#%' '{ print $2 }'`
	log "$policy_name" $debug_var "FAIT CHIER -$u2fauth-${#u2fauth}- removed"
	exp_date=`echo $1 | awk -F "%#%" '{ print $NF }' | sed 's/\//-/g'`
	if [ ${#u2fauth} -gt 0 ]
	then
		sed -i "s%$u2fauth:%%g" $U2F_mapping_file
		log "$policy_name" $debug_var "FAIT CHIER2 -$u2fauth- removed"
		if [ `cat $U2F_mapping_file | grep "$user:" | wc -l` -eq 0 ]
		then
			sed "s%$user%$user:%g" -i $U2F_mapping_file
		fi
		sed "s%::%:%g" -i $U2F_mapping_file
		log "$policy_name" $debug_var "Token $u2fauth removed"
	fi
}

remove_all_token() {
	sed "/$user/d" -i $U2F_mapping_file
	removing $file
	removing $filetmp
}

token_expire(){
	exp_date=$1
	if [ `date -d $exp_date +%s` -gt `date -d $today +%s` ]
	then
		return 0
	else
		return 1
	fi
}

install_token () {
	u2fauth=`echo $1 | awk -F '%#%' '{ print $2 }'`
	exp_date=`echo $1 | awk -F "%#%" '{ print $NF }' | sed 's/\//-/g'`
	if token_expire $exp_date
	then
		if [ `cat $U2F_mapping_file | grep "$user:" | wc -l` -eq 0 ]
		then
			log "$policy_name" $debug_var "Setup Token $u2fauth"
			echo "$user:$u2fauth" >> $U2F_mapping_file
# 			echo -e "\n" >> $U2F_mapping_file
		else
			if [ `cat $U2F_mapping_file | grep $u2fauth | wc -l` -eq 0 ]
			then
				old_line="`cat $U2F_mapping_file | grep $user`"
				log "$policy_name" $debug_var "Install Token $u2fauth - ++$old_line++"
				token_line="$old_line:$u2fauth:"
				log "$policy_name" $debug_var "Install Token $u2fauth - **$token_line**"
				sed "s%$old_line%$token_line%g" -i $U2F_mapping_file
			fi
		fi
	else
		log "$policy_name" $debug_var "Token $u2fauth expired"
		remove_token $1
	fi
}

# Script
if [ ! -e $policy_lock ]
then
	touch $policy_lock
	log "Start" $debug_var "admin-$policy_name `whoami`"
	removing $filetmp
	# if [ -e $U2F_mapping_file ]
	# then
	# 	showtitle "$U2F_mapping_file" >> $logfile
	# 	cat $U2F_mapping_file >> $logfile
	# 	showtitle "$U2F_mapping_file" >> $logfile
	# fi
	if [ -e $policy_folder_user_tmp/conf_downloaded ]
	then
		if [ -e $policy_folder_tmp/$user-tmp.cfg ]
		then
			extract_conf TOKEN "$policy_folder_tmp/$user-tmp.cfg" "$filetmp"
		else
			extract_conf TOKEN "$policy_folder_tmp/$user.cfg" "$filetmp"
		fi
	else
		chk_cerebro $policy_name
		if [ $server_join == 1 ]
		then
			log "$policy_name" $debug_var "Checking for configuration update"
			download_conf
			if [ $user_change -eq 1 ]
			then
				if [ -e $policy_folder_tmp/$user-tmp.cfg ]
				then
					extract_conf TOKEN "$policy_folder_tmp/$user-tmp.cfg" "$filetmp"
				else
					extract_conf TOKEN "$policy_folder_tmp/$user.cfg" "$filetmp"
				fi
			fi
			echo "pc_change $pc_change" >> $policy_folder_user_tmp/conf_downloaded
			echo "user_change $user_change">> $policy_folder_user_tmp/conf_downloaded
			chmod 777 $policy_folder_user_tmp/conf_downloaded
		else
			log "$policy_name" $debug_var "Server unreachable!"
			exit 0
		fi
	fi
	# Tokens are only removed on a real configuration without TOKEN: an
	# empty file (failed download) or a missing one changes nothing.
	if conf_ready $policy_folder_tmp/$user-tmp.cfg
	then
		if [ `cat $policy_folder_tmp/$user-tmp.cfg | grep TOKEN | wc -l` -eq 0 ]
		then
			remove_all_token
		fi
	elif conf_ready $policy_folder_tmp/$user.cfg
	then
		if [ `cat $policy_folder_tmp/$user.cfg | grep TOKEN | wc -l` -eq 0 ]
		then
			remove_all_token
		fi
	fi
	if [ -e $filetmp ]
	then
		log "Start" $debug_var "admin-$policy_name"

		showtitle "admin-$policy_name"
		if [ ! -e $file ] && [ `cat $filetmp | wc -l` -gt 0 ]
		then
			log "$policy_name" $debug_var "Setup token for : $user"
			if [ `wc -l $filetmp | awk '{ print $1 }'` -gt 0 ]
			then
				while read new_token
				do
					install_token "$new_token"
				done <<< `cat $filetmp`
			fi
		else
			if file_compare "$filetmp" "$file"
			then
				log "$policy_name" $debug_var "Update token for : $user"
				while read new_token
				do
					install_token "$new_token"
				done <<< `diff $file $filetmp | grep "> " | sed 's/> //g'`
				log "$policy_name" $debug_var "Removing token for : $user if needed"
				echo "diff $file $filetmp | grep \"< \" | sed 's/< //g'"
				cp $file $file-chk
				cp $filetmp $filetmp-chk
				while read old_token
				do
					remove_token "$old_token"
				done <<< `diff $file $filetmp | grep "< " | sed 's/< //g'`
			fi
		fi
		log "$policy_name" $debug_var "CHK $filetmp : `cat $filetmp`"
		cp $filetmp $file
		log "$policy_name" $debug_var "CHK $file : `cat $file`"
	fi

	# Remove All token

	if [ -e $file ]
	then
		if [ `cat $file | wc -l` -eq 0 ]
		then
				log "Start" $debug_var "admin-$policy_name"
				log "$policy_name" $debug_var "Removing all token acces to user : $user"
				remove_all_token
				removing $file
		fi
	fi

	# token expire checking
	if [ -e $file ]
	then
		while read line
		do
			u2fauth=`echo $line | awk -F '%#%' '{ print $2 }'`
			exp_date=`echo $line | awk -F "%#%" '{ print $NF }' | sed 's/\//-/g'`
			if ! token_expire $exp_date
			then
				log "$policy_name" $debug_var "Token $u2fauth expired"
				remove_token $line
			fi
		done <<< `cat $file`
	fi
	log "End" $debug_var "admin-$policy_name"
	# if [ -e $U2F_mapping_file ]
	# then
	# 	showtitle "$U2F_mapping_file" >> $logfile
	# 	cat $U2F_mapping_file >> $logfile
	# 	showtitle "$U2F_mapping_file" >> $logfile
	# fi
	# removing $filetmp
fi
removing $policy_lock
exit 0
