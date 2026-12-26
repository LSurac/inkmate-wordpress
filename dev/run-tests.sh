#!/bin/sh
# Runs in the cli container of a set-up WordPress. The tests use its database and put the key back afterwards.
set -e
cd /var/www/html
key=$(wp option get inkmate_partien_key 2> /dev/null || true)
php /tools/phpunit.phar --no-configuration --do-not-cache-result --bootstrap /tests/bootstrap.php --display-warnings --display-deprecations /tests || status=$?
[ -z "$key" ] || wp option update inkmate_partien_key "$key" --autoload=no > /dev/null
exit "${status:-0}"
