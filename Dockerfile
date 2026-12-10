# Cerebro — Debian 13 « Trixie » / PHP 8.4 / Symfony 7.4
#
# Construit depuis la racine du dépôt Git (Komodo : menu Builds, ou à la main) :
#   docker build -t cerebro:latest .
#
# Étape 1 « vendor » : dépendances PHP de production (Composer, depuis Packagist)
# Étape 2 « image »  : système, Apache/PHP-FPM, scripts, application
#
# Aucun secret ni donnée dans l'image : certificats, clés, base et configuration
# viennent des volumes et du fichier .env (voir docker-compose.yml).

# =============================================================================
# Étape 1 : dépendances PHP
# =============================================================================
FROM debian:13-slim AS vendor

ENV DEBIAN_FRONTEND=noninteractive \
    COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_NO_INTERACTION=1 \
    COMPOSER_HOME=/tmp/composer

# Mêmes extensions que l'image finale : Composer vérifie les « ext-* » demandées
RUN apt-get update \
 && apt-get install -y --no-install-recommends \
        ca-certificates git unzip composer \
        php-cli php-mysql php-intl php-ldap php-mbstring php-xml php-zip php-curl php-gd php-bz2 php-bcmath php-apcu \
 && rm -rf /var/lib/apt/lists/*

WORKDIR /build/cerebro

# 1) dépendances seules : ces couches restent en cache tant que composer.lock ne change pas
#    - production (--no-dev)            -> /build/cerebro/vendor
#    - développement (avec require-dev)  -> /build/dev/vendor, utilisé quand CEREBRO_STATUS=dev
COPY cerebro/composer.json cerebro/composer.lock cerebro/symfony.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-progress \
 && mkdir -p /build/dev \
 && cp composer.json composer.lock symfony.lock /build/dev/ \
 && cd /build/dev \
 && composer install --no-scripts --no-autoloader --prefer-dist --no-progress

# 2) code de l'application, puis autoloaders
COPY cerebro/ ./
#    développement : autoloader optimisé mais non exclusif (les classes créées par make:* sont trouvées)
RUN mkdir -p /build/dev/app && cp -a /build/cerebro/. /build/dev/app/ \
 && rm -rf /build/dev/app/vendor && mv /build/dev/vendor /build/dev/app/vendor \
 && cd /build/dev/app && composer dump-autoload --optimize \
 && mv /build/dev/app/vendor /build/vendor-dev && rm -rf /build/dev \
 && find /build/vendor-dev -name .git -type d -prune -exec rm -rf {} + \
 && test -d /build/vendor-dev/symfony/debug-bundle
#    production : autoloader exclusif (classmap-authoritative)
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative \
 && find vendor -name .git -type d -prune -exec rm -rf {} + \
 && find vendor -maxdepth 3 -type d \( -name .github -o -name docs -o -name doc \) -prune -exec rm -rf {} + \
 && rm -rf var \
 && mkdir -p var \
        public/app public/cert public/desktop public/ovpn public/ppd public/tse \
        public/debs/import public/debs/log public/debs/tmp public/debs/to_import \
 && test -f bin/console && test -f vendor/autoload.php

# =============================================================================
# Étape 2 : image finale
# =============================================================================
FROM debian:13-slim

# Version : « dev » = calculée au démarrage par l'entrypoint (année.mois.build) ; une autre valeur l'impose
# Commit Git : facultatif (le dossier .git n'est pas envoyé à la construction), affiché sur la page « À propos »
# EN: version: "dev" = computed at start-up by the entrypoint (year.month.build); any other value forces it
#     Git commit: optional (.git is not sent to the build), shown on the About page
ARG CEREBRO_VERSION=dev
ARG CEREBRO_COMMIT=
LABEL org.opencontainers.image.title="cerebro" \
      org.opencontainers.image.version="${CEREBRO_VERSION}"

ENV DEBIAN_FRONTEND=noninteractive \
    TZ=Europe/Paris \
    LANG=fr_FR.UTF-8 \
    LANGUAGE=fr_FR:fr \
    LC_ALL=fr_FR.UTF-8

# Paquets système. PHP 8.4 est la version de Debian 13 (paquets « php-* » = 8.4).
RUN apt-get update \
 && apt-get -y full-upgrade \
 && apt-get install -y --no-install-recommends \
        ca-certificates tzdata locales \
        apache2 apache2-utils \
        php-fpm php-cli php-common php-opcache php-readline \
        php-mysql php-intl php-ldap php-mbstring php-xml php-zip php-curl php-gd php-bz2 php-bcmath php-apcu \
        mariadb-client \
        exim4-daemon-light bsd-mailx \
        openssh-server openssh-client sudo cron \
        reprepro gpg gpg-agent dpkg-dev \
        rsync curl wget git zip unzip zstd binutils file xz-utils \
        cifs-utils smbclient iproute2 iputils-ping mtr-tiny procps vim-tiny less \
        gettext-base openssl stress composer \
 && echo 'apt-cacher-ng apt-cacher-ng/tunnelenable boolean false' | debconf-set-selections \
 && apt-get install -y --no-install-recommends -o DPkg::options::="--force-confdef" apt-cacher-ng \
 && sed -i 's/^# *fr_FR.UTF-8 UTF-8/fr_FR.UTF-8 UTF-8/' /etc/locale.gen && locale-gen \
 && ln -fs /usr/share/zoneinfo/$TZ /etc/localtime && echo $TZ > /etc/timezone \
 && apt-get clean && rm -rf /var/lib/apt/lists/*

# Apache : PHP via PHP-FPM (pas de mod_php), HTTPS, réécriture
RUN a2dismod -q mpm_prefork mpm_worker 2>/dev/null; \
    a2enmod -q mpm_event proxy_fcgi setenvif rewrite ssl headers auth_basic authn_file \
 && a2enconf -q php8.4-fpm \
 && a2dissite -q 000-default default-ssl 2>/dev/null; \
    echo "ServerName localhost" > /etc/apache2/conf-available/servername.conf \
 && a2enconf -q servername

# Fichiers de l'image : entrypoint, modèles de configuration, scripts, repo-manager
COPY rootfs/ /
RUN phpenmod -v 8.4 cerebro \
 && chmod 755 /usr/local/bin/cerebro-entrypoint /tools/*.sh /var/repo/repo-manager.sh /var/repo/cerebro-keys \
 && chmod 440 /etc/sudoers.d/www-data \
 && chmod 644 /etc/apt-cacher-ng/acng.conf \
 && mkdir -p /var/www/repository /var/www/html /etc/cert /echange \
 && rm -f /var/www/html/index.html

# cron dans un conteneur : pam_loginuid échoue (pas de CAP_AUDIT_CONTROL) et cron n'exécute alors AUCUNE tâche
# EN: cron in a container: pam_loginuid fails (no CAP_AUDIT_CONTROL) and cron then runs NO job at all
RUN sed -i 's/^\(session[[:space:]]\+required[[:space:]]\+pam_loginuid\.so\)/#\1/' /etc/pam.d/cron

# Application (code + vendor de production). Copiée vers /var/www/cerebro par l'entrypoint.
COPY --from=vendor /build/cerebro /opt/cerebro/cerebro
# Dépendances de développement (profiler, debug, maker, phpunit) : mises en place
# par l'entrypoint à la place de vendor/ quand CEREBRO_STATUS=dev
COPY --from=vendor /build/vendor-dev /opt/cerebro/vendor-dev
# Licence (affichée et téléchargeable sur la page « À propos ») / Licence (shown and downloadable on the About page)
COPY LICENSE /opt/cerebro/LICENSE
# Identité de cette construction : l'entrypoint lui attribue le numéro année.mois.build au premier démarrage
# EN: identity of this build: the entrypoint gives it its year.month.build number on first start
RUN echo "${CEREBRO_VERSION}" > /opt/cerebro/VERSION \
 && { echo "id=$(od -An -N8 -tx1 /dev/urandom | tr -d ' \n')"; \
      echo "date=$(date '+%Y-%m-%d %H:%M:%S %z')"; \
      echo "mois=$(date '+%Y.%m')"; \
      echo "commit=$(printf '%s' "${CEREBRO_COMMIT}" | tr -cd '0-9a-fA-F' | cut -c1-12)"; } > /opt/cerebro/BUILD \
 && chown -R root:root /opt/cerebro

EXPOSE 80 443 22 19999
VOLUME ["/var/log/apache2"]
ENTRYPOINT ["/usr/local/bin/cerebro-entrypoint"]
