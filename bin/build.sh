#!/usr/bin/env bash
# Lager dist/odelsarv-wordpress.zip, filen bonden laster ned og installerer.
set -euo pipefail
cd "$(dirname "$0")/.."
version=$(bin/check-version.sh)
zip="$PWD/dist/odelsarv-wordpress.zip"
mkdir -p dist
rm -f "$zip"
# Faste rettigheter, tider og rekkefølge: samme kode gir samme zip.
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
cp -r odelsarv "$work/odelsarv"
find "$work/odelsarv" -type d -exec chmod 755 {} +
find "$work/odelsarv" -type f -exec chmod 644 {} +
export TZ=UTC
find "$work/odelsarv" -exec touch -d "2026-01-01 00:00:00" {} +
(cd "$work" && find odelsarv | LC_ALL=C sort | zip -X -9 -q "$zip" -@)
# Zip-filen legges i public/ i odelsarv-app. Der stopper testutleggingen hvis den finner
# produksjonsserverens id i en lesbar fil, så innholdet må være komprimert.
if grep -aq "zktalamumjhxmtoweenq" "$zip"; then
  echo "Zip-filen er ikke komprimert" >&2
  exit 1
fi
echo "dist/odelsarv-wordpress.zip, versjon $version"
