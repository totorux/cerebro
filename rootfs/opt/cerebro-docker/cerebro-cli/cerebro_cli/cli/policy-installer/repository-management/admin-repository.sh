#!/bin/bash
# Source
if [ ! -e /cerebro_cli/cli/cerebro-config ]
then
	echo 'ERROR : File : /cerebro_cli/cli/cerebro-config not existe or no access'
else
	source /cerebro_cli/cli/cerebro-config
fi

# Vars
policy_name='repository-management'
policy_tmp="/cerebro_cli/tmp/repository"
policy_lock=$policy_tmp/lock
url="$cerebro_server_url\/visu/ipsite/depot-ip"
file="$policy_tmp/repository-$computer_name.cfg"
filetmp="$policy_folder_tmp/$computer_name.cfg"
echo "$policy_name::$user;$computer_name;$visulogin;$cerebro_server_url;$cert;$logfile;`date +%Y-%m-%d" at "%Hh%M`"
repo_type=`tail -n 1 /etc/apt/sources.list | sed 's/#//g'`
# Le fichier est réécrit quand l'adresse IP change, ou quand cerebro-keyring est installé / mis à jour / retiré
# EN: the file is rewritten when the IP address changes, or when cerebro-keyring is installed / updated / removed
keyring_state="kr=`keyring_version`"
hist_value="$ip|$keyring_state"
# Dépôts des postes, fixé dans le paquet à sa construction (Cerebro, page « Paquet cerebro-cli ») :
#   multi (défaut, fonctionnement historique) : recherche du site du poste (OTHERSITEIP) ;
#   unique : toujours le dépôt configuré (stable_repo / testing_repo), sans recherche de site.
# EN: computers' repositories, fixed in the package at build time: multi (default, site lookup) or unique.
repo_mode="`cat /cerebro_cli/cli/repo-mode 2>/dev/null`"
[ "$repo_mode" = "unique" ] || repo_mode="multi"
# Passage en dépôt unique : sources.list réécrit une fois ; rien ne change pour les postes en multi
# EN: switching to single repository: sources.list rewritten once; nothing changes for computers in multi mode
[ "$repo_mode" = "unique" ] && hist_value="$hist_value|unique"

# Function

# Écrit /etc/apt/sources.list pour un dépôt (stable ou testing). La ligne custom reçoit signed-by (trousseau
# cerebro-keyring) seulement si ce trousseau valide réellement le dépôt custom : sinon elle reste telle qu'avant.
# Les autres lignes (copies de l'archive Ubuntu, signées par Ubuntu) ne changent pas.
# EN: writes /etc/apt/sources.list for a repository. The custom line gets signed-by (cerebro-keyring keyring)
#     only if this keyring really validates the custom repository; the other lines (Ubuntu-signed) do not change.
write_sources() {
	local repo="$1" tag="$2" custom_opt=""
	if [ "$keyring_mode" != "off" ] && [ -s "$keyring_file" ] && custom_inrelease_valid "$repo" "$keyring_file"
	then
		custom_opt="[signed-by=$keyring_file] "
		log "Custom repository validated by cerebro-keyring: signed-by used" $debug_var "admin-$policy_name"
	elif [ -s "$keyring_file" ]
	then
		# Pas encore validé (dépôt injoignable...) : nouvel essai au prochain passage
		# EN: not validated yet (repository unreachable...): retried on the next pass
		echo "$hist_value|unsigned" > $policy_tmp/hist
	fi
	echo "deb http://$repo/ubuntu/local $os_release main restricted
deb http://$repo/ubuntu/local $os_release-updates main restricted
deb http://$repo/ubuntu/local $os_release universe
deb http://$repo/ubuntu/local $os_release-updates universe
deb http://$repo/ubuntu/local $os_release multiverse
deb http://$repo/ubuntu/local $os_release-updates multiverse
deb http://$repo/ubuntu/local $os_release-backports main restricted universe multiverse
deb http://$repo/ubuntu/local $os_release-security main restricted
deb http://$repo/ubuntu/local $os_release-security universe
deb http://$repo/ubuntu/local $os_release-security multiverse
deb ${custom_opt}http://$repo/ubuntu/local-custom-$os_release $os_release custom
#$tag" > /etc/apt/sources.list
}

