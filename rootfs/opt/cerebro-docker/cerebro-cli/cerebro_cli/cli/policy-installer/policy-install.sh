#!/bin/bash

if [ ! -e /cerebro_cli/cli/cerebro-config ]
then
	echo 'ERROR : File : /cerebro_cli/cli/cerebro-config not existe or no access'
else
	source /cerebro_cli/cli/cerebro-config
fi

# Vars
policy_name='policy_install'
echo "$policy_name::$user;$computer_name;$visulogin;$cerebro_server_url;$cert;$logfile;`date +%Y-%m-%d" at "%Hh%M`"
# Function

# Script

log "Start `date +%Y-%m-%d" at "%Hh%M`" $debug_var $policy_name

# Trying to activate each module
activate_modules
if [ -e $policy_installer/acces-management/install-acces.sh ]
then
	log "acces-management - $policy_installer/acces-management/install-acces.sh - Version: $version" $debug_var $policy_name
	/bin/bash $policy_installer/acces-management/install-acces.sh
fi
if [ ! -e /etc/skel/.cerebro-policy/startup ]
then
	mkdir -p /etc/skel/.cerebro-policy/startup
fi
# if [ ! -e /etc/skel/.config/autostart ]
# then
# 	mkdir -p /etc/skel/.config/autostart
# fi
if [ ! -e /cerebro_cli/bin/cerebro_user_policy.sh ]
then
	ln -s $policy_installer/cerebro_user_policy.sh /cerebro_cli/bin/cerebro_user_policy.sh
fi
if [ ! -e $policy_folder_user_tmp ]
then
	mkdir $policy_folder_user_tmp
	chmod -t $policy_folder_user_tmp
	chmod 777 $policy_folder_user_tmp
fi
if [ ! -e /etc/xdg/autostart/cerebro_user_policy.sh.desktop ]
then
	log "Script skel cerebro_user_policy.sh.desktop" $debug_var $policy_name
	echo "[Desktop Entry]
Exec=/cerebro_cli/bin/cerebro_user_policy.sh
Icon=dialog-scripts
Name=cerebro_user_policy.sh
Path=
Type=Application
X-KDE-autostartScript=true" > /etc/xdg/autostart/cerebro_user_policy.sh.desktop
	chmod +x /etc/xdg/autostart/cerebro_user_policy.sh.desktop
fi
# if [ ! -e /etc/skel/.config/autostart/cerebro_user_policy.sh.desktop ]
# then
# 	log "Script skel cerebro_user_policy.sh.desktop" $debug_var $policy_name
# 	echo "[Desktop Entry]
# Exec=/cerebro_cli/bin/cerebro_user_policy.sh
# Icon=dialog-scripts
# Name=cerebro_user_policy.sh
# Path=
# Type=Application
# X-KDE-autostartScript=true" > /etc/skel/.config/autostart/cerebro_user_policy.sh.desktop
# 	chmod +x /etc/skel/.config/autostart/cerebro_user_policy.sh.desktop
# 	for user in `echo ${users_list[@]}`
# 	do
# 		log "User script : $user cerebro_user_policy.sh" $debug_var $policy_name
# 		cp /etc/skel/.config/autostart/cerebro_user_policy.sh.desktop /home/$user/.config/autostart/cerebro_user_policy.sh.desktop
# 		chown $user: /home/$user/.config/autostart/cerebro_user_policy.sh.desktop
# 		chmod +x /home/$user/.config/autostart/cerebro_user_policy.sh.desktop
# 	done
# fi
if [ `cat /etc/sudoers | grep "policy-run-late.sh" | wc -l` -eq 0 ]
then
	log "$policy_name" $debug_var "Configuration : sudo - policy-run-late : ALL ALL = NOPASSWD: $cerebro_cli_folder/cli/policy-run-late.sh"
	cp /etc/sudoers /tmp/sudoers.new
	cp /etc/sudoers /tmp/sudoers.old
	echo "ALL ALL = NOPASSWD: $cerebro_cli_folder/cli/policy-run-late.sh" >> /tmp/sudoers.new
	visudo -c -f /tmp/sudoers.new
	if [ "$?" -eq "0" ]; then
		cp /tmp/sudoers.new /etc/sudoers
	fi
else
	log "$policy_name" $debug_var "Configuration : sudo - policy-run-late - OK"
fi
if [ ! -e /etc/skel/.cerebro-policy/startup ]
then
	log "Script skel cerebro_user_policy.sh" $debug_var $policy_name
	if [ ! -e /etc/skel/.cerebro-policy/startup ]
	then
		mkdir /etc/skel/.cerebro-policy/startup
	fi
fi
if  [ `cat /etc/pam.d/common-auth | grep policy-run | wc -l` -eq 0 ]
then
	echo "Update pam"
	echo "auth    optional        pam_exec.so     /etc/security/policy-run" >> /etc/pam.d/common-auth
fi
chmod -R 755 $cerebro_cli_folder/cli
chown -R root: $cerebro_cli_folder/cli
log "End `date +%Y-%m-%d" at "%Hh%M`" $debug_var $policy_name
