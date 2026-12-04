#!/usr/bin/env bash
# =============================================================================
#  sante.sh [-k] [--local] [--porte <fichier>] [--attendre <secondes>] <url>
#
#  Trooper répond-il, derrière sa porte provisoire (le mot de passe Apache,
#  jusqu'à la connexion par SMS du lot 3) ?
#    GET <url>/api/etat.php sans la porte  → 401
#    GET <url>/api/etat.php avec la porte  → 200 et un objet JSON ; accès ouvert
#      aux consultants et franchisés : 401 et {"connexion": true} de Trooper (la
#      porte passe, la connexion de l'ERP est exigée : R35)
#
#    -k                  ne pas vérifier le certificat (le premier certificat
#                        Let's Encrypt d'un domaine peut prendre une minute)
#    --local             joindre l'hôte de l'adresse sur CETTE machine (le Traefik
#                        du serveur), sans passer par le DNS ni par un proxy
#    --porte <fichier>   le mot de passe de la porte (utilisateur « trooper »),
#                        première ligne du fichier ; défaut /srv/trooper/porte.motdepasse
#                        (root seulement sur le serveur)
#    --attendre <s>      réessayer jusqu'à <s> secondes tant que la réponse n'est
#                        pas la bonne (défaut 0 : un seul essai)
#
#  Le mot de passe ne passe jamais en argument (curl le lit sur son entrée).
#  Rien de ce que l'API répond n'est affiché, seulement les codes HTTP et la
#  taille : le journal du déploiement (GitHub Actions) est public.
#  Sort en 0 si tout va, 1 sinon, 2 sur une erreur d'usage.
# =============================================================================
set -euo pipefail

usage() { sed -n '3,25p' "$0" | sed 's/^# \{0,2\}//' >&2; exit 2; }

OPTS=(); PORTE=/srv/trooper/porte.motdepasse; ATTENDRE=0; URL=""
while [ $# -gt 0 ]; do case "$1" in
  -k) OPTS+=(-k); shift;;
  --local) OPTS+=(--connect-to ::localhost: --noproxy '*'); shift;;
  --porte) [ $# -ge 2 ] || usage; PORTE="$2"; shift 2;;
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

[ -r "$PORTE" ] || { echo "ÉCHEC : le mot de passe de la porte est illisible ($PORTE ; en root sur le serveur)"; exit 1; }
MDP=$(head -n 1 "$PORTE" | tr -d '\r\n')
[ -n "$MDP" ] || { echo "ÉCHEC : le fichier du mot de passe de la porte est vide ($PORTE)"; exit 1; }
# Une ligne de configuration de curl : guillemets et barres obliques inverses échappés.
MDP=${MDP//\\/\\\\}; MDP=${MDP//\"/\\\"}

CORPS=$(mktemp); trap 'rm -f "$CORPS"' EXIT

# Le code HTTP de GET <url>/api/etat.php (000 : pas de réponse) ; le corps dans $CORPS.
appel() { # avec|sans
  local a=(-s -o "$CORPS" -w '%{http_code}' --max-time 20 ${OPTS[@]+"${OPTS[@]}"})
  : > "$CORPS"
  if [ "$1" = avec ]; then
    printf 'user = "trooper:%s"\n' "$MDP" | curl "${a[@]}" -K - "$URL/api/etat.php" 2>/dev/null || true
  else
    curl "${a[@]}" "$URL/api/etat.php" 2>/dev/null || true
  fi
}
# Un objet JSON, sans clé « erreur » (une page de l'API en panne répond {"erreur": …}).
json_ok() {
  python3 -I -c 'import json, sys
d = json.load(open(sys.argv[1], encoding="utf-8"))
sys.exit(0 if isinstance(d, dict) and "erreur" not in d else 1)' "$CORPS" 2>/dev/null
}
# Le refus de Trooper quand l'accès est ouvert : l'objet JSON {"connexion": true} (le 401 de la porte, lui, est une page
# HTML d'Apache) : la porte est passée, l'application et sa base ont répondu.
json_connexion() {
  python3 -I -c 'import json, sys
d = json.load(open(sys.argv[1], encoding="utf-8"))
sys.exit(0 if isinstance(d, dict) and d.get("connexion") is True else 1)' "$CORPS" 2>/dev/null
}

fin=$((SECONDS + ATTENDRE))
while :; do
  sans=$(appel sans)
  avec=$(appel avec); json=""
  if [ "$avec" = 200 ] && json_ok; then json="JSON lisible ($(wc -c < "$CORPS" | tr -d ' ') octets)"
  elif [ "$avec" = 401 ] && json_connexion; then json="JSON « connexion » de Trooper (accès ouvert : connexion de l'ERP exigée)"; fi
  if [ "$sans" = 401 ] && [ -n "$json" ]; then
    echo "  sans la porte : HTTP 401 ✓"
    echo "  avec la porte : HTTP $avec, $json ✓"
    echo "Trooper répond sur $URL : la porte est fermée sans le mot de passe, ouverte avec."
    exit 0
  fi
  [ "$SECONDS" -lt "$fin" ] || break
  sleep 3
done
if [ "$sans" = 401 ]; then m1="✓"; else m1="✗"; fi
if [ -n "$json" ]; then m2="✓"; elif [ "$avec" = 200 ]; then m2="✗ (pas un objet JSON, ou une erreur)"; else m2="✗"; fi
echo "  sans la porte : HTTP $sans (401 attendu) $m1"
echo "  avec la porte : HTTP $avec (200 et du JSON attendus ; accès ouvert : 401 « connexion » de Trooper) $m2"
echo "ÉCHEC : Trooper ne répond pas comme attendu sur $URL/api/etat.php"
exit 1
