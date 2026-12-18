# Cerebro

*[Version française](README.md)*

Cerebro is a self-hosted platform for managing a local authority's IT fleet, deployed as a Docker stack. It brings
together the administration of users, computers and access rights, and handles software distribution to Linux
computers.

It only manages the configuration of workstations: for now, it does not manage the configuration of servers
(Active Directory, file shares).

Originally developed with Symfony 4, then updated and fixed with the Claude AI.

## Main features

- **Inventory and assignments**: users, computers, printers, sites, offices and departments. Each can be assigned
  network shares, applications, desktops, TSE sessions, tokens, certificates and SSH keys. Users and computers can be
  imported from Active Directory or an LDAP directory.
- **Computer API (`/visu`)**: computers call it to fetch their own configuration (shares, printers, applications,
  locking, repository state, etc.). An unknown computer or user gets an empty answer (no error).
- **Remote access**: creation and removal of WireGuard (mobile and PC), OpenVPN and proxy access, over SSH on the VPN
  servers. Configuration files and QR codes are fetched automatically, and the administrator sees the errors returned
  by the servers.
- **Debian/Ubuntu repositories**: one APT repository per supported distribution (e.g. `Ubuntu_Noble_24.04`,
  `Debian_Trixie_13`), with public and custom suites, each in a testing and a stable channel, signed by a GPG keyring.
  The apt-cacher-ng cache is warmed up every night (no 404 errors on the computers) and hard links save disk space.
- **Computer tooling**: a `cerebro-cli` Debian package built for each organisation, whose modules (access, password,
  keyring, U2F token, VPN…) follow the enabled features, and auto-update scripts uploaded and scheduled per
  distribution.

## Technical stack

Debian 13, PHP 8.4 (PHP-FPM and Apache), Symfony 7.4 LTS, Doctrine ORM 3, MariaDB 11.4, AdminLTE 4 / Bootstrap 5
administration interface. All configuration goes through a single Docker `.env` file, from which the entrypoint
derives the Symfony, Apache, Exim, cron and script configurations.

---

## Installation

Requirements: Docker with `docker compose`, and bash (Linux, macOS, WSL or Git Bash).

### In one command (`install.sh`)

A single command installs Cerebro from a Git clone, on a **development workstation** or on a **server**, with or
without the **demonstration data**:

```bash
git clone https://github.com/totorux/cerebro.git cerebro && cd cerebro
./install.sh                                                     # questions: workstation or server, demo, domain…

# or without questions:
./install.sh --dev --demo                                        # workstation: https://localhost:8443
sudo ./install.sh --server --domain example.org --name cerebro   # server: https://cerebro.example.org
sudo ./install.sh --server --domain example.org --demo           # mock-up on a server, with the demo data
./install.sh demo                                                # demo data in an existing installation
```

The script messages follow the system language; `--lang fr|en` forces it.

| | Workstation (`--dev`) | Server (`--server`) |
|---|---|---|
| Configuration template | `env.local.example` | `env.example` |
| Image | built by `local.sh` from the working copy | built here (`cerebro:<Git tag or commit>`) |
| Code | mounted from the working copy (changes visible without rebuilding) | in the image |
| Compose files | `docker-compose.yml` + `docker-compose.local.yml` | `docker-compose.yml` alone, like a Komodo Stack |
| Mode | dev (prod with `--demo`), `/tools` scripts simulated, no mail, no auto-update job | prod (with `--demo`: `/tools` simulated and no mail) |
| Data | `./local-data` and a Docker volume for the database | `--data` (default `/home/cerebro`) |
| Ports | 8080 / 8443 / 2222 | 80 / 443, container SSH on 2222 (`--ssh-port`) |

The script:

1. refuses to run if a `.env` already exists (an installation is never overwritten);
2. creates the `.env` (mode 600, ignored by Git) with random passwords (MariaDB, `admin` administrator, `/visu`
   computers account, Symfony secret) and replaces the example domain with yours;
3. starts the stack and waits for the end of the first start;
4. loads the demonstration data if requested.

