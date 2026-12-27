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

// ----------------------------------------------------------------------------
// The AbuseIPDB list: the worst addresses, downloaded from AbuseIPDB once a day
// and kept in a table of their own. An address on it needs no lookup.
// ----------------------------------------------------------------------------

if (!defined('TABLE_ABUSEIPDB_LIST')) {
    define('TABLE_ABUSEIPDB_LIST', DB_PREFIX . 'abuseipdb_list');
}
if (!defined('TABLE_ABUSEIPDB_LIST_STATUS')) {
    define('TABLE_ABUSEIPDB_LIST_STATUS', DB_PREFIX . 'abuseipdb_list_status');
}

function abuseipdb_list_enabled(): bool {
    return defined('ABUSEIPDB_LIST_ENABLED') && ABUSEIPDB_LIST_ENABLED === 'true';
}

function abuseipdb_list_keep_days(): int {
    return defined('ABUSEIPDB_LIST_KEEP_DAYS') ? min(3650, max(0, (int)ABUSEIPDB_LIST_KEEP_DAYS)) : 7;
}

function abuseipdb_list_maximum(): int {
    $maximum = defined('ABUSEIPDB_LIST_MAXIMUM') ? (int)ABUSEIPDB_LIST_MAXIMUM : 0;
    return $maximum > 0 ? $maximum : 50000;
}

/**
 * Which rows count. The daily download removes older ones. When no download works, they stop counting
 * two days later, so that nobody is blocked for good by a list that is out of date.
 */
function abuseipdb_list_current_sql(): string {
    return "last_listed >= DATE_SUB(NOW(), INTERVAL " . (abuseipdb_list_keep_days() + 2) . " DAY)";
}

// An IP address in the one spelling the table uses, or an empty text when it is not one
function abuseipdb_list_ip(string $ip): string {
    $packed = filter_var($ip, FILTER_VALIDATE_IP) === false ? false : @inet_pton($ip);
    return $packed === false ? '' : (string)inet_ntop($packed);
}

// The row of an IP address that is on the list, or null
function abuseipdb_list_entry(string $ip): ?array {
    global $db;
    $ip = abuseipdb_list_enabled() ? abuseipdb_list_ip($ip) : '';
    if ($ip === '') {
        return null;
    }
    $row = $db->Execute(
        "SELECT score, country_code, last_listed, last_blocked FROM " . TABLE_ABUSEIPDB_LIST . "
         WHERE ip = '" . zen_db_input($ip) . "' AND " . abuseipdb_list_current_sql()
    );
    return $row->EOF ? null : $row->fields;
}

// Remember when a visitor was last blocked because of the list, and count each address once a day
function abuseipdb_list_mark_blocked(string $ip): void {
    global $db;
    $update = "UPDATE " . TABLE_ABUSEIPDB_LIST . " SET last_blocked = NOW() WHERE ip = '" . zen_db_input(abuseipdb_list_ip($ip)) . "'";
    $db->Execute($update . " AND (last_blocked IS NULL OR last_blocked < CURDATE())");
    if ($db->affectedRows() < 1) {
        $db->Execute($update);
        return;
    }
    $db->Execute("UPDATE " . TABLE_ABUSEIPDB_LIST_STATUS . " SET blocked = IF(blocked_on = CURDATE(), blocked, 0) + 1, blocked_on = CURDATE() WHERE id = 1");
}

// How many addresses count at the moment
function abuseipdb_list_count(): int {
    global $db;
    return (int)$db->ExecuteNoCache("SELECT COUNT(*) AS total FROM " . TABLE_ABUSEIPDB_LIST . " WHERE " . abuseipdb_list_current_sql())->fields['total'];
}

/**
 * How many visitors were blocked today, when the list was loaded, when the last try was and how it
 * ended: 'ok', 'no_key', 'key' (AbuseIPDB did not accept the key), 'limit' (downloads used up for
 * today), 'no_answer' or 'error'.
 */
