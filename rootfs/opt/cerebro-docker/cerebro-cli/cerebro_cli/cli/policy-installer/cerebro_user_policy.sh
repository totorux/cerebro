#!/bin/bash

##############################################################################
#                                                                            #
# Description : Put configuration in user s home                             #
#                                                                            #
# OS          : Linux                                                        #
# Licence     : GPLv3                                                        #
# Version     : 2                                                            #
# Author      : Schneider Benoit <bschneider CHEZ maestria.fr>               #
#                                                                            #
##############################################################################

# Variable

script_name="cerebro_user_policy"
dossier_script="/cerebro_cli/cli/policy-user"
policy_folder_tmp="/cerebro_cli/tmp"

if [ -e $policy_folder_tmp/late/start_late ]
then
	login=`cat $policy_folder_tmp/late/start_late`
else
	login=$USER
fi

if [ `ls $dossier_script | wc -l` -eq 0 ]
then
	policydb="-"
else
	policydb=`ls $dossier_script/login-* | sed "s%$dossier_script/%%g"`
fi
logfile="/tmp/cerebro-policy-$login"
# Script
echo "Start $script_name : $login : `date` - `whoami`" >> $logfile
if [ ! -e $policy_folder_tmp/late/start_late ] && [ "$policydb" != "-" ]
then
	echo "Normal run $script_name : $login : `date` - `whoami`" >> $logfile
	for policy in $policydb
	do
		echo "$policy : $login : `date` - `whoami`" >> $logfile
		/bin/bash $dossier_script/$policy $login&
	done
else
	echo "Late run $script_name : $login : `date` - `whoami`" >> $logfile
	for policy in $policydb
	do
		echo "$policy : $login : `date` - `whoami`" >> $logfile
		/bin/bash $dossier_script/$policy $login&
	done
fi
# Wait for every login-* to finish: on a manual reload (runuser from
# cerebro_conf-reload-all-force.sh), "Configuration Reloaded" is thus
# only shown once everything is done.
# On a normal login this script is its own autostart process: this wait
# blocks nothing.
wait
echo "End $script_name : $login : `date` - `whoami`" >> $logfile
