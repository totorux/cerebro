#!/bin/bash

source /cerebro_cli/cli/cerebro-config

policy_name="policy-run-late"
late_file="$policy_folder_tmp/late/start_late"

late_update_run(){
	log "Running access policy" 1 $policy_name
	# User passed explicitly: no longer depends on start_late
	/bin/bash /etc/security/acces-management "$user"
	if [ -e $policy_folder_user_tmp/conf_downloaded ]
	then
		user_change=`cat $policy_folder_user_tmp/conf_downloaded | grep user_change | awk '{ print $NF }'`
		pc_change=`cat $policy_folder_user_tmp/conf_downloaded | grep pc_change | awk '{ print $NF }'`
	fi
	[ -n "$user_change" ] || user_change=0
	[ -n "$pc_change" ] || pc_change=0
	if [ $user_change -eq 1 ]
	then
		cutter_user $policy_folder_tmp/$user.cfg
	fi
	if [ $pc_change -eq 1 ]
	then
		cutter_computer $policy_folder_tmp/$computer_name.cfg
	fi
	log "Running remaining policy" 1 $policy_name
	policy_exec_min_user $user
	policy_exec_all_computer
	# VPN modules last: a new configuration may restart the tunnel the
	# rest has just been downloaded through.
	if [ $user_change -eq 1 ]
	then
		run_policy admin-openvpn.sh "$user"
		run_policy admin-wireguard.sh "$user"
	fi
	# Wait for modules started in background by policy_exec_min_user
	wait
	# Run as root: some login-* scripts run "apt install".
	# The target user is read from start_late by cerebro_user_policy.sh
	# (start_late is only removed on exit, by late_cleanup).
	/bin/bash $cerebro_cli_folder/bin/cerebro_user_policy.sh
}

late_cleanup(){
	# Always run on exit (trap): the old version left with "exit 0" before
	# this cleanup, leaving a lock that blocked every following late run,
	# even after reboot.
	if [ -e "$late_file" ] && [ "`cat $late_file 2>/dev/null`" == "$user" ]
	then
		rm -f "$late_file"
	fi
	rm -f $cerebro_cli_folder/tmp/cerebro_statut
	rm -f $policy_folder_user_tmp/conf_downloaded
	rm -rf "$late_lock"
	log "End run late" $debug_var $policy_name
}

# Scripts
chmod 777 $logfile

[ -e "$late_file" ] || exit 0

# start_late lives in a 777 folder: validate its content before running
# anything as root for this user.
if ! [[ "$user" =~ ^[a-zA-Z0-9._-]+$ ]] || ! id "$user" >/dev/null 2>&1
then
	log "Invalid user in start_late : -$user-, ignored" 1 $policy_name
	rm -f "$late_file"
	exit 0
fi
if contains "$local_other_root" "$user" || [ "$user" == "root" ]
then
	rm -f "$late_file"
	exit 0
fi

# Atomic lock, outside the folder watched by incron (a "touch" in late/
# started a second instance). A lock whose process is dead is taken
# over.
if ! mkdir "$late_lock" 2>/dev/null
then
	old_pid=`cat "$late_lock/pid" 2>/dev/null`
	if [ -n "$old_pid" ] && kill -0 "$old_pid" 2>/dev/null
	then
		log "Run late allready running ($old_pid)" $debug_var $policy_name
		exit 0
	fi
	log "Stale late lock removed" 1 $policy_name
	rm -rf "$late_lock"
	mkdir "$late_lock" 2>/dev/null || exit 0
fi
echo "$$" > "$late_lock/pid"
trap late_cleanup EXIT

log "Starting run late for $user (waiting up to $sleeping_run_late s for Cerebro server)" 1 $policy_name
# Instead of blindly waiting 600 s: start as soon as the Cerebro server
# answers (VPN up, back at the office...), checked every 10 s.
k=0
server_join=0
while true
do
	if [ "`fping -t 500 $cerebrosrv 2>/dev/null | awk '{ print $NF }'`" == "alive" ]
	then
		rm -f $cerebro_cli_folder/tmp/cerebro_statut
		chk_cerebro $policy_name
		[ "$server_join" == "1" ] && break
	fi
	k=$((k+10))
	[ $k -ge $sleeping_run_late ] && break
	sleep 10
done

if [ "$server_join" != "1" ]
then
	log "Cerebro unreachable after $sleeping_run_late s, run late aborted (next trigger: VPN up or next login)" 1 $policy_name
	exit 0
fi

if vpn_up
then
	log "Cerebro reachable - VPN is UP" 1 $policy_name
elif contains "$office_ip_16_network" "$ip16" || contains "$office_ip_24_network" "$ip24"
then
	log "Cerebro reachable - office network (session opened outside)" 1 $policy_name
else
	log "Cerebro reachable - out office network" 1 $policy_name
fi
late_update_run
