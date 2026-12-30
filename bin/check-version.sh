#!/usr/bin/env bash
# Versjonsnummeret står tre steder. Stopper hvis de er ulike.
#   bin/check-version.sh          skriver versjonen
#   bin/check-version.sh v0.1.3   krever også at den er lik taggen
set -euo pipefail
cd "$(dirname "$0")/.."
header=$(sed -n 's/^ \* Version: *//p' odelsarv/odelsarv.php)
const=$(sed -n "s/^define('ODELSARV_VERSION', '\(.*\)');.*/\1/p" odelsarv/odelsarv.php)
stable=$(sed -n 's/^Stable tag: *//p' odelsarv/readme.txt)
if [ -z "$header" ] || [ "$header" != "$const" ] || [ "$header" != "$stable" ]; then
  echo "Ulike versjoner: topptekst «$header», ODELSARV_VERSION «$const», readme.txt «$stable»" >&2
  exit 1
fi
if [ $# -gt 0 ] && [ "$1" != "v$header" ]; then
  echo "Taggen er $1, men utvidelsen er $header" >&2
  exit 1
fi
echo "$header"
