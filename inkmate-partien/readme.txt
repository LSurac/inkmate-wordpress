=== Inkmate Partien ===
Contributors: lsurac
Tags: chess, pgn, schach, club, games
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Shows your chess club's season, team matches and games from Inkmate on your own pages. New games appear by themselves.

== Description ==

[Inkmate](https://inkmate.eu) turns the photographed scoresheets of a team match into checked and commented games. This plugin shows them on your club's WordPress site, without code.

There are two ways, both with the block "Inkmate Partien":

* **With a link (every booked plan).** Paste the link or the code Inkmate gives you. The games appear in a frame of Inkmate, by default only after the visitor clicks.
* **With a key (Pro plan).** Choose the team and the season in the editor. Your server fetches the games, and they become part of your page: your theme's fonts and colours, readable by search engines, with a board to replay them. Your visitors have no contact with Inkmate.

A match opens on the season's page and a game on the match's. One page per team is enough.

Shortcodes for the classic editor:

* `[inkmate-saison mannschaft="3"]` - the matches of the current season, or of `saison="12"`
* `[inkmate-kampf id="4711"]` - one match, or with `mannschaft="3"` always the latest one with games
* `[inkmate-partie id="..."]` - one game
* `[inkmate-embed url="https://app.inkmate.eu/de/embed/..."]` - a link from Inkmate

= Names and games that are taken back =

Players can take back their game or their name in Inkmate. The plugin keeps answers for 24 hours at most, looks for changes every 15 minutes (with the webhook within seconds) and removes what is gone. It keeps the pages with games out of page caches that respect `DONOTCACHEPAGE`, as the common cache plugins do. If your web host or a CDN stores whole pages regardless, exclude these pages there.

== External services ==

This plugin needs Inkmate, a paid service with a free trial for chess clubs, run by Leonard Surac, Germany.

* **With a key**, your server calls `https://app.inkmate.eu/api/v1/` when a page with games is opened and its copy is older than 15 minutes, and when an editor chooses a team, match or game. It sends the club's key and the version of the plugin, nothing about your visitors.
* **With a link**, the visitor's browser loads the games from `https://app.inkmate.eu`. This sends the visitor's IP address and browser details there, by default only after a click on "Load the games".

[Terms](https://app.inkmate.eu/de/agb), [privacy policy](https://app.inkmate.eu/de/datenschutz).

== Installation ==

1. Install and activate the plugin.
2. With the Pro plan: an owner or admin of the club creates a key in Inkmate (Account, "Access for your website and software", only "Read games"). Enter it under "Inkmate Partien". It can also stand in `wp-config.php` as `INKMATE_API_KEY`.
3. Add the block "Inkmate Partien" to a page.
4. Optional, for changes within seconds: enter the address of the webhook in Inkmate and its secret in the settings (or as `INKMATE_WEBHOOK_SECRET` in `wp-config.php`).

== Frequently Asked Questions ==

= Do I need an account at Inkmate? =

Yes, your club does. Without one there are no games to show.

= Can I change the look? =

The games take the fonts and colours of your theme. In the additional CSS you can set `.inkmate { --inkmate-accent: #1f5b3c; --inkmate-light: #eef0e5; --inkmate-dark: #8fae8b; }`.

= Who made the pieces and the chess logic? =

The pieces are by Cburnett (GPL-2.0-or-later), the rules of chess come from chess.js by Jeff Hlywa (BSD-2-Clause). Both are part of the plugin.

== Screenshots ==

1. A game to replay, with comments, in your theme's fonts and colours.
2. The season of a team.
3. A match with its report and boards.
4. Season, match and game on a phone.
5. The block in the editor: choose the team and the season.
6. The connection to Inkmate in the settings.

== Changelog ==

= 0.1.0 =
* First version.
