#!/bin/sh
# Runs in the cli container: does a page cache keep a page with games? A plain page shows that the cache itself works.
# sh page-caches.sh <address of the site> <plugin>...
cd /var/www/html
host=${1#http://}
shift
wp option get inkmate_partien_key > /dev/null 2>&1 || wp option add inkmate_partien_key imk_local-test-key --autoload=no > /dev/null
for plugin in "$@"; do
	if ! wp plugin install "$plugin" --activate > /tmp/install.txt 2>&1; then
		echo "$plugin: not installed: $(tail -1 /tmp/install.txt)"
		continue
	fi
	case $plugin in
		w3-total-cache) wp w3-total-cache option set pgcache.enabled true --type=boolean > /dev/null 2>&1 ;;
		wp-super-cache) wp eval 'wp_cache_enable();' > /dev/null 2>&1 ;;
		cache-enabler) wp eval 'Cache_Enabler::update_backend();' > /dev/null 2>&1 ;;
		wp-fastest-cache) wp option update WpFastestCache '{"wpFastestCacheStatus":"on"}' > /dev/null 2>&1 ;;
	esac
	# New addresses for every run, so that no file of an earlier one counts.
	run=$(date +%s)
	wp post create --post_type=page --post_status=publish --post_name="plain-$run" --post_title=Plain --post_content='Nothing special.' > /dev/null
	wp post create --post_type=page --post_status=publish --post_name="games-$run" --post_title=Games --post_content='<!-- wp:inkmate/partien {"team":3} /-->' > /dev/null
	for page in "plain-$run" "games-$run" "games-$run"; do
		curl -s -o "/tmp/$page" -H "Host: $host" "http://wordpress/$page/"
		sleep 1
	done
	grep -q '7 Partien' "/tmp/games-$run" || echo "$plugin: INVALID, the page shows no games"
	for kind in plain games; do
		echo "$plugin: $kind page kept $(find wp-content/cache -path "*$kind-$run*" -type f | wc -l) times $(find wp-content/cache -path "*$kind-$run*" -type f | head -2 | tr '\n' ' ')"
	done
	wp plugin deactivate "$plugin" > /dev/null 2>&1
done
