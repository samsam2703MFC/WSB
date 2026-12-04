# =============================================================================
#  trooper-web — le socle Trooper (PHP 8.3 + Apache) derrière le Traefik du
#  serveur WSB. Le code, la configuration, les données et les clés restent sur
#  l'hôte (/srv/trooper, monté en lecture seule, sauf donnees/ et cles/ :
#  compose.yml) : le conteneur ne garde rien, on peut le reconstruire à tout
#  moment. Construit et lancé par trooper/bin/deployer.sh (« wsm trooper <sha> ») ;
#  la base est le conteneur trooper-db (compose.yml).
# =============================================================================
FROM php:8.3-apache

# gd (jpeg, freetype, webp), intl, zip, pdo_mysql ; curl, mbstring et sodium sont déjà
# dans l'image. librsvg2-bin : le rendu des visuels (rsvg-convert) ; fontconfig : les
# polices de chaque client, que chaque rendu trouve par sa propre configuration (dans les
# données du client, src/visuel.php : aucune police n'est donnée à tout le conteneur) ;
# fonts-dejavu-core : les polices libres de la plateforme, le repli de tous les clients
# (les familles génériques, TR_POLICES_LIBRES de src/visuel.php), installé ici sans compter
# sur une dépendance ; cron : l'horloge des rapports ; apache2-utils : htpasswd, qui tire
# l'empreinte de la porte provisoire (deployer.sh).
RUN apt-get update \
 && apt-get install -y --no-install-recommends \
      libpng-dev libjpeg62-turbo-dev libfreetype6-dev libwebp-dev libicu-dev libzip-dev \
      librsvg2-bin fontconfig fonts-dejavu-core cron apache2-utils \
 && docker-php-ext-configure gd --with-jpeg --with-freetype --with-webp \
 && docker-php-ext-install -j"$(nproc)" gd intl zip pdo_mysql \
 && rm -rf /var/lib/apt/lists/*

# Cron dans un conteneur : pam_loginuid ne peut pas y écrire l'identifiant de
# session, et cron refuserait alors de lancer les tâches.
# Apache : ni /server-status (status), ni listes de dossiers (autoindex), ni /icons/
# (alias) ; la porte de apache.conf couvre tout le site de toute façon.
RUN sed -i 's/^\(session\s\+required\s\+pam_loginuid\.so\)/#\1/' /etc/pam.d/cron \
 && a2dismod -f status autoindex alias >/dev/null \
 && a2dissite 000-default >/dev/null

# PHP en production (display_errors coupé : une erreur ne casse ni le JSON ni le flux SSE,
# et ne montre aucun chemin), puis les réglages du socle (php.ini : mémoire, taille des POST).
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY php.ini     $PHP_INI_DIR/conf.d/zz-trooper.ini

COPY apache.conf /etc/apache2/sites-available/trooper.conf
COPY cron        /etc/cron.d/trooper
# cron ne lit /etc/cron.d/trooper que s'il appartient à root et n'est inscriptible que par lui.
RUN chown root:root /etc/cron.d/trooper "$PHP_INI_DIR/conf.d/zz-trooper.ini" \
 && chmod 0644 /etc/cron.d/trooper "$PHP_INI_DIR/conf.d/zz-trooper.ini" \
 && a2ensite trooper >/dev/null \
 && apache2ctl configtest

# L'entrée : cron (il se détache), puis Apache au premier plan.
CMD ["sh", "-c", "cron && exec apache2-foreground"]
