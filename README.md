# Inkmate Partien

The WordPress plugin of [Inkmate](https://inkmate.eu): a chess club shows its season, its team matches and its games on its
own site. What it does for a club stands in [`inkmate-partien/readme.txt`](inkmate-partien/readme.txt).

- `inkmate-partien/` is the plugin, without a build step: what lies there is what runs.
- `dev/fake-inkmate.mjs` answers like Inkmate's read API, with a made-up club.
- `tests/` run inside a real WordPress; only Inkmate is faked.

## Working on it

Needs Docker, Node and Python. On Windows run these in Git Bash with `MSYS_NO_PATHCONV=1`.

```bash
docker compose up -d
docker compose run --rm cli sh /dev-files/set-up.sh http://localhost:8097
```

The site is http://localhost:8097 (user `admin`, password `local-only`). The tests need
[phpunit-10.phar](https://phar.phpunit.de/phpunit-10.phar) as `.tools/phpunit.phar`:

```bash
docker compose run --rm cli sh /dev-files/run-tests.sh
```

The oldest supported WordPress beside it:

```bash
export WP_TAG=6.5-php8.1-apache CLI_TAG=cli-php8.1 PORT=8197 FAKE_PORT=8198
docker compose -p inkmate-wp65 up -d
docker compose -p inkmate-wp65 run --rm cli sh /dev-files/set-up.sh http://localhost:8197
docker compose -p inkmate-wp65 run --rm cli sh /dev-files/run-tests.sh
```

Against the real Inkmate instead of the stand-in, for example after a change of its read API or webhook: run Inkmate's API
locally with a throwaway PostgreSQL and `Webhooks__AllowInsecureTargets=true`, and a WordPress of its own beside it with
`APP_URL=http://host.docker.internal:<port of the API>`, another `PORT` and `FAKE_PORT` and `docker compose -p <name>`. The club
needs Pro, the accepted data processing agreement and its provider details to publish a game, and the players an age mark:
without one the page says "Partie nicht öffentlich". A change reaches the page after 11 to 15 seconds.

Before a release also:

| What | How |
|---|---|
| Settings, editor and pages in a browser | `node dev/walk.cjs <folder of playwright> <folder for pictures>` |
| Every view, wide and narrow | `node dev/shots.cjs <folder of playwright> <folder for pictures>` |
| Page caches leave out pages with games | `docker compose run --rm cli sh /dev-files/page-caches.sh http://localhost:8097 wp-super-cache w3-total-cache wp-fastest-cache` |
| The rules of wordpress.org | the plugin "Plugin Check": `wp plugin check inkmate-partien` |

The texts in the code are English. The German ones stand in `dev/german.txt`; `python dev/translate.py` writes the `.po` and fails
when one is missing, `wp i18n make-mo wp-content/plugins/inkmate-partien/languages` makes the `.mo`.

`python dev/build-zip.py` packs the ZIP.

`.wordpress-org/` holds the pictures of the plugin's page on wordpress.org: icon, banner (English and German) and screenshots.
They go into the folder `assets` of its SVN, not into the ZIP. `node dev/listing.cjs <folder of playwright> <folder of
Inkmate.Web>` makes them anew from the test site; their captions stand in `readme.txt` in the same order.

## Licence

GPL-2.0-or-later. The pieces are by Cburnett (GPL-2.0-or-later), chess.js is by Jeff Hlywa (BSD-2-Clause).
