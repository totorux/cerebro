#!/bin/bash
# Source
if [ ! -e /cerebro_cli/cli/cerebro-config ]
then
	echo 'ERROR : File : /cerebro_cli/cli/cerebro-config not existe or no access'
else
	source /cerebro_cli/cli/cerebro-config
fi

# Vars

policy_name='print-management'
policy="PRINTER"
policy_tmp="/cerebro_cli/tmp/print"
policy_lock=$policy_tmp/lock
url="$cerebro_server_url\/visu"
ppd_url="$cerebro_server_url/ppd"
ppd_dir="$policy_tmp/ppd"
computeur_conf_file="$policy_tmp/print-$computer_name.cfg"
filetmp="$policy_tmp/print-$computer_name-tmp.cfg"
printer_whitelist_file="$policy_tmp/printer-whitelist.cfg"
cups_restart=0
cups_ppd_folder="/etc/cups/ppd"
cups_model_folder="/usr/share/cups/model"
main_conf_file="$policy_folder_tmp/$computer_name.cfg"

# Update sed_local_whitelist_printer var
if [ -e $printer_whitelist_file ]
then
	for print in `cat $printer_whitelist_file`
	do
		sed_local_whitelist_printer="$sed_local_whitelist_printer\|`echo "$print"`"
	done
fi

# Making array with local cups printer
while read print_name
do
	tab_cups_printer[$i]="$print_name"
	((i++))
# done <<< `lpstat -s | sed "/$sed_local_whitelist_printer/d" | awk '{ print $3 }' | sed 's/://g'`
done <<< `lpstat -s | sed "/$sed_local_whitelist_printer/d" | awk '{ print $3" "$5}' | sed 's%lpd://\|/lp%%g' | sed 's/ /-/g'`

echo "$policy_name::$computer_name;$computer_name;$visulogin;$cerebro_server_url;$cert;$logfile;`date +%Y-%m-%d" at "%Hh%M`"

# Function

