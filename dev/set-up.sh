#!/bin/sh
# Runs in the cli container: installs WordPress in German with a page per view of the plugin.
set -e
cd /var/www/html
until wp core version > /dev/null 2>&1; do sleep 1; done
until wp db check > /dev/null 2>&1; do sleep 1; done
if ! wp core is-installed 2> /dev/null; then
	wp core install --url="$1" --title='SC Musterstadt' --admin_user=admin --admin_password=local-only --admin_email=admin@example.org --skip-email
fi
wp language core install de_DE --activate > /dev/null
wp option update timezone_string Europe/Berlin
wp rewrite structure '/%postname%/' > /dev/null
wp plugin activate inkmate-partien
# The made-up key of dev/fake-inkmate.mjs.
wp option get inkmate_partien_key > /dev/null 2>&1 || wp option add inkmate_partien_key imk_local-test-key --autoload=no
page() { wp post create --post_type=page --post_status=publish --post_name="$1" --post_title="$2" --post_content="$3" --porcelain; }
if [ -z "$(wp post list --post_type=page --name=saison --format=ids)" ]; then
	page saison '1. Mannschaft' '<!-- wp:paragraph --><p>Unsere Erste spielt an acht Brettern, meist sonntags um 10 Uhr im Bürgerhaus.</p><!-- /wp:paragraph --><!-- wp:inkmate/partien {"team":3,"align":"wide"} /-->'
	page zweite '2. Mannschaft' '<!-- wp:inkmate/partien {"team":4} /-->'
	page kampf 'Letzter Kampf' '[inkmate-kampf mannschaft="3"]'
	page partie 'Partie des Monats' '[inkmate-partie id="Game2AAAAAAAAAAAAAAAAA"]'
	page per-link 'Partien per Link' '<!-- wp:inkmate/partien {"url":"http://inkmate:8098/de/embed/team-season/abc","title":"Partien der 1. Mannschaft"} /-->'
fi
