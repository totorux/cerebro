#!/bin/bash
# Source
if [ ! -e /cerebro_cli/cli/cerebro-config ]
then
	echo 'ERROR : File : /cerebro_cli/cli/cerebro-config not existe or no access'
else
	source /cerebro_cli/cli/cerebro-config
fi

# Vars
policy_name='password-management'
policy_tmp="/cerebro_cli/tmp/password"
url="$cerebro_server_url\/visu"
file="$policy_tmp/password-$user.cfg"
echo "$policy_name::$user;$computer_name;$visulogin;$cerebro_server_url;$cert;$logfile;`date +%Y-%m-%d" at "%Hh%M`"

# Function

# Script

log "Start `date +%Y-%m-%d" at "%Hh%M`" $debug_var "install-$policy_name"

showtitle "install-$policy_name"

# Aussi à l'ouverture de session (policy_exec_all_user), en plus du passage après un échec de connexion
# EN: also at session opening (policy_exec_all_user), besides the run after a failed login
if [ ! -L $policy_admin/admin-password.sh ]
then
	ln -s $policy_installer/$policy_name/admin-password.sh $policy_admin/admin-password.sh
fi

if [ ! -L /etc/security/password-change ]
then
	ln -s $policy_installer/$policy_name/admin-password.sh /etc/security/password-change
fi
if [ ! -L /etc/security/wrongpassword ]
then
	ln -s $policy_installer/$policy_name/wrongpassword.sh /etc/security/wrongpassword
fi
if [ ! -e $policy_tmp ]
then
	mkdir -p $policy_tmp
	chmod -R 777 $policy_tmp
fi
# sed -i "s%auth    [success=2 default=ignore]      pam_unix.so nullok%auth    [success=3 default=ignore]      pam_unix.so nullok%g" /etc/pam.d/common-auth
# sed -i "s%success=2 default=ignore%success=3 default=ignore%g" /etc/pam.d/common-auth
#sed -i "s%auth    [success=1 default=ignore]      pam_sss.so use_first_pass%auth    [success=2 default=ignore]      pam_sss.so use_first_pass%g" /etc/pam.d/common-auth
sed -i "s%.*pam_sss.so use_first_pass.*%auth    \[success=2 default=ignore\]      pam_sss.so use_first_pass%g" /etc/pam.d/common-auth
sed -i "s%.*pam_unix.so nullok.*%auth    \[success=3 default=ignore\]      pam_unix.so nullok%g" /etc/pam.d/common-auth
# sed -i "s%success=1 default=ignore%success=2 default=ignore%g" /etc/pam.d/common-auth
num_line="`grep -n 'the \"Primary\" block' /etc/pam.d/common-auth | awk -F ':' '{ print $1 }'`s"
if [ `cat /etc/pam.d/common-auth | grep wrongpassword | wc -l` -eq 0 ]
then
	sed -i "$num_line%^%auth    optional    pam_exec.so     debug /etc/security/wrongpassword\n%" /etc/pam.d/common-auth
fi
if [ `cat /etc/pam.d/common-account | grep wrongpassword | wc -l` -eq 0 ]
then
	sed -i '1i account required pam_exec.so debug /etc/security/wrongpassword' /etc/pam.d/common-account
fi
# Avant pam_ecryptfs : mot de passe tapé (expose_authtok) pour ré-emballer la clé du dossier chiffré avant
# qu'elle soit ouverte. Ligne placée juste avant « pam_ecryptfs.so unwrap », seulement atteinte après une
# authentification réussie. EN: before pam_ecryptfs: typed password to rewrap the encrypted folder key first.
if [ ! -L /etc/security/password-before-ecryptfs ]
then
	ln -s $policy_installer/$policy_name/admin-password.sh /etc/security/password-before-ecryptfs
fi
if ! grep -q 'password-before-ecryptfs' /etc/pam.d/common-auth && grep -q '^auth.*pam_ecryptfs.so unwrap' /etc/pam.d/common-auth
then
	sed -i '0,/^auth.*pam_ecryptfs.so unwrap/s%^\(auth.*pam_ecryptfs.so unwrap.*\)$%auth    optional    pam_exec.so quiet expose_authtok /etc/security/password-before-ecryptfs\n\1%' /etc/pam.d/common-auth
fi
if [ `cat /etc/pam.d/common-auth | grep password-change | wc -l` -eq 0 ]
then
	sed -i "s%# here's the fallback if no module succeeds%auth    \[default=ignore\]                pam_exec.so seteuid /etc/security/password-change\n# here's the fallback if no module succeeds%g" /etc/pam.d/common-auth
fi

# Clé du poste : générée et envoyée à Cerebro (mots de passe chiffrés) / Computer key: generated and sent to Cerebro
if [ -e "$policy_installer/$policy_name/password-key.sh" ]
then
	source "$policy_installer/$policy_name/password-key.sh"
	cle_poste_envoyer
fi

log "End `date +%Y-%m-%d" at "%Hh%M`" $debug_var "install-$policy_name"