function abuseipdb_list_status(): array {
    global $db;
    $row = $db->ExecuteNoCache(
        "SELECT next_try, tried_at, loaded_at, result, IF(blocked_on = CURDATE(), blocked, 0) AS blocked_today
         FROM " . TABLE_ABUSEIPDB_LIST_STATUS . " WHERE id = 1"
    );
    if ($row->EOF) {
        $db->Execute("INSERT IGNORE INTO " . TABLE_ABUSEIPDB_LIST_STATUS . " (id) VALUES (1)");
        return ['next_try' => 0, 'tried_at' => null, 'loaded_at' => null, 'result' => '', 'blocked_today' => 0];
    }
    return $row->fields;
}

function abuseipdb_list_is_due(): bool {
    return abuseipdb_list_enabled()
        && defined('ABUSEIPDB_API_KEY') && trim((string)ABUSEIPDB_API_KEY) !== ''
        && (int)abuseipdb_list_status()['next_try'] <= time();
}

/**
 * Take the turn to load the list, so that one download runs at a time, no matter who starts it. A turn
 * that was never given back ends after two minutes.
 */
function abuseipdb_list_claim(bool $only_when_due): bool {
    global $db;
    $now = time();
    $db->Execute(
        "UPDATE " . TABLE_ABUSEIPDB_LIST_STATUS . "
         SET running_until = " . ($now + 120) . ($only_when_due ? ", next_try = " . ($now + 3600) : '') . "
         WHERE id = 1 AND running_until <= " . $now . ($only_when_due ? " AND next_try <= " . $now : '')
    );
    return $db->affectedRows() > 0;
}

// Load the list when it is due. This runs after a visitor's page was sent
function abuseipdb_list_update_after_page(): void {
    try {
        if (!abuseipdb_list_claim(true)) {
            return;
        }
        ignore_user_abort(true);
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        } elseif (function_exists('litespeed_finish_request')) {
            litespeed_finish_request();
        } else {
            do {
                $flushed = ob_get_level() > 0 && @ob_end_flush();
            } while ($flushed);
            flush();
        }
        abuseipdb_list_load();
    } catch (Throwable $e) {
        error_log('AbuseIPDB: the list could not be updated. Error: ' . $e->getMessage());
    }
}

// Load the list now, or return 'running' when a download is already under way
function abuseipdb_list_update(): string {
    abuseipdb_list_status();
    return abuseipdb_list_claim(false) ? abuseipdb_list_load() : 'running';
}

/**
 * Download the list, store it and give the turn back. A failed download leaves the stored list as it
 * is, and the next try is an hour later, when AbuseIPDB says so, or when it was planned anyway,
 * whichever is last. Returns how it ended, see abuseipdb_list_status().
 */
function abuseipdb_list_load(): string {
    global $db;
    [$result, $entries, $wait] = abuseipdb_list_download();
    $next_try = time() + $wait;
    if ($result === 'ok') {
        $db->Execute("START TRANSACTION");
        abuseipdb_list_store($entries);
    }
    $db->Execute(
        "UPDATE " . TABLE_ABUSEIPDB_LIST_STATUS . "
         SET running_until = 0, tried_at = NOW(), result = '" . $result . "', "
        . ($result === 'ok' ? "loaded_at = NOW(), next_try = " . $next_try : "next_try = GREATEST(next_try, " . $next_try . ")") . "
         WHERE id = 1"
    );
    if ($result === 'ok') {
        $db->Execute("COMMIT");
    }
    if (defined('ABUSEIPDB_ENABLE_LOGGING_API') && ABUSEIPDB_ENABLE_LOGGING_API === 'true') {
        @file_put_contents(
            abuseipdb_log_dir() . formatLogFileName(ABUSEIPDB_LOG_FILE_FORMAT_API),
            date('Y-m-d H:i:s') . ' AbuseIPDB list download: ' . ($result === 'ok' ? count($entries) . ' addresses' : 'failed (' . $result . ')') . PHP_EOL,
            FILE_APPEND
        );
    }
    return $result;
}

