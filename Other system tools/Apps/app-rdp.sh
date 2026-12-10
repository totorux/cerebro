
#!/bin/bash

##############################################################################
#                                                                            #
# Description : Script de gestion de test-app                                #
# Version     : 1.0                                                          #
# Auteur      : Schneider Benoit <bschneider CHEZ maestria.fr>               #
#                                                                            #
##############################################################################

# Variables

nom_application="Connexion_RDP"
action=$1
utilisateur=$2
#arguments=$3
nom_pc=`hostname`
logfile="/var/log/maj-post.log"
exec_date=`date +%d-%m-%y" Ã  "%H-%M`



# Fonctions

contains() {
    [[ " $1 " =~ " $2 " ]] && return 0  || return 1
}

log () {
	echo "`date +%d-%m-%y" Ã  "%H-%M` Application: $NOMPKG - Action: $1 - Utilisateur: $2" >> $logfile
}

logctrl () {
# logctrl NOM_Action Bin_a_chk
# logctrl Wine /usr/bin/wine
 if [ -e $2 ]
 then
	echo "DEBUG: Installation de $1 c'est bien déroulé" >> $logfile
 else
	echo "DEBUG: ProblÃ¨me lors de l'installation de $1 controle non touvÃ©" >> $logfile
 fi
}

installation () {
	echo "[Desktop Entry]
Comment[fr]=
Comment=
Exec=connexion_rdp_cerebro \"1\"
GenericName[fr]=
GenericName=
Icon=preferences-desktop-display
MimeType=
Name[fr]=Connexion_Serveur_Distant
Name=Connexion_Serveur_Distant
Path=
StartupNotify=true
Terminal=false
TerminalOptions=
Type=Application
X-DBUS-ServiceName=
X-DBUS-StartupType=
X-KDE-SubstituteUID=false
X-KDE-Username=" > /home/$utilisateur/$VARBUR/connexion_Serveur_Distant.desktop
cp /home/$utilisateur/$VARBUR/connexion_Serveur_Distant.desktop /home/$utilisateur/.local/share/applications/connexion_Serveur_Distant.desktop

}

droitsutilisateur ()
	{
		chmod +x /home/$utilisateur/$VARBUR/connexion_Serveur_Distant.desktop
		chown $utilisateur: /home/$utilisateur/$VARBUR/connexion_Serveur_Distant.desktop
		chmod +x /home/$utilisateur/.local/share/applications/connexion_Serveur_Distant.desktop
		chown $utilisateur: /home/$utilisateur/.local/share/applications/connexion_Serveur_Distant.desktop
	}

delinst ()
	{
		if [ -e "$1" ]
		then
			echo "`date +%d-%m-%y" Ã  "%H-%M` Application: $NOMPKG - Action: Suppression - Utilisateur: $2 - Fichier/dossier $1" >> $logfile
			rm -rf $1
		fi
	}

# Scripts

# Gestion des actions principale
if [ -d "/home/$utilisateur/Bureau" ]; then
	VARBUR="Bureau"
else
	VARBUR="Desktop"
fi

case $action in
	inst)
		echo "Installation de $nom_application pour l'utilisateur: $utilisateur" >> $logfile
		installation
		droitsutilisateur
	;;
	rem)
		echo "Suppression de $nom_application pour l'utilisateur: $utilisateur" >> $logfile
		log "DESINSTALLATION" "$utilisateur" "$util_srv_list"
		delinst "/home/$utilisateur/$VARBUR/connexion_Serveur_Distant.desktop" "$utilisateur"
		delinst "/home/$utilisateur/.local/share/applications/connexion_Serveur_Distant.desktop" "$utilisateur"
	;;
	*)
		echo "Action inconu !" >> $logfile
	;;
esac
