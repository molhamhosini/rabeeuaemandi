#!/usr/bin/env bash
# Updates the live site on Hostinger from a commit, without touching .env, vendor, storage or
# uploads. Run it in the hPanel File Manager terminal:
#   bash <(curl -sL https://raw.githubusercontent.com/molhamhosini/rabeeuaemandi/<commit>/scripts/deploy-live.sh) <site-commit> <web-build-commit>
# Never press "redeploy" in hPanel Git: public_html is a symlink to ~/rabee-app/public.
set -euo pipefail
SITE=${1:?site commit}
WEB=${2:?web-build commit}
APP=~/rabee-app
PHP=/opt/alt/php83/usr/bin/php
STAMP=$(date +%Y%m%d-%H%M%S)
REL=~/rel/$STAMP
mkdir -p "$REL" ~/backups
cd "$REL"

echo "== download"
curl -fsSL "https://codeload.github.com/molhamhosini/rabeeuaemandi/tar.gz/$SITE" | tar xz
curl -fsSL "https://codeload.github.com/molhamhosini/rabeeuaemandi/tar.gz/$WEB" | tar xz
SRC=$(ls -d rabeeuaemandi-"$SITE"*/website)
WEBSRC=$(ls -d rabeeuaemandi-"$WEB"*/app-web)
test -f "$SRC/artisan" && test -f "$WEBSRC/index.html"

echo "== backup code and database"
tar czf ~/backups/rabee-code-$STAMP.tgz -C "$APP" --exclude=vendor --exclude=storage --exclude=public/uploads .
DBN=$(grep -E '^DB_DATABASE=' "$APP/.env" | cut -d= -f2- | tr -d '"')
DBU=$(grep -E '^DB_USERNAME=' "$APP/.env" | cut -d= -f2- | tr -d '"')
DBP=$(grep -E '^DB_PASSWORD=' "$APP/.env" | cut -d= -f2- | tr -d '"')
MYSQL_PWD="$DBP" mysqldump -u"$DBU" --single-transaction "$DBN" | gzip > ~/backups/rabee-db-$STAMP.sql.gz
ls -la ~/backups/rabee-code-$STAMP.tgz ~/backups/rabee-db-$STAMP.sql.gz

echo "== copy site"
cd "$APP"
$PHP artisan down --retry=15 || true
trap '$PHP artisan up; echo "!! failed, site is back up; backups in ~/backups"' ERR
rsync -a "$REL/$SRC/" "$APP/" --exclude .env --exclude vendor --exclude storage --exclude public/uploads --exclude public/app
echo "== migrate"
$PHP artisan migrate --force
$PHP artisan config:cache
$PHP artisan route:cache
$PHP artisan view:cache
echo "== copy app"
rsync -a --delete "$REL/$WEBSRC/" "$APP/public/app/"
$PHP artisan up
echo "== done $STAMP (backups in ~/backups)"
