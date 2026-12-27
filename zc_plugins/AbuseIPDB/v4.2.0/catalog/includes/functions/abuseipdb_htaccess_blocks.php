<?php
/**
 * Module: AbuseIPDB
 *
 * @requires    Zen Cart 2.2.2 or later, PHP 8.5.6+ recommended
 * @author      Marcopolo
 * @copyright   2023-2026
 * @license     GNU General Public License (GPL) - https://www.zen-cart.com/license/2_0.txt
 * @version     4.2.0
 * @updated     12-27-2026
 * @github      https://github.com/CcMarc/AbuseIPDB
 */

if (!defined('IS_ADMIN_FLAG')) {
    die('Illegal Access');
}

if (!defined('TABLE_ABUSEIPDB_HTACCESS_BLOCKS')) {
    define('TABLE_ABUSEIPDB_HTACCESS_BLOCKS', DB_PREFIX . 'abuseipdb_htaccess_blocks');
}

function abuseipdb_blocks_ready(): bool {
    return defined('ABUSEIPDB_HTACCESS_BLOCK_EXPIRY_DAYS');
}

function abuseipdb_block_expiry_days(): int {
    return defined('ABUSEIPDB_HTACCESS_BLOCK_EXPIRY_DAYS') ? max(0, (int)ABUSEIPDB_HTACCESS_BLOCK_EXPIRY_DAYS) : 30;
}

function abuseipdb_htaccess_write_enabled(): bool {
    return !defined('ABUSEIPDB_HTACCESS_WRITE_ENABLED') || ABUSEIPDB_HTACCESS_WRITE_ENABLED === 'true';
}

function abuseipdb_default_expires_at(): ?string {
    $days = abuseipdb_block_expiry_days();
    return $days > 0 ? date('Y-m-d H:i:s', time() + $days * 86400) : null;
}

function abuseipdb_log_dir(): string {
    $path = defined('ABUSEIPDB_LOG_FILE_PATH') ? (string)ABUSEIPDB_LOG_FILE_PATH : 'logs/';
    if ($path === '' || ($path[0] !== '/' && !preg_match('/^[A-Za-z]:[\\\\\/]/', $path))) {
        $path = DIR_FS_CATALOG . $path;
    }
    return rtrim($path, '/\\') . '/';
}

function abuseipdb_htaccess_log_name(): string {
    $format = defined('ABUSEIPDB_LOG_FILE_FORMAT_HTACCESS') ? basename(trim((string)ABUSEIPDB_LOG_FILE_FORMAT_HTACCESS)) : '';
    if ($format === '' || $format === '.' || $format === '..') {
        $format = 'abuseipdb_htaccess_%Y_%m.log';
    }
    return formatLogFileName($format);
}

function abuseipdb_htaccess_oplog(string $event, array $context = []): void {
    $dir = abuseipdb_log_dir();
    if (str_ends_with($event, '_ERROR')) {
        $stamp = $dir . 'abuseipdb_htaccess_error.stamp';
        if (is_file($stamp) && time() - (int)@filemtime($stamp) < 600) {
            return;
        }
        @touch($stamp);
    }
    $line = date('Y-m-d H:i:s') . ' ' . $event;
    foreach ($context as $key => $value) {
        $line .= ' ' . $key . '=' . str_replace(["\r", "\n"], ' ', (string)$value);
    }
    @file_put_contents($dir . abuseipdb_htaccess_log_name(), $line . "\n", FILE_APPEND | LOCK_EX);
}

/**
 * An IP address in its one standard spelling, so that an IPv6 address compares as the same address
 * however it was written. Text that is not an IP address comes back as it is.
 */
function abuseipdb_normalize_ip(string $ip): string {
    $ip = trim($ip);
    $packed = filter_var($ip, FILTER_VALIDATE_IP) === false ? false : @inet_pton($ip);
    return $packed === false ? $ip : (string)inet_ntop($packed);
}

function abuseipdb_whitelist(bool $fresh = false): array {
    global $db;
    $value = defined('ABUSEIPDB_WHITELISTED_IPS') ? (string)ABUSEIPDB_WHITELISTED_IPS : '';
    if ($fresh) {
        $row = $db->ExecuteNoCache("SELECT configuration_value FROM " . TABLE_CONFIGURATION . " WHERE configuration_key = 'ABUSEIPDB_WHITELISTED_IPS' LIMIT 1");
        if (!$row->EOF) {
            $value = (string)$row->fields['configuration_value'];
        }
    }
    return array_values(array_filter(array_map('abuseipdb_normalize_ip', explode(',', $value)), 'strlen'));
}

function abuseipdb_clean_ips(array $ips): array {
    $ips = array_map(static fn($ip): string => abuseipdb_normalize_ip((string)$ip), array_filter($ips, 'is_scalar'));
    return array_values(array_unique(array_filter($ips, static fn(string $ip): bool => filter_var($ip, FILTER_VALIDATE_IP) !== false)));
}

function abuseipdb_sql_ip_list(array $ips): string {
    return implode(',', array_map(static fn($ip) => "'" . zen_db_input($ip) . "'", $ips));
}

function abuseipdb_htaccess_file(): string|false {
    $file = DIR_FS_CATALOG . '.htaccess';
    if (is_link($file)) {
        $file = realpath($file);
        if ($file === false) {
            return false;
        }
    }
    return (is_file($file) && is_writable($file)) ? $file : false;
}

function abuseipdb_htaccess_line_ip(string $line): ?string {
    $m = [];
    if (preg_match('/^\s*Require\s+not\s+ip\s+(\S+)\s*$/i', $line, $m) === 1 && filter_var($m[1], FILTER_VALIDATE_IP) !== false) {
        return abuseipdb_normalize_ip($m[1]);
    }
    return null;
}

