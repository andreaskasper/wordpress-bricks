#!/bin/sh
# Collects all texts and compiles the German catalogue. Needs WP-CLI.
set -e
cd "$(dirname "$0")/.."
node tools/strings.mjs > /dev/null
wp i18n make-pot plugin plugin/languages/goo1-builder.pot --domain=goo1-builder --no-location --skip-js --exclude=build "$@"
sed -i 's#https://wordpress.org/support/plugin/plugin#https://github.com/andreaskasper/wordpress-bricks/issues#' plugin/languages/goo1-builder.pot
python3 tools/po.py
wp i18n make-php plugin/languages "$@"
