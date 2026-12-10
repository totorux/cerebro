#!/bin/bash
# Source
if [ ! -e /cerebro_cli/cli/cerebro-config ]
then
	echo 'ERROR : File : /cerebro_cli/cli/cerebro-config not existe or no access'
else
	source /cerebro_cli/cli/cerebro-config
fi

# Vars
policy_name='acces-management'
policy_tmp="/cerebro_cli/tmp/acces"
url="$cerebro_server_url\/visu"
file="$policy_tmp/acces-$computer_name.cfg"
echo "$policy_name::$user;$computer_name;$visulogin;$cerebro_server_url;$cert;$logfile;`date +%Y-%m-%d" at "%Hh%M`"

# Function

# Script

log "Start `date +%Y-%m-%d" at "%Hh%M`" $debug_var "install-$policy_name"

showtitle "install-$policy_name"

if [ ! -L $policy_admin/admin-acces.sh ]
then
	ln -s $policy_installer/$policy_name/admin-acces.sh $policy_admin/admin-acces.sh
fi
if [ ! -L /etc/security/$policy_name ]
then
	ln -s $policy_installer/$policy_name/admin-acces.sh /etc/security/$policy_name
fi
num_line="`grep -n nullok /etc/pam.d/common-auth | awk -F ':' '{ print $1 }'`s"
if [ `cat /etc/pam.d/common-auth | grep $policy_name | wc -l` -eq 0 ]
then
	sed -i "$num_line%^%auth    optional        pam_exec.so     /etc/security/$policy_name\n%" /etc/pam.d/common-auth
fi
if [ ! -e $policy_tmp ]
then
	mkdir -p $policy_tmp
	chmod -R 777 $policy_tmp
fi

log "End `date +%Y-%m-%d" at "%Hh%M`" $debug_var "install-$policy_name"