/**
 * Split .htaccess into its lines and its <...> tags, each with the tags it sits in. A line that ends
 * with a backslash goes on in the next one, as in Apache. Returns [lines, tags], or null when a tag
 * is not closed.
 */
function abuseipdb_htaccess_parse(string $content): ?array {
    $lines = $tags = $open = [];
    $length = strlen($content);
    for ($from = 0; $from < $length; $from = $to) {
        $to = $from;
        do {
            $newline = strpos($content, "\n", $to);
            $to = $newline === false ? $length : $newline + 1;
            $continued = str_ends_with(rtrim(substr($content, $from, $to - $from), "\r\n"), '\\');
        } while ($continued && $newline !== false);
        if ($continued) {
            return null;
        }

        $text = trim((string)preg_replace('/\s+/', ' ', substr($content, $from, $to - $from)));
        $tag = [];
        $is_tag = preg_match('/^<(\/?)([a-z]+) ?([^>]*)/i', $text, $tag) === 1;
        if ($is_tag && $tag[1] === '/') {
            $closed = array_pop($open);
            if ($closed === null || $tags[$closed]['name'] !== strtolower($tag[2])) {
                return null;
            }
            $tags[$closed]['close'] = $from;
            $tags[$closed]['to'] = $to;
        }
        $lines[] = ['from' => $from, 'to' => $to, 'text' => $text, 'in' => $open];
        if ($is_tag && $tag[1] === '') {
            $tags[] = ['name' => strtolower($tag[2]), 'words' => explode(' ', trim($tag[3])), 'line' => array_key_last($lines), 'from' => $from, 'in' => $open];
            $open[] = array_key_last($tags);
        }
    }
    return $open === [] ? [$lines, $tags] : null;
}

/**
 * Whether Apache 2.4 skips a section because of its test, such as one that asks for Apache 2.2.
 */
function abuseipdb_htaccess_is_skipped(string $tag): bool {
    $tag = str_replace(['"', "'"], '', $tag);
    if (preg_match('/^<IfModule ?! ?(?:mod_authz_core\.c|authz_core_module|mod_version\.c|version_module) ?>/i', $tag) === 1) {
        return true;
    }
    $test = [];
    if (preg_match('/^<IfVersion (!?) ?([<>=]{0,2}) ?(\d+(?:\.\d+){0,2}) ?>/i', $tag, $test) !== 1) {
        return false;
    }
    $version = implode('.', array_pad(explode('.', $test[3]), 3, '0'));
    if (in_array($test[2], ['', '=', '=='], true)) {
        return $test[1] === '' && (version_compare($version, '2.4.1', '<') || version_compare($version, '2.5.0', '>='));
    }
    foreach (['2.4.1', '2.4.999'] as $apache) {
        if (in_array($test[2], ['<', '<=', '>', '>='], true) && version_compare($apache, $version, $test[2]) !== ($test[1] === '!')) {
            return false;
        }
    }
    return in_array($test[2], ['<', '<=', '>', '>='], true);
}

/**
 * Where the module's section is in .htaccess, and which access rules the store has there.
 *
 * Apache takes access rules side by side as alternatives: one that lets the visitor in is enough. The
 * module's own <RequireAll> block lets everyone in but the blocked IPs, so it must not stand beside
 * rules of the store's own. Rules in <Files>, <FilesMatch> and <If> do not count, because Apache
 * follows them whatever the rules for the folder say. A section that an earlier version left in there
 * is found all the same. Nor does what is written for Apache 2.2 only.
 *
 * The block is known by the AuthMerging line above it. Up to v4.0.19 it had none, so there it is a
 * <RequireAll> that holds nothing but "Require all granted" and the marked lines, wherever it stands.
 * With a rule in it that limits access, such as a password, it is the store's own in either case.
 *
 * Returns null when the layout cannot be changed safely, otherwise:
 *   'sections' => the module's sections, normally one or none
 *   'own'      => whether the store has access rules that a block of the module would switch off
 *   'group'    => the store's own <RequireAll>, or null. Lines added in there can only refuse visitors
 *   'open'     => the lines of each <RequireAll> that lets everyone in beside rules that limit access,
 *                 which then do nothing, as "from-to". In <Files>, <FilesMatch> and <If> that is so for
 *                 the rules in the same place and for those of the folder. In <If> it also switches off
 *                 the rules of other sections and of the folders below, so there it always counts
 *   'methods'  => lines the module's block needs so that limits on request methods keep working
 *   'merging'  => what the block needs for access rules set above this folder: they are added to it,
 *                 unless rules in this file already take their place
 *   'engine'   => the end of the first "RewriteEngine on" line, or null
 *   'listed'   => IPs the store refuses or allows by itself. A "Deny from" that an "Allow from all"
 *                 overrides, or that does not cover page views, does not count
 *   'allowed'  => those of them that it allows, with "Allow from"
 */
