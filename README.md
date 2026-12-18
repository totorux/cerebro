# Cerebro

*[English version](README.en.md)*

Cerebro est une plateforme auto-hébergée de gestion du parc informatique d'une collectivité, déployée sous forme de
stack Docker. Elle réunit l'administration des utilisateurs, des postes et des accès, et gère la distribution des
logiciels sur les postes Linux.

Elle gère uniquement la configuration des postes de travail : pour le moment, elle ne gère pas la configuration des
serveurs (Active Directory, partages de fichiers).

Développée à l'origine en Symfony 4, puis mise à jour et corrigée avec l'IA Claude.

## Fonctions principales

- **Inventaire et attributions** : utilisateurs, postes, imprimantes, sites, bureaux et services. Chacun peut se voir
  attribuer des partages réseau, des applications, des bureaux, des sessions TSE, des tokens, des certificats et des
  clés SSH. Les utilisateurs et les postes peuvent être importés depuis l'Active Directory ou un annuaire LDAP.
- **API des postes (`/visu`)** : les postes l'appellent pour récupérer leur propre configuration (partages, imprimantes,
  applications, verrouillage, état des dépôts, etc.). Un poste ou un utilisateur inconnu reçoit une réponse vide (pas d'erreur).
- **Accès distants** : création et retrait des accès WireGuard (mobile et PC), OpenVPN et proxy, par SSH sur les serveurs
  VPN. Les fichiers de configuration et les QR codes sont récupérés automatiquement, et l'administrateur voit les erreurs
  renvoyées par les serveurs.
- **Dépôts Debian/Ubuntu** : un dépôt APT par distribution prise en charge (ex. `Ubuntu_Noble_24.04`, `Debian_Trixie_13`),
  avec des suites publiques et custom, chacune en canal testing et stable, signées par un trousseau GPG. Le cache
  apt-cacher-ng est préchauffé chaque nuit (pas d'erreur 404 sur les postes) et des liens physiques limitent la place disque.
- **Outillage des postes** : un paquet Debian `cerebro-cli` construit pour chaque organisation, dont les modules (accès,
  mot de passe, trousseau, token U2F, VPN…) suivent les fonctions activées, et des scripts auto-update téléversés et
  planifiés par distribution.

## Socle technique

Debian 13, PHP 8.4 (PHP-FPM et Apache), Symfony 7.4 LTS, Doctrine ORM 3, MariaDB 11.4, interface d'administration
AdminLTE 4 / Bootstrap 5. Toute la configuration passe par un seul fichier `.env` Docker, dont l'entrypoint tire les
configurations de Symfony, Apache, Exim, cron et des scripts.

---

## Installation

Prérequis : Docker avec `docker compose`, et bash (Linux, macOS, WSL ou Git Bash).

### En une commande (`install.sh`)

Une seule commande installe Cerebro depuis un clone Git, sur un **poste de développement** ou sur un **serveur**, avec
ou sans les **données de démonstration** :

```bash
git clone https://github.com/totorux/cerebro.git cerebro && cd cerebro
./install.sh                                                     # questions : poste ou serveur, démonstration, domaine…

# ou sans question :
./install.sh --dev --demo                                        # poste : https://localhost:8443
sudo ./install.sh --serveur --domaine exemple.fr --nom cerebro # serveur : https://cerebro.exemple.fr
sudo ./install.sh --serveur --domaine exemple.fr --demo          # maquette sur un serveur, avec la démonstration
./install.sh demo                                                # démonstration dans une installation existante
```

Les messages du script suivent la langue du système ; `--lang fr|en` l'impose.

| | Poste (`--dev`) | Serveur (`--serveur`) |
|---|---|---|
| Modèle de configuration | `env.local.example` | `env.example` |
| Image | construite par `local.sh` depuis la copie | construite ici (`cerebro:<tag ou commit Git>`) |
| Code | monté depuis la copie (modifications visibles sans reconstruire) | dans l'image |
| Fichiers Compose | `docker-compose.yml` + `docker-compose.local.yml` | `docker-compose.yml` seul, comme une Stack Komodo |
| Mode | dev (prod avec `--demo`), scripts `/tools` simulés, aucun mail, aucune tâche auto-update | prod (avec `--demo` : `/tools` simulés et aucun mail) |
| Données | `./local-data` et un volume Docker pour la base | `--donnees` (défaut `/home/cerebro`) |
| Ports | 8080 / 8443 / 2222 | 80 / 443, SSH du conteneur sur 2222 (`--ssh-port`) |

Le script :

1. refuse de tourner si un `.env` existe déjà (une installation n'est jamais écrasée) ;
2. crée le `.env` (droits 600, ignoré par Git) avec des mots de passe aléatoires (MariaDB, administrateur `admin`,
   compte des postes `/visu`, secret Symfony) et remplace le domaine d'exemple par le vôtre ;
3. démarre la stack et attend la fin du premier démarrage ;
4. charge la démonstration si elle est demandée.

**Au premier démarrage**, l'entrypoint crée tout ce qui manque : le schéma (migrations), le groupe et le bureau
« EnAttente », le premier administrateur (`CEREBRO_ADMIN_*`), le certificat HTTPS auto-signé, la clé GPG des dépôts et
la clé SSH de www-data (voir [Certificats et clés](#certificats-et-clés)). Rien n'est à préparer à la main.

La connexion se fait par **comptes locaux** (`CEREBRO_AUTH_MODE=local` ; `mixte` ajoute l'annuaire, `ldap` l'impose).
L'annuaire, la messagerie et les serveurs VPN / proxy se règlent ensuite dans le `.env`, puis `docker compose up -d`
(serveur) ou `./local.sh restart` (poste).

### Sans le script (installation manuelle)

Les mêmes étapes que `install.sh`, faites à la main : utile pour comprendre ce que fait le script, pour l'adapter, ou
quand il ne peut pas tourner (dossiers, ports ou image imposés). **Poste de développement** : la procédure manuelle est
celle de [Poste de développement](#poste-de-développement) (`env.local.example` puis `local.sh`). Ci-dessous, le
**serveur** (commandes en root ou avec un compte du groupe `docker`).

**1. Récupérer le code et créer le `.env`**

```bash
git clone https://github.com/totorux/cerebro.git cerebro && cd cerebro
cp env.example .env && chmod 600 .env        # contient les mots de passe : jamais dans Git
```

**2. Remplacer le domaine d'exemple** (adresses, mails et base DN de l'annuaire) :

```bash
sed -i -e 's/DC=exemple,DC=fr/DC=mondomaine,DC=org/g' -e 's/exemple\.fr/mondomaine.org/g' .env
```

**3. Renseigner le `.env`** (une ligne `#VARIABLE=…` se décommente) :

| Variable | Valeur |
|---|---|
| `CEREBRO_DOMAIN` / `CEREBRO_URL` | domaine et nom court : `https://<CEREBRO_URL>.<CEREBRO_DOMAIN>` |
| `CEREBRO_DATA_DIR` | dossier des données sur l'hôte, ex. `/home/cerebro` |
| `MARIADB_DATA_DIR` / `MARIADB_INIT_DIR` | `<CEREBRO_DATA_DIR>/mysql-11.4` / `<CEREBRO_DATA_DIR>/echange/init-db` |
| `CEREBRO_IMAGE` | nom de l'image construite à l'étape 5, ex. `cerebro:2026.12` |
| `CEREBRO_AUTH_MODE` | `local` (l'annuaire se règle plus tard : `mixte` ou `ldap` + `EXTERNAL_AUTH_LDAP_*`) ; `EXTERNAL_AUTH_LDAP_DOMAIN_SRV` vide |
| `CEREBRO_ADMIN_LOGIN` / `CEREBRO_ADMIN_PASSWORD` | premier administrateur, créé au premier démarrage |
| `APP_SECRET` | `openssl rand -hex 32` |
| `MARIADB_ROOT_PASSWORD`, `CEREBRO_MYSQL_PASSWORD`, `CEREBRO_RECUP_PWD`, `LOCAL_SSH_USER_PASSWORD` | mots de passe aléatoires, ex. `tr -dc A-Za-z0-9 < /dev/urandom \| head -c 24` |
| `CEREBRO_SSH_PORT` | port de l'hôte pour le SSH du conteneur, ex. `2222` si l'hôte utilise déjà le 22 |

**4. Créer les dossiers des données** (même valeur que `CEREBRO_DATA_DIR`) :

```bash
DONNEES=/home/cerebro
for d in public repo ssh ssh-user ssh-www-data apt-cacher cert gnupg echange/init-db logs/apache2 \
         etat/repo-manager etat/cerebro-cli etat/cerebro-keys etat/version sauvegardes mysql-11.4; do
    mkdir -p "$DONNEES/$d"
done
```

**5. Construire l'image** (même nom que `CEREBRO_IMAGE` ; quelques minutes la première fois) :

```bash
docker build -t cerebro:2026.12 --build-arg CEREBRO_COMMIT="$(git rev-parse --short HEAD)" .
```

Le numéro `année.mois.build` est attribué au premier démarrage ; `--build-arg CEREBRO_VERSION=…` en impose un (voir
[Version](#version-et-page--à-propos-)). `CEREBRO_COMMIT` est facultatif (affiché sur la page À propos).

**6. Démarrer et attendre la fin du premier démarrage** (migrations, certificat, clés) :

```bash
docker compose up -d                        # docker-compose.yml seul, comme sur Komodo
docker compose logs -f cerebro              # Ctrl+C quand Cerebro est prêt
```

Pendant ce temps, `https://<CEREBRO_URL>.<CEREBRO_DOMAIN>` affiche la page « Cerebro démarre… ». Connexion ensuite avec
`CEREBRO_ADMIN_LOGIN` / `CEREBRO_ADMIN_PASSWORD` (certificat auto-signé : l'accepter, ou déposer le vôtre dans
`<CEREBRO_DATA_DIR>/cert`).

**7. Démonstration (facultatif, base vide seulement).** Pour une maquette, mettre avant l'étape 6
`CEREBRO_TOOLS_STATUS=dev` (rien n'est envoyé aux serveurs VPN / proxy) et `EXIM_CONFIGTYPE=none` (aucun mail), garder
`CEREBRO_STATUS=prod`, puis, une fois Cerebro prêt :

```bash
docker exec -it -u www-data cerebro-webapp-git php /var/www/cerebro/bin/console cerebro:demo
```

Rétablir `CEREBRO_TOOLS_STATUS` et `EXIM_CONFIGTYPE` avant un vrai usage, puis `docker compose up -d`.

### Le `.env`

`env.example` est le modèle commenté de toutes les variables (secrets vides). Seule une quarantaine de variables y sont
actives ; les lignes `#VARIABLE=valeur` sont facultatives et montrent leur valeur par défaut. L'entrypoint déduit le reste :

| Réglage | Valeur par défaut |
|---|---|
| `CEREBRO_CERT_PEM` / `CEREBRO_CERT_KEY` | `$CEREBRO_URL.$CEREBRO_DOMAIN.pem` / `.key` |
| `CEREBRO_MYSQL_DB` / `CEREBRO_MYSQL_LOGIN` | `cerebro` |
| `CEREBRO_MAIL` (et tous les destinataires de mails) | `root@$CEREBRO_DOMAIN` |
| Annuaire des imports `EXTERNAL_LDAP_*` (serveur, port, chiffrement, compte, mot de passe, base) | ceux de la connexion `EXTERNAL_AUTH_LDAP_*` (et inversement) |
| Base DN de l'annuaire | déduite du domaine : `exemple.fr` → `DC=exemple,DC=fr` |
| Port de l'annuaire | 636 avec `ssl`, sinon 389 |
| `SMB_PERSO_SERVER` / `SMB_DOMAIN` (partage personnel des postes) | `m-smb.$CEREBRO_DOMAIN` / premier mot du domaine |
| `OVPN_SERVER`, `OVPN_LOGIN`, `OVPN_REMOTE_COMMAND` | ceux du proxy (`PROXY_*`) |
| `REPO_MAIN_SITE` (site du dépôt principal dans « Réseau - site ») | `PRINCIPAL` — **installation existante** : mettre l'ancien nom du site principal (avant : écrit en dur) |

L'annuaire n'est obligatoire qu'avec `CEREBRO_AUTH_MODE=ldap` ou `mixte` ; la base externe (`EXTERNAL_DB_*`) est
facultative. Un `.env` complet existant continue de fonctionner tel quel : une variable renseignée l'emporte toujours.

Ne jamais écrire une valeur secrète dans ce dépôt (README, `env.example`…).

### Poste de développement

Pour tester une modification avant de la pousser : l'image est construite depuis la copie de travail et le code est
monté dans le conteneur. `./install.sh --dev [--demo]` fait tout en une fois ; étape par étape :

```bash
cp env.local.example .env     # configuration du poste (à ne jamais pousser)
./local.sh init               # dossiers ./local-data, mots de passe, construction de l'image
./local.sh up                 # https://localhost:8443 (admin / CEREBRO_ADMIN_PASSWORD du .env)
./local.sh demo               # données de démonstration (base vide) ; passe Symfony en prod
```

- **Modifier le code** (`src`, `templates`, `translations`, `config`, `migrations`, `public/css`, `public/js`) : visible
  au rechargement de la page, sans reconstruire (dossiers montés, mode dev de Symfony).
- **Reconstruire** (`./local.sh build`) seulement après un changement de `composer.json`/`composer.lock`, du `Dockerfile`
  ou de `rootfs/`.
- **Base de données** : vide au premier démarrage. Pour partir d'une copie de la production : déposer le
  `.sql`/`.sql.gz` dans `./local-data/init-db` avant le premier démarrage, ou plus tard `./local.sh db-import fichier.sql.gz`.
  Console SQL : `./local.sh db` (ou `./local.sh db -e "SHOW TABLES"`) ; comme sur le serveur, la base n'est pas
  joignable depuis le poste.
- **Sans risque pour la production** (voir le tableau ci-dessus). La connexion par l'annuaire (`mixte`) ne fonctionne que
  sur le réseau de l'entreprise ; l'administrateur local fonctionne partout.
- Autres commandes : `./local.sh logs | shell | console <commande> | restart | down | reset | ps`.
- Clés : `./local.sh keys help` ; `./local.sh client-check` montre ce qu'un cerebro-cli 86 obtient de ce serveur.

`docker-compose.local.yml` complète `docker-compose.yml`, qui ne change pas pour Komodo. `./local-data` est ignoré par
Git et par la construction de l'image.

Une fois la modification validée : commit et push sur GitLab, puis Build et Deploy dans Komodo comme d'habitude.

### Serveur de production avec Komodo

La stack est déployée par Komodo (Build de l'image, puis Deploy, qui recrée le conteneur). Déclarer dans Komodo, en
**secret**, puis référencer dans l'Environment sous la forme `[[NOM]]` : `MARIADB_ROOT_PASSWORD`,
`CEREBRO_MYSQL_PASSWORD`, `CEREBRO_RECUP_PWD`, `EXTERNAL_AUTH_LDAP_PASSWORD`, `EXTERNAL_LDAP_PASSWORD`,
`EXTERNAL_DB_PASSWORD`, `LOCAL_SSH_USER_PASSWORD`, ainsi que `APP_SECRET` (`openssl rand -hex 32`).

En production, remplacer le certificat auto-signé par celui de l'entreprise et conserver les volumes existants (voir
[Volumes persistants](#volumes-persistants)).

### Données de démonstration

Collectivité fictive « Communauté du Val de Brume », sans aucune donnée réelle (captures d'écran, présentation,
développement, tests) : 3 sites, 7 bureaux, 8 services + EnAttente, 60 utilisateurs, 40 postes, 12 imprimantes,
partages, applications, réglages de bureau, accès TSE, VPN, tokens, certificats, journal. Chargement uniquement dans une
**base vide** (la commande refuse sinon), via `install.sh --demo`, `./local.sh demo` ou :

```bash
docker exec -it -u www-data cerebro-webapp-git php /var/www/cerebro/bin/console cerebro:demo
```

Exemples : utilisateur `amartin`, poste `VB-FIN-01`, arrivées en attente `nouveau.agent1` à `3` (le partage
`transfert-arrivees` du groupe EnAttente n'est servi qu'à `nouveau.agent1`, qui l'a reçu explicitement).
Tests automatiques : `tests/DemoTest.php` charge la démonstration dans une base de test MariaDB vide puis parcourt
toutes les pages et l'API des postes.

### Contrôler une installation neuve

Sur le serveur, sans toucher à la production :

```bash
cd /chemin/de/la/stack                  # dossier contenant docker-compose.yml et .env
sudo ./test-installation-vide.sh        # --garder pour examiner la Stack de test ensuite
```

Le script monte une Stack isolée (projet `cerebro-test-vide`, ports 18080/18443/12222, base vide, même image), vérifie
démarrage, certificats et clés, schéma, pages web et API des postes, charge la démonstration, puis supprime tout.

---

## Contenu du dépôt

| Chemin | Rôle |
|---|---|
| `Dockerfile` | Construction de l'image (application `cerebro/` + `rootfs/`) |
| `cerebro/` | Application Symfony |
| `rootfs/` | Fichiers copiés dans l'image (entrypoint, scripts `/tools`, repo-manager, modèles de configuration, client cerebro-cli) |
| `docker-compose.yml` | Services `cerebrodb-git` et `cerebro` (conteneurs `cerebrodb-git`, `cerebro-webapp-git`) ; MariaDB sur un réseau interne réservé à Cerebro |
| `docker-compose.local.yml` | Complément pour le poste de développement |
| `env.example` / `env.local.example` | Modèles commentés du `.env` (serveur / poste ; secrets vides) |
| `install.sh`, `local.sh`, `test-installation-vide.sh` | Installation, poste de développement, contrôle d'une installation neuve |

---

## Exploitation

### Démarrage du conteneur

L'entrypoint génère à partir du `.env` :

- `/var/www/cerebro/.env.local` (Symfony) ;
- `/etc/cerebro/cerebro.env` (scripts lancés par cron et sudo) ;
- `/etc/repo-manager/conf`, la configuration Apache, Exim et la crontab root.

Il crée ensuite les certificats et clés manquants, sauvegarde la base (`MYSQL_BACKUP_DIR`), passe les migrations et
prépare le cache. Le code de l'application est recopié depuis l'image.

**Page d'attente** : Apache est lancé dès la configuration faite et sert à toute adresse une page « Cerebro démarre… »
(code 503, `Retry-After`) qui affiche l'étape en cours et se recharge seule quand Cerebro est prêt. En cas d'échec, elle
l'indique (détail dans `docker logs cerebro-webapp-git`). Les postes reçoivent le même 503 et réessaient plus tard. Cette
page statique (sans PHP ni base, `rootfs/opt/cerebro-docker/attente/`, règles dans `templates/apache/cerebro.conf`)
sert aussi quand PHP ne répond pas.

**Mode maintenance** (restauration, intervention) :

```bash
docker exec cerebro-webapp-git sh -c 'echo "Restauration en cours, retour vers 14 h." > /run/cerebro/maintenance'  # texte facultatif
docker exec cerebro-webapp-git rm /run/cerebro/maintenance                                                        # fin
```

Il reste actif après un `docker restart`, pas après un Deploy (qui recrée le conteneur).

### Volumes persistants

| Volume | Contenu |
|---|---|
| `public/` (`${CEREBRO_DATA_DIR}/public`) | Données publiques et dépôts ; seuls les scripts `public/debs/*.sh` y sont remis à jour depuis l'image. Non sauvegardé par les scripts de sauvegarde |
| `cert/` | Certificat HTTPS, clé publique des dépôts, état des rotations (`cert/cerebro-keys/`) |
| `gnupg/` | Trousseau GPG de root (clé de signature des dépôts) |
| `ssh-www-data/` | Clé SSH de pilotage des serveurs VPN / proxy / WireGuard |
| `etat/` | État gardé hors base : bilans « Vérifier / compléter » et de suppression des distributions (`repo-manager`), paquets cerebro-cli construits (`cerebro-cli`), état et journal de la page des clés (`cerebro-keys`), historique des versions (`version`). Sans lui, ces informations repartent de zéro à chaque Deploy |
| `${CEREBRO_DATA_DIR}/sauvegardes` | Sauvegardes de la base |

Sur le serveur de production, garder les volumes `cert/`, `gnupg/`, `ssh-www-data/` et `etat/` existants.

### Ports

| Variable | Défaut | Port dans le conteneur |
|---|---|---|
| `CEREBRO_HTTP_PORT` | 80 | 80 |
| `CEREBRO_HTTPS_PORT` | 443 | 443 |
| `CEREBRO_SSH_PORT` | 22 | 22 (sshd) |
| `APT_CACHE_PORT` | 19999 | 19999 (apt-cacher-ng) |

Ces variables choisissent le port publié sur l'hôte ; à l'intérieur, les services écoutent sur leur port standard. Si
l'hôte a déjà son sshd sur 22, prendre par exemple `CEREBRO_SSH_PORT=2222`, puis `ssh -p 2222 <compte>@<serveur>`
(un Deploy suffit, l'image n'est pas à reconstruire).

### Base de données

MariaDB est sur le réseau Docker interne `cerebro-db` (`internal: true`) : seul le conteneur Cerebro y a accès, aucun
port n'est publié sur l'hôte et la base n'a pas d'accès à l'extérieur. phpMyAdmin a été retiré.

- **Console SQL** : `docker exec -it cerebrodb-git mariadb -u root -p`
- **Sauvegarde quotidienne** (entre 22 h et minuit, depuis le conteneur Cerebro) : `/tools/sauv-cerebro.sh` écrit
  `cerebro_AAAA-MM-JJ_HHhMM.sql.gz` dans `${CEREBRO_DATA_DIR}/sauvegardes` (`/var/backups/cerebro` dans le conteneur) et
  garde les 3 dernières (`CEREBRO_BACKUP_RETENTION`). Le dump est vérifié (intact et complet) avant toute rotation ;
  journal : `sauvegarde.log` dans le même dossier. Une sauvegarde est aussi faite à chaque démarrage, avant les migrations.
- **Sauvegarde à la demande** : `docker exec cerebro-webapp-git /tools/sauv-cerebro.sh`
  (ou dump brut : `docker exec cerebrodb-git sh -c 'mariadb-dump -u root -p"$MARIADB_ROOT_PASSWORD" --single-transaction cerebro' > cerebro.sql`)
- **Restauration** :
  ```bash
  docker exec -it cerebro-webapp-git /tools/restaure-cerebro.sh        # liste numérotée des sauvegardes
  docker exec -it cerebro-webapp-git /tools/restaure-cerebro.sh 2      # ou le nom du fichier
  ```
  Le script contrôle la sauvegarde, demande de taper son nom pour confirmer, active le mode maintenance, sauvegarde la
  base actuelle (`avant-restauration_….sql.gz`), remplace la base, passe les migrations puis désactive le mode
  maintenance. En cas d'échec, le mode maintenance reste actif et la commande pour revenir en arrière est affichée.

### Messagerie (Exim du conteneur)

Le conteneur embarque Exim (`exim4-daemon-light`), par défaut en **satellite** : il n'accepte que les mails locaux
(`127.0.0.1`, commande `sendmail`) et les transmet tous au relais SMTP de l'entreprise. L'entrypoint régénère la
configuration à chaque démarrage (`/etc/exim4/update-exim4.conf.conf`, `/etc/mailname`, `/etc/email-addresses`), lance
`update-exim4.conf` puis `service exim4 start`.

| Variable | Rôle |
|---|---|
| `EXIM_CONFIGTYPE` | `dc_eximconfig_configtype` : `satellite` (défaut), `smarthost`, `internet`, `local` ou `none` (aucun envoi) |
| `EXIM_LOCAL_INTERFACES` | `dc_local_interfaces` : adresses d'écoute (défaut `127.0.0.1` ; plusieurs : `'127.0.0.1 ; ::1'`) |
| `EXIM_READHOST` | `dc_readhost` : domaine des adresses locales (défaut `CEREBRO_DOMAIN`) |
| `EXIM_SMARTHOST` | `dc_smarthost` : relais SMTP, ex. `mailhost.exemple.fr` (autre port : `'relais::587'`). Défaut : `CEREBRO_SMTP` (ancien nom). **Vide en satellite ou smarthost = aucun envoi** |
| `CEREBRO_DOMAIN` | `/etc/mailname` |
| `CEREBRO_MAIL` | Remplace `root` comme expéditeur (`/etc/email-addresses`) ; destinataire par défaut des rapports |
| `CEREBRO_HOSTNAME` | Hostname du conteneur (vide = `CEREBRO_URL`) : expéditeur des auto-update `<nom>@CEREBRO_DOMAIN` |
| `INTEGRITY_MAIL_TO` / `INTEGRITY_MAIL_FROM` | Rapport d'intégrité des dépôts (vide = `CEREBRO_MAIL`) |
| `AUTO_UPDATE_MAIL_TO` / `AUTO_UPDATE_MAIL_FROM` | Récapitulatif des auto-update (vide = `CEREBRO_MAIL` ; l'expéditeur doit être accepté par le relais) |
| `JOURNAL_RETENTION_JOURS` | Conservation du journal général en jours (défaut 365, 0 = illimitée) ; purge nocturne `cerebro:journal:purger`, qui y recopie aussi les bilans de vérification des distributions et les événements des clés |

Le relais doit accepter sans authentification les mails venant de l'adresse IP du **serveur Docker**, avec les
expéditeurs `CEREBRO_MAIL` et `<nom de la machine>@CEREBRO_DOMAIN`.

Contrôles dans le conteneur (`docker exec -it cerebro-webapp-git bash`) :

```bash
exim -bV | head -3                                   # version et configuration lue
exim -bt contact@exemple.fr                          # routage : doit passer par EXIM_SMARTHOST
echo "Test Cerebro" | mail -s "Test Exim" -r "$(hostname)@exemple.fr" vous@exemple.fr
exim -bp                                             # file d'attente (vide si envoyé)
tail -f /var/log/exim4/mainlog                       # « => ... R=smarthost » puis « Completed »
exim -qff                                            # renvoyer immédiatement la file d'attente
```

### Mode des scripts `/tools`

Les scripts `/tools` sont en **dev par défaut**, quel que soit `CEREBRO_STATUS` : ils ne passent en prod que si le
`.env` contient explicitement `CEREBRO_TOOLS_STATUS=prod` (et restent en dev si `CEREBRO_STATUS=dev`). Le démarrage
affiche un avertissement en mode dev.

| Script | En dev |
|---|---|
| `gestion_symfony_proxy.sh` | Aucune commande envoyée aux serveurs VPN / proxy : simulation dans `/tmp/symfony/symfony_2_proxy.log` (préfixe `[DEV]`) |
| `check_repo_integrity.sh` | Contrôle complet, mais rapport non envoyé par mail (comme `-n`) |
| `sauv-cerebro.sh` | Comme en prod (la rétention s'applique dans tous les modes) |

---

## Certificats et clés

### Création automatique

Au démarrage, le conteneur crée ce qui manque dans les volumes ; ce qui existe déjà n'est **jamais** modifié.

| Élément | Emplacement (volume) | Créé si absent |
|---|---|---|
| Certificat HTTPS | `cert/$CEREBRO_CERT_PEM` et `cert/$CEREBRO_CERT_KEY` | Auto-signé, 825 jours, pour Cerebro, les deux dépôts, `localhost` et `127.0.0.1`. **En production : le remplacer par le certificat de l'entreprise** (mêmes noms de fichiers) |
| Clé GPG de signature des dépôts | `gnupg/` (trousseau de root) | RSA 4096 sans expiration, nom `REPO_GPG_NAME` / adresse `REPO_GPG_EMAIL` (défaut « Cerebro » / `CEREBRO_MAIL`) |
| Clé publique des dépôts | `cert/$REPO_GPG_KEY_FILE` | Exportée depuis le trousseau (installée sur les postes) |
| Clé SSH de www-data | `ssh-www-data/id_rsa` | RSA 4096, pour piloter les serveurs VPN / proxy / WireGuard ; **la clé publique est affichée dans le journal de démarrage** (voir [Serveurs VPN](#serveurs-vpn-proxy-et-wireguard)) |

Une **nouvelle clé GPG** rend les dépôts illisibles pour les postes qui ont l'ancienne : pour en changer, passer par la
rotation de la page « Clés du serveur ».

### Page « Clés du serveur »

Menu **Certificats › Clés du serveur** (droit « Clés et certificats du serveur ») : état du certificat HTTPS, de la clé
GPG des dépôts custom et de la clé SSH de Cerebro, rotations pas à pas et renouvellements d'urgence. Les opérations sont
faites en root par `/var/repo/cerebro-keys` (lancé par `sudo`, détaché) ; Cerebro n'a jamais accès aux clés privées.
Les alertes d'expiration (60, 30, 15, 7 jours) s'affichent sur l'accueil et partent par mail. En ligne de commande dans
le conteneur : `/var/repo/cerebro-keys help`.

**Paquet `cerebro-keyring`** (généré par Cerebro, déposé dans les debs de chaque distribution, publié par les dépôts
custom) : trousseau GPG des dépôts custom (`/usr/share/keyrings/cerebro-archive-keyring.gpg`) et autorités HTTPS de
Cerebro (`/usr/share/cerebro-keyring/cerebro-ca.pem`, ajoutées au magasin système). La version 1 reprend l'existant.

**Rotation sans interruption** (clé GPG ou certificat HTTPS, une à la fois) :

| Étape | Serveur | Postes |
|---|---|---|
| 1. Préparation | Nouvelle clé / nouveau certificat créé, rien d'actif | Rien ne change |
| 2. Diffusion | Dépôts signés par les **deux** clés ; paquet avec l'ancienne **et** la nouvelle | Reçoivent le paquet par apt (mettre à jour les dépôts custom testing puis stable) |
| 3. Bascule | Nouvelle clé seule / nouveau certificat actif (rechargement Apache sans coupure) | Déjà prêts |
| 4. Fin | Ancienne clé archivée, paquet sans l'ancienne | — |

La bascule n'est possible que lorsque `CEREBRO_KEYS_ADOPTION` % des postes actifs (`CEREBRO_KEYS_ADOPTION_DAYS`) ont la
nouvelle version, d'après leurs signalements (page « Postes et versions ») ; on peut la forcer en tapant BASCULER.
Un certificat émis par l'AC interne de Cerebro est renouvelé automatiquement, sans impact pour les postes.

**Compromission** (motif + mot URGENCE, journalisé) : clé GPG remplacée et diffusée immédiatement (le paquet ne contient
plus que la nouvelle) ; certificat remplacé immédiatement s'il est déjà reconnu par les postes ; clé SSH remplacée même
si un serveur ne répond pas. Les postes qui ne valident plus le dépôt custom récupèrent cerebro-keyring par HTTPS.

**Côté postes, cerebro-cli 86** (compatible avec un serveur qui n'a pas encore ces pages) : signale sa version, passe
sur le fichier de confiance de cerebro-keyring après un test réussi, ajoute `signed-by` à la ligne custom quand le
trousseau la valide, secours par HTTPS. `keyring_mode=off` dans `cerebro-config` désactive tout cela sur un poste.

---

## Serveurs VPN, proxy et WireGuard

Cerebro pilote chaque serveur par `ssh` avec le compte `WG_*_LOGIN` / `PROXY_LOGIN` / `OVPN_LOGIN` (commande en `sudo`),
puis récupère le fichier du client par `scp` **sans sudo** : QR code `<login>.png` (WG GSM), `<login>.conf` (WG PC),
`<login>.ovpn` ou `.conf` (OpenVPN).

- **Clé SSH** : ajouter la clé publique de www-data (affichée au démarrage) dans `~/.ssh/authorized_keys` du compte
  distant sur chaque serveur. Sans `config` existant, la clé d'un serveur est acceptée à la première connexion (`accept-new`).
- **Droits** : le compte distant doit pouvoir **traverser** les dossiers jusqu'au fichier (droit `x`) et le lire. Exemple
  WireGuard : `chmod 711 /etc/wireguard /etc/wireguard/clients` (traverser sans lister) ; garder en 600 les fichiers
  secrets (`wg0.conf`, clés privées). Un `.conf` client à récupérer (WG PC) doit être lisible par le compte distant :
  groupe dédié, ou copie dans un dossier lisible (`WG_PC_REMOTE_FOLDER`).
- **Diagnostic** : réponse de chaque serveur (code, message) dans `/tmp/symfony/symfony_2_proxy.log` du conteneur ; en
  cas de refus, Cerebro l'affiche aussi à l'écran. `scp` répond « No such file or directory » aussi quand un dossier
  n'est pas traversable.
- Un fichier absent est redemandé chaque seconde, 5 fois (`WG_COPY_TRIES`), au cas où le serveur ne l'a pas encore écrit.

---

## Dépôts, distributions et cerebro-cli

### Ajouter une distribution

**Gestion globale › OS pris en charge** : le nom suit le format `Système_NomDeCode_Version` (ex. `Ubuntu_Noble_24.04`,
`Debian_Trixie_13`), lu par tous les scripts. À la création, Cerebro lance
`repo-manager.sh -c --cerebro_action prepare_dist --distname <nom>`, qui crée ou vérifie, sans risque de relance :
`public/debs/<nom>` et les dossiers des scripts auto-update, le lien `folder_custom_deb`, les dépôts custom testing et
stable (vides mais exportés et signés), l'amorçage du cache apt-cacher-ng pour les suites de la distribution et le dépôt
de cerebro-keyring. Le bilan s'affiche dans la liste (bouton « Vérifier / compléter » pour relancer). Mettre ensuite à
jour le testing public pour qu'il inclue la nouvelle distribution.

### Scripts auto-update

Sur la même page, chaque distribution montre son script (image Docker ou téléversé) et sa planification.

- Un script téléversé est contrôlé (syntaxe bash, fins de ligne Unix, ligne `dists="…"` de la distribution) et conservé
  dans `public/debs/auto-update.d/`. **Un seul script par distribution** : le téléversement remplace le script actuel.
- Chaque script a son jour (choisi par son nom) et son heure ; sans planification enregistrée, c'est celle du `.env`
  (`AUTO_UPDATE_SCRIPT`, `AUTO_UPDATE_DAY`, `AUTO_UPDATE_TIME`).
- Le lanceur `/opt/cerebro-docker/bin/auto-update-tick.php` (cron chaque minute) démarre les scripts à l'heure dite, l'un
  après l'autre ; `--list` affiche la planification, `--run <script>` lance un script tout de suite.
  Sortie : `public/debs/log/cron_auto_update.log`.

### Paquet cerebro-cli

**Deb Repository › Paquet cerebro-cli** (droit « Paquet cerebro-cli ») : construit à partir du modèle de l'image
(`/opt/cerebro-docker/cerebro-cli`) avec les seuls modules des menus actifs de « Statut de Cerebro » (imprimantes,
partages, VPN selon le type actif, certificats, tokens, bureau, applications, dépôts ; accès, mot de passe et
cerebro-keyring toujours inclus).

- Les dépendances suivent les modules (cups-client, autofs et cifs-utils, openvpn, wireguard-tools, libnss3-tools…).
- Avant la construction : contrôle de la syntaxe de tous les scripts, des fichiers du socle et des modules.
- Version `année.mois.build` (ex. 2026.11.1, build remis à 1 chaque mois) ; le paquet est déposé dans les debs de chaque
  distribution et inscrit.
- Sur les postes, la mise à jour désactive proprement les modules retirés ; sans le module token, elle enlève les lignes
  PAM U2F et rétablit pam_unix (sauvegarde `common-auth.cerebro-token.bkp`).

### Préchauffage et nettoyage du cache apt-cacher-ng

Le testing public est une copie du cache apt-cacher-ng : les index viennent d'Ubuntu/Debian en entier, mais le pool ne
contient que les fichiers déjà téléchargés. Pour qu'aucun poste ne tombe sur un fichier annoncé mais absent (404),
`repo-manager.sh` préchauffe le cache **avant** chaque publication du testing, et chaque nuit (`warm_nightly`, cron vers
3-4 h : mirroring, préchauffage, nettoyage) :

1. nouvelles dépendances des paquets déjà en cache (ex. nouveau noyau : le méta-paquet `linux-generic-hwe` est en cache,
   sa nouvelle version dépend de `linux-image-<nouvelle ABI>`) ;
2. paquets de la liste de référence `ref_packages/<distribution>.list` (facultative) ;
3. dépendances des paquets custom.

Seules les versions apparues depuis le dernier passage sont traitées (rien si les index n'ont pas changé) ; les
dépendances sont calculées par lots sans téléchargement (`apt --print-uris`) et les fichiers absents sont téléchargés en
parallèle (`warm_parallel`, 6 par défaut, dans `/etc/repo-manager/conf`). Un fichier impossible à récupérer est signalé
par mail et retenté au passage suivant. Journal : `/var/log/repo-manager-warm.log`.

**Place disque** : le testing public, sa sauvegarde `-bkp` et le stable sont construits par **liens physiques** (un
fichier identique n'existe qu'une fois). Le lien n'est possible qu'à l'intérieur d'un même volume Docker : le cache
apt-cacher-ng et `/var/www/repository` étant deux volumes, le testing reste une copie du cache, mais sa sauvegarde et le
stable lui sont liés. Les index (`dists/`) restent de vraies copies, car apt-cacher-ng les réécrit en place. Au premier
passage, les anciennes copies sont converties en liens (`hardlink`, util-linux) : le testing à sa reconstruction, le
stable à sa publication.

**Nettoyage** : chaque nuit, après le préchauffage, apt-cacher-ng supprime les fichiers qu'aucun index ne référence plus
depuis `ExThreshold` jours (4, dans `acng.conf`), en pratique les anciennes versions. Le testing suit à sa prochaine mise
à jour ; le stable garde sa propre copie de ce qu'il publie. Désactivation : `acng_expire_enabled="0"`.

---

## Version et page « À propos »

**Numéro de version** `année.mois.build` (ex. 2026.11.4), affiché en bas du menu de gauche et sur la page **À propos**
(`/a-propos`, réservée aux utilisateurs connectés : version, date de construction, licence avec son texte complet,
composants tiers lus dans `composer.lock` et `VERSIONS.txt`). Rien n'est affiché sur la page de connexion.

- Chaque construction de l'image (Komodo › Builds) reçoit une identité (`/opt/cerebro/BUILD`) ; au **premier démarrage**
  de cette image, l'entrypoint lui attribue le numéro suivant du mois de construction (build remis à 1 chaque mois). Une
  image déjà vue garde son numéro (retour arrière). Historique : `etat/version/historique`. Une construction sans
  changement réutilise le cache Docker : même image, même numéro.
- **Imposer un numéro** : argument de construction `CEREBRO_VERSION=3.0.0` (Komodo › Builds › Build Args).
- **Commit Git** (facultatif, `.git` n'est pas envoyé à la construction) : argument `CEREBRO_COMMIT=<hash>`, affiché sur
  la page À propos s'il est fourni.
- **Lien « Code source »** : `CEREBRO_SOURCE_URL` dans le `.env` (vide : pas de lien), à renseigner quand le dépôt sera
  public — obligation de l'AGPL pour qui met en service une version modifiée.

---

## Licence

Cerebro est un logiciel libre, distribué sous **GNU Affero General Public License v3.0 ou toute version ultérieure**
(`AGPL-3.0-or-later`) ; le texte complet est dans le fichier [`LICENSE`](LICENSE).

```
Cerebro — Copyright (C) 2026 Benoit Schneider & contributeurs de Cerebro

Ce programme est un logiciel libre : vous pouvez le redistribuer et/ou le modifier selon les termes de la
GNU Affero General Public License publiée par la Free Software Foundation, version 3 ou (à votre choix)
toute version ultérieure. Il est distribué SANS AUCUNE GARANTIE ; voir le fichier LICENSE pour les détails.
```

En pratique :

- vous pouvez utiliser, copier, modifier et redistribuer Cerebro librement ;
- si vous redistribuez une version modifiée, elle doit rester sous AGPL-3.0, avec son code source ;
- si vous faites tourner une version modifiée **en service** (des utilisateurs s'y connectent par le réseau), vous devez
  leur donner accès au code source de cette version (article 13 de l'AGPL).

Le logo (cerveau en circuit imprimé) et le client des postes **cerebro-cli** (`rootfs/opt/cerebro-docker/cerebro-cli`)
font partie du projet et suivent la même licence. Le paquet cerebro-cli installe sa licence sur les postes, à
l'emplacement standard Debian `/usr/share/doc/cerebro-cli/copyright`.

**Composants tiers** : les bibliothèques embarquées gardent leur propre licence, toutes compatibles avec l'AGPL —
dépendances PHP (`cerebro/composer.lock` : MIT et BSD-3-Clause, dont Symfony et Doctrine) et bibliothèques web
(`cerebro/public/assets/vendor/VERSIONS.txt` : AdminLTE, Bootstrap, Bootstrap Icons, DataTables, jQuery, Chart.js,
Select2, pdfmake, OverlayScrollbars, jszip sous MIT ; Bootstrap Duallistbox sous Apache-2.0 ; Font Awesome Free : code
MIT, icônes CC BY 4.0, polices SIL OFL 1.1 ; Source Sans 3 : SIL OFL 1.1).