# Signalement du dépôt à Cerebro (liste et fiche des ordinateurs) : type (dernière ligne de sources.list), dépôt
# réellement utilisé (première ligne deb), site détecté (mode multi), mode du paquet. Envoyé quand une valeur
# change, sinon une fois par jour. Serveur ancien sans /visu/depot/report (404) : rien ne change.
# EN: repository report to Cerebro: type, repository actually used, detected site, package mode; sent when a value
#     changes, otherwise once a day. Older server without /visu/depot/report (404): nothing changes.
signaler_depot() {
	local depot site="" type values
	type="`echo "$repo_type" | tr -cd 'A-Za-z0-9_-'`"
	depot="`awk '$1 == "deb" { for (i = 2; i <= NF; i++) if ($i ~ /^https?:\/\//) { print $i; exit } }' /etc/apt/sources.list 2>/dev/null`"
	if [ "$repo_mode" = "multi" ] && [ -n "$sub_policy" ] && [ -s "$policy_tmp/$sub_policy" ]
	then
		site="`sed 's/OTHERSITEIP%#%//g' "$policy_tmp/$sub_policy" | awk -v r="$ip24" '$1 == r { print $NF; exit }'`"
	fi
	values="host=$computer_name&type=$type&depot=$depot&site=$site&mode=$repo_mode"
	if [ "$CEREBRO_MANUAL_RUN" != "1" ] && [ -s $policy_tmp/report.stamp ] && [ "`cat $policy_tmp/report.stamp`" == "$values" ] \
		&& [ -z "`find $policy_tmp/report.stamp -mmin +1440 2>/dev/null`" ]
	then
		return 0
	fi
	if cerebro_wget -q -O /dev/null "$cerebro_server_url/visu/depot/report?`echo "$values" | sed 's/ /%20/g'`"
	then
		echo "$values" > $policy_tmp/report.stamp
		log "Repository report sent: ${type:-?} ${depot:-?} ${site:+site $site }($repo_mode)" $debug_var "admin-$policy_name"
	fi
}

# Script
if [ ! -e $policy_lock ]
then
	if [ ! -e $policy_tmp ]
	then
		mkdir $policy_tmp
	fi
	touch $policy_lock
	if [ -e $filetmp ]
	then
		log "Start" $debug_var "admin-$policy_name"
		showtitle "admin-$policy_name"
		if [ "$repo_mode" = "multi" ]
		then
			sub_policy="OTHERSITEIP"
			extract_conf $sub_policy "$filetmp" "$policy_tmp/$sub_policy"
		fi
	fi
	if [ "$repo_mode" = "unique" ]
	then
		# Dépôt unique : pas de recherche de site / Single repository: no site lookup
		case $repo_type in
			stable* | officiel* )
				if [ "$hist_value" != "`cat $policy_tmp/hist 2>/dev/null`" ]
				then
					echo "$hist_value" > $policy_tmp/hist
					log "Single repository mode: sources.list to $stable_repo" $debug_var "admin-$policy_name"
					write_sources "$stable_repo" stable
				fi
			;;
			testing* )
				if [ "$hist_value" != "`cat $policy_tmp/hist 2>/dev/null`" ]
				then
					echo "$hist_value" > $policy_tmp/hist
					log "Single repository mode: sources.list to $testing_repo" $debug_var "admin-$policy_name"
					write_sources "$testing_repo" testing
				fi
			;;
			*)
				log "No change made - proxy or testing" $debug_var "admin-$policy_name"
			;;
		esac
	else
		case $repo_type in
			stable* | officiel* )
				sed -i 's/OTHERSITEIP%#%//g' "$policy_tmp/$sub_policy"
				if [ "$hist_value" != "`cat $policy_tmp/hist`" ] || [ ! -e $policy_tmp/hist ]
				then
					echo "$hist_value" > $policy_tmp/hist
					site="`cat $policy_tmp/$sub_policy | grep $ip24 | awk '{ print $NF }'`"
					if [ ${#site} -eq 0 ]
					then
						log "$sub_policy" $debug_var "Setup sources.list to default"
						write_sources "$stable_repo" stable
					else
						log "$sub_policy" $debug_var "Update sources.list to $site"
						if [ `fping -t 500 $stable_repo | awk '{ print $NF }'` == "alive" ]
						then
							write_sources "$stable_repo" stable
						fi
					fi
				fi
			;;
			testing* )
				sed -i 's/OTHERSITEIP%#%//g' "$policy_tmp/$sub_policy"
				if [ "$hist_value" != "`cat $policy_tmp/hist`" ] || [ ! -e $policy_tmp/hist ]
				then
					echo "$hist_value" > $policy_tmp/hist
					site="`cat $policy_tmp/$sub_policy | grep $ip24 | awk '{ print $NR }'`"
					if [ ${#site} -eq 0 ]
					then
						log "$sub_policy" $debug_var "Setup sources.list to default"
						write_sources "$testing_repo" testing
					else
						log "$sub_policy" $debug_var "Update sources.list to $site"
						write_sources "$testing_repo" testing
					fi
				fi
			;;
			*)
				log "No change made - proxy or testing" $debug_var "admin-$policy_name"
			;;
		esac
	fi
		signaler_depot
		[ -n "$sub_policy" ] && removing $policy_tmp/$sub_policy
		log "End" $debug_var "admin-$policy_name"
fi
removing $policy_lock
