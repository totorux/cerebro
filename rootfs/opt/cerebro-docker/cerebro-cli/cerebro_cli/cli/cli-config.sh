#!/bin/bash

# Vars

cerebro_main_configuration_file="/cerebro_cli/cli/cerebro-config"

# Function

showtitle () {
# Show text in # frame
	cadre=""
	nbd=$((${#1}+4))
	i=0
	while [ $i -lt $nbd ]
	do
		i=$(($i+1))
		cadre="#$cadre"
	done
	echo ""
	echo $cadre
	echo "# $1 #"
	echo $cadre
	echo ""
}

empty(){
	value=$1
	if [ ${#value} -gt 0 ]
	then
		return 1
	else
		return 0
	fi
}

usage(){
	showtitle "Usage :"
	echo "
	This script is to setup cerebro_cli to work with Cerebro.
	End configuration will be there: $cerebro_main_configuration_file
	You can pass all argument in one time or setup manualy :
	--visulogin
		During Cerebro installation you have setup a user used to get configuration, put here this login

	--visupwd
		During Cerebro installation you have setup a user used to get configuration, put here this password

	--cerebrosrv
		During Cerebro installation you have setup fgdn server name, put here the value

	--cert
		In Cerebro installa a server certificate have been make, it have to be copy on client, and this path to be put here

	--office_ip_16_network
		Depend of your network, you shoud setup here your /16 network for VPN not reaload on this network

	--office_ip_24_network
		Depend of your network, you shoud setup here your /24 network for VPN not reaload on this network
	
	--local_other_root
		Other admin login on computer

	--local_printer
		Software printer setup on computer

	--U2F_mapping_file
		File where u2f key and login are store

	--u2f_domain
		Domain used to setup U2F key on token
	--stable_repo
		Stable repository FQDN
	--testing_repo
		Testing repository FQDN
	--keyring_mode
		auto (default): use cerebro-keyring when Cerebro offers it; off: previous behaviour only
	Password without the command line (not visible in ps): CLI_VISUPWD=... cli-config.sh ...
"
}

# Script

while [ $# -gt 0 ]
do
	case "$1" in
		--visulogin)
			visulogin="$2"
		;;
		--visupwd)
			visupwd="$2"
		;;
		--cerebrosrv)
			cerebrosrv="$2"
		;;
		--cert)
			cert="$2"
		;;
		--office_ip_16_network)
			office_ip_16_network="$2"
		;;
		--office_ip_24_network)
			office_ip_24_network="$2"
		;;
		--local_other_root)
			local_other_root="$2"
		;;
		--local_printer)
			local_printer="$2"
		;;
		--U2F_mapping_file)
			U2F_mapping_file="$2"
		;;
		--u2f_domain)
			u2f_domain="$2"
		;;
		--stable_repo)
			stable_repo="$2"
		;;
		--testing_repo)
			testing_repo="$2"
		;;
		--keyring_mode)
			keyring_mode="$2"
		;;
		--help)
			usage
		;;
		*)
			printf "***************************\n"
			printf "* Error: Invalid argument.*\n"
			printf "***************************\n"
			
			echo "For usage do:
			cli-config.sh --help"
			usage
			exit 1
		;;
	esac
	shift
	shift
done

if empty $visulogin
then
	echo "Please enter read only user :"
	read visulogin
	sed "s%visulogin=.*%visulogin=\"$visulogin\"%g" -i $cerebro_main_configuration_file
else
	echo "Visulogin $visulogin"
	sed "s%visulogin=.*%visulogin=\"$visulogin\"%g" -i $cerebro_main_configuration_file
fi

# Mot de passe transmis par l'environnement (postinst) : absent de la liste des processus
# EN: password passed through the environment (postinst): not in the process list
if empty $visupwd && [ -n "$CLI_VISUPWD" ]
then
	visupwd="$CLI_VISUPWD"
fi
if empty $visupwd
then
	echo "Please enter read only password :"
	read visupwd
	sed "s%visupwd=.*%visupwd=\"$visupwd\"%g" -i $cerebro_main_configuration_file
else
	echo "Visupwd ********"
	sed "s%visupwd=.*%visupwd=\"$visupwd\"%g" -i $cerebro_main_configuration_file
fi

if empty $cerebrosrv
then
	echo "Please enter Cerebro fqdn name"
	read cerebrosrv
	sed "s%cerebrosrv=.*%cerebrosrv=\"$cerebrosrv\"%g" -i $cerebro_main_configuration_file
else
	echo "Cerebrosrv $cerebrosrv"
	sed "s%cerebrosrv=.*%cerebrosrv=\"$cerebrosrv\"%g" -i $cerebro_main_configuration_file
fi

if empty $cert
then
	echo "Please enter certificate path"
	read cert
	sed "s%cert=.*%cert=\"$cert\"%g" -i $cerebro_main_configuration_file
else
	echo "Cert file $cert"
	sed "s%cert=.*%cert=\"$cert\"%g" -i $cerebro_main_configuration_file
fi

if empty $office_ip_16_network
then
	echo "Please enter IP/16 network"
	read office_ip_16_network
	sed "s%office_ip_16_network=.*%office_ip_16_network=\"$office_ip_16_network\"%g" -i $cerebro_main_configuration_file
