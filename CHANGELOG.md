# AbuseIPDB Changelog

File headers (`@version` / `@updated`) record the release that last modified
each file, not the current release, the same convention as Zen Cart core.

## v4.2.0 (12-27-2026)

AbuseIPDB list

- New: the plugin can load AbuseIPDB's own list of the worst addresses once a
  day. A visitor on it is blocked without a lookup, which leaves more of your
  daily lookups for other visitors. Off by default. No cron job is needed.
- An address that AbuseIPDB takes off the list stays blocked for a number of
  days you choose, and you set how many addresses to keep at most.
- Who's Online shows a black shield for a visitor on the list. The console
  has a tile with the size of the list, its last update, the visitors blocked
  today and an **Update now** button. IP Lookup says whether an address is on
  the list, and the log has its own wording for it.

Session blocks

- An IP that your own `.htaccess` allows with `Allow from` is logged once,
  not on each page view.
- Bug fix: a `Deny from` line of your own that has no effect, for example
  because of an `Allow from all`, no longer counts as a block. The plugin
  then blocks the IP itself.
- More ways to write a section for Apache 2.2 are recognized, so that no
  block goes in there.
- The red message covers more files.
- The upgrade no longer logs a line about the blocks of v4.0.9 or earlier
  when there are none.

Other

- The settings for session rate limiting now say that each page view counts
  as one session.
- Bug fix: the upgrade from v4.0.4 or earlier could stop with database errors
  on a server with strict database settings.
- README: clearer advice for access rules set in a folder above the store.

Upgrade from any version with Upgrade in Plugin Manager. Three settings are
added.

## v4.1.2 (12-26-2026)

Session blocks

- Improved handling of older sections in `.htaccess`. The upgrade takes more
  of them out by itself, and the red message covers more files.
- The red message now says to copy your rules into the `<RequireAll>` instead
  of moving them.

Other

- README: what to check when access rules are set in a folder above the store.

Upgrade from any version with Upgrade in Plugin Manager. No settings are
added. If your `.htaccess` has access rules of its own, check afterwards that
they work.

## v4.1.1 (12-25-2026)

Session blocks

- Security: the upgrade takes out the section of an earlier version wherever
  it stands in `.htaccess`, also when the file was edited since. v4.1.0 could
  leave a part of it beside access rules of your own, such as a password.
- When lines in there may be yours, they stay, and a red message names them.
  It is shown after the upgrade, after an uninstall and in the console.
- Bug fix: a rule of your own that you put inside the section's
  `<RequireAll>`, such as a password, always stays. v4.1.0 could turn it into
  a comment.
- Bug fix: a `<RequireAll>` that Apache 2.4 skips, in a section for Apache
  2.2, is no longer used for blocks.
- Blocking an IP that your own `.htaccess` allows with `Allow from` now says
  so. Before, the console showed it as blocked.

Other

- The manifest names the oldest Zen Cart version, for the check that Zen Cart
  3.0.0 adds.
- README: the section has not been tested on LiteSpeed.

Upgrade from any version with Upgrade in Plugin Manager. No settings are
added. If your `.htaccess` has access rules of its own, check afterwards that
they work.

## v4.1.0 (12-24-2026)

Session blocks

- Security: a block in `.htaccess` no longer switches off access rules of
  your own, such as a password or an allowed IP. A file with such rules is
  left alone, and the console shows why. The upgrade takes out sections that
  earlier versions wrote beside them. Rules set above the store's folder stay
  in force too.
- Bug fix: blocks go into an existing `<RequireAll>` only when it covers the
  whole folder. In a `<FilesMatch>` they had almost no effect.
- Bug fix: a whitelisted IPv6 address is not blocked in `.htaccess`, and the
  console recognizes your own, however the address is written.
- The section is taken out with its last block, and the file is then exactly
  as it was before. The same goes for uninstall.

Admin

- Bug fix: malformed requests to the console page no longer log PHP warnings.
- Bug fix: a note or a search with characters such as `&` or `<` is shown the
  way it was typed.
- The console says so when an IP address in a request is not valid.

Other

- The shared functions are loaded only where they are used, so that a later
  upgrade cannot load them twice.
