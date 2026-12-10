#!/bin/bash

##############################################################################
#                                                                            #
# Description : Big or multi debs import script                              #
# OS          : Linux                                                        #
# Licence     : GPLv3                                                        #
# Version     : 0.0.1                                                        #
# Author      : Schneider Benoit <bschneider CHEZ maestria.fr>               #
#                                                                            #
##############################################################################

# Constant

if [ -e /etc/repo-manager/conf ]
then
	source /etc/repo-manager/conf
else
	echo "Repository manager no setup !!"
	exit 0
fi

masquer () {
# Masque les mots de passe d'un texte lu sur l'entrée standard : --password=… (wget) et mot de passe Cerebro en clair
# EN: masks the passwords of a text read on standard input: --password=… (wget) and the Cerebro password in clear text
	local texte
	texte="`cat`"
	if [ ${#cerebro_download_password} -ge 4 ]
	then
		texte="${texte//"$cerebro_download_password"/********}"
	fi
	printf '%s\n' "$texte" | sed -E 's#(--(http-|ftp-|proxy-)?(password|passwd)(=|[[:space:]]+))("[^"]*"|[^[:space:]]+)#\1********#g'
}


debs_path=`pwd`
import_folder="import"
dists=`ls -d */ | sed 's/\///g' | sed -E -e "/$import_folder|log|tmp|to_import/d"`
dists_qty=`ls -d */ | sed 's/\///g' | sed -E -e "/$import_folder|log|tmp|to_import/d" | wc -l`
tmp_log_file="/tmp/deb_import.log"
deb_arch_list=" all i386 amd64 "
re='^[0-9]+$'

# Fonctions

contains() {
    [[ " $1 " =~ " $2 " ]] && return 0  || return 1
}

showtitle () {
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

show () {
	echo ""
	echo "- $1 -"
	echo ""
}

delete () {
	if [ ${#1} -gt 0 ] && [ -e $1 ]
	then
		rm -r $1
	else
		echo "File $1 not foud"
	fi
}

infoshow () {
# Show information, and ask enter to continue
	echo ""
	echo "#######################################"
	echo ""
	echo "INFO: $1, make entrer to continue ..."
	echo ""
	read
}

uppercase () {
# Uppercase text
	A=`echo $1 |tr a-z A-Z`
	echo $A
}

deb_info_chk () {
	deb_version=$1
	deb_arch=$2
	echo "deb_info_chk-$deb_version-$deb_arch"
	if contains "$deb_arch_list" "$deb_arch"
	then
		arch_chk=0
	else
		arch_chk=1
		showtitle "Arch not allowed : -$deb_arch- !" >> $tmp_log_file
		echo "Arch : $deb_arch_list" >> $tmp_log_file
	fi
	deb_version_digit=`echo $deb_version | sed  -E -e 's/\.|-|_|\+//g'`
	if [[ $deb_version_digit =~ $re ]]
	then
		vers_chk=0
	else
		vers_chk=1
	fi
	if [ $arch_chk -eq 0 ] && [ $vers_chk -eq 0 ]
	then
# 		echo "deb_info_chk ok"
		return 1
	else
# 		echo "deb_info_chk ko"
		return 0
	fi
}

deb_import () {
	deb_file=$1
	dist=$2
	deb_file_path=$3
	conversion=0
	zst=0
# 	echo "$deb_file_path/$deb_file"
	if [ -e $deb_file_path/$deb_file ]
	then
		if [ -e /tmp/import_deb.tmp  ]
		then
			rm /tmp/import_deb.tmp 
		fi
		deb_name=`echo $deb_file | awk -F "_" '{ print $1 }'`
		deb_version=`echo $deb_file | awk -F "_" '{ print $2 }' | sed 's/\.deb//g'`
		deb_arch=`echo $deb_file | awk -F "_" '{ print $3 }' | awk -F "." '{ print $1 }'`
# 		echo "001 - *$deb_name*$deb_version*$deb_arch*"
# 		echo "002 - $deb_name : *${#deb_name}*${#deb_version}*${#deb_arch}*-`ar t $deb_file_path/$deb_file | grep zst | wc -l`-"
# 		echo "*$deb_file_path/$deb_file*$deb_name*$deb_version*$deb_arch****" >> $tmp_log_file
		if [ `ar t $deb_file_path/$deb_file | grep zst | wc -l` -gt 0 ]
		then
			showtitle "File compression not good ! : $deb_name" >> $tmp_log_file
			echo "File compression not good ! : $deb_name"
			conversion=1
			zst=1
		else
# 			echo "003 - *$deb_name*$deb_version*$deb_arch*"
			
# 			echo "004 - *$deb_name*$deb_version*$deb_arch*"
# 			if [ ! -z $deb_name ] && [ ! -z $deb_version ] && [ ! -z $deb_arch ] && deb_info_chk $deb_version $deb_arch
# 			echo "002 - $deb_name : *${#deb_name}*${#deb_version}*${#deb_arch}*"
# 			deb_info_chk $deb_version $deb_arch
			if [ ${#deb_name} -eq 0 ] || [ ${#deb_version} -eq 0 ] || [ ${#deb_arch} -eq 0 ] || deb_info_chk $deb_version $deb_arch
			then
				showtitle "File name not correctly formated ! : $deb_name" >> $tmp_log_file
				echo "File name not correctly formated ! : $deb_name"
				conversion=1
			else
				showtitle "No change needed ! : $deb_name" >> $tmp_log_file
				echo "No change needed ! : $deb_name"
			fi
		fi
		if [ $conversion -eq 1 ]
		then
			showtitle "Making convertion : $deb_file" >> $tmp_log_file
			deb_folder=`echo $deb_file | sed 's/.deb//g'`
			if [ $zst -eq 1 ]
			then
				mkdir -p $deb_folder/DEBIAN
				ar x --output $deb_folder/ $deb_file_path/$deb_file
# 				echo "005 - *ar x --output $deb_folder/ $deb_file_path/$deb_file*"
# 				ls $deb_file_path/$deb_file
# 				echo "006"
# 				ls $deb_folder/
# 				echo "007 - *ar x --output $deb_folder/ $deb_file_path/$deb_file*"
				tar --use-compress-program=unzstd -xvf $deb_folder/control.tar.zst -C $deb_folder/DEBIAN
				tar --use-compress-program=unzstd -xvf $deb_folder/data.tar.zst -C $deb_folder/
				delete $deb_folder/control.tar.zst
				delete $deb_folder/data.tar.zst
				delete $deb_folder/debian-binary
# 				echo "008 - *$deb_folder*"
				deb_name=`cat $deb_folder/DEBIAN/control | grep Package: | awk '{ print $2 }'`
				deb_arch=`cat $deb_folder/DEBIAN/control | grep Architecture: | awk '{ print $2 }'`
				deb_version=`cat $deb_folder/DEBIAN/control | grep Version: | awk '{ print $2 }' | sed 's/\.deb//g'`
				deb_file_folder=`echo $deb_name\_$deb_version\_$deb_arch`
			else
				dpkg-deb -R $import_folder/$deb_file $deb_folder
# 				echo "008 - *$deb_folder*"
				deb_name=`cat $deb_folder/DEBIAN/control | grep Package: | awk '{ print $2 }'`
				deb_arch=`cat $deb_folder/DEBIAN/control | grep Architecture: | awk '{ print $2 }'`
				deb_version=`cat $deb_folder/DEBIAN/control | grep Version: | awk '{ print $2 }' | sed 's/\.deb//g'`
				deb_file_folder=`echo $deb_name\_$deb_version\_$deb_arch`
				mv $deb_folder $deb_file_folder
			fi

			deb_file="$deb_file_folder.deb"
			showtitle "New name : $deb_file_folder" >> $tmp_log_file
# 			echo "dpkg-deb -b -Z xz $deb_file_folder $deb_file"
			dpkg-deb -b -Z xz $deb_file_folder $deb_file
			mv $deb_file `pwd`/$import_folder
			delete $deb_file_folder
			delete $deb_folder
		else
			showtitle "File no convertion needed : $deb_name" >> $tmp_log_file
		fi
		echo "111 - *$deb_name*$deb_version*$deb_arch*"
		if [ -e $import_folder/$deb_file ] && [ `ls $dist | grep $deb_file | grep $deb_name | grep $deb_version | grep $deb_arch | wc -l` -eq 0 ]
		then
			showtitle "Moving : $deb_file"
# 			deb_file_path="/$deb_file_path"
			mv $import_folder/$deb_file $dist/
			deb_version=`echo $deb_version | sed 's/+/%2B/g' | sed 's/\.deb//g'`
			deb_file=`echo $deb_file | sed 's/+/%2B/g'`
			deb_name=`echo $deb_name | sed 's/+/%2B/g'`
			echo "wget -O /tmp/import_deb.tmp $cerebro_url/upload/debs?deb_name=$deb_name&deb_version=$deb_version&deb_arch=$deb_arch&dist=$dist&filename=$deb_file" | masquer
			wget -O /tmp/import_deb.tmp $cerebro_url"/upload/debs?deb_name=$deb_name&deb_version=$deb_version&deb_arch=$deb_arch&dist=$dist&filename=$deb_file"
			if [ `cat /tmp/import_deb.tmp | grep $deb_name | grep $deb_version | grep $deb_arch | wc -l` -eq 1  ]
			then
				echo "File $deb_file put in $dist repository folder" >> $tmp_log_file
			fi
		else
			if [ `ls $dist | grep $deb_file | grep $deb_name | grep $deb_version | grep $deb_arch | wc -l` -eq 0 ]
			then
				showtitle "File allready in $dist" >> $tmp_log_file
				echo "File : $deb_file" >> $tmp_log_file
			else
				showtitle "File not found ! 01" >> $tmp_log_file
				echo "File : $deb_file" >> $tmp_log_file
			fi
		fi
	else
		showtitle "File not found ! 02" >> $tmp_log_file
		echo "File : $deb_file" >> $tmp_log_file
	fi
}

job () {
	deb_file=$1
	dist=$2
	if [ -e $import_folder/$deb_file ]
	then
		deb_file_path="`pwd`/$import_folder"
		deb_import $deb_file $dist $deb_file_path
	elif [ -e $deb_file ]
	then
		deb_file_path=""
		deb_import $deb_file $dist $deb_file_path
	else
		showtitle "File not found ! - job" >> $tmp_log_file
		echo "File : $deb_file" >> $tmp_log_file
	fi
}


# Script
showtitle "`echo "$cerebro_url/upload/debs" | masquer`"
# echo "Enter htacces login"
# read login
# echo "Enter htacces password"
# read -s password1
# echo "Enter htacces password again"
# read -s password2
# if [ $password1 == $password2 ]
# then
# 	password=$password
# else
# 	echo "Incorrect password !!"
# 	exit 1
# fi
if [ ! -e $import_folder ]
then
	mkdir $import_folder
	showtitle "$import folder created !"
	echo "Put your debs in $import_folder sub folder and run this script again"
	exit 1
fi
if [ `ls -d */ | sed 's/\///g' | sed -E -e "/$import_folder|log|tmp|to_import/d" | wc -l` -eq 0 ]
then
	showtitle "Not distribution setup !!!"
	showtitle "Setup one with Cerebro Web Gui !"
	exit 0
else
	if [ `ls -d */ | sed 's/\///g' | sed -E -e "/$import_folder|log|tmp|to_import/d" | wc -l` -eq 1 ]
	then
		dist=`ls -d */ | sed 's/\///g' | sed -E -e "/$import_folder|log|tmp|to_import/d"`
		echo "$dist"
			if [ -e $dist ]
			then
				showtitle "1 - $dist"
				if [ `find $import_folder -type f | wc -l` -eq 0 ]
				then
					showtitle "Nothing to import !!"
					echo "Put your deb in `pwd`/$import_folder folder"
				else
					while read ligne
					do
						filetype=`file $ligne -b -i | awk -F "/" '{ print $2 }' | awk -F ";" '{ print $1 }'`
						filename=`echo $ligne | sed "s/$import_folder\///g"`
						case $filetype in
							vnd.debian.binary-package)
	#							echo "Deb file : $filetype - $filename"
								job $filename $dist
							;;
							gzip)
								echo ""
								tar -xzvf "$ligne" -C $import_folder/
								rm $ligne
								while read deb_tmp_file
								do
									filetype=`file $deb_tmp_file -b -i | awk -F "/" '{ print $2 }' | awk -F ";" '{ print $1 }'`
									if [ $filetype == "vnd.debian.binary-package" ]
									then
										job $deb_tmp_file $dist
									else
										showtitle "File not supported : $deb_tmp_file - $filename"
									fi
								done <<< `find $import_folder -name *.deb`
							;;
							*)
								showtitle "File not supported : $filetype - $filename"
							;;
						esac
					done <<< `find $import_folder -type f`
				fi
			else
				showtitle "Selected distribution not availlable ! : $dist"
			fi
	else
		echo "-$dists-${#dists}-"
		if [ $dists_qty -gt 0 ]
		then
			if [ $dists_qty -gt 1 ]
			then
				echo "Chose in the following list, destination ditribution :"
				reap=0
				i=0
				for setupdist in `echo ${dists[@]}`
				do
					i=$((i+1))
					echo "$i - $setupdist"
				done
				echo "Enter distribution number :"
				read distnum
			else
				distnum=1
				i=1
			fi
			if [ $distnum -gt $i ]
			then
				echo "Wrong number selected !!"
				exit 0
			else
				i=0
				for setupdist in `echo ${dists[@]}`
				do
					i=$((i+1))
					if [ $i == $distnum ]
					then
						dist=$setupdist
					fi
			done
			fi
			if [ -e $dist ]
			then
				showtitle "2 - $dist"
				if [ `find $import_folder -type f | wc -l` -eq 0 ]
				then
					showtitle "Nothing to import !!"
					echo "Put your deb in `pwd`/$import_folder folder"
				else
					while read ligne
					do
						filetype=`file $ligne -b -i | awk -F "/" '{ print $2 }' | awk -F ";" '{ print $1 }'`
						filename=`echo $ligne | sed "s/$import_folder\///g"`
						case $filetype in
							vnd.debian.binary-package)
	#							echo "Deb file : $filetype - $filename"
								job $filename $dist
							;;
							gzip)
								echo ""
								tar -xzvf "$ligne" -C $import_folder/
								rm $ligne
								while read deb_tmp_file
								do
									filetype=`file $deb_tmp_file -b -i | awk -F "/" '{ print $2 }' | awk -F ";" '{ print $1 }'`
									if [ $filetype == "vnd.debian.binary-package" ]
									then
										job $deb_tmp_file $dist
									else
										showtitle "File not supported : $deb_tmp_file - $filename"
									fi
								done <<< `find $import_folder -name *.deb`
							;;
							*)
								showtitle "File not supported : $filetype - $filename"
							;;
						esac
					done <<< `find $import_folder -type f`
				fi
			else
				showtitle "Selected distribution not availlable ! : $dist"
			fi
		else
			showtitle "Not distribution setup !!!"
			showtitle "Setup one with Cerebro Web Gui !"
			exit 0
		fi
	fi
fi
rm -rf $import_folder/*
if [ -e $tmp_log_file ]
then
	cat $tmp_log_file
	rm $tmp_log_file
fi
echo "All task done !!"

showtitle "Please build again testing custom repository"