/**
 * Ask AbuseIPDB for the list. Returns how it ended, the addresses as [ip => [score, country code]] and
 * the seconds until the next try.
 */
function abuseipdb_list_download(): array {
    $key = defined('ABUSEIPDB_API_KEY') ? trim((string)ABUSEIPDB_API_KEY) : '';
    if ($key === '') {
        return ['no_key', [], 0];
    }

    $retry_after = 0;
    $curl = curl_init();
    curl_setopt_array($curl, [
        CURLOPT_URL => 'https://api.abuseipdb.com/api/v2/blacklist?limit=' . min(50000, abuseipdb_list_maximum()),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_ENCODING => '',
        CURLOPT_HTTPHEADER => ['Key: ' . $key, 'Accept: application/json'],
        CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$retry_after): int {
            if (stripos($line, 'retry-after:') === 0) {
                $retry_after = (int)trim(substr($line, 12));
            }
            return strlen($line);
        },
    ]);
    $response = curl_exec($curl);
    $http_code = $response === false ? 0 : (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);

    if ($http_code !== 200) {
        $results = [0 => 'no_answer', 401 => 'key', 403 => 'key', 429 => 'limit'];
        return [$results[$http_code] ?? 'error', [], min(86400, max(3600, $retry_after))];
    }

    $entries = [];
    $data = json_decode((string)$response, true)['data'] ?? null;
    foreach (is_array($data) ? $data : [] as $entry) {
        $ip = is_string($entry['ipAddress'] ?? null) ? $entry['ipAddress'] : '';
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            continue;
        }
        $country = is_string($entry['countryCode'] ?? null) ? strtoupper($entry['countryCode']) : '';
        $entries[abuseipdb_list_ip($ip)] = [(int)($entry['abuseConfidenceScore'] ?? 0), preg_match('/^[A-Z]{2}$/', $country) === 1 ? $country : ''];
    }
    return $entries === [] ? ['error', [], 3600] : ['ok', $entries, 86400];
}

/**
 * Add the addresses of a download to the table, or give them a fresh date. Then remove those that were
 * not on the list for longer than the setting says, and the oldest ones above the maximum.
 */
function abuseipdb_list_store(array $entries): void {
    global $db;
    $now = date('Y-m-d H:i:s');
    foreach (array_chunk($entries, 500, true) as $chunk) {
        $values = [];
        foreach ($chunk as $ip => [$score, $country]) {
            $values[] = "('" . zen_db_input((string)$ip) . "', " . (int)$score . ", '" . zen_db_input($country) . "', '" . $now . "')";
        }
        $db->Execute(
            "INSERT INTO " . TABLE_ABUSEIPDB_LIST . " (ip, score, country_code, last_listed) VALUES " . implode(', ', $values) . "
             ON DUPLICATE KEY UPDATE score = VALUES(score), country_code = VALUES(country_code), last_listed = VALUES(last_listed)"
        );
    }

    // The half day is for downloads that are not exactly a day apart
    $keep_hours = abuseipdb_list_keep_days() > 0 ? abuseipdb_list_keep_days() * 24 + 12 : 0;
    $db->Execute("DELETE FROM " . TABLE_ABUSEIPDB_LIST . " WHERE last_listed < DATE_SUB('" . $now . "', INTERVAL " . $keep_hours . " HOUR)");
    $over = (int)$db->ExecuteNoCache("SELECT COUNT(*) AS total FROM " . TABLE_ABUSEIPDB_LIST)->fields['total'] - abuseipdb_list_maximum();
    if ($over > 0) {
        $db->Execute("DELETE FROM " . TABLE_ABUSEIPDB_LIST . " ORDER BY last_listed, ip LIMIT " . $over);
    }
}