function abuseipdb_htaccess_layout(string $content): ?array {
    $parsed = abuseipdb_htaccess_parse($content);
    if ($parsed === null) {
        return null;
    }
    [$lines, $tags] = $parsed;
    $names = static fn(array $in): array => array_map(static fn(int $index): string => $tags[$index]['name'], $in);
    $skipped = array_keys(array_filter($tags, static fn(array $tag): bool => abuseipdb_htaccess_is_skipped($lines[$tag['line']]['text'])));
    $conditions = ['ifmodule', 'ifdefine', 'ifversion', 'iffile', 'ifdirective', 'ifsection'];
    $matching = ['files', 'filesmatch', 'if', 'elseif', 'else'];
    $matches = static fn(array $in): array => array_filter($in, static fn(int $index): bool => in_array($tags[$index]['name'], $matching, true));
    $is_group = static fn(int $index, array $or_in = []): bool => $tags[$index]['name'] === 'requireall'
        && array_intersect($tags[$index]['in'], $skipped) === []
        && array_diff($names($tags[$index]['in']), $conditions, $or_in) === [];

    $sections = $word = [];
    $start = null;
    foreach ($lines as $line) {
        $tag = end($line['in']);
        if ($tag === false || $tags[$tag]['name'] !== 'requireall') {
            continue;
        }
        if (str_starts_with($line['text'], '# AbuseIPDB Session Blocks Start')) {
            if ($start !== null) {
                return null;
            }
            $start = [$line, $tag];
        } elseif (str_starts_with($line['text'], '# AbuseIPDB Session Blocks End')) {
            if ($start === null || $start[1] !== $tag) {
                return null;
            }
            $above = $lines[$tags[$tag]['line'] - 1] ?? ['text' => '', 'from' => 0];
            $merging = preg_match('/^AuthMerging (And|Off)$/', $above['text'], $word) === 1 ? $word[1] : '';
            $sections[] = [
                'tag' => $tag,
                'from' => $start[0]['from'],
                'body' => $start[0]['to'],
                'end' => $line['from'],
                'to' => $line['to'],
                'block' => $start[0]['text'] === '# AbuseIPDB Session Blocks Start',
                'merging' => $merging,
                'block_from' => $merging !== '' ? $above['from'] : $tags[$tag]['from'],
                'block_to' => $tags[$tag]['to'],
                'ips' => [],
                'extra' => '',
                'rest' => '',
                'methods' => [],
            ];
            $start = null;
        }
    }
    if ($start !== null) {
        return null;
    }
    foreach ($sections as &$section) {
        foreach ($lines as $line) {
            if ($line['text'] === '' || !in_array($section['tag'], $line['in'], true) || $line['to'] === $section['body'] || $line['from'] === $section['end']) {
                continue;
            }
            $text = substr($content, $line['from'], $line['to'] - $line['from']);
            $ip = abuseipdb_htaccess_line_ip($line['text']);
            if ($line['from'] > $section['from'] && $line['to'] <= $section['end']) {
                $section['ips'] = $ip === null ? $section['ips'] : array_merge($section['ips'], [$ip]);
                $section['extra'] .= $ip === null ? $text : '';
            } elseif (preg_match('/^Require (?:not )?method /i', $line['text']) === 1) {
                $section['methods'][] = $line['text'];
            } elseif (strcasecmp($line['text'], 'Require all granted') !== 0) {
                $section['rest'] .= $text;
            }
        }
        $only_ours = $is_group($section['tag'], $matching) && $section['rest'] === '' && $section['methods'] === [];
        $store_rule = preg_match('/^[ \t]*(?!Require[ \t]+(?:not[ \t]|all[ \t]+granted))[^#\s]/mi', $section['extra'] . $section['rest']) === 1;
        $section['block'] = $section['block'] && !$store_rule && ($section['merging'] !== '' || $only_ours);
    }
    unset($section);

    $own = false;
    $rules = $methods = $listed = $denied = $allowed = [];
    $engine = null;
    $order = '';
    $allow_all = false;
    $known = ['GET', 'HEAD', 'POST', 'PUT', 'DELETE', 'OPTIONS', 'PATCH', 'CONNECT', 'PROPFIND', 'PROPPATCH', 'MKCOL', 'COPY', 'MOVE', 'LOCK', 'UNLOCK'];
    $limit_of = static function (array $in) use ($tags): ?array {
        $limits = array_filter($in, static fn(int $index): bool => in_array($tags[$index]['name'], ['limit', 'limitexcept'], true));
        return $limits === [] ? null : $tags[end($limits)];
    };
    $covers_pages = static function (array $in) use ($limit_of, $known): bool {
        $limit = $limit_of($in);
        $pages = $limit === null ? [] : array_intersect(['GET', 'POST'], $limit['words']);
        return $limit === null || array_diff($limit['words'], $known) !== [] || ($limit['name'] === 'limit' ? $pages !== [] : count($pages) < 2);
    };
    foreach ($lines as $line) {
        $words = explode(' ', $line['text']);
        $directive = strtolower($words[0]);
        if (array_intersect($line['in'], $skipped) !== []) {
            continue;
        }
        $for_all = $matches($line['in']) === [];
        if (!$for_all && $directive !== 'require') {
            continue;
        }
        if ($directive === 'rewriteengine') {
            if ($engine === null && strcasecmp($words[1] ?? '', 'on') === 0 && $content[$line['to'] - 1] === "\n") {
                $engine = $line['to'];
            }
        } elseif ($directive === 'authmerging') {
            $own = $own || (strcasecmp($words[1] ?? '', 'And') !== 0 && !in_array($line['from'], array_column($sections, 'block_from'), true));
        } elseif ($directive === 'order' && $covers_pages($line['in'])) {
            $order = strtolower(implode('', array_slice($words, 1)));
        } elseif (in_array($directive, ['require', 'deny', 'allow'], true)) {
            $pages = $covers_pages($line['in']);
            $in_section = array_filter($sections, static fn(array $section): bool => $line['from'] >= $section['from'] && $line['to'] <= $section['to']);
            if ($for_all && $pages && $in_section === [] && preg_match('/^(?:Require not ip|Deny from|Allow from) /i', $line['text']) === 1) {
                $ips = abuseipdb_clean_ips($words);
                $listed = $directive === 'deny' ? $listed : array_merge($listed, $ips);
                $denied = $directive === 'deny' ? array_merge($denied, $ips) : $denied;
                $allowed = $directive === 'allow' ? array_merge($allowed, $ips) : $allowed;
                $allow_all = $allow_all || ($directive === 'allow' && in_array('all', array_map('strtolower', $words), true));
            }
            if ($directive !== 'require') {
                continue;
            }
            $in_group = array_filter($line['in'], $is_group) !== [];
            if ($pages) {
                $own = $own || ($for_all && !$in_group);
                $rules[] = $line;
            } elseif ($for_all && !$in_group) {
                $limit = $limit_of($line['in']);
                $methods[] = 'Require ' . ($limit['name'] === 'limit' ? 'not ' : '') . 'method ' . implode(' ', $limit['words']);
            }
        }
    }
    $listed = $allow_all && in_array($order, ['', 'deny,allow'], true) ? $listed : array_merge($listed, $denied);

    $granted = static fn(array $line): bool => strcasecmp($line['text'], 'Require all granted') === 0;
    $limiting = static fn(array $line): bool => !$granted($line)
        && stripos($line['text'], 'Require not ') !== 0 && preg_match('/^Require method (?=.*\bGET\b).*\bPOST\b/i', $line['text']) !== 1
        && !in_array('requirenone', $names($line['in']), true);
    $open = [];
    foreach ($tags as $index => $tag) {
        $inside = array_filter($rules, static fn(array $line): bool => in_array($index, $line['in'], true));
        if (!$is_group($index, ['requireany', 'limit', 'limitexcept', ...$matching]) || !$covers_pages($tag['in'])
            || array_filter($inside, $granted) === [] || array_filter($inside, $limiting) !== []) {
            continue;
        }
        $for_all = $matches($tag['in']) === [];
        $limits_here = $for_all ? static fn(array $line): bool => !$granted($line) : $limiting;
        $beside = array_filter(array_diff_key($rules, $inside), static fn(array $line): bool => $limits_here($line)
            && array_diff($matches($line['in']), $tag['in']) === []);
        if ($beside !== [] || ($for_all && array_diff($methods, array_column($inside, 'text')) !== [])
            || array_intersect(['if', 'elseif', 'else'], $names($tag['in'])) !== []) {
            $open[] = (substr_count($content, "\n", 0, $tag['from']) + 1) . '-' . (substr_count($content, "\n", 0, $tag['close']) + 1);
        }
    }

    $blocks = array_column(array_filter($sections, static fn(array $section): bool => $section['block']), 'tag');
    $groups = array_values(array_diff(array_filter(array_keys($tags), $is_group), $blocks));
    return [
        'sections' => $sections,
        'own' => $own || count($groups) > 1,
        'group' => count($groups) === 1 ? ['tag' => $groups[0], 'close' => $tags[$groups[0]]['close']] : null,
        'open' => $open,
        'methods' => array_values(array_unique($methods)),
        'merging' => $methods === [] ? 'And' : 'Off',
        'engine' => $engine,
        'listed' => $listed,
        'allowed' => $allowed,
    ];
}

