#!/bin/bash
# Source
if [ ! -e /cerebro_cli/cli/cerebro-config ]
then
	echo 'ERROR : File : /cerebro_cli/cli/cerebro-config not existe or no access'
else
	source /cerebro_cli/cli/cerebro-config
fi

# Vars
# User passed by cerebro_user_policy.sh; "who" kept as fallback
user="$1"
if [ -z "$user" ]
then
	user=`who | grep tty | awk '{ print $1 }' | head -n 1`
fi
policy_name='share-management-login'
policy_tmp="/cerebro_cli/tmp/share"
url="$cerebro_server_url/visu"
file="$policy_tmp/share-$user.cfg"
filetmp="$policy_tmp/share-$user-tmp.cfg"
known_file="$policy_tmp/share-$user.attribues"
autofs_restart=0
autofs_conf_folder="/etc/auto.master.d"
user_autofs_conf_file="$autofs_conf_folder/$user.autofs"
user_smb_conf_file="$autofs_conf_folder/$user.smb"
user_share_folder="/$translate_server/$user"
places_file="/home/$user/.local/share/user-places.xbel"
desktop_dir="/home/$user/$translate_desktop"

# Function

# Mount keys ("<share> <on> <server>") declared in the user's autofs map: the shares attributed now.
valid_share_keys() {
	if [ -s "$user_smb_conf_file" ]
	then
		sed -n 's/^\(.*\) -fstype=.*$/\1/p' "$user_smb_conf_file" | sed 's/\\ / /g'
	fi
}

# Partages qui étaient attribués au passage précédent et ne le sont plus : seuls leurs raccourcis sont
# nettoyés. Un raccourci vers un dossier d'un partage encore attribué, ou vers un emplacement que Cerebro
# n'a jamais attribué, n'est jamais touché.
# EN: shares attributed on the previous run and no longer attributed: only their shortcuts are cleaned.
removed_share_keys() {
	[ -s "$known_file" ] || return 0
	grep -Fxv -f <(valid_share_keys; echo "") "$known_file" | sed '/^$/d'
}

# True if the target is one of the given shares, or a folder inside it ("<share> sur <server>/sub/dir")
share_target_in() {
	local target="$1" key
	while IFS= read -r key
	do
		[ -n "$key" ] || continue
		if [ "$target" == "$key" ] || [ "${target#"$key"/}" != "$target" ]
		then
			return 0
		fi
	done <<< "$2"
	return 1
}

# Desktop shortcuts (Exec=dolphin "/serveurs/<user>/<target>") to a share no longer attributed
clean_desktop_shortcut() {
	local removed_keys="$1" shortcut target
	[ -n "$removed_keys" ] && [ -d "$desktop_dir" ] || return 0
	log "$policy_name" $debug_var "Cleaning desktop shortcut to user : $user"
	while IFS= read -r -d '' shortcut
	do
		target=$(grep -m 1 '^Exec=dolphin ' "$shortcut" | sed -n "s#^Exec=dolphin \"$user_share_folder/\(.*\)\"[[:space:]]*\$#\1#p")
		[ -n "$target" ] || continue
		if share_target_in "$target" "$removed_keys"
		then
			log "$policy_name" $debug_var "Removing desktop shortcut to user : $user : $target"
			rm -f "$shortcut"
		fi
	done < <(find "$desktop_dir" -maxdepth 1 -type f -name '*.desktop' -print0)
}

# Dolphin places (user-places.xbel, rewritten by KDE: multi-line XML, %20 in href) to a share no longer
# attributed, subfolders included. Places outside /$translate_server/$user are never touched.
clean_dolphin_shortcut() {
	local removed_keys="$1" removed line
	[ -n "$removed_keys" ] && [ -e "$places_file" ] || return 0
	log "$policy_name" $debug_var "Cleaning dolphin shortcut to user : $user"
	removed=`removed_keys="$removed_keys" share_root="$user_share_folder" perl -0777 -i -pe '
		BEGIN { @gone = grep { length } split /\n/, $ENV{removed_keys}; $root = $ENV{share_root}; }
		s{[ \t]*<bookmark\s+href="file://\Q$root\E/([^"]*)".*?</bookmark>[ \t]*\n?}{
			my ($all, $target) = ($&, $1);
			$target =~ s/%([0-9A-Fa-f]{2})/chr(hex($1))/ge;
			if (grep { $target eq $_ || index($target, "$_/") == 0 } @gone) { print STDERR "$target\n"; "" } else { $all }
		}gse;
	' "$places_file" 2>&1`
	while IFS= read -r line
	do
		[ -n "$line" ] && log "$policy_name" $debug_var "Removing dolphin shortcut to user : $user : $line"
	done <<< "$removed"
	chown $user: "$places_file"
}

# Partages attribués notés pour le passage suivant / Attributed shares recorded for the next run
remember_shares() {
	mkdir -p "$policy_tmp"
	valid_share_keys > "$known_file"
}

# True if a Dolphin place already points to /$translate_server/$user/<key>
# (whatever the format: written by this script or rewritten by KDE)
dolphin_bookmark_exists() {
	target_key="$1" share_root="$user_share_folder" perl -0777 -ne '
		$root = $ENV{share_root};
		while (/<bookmark\s+href="file:\/\/\Q$root\E\/([^"]*)"/g) {
			(my $t = $1) =~ s/%([0-9A-Fa-f]{2})/chr(hex($1))/ge;
			$found = 1 if $t eq $ENV{target_key};
		}
		END { exit($found ? 0 : 1) }
	' "$places_file"
}

