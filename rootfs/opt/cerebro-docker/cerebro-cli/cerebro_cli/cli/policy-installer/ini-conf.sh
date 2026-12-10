#!/bin/bash

while read line
do
	policy=`echo $line | sed 's/-management//g'`
	echo "#!/bin/bash
# Source
if [ ! -e /cerebro_cli/cli/cerebro-config ]
then
	echo 'ERROR : File : /cerebro_cli/cli/cerebro-config not existe or no access'
else
	source /cerebro_cli/cli/cerebro-config
fi

# Vars
policy_name='admin-$line'
policy_tmp=\"/cerebro_cli/cli/cli/tmp/$policy\"
url=\"\$cerebro_server_url\/visu\"
file=\"\$policy_tmp/$policy-.cfg\"
echo \"\$policy_name::\$user;\$computer_name;\$visulogin;\$cerebro_server_url;\$cert;\$logfile;\`date +%Y-%m-%d\" at \"%Hh%M\`\"
log Start \"\$policy_name \`date +%Y-%m-%d\" at \"%Hh%M\`\"

# Function

# Script

log End \"\$policy_name \`date +%Y-%m-%d\" at \"%Hh%M\`\"" > $line/admin-$policy.sh

	echo "#!/bin/bash
# Source
if [ ! -e /cerebro_cli/cli/cerebro-config ]
then
	echo 'ERROR : File : /cerebro_cli/cli/cerebro-config not existe or no access'
else
	source /cerebro_cli/cli/cerebro-config
fi

# Vars
policy_name='install-$line'
policy_tmp=\"/cerebro_cli/cli/cli/tmp/$policy\"
url=\"\$cerebro_server_url\/visu\"
file=\"\$policy_tmp/$policy-.cfg\"
echo \"\$policy_name::\$user;\$computer_name;\$visulogin;\$cerebro_server_url;\$cert;\$logfile;\`date +%Y-%m-%d\" at \"%Hh%M\`\"
log Start \"\$policy_name \`date +%Y-%m-%d\" at \"%Hh%M\`\"

# Function

# Script

if [ ! -e \$policy_admin/admin-$policy.sh ]
then
	ln -s \$policy_installer/admin-$policy.sh \$policy_admin/admin-$policy.sh
fi

if [ ! -e \$policy_tmp ]
then
	mkdir -p \$policy_tmp
	chmod -R 777 \$policy_tmp
fi

log End \"\$policy_name \`date +%Y-%m-%d\" at \"%Hh%M\`\"" > $line/install-$policy.sh



	echo "#!/bin/bash
# Source
if [ ! -e /cerebro_cli/cli/cerebro-config ]
then
	echo 'ERROR : File : /cerebro_cli/cli/cerebro-config not existe or no access'
else
	source /cerebro_cli/cli/cerebro-config
fi

# Vars
policy_name='remove-$line'
policy_tmp=\"/cerebro_cli/cli/cli/tmp/$policy\"
url=\"\$cerebro_server_url\/visu\"
file=\"\$policy_tmp/$policy-.cfg\"
echo \"\$policy_name::\$user;\$computer_name;\$visulogin;\$cerebro_server_url;\$cert;\$logfile;\`date +%Y-%m-%d\" at \"%Hh%M\`\"
log Start \"\$policy_name \`date +%Y-%m-%d\" at \"%Hh%M\`\"

# Function

# Script

if [ -e \$policy_admin/admin-$policy.sh ]
then
	rm \$policy_admin/admin-$policy.sh
fi
if [ -e \$policy_tmp ]
then
	rm -rf \$policy_tmp
fi

log End \"\$policy_name \`date +%Y-%m-%d\" at \"%Hh%M\`\"" > $line/remove-$policy.sh


done <<< `ls -d */ | sed 's/\///g'`