function abuseipdb_htaccess_section_ips(string $content): array {
    $sections = abuseipdb_htaccess_layout($content)['sections'] ?? [];
    return array_values(array_unique(array_merge([], ...array_column($sections, 'ips'))));
}

/**
 * Whether the store has access rules in .htaccess that a block of the module would switch off, for
 * example a password.
 */
function abuseipdb_htaccess_has_own_rules(string $content): bool {
    return abuseipdb_htaccess_layout($content)['own'] ?? false;
}

/**
 * The lines of each <RequireAll> that lets everyone in, so that access rules beside it do nothing, for
 * example "7-9". Empty when there is none. When a marker line is missing or there twice, the file is
 * read again with the markers as plain comments.
 */
function abuseipdb_htaccess_open_lines(string $content): string {
    $layout = abuseipdb_htaccess_layout($content)
        ?? abuseipdb_htaccess_layout(str_replace('# AbuseIPDB Session Blocks', '# AbuseIPDB unreadable marker', $content));
    return implode(', ', $layout['open'] ?? []);
}

/**
 * Take a section out, with the <RequireAll> block the module added around it. Rules the store added in
 * there stay in place, and the block with them. With $as_comments the block goes anyway, and those
 * rules stay as comments.
 */
function abuseipdb_htaccess_cut(string $content, array $section, bool $as_comments = false): string {
    $kept = $section['extra'] . $section['rest'];
    if (!$section['block'] || (!$as_comments && preg_match('/^[ \t]*[^#\s]/m', $kept) === 1)) {
        return substr($content, 0, $section['from']) . $section['extra'] . substr($content, $section['to']);
    }
    $before = substr($content, 0, $section['block_from']);
    $after = substr($content, $section['block_to']);
    $blank = [];
    if ($kept !== '') {
        $before .= preg_replace('/^[ \t]*(?=[^#\s])/m', '# ', $kept);
    } elseif (preg_match('/\n(\r?\n)\z/', $before, $blank) === 1
        && ($after !== '' || $section['merging'] === '' || preg_match('/RewriteEngine[ \t]+on[ \t]*\r?\n\r?\n\z/i', $before) === 1)
    ) {
        $before = substr($before, 0, -strlen($blank[1]));
    } elseif ($after === '' && $content[-1] !== "\n") {
        $before = preg_replace('/\r?\n\z/', '', $before);
    }
    return $before . $after;
}

/**
 * Rebuild the content so the module's section lists exactly $ips. Lines in the section that are not
 * single-IP `Require not ip` entries are kept, and IPs the store lists by itself are not repeated.
 * Without anything to list the section goes, and so it does when the store has access rules it would
 * switch off. Returns null when the layout cannot be changed safely.
 */
