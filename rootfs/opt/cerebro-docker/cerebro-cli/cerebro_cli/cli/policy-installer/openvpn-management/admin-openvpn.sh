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
policy_name='openvpn-management'
policy_tmp="/cerebro_cli/tmp/openvpn"
policy_lock=$policy_tmp/lock
url="$cerebro_server_url/ovpn"
file="$policy_tmp/openvpn-$user.cfg"
filetmp="$policy_tmp/openvpn-$user-tmp.cfg"
echo "$policy_name::$user;$computer_name;$visulogin;$cerebro_server_url;$cert;$logfile;`date +%Y-%m-%d" at "%Hh%M`"

# Function

down_and_clear() {
	if systemctl is-enabled --quiet "openvpn@$user" 2>/dev/null || systemctl is-active --quiet "openvpn@$user" 2>/dev/null
	then
		systemctl disable --now "openvpn@$user" >/dev/null 2>&1
	fi
	removing "/etc/openvpn/$user.conf"
}

# Script
if [ ! -e $policy_lock ]
then
	touch $policy_lock
	if [ -e $filetmp ]
	then
		log "Start" $debug_var "admin-$policy_name"

		showtitle "admin-$policy_name"
		
		for sub_policy in VPN
		do
			extract_conf $sub_policy "$filetmp" "$policy_tmp/$sub_policy-tmp"
		done
		
		# Cheking OpenVPN deb
		if [ `dpkg -l | grep openvpn | wc -l` -gt 0 ]
		then
			# Cheking user acces
			if ! access_list_ready
			then
				log "ERROR $policy_name" $debug_var "Access list not available, nothing changed for $user"
			elif [ `cat $users_acces_conf_file | grep $user | wc -l` -eq 1 ]
			then
				log "$policy_name" $debug_var "User allowed $user"
				if [ ! -e /etc/openvpn/$user.conf ]
				then
					log "wget -O /etc/openvpn/$user.conf $url/$user.conf" $debug_var $policy_name
					cerebro_wget -O /etc/openvpn/$user.conf $url/$user.conf
					mv $policy_tmp/$sub_policy-tmp $file
				else
					# Update
					if file_compare "$policy_tmp/$sub_policy-tmp" "$file"
					then
						log "$policy_name" $debug_var "Updating VPN file : $user"
						log "wget -O $policy_tmp/$user.conf $url/$user.conf" $debug_var $policy_name
						cerebro_wget -O $policy_tmp/$user.conf $url/$user.conf
						if [ $? -eq 0 ]
						then
							log "$policy_name" $debug_var "VPN file correctly downloaded for user : $user, updating ..."
							mv $policy_tmp/$user.conf /etc/openvpn/$user.conf
							mv $policy_tmp/$sub_policy-tmp $file
						else
							log "$policy_name" $debug_var "VPN file not correctly downloaded for user : $user"
						fi
					fi
				fi
			else
				log "ERROR $policy_name" $debug_var "No access for user $user, removing vpn configuration if present!"
				down_and_clear
			fi
			if [ -e /etc/openvpn/$user.conf ]
			then
				if [ `wc -l /etc/openvpn/$user.conf | awk '{ print $NR }'` -eq 0 ]
				then
					log "ERROR $policy_name" $debug_var "when downloading VPN file for $user, removing vpn configuration if present!"
					down_and_clear
				fi
			fi
		else
			log "ERROR $policy_name" $debug_var "OpenVPN not installed !!" 
		fi
		log "End" $debug_var "admin-$policy_name"
	fi
	# Remove VPN
	if conf_ready "$policy_folder_tmp/$user.cfg" && [ `cat $policy_folder_tmp/$user.cfg | grep VPN | wc -l` -eq 0 ]
	then
		log "Start" $debug_var "admin-$policy_name"
		log "$policy_name" $debug_var "Removing VPN acces to user : $user"
		down_and_clear
		log "End" $debug_var "admin-$policy_name"
	fi
fi
removing $policy_lock
removing $filetmp
