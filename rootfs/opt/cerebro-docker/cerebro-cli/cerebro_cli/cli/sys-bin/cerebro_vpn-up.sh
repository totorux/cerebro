#!/bin/bash
# Trigger a Cerebro late run once a VPN (OpenVPN or WireGuard) is
# established after login.
# Usage (root): cerebro_vpn-up [user]
# Without argument: user of the active graphical session.
# Called by maes-vpn-reload when the connection is restored.

late_dir="/cerebro_cli/tmp/late"
late_lock="/cerebro_cli/tmp/late-run.lock"
logfile="/var/log/cerebro-cli.log"

log_vpn_up() {
	echo "`date +%d-%m-%y\" at \"%Hh-%Mm-%Ss` - cerebro_vpn-up : $1" >> $logfile
}

if [ "`whoami`" != "root" ]
then
	echo "cerebro_vpn-up : root required"
	exit 1
fi
[ -d "$late_dir" ] || exit 0

target="$1"
if [ -z "$target" ]
then
	display=":$(ls /tmp/.X11-unix/* 2>/dev/null | sed 's#/tmp/.X11-unix/X##' | head -n 1)"
	target=$(who | grep "($display)" | awk '{print $1}' | head -n 1)
fi
if [ -z "$target" ] || ! id "$target" >/dev/null 2>&1
then
	log_vpn_up "no valid session user, nothing to do"
	exit 0
fi

# Late run already in progress: nothing to do (no double trigger)
if [ -d "$late_lock" ] && kill -0 "`cat $late_lock/pid 2>/dev/null`" 2>/dev/null
then
	log_vpn_up "run late already running, skipped for $target"
	exit 0
fi

log_vpn_up "VPN up, triggering run late for $target"
# Writing the file triggers incron -> policy-run-late.sh
echo "$target" > "$late_dir/start_late"
chmod 644 "$late_dir/start_late"
exit 0