function abuseipdb_htaccess_build(string $content, array $ips): ?string {
    $layout = abuseipdb_htaccess_layout($content);
    if ($layout === null) {
        return null;
    }
    $eol = str_contains($content, "\r\n") ? "\r\n" : "\n";
    $entries = '';
    foreach (array_diff($ips, $layout['listed']) as $ip) {
        $entries .= '    Require not ip ' . $ip . $eol;
    }

    if (count($layout['sections']) === 1 && !$layout['own']) {
        $section = $layout['sections'][0];
        $in_place = $section['block']
            ? $section['merging'] === $layout['merging'] && $layout['group'] === null && $section['methods'] === $layout['methods']
            : ($layout['group']['tag'] ?? null) === $section['tag'];
        if ($in_place && $section['extra'] . $entries !== '') {
            return substr($content, 0, $section['body']) . $section['extra'] . $entries . substr($content, $section['end']);
        }
    }

    $extra = '';
    while ($layout['sections'] !== []) {
        $section = $layout['sections'][0];
        if ($section['block'] && $section['rest'] === '' && !$layout['own']) {
            $extra .= $section['extra'];
            $section['extra'] = '';
        }
        $content = abuseipdb_htaccess_cut($content, $section, $layout['own']);
        $layout = abuseipdb_htaccess_layout($content);
        if ($layout === null) {
            return null;
        }
    }
    if ($layout['own'] || $extra . $entries === '') {
        return $content;
    }

    $lines = $extra . $entries . '    # AbuseIPDB Session Blocks End' . $eol;
    if ($layout['group'] !== null) {
        return substr($content, 0, $layout['group']['close'])
            . '    # AbuseIPDB Session Blocks Start (added to the rules of this store)' . $eol . $lines
            . substr($content, $layout['group']['close']);
    }
    $block = 'AuthMerging ' . $layout['merging'] . $eol . '<RequireAll>' . $eol . '    Require all granted' . $eol;
    foreach ($layout['methods'] as $method) {
        $block .= '    ' . $method . $eol;
    }
    $block .= '    # AbuseIPDB Session Blocks Start' . $eol . $lines . '</RequireAll>';
    if ($layout['engine'] !== null) {
        return substr($content, 0, $layout['engine']) . $eol . $block . $eol . substr($content, $layout['engine']);
    }
    return $content === '' || $content[-1] === "\n" ? $content . $block . $eol : $content . $eol . $block;
}

function abuseipdb_block_table_ips(): array {
    global $db;
    $ips = [];
    $rows = $db->ExecuteNoCache("SELECT ip FROM " . TABLE_ABUSEIPDB_HTACCESS_BLOCKS . " ORDER BY blocked_at, ip");
    while (!$rows->EOF) {
        $ips[] = $rows->fields['ip'];
        $rows->MoveNext();
    }
    return $ips;
}

/**
 * Record IPs that are blocked in .htaccess but that the block table does not
 * know about. Returns how many there were.
 */
function abuseipdb_import_blocks(array $ips): int {
    global $db;
    $ips = array_values(array_diff(abuseipdb_clean_ips($ips), abuseipdb_block_table_ips()));
    if (empty($ips)) {
        return 0;
    }
    $expires = abuseipdb_default_expires_at();
    $expires_sql = $expires === null ? 'NULL' : "'" . $expires . "'";
    foreach ($ips as $ip) {
        $db->Execute(
            "INSERT IGNORE INTO " . TABLE_ABUSEIPDB_HTACCESS_BLOCKS . " (ip, source, blocked_at, expires_at, notes)
             VALUES ('" . zen_db_input($ip) . "', 'imported', NOW(), " . $expires_sql . ", 'found in .htaccess')"
        );
    }
    abuseipdb_htaccess_oplog('IMPORTED', ['count' => count($ips)]);
    return count($ips);
}

function abuseipdb_clear_block_queue(array $ips): void {
    global $db;
    if (!empty($ips) && defined('TABLE_ABUSEIPDB_ACTIONS')) {
        $db->Execute("DELETE FROM " . TABLE_ABUSEIPDB_ACTIONS . " WHERE ip IN (" . abuseipdb_sql_ip_list($ips) . ")");
    }
}

function abuseipdb_delete_block_rows(array $ips, string $reason): void {
    global $db;
    if (empty($ips)) {
        return;
    }
    $db->Execute("DELETE FROM " . TABLE_ABUSEIPDB_HTACCESS_BLOCKS . " WHERE ip IN (" . abuseipdb_sql_ip_list($ips) . ")");
    abuseipdb_clear_block_queue($ips);
    abuseipdb_htaccess_oplog('REMOVED', ['count' => count($ips), 'reason' => $reason, 'ips' => implode(',', $ips)]);
}

/**
 * Bring .htaccess in line with the block table, in one locked transaction:
 * adopt IPs found only in the file, rewrite the section without the rows in
 * $delete and without whitelisted IPs, verify the file, and only then delete
 * those rows.
 *
 * Returns 'written', 'unchanged', 'own_rules', 'disabled', 'busy' or 'failed'.
 * 'own_rules' means that the store has access rules of its own in the file, so
 * it holds no section. Rows are deleted only after the file is confirmed. While
 * writing is switched off ('disabled'), only rows whose IP is not in the file
 * are deleted.
 */
