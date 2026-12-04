#!/usr/bin/env bash
# =============================================================================
#  deployer.sh <dépôt> <sha> [<domaine>] — met une version de Trooper en ligne
#  sur le serveur WSB : son conteneur trooper-web (PHP + Apache) et sa base
#  trooper-db (MariaDB), derrière le Traefik du serveur. Lancé en root par
#  « wsm trooper <sha> [<domaine>] », après « wsm version <sha> » : <dépôt> est
#  le dépôt de wsm, à ce commit. Le domaine, donné une fois, est gardé.
#
#  /srv/trooper/
#    releases/<sha>/   le dossier trooper/ du commit (git archive : rien d'autre)
#    current           → la version en ligne ; precedente : le nom de celle d'avant
#    domaine           le domaine de Trooper
#    config.php        base, données, clés — root:www-data 0640
#    db.env            les mots de passe de MariaDB — root 0600
#    db/               la base (volume de trooper-db)
#    donnees/, cles/   les données et la clé maîtresse — www-data, 0750 et 0700 ;
#                      donnees/plateforme/journaux/ (le journal du cron des rapports) et
#                      donnees/verrous/ (ses verrous) créés par www-data, 0750 ;
#                      donnees/clients/<client>/ (ses fichiers), créé par le site
#    porte.htpasswd    la porte provisoire (empreinte bcrypt) — root:www-data 0640
#    porte.motdepasse  son mot de passe (utilisateur « trooper ») — root 0600
#
#  RIEN DE SECRET N'EST AFFICHÉ : ce script tourne depuis GitHub Actions, dont le
#  journal est public. Les mots de passe sont tirés au sort ici, une seule fois,
#  et ne se lisent que dans leurs fichiers, en root sur le serveur.
#  REJOUABLE : relancé, il ne retire au sort aucun mot de passe et ne réécrit ni
#  la configuration ni la porte ; il complète ce qui manque.
#  En échec après la bascule : l'ancienne version reprend sa place.
#  ROOT NE SUIT AUCUN LIEN : un chemin de /srv/trooper qui est un lien symbolique
#  est refusé (rien n'a changé) ; chaque fichier s'écrit dans un fichier neuf,
#  renommé à sa place. Le conteneur web voit /srv/trooper en lecture seule, sauf
#  donnees/ et cles/, dont seuls les dossiers eux-mêmes sont réglés ici. Le
#  contrôle de santé est celui du commit (git show), jamais celui de releases/.
# =============================================================================
set -euo pipefail

R=/srv/trooper
REL="$R/releases"
IMAGE=trooper-web:local
GARDER=5   # versions gardées dans releases/ (plus celle en ligne et la précédente)
DOMAINE_RE='^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$'

SANTE=""  # la copie de bin/sante.sh du commit, effacée à la sortie
trap 'rm -f "${SANTE:-}"' EXIT

dire()   { printf '  %s\n' "$*"; }
titre()  { printf '\n== %s\n' "$*"; }
mourir() { printf '\nERREUR : %s\n' "$*" >&2; exit 1; }

# Un chemin qui est un lien symbolique est refusé : root ne lit, n'écrit et ne règle rien à travers un lien.
pas_de_lien() { local f; for f in "$@"; do [ ! -L "$f" ] || mourir "$f est un lien symbolique : refusé"; done; }

# Propriétaire et droits, jamais à travers un lien.
regler() { # <propriétaire> <droits> <chemin>…
  local p="$1" m="$2"; shift 2
  pas_de_lien "$@"
  chown -h "$p" "$@"; chmod "$m" "$@"
}

# Un fichier neuf (mktemp : 0600, à root) dans /srv/trooper, puis renommé à sa place : un lien
# laissé à cette place est remplacé, jamais suivi ; un dossier fait échouer le renommage.
neuf()  { mktemp "$R/.nouveau.XXXXXX"; }
poser() { mv -Tf "$1" "$2" || { rm -f "$1"; mourir "$2 : écriture refusée"; }; }  # <neuf> <chemin>

# Une valeur du traefik.env de wsm (NOM=valeur), sans l'exécuter ; vide si elle n'a pas la forme attendue.
traefik_val() { sed -n "s/^$1=//p" "$TRAEFIK_ENV" | head -n 1 | grep -E '^[A-Za-z0-9_.-]{1,64}$' || true; }

# docker compose avec le compose.yml d'une version (son dossier docker/ est aussi le contexte de l'image) ; et son
# compose.certificat.yml seulement si Traefik a un résolveur de certificats (RESOLVER), comme wsm : sinon, pas
# d'étiquette certresolver vide.
dc() {
  local v="$1"; shift
  local f=(-f "$v/docker/compose.yml")
  if [ -n "$RESOLVER" ] && [ -f "$v/docker/compose.certificat.yml" ]; then f+=(-f "$v/docker/compose.certificat.yml"); fi
  docker compose -p trooper "${f[@]}" "$@"
}

