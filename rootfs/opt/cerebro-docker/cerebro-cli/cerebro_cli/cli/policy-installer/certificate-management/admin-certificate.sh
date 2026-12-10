#!/bin/bash
# Source
if [ ! -e /cerebro_cli/cli/cerebro-config ]
then
	echo 'ERROR : File : /cerebro_cli/cli/cerebro-config not existe or no access'
else
	source /cerebro_cli/cli/cerebro-config
fi

# Vars
policy_name='certificate-management'
policy_tmp="/cerebro_cli/tmp/certificate"
policy_lock=$policy_tmp/lock
cert_tmp_folder="$policy_tmp/cert"
url="$cerebro_server_url\/visu"
cert_url="$cerebro_server_url/cert"
computeur_conf_file="$policy_tmp/certificate-$computer_name.cfg"
temp_computer_conf_file="$policy_tmp/certificate-$computer_name-tmp.cfg"
mozilla_certificate_folder="/usr/lib/mozilla/certificates"
mozilla_json_file="/usr/lib/firefox-esr/distribution/policies.json"
today=`date +%F`
echo "$policy_name::$user;$computer_name;$visulogin;$cerebro_server_url;$cert;$logfile;`date +%Y-%m-%d" at "%Hh%M`"

# Function

to_pem(){
	certificate_name=$1
	certificate_name_no_ext=`echo $certificate_name | awk -F '.' '{ print $NR }'`
	log "to_pem certificate : $certificate_name" $debug_var "admin-$policy_name-$sub_policy"
	openssl x509 -in $cert_tmp_folder/$certificate_name -out $cert_tmp_folder/$certificate_name_no_ext.pem
}

to_p7c(){
	certificate_name=$1
	certificate_name_no_ext=`echo $certificate_name | awk -F '.' '{ print $NR }'`
	log "to_p7c certificate : $certificate_name" $debug_var "admin-$policy_name-$sub_policy"
	openssl x509 -in $cert_tmp_folder/$certificate_name -out $cert_tmp_folder/$certificate_name_no_ext.pem
}

install_for_firefox() {
	certificate_name=$1
	log "install_for_firefox certificate : $certificate_name" $debug_var "admin-$policy_name-$sub_policy - `whoami`"
	if [ ! -e $mozilla_certificate_folder ]
	then
		mkdir -p $mozilla_certificate_folder
	fi
# 	if [ "`file $cert_tmp_folder/$certificate_name | awk '{ print $2 }'`" != "PEM" ]
# 	then
# 		to_pem $certificate_name
# 		certificate_name_no_ext=`echo $certificate_name | awk -F '.' '{ print $NR }'`
# 		certificate_name="$certificate_name_no_ext.pem"
# 	fi
	log "install_for_firefox certificate : $cert_tmp_folder/$certificate_name $mozilla_certificate_folder/$certificate_name" $debug_var "admin-$policy_name-$sub_policy - `whoami`"
	cp $cert_tmp_folder/$certificate_name $mozilla_certificate_folder/$certificate_name
	if [ -e $mozilla_json_file ]
	then
		log "install_for_firefox certificate : file existe $mozilla_json_file" $debug_var "admin-$policy_name-$sub_policy - `whoami`"
		if [ `cat $mozilla_json_file | grep	$certificate_name | wc -l` -eq 0 ]
		then
			log "install_for_firefox certificate : copy cp $mozilla_json_file $policy_tmp/oldfirefox_policies.json" $debug_var "admin-$policy_name-$sub_policy - `whoami`"
			cp $mozilla_json_file $policy_tmp/oldfirefox_policies.json
			if [ `cat $mozilla_json_file | grep "Certificates" | wc -l` -gt 0 ]
			then
				cert_line=`cat $mozilla_json_file | grep Install`
				prev_cert_conf=`echo $cert_line | awk -F '[' '{ print $2 }' | sed 's/]//g'`
				new_cert_conf="$prev_cert_conf, \"$mozilla_certificate_folder/$certificate_name\""
				log "$policy_name" $debug_var "sed \"s%$prev_cert_conf%$new_cert_conf%g\" -i $mozilla_json_file"
				sed "s%$prev_cert_conf%$new_cert_conf%g" -i $mozilla_json_file
			else
				log "$policy_name" $debug_var "sed \"s%  \"policies\": {%  \"policies\": {\n    \"Certificates\": {\n      \"ImportEnterpriseRoots\": true,\n      \"Install\": [\"$mozilla_certificate_folder/$certificate_name\"]\n    },%g\" -i $mozilla_json_file"
				sed "s%  \"policies\": {%  \"policies\": {\n    \"Certificates\": {\n      \"ImportEnterpriseRoots\": true,\n      \"Install\": [\"$mozilla_certificate_folder/$certificate_name\"]\n    },%g" -i $mozilla_json_file
			fi
		fi
	else
		echo "{                                                                                                                                                                                                                                                  
  \"policies\": {
    \"Certificates\": {
      \"ImportEnterpriseRoots\": true,
          
      \"Install\": [\"$mozilla_certificate_folder/$certificate_name\"]
    },
  }
}" >> $mozilla_json_file
	fi
}

