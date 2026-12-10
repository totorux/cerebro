#!/bin/bash
# Clé RSA du poste pour le changement de mot de passe (fonctions, à sourcer après cerebro-config) :
#  - générée une fois (3072 bits, lisible par root seulement), clé publique envoyée à Cerebro (/visu/cle-poste) ;
#  - Cerebro chiffre les mots de passe pour ce poste (RSA-OAEP), le poste les déchiffre en mémoire ;
#  - les retours (/visu/mdpok) sont signés avec la clé.
# Confiance au premier arrivé côté Cerebro : une autre clé pour le même nom de poste reste en attente (409).
# EN: computer RSA key for the password change (functions, to source after cerebro-config): generated once,
#     public key sent to Cerebro; Cerebro encrypts the passwords for this computer, which decrypts them in
#     memory; feedback is signed with the key. First-come trust on Cerebro's side.

cle_dossier="$cerebro_cli_folder/keys"
cle_privee="$cle_dossier/poste.key"
cle_publique="$cle_dossier/poste.pub"
cle_envoyee="$cle_dossier/poste.registered"

# Génère la clé si absente / Generates the key when missing
cle_poste_creer(){
	if [ -s "$cle_privee" ] && [ -s "$cle_publique" ]
	then
		return 0
	fi
	mkdir -p "$cle_dossier"
	chmod 700 "$cle_dossier"
	( umask 077; openssl genpkey -algorithm RSA -pkeyopt rsa_keygen_bits:3072 -out "$cle_privee" 2>/dev/null ) || return 1
	openssl pkey -in "$cle_privee" -pubout -out "$cle_publique" 2>/dev/null || return 1
	chmod 600 "$cle_privee"
	chmod 644 "$cle_publique"
	rm -f "$cle_envoyee"
	log "password-key" $debug_var "Computer key generated"
}

# Envoie la clé publique à Cerebro tant qu'elle n'a pas été acceptée / Sends the public key until accepted
cle_poste_envoyer(){
	cle_poste_creer || { log "ERROR password-key" 1 "Computer key generation failed"; return 1; }
	local empreinte reponse
	empreinte="`sha256sum "$cle_publique" | awk '{ print $1 }'`"
	if [ "`cat "$cle_envoyee" 2>/dev/null`" == "$empreinte" ]
	then
		return 0
	fi
	reponse="`cerebro_wget -q -O - --content-on-error --header='Content-Type: text/plain' --post-file="$cle_publique" "$cerebro_server_url/visu/cle-poste/$computer_name" 2>/dev/null`"
	case "$reponse" in
		enregistree*|identique*)
			echo "$empreinte" > "$cle_envoyee"
			log "password-key" $debug_var "Computer key registered on Cerebro ($reponse)"
			;;
		en_attente*)
			log "ERROR password-key" 1 "Another key is registered for $computer_name on Cerebro: waiting for the admin (computer page)"
			;;
		*)
			log "ERROR password-key" 1 "Computer key not registered on Cerebro: ${reponse:-no answer}"
			;;
	esac
}

# Clé acceptée par Cerebro (mots de passe chiffrés, retours signés) / Key accepted by Cerebro
cle_poste_active(){
	[ -s "$cle_privee" ] && [ -s "$cle_envoyee" ]
}

# Mots de passe chiffrés pour ce poste : lignes « expiration, login, nouveau, ancien » sur la sortie
# EN: passwords encrypted for this computer: "expiry, login, new, old" lines on stdout
cle_poste_dechiffrer_mdp(){
	cerebro_wget -q -O - "$cerebro_server_url/visu/mdp/$1/$computer_name" 2>/dev/null \
		| base64 -d 2>/dev/null \
		| openssl pkeyutl -decrypt -inkey "$cle_privee" -pkeyopt rsa_padding_mode:oaep 2>/dev/null
}

# Signature base64url (SHA-256) d'un message / base64url signature (SHA-256) of a message
cle_poste_signer(){
	printf '%s' "$1" | openssl dgst -sha256 -sign "$cle_privee" 2>/dev/null | base64 -w0 | tr '+/' '-_' | tr -d '='
}