function abuseipdb_htaccess_sync(array $delete = [], string $reason = ''): string {
    global $db;
    if (!abuseipdb_blocks_ready()) {
        return 'failed';
    }
    $delete = abuseipdb_clean_ips($delete);

    $lock = abuseipdb_htaccess_lock();
    if ($lock === false) {
        return 'busy';
    }

    try {
        if ($reason === 'expired' && !empty($delete)) {
            $still_expired = [];
            $rows = $db->Execute(
                "SELECT ip FROM " . TABLE_ABUSEIPDB_HTACCESS_BLOCKS . "
                 WHERE expires_at IS NOT NULL AND expires_at <= NOW() AND ip IN (" . abuseipdb_sql_ip_list($delete) . ")"
            );
            while (!$rows->EOF) {
                $still_expired[] = $rows->fields['ip'];
                $rows->MoveNext();
            }
            $delete = $still_expired;
        }

        $whitelist = abuseipdb_whitelist(true);
        $htaccess_file = abuseipdb_htaccess_file();

        if ($htaccess_file === false || !abuseipdb_htaccess_write_enabled()) {
            $content = @file_get_contents(DIR_FS_CATALOG . '.htaccess');
            if ($content !== false && $content !== '') {
                abuseipdb_import_blocks(array_diff(abuseipdb_htaccess_section_ips($content), $delete, $whitelist));
            }
            if (abuseipdb_htaccess_write_enabled()) {
                return 'failed';
            }
            $in_file = is_string($content) ? abuseipdb_htaccess_section_ips($content) : [];
            $rows = abuseipdb_block_table_ips();
            abuseipdb_delete_block_rows(array_values(array_diff(array_intersect($rows, $delete), $in_file)), $reason);
            if ($reason !== 'expired') {
                abuseipdb_clear_block_queue(array_values(array_diff($delete, $in_file)));
            }
            abuseipdb_delete_block_rows(array_values(array_diff(array_intersect($rows, $whitelist), $in_file, $delete)), 'whitelisted');
            return 'disabled';
        }

        clearstatcache(true, $htaccess_file);
        $content = @file_get_contents($htaccess_file);
        clearstatcache(true, $htaccess_file);
        if ($content === false || strlen($content) !== @filesize($htaccess_file)) {
            abuseipdb_htaccess_oplog('READ_ERROR');
            return 'failed';
        }
        $layout = abuseipdb_htaccess_layout($content);
        if ($layout === null) {
            abuseipdb_htaccess_oplog('LAYOUT_ERROR', ['detail' => 'a section of the file is not closed, or the markers do not match']);
            return 'failed';
        }

        abuseipdb_import_blocks(array_diff(abuseipdb_htaccess_section_ips($content), $delete, $whitelist));

        $rows = abuseipdb_block_table_ips();
        $drop = array_values(array_intersect($rows, $delete));
        $drop_whitelisted = array_values(array_diff(array_intersect($rows, $whitelist), $drop));
        $keep = abuseipdb_clean_ips(array_diff($rows, $drop, $drop_whitelisted));

        $new_content = abuseipdb_htaccess_build($content, $keep);
        if ($new_content === null) {
            abuseipdb_htaccess_oplog('LAYOUT_ERROR', ['detail' => 'section could not be rebuilt']);
            return 'failed';
        }

        $status = 'unchanged';
        if ($new_content !== $content) {
            abuseipdb_backup_htaccess($content);
            $commit = abuseipdb_htaccess_commit($htaccess_file, $content, $new_content);
            if ($commit !== 'ok') {
                abuseipdb_htaccess_oplog('WRITE_ERROR', ['previous_file' => $commit === 'reverted' ? 'kept' : 'NOT restored, check .htaccess']);
                return 'failed';
            }
            abuseipdb_htaccess_oplog(...($layout['own'] ? ['SECTION_REMOVED', ['reason' => 'the file has access rules of its own']] : ['SECTION_WRITTEN', ['blocks' => count($keep)]]));
            $status = 'written';
        }
        if ($layout['own']) {
            $status = 'own_rules';
        }

        abuseipdb_delete_block_rows($drop, $reason);
        abuseipdb_delete_block_rows($drop_whitelisted, 'whitelisted');
        if ($reason !== 'expired') {
            abuseipdb_clear_block_queue($delete);
        }
        return $status;
    } finally {
        abuseipdb_htaccess_unlock($lock);
    }
}

/**
 * Record blocks and write them to .htaccess, under the update lock.
 *
 * $notes is one note for all IPs or an [ip => note] map. $expires_at is
 * false for the configured default, null for never, or a datetime string.
 * Returns ['status' => sync status, 'added' => [ips], 'skipped' => [ip => reason]].
 * On 'busy' nothing is recorded. On 'failed' the added IPs are recorded and
 * left in the action queue so the next storefront page view retries them.
 */
function abuseipdb_block_ips(array $ips, string $source = 'session_rate', array|string $notes = '', string|false|null $expires_at = false): array {
    global $db;
    $result = ['status' => 'unchanged', 'added' => [], 'skipped' => []];

    if (!abuseipdb_blocks_ready()) {
        $result['status'] = 'failed';
        return $result;
    }
    $lock = abuseipdb_htaccess_lock();
    if ($lock === false) {
        $result['status'] = 'busy';
        return $result;
    }

    try {
        if ($expires_at === false) {
            $expires_at = abuseipdb_default_expires_at();
        }
        $expires_sql = $expires_at === null ? 'NULL' : "'" . zen_db_input($expires_at) . "'";

        $ips = abuseipdb_clean_ips($ips);
        $whitelist = abuseipdb_whitelist(true);
        $known = empty($ips) ? [] : array_intersect(abuseipdb_block_table_ips(), $ips);
        $allowed = abuseipdb_htaccess_layout((string)@file_get_contents(DIR_FS_CATALOG . '.htaccess'))['allowed'] ?? [];

        foreach ($ips as $ip) {
            if (in_array($ip, $whitelist, true)) {
                $result['skipped'][$ip] = 'whitelisted';
                abuseipdb_htaccess_oplog('BLOCK_SKIPPED', ['ip' => $ip, 'reason' => 'whitelisted', 'source' => $source]);
                continue;
            }
            if (in_array($ip, $known, true)) {
                $result['skipped'][$ip] = 'already blocked';
                continue;
            }
            if (in_array($ip, $allowed, true)) {
                $result['skipped'][$ip] = 'allowed in .htaccess';
                abuseipdb_htaccess_oplog('BLOCK_SKIPPED', ['ip' => $ip, 'reason' => 'allowed in .htaccess', 'source' => $source]);
                continue;
            }
            $note = is_array($notes) ? (string)($notes[$ip] ?? '') : $notes;
            $db->Execute(
                "INSERT IGNORE INTO " . TABLE_ABUSEIPDB_HTACCESS_BLOCKS . " (ip, source, blocked_at, expires_at, notes)
                 VALUES ('" . zen_db_input($ip) . "', '" . zen_db_input($source) . "', NOW(), " . $expires_sql . ", '" . zen_db_input(substr($note, 0, 255)) . "')"
            );
            $result['added'][] = $ip;
            abuseipdb_htaccess_oplog('BLOCKED', ['ip' => $ip, 'source' => $source, 'expires' => $expires_at ?? 'never']);
        }

        $result['status'] = abuseipdb_htaccess_sync();

        if ($result['status'] === 'own_rules' && !empty($result['added'])) {
            abuseipdb_htaccess_oplog('NOT_WRITTEN', ['reason' => 'the file has access rules of its own']);
        }
        if ($result['status'] === 'failed' && defined('TABLE_ABUSEIPDB_ACTIONS')) {
            foreach ($result['added'] as $ip) {
                $db->Execute(
                    "INSERT IGNORE INTO " . TABLE_ABUSEIPDB_ACTIONS . " (ip, block_timestamp, notes)
                     VALUES ('" . zen_db_input($ip) . "', " . time() . ", '')"
                );
            }
        }
        return $result;
    } finally {
        abuseipdb_htaccess_unlock($lock);
    }
}