object_removing(){
	# Remove one printer
	print_name=`echo $1 | awk -F '%#%' '{ print $4 }'`
	if [ ${#print_name} -eq 0 ]
	then
		print_name="$1"
	fi
	log "object_removing : $print_name" $debug_var "admin-$policy_name-$policy"
	lpadmin -x $print_name
	print_driver=`cat $computeur_conf_file | grep -w $print_name | awk -F '%#%' '{ print $5 }'`
	log "object_removing driver : $print_driver" $debug_var "admin-$policy_name-$policy"
	if [ ${#print_driver} -gt 0 ]
	then
		removing $cups_model_folder/$print_driver
	fi
	sed "/$print_name/d" -i $computeur_conf_file
	cups_restart=1
}

object_remove_all(){
	# Remove all printer
	while read line
	do
		line=`echo $line | sed 's/://g'`
		print_name="$line"
		object_removing $print_name
	done <<< `lpstat -s | sed "/$sed_local_whitelist_printer/d" | awk '{ print $3 }'`
	removing $computeur_conf_file
	removing $policy_file
}

object_add_new(){
	# Add new printer
	print_name=`echo $1 | awk -F '%#%' '{ print $4 }'`
	print_driver=`echo $1 | awk -F '%#%' '{ print $5 }'`
	print_ip=`echo $1 | awk -F '%#%' '{ print $3 }'`
	print_hash=`echo $1 | awk -F '%#%' '{ print $6 }'`
	if [ ! -e $ppd_dir ]; then
		mkdir $ppd_dir
	fi
	log "object_add_new $1" $debug_var "admin-$policy_name-$policy"
	log "object_add_new print_name-print_ip : $print_name-$print_ip" $debug_var "admin-$policy_name-$policy"
	if [ `for word in ${tab_cups_printer[*]}; do echo $word; done | grep "%$print_name%" | grep "%$print_ip%" | wc | awk '{ print $1 }'` -eq 0 ]
	#if [ `for word in ${tab_cups_printer[*]}; do echo $word; done | grep -iF "$print_name-$print_ip" | wc | awk '{ print $1 }'` -eq 0 ]
	then
		log "object_add_new $print_name" $debug_var "admin-$policy_name-$policy"
		chk_nb=0
		ret=0
		if [ -e $ppd_dir/"$print_driver" ]; then
			removing $ppd_dir/"$print_driver"
		fi
		while [ ! -e $ppd_dir/"$print_driver" ] && [ $chk_nb -lt 3 ]
		do
			log "add printer driver $print_driver" $debug_var "admin-$policy_name-$policy%wget -O $ppd_dir/$print_driver $ppd_url/$print_driver --ca-certificate=$cert%"
			((chk_nb++))
			cerebro_wget -O $ppd_dir/"$print_driver" $ppd_url/"$print_driver"
			ret="$?"
		done
		if [ $ret -eq 8 ]
		then
			log "printer driver $print_driver not donwloaded - 404" $debug_var "admin-$policy_name-$policy"
		fi
		if [ `wc -c < "$ppd_dir/$print_driver"` -eq 0 ]
		then
			log "printer driver $print_driver not donwloaded correctly" $debug_var "admin-$policy_name-$policy"
			if [ ${#print_driver} -gt 0 ]
			then
				removing $ppd_dir/$print_driver
			fi
		else
			log "add printer : $print_name" $debug_var "admin-$policy_name-$policy"
			log "add printer : copy driver to $cups_model_folder/$print_driver" $debug_var "admin-$policy_name-$policy"
			cp $ppd_dir/$print_driver $cups_model_folder/$print_driver
			if [ -e $cups_model_folder/$print_driver ]
			then
				log "add printer : --/usr/sbin/lpadmin -p $print_name -o printer-is-shared=false -E -v lpd://$print_ip/lp -m $print_driver--" $debug_var "admin-$policy_name-$policy"
				/usr/sbin/lpadmin -p $print_name -o printer-is-shared=false -E -v lpd://$print_ip/lp -m $print_driver
				cupsaccept $print_name
				cupsenable $print_name
			else
				log "add printer : $print_name - FAILED no driver found" $debug_var "admin-$policy_name-$policy"
			fi
		fi
	fi
	cups_restart=1
	echo "$1" >> $computeur_conf_file
}

object_cleaner () {
	# Make printer ajustement
	log "object_cleaner" $debug_var "admin-$policy_name-$policy"
	if [ -e $main_conf_file ]
	then
		if [ `cat $main_conf_file | grep $policy | wc -l` -eq 0 ]
		then
			removing $policy_tmp/$policy
			touch $policy_tmp/$policy
			cups_restart=1
		else
			if [ -e $printer_whitelist_file ]
			then
				for print in `cat $printer_whitelist_file`
				do
					sed_printer="$sed_printer `echo "$print"`"
				done
			fi
			if [ -e $policy_tmp/$policy ]
			then
				for print in `cat $policy_tmp/$policy | awk -F '%#%' '{ print $4 }'` $local_printer
				do
					sed_printer="$sed_printer `echo "$print"`"
				done
			fi
			if [ ${#sed_printer} -gt 0 ]
			then
				sed_printer="`echo $sed_printer | sed 's% %\\\|%g'`"
			fi
			while read line
			do
				if [ ${#line} -gt 0 ]
				then
					line=`echo $line | sed 's/://g'`
					print_name="$line"
					object_removing $print_name
				fi
			done <<< `lpstat -s | sed "/$sed_printer/d" | awk '{ print $3 }'`
		fi
	fi
	if [ `cat $policy_tmp/$policy | wc -l` -eq 0 ]
	then
		log "removing all printer if needed - no $filetmp file" $debug_var "admin-$policy_name-$policy"
		object_remove_all
	else
		cat $policy_tmp/$policy | sort | uniq > $policy_tmp/$policy-tmp && mv $policy_tmp/$policy-tmp $policy_tmp/$policy
	fi
}

object_cheking (){
	if [ -e $computeur_conf_file ]
	then
		log "object_cheking" $debug_var "admin-$policy_name-$policy"
		while read line
		do
			print_name=`echo $line | awk -F '%#%' '{ print $4 }'`
			if [ ${#print_name} -eq 0 ]
			then
				print_name="$1"
			fi
			log "object_cheking $print_name" $debug_var "admin-$policy_name-$policy"
			if [ `lpstat -s | grep $print_name | wc -l` -eq 0 ]
			then
				object_add_new $line
			fi
		done <<< `cat $computeur_conf_file`
	fi
}

cups_manage (){
	if [ $cups_restart -eq 1 ]
	then
		log "Cups restart" $debug_var "admin-$policy_name"
		service cups restart
		cups_restart=0
	fi
}

# Script
if [ ! -e $policy_lock ]
then
	touch $policy_lock
	# if [ -e $filetmp ]
	# then
		log "Start `date +%Y-%m-%d" at "%Hh%M`" $debug_var "$policy_name"
		showtitle "$policy_name"
		if [ -e $filetmp ]
		then
			cp $filetmp "$policy_tmp/$policy-tmp"
		else
			if [ -e $policy_tmp/$policy-tmp ]
			then
				rm $policy_tmp/$policy-tmp
			fi
			extract_conf $policy "$policy_folder_tmp/$user.cfg" "$policy_tmp/$policy-tmp"
		fi
		# for policy in $policy
		# do
		# 	removing $policy_tmp/$policy-tmp
		# 	extract_conf $policy "$filetmp" "$policy_tmp/$policy-tmp"
		# done
		if [ ! -e $computeur_conf_file ] && [ `cat $policy_tmp/$policy-tmp | wc -l` -gt 0 ]
		then
# 			showtitle Setup
			log "$policy_name" $debug_var "#### Setup object for : $computer_name"
			if [ `wc -l $policy_tmp/$policy-tmp | awk '{ print $1 }'` -gt 0 ]
			then
				while read new
				do
					log "object_add_new $new" $debug_var "$policy_name"
					object_add_new $new
				done <<< `cat $policy_tmp/$policy-tmp`
			fi
		else
# 			showtitle Update
			if [ -e "$policy_tmp/$policy-tmp" ] && [ -e "$computeur_conf_file" ]
			then
				log "$policy_name" $debug_var "#### Update object for : $computer_name"
				policy_configuration_diff "$computeur_conf_file" "$policy_tmp/$policy-tmp"
				i=0
				len=${#to_remove[@]}
				while [ $i -lt $len ];
				do
					log "$policy_name" $debug_var "#### object_removing ${to_remove[$i]}"
					log "object_removing "${to_remove[$i]}"" $debug_var "$policy_name"
					object_removing "${to_remove[$i]}"
					let i++
				done
				# cups_manage
				i=0
				len=${#to_add[@]}
				while [ $i -lt $len ];
				do
					log "$policy_name" $debug_var "#### object_add_new ${to_add[$i]}"
					log "object_add_new "${to_add[$i]}"" $debug_var "$policy_name"
					object_add_new "${to_add[$i]}"
					let i++
				done
				object_cheking
				# cups_manage
			else
				log "$policy_name" $debug_var "#### Update error file not existe : $policy_tmp/$policy-tmp or $main_file"
			fi
		fi
		log "End `date +%Y-%m-%d" at "%Hh%M`" $debug_var "$policy_name"
	# fi

	# Remove All object
	if [ `cat $main_conf_file | grep $policy | wc -l` -eq 0 ]
	then
		log "Start `date +%Y-%m-%d" at "%Hh%M`" $debug_var "$policy_name"
		log "$policy_name" $debug_var "Removing all $policy acces for : $computer_name"
		object_remove_all
		rm $computeur_conf_file
		log "End `date +%Y-%m-%d" at "%Hh%M`" $debug_var "$policy_name"
	fi
fi
cups_manage
removing $policy_lock
removing $filetmp