else
	echo "Office_ip_16_network $office_ip_16_network"
	sed "s%office_ip_16_network=.*%office_ip_16_network=\"$office_ip_16_network\"%g" -i $cerebro_main_configuration_file
fi

if empty $office_ip_24_network
then
	echo "Please enter IP/24 network"
	read office_ip_24_network
	sed "s%office_ip_24_network=.*%office_ip_24_network=\"$office_ip_24_network\"%g" -i $cerebro_main_configuration_file
else
	echo "Office_ip_24_network $office_ip_24_network"
	sed "s%office_ip_24_network=.*%office_ip_24_network=\"$office_ip_24_network\"%g" -i $cerebro_main_configuration_file
fi

if empty $local_other_root
then
	echo "Please enter other admin users"
	read local_other_root
	sed "s%local_other_root=.*%local_other_root=\"$local_other_root\"%g" -i $cerebro_main_configuration_file
else
	echo "Local_other_root $local_other_root"
	sed "s%local_other_root=.*%local_other_root=\"$local_other_root\"%g" -i $cerebro_main_configuration_file
fi

if empty $local_printer
then
	echo "Please enter software printer"
	read local_printer
	sed "s%local_printer=.*%local_printer=\"$local_printer\"%g" -i $cerebro_main_configuration_file
else
	echo "Local_printer $local_printer"
	sed "s%local_printer=.*%local_printer=\"$local_printer\"%g" -i $cerebro_main_configuration_file
fi

if empty $U2F_mapping_file
then
	echo "Please enter U2F_mapping_file"
	read U2F_mapping_file
	sed "s%U2F_mapping_file=.*%U2F_mapping_file=\"$U2F_mapping_file\"%g" -i $cerebro_main_configuration_file
else
	echo "U2F_mapping_file $U2F_mapping_file"
	sed "s%U2F_mapping_file=.*%U2F_mapping_file=\"$U2F_mapping_file\"%g" -i $cerebro_main_configuration_file
fi
if empty $u2f_domain
then
	echo "Please enter u2f_domain"
	read u2f_domain
	sed "s%u2f_domain=.*%u2f_domain=\"$u2f_domain\"%g" -i $cerebro_main_configuration_file
	sed "s%.*pam_u2f.so.*%auth    required        pam_u2f.so      debug appid=pam://$u2f_domain origin=pam://$u2f_domain authfile=$U2F_mapping_file%g" -i /etc/pam.d/common-auth
else
	echo "U2f_domain $u2f_domain"
	sed "s%u2f_domain=.*%u2f_domain=\"$u2f_domain\"%g" -i $cerebro_main_configuration_file
	sed "s%.*pam_u2f.so.*%auth    required        pam_u2f.so      debug appid=pam://$u2f_domain origin=pam://$u2f_domain authfile=$U2F_mapping_file%g" -i /etc/pam.d/common-auth
fi
if empty $stable_repo
then
	echo "Please enter stable_repo"
	read stable_repo
	sed "s%stable_repo=.*%stable_repo=\"$stable_repo\"%g" -i $cerebro_main_configuration_file
else
	echo "stable_repo $stable_repo"
	sed "s%stable_repo=.*%stable_repo=\"$stable_repo\"%g" -i $cerebro_main_configuration_file
fi
if empty $testing_repo
then
	echo "Please enter testing_repo"
	read testing_repo
	sed "s%testing_repo=.*%testing_repo=\"$testing_repo\"%g" -i $cerebro_main_configuration_file
else
	echo "testing_repo $testing_repo"
	sed "s%testing_repo=.*%testing_repo=\"$testing_repo\"%g" -i $cerebro_main_configuration_file
fi
# keyring_mode : facultatif (auto si absent), jamais demandé / optional (auto when absent), never asked
case "$keyring_mode" in
	auto|off) ;;
	*) keyring_mode="auto" ;;
esac
if grep -q "^keyring_mode=" $cerebro_main_configuration_file
then
	sed "s%^keyring_mode=.*%keyring_mode=\"$keyring_mode\"%" -i $cerebro_main_configuration_file
else
	sed "/^testing_repo=/a keyring_mode=\"$keyring_mode\"" -i $cerebro_main_configuration_file
fi
echo "keyring_mode $keyring_mode"

showtitle "visulogin $visulogin - visupwd ******** - cerebrosrv $cerebrosrv - cert $cert - office_ip_16_network $office_ip_16_network - office_ip_24_network $office_ip_24_network - local_other_root $local_other_root - local_printer $local_printer - U2F_mapping_file $U2F_mapping_file - u2f_domain $u2f_domain - stable_repo $stable_repo - testing_repo $testing_repo"



# for cong in `cat $args | awk -F ' --'`
# 
# 
# visulogin="$1"
# visupwd="$2"
# cerebrosrv="$3"
# cert="$4"
# office_ip_16_network="$5"
# office_ip_24_network="$6"
# local_other_root="$7"
# local_printer="$8"
# U2F_mapping_file="$9"
# u2f_domain="$10"