**On the first start**, the entrypoint creates everything that is missing: the schema (migrations), the "EnAttente"
group and office, the first administrator (`CEREBRO_ADMIN_*`), the self-signed HTTPS certificate, the repository GPG
key and the www-data SSH key (see [Certificates and keys](#certificates-and-keys)). Nothing needs to be prepared by
hand.

Login uses **local accounts** (`CEREBRO_AUTH_MODE=local`; `mixte` adds the directory, `ldap` enforces it). The
directory, mail and VPN / proxy servers are set up afterwards in the `.env`, then `docker compose up -d` (server) or
`./local.sh restart` (workstation).

### Without the script (manual installation)

The same steps as `install.sh`, done by hand: useful to understand what the script does, to adapt it, or when it
cannot run (imposed folders, ports or image). **Development workstation**: the manual procedure is the one in
[Development workstation](#development-workstation) (`env.local.example` then `local.sh`). Below, the **server**
(commands as root or with an account in the `docker` group).

**1. Get the code and create the `.env`**

```bash
git clone https://github.com/totorux/cerebro.git cerebro && cd cerebro
cp env.example .env && chmod 600 .env        # holds the passwords: never in Git
```

**2. Replace the example domain** (addresses, mails and directory base DN):

```bash
sed -i -e 's/DC=exemple,DC=fr/DC=mydomain,DC=org/g' -e 's/exemple\.fr/mydomain.org/g' .env
```

**3. Fill in the `.env`** (a `#VARIABLE=…` line can be uncommented):

| Variable | Value |
|---|---|
| `CEREBRO_DOMAIN` / `CEREBRO_URL` | domain and short name: `https://<CEREBRO_URL>.<CEREBRO_DOMAIN>` |
| `CEREBRO_DATA_DIR` | data folder on the host, e.g. `/home/cerebro` |
| `MARIADB_DATA_DIR` / `MARIADB_INIT_DIR` | `<CEREBRO_DATA_DIR>/mysql-11.4` / `<CEREBRO_DATA_DIR>/echange/init-db` |
| `CEREBRO_IMAGE` | name of the image built in step 5, e.g. `cerebro:2026.12` |
| `CEREBRO_AUTH_MODE` | `local` (the directory is set up later: `mixte` or `ldap` + `EXTERNAL_AUTH_LDAP_*`); `EXTERNAL_AUTH_LDAP_DOMAIN_SRV` empty |
| `CEREBRO_ADMIN_LOGIN` / `CEREBRO_ADMIN_PASSWORD` | first administrator, created on the first start |
| `APP_SECRET` | `openssl rand -hex 32` |
| `MARIADB_ROOT_PASSWORD`, `CEREBRO_MYSQL_PASSWORD`, `CEREBRO_RECUP_PWD`, `LOCAL_SSH_USER_PASSWORD` | random passwords, e.g. `tr -dc A-Za-z0-9 < /dev/urandom \| head -c 24` |
| `CEREBRO_SSH_PORT` | host port for the container SSH, e.g. `2222` if the host already uses 22 |

**4. Create the data folders** (same value as `CEREBRO_DATA_DIR`):

```bash
DONNEES=/home/cerebro
for d in public repo ssh ssh-user ssh-www-data apt-cacher cert gnupg echange/init-db logs/apache2 \
         etat/repo-manager etat/cerebro-cli etat/cerebro-keys etat/version sauvegardes mysql-11.4; do
    mkdir -p "$DONNEES/$d"
done
```

**5. Build the image** (same name as `CEREBRO_IMAGE`; a few minutes the first time):

```bash
docker build -t cerebro:2026.12 --build-arg CEREBRO_COMMIT="$(git rev-parse --short HEAD)" .
```

The `year.month.build` number is assigned on the first start; `--build-arg CEREBRO_VERSION=…` imposes one (see
[Version](#version-and-about-page)). `CEREBRO_COMMIT` is optional (shown on the About page).

**6. Start and wait for the end of the first start** (migrations, certificate, keys):

```bash
docker compose up -d                        # docker-compose.yml alone, as on Komodo
docker compose logs -f cerebro              # Ctrl+C once Cerebro is ready
```

Meanwhile, `https://<CEREBRO_URL>.<CEREBRO_DOMAIN>` shows the "Cerebro is starting…" page. Then log in with
`CEREBRO_ADMIN_LOGIN` / `CEREBRO_ADMIN_PASSWORD` (self-signed certificate: accept it, or put yours in
`<CEREBRO_DATA_DIR>/cert`).

**7. Demonstration data (optional, empty database only).** For a mock-up, set before step 6
`CEREBRO_TOOLS_STATUS=dev` (nothing is sent to the VPN / proxy servers) and `EXIM_CONFIGTYPE=none` (no mail), keep
`CEREBRO_STATUS=prod`, then, once Cerebro is ready:

```bash
docker exec -it -u www-data cerebro-webapp-git php /var/www/cerebro/bin/console cerebro:demo
```

Set `CEREBRO_TOOLS_STATUS` and `EXIM_CONFIGTYPE` back before real use, then `docker compose up -d`.

### The `.env`

`env.example` is the commented template of all variables (empty secrets). Only about forty variables are active in
it; the `#VARIABLE=value` lines are optional and show their default value. The entrypoint derives the rest:

| Setting | Default value |
|---|---|
| `CEREBRO_CERT_PEM` / `CEREBRO_CERT_KEY` | `$CEREBRO_URL.$CEREBRO_DOMAIN.pem` / `.key` |
| `CEREBRO_MYSQL_DB` / `CEREBRO_MYSQL_LOGIN` | `cerebro` |
| `CEREBRO_MAIL` (and all mail recipients) | `root@$CEREBRO_DOMAIN` |
| Import directory `EXTERNAL_LDAP_*` (server, port, encryption, account, password, base) | those of the login directory `EXTERNAL_AUTH_LDAP_*` (and vice versa) |
| Directory base DN | derived from the domain: `example.org` → `DC=example,DC=org` |
| Directory port | 636 with `ssl`, otherwise 389 |
| `SMB_PERSO_SERVER` / `SMB_DOMAIN` (computers' personal share) | `m-smb.$CEREBRO_DOMAIN` / first word of the domain |
| `OVPN_SERVER`, `OVPN_LOGIN`, `OVPN_REMOTE_COMMAND` | those of the proxy (`PROXY_*`) |
| `REPO_MAIN_SITE` (main repository site in "Network - site") | `PRINCIPAL` — **existing installation**: set the former name of the main site (previously hard-coded) |

The directory is only required with `CEREBRO_AUTH_MODE=ldap` or `mixte`; the external database (`EXTERNAL_DB_*`) is
optional. An existing complete `.env` keeps working as is: a variable that is set always wins.

Never write a secret value in this repository (README, `env.example`…).

### Development workstation

To test a change before pushing it: the image is built from the working copy and the code is mounted in the
container. `./install.sh --dev [--demo]` does everything at once; step by step:

```bash
cp env.local.example .env     # workstation configuration (never push it)
./local.sh init               # ./local-data folders, passwords, image build
./local.sh up                 # https://localhost:8443 (admin / CEREBRO_ADMIN_PASSWORD from .env)
./local.sh demo               # demonstration data (empty database); switches Symfony to prod
```

- **Changing the code** (`src`, `templates`, `translations`, `config`, `migrations`, `public/css`, `public/js`):
  visible when the page is reloaded, without rebuilding (mounted folders, Symfony dev mode).
- **Rebuild** (`./local.sh build`) only after a change to `composer.json`/`composer.lock`, the `Dockerfile` or
  `rootfs/`.
- **Database**: empty on the first start. To start from a copy of production: put the `.sql`/`.sql.gz` in
  `./local-data/init-db` before the first start, or later `./local.sh db-import file.sql.gz`. SQL console:
  `./local.sh db` (or `./local.sh db -e "SHOW TABLES"`); as on the server, the database cannot be reached from the
  workstation.
- **No risk for production** (see the table above). Directory login (`mixte`) only works on the company network; the
  local administrator works everywhere.
- Other commands: `./local.sh logs | shell | console <command> | restart | down | reset | ps`.
- Keys: `./local.sh keys help`; `./local.sh client-check` shows what a cerebro-cli 86 gets from this server.

`docker-compose.local.yml` complements `docker-compose.yml`, which does not change for Komodo. `./local-data` is
ignored by Git and by the image build.

Once the change is validated: commit and push to GitLab, then Build and Deploy in Komodo as usual.

### Production server with Komodo

The stack is deployed by Komodo (image Build, then Deploy, which recreates the container). Declare in Komodo, as
**secrets**, then reference in the Environment as `[[NAME]]`: `MARIADB_ROOT_PASSWORD`, `CEREBRO_MYSQL_PASSWORD`,
`CEREBRO_RECUP_PWD`, `EXTERNAL_AUTH_LDAP_PASSWORD`, `EXTERNAL_LDAP_PASSWORD`, `EXTERNAL_DB_PASSWORD`,
`LOCAL_SSH_USER_PASSWORD`, as well as `APP_SECRET` (`openssl rand -hex 32`).

In production, replace the self-signed certificate with the company one and keep the existing volumes (see
[Persistent volumes](#persistent-volumes)).

### Demonstration data

Fictitious local authority "Communauté du Val de Brume", with no real data (screenshots, presentations, development,
tests): 3 sites, 7 offices, 8 departments + EnAttente, 60 users, 40 computers, 12 printers, shares, applications,
desktop settings, TSE access, VPN, tokens, certificates, log. Loaded only into an **empty database** (the command
refuses otherwise), through `install.sh --demo`, `./local.sh demo` or:

```bash
docker exec -it -u www-data cerebro-webapp-git php /var/www/cerebro/bin/console cerebro:demo
```

Examples: user `amartin`, computer `VB-FIN-01`, pending arrivals `nouveau.agent1` to `3` (the `transfert-arrivees`
share of the EnAttente group is only served to `nouveau.agent1`, who was given it explicitly). Automated tests:
`tests/DemoTest.php` loads the demonstration data into an empty MariaDB test database, then goes through every page
and the computer API.

### Checking a new installation

On the server, without touching production:

```bash
cd /path/to/the/stack                   # folder holding docker-compose.yml and .env
sudo ./test-installation-vide.sh        # --garder to examine the test Stack afterwards
```

The script brings up an isolated Stack (project `cerebro-test-vide`, ports 18080/18443/12222, empty database, same
image), checks the start, certificates and keys, schema, web pages and computer API, loads the demonstration data,
then removes everything.

---

## Repository content

| Path | Role |
|---|---|
| `Dockerfile` | Image build (`cerebro/` application + `rootfs/`) |
| `cerebro/` | Symfony application |
| `rootfs/` | Files copied into the image (entrypoint, `/tools` scripts, repo-manager, configuration templates, cerebro-cli client) |
| `docker-compose.yml` | `cerebrodb-git` and `cerebro` services (containers `cerebrodb-git`, `cerebro-webapp-git`); MariaDB on an internal network reserved for Cerebro |
| `docker-compose.local.yml` | Complement for the development workstation |
| `env.example` / `env.local.example` | Commented `.env` templates (server / workstation; empty secrets) |
| `install.sh`, `local.sh`, `test-installation-vide.sh` | Installation, development workstation, new installation check |

---

## Operation

### Container start

From the `.env`, the entrypoint generates:

- `/var/www/cerebro/.env.local` (Symfony);
- `/etc/cerebro/cerebro.env` (scripts run by cron and sudo);
- `/etc/repo-manager/conf`, the Apache and Exim configuration and the root crontab.

It then creates the missing certificates and keys, backs up the database (`MYSQL_BACKUP_DIR`), runs the migrations and
prepares the cache. The application code is copied again from the image.

**Waiting page**: Apache is started as soon as the configuration is done and serves at any address a "Cerebro is
starting…" page (code 503, `Retry-After`) that shows the current step and reloads by itself when Cerebro is ready. On
failure, it says so (details in `docker logs cerebro-webapp-git`). Computers get the same 503 and try again later. This
static page (no PHP or database, `rootfs/opt/cerebro-docker/attente/`, rules in `templates/apache/cerebro.conf`) is
also served when PHP does not answer.

**Maintenance mode** (restore, intervention):

```bash
docker exec cerebro-webapp-git sh -c 'echo "Restore in progress, back around 2 pm." > /run/cerebro/maintenance'  # optional text
docker exec cerebro-webapp-git rm /run/cerebro/maintenance                                                       # end
```

It stays active after a `docker restart`, not after a Deploy (which recreates the container).

### Persistent volumes

| Volume | Content |
|---|---|
| `public/` (`${CEREBRO_DATA_DIR}/public`) | Public data and repositories; only the `public/debs/*.sh` scripts are refreshed from the image. Not backed up by the backup scripts |
| `cert/` | HTTPS certificate, repository public key, rotation state (`cert/cerebro-keys/`) |
| `gnupg/` | root GPG keyring (repository signing key) |
| `ssh-www-data/` | SSH key used to drive the VPN / proxy / WireGuard servers |
| `etat/` | State kept outside the database: "Check / complete" and distribution removal reports (`repo-manager`), built cerebro-cli packages (`cerebro-cli`), state and log of the keys page (`cerebro-keys`), version history (`version`). Without it, this information starts from scratch at every Deploy |
| `${CEREBRO_DATA_DIR}/sauvegardes` | Database backups |

On the production server, keep the existing `cert/`, `gnupg/`, `ssh-www-data/` and `etat/` volumes.

### Ports

| Variable | Default | Port in the container |
|---|---|---|
| `CEREBRO_HTTP_PORT` | 80 | 80 |
| `CEREBRO_HTTPS_PORT` | 443 | 443 |
| `CEREBRO_SSH_PORT` | 22 | 22 (sshd) |
| `APT_CACHE_PORT` | 19999 | 19999 (apt-cacher-ng) |

These variables choose the port published on the host; inside, the services listen on their standard port. If the
host already runs its sshd on 22, use for example `CEREBRO_SSH_PORT=2222`, then `ssh -p 2222 <account>@<server>` (a
Deploy is enough, the image does not need rebuilding).

### Database

MariaDB is on the internal Docker network `cerebro-db` (`internal: true`): only the Cerebro container can reach it, no
port is published on the host and the database has no outside access. phpMyAdmin has been removed.

- **SQL console**: `docker exec -it cerebrodb-git mariadb -u root -p`
- **Daily backup** (between 10 pm and midnight, from the Cerebro container): `/tools/sauv-cerebro.sh` writes
  `cerebro_YYYY-MM-DD_HHhMM.sql.gz` to `${CEREBRO_DATA_DIR}/sauvegardes` (`/var/backups/cerebro` in the container) and
  keeps the last 3 (`CEREBRO_BACKUP_RETENTION`). The dump is checked (intact and complete) before any rotation; log:
  `sauvegarde.log` in the same folder. A backup is also made at every start, before the migrations.
- **On-demand backup**: `docker exec cerebro-webapp-git /tools/sauv-cerebro.sh`
  (or raw dump: `docker exec cerebrodb-git sh -c 'mariadb-dump -u root -p"$MARIADB_ROOT_PASSWORD" --single-transaction cerebro' > cerebro.sql`)
- **Restore**:
  ```bash
  docker exec -it cerebro-webapp-git /tools/restaure-cerebro.sh        # numbered list of the backups
  docker exec -it cerebro-webapp-git /tools/restaure-cerebro.sh 2      # or the file name
  ```
  The script checks the backup, asks you to type its name to confirm, enables maintenance mode, backs up the current
  database (`avant-restauration_….sql.gz`), replaces the database, runs the migrations, then disables maintenance
  mode. On failure, maintenance mode stays active and the command to roll back is shown.

### Mail (container Exim)

The container ships Exim (`exim4-daemon-light`), by default as a **satellite**: it only accepts local mail
(`127.0.0.1`, `sendmail` command) and forwards all of it to the company SMTP relay. The entrypoint regenerates the
configuration at every start (`/etc/exim4/update-exim4.conf.conf`, `/etc/mailname`, `/etc/email-addresses`), runs
`update-exim4.conf`, then `service exim4 start`.

| Variable | Role |
|---|---|
| `EXIM_CONFIGTYPE` | `dc_eximconfig_configtype`: `satellite` (default), `smarthost`, `internet`, `local` or `none` (no sending) |
| `EXIM_LOCAL_INTERFACES` | `dc_local_interfaces`: listening addresses (default `127.0.0.1`; several: `'127.0.0.1 ; ::1'`) |
| `EXIM_READHOST` | `dc_readhost`: domain of local addresses (default `CEREBRO_DOMAIN`) |
| `EXIM_SMARTHOST` | `dc_smarthost`: SMTP relay, e.g. `mailhost.example.org` (other port: `'relay::587'`). Default: `CEREBRO_SMTP` (former name). **Empty in satellite or smarthost = no sending** |
| `CEREBRO_DOMAIN` | `/etc/mailname` |
| `CEREBRO_MAIL` | Replaces `root` as sender (`/etc/email-addresses`); default recipient of the reports |
| `CEREBRO_HOSTNAME` | Container hostname (empty = `CEREBRO_URL`): sender of the auto-update mails `<name>@CEREBRO_DOMAIN` |
| `INTEGRITY_MAIL_TO` / `INTEGRITY_MAIL_FROM` | Repository integrity report (empty = `CEREBRO_MAIL`) |
| `AUTO_UPDATE_MAIL_TO` / `AUTO_UPDATE_MAIL_FROM` | Auto-update summary (empty = `CEREBRO_MAIL`; the sender must be accepted by the relay) |
| `JOURNAL_RETENTION_JOURS` | General log retention in days (default 365, 0 = unlimited); nightly purge `cerebro:journal:purger`, which also copies into it the distribution check reports and the key events |

The relay must accept, without authentication, mail coming from the IP address of the **Docker server**, with the
senders `CEREBRO_MAIL` and `<machine name>@CEREBRO_DOMAIN`.

Checks in the container (`docker exec -it cerebro-webapp-git bash`):

```bash
exim -bV | head -3                                   # version and configuration read
exim -bt contact@example.org                         # routing: must go through EXIM_SMARTHOST
echo "Cerebro test" | mail -s "Exim test" -r "$(hostname)@example.org" you@example.org
exim -bp                                             # queue (empty if sent)
tail -f /var/log/exim4/mainlog                       # "=> ... R=smarthost" then "Completed"
exim -qff                                            # resend the queue right away
```

### `/tools` scripts mode

The `/tools` scripts are in **dev by default**, whatever `CEREBRO_STATUS` is: they only switch to prod if the `.env`
explicitly holds `CEREBRO_TOOLS_STATUS=prod` (and stay in dev if `CEREBRO_STATUS=dev`). The start shows a warning in
dev mode.

| Script | In dev |
|---|---|
| `gestion_symfony_proxy.sh` | No command sent to the VPN / proxy servers: simulation in `/tmp/symfony/symfony_2_proxy.log` (`[DEV]` prefix) |
| `check_repo_integrity.sh` | Full check, but report not sent by mail (like `-n`) |
| `sauv-cerebro.sh` | As in prod (retention applies in every mode) |

---

## Certificates and keys

### Automatic creation

At start, the container creates what is missing in the volumes; what already exists is **never** changed.

| Item | Location (volume) | Created if missing |
|---|---|---|
| HTTPS certificate | `cert/$CEREBRO_CERT_PEM` and `cert/$CEREBRO_CERT_KEY` | Self-signed, 825 days, for Cerebro, both repositories, `localhost` and `127.0.0.1`. **In production: replace it with the company certificate** (same file names) |
| Repository signing GPG key | `gnupg/` (root keyring) | RSA 4096 without expiry, name `REPO_GPG_NAME` / address `REPO_GPG_EMAIL` (default "Cerebro" / `CEREBRO_MAIL`) |
| Repository public key | `cert/$REPO_GPG_KEY_FILE` | Exported from the keyring (installed on the computers) |
| www-data SSH key | `ssh-www-data/id_rsa` | RSA 4096, to drive the VPN / proxy / WireGuard servers; **the public key is shown in the start log** (see [VPN servers](#vpn-proxy-and-wireguard-servers)) |

A **new GPG key** makes the repositories unreadable for computers that have the old one: to change it, use the
rotation on the "Server keys" page.

### "Server keys" page

Menu **Certificates › Server keys** ("Server keys and certificates" right): state of the HTTPS certificate, of the
custom repositories GPG key and of the Cerebro SSH key, step-by-step rotations and emergency renewals. Operations are
done as root by `/var/repo/cerebro-keys` (run through `sudo`, detached); Cerebro never has access to the private keys.
Expiry alerts (60, 30, 15, 7 days) are shown on the home page and sent by mail. From the command line in the
container: `/var/repo/cerebro-keys help`.

**`cerebro-keyring` package** (generated by Cerebro, put in the debs of each distribution, published by the custom
repositories): GPG keyring of the custom repositories (`/usr/share/keyrings/cerebro-archive-keyring.gpg`) and Cerebro
HTTPS authorities (`/usr/share/cerebro-keyring/cerebro-ca.pem`, added to the system store). Version 1 takes over the
existing setup.

**Rotation without interruption** (GPG key or HTTPS certificate, one at a time):

| Step | Server | Computers |
|---|---|---|
| 1. Preparation | New key / new certificate created, nothing active | Nothing changes |
| 2. Distribution | Repositories signed by **both** keys; package with the old **and** the new one | Receive the package through apt (update the custom testing then stable repositories) |
| 3. Switch | New key alone / new certificate active (Apache reloaded without interruption) | Already ready |
| 4. End | Old key archived, package without the old one | — |

The switch is only possible once `CEREBRO_KEYS_ADOPTION` % of the active computers (`CEREBRO_KEYS_ADOPTION_DAYS`) have
the new version, according to their reports ("Computers and versions" page); it can be forced by typing BASCULER. A
certificate issued by the Cerebro internal CA is renewed automatically, with no impact on the computers.

**Compromise** (reason + the word URGENCE, logged): GPG key replaced and distributed immediately (the package then only
holds the new one); certificate replaced immediately if the computers already recognise it; SSH key replaced even if a
server does not answer. Computers that no longer validate the custom repository fetch cerebro-keyring over HTTPS.

**On the computers, cerebro-cli 86** (compatible with a server that does not have these pages yet): reports its
version, switches to the cerebro-keyring trust file after a successful test, adds `signed-by` to the custom line when
the keyring validates it, HTTPS fallback. `keyring_mode=off` in `cerebro-config` disables all of this on a computer.

---

## VPN, proxy and WireGuard servers

Cerebro drives each server over `ssh` with the `WG_*_LOGIN` / `PROXY_LOGIN` / `OVPN_LOGIN` account (command run with
`sudo`), then fetches the client file over `scp` **without sudo**: QR code `<login>.png` (WG mobile), `<login>.conf`
(WG PC), `<login>.ovpn` or `.conf` (OpenVPN).

- **SSH key**: add the www-data public key (shown at start) to `~/.ssh/authorized_keys` of the remote account on each
  server. Without an existing `config`, a server's key is accepted on the first connection (`accept-new`).
- **Permissions**: the remote account must be able to **traverse** the folders up to the file (`x` right) and read
  it. WireGuard example: `chmod 711 /etc/wireguard /etc/wireguard/clients` (traverse without listing); keep the secret
  files (`wg0.conf`, private keys) in 600. A client `.conf` to fetch (WG PC) must be readable by the remote account:
  dedicated group, or copy into a readable folder (`WG_PC_REMOTE_FOLDER`).
- **Diagnosis**: each server's answer (code, message) in `/tmp/symfony/symfony_2_proxy.log` in the container; on a
  refusal, Cerebro also shows it on screen. `scp` also answers "No such file or directory" when a folder cannot be
  traversed.
- A missing file is requested again every second, 5 times (`WG_COPY_TRIES`), in case the server has not written it
  yet.

---

## Repositories, distributions and cerebro-cli

### Adding a distribution

**Global management › Supported OS**: the name follows the `System_Codename_Version` format (e.g.
`Ubuntu_Noble_24.04`, `Debian_Trixie_13`), read by every script. On creation, Cerebro runs
`repo-manager.sh -c --cerebro_action prepare_dist --distname <name>`, which creates or checks, safe to run again:
`public/debs/<name>` and the auto-update script folders, the `folder_custom_deb` link, the custom testing and stable
repositories (empty but exported and signed), the apt-cacher-ng cache bootstrap for the distribution's suites and the
cerebro-keyring repository. The report is shown in the list ("Check / complete" button to run it again). Then update
the public testing so that it includes the new distribution.

### Auto-update scripts

On the same page, each distribution shows its script (Docker image or uploaded) and its schedule.

- An uploaded script is checked (bash syntax, Unix line endings, `dists="…"` line of the distribution) and kept in
  `public/debs/auto-update.d/`. **One script per distribution**: uploading replaces the current script.
- Each script has its day (chosen by its name) and its time; without a recorded schedule, the `.env` one applies
  (`AUTO_UPDATE_SCRIPT`, `AUTO_UPDATE_DAY`, `AUTO_UPDATE_TIME`).
- The launcher `/opt/cerebro-docker/bin/auto-update-tick.php` (cron every minute) starts the scripts at the set time,
  one after the other; `--list` shows the schedule, `--run <script>` runs a script right away. Output:
  `public/debs/log/cron_auto_update.log`.

### cerebro-cli package

**Deb Repository › cerebro-cli package** ("cerebro-cli package" right): built from the image template
(`/opt/cerebro-docker/cerebro-cli`) with only the modules of the active menus of "Cerebro status" (printers, shares,
VPN depending on the active type, certificates, tokens, desktop, applications, repositories; access, password and
cerebro-keyring always included).

- The dependencies follow the modules (cups-client, autofs and cifs-utils, openvpn, wireguard-tools, libnss3-tools…).
- Before the build: syntax check of every script, of the base files and of the modules.
- Version `year.month.build` (e.g. 2026.11.1, build reset to 1 every month); the package is put in the debs of each
  distribution and registered.
- On the computers, the update cleanly disables the removed modules; without the token module, it removes the U2F PAM
  lines and restores pam_unix (backup `common-auth.cerebro-token.bkp`).

### apt-cacher-ng cache warm-up and cleanup

The public testing is a copy of the apt-cacher-ng cache: the indexes come from Ubuntu/Debian in full, but the pool only
holds the files already downloaded. So that no computer hits a file that is announced but missing (404),
`repo-manager.sh` warms up the cache **before** each publication of the testing, and every night (`warm_nightly`, cron
around 3-4 am: mirroring, warm-up, cleanup):

1. new dependencies of the packages already in the cache (e.g. new kernel: the `linux-generic-hwe` meta-package is in
   the cache, its new version depends on `linux-image-<new ABI>`);
2. packages of the reference list `ref_packages/<distribution>.list` (optional);
3. dependencies of the custom packages.

Only the versions that appeared since the last run are processed (nothing if the indexes have not changed); the
dependencies are computed in batches without downloading (`apt --print-uris`) and the missing files are downloaded in
parallel (`warm_parallel`, 6 by default, in `/etc/repo-manager/conf`). A file that cannot be fetched is reported by
mail and retried on the next run. Log: `/var/log/repo-manager-warm.log`.

**Disk space**: the public testing, its `-bkp` backup and the stable are built with **hard links** (an identical file
only exists once). A link is only possible within the same Docker volume: as the apt-cacher-ng cache and
`/var/www/repository` are two volumes, the testing stays a copy of the cache, but its backup and the stable are linked
to it. The indexes (`dists/`) stay real copies, because apt-cacher-ng rewrites them in place. On the first run, the old
copies are converted into links (`hardlink`, util-linux): the testing when it is rebuilt, the stable when it is
published.

**Cleanup**: every night, after the warm-up, apt-cacher-ng removes the files that no index has referenced for
`ExThreshold` days (4, in `acng.conf`), in practice the old versions. The testing follows at its next update; the
stable keeps its own copy of what it publishes. To disable: `acng_expire_enabled="0"`.

---

## Version and About page

**Version number** `year.month.build` (e.g. 2026.11.4), shown at the bottom of the left menu and on the **About** page
(`/a-propos`, for logged-in users only: version, build date, licence with its full text, third-party components read
from `composer.lock` and `VERSIONS.txt`). Nothing is shown on the login page.

- Each image build (Komodo › Builds) gets an identity (`/opt/cerebro/BUILD`); on the **first start** of that image, the
  entrypoint assigns it the next number of the build month (build reset to 1 every month). An image already seen keeps
  its number (rollback). History: `etat/version/historique`. A build without changes reuses the Docker cache: same
  image, same number.
- **Imposing a number**: build argument `CEREBRO_VERSION=3.0.0` (Komodo › Builds › Build Args).
- **Git commit** (optional, `.git` is not sent to the build): argument `CEREBRO_COMMIT=<hash>`, shown on the About page
  if provided.
- **"Source code" link**: `CEREBRO_SOURCE_URL` in the `.env` (empty: no link), to fill in once the repository is
  public — an AGPL obligation for anyone running a modified version as a service.

---

## Licence

Cerebro is free software, distributed under the **GNU Affero General Public License v3.0 or any later version**
(`AGPL-3.0-or-later`); the full text is in the [`LICENSE`](LICENSE) file.

```
Cerebro — Copyright (C) 2026 Benoit Schneider & Cerebro contributors

This program is free software: you can redistribute it and/or modify it under the terms of the
GNU Affero General Public License as published by the Free Software Foundation, either version 3
of the License, or (at your option) any later version. It is distributed WITHOUT ANY WARRANTY;
see the LICENSE file for details.
```

In practice:

- you can use, copy, modify and redistribute Cerebro freely;
- if you redistribute a modified version, it must stay under AGPL-3.0, with its source code;
- if you run a modified version **as a service** (users connect to it over the network), you must give them access to
  the source code of that version (section 13 of the AGPL).

The logo (circuit-board brain) and the computer client **cerebro-cli** (`rootfs/opt/cerebro-docker/cerebro-cli`) are
part of the project and follow the same licence. The cerebro-cli package installs its licence on the computers, at the
standard Debian location `/usr/share/doc/cerebro-cli/copyright`.

**Third-party components**: the embedded libraries keep their own licence, all compatible with the AGPL — PHP
dependencies (`cerebro/composer.lock`: MIT and BSD-3-Clause, including Symfony and Doctrine) and web libraries
(`cerebro/public/assets/vendor/VERSIONS.txt`: AdminLTE, Bootstrap, Bootstrap Icons, DataTables, jQuery, Chart.js,
Select2, pdfmake, OverlayScrollbars, jszip under MIT; Bootstrap Duallistbox under Apache-2.0; Font Awesome Free: MIT
code, CC BY 4.0 icons, SIL OFL 1.1 fonts; Source Sans 3: SIL OFL 1.1).
