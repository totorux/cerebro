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
cert_tmp_folder="$policy_tmp/cert"
url="$cerebro_server_url\/visu"
file="$policy_tmp/certificate-$computer_name.cfg"
echo "$policy_name::$user;$computer_name;$visulogin;$cerebro_server_url;$cert;$logfile;`date +%Y-%m-%d" at "%Hh%M`"

# Function

# Script

log "Start `date +%Y-%m-%d" at "%Hh%M`" $debug_var "install-$policy_name"

showtitle "install-$policy_name"

if [ ! -L $policy_admin/admin-certificate.sh ]
then
	ln -s $policy_installer/$policy_name/admin-certificate.sh $policy_admin/admin-certificate.sh
fi

if [ ! -L /usr/bin/cerebro_certificate-chrome-management ]
then
	ln -s $policy_installer/$policy_name/cerebro_cli-certificate_chrome_management /usr/bin/cerebro_certificate-chrome-management
fi

if [ ! -e $cert_tmp_folder ]
then
	mkdir -p $cert_tmp_folder
	chmod -R 777 $cert_tmp_folder
fi

log "End `date +%Y-%m-%d" at "%Hh%M`" $debug_var "install-$policy_name"
