#!/bin/bash
progressfile=/tmp/dialogue_progress
progressdone=/tmp/dialogue_progress-done
if [ ${#user} -eq 0 ]
then
	user=`who | grep tty | awk '{ print $1 }'`
fi
# export DBUS_SESSION_BUS_ADDRESS=$(ps -u $utilisateur e | grep -Eo 'dbus-daemon.*ADDRESS=unix:abstract=/tmp/dbus-[A-Za-z0-9]{10}' | tail -c35)
# export DISPLAY=:0
# 
# if [ ${#DBUS_SESSION_BUS_ADDRESS} -eq 0 ]
# then
# 	dbus_session_file=/home/$utilisateur/.dbus/session-bus/$(cat /var/lib/dbus/machine-id)-0
# 	if [ -e "$dbus_session_file" ]; then
# 	. "$dbus_session_file"
# 	export DBUS_SESSION_BUS_ADDRESS DBUS_SESSION_BUS_PID
# 	export DISPLAY=:0
# 	fi
# fi
touch $progressdone
if [ -e $progressfile ]
then
	show_type=`cat $progressfile | awk -F '%#%' '{ print $1 }'`
	msg=`cat $progressfile | awk -F '%#%' '{ print $2 }'`
	case $show_type in
		Progressbar|progressbar)
			i=`cat $progressfile | awk -F '%#%' '{ print $3 }'`
			k=0
			j=0
			ctrl=0
			progress=$(kdialog --progressbar "$msg" $i);
			qdbus $progress showCancelButton false
			while [ $k -le $i ] || [ $ctrl -le 10 ]
			do
				echo "K $k - J $j - I $i"
				if [ $j -eq $k ]
				then
					((k=k+1))
					sleep 1
					echo "$msg - $k - $j"
					qdbus $progress Set "" value $j > /dev/null;
				fi
				if [ ! -e $progressfile ]
				then
					j=$k
				else
					j=`cat $progressfile | awk -F '%#%' '{ print $4 }'`
				fi
				sleep 1
				((ctrl=ctrl+1))
				if [ $k -gt $i ] && [ "`ps aux | grep kdialog | grep "Installation / suppression" | awk '{ print $2 }' | wc | awk '{ print $1 }'`" -ge 1 ]
				then
					if [ -e $progressdone ]
					then
						rm $progressdone
					fi
					kill -9 `ps aux | grep kdialog | grep "Installation / suppression" | awk '{ print $2 }'`
					exit 0
				fi
			done
			qdbus $progress close > /dev/null;
		;;
		*)
			echo "Aide :"
		;;
	esac
else
	echo "File $progressfile not found"
fi
if [ -e $progressdone ]
then
	rm $progressdone
fi