remove_for_firefox() {
	certificate_name=$1
	if [ -e $mozilla_json_file ]
	then
		log "remove_for_firefox certificate : $certificate_name" $debug_var "admin-$policy_name-$sub_policy"
		if [ `cat $mozilla_json_file | grep "$certificate_name" | wc -l` -gt 0 ]
		then
			cp $mozilla_json_file $policy_tmp/old_rem-firefox_policies.json
			cert_line=`cat $mozilla_json_file | grep $certificate_name`
# 			prev_cert_conf=`echo $cert_line | awk -F '[' '{ print $2 }' | sed 's/]//g'`
			remove_cert_conf=", \"$mozilla_certificate_folder/$certificate_name\""
			log "$policy_name" $debug_var "sed \"s%$remove_cert_conf%%g\" -i $mozilla_json_file"
			sed "s%$remove_cert_conf%%g" -i $mozilla_json_file
		fi
	fi
	removing $mozilla_certificate_folder/$certificate_name
}

# install_for_chrome() {
# 	certificate_name=$1
# 	log "install_for_chrome certificate : $certificate_name" $debug_var "admin-$policy_name-$sub_policy"
# 	echo "$1"
# }
# 
# remove_for_chrome() {
# 	echo "$1"
# }

certificate_add_new() {
	certificate_name=`echo $1 | awk -F '%#%' '{ print $2 }'`
	certificate_expiration_date=`echo $1 | awk -F '%#%' '{ print $3 }'`
	log "certificate_add_new $1 +$certificate_name+" $debug_var "admin-$policy_name-$sub_policy"
	chk_nb=0
	ret=0
	while [ ! -e "$cert_tmp_folder/$certificate_name" ] && [ $chk_nb -lt 3 ]
	do
		log "downloading certificate $certificate_name" $debug_var "admin-$policy_name-$sub_policy"
		((chk_nb++))
		cerebro_wget -O $cert_tmp_folder/"$certificate_name" $cert_url/"$certificate_name"
		ret="$?"
	done
	if [ $ret -eq 8 ]
	then
		log "certificate $certificate_name not donwloaded - 404" $debug_var "admin-$policy_name-$sub_policy"
	fi
	if [ `wc -c < "$cert_tmp_folder/$certificate_name"` -eq 0 ]
	then
		log "certificate $certificate_name not donwloaded correctly" $debug_var "admin-$policy_name-$sub_policy"
		rm $cert_tmp_folder/$certificate_name
	else
		log "adding certificate : $certificate_name" $debug_var "admin-$policy_name-$sub_policy"
		install_for_firefox $certificate_name
# 		install_for_chrome $certificate_name
	fi
}

certificate_remove() {
	certificate_name=`echo $1 | awk -F '%#%' '{ print $1 }'`
	if [ `cat $computeur_conf_file | grep $certificate_name | wc -l` -eq 0 ]
	then
		log "certificate_remove certificate : $certificate_name" $debug_var "admin-$policy_name-$sub_policy"
		removing "$cert_tmp_folder/$certificate_name"
		remove_for_firefox "$certificate_name"
	fi
}