- On a Zen Cart version that is too old, the installer names the version it
  really needs, which is 2.1.0. 2.2.2 or later is still recommended.
- README: how to use blocks together with access rules of your own.

Upgrade from any version with Upgrade in Plugin Manager. No settings are
added. If your `.htaccess` has access rules of its own, check afterwards that
they work.

## v4.0.19 (12-24-2026)

Lookups

- Bug fix: a slow or unreachable AbuseIPDB service no longer holds up the
  store. A lookup takes three seconds at most, and after a failure lookups
  pause for one minute, or for up to 15 minutes when the quota has run out.
  Before, every new visitor waited for the service, and with the quota used
  up every page view asked again.
- Bug fix: a companion plugin whose table has no `defer_count` column no
  longer stops the storefront with an error.

Flood protection

- Bug fix: flood blocks end after their reset time. 2-octet and 3-octet
  blocks had no time limit and could last for days. Country and foreign
  flood counted the seconds as minutes, so 1800 lasted 30 hours instead of
  30 minutes. Visitors who come back after a reset are counted again.
- New settings `2-Octet Flood Minimum Score` and `3-Octet Flood Minimum
  Score`, for stores whose real customers share an IP range. Both start at
  0, which blocks as before.

Lists

- Bug fix: a full IP in the blacklist file no longer also blocks longer
  ones, such as 192.0.2.40 for 192.0.2.4. Partial entries match whole parts.
- Whitelist, blacklist and test IPs may have a space after the comma, and
  IPv6 addresses match however they are written.

Session blocks

- Bug fix: a new block is written to `.htaccess` at once. The latest one
  could be missing until the next block was added.
- Uninstall removes the module's section from `.htaccess`, so no IP stays
  blocked, and removes the `.htaccess` backups. If the file cannot be
  changed, a message says which lines to delete.

Admin

- Security: the blacklist button on Who's Online now needs the admin
  security token.
- Security: the debug log no longer contains the API key.
- Who's Online, the console's IP Lookup and the storefront use the same
  rules, so a shield is shown only while the visitor is really blocked.
- The dashboard widget shows how many IPs are blocked now. It counted lines
  of the log before.

Other

- Bug fix: IP cleanup runs once a day instead of on every page view, and an
  upgrade no longer resets `Cache Cleanup Period (in days)` to 10.
- Bug fix: two visitors arriving at the same moment on a new installation
  no longer get an error page.
- Bug fix: the Page Not Found option works for a store in a subfolder.
- Bug fix: Test Mode blocks a test IP from its first page view.
- Uninstall removes the plugin's entries from the admin profiles.
- On a Zen Cart version that is too old, the installer shows a message
  instead of an error page.
- Removed an unused example page.
- README corrected where it did not match the code, and an Uninstall
  section added.

Upgrade from v4.0.18 with Upgrade in Plugin Manager. Two settings are added.
Flood blocks are shorter now. If you want longer ones, raise the `Flood
Reset (seconds)` settings.

## v4.0.18 (11-23-2026)

- French and Japanese translations of the admin text are included.
- The API quota line on the console is now one template that holds both
  numbers, so a language with a different word order can translate it.
- The English setting titles and descriptions and the English Plugin Manager
  name and description are no longer shipped as language files. English
  comes from the database, as it always has, and a translation overrides it.
- No change to blocking, scoring, flood or console logic. A normal Plugin
  Manager Upgrade from v4.0.17 is all that is needed.

## v4.0.17 (11-21-2026)

- New setting `Additional Home Country Codes`, for stores that sell in more
  than one country. The countries listed there, for example `CA,GB`, are
  treated exactly like the `Default Country Code`: foreign flood skips them
  and their counters use the country flood reset time. Country flood
  applies to them as it does to the default country. Empty by default, so
  nothing changes on upgrade.
- Who's Online no longer shows a foreign flood shield for a home country,
  and the console's IP Lookup tab marks the country counter of a home
  country.
- All admin text now comes from language files: the AbuseIPDB Console, the
  Who's Online shields and legend, the dashboard widget and the settings
  page helpers. The title and description of every setting, the settings
  group and the Plugin Manager name and description can be translated too.
  Anything not translated falls back to English.
