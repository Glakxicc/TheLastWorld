#!/bin/sh
# Vérifie le site en ligne après un envoi sur IONOS : redirections, en-têtes de sécurité,
# compression, fichiers privés inaccessibles. Usage : ./tools/check-deploy.sh [https://www.thelastworld.fr]
SITE="${1:-https://www.thelastworld.fr}"
APEX="$(printf %s "$SITE" | sed 's#://www\.#://#')"
HTTP_SITE="$(printf %s "$SITE" | sed 's#^https:#http:#')"
FAILED=0

ok() { printf '  OK    %s\n' "$1"; }
ko() { printf '  ÉCHEC %s\n' "$1"; FAILED=1; }

status() { curl -s -o /dev/null -w '%{http_code}' --max-time 15 "$1"; }
location() { curl -s -o /dev/null -w '%{redirect_url}' --max-time 15 "$1"; }
header() { curl -s -D - -o /dev/null --max-time 15 ${3:+-H "$3"} "$1" | tr -d '\r' | grep -i "^$2:" | head -1; }

if [ "$(status "$SITE/")" = 000 ]; then
  echo "Site injoignable ($SITE) : connexion ou certificat HTTPS en échec. Vérifiez le SSL dans l'espace IONOS."
  exit 2
fi

echo "Redirections"
[ "$(location "$APEX/")" = "$SITE/" ] && ok "$APEX/ → $SITE/" || ko "$APEX/ ne redirige pas vers $SITE/ (domaine sans www : voir README)"
[ "$(location "$HTTP_SITE/pages/lore.html")" = "$SITE/pages/lore.html" ] && ok "HTTP → HTTPS" || ko "HTTP ne redirige pas vers HTTPS"
[ "$(location "$SITE/index.html")" = "$SITE/" ] && ok "/index.html → /" || ko "/index.html ne redirige pas vers /"

echo "Pages"
for path in / /pages/actus.html /pages/lore.html /pages/joinus.html /pages/dashboard.html /pages/mentions-legales.html \
  /robots.txt /sitemap.xml /llms.txt /assets/fonts/black-ops-one.woff2 /assets/vendor/toastify.js /assets/images/home-background.webp; do
  [ "$(status "$SITE$path")" = 200 ] && ok "$path" || ko "$path ne répond pas 200"
done
[ "$(status "$SITE/page-qui-n-existe-pas")" = 404 ] && ok "page inconnue → 404" || ko "page inconnue ne répond pas 404"

echo "En-têtes de sécurité"
for name in Strict-Transport-Security Content-Security-Policy X-Content-Type-Options X-Frame-Options Referrer-Policy Permissions-Policy; do
  [ -n "$(header "$SITE/" "$name")" ] && ok "$name" || ko "$name absent"
done
[ -z "$(header "$SITE/api/me.php" set-cookie)" ] && ok "aucun cookie pour un visiteur non connecté" || ko "cookie déposé sans connexion"

echo "Performance"
header "$SITE/assets/css/styles.css" content-encoding "Accept-Encoding: gzip" | grep -qi gzip && ok "compression gzip" || ko "CSS non compressé"
header "$SITE/assets/images/home-background.webp" cache-control | grep -q max-age && ok "cache des images" || ko "pas de cache sur les images"

echo "Fichiers privés (doivent être refusés)"
for path in /api/config.php /api/config.example.php /api/lib/db.php /api/data/site.sqlite /api/data/ratelimit.json \
  /api/data/icons/index.json /api/data/sessions/ /.htaccess /.git/HEAD /.env /README.md /modpack/ /api/; do
  code="$(status "$SITE$path")"
  case "$code" in 403|404) ok "$path ($code)" ;; *) ko "$path accessible ($code)" ;; esac
done

[ "$FAILED" = 0 ] && echo "Tout est bon." || { echo "Des vérifications ont échoué."; exit 1; }
