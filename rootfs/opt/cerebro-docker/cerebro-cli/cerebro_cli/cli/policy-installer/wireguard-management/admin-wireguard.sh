#!/bin/bash

# Source

if [ ! -e /cerebro_cli/cli/cerebro-config ]
then
	echo 'ERROR : File : /cerebro_cli/cli/cerebro-config not existe or no access'
else
	source /cerebro_cli/cli/cerebro-config
fi

# Vars
user="$1"
policy_name='wireguard-management'
policy_tmp="/cerebro_cli/tmp/wireguard"
policy_lock="$policy_tmp/lock"
url="$cerebro_server_url/ovpn"
file="$policy_tmp/wireguard-$user.cfg"
filetmp="$policy_tmp/wireguard-$user-tmp.cfg"
iface="wg0"
local_conf="/etc/wireguard/$iface.conf"
candidate="$policy_tmp/$iface.conf.candidate"
current_user_marker="$policy_tmp/current_user"
echo "$policy_name::$user;$computer_name;$visulogin;$cerebro_server_url;$cert;$logfile;`date +%Y-%m-%d" at "%Hh%M`"

# Function

down_and_clear() {
	if systemctl is-enabled --quiet "wg-quick@$iface" 2>/dev/null || systemctl is-active --quiet "wg-quick@$iface" 2>/dev/null
	then
		systemctl disable --now "wg-quick@$iface" >/dev/null 2>&1
	fi
	removing "$local_conf"
	removing "$current_user_marker"
}

# Last %#% field of the WGPC line: generation marker set server-side
# (changes each time this user's configuration is regenerated).
last_field() {
	if [ -e "$1" ]
	then
		cat "$1" | awk -F '%#%' '{ print $NF }' | tail -n1
	fi
}

# Apply the downloaded candidate as local configuration and (re)start the tunnel.
# $1 = "start" (first setup) or "restart" (configuration already active)
apply_candidate() {
	chown root:root "$candidate"
	chmod 600 "$candidate"
	mv "$candidate" "$local_conf"
	echo "$user" > "$current_user_marker"
	chmod 600 "$current_user_marker"
	if [ "$1" == "restart" ]
	then
		log "$policy_name" $debug_var "New generation detected, restarting wg0 for $user"
		systemctl restart "wg-quick@$iface" >/dev/null 2>&1
	else
		log "$policy_name" $debug_var "Starting wg0 for $user"
		systemctl enable --now "wg-quick@$iface" >/dev/null 2>&1
	fi
}

# Script
if [ ! -e "$policy_lock" ]
then
	touch "$policy_lock"

	if [ -z "$user" ]
	then
		log "ERROR $policy_name" $debug_var "No user provided"
		removing "$policy_lock"
		exit 1
	fi

	previous_user=""
	if [ -e "$current_user_marker" ]
	then
		previous_user=`cat "$current_user_marker"`
	fi

	# User change on this computer: bring down the previous user's tunnel
	# and invalidate its local state before handling the new one, to start
	# clean (the previous user's generation marker is irrelevant for the
	# new one).
	if [ -n "$previous_user" ] && [ "$previous_user" != "$user" ]
	then
		log "$policy_name" $debug_var "User change on wg0 : $previous_user -> $user"
		down_and_clear
		removing "$policy_tmp/wireguard-$previous_user.cfg"
	fi

	if [ -e "$filetmp" ]
	then
		log "Start" $debug_var "admin-$policy_name"

		showtitle "admin-$policy_name"

		for sub_policy in WGPC
		do
			extract_conf $sub_policy "$filetmp" "$policy_tmp/$sub_policy-tmp"
		done

		# Checking wireguard-tools presence (wg-quick, unit wg-quick@.service)
		if [ `dpkg -l | grep -E 'wireguard-tools|^ii  wireguard ' | wc -l` -gt 0 ]
		then
			# Checking user access (allowed to use WireGuard)
			if ! access_list_ready
			then
				log "ERROR $policy_name" $debug_var "Access list not available, nothing changed for $user"
			elif [ `cat "$users_acces_conf_file" | grep "$user" | wc -l` -eq 1 ]
			then
				log "$policy_name" $debug_var "User allowed $user"

				new_gen=`last_field "$policy_tmp/$sub_policy-tmp"`
				old_gen=`last_field "$file"`

				if [ ! -e "$local_conf" ] || [ "$new_gen" != "$old_gen" ]
				then
					log "$policy_name" $debug_var "Generation marker changed ($old_gen -> $new_gen) or no local conf, downloading for $user"
					removing "$candidate"
					download_file "$candidate" "$url/wgpc_$user.conf"
					if [ -e "$candidate" ]
					then
						if [ ! -e "$local_conf" ]
						then
							apply_candidate "start"
						else
							apply_candidate "restart"
						fi
						mv "$policy_tmp/$sub_policy-tmp" "$file"
					else
						log "ERROR $policy_name" $debug_var "WireGuard conf not downloaded for $user"
					fi
				else
					log "$policy_name" $debug_var "WireGuard conf generation unchanged for $user ($old_gen), nothing to do"
					removing "$policy_tmp/$sub_policy-tmp"
					# Still refresh the user marker, in case it was lost between
					# two runs.
					echo "$user" > "$current_user_marker"
					chmod 600 "$current_user_marker"
				fi
			else
				log "ERROR $policy_name" $debug_var "No access for user $user, removing wireguard configuration if present!"
				down_and_clear
			fi
			if [ -e "$local_conf" ]
			then
				if [ `wc -l < "$local_conf"` -eq 0 ]
				then
					log "ERROR $policy_name" $debug_var "Empty WireGuard conf for $user, removing"
					down_and_clear
				fi
			fi
		else
			log "ERROR $policy_name" $debug_var "wireguard-tools not installed !!"
		fi
		log "End" $debug_var "admin-$policy_name"
	fi

	# Remove WireGuard access if no longer present in the user's policy
	if conf_ready "$policy_folder_tmp/$user.cfg" && [ `cat "$policy_folder_tmp/$user.cfg" | grep WGPC | wc -l` -eq 0 ]
	then
		log "Start" $debug_var "admin-$policy_name"
		log "$policy_name" $debug_var "Removing WireGuard access to user : $user"
		if [ ! -e "$current_user_marker" ] || [ "`cat "$current_user_marker" 2>/dev/null`" == "$user" ]
		then
			down_and_clear
		fi
		removing "$file"
		log "End" $debug_var "admin-$policy_name"
	fi
fi
removing "$policy_lock"
removing "$filetmp"