- `manifest.php` now links to this changelog.
- README rewritten and screenshots added.

Upgrade from v4.0.16 with Upgrade in Plugin Manager. One setting is added.

## v4.0.16 (11-13-2026)

- Bug fix: uninstalling the plugin now removes only its own settings. On
  some stores the previous uninstaller could also remove unrelated settings
  that shared its configuration group.

## v4.0.15 (10-05-2026)

- Added the AbuseIPDB Console under Tools to view, add and remove
  `.htaccess` session blocks, look up an IP and read the module logs.
- Session blocks now expire automatically (default 30 days), and existing
  blocks are imported on upgrade.
- Three new settings added.

## v4.0.14

- Bug fix: prevented `.htaccess` corruption when several requests add
  session blocks at the same time. Writes are now locked, and atomic where
  the server allows.
- API Quota Telemetry displays as a readable summary on the settings page.

## v4.0.13 (09-05-2026)

- Quota telemetry. The module captures the daily quota headers AbuseIPDB
  returns with every API response (limit, remaining, reset, and 429 with
  `Retry-After` when exhausted) and stores them in an internal setting for
  companion tools to read. No change to blocking and no extra API calls.

## v4.0.12

- Apache 2.4 `.htaccess` syntax, migrated automatically.
- Zero configuration Who's Online integration.
- Optional triage defer integration for companion plugins.
- "Trust Cloudflare?" setting.
- `includes/blacklist.txt` is created automatically.

## v4.0.9

- Bug fixes.

## v4.0.6

- Session rate limiting now queues IPs in a new `abuseipdb_actions` table,
  which reduces `.htaccess` write delays and prevents duplicate log entries.

## v4.0.5

- The admin dashboard widget shows session rate limiting blocks in
  `.htaccess`.

## v4.0.4

- Bug fix: resolved a country code population bug and removed a duplicate
  setting in the installer.

## v4.0.3

- Added session rate limiting to block IPs that create sessions too
  quickly, with a configurable threshold, time window and reset period.
  IPs are blocked in `.htaccess` (Apache only) and logged in
  `abuseipdb_session_blocks.log`.

## v4.0.2

- Flood tracking resets per flood type after the reset period, so returning
  IPs are counted again.
- Who's Online shields gained colors for flood blocks and superscripts for
  2F and 3F.

## v4.0.1

- Added upgrade support. Earlier versions can be upgraded without
  uninstalling.

## v4.0.0

- Major update: flood detection by 2-octet prefix, 3-octet prefix, country
  and foreign country, with a minimum score rule, manual country blocking
  and a longer cache for high scores.

## v3.0.0 to v3.0.4

- v3.0.4: Unified GitHub merges with minor updates for consistency.
- v3.0.3: The dashboard widget moved to an observer class.
- v3.0.2: Added the total settings count.
- v3.0.1: Bug fix for undefined constants.
- v3.0.0: Migrated to the encapsulated plugin architecture.

## v2.0.0 to v2.1.6

- v2.1.6: Minor code optimizations.
- v2.1.5: More consistent date handling.
- v2.1.4: Better fallback when the API fails.
- v2.1.3: AbuseIPDB scores on the Who's Online page.
- v2.1.2: Verification badge widget on the admin home page.
- v2.1.1: More admin log options.
- v2.1.0: Fixed an error in the installation file.
- v2.0.9: Configurable response for blocked IPs (Page Not Found or 403
  Forbidden). Back to Zen Cart's own spider detection.
- v2.0.8: IP blocking from a blacklist file.
- v2.0.7: Improved spider detection.
- v2.0.6: Code optimizations, improved logging and cache handling.
- v2.0.5: Option to log spiders that skipped the IP check.
- v2.0.4: Option to let known spiders skip the IP check.
- v2.0.3: Maintenance table for IP cleanup control.
- v2.0.2: IP cleanup with configurable settings. The API call log became
  daily.
- v2.0.1: Table name reference updated for compatibility.
- v2.0.0: Switched from session caching to database caching.

## v1.0.2

- Fixed a typo in the admin installation and corrected the license type.