/**
 * Apply the queued blocks. The queue is read under the update lock so a
 * block cancelled in the console cannot be re-applied from a stale read.
 * A block that could not be written is tried again after a minute. An IP that
 * .htaccess allows stays in the queue for a day, so that it is not caught and
 * logged again on each page view.
 */
function abuseipdb_process_block_queue(): void {
    global $db;
    $due = "block_timestamp <= " . time();
    if (!defined('TABLE_ABUSEIPDB_ACTIONS') || $db->Execute("SELECT ip FROM " . TABLE_ABUSEIPDB_ACTIONS . " WHERE $due LIMIT 1")->EOF) {
        return;
    }
    $lock = abuseipdb_htaccess_lock();
    if ($lock === false) {
        return;
    }
    try {
        abuseipdb_forget_allowed_ips($due);
        $ips = [];
        $notes = [];
        $rows = $db->Execute("SELECT ip, notes FROM " . TABLE_ABUSEIPDB_ACTIONS . " WHERE $due");
        while (!$rows->EOF) {
            $ips[] = $rows->fields['ip'];
            $notes[abuseipdb_normalize_ip($rows->fields['ip'])] = (string)$rows->fields['notes'];
            $rows->MoveNext();
        }
        if (empty($ips)) {
            return;
        }
        $result = abuseipdb_block_ips($ips, 'session_rate', $notes);
        if (in_array($result['status'], ['written', 'unchanged', 'own_rules', 'disabled'], true)) {
            $db->Execute("DELETE FROM " . TABLE_ABUSEIPDB_ACTIONS . " WHERE ip IN (" . abuseipdb_sql_ip_list($ips) . ")");
            foreach (array_keys($result['skipped'], 'allowed in .htaccess', true) as $ip) {
                $db->Execute("INSERT IGNORE INTO " . TABLE_ABUSEIPDB_ACTIONS . " (ip, block_timestamp, notes) VALUES ('" . zen_db_input($ip) . "', " . (time() + 86400) . ", 'allowed in .htaccess')");
            }
        } elseif ($result['status'] === 'failed') {
            $db->Execute("UPDATE " . TABLE_ABUSEIPDB_ACTIONS . " SET block_timestamp = " . (time() + 60) . " WHERE ip IN (" . abuseipdb_sql_ip_list($ips) . ")");
        }
    } finally {
        abuseipdb_htaccess_unlock($lock);
    }
}

// Take the IPs that .htaccess allowed out of the queue again
function abuseipdb_forget_allowed_ips(string $where): void {
    global $db;
    if (defined('TABLE_ABUSEIPDB_ACTIONS')) {
        $db->Execute("DELETE FROM " . TABLE_ABUSEIPDB_ACTIONS . " WHERE notes = 'allowed in .htaccess' AND " . $where);
    }
}

function abuseipdb_unblock_ips(array $ips, string $reason = 'manual'): string {
    $ips = abuseipdb_clean_ips($ips);
    return empty($ips) ? 'unchanged' : abuseipdb_htaccess_sync($ips, $reason);
}

/**
 * Change the expiry of existing blocks, under the update lock so it cannot
 * interleave with an expiry removal. Returns the number of IPs updated, or
 * -1 when the lock is busy.
 */
function abuseipdb_set_block_expiry(array $ips, ?string $expires_at): int {
    global $db;
    $ips = abuseipdb_clean_ips($ips);
    if (empty($ips) || !abuseipdb_blocks_ready()) {
        return 0;
    }
    $lock = abuseipdb_htaccess_lock();
    if ($lock === false) {
        return -1;
    }
    try {
        $db->Execute(
            "UPDATE " . TABLE_ABUSEIPDB_HTACCESS_BLOCKS . "
             SET expires_at = " . ($expires_at === null ? 'NULL' : "'" . zen_db_input($expires_at) . "'") . "
             WHERE ip IN (" . abuseipdb_sql_ip_list($ips) . ")"
        );
        abuseipdb_htaccess_oplog('EXPIRY_CHANGED', ['count' => count($ips), 'expires' => $expires_at ?? 'never']);
        return count($ips);
    } finally {
        abuseipdb_htaccess_unlock($lock);
    }
}

/**
 * Remove blocks that have expired or whose IP has since been whitelisted.
 */
