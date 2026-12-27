# AbuseIPDB for Zen Cart

![AbuseIPDB](https://socialify.git.ci/CcMarc/AbuseIPDB/image?custom_description=Block+abusive+IPs+on+your+Zen+Cart+store+with+AbuseIPDB+scores%2C+flood+protection+and+session+rate+limiting&description=1&font=Inter&forks=1&issues=1&language=1&name=1&owner=0&pattern=Signal&pulls=1&stargazers=1&theme=Auto)

[![Version](https://badgen.net/badge/version/v4.2.0/0e8a16)](https://github.com/CcMarc/AbuseIPDB/blob/main/CHANGELOG.md) [![PHP](https://badgen.net/badge/php/8.0%2B/777BB4)](https://www.php.net/)
[![Zen Cart](https://badgen.net/badge/zen%20cart/2.2.2%2B/F6851F)](https://www.zen-cart.com/)
[![License](https://badgen.net/badge/license/GPL/blue)](LICENSE.md)
[![Last Commit](https://badgen.net/github/last-commit/CcMarc/AbuseIPDB/main)](https://github.com/CcMarc/AbuseIPDB/commits/main)
[![Release](https://badgen.net/github/release/CcMarc/AbuseIPDB)](https://github.com/CcMarc/AbuseIPDB/releases/latest)

Protects a Zen Cart store from abusive IP addresses. Each visitor's IP is
checked against the [AbuseIPDB](https://www.abuseipdb.com) confidence score
and blocked when the score passes your threshold.

Around that sit the tools a busy store needs: a cache and AbuseIPDB's own
list of the worst addresses that keep API calls low, flood protection by IP
range and by country, manual whitelists and blacklists, country blocking,
and session rate limiting that writes blocks to `.htaccess`. Everything is
managed from the admin.

## How it presents

- **Configuration > AbuseIPDB Settings**: every setting, with the installed
  version and a count of settings so you can see nothing is missing.
- **Tools > AbuseIPDB Console**: the IPs blocked in `.htaccess`, an IP
  lookup, and the module's logs.
- **Who's Online**: the AbuseIPDB score beside each visitor, a colored
  shield when the visitor is blocked, and a legend for the shields.
- **Admin home**: an optional widget with your AbuseIPDB contributor badge
  and recent session blocks.
- **Storefront**: nothing changes for normal visitors. A blocked visitor
  gets a 403 or your Page Not Found page.

![The AbuseIPDB Console](images/console.png)

![IP Lookup](images/lookup.png)

![Who's Online with scores and shields](images/whos-online.png)

## Requirements

- Zen Cart 2.2.2 or later. 2.2.3 is recommended, above all with session
  rate limiting, because it is stricter about where it takes a visitor's IP
  from
- PHP 8.0 or later (PHP 8.5 recommended)
- Apache 2.4 for session blocking in `.htaccess` (`Require not ip`), and an
  `.htaccess` file in the store's root folder. Zen Cart does not ship one,
  so create an empty file if you have none
- A free [AbuseIPDB](https://www.abuseipdb.com) account and API key

## Install

As with any plugin, install on a development or staging copy of your store
first.

1. Upload the `zc_plugins/AbuseIPDB/` folder into your store's
   `zc_plugins/` directory.
2. Admin > Modules > Plugin Manager > AbuseIPDB > Install.
3. Open Configuration > AbuseIPDB Settings, enter your API key and set
   **Enable AbuseIPDB?** to true.

The installer creates the settings, its tables and `includes/blacklist.txt`
(an existing file is kept). The Who's Online integration is automatic. No
core file is uploaded or changed.

## Upgrade

Upload the new version folder beside the installed one and use **Upgrade**
in Plugin Manager. Settings, cached scores and blocks are kept. Read the row
of your version and the rows above it.

| From | What to know |
| ---- | ------------ |
| v4.1.2 | The [AbuseIPDB list](#abuseipdb-list) is new. It is off until you turn it on. Three new settings |
| v4.1.0 or v4.1.1 | If your `.htaccess` has access rules of its own, such as a password, check in a private browser window that they work. These versions could leave a part of an older section beside them. The upgrade shows a red message when it finds one, with the lines to look at. The plugin cannot see rules set in a folder above the store. If you have some there, look in the store's `.htaccess` for a `<RequireAll>` with `Require all granted` in it and no `AuthMerging` line directly above it, and delete it if you do not need it. No new settings |
| v4.0.10 to v4.0.19 | If your `.htaccess` has access rules of its own, such as a password or `Require ip`, a block from these versions could switch them off. The upgrade takes it out, or shows a red message with the lines to look at when some of them may be yours. The plugin cannot see rules set in a folder above the store. If you have some there, look in the store's `.htaccess` for a `<RequireAll>` with `Require all granted` in it and no `AuthMerging` line directly above it, and delete it if you do not need it. Check afterwards in a private browser window that your rules work, and see [Access rules of your own](#access-rules-of-your-own). No new settings |
| v4.0.17 or v4.0.18 | Flood blocks are shorter: they now end after their `Flood Reset (seconds)` setting. Before, 1800 meant 30 hours for country and foreign flood, and 2-octet and 3-octet blocks had no time limit. Raise the settings if you want longer blocks. Two new settings, the minimum scores for 2-octet and 3-octet flood, start at 0, which blocks as before |
| v4.0.16 | One new setting, `Additional Home Country Codes`, empty by default. Nothing changes until you fill it in |
| v4.0.15 | If you plan to uninstall the plugin, upgrade first so the corrected uninstaller is the one that runs |
| v4.0.14 | The AbuseIPDB Console is added under Tools. Existing `.htaccess` session blocks are imported and show as "Imported". Blocks now expire after 30 days by default, counted from the day you upgrade. Set `Session Block Expiry (days)` to 0 to keep the old behavior |
| v4.0.12 or v4.0.13 | No action needed |
| v4.0.9 or earlier | `whos_online.php` no longer needs to be uploaded, so a customized copy can go back to the stock file. `.htaccess` session blocks are converted to Apache 2.4 syntax, with a backup made first |
| Below v3.0.0 | Earlier versions were not encapsulated plugins. Their files are removed automatically when this version is installed |

## Setup

### API key

1. Sign up at [AbuseIPDB](https://www.abuseipdb.com) and create an API key
   in your account.
2. Paste it into **AbuseIPDB: API Key** in the settings.
3. [Verify your domain](https://www.abuseipdb.com/account/webmasters) in
   the AbuseIPDB Webmasters section. This raises the free daily limit from
   1,000 checks to 3,000.

### Contributor badge widget (optional)

Showing the AbuseIPDB contributor badge on your admin home page can raise
the daily limit to 5,000.

1. Open the [Contributors Badge](https://www.abuseipdb.com/account/contributor)
   page in your AbuseIPDB account. In the HTML block shown there, find the
   link `https://www.abuseipdb.com/user/XXXXXX`. The number is your member
   ID. It is not your API key.
2. Enter that number in **AbuseIPDB: User ID**.
3. Set **Enable Admin Widget?** to true.

Setting it back to false removes the widget and may lose the higher limit.

## Uninstall

Use **Uninstall** in Plugin Manager. It removes the settings, the tables,
the admin pages, the module's section in `.htaccess` and the `.htaccess`
backups.

- `includes/blacklist.txt` and the log files are kept. Delete them yourself
  if you no longer need them.
- If `.htaccess` is not writable, or **Write Session Blocks to .htaccess?**
  is false, the section stays and a message tells you which lines to
  delete. Until then those IPs stay blocked. In every other case only the module's
  own lines are taken out.

## Features

### Score blocking and cache

- A visitor is blocked when the AbuseIPDB score is at or above your
  threshold.
- Scores are cached in the database so an IP is looked up once per cache
  period. High scoring IPs can be cached for longer.
- Old cache records are removed once a day when IP Cleanup is enabled.
- Test mode blocks the IPs in `Test IP Addresses` whatever their score, for
  checking your setup.

### AbuseIPDB list

AbuseIPDB publishes a list of the worst addresses. They all have a score of
100. The plugin can load the list once a day and block a visitor on it
without a lookup.

To use it:

1. In Configuration > AbuseIPDB Settings, set **Use the AbuseIPDB List?** to
   true. It is off until you do.
2. The list loads by itself after the next page view in your store. To load
   it at once, open Tools > AbuseIPDB Console and press **Update now** in the
   AbuseIPDB list tile.
3. The tile then shows how many addresses are loaded and how many visitors
   they blocked today. In Who's Online, a visitor blocked by the list has a
   black shield. IP Lookup in the console tells you whether a single address
   is on the list.

What to know:

- The list leaves more of your daily lookups for other visitors. It also
  keeps the worst addresses out when the lookups for the day are used up,
  because a visitor who cannot be looked up is let in.
- There is nothing else to set up and no cron job. The plugin uses your API
  key and loads the list after a visitor's page was sent. With PHP-FPM or
  LiteSpeed nobody waits for it. On other servers, the page of that one
  visitor a day can show as loading for a few seconds longer.
- A free AbuseIPDB account gets up to 10,000 addresses at a time and may
  load the list five times a day. Stores with the same API key share that.
  With a larger plan, one download brings up to 50,000.
- The list changes all the time. **Keep Addresses (days)** (default 7) keeps
  an address for that long after AbuseIPDB took it off the list, so your
  list grows beyond one download. 0 uses only the latest download.
- When an address on the list visits your store, its score goes into the
  cache as after a lookup, dated with the download. Other plugins that read
  the cache see it, and it counts for `Cache Time` or `Extended Cache Time`
  as usual.
- **Maximum Addresses** (default 50,000) limits the size. The addresses that
  left the list first are removed first.
- When a download does not work, the list you have stays in use, and the
  plugin tries again an hour later or when AbuseIPDB says so. When none
  works for days, the addresses stop counting, so nobody stays blocked by
  an old list.
- The list has its own database table. It is never written to `.htaccess`.
- `Score Threshold` applies as usual. With a threshold above 100 the list
  blocks nobody.
- If a customer is on the list, look up the IP in the console and use **Add
  to whitelist**.

### Whitelist and blacklist

- Whitelisted IPs skip every check. Blacklisted IPs are blocked at once.
  Enter them comma separated, for example `192.168.1.1,192.168.2.2`.
- **Enable IP Blacklist File?** adds a file with one full or partial IP per
  line. A match is blocked without a lookup.
- A full IP in the file blocks only that address. A partial one covers
  whole parts, so `192.0.2` blocks `192.0.2.4` but not `192.0.20.4`.
  Anything after a `#` is a comment.

### Flood protection

Visitors are counted by 2-octet prefix (`192.168`), by 3-octet prefix
(`192.168.1`) and by country code. IPv6 visitors are not counted.

- **2-octet and 3-octet flood**: blocks a range when its count reaches the
  threshold.
- **Country flood**: when one country reaches the threshold, visitors from
  it are blocked if their score is at or above
  `Country Flood Minimum Score` (default 5).
- **Foreign flood**: the same check with its own lower threshold and
  minimum score, for every country that is not a home country.
- **Home countries**: `Default Country Code` is your home country.
  `Additional Home Country Codes` adds more, for example `CA,GB`, for a
  store that sells in several countries. They are treated exactly like
  your default country: foreign flood skips them, and country flood
  applies to them as it does to your default country.
- **Minimum scores**: a flood check only blocks an IP that also meets its
  minimum score, so a sale or a newsletter does not lock out real
  customers. For country and foreign flood it is 5. For 2-octet and 3-octet
  flood it is 0, which blocks the whole range. Raise it if real customers
  share a range, for example on a mobile network. The trade-off: an address
  nobody has reported is then never blocked by that check.
- **Counters reset** when no new visitor from that prefix or country has
  been counted for the reset time, which is set in seconds. The block ends
  then, and visitors who come back are counted again.

### Manual country blocking

`Manually Blocked Country Codes` blocks whole countries at once, for
example `VN,CN,RU`.

### Session rate limiting

Stops bots that open sessions very quickly. Each page view counts as one
session.

- An IP that reaches the threshold in the time window (default 100 in 60
  seconds) is queued, and the next page view of any visitor writes it to
  its own section of `.htaccess`.
- Visitors who share an IP address, such as an office, are counted
  together. Keep that in mind before you lower the threshold.
- Blocks expire on their own (default 30 days). No cron job is needed.
  While the plugin is disabled or **Enable AbuseIPDB?** is false, the blocks
  stay and do not expire.
- Requires Apache 2.4. On other servers use the server's own rate
  limiting. LiteSpeed reads `.htaccess` too, but the section has not been
  tested there, so check that a blocked IP is refused.
- Behind Cloudflare or another proxy, Apache needs `mod_remoteip` set up to
  see the visitor's own IP. Without it, blocks in `.htaccess` do not reach
  the visitor.
- `.htaccess` and its folder must be writable by the web server user:

  ```bash
  chmod 664 /path/to/zen-cart/.htaccess
  chmod 775 /path/to/zen-cart
  ```

- The section looks like this. It is created on the first block and taken
  out with the last one. There is no need to add it yourself:

  ```
  AuthMerging And
  <RequireAll>
      Require all granted
      # AbuseIPDB Session Blocks Start
      Require not ip <IP>
      # AbuseIPDB Session Blocks End
  </RequireAll>
  ```

- Set **Write Session Blocks to .htaccess?** to false to stop the module
  from touching the file. Blocks are still recorded and shown in the
  console.

### Access rules of your own

Apache lets a visitor in when one of several access rules allows it. A block
has to allow everyone but the blocked IPs, so in a file with a password or a
`Require ip` line it would switch that rule off.

- The plugin leaves such a file alone. The console then shows **Own access
  rules**. Blocks are listed there, but they do not stop anyone.
- To have both, put your rules inside `<RequireAll>`. The plugin adds its
  lines in there, and a visitor then has to pass both:

  ```
  AuthType Basic
  AuthName "Staging"
  AuthUserFile "/home/you/.htpasswds/passwd"
  <RequireAll>
      Require valid-user
  </RequireAll>
  ```

- If one of several rules is enough, for example a password or your office
  IP, put a `<RequireAny>` around them, inside the `<RequireAll>`.
- When you add a password later, for example to a copy of your store, the
  section is taken out on the next page view, as long as the plugin is
  enabled.
- **Your rules are off** in the console means that a `<RequireAll>` in the
  file lets everyone in, so the rules beside it do nothing. The console names
  its lines. Copy your rules into that `<RequireAll>`, or delete it if you do
  not need what is in it. To let everyone open one file on purpose, put
  `Require all granted` in its `<Files>` section without a `<RequireAll>`.
- Rules in `<Files>` or `<FilesMatch>` cover only those files and do not
  count. Rules set above the store's folder stay in force beside a section
  with an `AuthMerging` line directly above it, as the plugin writes it
  since v4.1.0.

### AbuseIPDB Console

Under Tools > AbuseIPDB Console.

- **Blocks**: every IP blocked in `.htaccess` on one line, with its source
  (Session rate, Manual or Imported), cached score, country, when it was
  blocked, when it expires and a note. Block an IP by hand, unblock one or
  many, change expiry, or unblock and whitelist in one step.
- **Status tiles**: active blocks, blocks expiring in 24 hours, the expiry
  setting, whether `.htaccess` matches the block list or has access rules of
  your own, and your remaining API quota. With the AbuseIPDB list on, one
  more tile shows how many visitors it blocked today, how many addresses it
  has and when it was loaded, with a button to load it now.
- **Backups**: a copy of `.htaccess` is saved before every change. The
  five newest are kept and any of them can be restored.
- **IP Lookup**: what the module already knows about an IP, including its
  score, country, block status and flood counters, and whether it is on the
  AbuseIPDB list. No API call is made.
- **Logs**: the module's log files, newest lines first.

Safeguards:

- Whitelisted IPs are never written to `.htaccess`, however an IPv6 address
  is written.
- A block is never written beside access rules of your own, because it would
  switch them off.
- An IP that your own `.htaccess` allows with an `Allow from` line is not
  blocked, and the console says so.
- The console refuses to block the address you are logged in from.
- Every write is locked and checked. If the check fails the previous file
  is put back and the error is logged.
- Lines you add to the section yourself that are not single IP entries,
  such as comments or `Require not ip 203.0.113.0/24`, are left untouched.
  A single IP line you add is picked up as "Imported".

### Who's Online

- The AbuseIPDB score is shown beside each visitor. Click it to open the
  IP on AbuseIPDB.
- A shield shows why a visitor is blocked:

  | Shield | Meaning |
  | ------ | ------- |
  | Red | Score block (SB) |
  | Black | On the AbuseIPDB list (AL) |
  | Purple | IP blacklist (IB) |
  | Blue | Manual country block (MC) |
  | Teal | Country flood (CF) |
  | Brown | Foreign flood (FF) |
  | Orange | 2-octet or 3-octet flood (2F, 3F) |

- A grey button beside an unblocked visitor with a score above 0 adds that
  IP to the blacklist file. It needs **Enable IP Blacklist File?** set to
  true.
- The legend shows only the shields for features you have enabled.

### Spiders

With **Allow Spiders?** enabled, known search engine spiders skip the IP
check, which saves API calls. Spiders are recognized with Zen Cart's own
`spiders.txt`.

### Logging

- Blocked IPs, API calls and spiders can each be logged. The folder is set
  in `Log File Path`.
- Session rate limit blocks are always logged to
  `abuseipdb_session_blocks.log`, and every `.htaccess` change to
  `abuseipdb_htaccess_YYYY_MM.log`.
- The log folder must be writable by the web server user. If you also
  manage the files over SFTP, give the folder a group both users share and
  mode `2775`, so new log files inherit the group.

### API limits and other integrations

- A lookup may take three seconds at most. When AbuseIPDB does not answer
  or returns an error, lookups pause for one minute, or for up to 15
  minutes when the quota has run out. Pages load normally during a pause,
  and scores already in the cache keep working.
- Loading the AbuseIPDB list has its own daily limit at AbuseIPDB. It does
  not use up your lookups, and a failed download does not pause them.
- An IP without a score counts as score 0. It is not blocked by its score,
  nor by a flood check that has a minimum score above 0.
- After every API call the module records the quota AbuseIPDB reported.
  It is shown on the settings page and in the console, and costs no extra
  API calls.
- **Trust Cloudflare?** reads the real visitor IP from the
  `CF-Connecting-IP` header when your store is behind Cloudflare.
- **Defer to External Triage** lets a compatible companion plugin decide
  about a request before an API call is spent on it.

## How a request is checked

1. A whitelisted IP is let through.
2. A visitor that a companion plugin has in hand is let through, when
   **Defer to External Triage** is on.
3. A blacklisted IP is blocked.
4. A known spider is let through, when allowed.
5. The score is read from the AbuseIPDB list when it is on, from the cache,
   or from the AbuseIPDB API when neither has a current record.
6. Flood counters are updated.
7. Session rate limiting counts the session and queues the IP for an
   `.htaccess` block when it reaches the threshold.
8. An IP on the AbuseIPDB list is blocked.
9. Manual country blocks, the 2-octet and 3-octet floods, country flood and
   foreign flood are checked.
10. An IP whose score is at or above the threshold is blocked.
11. Anything else is treated as safe.

## Compatibility

| Zen Cart | Status |
| -------- | ------ |
| 2.2.2 and 2.2.3 | Developed and tested, including live production use |
| 2.1.0 to 2.2.1 | Installs, but is not supported |
| Below 2.1.0 | Does not install |

## Translations

All admin text lives in language files. English is in
`zc_plugins/AbuseIPDB/v4.2.0/admin/includes/languages/english/extra_definitions/`:

- `lang.abuseipdb_admin.php`: the console, the Who's Online shields and
  legend, the dashboard widget and the settings page helpers.
- `lang.abuseipdb_admin_names.php`: the menu entries.

The title and description of every setting, the settings group and the
Plugin Manager name and description are stored in the database in English.
A translation overrides them from its own `lang.menu.php`.

French and Japanese are included, translated by
[piloujp](https://github.com/piloujp).

The installer's own messages are in `Installer/languages/`, in `main.php`
of each language.

To add a language, copy the three files from the `french` folder to the
matching folder for your language, for example
`admin/includes/languages/german/extra_definitions/`, copy
`Installer/languages/french/` the same way, and translate the values. The
keys stay as they are. Strings that build sentences are sprintf templates,
so word order is yours. Anything you leave out falls back to English.

Log files are written in English.

Contributed language files are welcome. Open a pull request and they will
ship with the plugin, credited here and in the files themselves.

## Contributors

- [@piloujp](https://github.com/piloujp): the initial upgrade logic for
  v4.0.1, including table and column validation
- [@retched](https://github.com/retched): the verification badge in the
  admin area in v2.1.2

## Support

This plugin is provided as is, on a best effort basis. There is no
guaranteed support or response time.

- Questions and general help: the
  [Zen Cart support thread](https://www.zen-cart.com/threads/205541)
  or [GitHub issues](https://github.com/CcMarc/AbuseIPDB/issues).

## Disclaimer

Provided as is, without warranty of any kind, under the GPL. This plugin
blocks visitors, so test your settings on a development or staging copy
before a live store, and whitelist your own IP first. You are responsible
for your own store, its data and its backups.

## License

GNU General Public License v2 (GPL), see [LICENSE.md](LICENSE.md).
