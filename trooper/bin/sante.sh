#!/usr/bin/env bash
# =============================================================================
#  sante.sh [-k] [--local] [--attendre <secondes>] <url>
#
#  Trooper répond-il ? Plus de porte Apache depuis le lot 3 : sans session (le
#  code SMS), l'API se ferme elle-même.
#    GET <url>/api/etat.php, avec le cookie d'une session qui n'existe pas
#      → 401 et {"connexion": true} de Trooper : l'application a lu la base
#        (la session cherchée et pas trouvée) et refuse comme il faut.
#    Une base en panne répond 503, une page en panne 500 : pas sain.
#
#    -k                  ne pas vérifier le certificat (le premier certificat
#                        Let's Encrypt d'un domaine peut prendre une minute)
#    --local             joindre l'hôte de l'adresse sur CETTE machine (le Traefik
#                        du serveur), sans passer par le DNS ni par un proxy
#    --attendre <s>      réessayer jusqu'à <s> secondes tant que la réponse n'est
#                        pas la bonne (défaut 0 : un seul essai)
#
#  Rien de ce que l'API répond n'est affiché, seulement les codes HTTP et la
#  taille : le journal du déploiement (GitHub Actions) est public.
#  Sort en 0 si tout va, 1 sinon, 2 sur une erreur d'usage.
# =============================================================================
set -euo pipefail

usage() { sed -n '3,21p' "$0" | sed 's/^# \{0,2\}//' >&2; exit 2; }

OPTS=(); ATTENDRE=0; URL=""
while [ $# -gt 0 ]; do case "$1" in
  -k) OPTS+=(-k); shift;;
  --local) OPTS+=(--connect-to ::localhost: --noproxy '*'); shift;;
  --attendre) [ $# -ge 2 ] || usage; ATTENDRE="$2"; shift 2;;
  -h|--help) usage;;
  -*) echo "option inconnue : $1" >&2; usage;;
  *) [ -z "$URL" ] || usage; URL="$1"; shift;;
esac; done
[ -n "$URL" ] || usage
[[ "$ATTENDRE" =~ ^[0-9]{1,4}$ ]] || { echo "--attendre : un nombre de secondes" >&2; exit 2; }
[[ "$URL" =~ ^https?://[^[:space:]]+$ ]] || { echo "adresse « $URL » : http(s)://… attendu" >&2; exit 2; }
URL="${URL%/}"
command -v curl >/dev/null || { echo "curl absent" >&2; exit 1; }
command -v python3 >/dev/null || { echo "python3 absent (lecture du JSON)" >&2; exit 1; }

CORPS=$(mktemp); trap 'rm -f "$CORPS"' EXIT

# Le cookie d'une session qui n'existe pas (le numéro 0 n'est jamais donné) : Trooper la cherche en base, ne la
# trouve pas, et répond son 401. Sans cookie, il répondrait le même 401 sans ouvrir la base.
COOKIE="troop_s=0.$(printf '0%.0s' {1..48})"

# Le code HTTP de GET <url>/api/etat.php (000 : pas de réponse) ; le corps dans $CORPS.
appel() {
  : > "$CORPS"
  curl -s -o "$CORPS" -w '%{http_code}' --max-time 20 ${OPTS[@]+"${OPTS[@]}"} -H "Cookie: $COOKIE" "$URL/api/etat.php" 2>/dev/null || true
}
# Le refus de Trooper : l'objet JSON {"connexion": true} (une page de l'API en panne répond {"erreur": …} sans lui).
json_connexion() {
  python3 -I -c 'import json, sys
d = json.load(open(sys.argv[1], encoding="utf-8"))
sys.exit(0 if isinstance(d, dict) and d.get("connexion") is True else 1)' "$CORPS" 2>/dev/null
}

fin=$((SECONDS + ATTENDRE))
while :; do
  code=$(appel)
  if [ "$code" = 401 ] && json_connexion; then
    echo "  sans session : HTTP 401, JSON « connexion » de Trooper ($(wc -c < "$CORPS" | tr -d ' ') octets) ✓"
    echo "Trooper répond sur $URL : l'API est fermée sans session, la base a répondu."
    exit 0
  fi
  [ "$SECONDS" -lt "$fin" ] || break
  sleep 3
done
case "$code" in
  503) m="(503 : la base de données ne répond pas)";;
  401) m="(401, mais pas le JSON « connexion » de Trooper)";;
  000) m="(pas de réponse)";;
  *)   m="";;
esac
echo "  sans session : HTTP $code (401 et le JSON « connexion » attendus) ✗ $m"
echo "ÉCHEC : Trooper ne répond pas comme attendu sur $URL/api/etat.php"
exit 1