id_web() { docker inspect -f '{{.Id}}' trooper-web 2>/dev/null || true; }

# Lance (ou relance) les conteneurs d'une version. Un conteneur web qui n'a pas été recréé
# garde son Apache : il redémarre en douceur, pour ne plus servir l'ancien lien « current ».
lancer() { # <dossier de la version>
  local avant; avant=$(id_web)
  dc "$1" up -d --build >/dev/null || return 1
  if [ -n "$avant" ] && [ "$avant" = "$(id_web)" ]; then
    docker exec trooper-web apache2ctl -k graceful >/dev/null 2>&1 || return 1
  fi
}

sante() {
  bash "$SANTE" -k --local --porte "$R/porte.motdepasse" --attendre 180 "https://$DOM"
}

basculer() { # <dossier de la version>
  ln -sfnT "$1" "$R/current.nouveau" && mv -Tf "$R/current.nouveau" "$R/current"
}

principal() {
  [ "$(id -u)" = 0 ] || mourir "à lancer en root (sudo wsm trooper <sha>)"
  [ $# -ge 2 ] && [ $# -le 3 ] || mourir "usage : deployer.sh <dépôt> <sha> [<domaine>]"
  local depot="$1" sha="$2" dom="${3:-}" t
  [[ "$sha" =~ ^[0-9a-f]{40}$ ]] || mourir "sha « $sha » : 40 caractères hexadécimaux attendus"
  [ -d "$depot/.git" ] || mourir "$depot n'est pas un dépôt git"
  git -C "$depot" cat-file -e "$sha^{commit}" 2>/dev/null || mourir "le commit $sha n'est pas dans $depot"
  command -v docker >/dev/null && docker compose version >/dev/null 2>&1 || mourir "docker et « docker compose » sont nécessaires"
  command -v openssl >/dev/null || mourir "openssl absent"
  command -v setpriv >/dev/null || mourir "setpriv absent (util-linux)"
  TRAEFIK_ENV="${TROOPER_TRAEFIK_ENV:-/srv/webshops/docker/traefik.env}"
  [ -r "$TRAEFIK_ENV" ] || mourir "Traefik inconnu ($TRAEFIK_ENV absent) : lancer d'abord « wsm docker-init »"

  # Un seul déploiement à la fois (verrou dans /run : à root seul).
  exec 9> /run/trooper-deploiement.lock
  flock -n 9 || mourir "un déploiement de Trooper est déjà en cours"

  # Aucun lien symbolique à la place des dossiers et des fichiers de /srv/trooper.
  pas_de_lien "$R" "$REL" "$R/db" "$R/donnees" "$R/cles" "$R/domaine" "$R/precedente" "$R/db.env" \
    "$R/config.php" "$R/porte.motdepasse" "$R/porte.htpasswd"
  install -d -m 0755 "$R" "$REL"
  find "$R" -maxdepth 1 -type f -name '.nouveau.*' -delete   # restes d'un passage interrompu

  # -- Le domaine : donné, il est gardé ; sinon, celui d'avant.
  if [ -n "$dom" ]; then
    [[ "$dom" =~ $DOMAINE_RE ]] || mourir "domaine « $dom » invalide (ex. trooper.example.be)"
    t=$(neuf); printf '%s\n' "$dom" > "$t"; regler root:root 0644 "$t"; poser "$t" "$R/domaine"
  fi
  DOM=$(head -n 1 "$R/domaine" 2>/dev/null || true)
  [[ "$DOM" =~ $DOMAINE_RE ]] || mourir "domaine inconnu : wsm trooper <sha> <domaine> (une fois)"

  # -- Le Traefik du serveur (réseau, entrées, résolveur de certificats) : pour compose.yml.
  TRAEFIK_NET=$(traefik_val TRAEFIK_NET); EP_HTTP=$(traefik_val EP_HTTP); EP_HTTPS=$(traefik_val EP_HTTPS)
  RESOLVER=$(traefik_val RESOLVER)
  [ -n "$TRAEFIK_NET" ] || mourir "réseau de Traefik absent de $TRAEFIK_ENV : relancer « wsm docker-init »"
  TROOPER_DOMAINE="$DOM"
  export TROOPER_DOMAINE TRAEFIK_NET EP_HTTP EP_HTTPS RESOLVER

  titre "Trooper ${sha:0:12} → https://$DOM"

  # -- Le contrôle de santé : celui du commit, lu dans git, pas une copie posée sur le disque.
  SANTE=$(mktemp)
  git -C "$depot" show "$sha:trooper/bin/sante.sh" > "$SANTE" 2>/dev/null \
    || mourir "trooper/bin/sante.sh absent du commit ${sha:0:12}"

  # -- La version : le dossier trooper/ du commit, copié une fois (rien de la copie de travail).
  local v="$REL/$sha"
  if [ -d "$v" ]; then
    dire "version déjà copiée"
  else
    local tmp; tmp=$(mktemp -d "$REL/.$sha.XXXXXX")
    git -C "$depot" -c tar.umask=0022 archive --format=tar "$sha" trooper \
      | tar -x --no-same-owner -C "$tmp" --strip-components=1 \
      || { rm -rf "$tmp"; mourir "copie de trooper/ refusée"; }
    [ -f "$tmp/docker/compose.yml" ] && [ -f "$tmp/bin/sante.sh" ] && [ -f "$tmp/public/api/etat.php" ] \
      || { rm -rf "$tmp"; mourir "trooper/ du commit ${sha:0:12} incomplet (docker/, bin/sante.sh, public/)"; }
    regler root:root 0755 "$tmp"
    mv -T "$tmp" "$v"
    dire "version copiée dans $v"
  fi

  # -- Ce qui manque, créé une fois (avant l'image : compose lit db.env dès qu'il lit compose.yml).
  [ -d "$R/db" ] || install -d -m 0700 "$R/db"   # ensuite à MariaDB (son entrée le donne à mysql)
  # Créés s'ils manquent, fermés (0700) ; un dossier qui existe garde ses droits jusqu'au réglage après l'image.
  [ -d "$R/donnees" ] || install -d -m 0700 "$R/donnees"
  [ -d "$R/cles" ] || install -d -m 0700 "$R/cles"
  if [ ! -s "$R/db.env" ]; then
    [ -z "$(ls -A "$R/db")" ] || mourir "db.env absent mais la base existe ($R/db) : rien n'est retiré au sort (voir trooper/README.md)"
    t=$(neuf)
    printf 'MARIADB_DATABASE=trooper\nMARIADB_USER=trooper\nMARIADB_PASSWORD=%s\nMARIADB_ROOT_PASSWORD=%s\n' \
      "$(openssl rand -hex 24)" "$(openssl rand -hex 24)" > "$t"
    poser "$t" "$R/db.env"
    dire "base : mots de passe tirés au sort ($R/db.env, root 0600)"
  fi
  regler root:root 0600 "$R/db.env"
  if [ ! -s "$R/config.php" ]; then
    local mdp; mdp=$(sed -n 's/^MARIADB_PASSWORD=//p' "$R/db.env" | head -n 1)
    [[ "$mdp" =~ ^[0-9a-f]{32,}$ ]] || mourir "mot de passe de la base illisible dans $R/db.env"
    t=$(neuf)
    cat > "$t" <<PHP
<?php
// Trooper sur le serveur WSB : écrit une fois par trooper/bin/deployer.sh le $(date +%F). SECRETS : ne jamais copier
// ce fichier dans le dépôt. Lu par Apache (SetEnv PROJET_CONFIG), le cron et docker exec (TROOPER_CONFIG).
return [
    'dsn'     => 'mysql:host=trooper-db;dbname=trooper',
    'user'    => 'trooper',
    'pass'    => '$mdp',
    'donnees' => '$R/donnees',
    'cles'    => '$R/cles',
    // 'fuseau_defaut' => '…',   // un nom IANA : le fuseau de la plateforme et des clients sans réglage fuseau (UTC sans lui)
];
PHP
    poser "$t" "$R/config.php"
    dire "configuration écrite ($R/config.php)"
  fi
  local porte_neuve=0
  if [ ! -s "$R/porte.htpasswd" ] && [ ! -s "$R/porte.motdepasse" ]; then
    t=$(neuf); openssl rand -hex 18 > "$t"; poser "$t" "$R/porte.motdepasse"
    porte_neuve=1
  fi
  [ -s "$R/porte.motdepasse" ] || mourir "$R/porte.motdepasse absent : la porte ne peut pas être vérifiée (voir trooper/README.md)"
  regler root:root 0600 "$R/porte.motdepasse"

  # -- L'image : si elle ne se construit pas, rien n'a changé.
  dire "image $IMAGE"
  dc "$v" build -q >/dev/null || dc "$v" build || mourir "image refusée : rien n'a changé"
  # www-data de l'image (Debian : 33) possède les données et les clés, et lit la configuration et la porte.
  local uid gid
  uid=$(docker run --rm --entrypoint id "$IMAGE" -u www-data); gid=$(docker run --rm --entrypoint id "$IMAGE" -g www-data)
  [[ "$uid" =~ ^[0-9]+$ && "$gid" =~ ^[0-9]+$ ]] || mourir "www-data introuvable dans l'image"
  # Les dossiers eux-mêmes, jamais leur contenu (le site y écrit : on n'y descend pas).
  regler "$uid:$gid" 0750 "$R/donnees"; regler "$uid:$gid" 0700 "$R/cles"
  # donnees/plateforme/journaux/ : le journal du cron des rapports (docker/cron), un journal de la plateforme ; créé par
  # www-data lui-même (root n'entre pas dans un dossier que le site peut écrire : un lien posé là ne lui donnerait rien
  # de plus). Les deux dossiers sont nommés : chacun reçoit 0750.
  setpriv --reuid="$uid" --regid="$gid" --clear-groups mkdir -p -m 0750 "$R/donnees/plateforme" "$R/donnees/plateforme/journaux" \
    || mourir "$R/donnees/plateforme/journaux : création refusée (le journal des rapports)"
  # donnees/verrous/ : les verrous du cron des rapports (rapports.lock, rapports.<client>.lock ; tr_verrou), hors de tout
  # dossier de client ; créé par www-data de même, avant le premier passage : un passage lancé à la main en root ne le
  # crée plus à son nom (le cron de www-data ne pourrait plus y poser ses verrous).
  setpriv --reuid="$uid" --regid="$gid" --clear-groups mkdir -p -m 0750 "$R/donnees/verrous" \
    || mourir "$R/donnees/verrous : création refusée (les verrous du cron des rapports)"
  regler "0:$gid" 0640 "$R/config.php"
  if [ ! -s "$R/porte.htpasswd" ]; then
    # L'empreinte bcrypt, le mot de passe passant par l'entrée standard (jamais en argument).
    t=$(neuf)
    docker run --rm -i --entrypoint htpasswd "$IMAGE" -niB trooper < "$R/porte.motdepasse" > "$t" || true
    grep -q '^trooper:\$2y\$' "$t" || { rm -f "$t"; mourir "empreinte de la porte refusée"; }
    poser "$t" "$R/porte.htpasswd"
    if [ "$porte_neuve" = 1 ]; then
      dire "porte provisoire créée : utilisateur « trooper », mot de passe tiré au sort dans $R/porte.motdepasse (root 0600, jamais affiché)"
    else
      dire "porte provisoire : empreinte refaite depuis $R/porte.motdepasse"
    fi
  fi
  regler "0:$gid" 0640 "$R/porte.htpasswd"

  # -- La bascule, puis les conteneurs, puis la vérification ; en échec, l'ancienne version revient.
  local avant=""; avant=$(readlink "$R/current" 2>/dev/null || true)
  basculer "$v"
  if [ -n "$avant" ] && [ "$avant" != "$v" ]; then
    t=$(neuf); basename "$avant" > "$t"; regler root:root 0644 "$t"; poser "$t" "$R/precedente"
  fi
  dire "conteneurs trooper-web et trooper-db"
  if lancer "$v" && sante; then
    if curl -s -o /dev/null --max-time 15 --noproxy "*" --connect-to ::localhost: "https://$DOM/"; then dire "certificat de $DOM : valide"
    else dire "certificat de $DOM : pas encore valide (le premier certificat Let's Encrypt : une minute ou deux)"; fi
  else
    if [ -z "$avant" ] || [ "$avant" = "$v" ] || [ ! -d "$avant" ]; then
      mourir "Trooper ${sha:0:12} ne répond pas, et il n'y a pas de version précédente où revenir (docker logs trooper-web)"
    fi
    basculer "$avant"
    lancer "$avant" || true
    sante || true
    mourir "Trooper ${sha:0:12} ne répond pas : revenu à $(basename "$avant") (docker logs trooper-web)"
  fi

  # -- Ménage : les GARDER dernières versions, plus celle en ligne et la précédente.
  local garder; garder=$( { ls -1t "$REL" | head -n "$GARDER"; basename "$(readlink -f "$R/current")"; cat "$R/precedente" 2>/dev/null; true; } | sort -u)
  local d; while read -r d; do
    if [ -n "$d" ] && [ -d "$REL/$d" ] && ! grep -qx "$d" <<<"$garder"; then rm -rf "${REL:?}/$d"; fi
  done < <(ls -1 "$REL")
  find "$REL" -mindepth 1 -maxdepth 1 -name '.*' -mmin +60 -exec rm -rf {} + 2>/dev/null || true
  dire "Trooper ${sha:0:12} en ligne : https://$DOM"
}

principal "$@"; exit $?