certificate_remove_all() {
	for line in `ls $cert_tmp_folder`
	do
		certificate_remove "$line"
	done
}

cleanning_expired_certificate() {
	if [ -e $computeur_conf_file ]
	then
		log "cleanning_expired_certificate looking for expired certificate" $debug_var "admin-$policy_name-$sub_policy"
		while read line
		do
			certificate_name=`echo "$line" | awk -F '%#%' '{ print $2 }'`
			certificate_expiration_date=`echo "$line" | awk -F '%#%' '{ print $3 }'`
			if [ `date -d $today +%s` -gt `date -d $certificate_expiration_date +%s` ]
			then
				log "cleanning_expired_certificate $certificate_name" $debug_var "admin-$policy_name-$sub_policy"
				certificate_remove "$certificate_name"
			fi
		done <<< `cat $computeur_conf_file`
	fi
}

# Script
if [ ! -e $policy_lock ]
then
	touch $policy_lock
	if [ -e $temp_computer_conf_file ]
	then
		log "Start" $debug_var "admin-$policy_name"

		showtitle "admin-$policy_name"
		# Manage certificates
		sub_policy="CERT"
		removing $sub_policy_tmp_file
		extract_conf $sub_policy "$temp_computer_conf_file" "$policy_tmp/$sub_policy-tmp"
		sub_policy_tmp_file="$policy_tmp/$sub_policy-tmp"
		sub_policy_file="$policy_tmp/$sub_policy"
		log "$sub_policy chk 00" $debug_var "admin-$policy_name-$sub_policy"
		if [ -e "$sub_policy_tmp_file" ]
		then
		log "$sub_policy chk file $sub_policy_tmp_file exist" $debug_var "admin-$policy_name-$sub_policy"
			if [ `grep $sub_policy $sub_policy_tmp_file | wc -l` -gt 0 ]
			then
				log "$sub_policy $sub_policy_tmp_file have data" $debug_var "admin-$policy_name-$sub_policy"
				if [ ! -e $sub_policy_file ]
				then
					log "Copy $sub_policy_file" $debug_var "admin-$policy_name-$sub_policy"
					cp $sub_policy_tmp_file $sub_policy_file
				fi
				# Moving to actual running config
				mv $computeur_conf_file $computeur_conf_file-old
				mv $sub_policy_file $computeur_conf_file
				if [ -e $computeur_conf_file ] && [ `cat $computeur_conf_file | wc -l` -gt 0 ]
				then
					while read line
					do
						certificate_name=`echo $line | awk -F "%#%" '{ print $2 }'`
						if [ ! -e $cert_tmp_folder/$certificate_name ]
						then
							log "$policy_name" $debug_var "Add new certificate $line"
							certificate_add_new "$line"
						fi
					done <<< `cat $computeur_conf_file`
					for line in `ls $cert_tmp_folder`
					do
						if [ `cat $computeur_conf_file | grep $line | wc -l` -eq 0 ]
						then
							log "$policy_name" $debug_var "Removing certificate $line"
							certificate_remove $line
						fi
					done
				else
					# Removing all certificate
					log "removing all certificate if needed 1" $debug_var "admin-$policy_name-$sub_policy"
					certificate_remove_all
				fi
			else
				# Removing all certificate
				log "removing all certificate if needed 2" $debug_var "admin-$policy_name-$sub_policy"
				certificate_remove_all
			fi
		fi
		cleanning_expired_certificate
		# Cleanning
		cp $sub_policy_tmp_file $sub_policy_tmp_file-back
		removing $sub_policy_tmp_file
		log "End" $debug_var "admin-$policy_name"
	else
		log "Removing all certificate" $debug_var "admin-$policy_name-$sub_policy"
		certificate_remove_all
		mv $computeur_conf_file $computeur_conf_file-old
	fi
fi
removing $policy_lock
removing $temp_computer_conf_file