# Script
if [ -e $user_smb_conf_file ] && [ `cat $user_smb_conf_file | wc -l` -gt 0 ]
then
	log "Start" $debug_var "admin-$policy_name"

	showtitle "admin-$policy_name"
	if [ ! -e /home/$user/$translate_server ] && [ ! -L /home/$user/$translate_server ]
	then
		log "$policy_name" $debug_var "Adding $translate_server shortcut to user : $user"
		ln -s /$translate_server/$user /home/$user/$translate_server
	else
		log "$policy_name" $debug_var "$translate_server shortcut exist"
	fi
	while read line
	do
		if [[ ${#line} -gt 0 ]]
		then
			log "$policy_name" $debug_var "Adding shortcut to user : $user"
			# Map line: "<share>\ <on>\ <server> -fstype=... ://<server>/<share>"
			# Server from the URL, share from the mount key: share names with
			# spaces were split wrongly by awk ("Projets 2026" -> "Projets sur sur")
			server=$(echo "$line" | sed -n 's#.*://\([^/]*\)/.*#\1#p')
			share=$(echo "$line" | sed -n 's/^\(.*\) -fstype=.*$/\1/p' | sed 's/\\ / /g' | sed "s/ $translate_on $server\$//")
			server_min=`echo $server | awk -F "." '{ print $1 }'`
			if [ ! -e "/home/$user/$translate_desktop/$share $translate_on $server.desktop" ]
			then
				other_name=`cat /home/$user/$translate_desktop/*.desktop | grep "$share $translate_on $server" | awk  -F '"' '{ print $2 }'`
				if [ ${#other_name} -eq 0 ]
				then
					log "$policy_name" $debug_var "Adding desktop shortcut to user : $user"
					echo "[Desktop Entry]
Categories=Qt;KDE;System;FileTools;FileManager;
Comment=
Exec=dolphin \"/$translate_server/$user/$share $translate_on $server\"
GenericName=$share $translate_on $server_min
Icon=folder-publicshare
InitialPreference=10
MimeType=inode/directory;
Name=$share $translate_on $server_min
Path=
StartupNotify=true
StartupWMClass=dolphin
Terminal=false
TerminalOptions=
Type=Application
X-DBUS-ServiceName=org.kde.dolphin
X-DBUS-StartupType=
X-DocPath=dolphin/index.html
X-KDE-RunOnDiscreteGpu=false
X-KDE-SubstituteUID=false
X-KDE-Username=" > "/home/$user/$translate_desktop/$share $translate_on $server.desktop"
					chown $user: "/home/$user/$translate_desktop/$share $translate_on $server.desktop"
					chmod +x "/home/$user/$translate_desktop/$share $translate_on $server.desktop"
				fi
			fi
			log "$policy_name" $debug_var "Adding dolphin shortcut to user : $user"
			if [ -e /home/$user/.local/share/user-places.xbel ]
			then
				if ! dolphin_bookmark_exists "$share $translate_on $server"
				then
					server_min=`echo $server | awk -F "." '{ print $1 }'`
					sed '/<\/xbel>/d' -i /home/$user/.local/share/user-places.xbel
					echo "<bookmark href=\"file:///$translate_server/$user/$share $translate_on $server\"> <title>$share $translate_on $server_min</title><info><metadata owner=\"http://freedesktop.org\"><bookmark:icon name=\"folder-public\"/></metadata></info></bookmark>" >> /home/$user/.local/share/user-places.xbel
					echo "</xbel>" >> /home/$user/.local/share/user-places.xbel
				fi
				chown $user: /home/$user/.local/share/user-places.xbel
			fi
		fi
	done <<< `cat $user_smb_conf_file`
	
	removed_keys="$(removed_share_keys)"
	clean_desktop_shortcut "$removed_keys"
	clean_dolphin_shortcut "$removed_keys"
	remember_shares
	
	log "End" $debug_var "admin-$policy_name"
elif ! conf_ready "$policy_folder_tmp/$user.cfg"
then
	# Configuration de l'utilisateur indisponible : on ne sait pas ce qui est attribué, rien n'est touché
	# EN: user configuration unavailable: what is attributed is unknown, nothing is touched
	log "$policy_name" 1 "No user configuration: share shortcuts kept for $user"
else
	log "Start" $debug_var "admin-$policy_name"
	
	# Plus aucun partage attribué (configuration valide) : raccourcis des partages attribués avant retirés
	# EN: no share attributed any more (valid configuration): shortcuts of the shares attributed before removed
	removed_keys="$(removed_share_keys)"
	if [ -n "$removed_keys" ]
	then
		log "$policy_name" $debug_var "Removing SHARE shortcuts no longer attributed to user : $user"
		clean_desktop_shortcut "$removed_keys"
		if [ -L "/home/$user/$translate_server" ] && [ "`readlink /home/$user/$translate_server`" == "$user_share_folder" ]
		then
			log "$policy_name" $debug_var "Removing $translate_server shortcut to user : $user"
			rm -f "/home/$user/$translate_server"
		fi
		clean_dolphin_shortcut "$removed_keys"
	fi
	remember_shares
	
	log "End" $debug_var "admin-$policy_name"
fi
