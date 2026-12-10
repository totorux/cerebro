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
policy_tmp="/cerebro_cli/tmp/print"
printer_whitelist_file="$policy_tmp/printer-whitelist.cfg"

# Script

showtitle "Update printer whitlist"

echo "Do you want to Add or Remove printer ?"
read ans
case $ans in
	A*|a*)
		echo "Printer liste :"
		i=0
		for setupimp in `lpstat -s | sed '/$sed_local_printer/d' | awk '{ print $3 }'`
		do
			i=$((i+1))
			echo "$i - $setupimp"
		done
		echo "Put printer number"
		read usernum
		i=0
		imp=""
		for setupimp in `lpstat -s | sed '/$sed_local_printer/d' | awk '{ print $3 }'`
		do
			i=$((i+1))
			if [ $i == $usernum ]
			then
				imp=$setupimp
			fi
		done
		if [ ${#imp} -gt 0 ]
		then
			if [ ! -e $printer_whitelist_file ]
			then
				echo $imp >> $printer_whitelist_file
				echo "Printer $imp add in whitelist"
			else
				if [ `cat $printer_whitelist_file | wc | awk '{ print $1 }'` -eq 0 ]
				then
					echo $imp >> $printer_whitelist_file
					echo "Printer $imp add in whitelist"
				else
					echo "Printer $imp  allready in whitelist"
				fi
			fi
		fi
	;;
	R*|r*)
		echo "Printer in whitelist"
		i=0
		for setupimp in `cat $printer_whitelist_file`
		do
			i=$((i+1))
			echo "$i - $setupimp"
		done
		echo "Put printer number"
		read usernum
		i=0
		imp=""
		for setupimp in `cat $printer_whitelist_file`
		do
			i=$((i+1))
			if [ $i == $usernum ]
			then
				imp=$setupimp
			fi
		done
		if [ ${#imp} -gt 0 ]
		then
			sed "/$imp/d" -i $printer_whitelist_file
			echo "Printer $imp remove from whitelist"
			if [ `cat $printer_whitelist_file | wc | awk '{ print $1 }'` -eq 0 ]
			then
				rm $printer_whitelist_file
			fi
		fi
	;;
	*)
		echo "Aucun changement effectué, réponse non valable !"
		exit 0
	;;
esac