function abuseipdb_expire_blocks(): void {
    global $db;
    if (!abuseipdb_blocks_ready()) {
        return;
    }
    $whitelist = abuseipdb_clean_ips(abuseipdb_whitelist());
    $due = [];
    $rows = $db->Execute(
        "SELECT ip FROM " . TABLE_ABUSEIPDB_HTACCESS_BLOCKS . "
         WHERE (expires_at IS NOT NULL AND expires_at <= NOW())"
        . (empty($whitelist) ? '' : " OR ip IN (" . abuseipdb_sql_ip_list($whitelist) . ")") . "
         LIMIT 500"
    );
    while (!$rows->EOF) {
        $due[] = $rows->fields['ip'];
        $rows->MoveNext();
    }
    if (!empty($due)) {
        abuseipdb_htaccess_sync($due, 'expired');
    }
}

/**
 * Look at .htaccess again after it was changed, and take the section out or write it anew when the
 * store now has access rules it would switch off, such as a password added to a copy of the store.
 */
function abuseipdb_htaccess_recheck(): void {
    $file = DIR_FS_CATALOG . '.htaccess';
    $seen = abuseipdb_log_dir() . 'abuseipdb_htaccess_seen.stamp';
    $changed = is_file($file) ? max((int)@filemtime($file), (int)@filectime($file)) : 0;
    if ($changed === 0 || !abuseipdb_blocks_ready() || (is_file($seen) && (int)@filemtime($seen) > $changed)) {
        return;
    }
    abuseipdb_forget_allowed_ips('block_timestamp <= ' . ($changed + 86400));
    $content = (string)@file_get_contents($file);
    if (str_contains($content, '# AbuseIPDB Session Blocks')
        && (abuseipdb_htaccess_has_own_rules($content) || abuseipdb_htaccess_open_lines($content) !== '')) {
        abuseipdb_htaccess_sync();
    }
    @touch($seen);
}

function abuseipdb_htaccess_backups(): array {
    $backups = [];
    foreach ((array)@glob(DIR_FS_CATALOG . '.htaccess.pre-abuseipdb-*') as $path) {
        if (is_file($path)) {
            $backups[] = ['name' => basename($path), 'mtime' => (int)@filemtime($path), 'size' => (int)@filesize($path)];
        }
    }
    usort($backups, static fn($a, $b) => [$b['mtime'], $b['name']] <=> [$a['mtime'], $a['name']]);
    return $backups;
}

/**
 * Replace .htaccess with a saved backup. Returns 'restored', 'disabled'
 * (writing is switched off), 'busy' or 'failed'.
 */
function abuseipdb_htaccess_restore(string $name): string {
    if (!in_array($name, array_column(abuseipdb_htaccess_backups(), 'name'), true)) {
        return 'failed';
    }
    if (!abuseipdb_htaccess_write_enabled()) {
        return 'disabled';
    }
    $htaccess_file = abuseipdb_htaccess_file();
    $restore = @file_get_contents(DIR_FS_CATALOG . $name);
    if ($htaccess_file === false || $restore === false || $restore === '') {
        return 'failed';
    }
    $lock = abuseipdb_htaccess_lock();
    if ($lock === false) {
        return 'busy';
    }
    try {
        $current = @file_get_contents($htaccess_file);
        if ($current === false) {
            return 'failed';
        }
        abuseipdb_backup_htaccess($current);
        $commit = abuseipdb_htaccess_commit($htaccess_file, $current, $restore);
        if ($commit !== 'ok') {
            abuseipdb_htaccess_oplog('RESTORE_ERROR', ['file' => $name, 'previous_file' => $commit === 'reverted' ? 'kept' : 'NOT restored, check .htaccess']);
            return 'failed';
        }
        abuseipdb_htaccess_oplog('BACKUP_RESTORED', ['file' => $name]);
        return 'restored';
    } finally {
        abuseipdb_htaccess_unlock($lock);
    }
}

/**
 * The content without the module's section, as it was before the module added
 * it. Lines the store put in the section are kept. Returns null when the
 * layout cannot be changed safely.
 */
function abuseipdb_htaccess_without_section(string $content): ?string {
    $layout = abuseipdb_htaccess_layout($content);
    while ($layout !== null && $layout['sections'] !== []) {
        $content = abuseipdb_htaccess_cut($content, $layout['sections'][0], $layout['own']);
        $layout = abuseipdb_htaccess_layout($content);
    }
    return $layout === null || str_contains($content, '# AbuseIPDB Session Blocks') ? null : $content;
}

/**
 * Take the module's own section, backups and lock file away when the plugin
 * is uninstalled. Returns false when the section is still in .htaccess.
 */
function abuseipdb_htaccess_uninstall(): bool {
    $content = @file_get_contents(DIR_FS_CATALOG . '.htaccess');
    if (is_string($content) && str_contains($content, '# AbuseIPDB Session Blocks')) {
        $htaccess_file = abuseipdb_htaccess_file();
        $lock = $htaccess_file === false || !abuseipdb_htaccess_write_enabled() ? false : abuseipdb_htaccess_lock();
        if ($lock === false) {
            return false;
        }
        try {
            $content = (string)@file_get_contents($htaccess_file);
            $new_content = abuseipdb_htaccess_without_section($content);
            if ($new_content === null || abuseipdb_htaccess_commit($htaccess_file, $content, $new_content) !== 'ok') {
                return false;
            }
        } finally {
            abuseipdb_htaccess_unlock($lock);
        }
    }
    $leftovers = array_merge(
        (array)@glob(DIR_FS_CATALOG . '.htaccess.pre-abuseipdb-*'),
        [abuseipdb_log_dir() . 'abuseipdb_htaccess_error.stamp', abuseipdb_log_dir() . 'abuseipdb_htaccess_seen.stamp', DIR_FS_CATALOG . 'abuseipdb_htaccess.lock'],
        defined('DIR_FS_LOGS') ? [rtrim(DIR_FS_LOGS, '/\\') . '/abuseipdb_htaccess.lock'] : []
    );
    foreach ($leftovers as $file) {
        if (is_file($file)) {
            @unlink($file);
        }
    }
    return true;
}
