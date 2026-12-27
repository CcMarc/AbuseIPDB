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


/**
 * Toggle for testing:
 * When true, we bypass the external API call and force score = -1 (API exhausted simulation).
 * This allows testing flood behavior without editing/commenting code.
 */
if (!defined('ABUSEIPDB_API_BYPASS')) {
    define('ABUSEIPDB_API_BYPASS', false); // <-- set to true to bypass API and simulate -1
}

class abuseipdb_observer extends base {

    public function __construct() {
        $this->attach($this, array('NOTIFY_HTML_HEAD_START'));
    }

    public function update(&$class, $eventID, $paramsArray = array()) {
        if ($eventID == 'NOTIFY_HTML_HEAD_START') {
            $this->checkAbusiveIP();
            $this->runCleanup();
            $this->scheduleListUpdate();
        }
    }

    protected function getZcPluginDir(): string {
        return dirname(__DIR__, 3) . '/';
    }

    /**
     * Once a day, delete cached scores and flood counters that are past their cleanup period.
     */
    protected function runCleanup() {
        global $db;

        if (ABUSEIPDB_CLEANUP_ENABLED !== 'true' || ABUSEIPDB_ENABLED !== 'true') {
            return;
        }

        $done = $db->Execute("SELECT COUNT(*) AS total FROM " . TABLE_ABUSEIPDB_MAINTENANCE . " WHERE last_cleanup >= CURDATE()");
        if ((int)$done->fields['total'] > 0) {
            return;
        }

        $db->Execute("DELETE FROM " . TABLE_ABUSEIPDB_MAINTENANCE);
        $db->Execute("INSERT IGNORE INTO " . TABLE_ABUSEIPDB_MAINTENANCE . " (last_cleanup, timestamp) VALUES (NOW(), NOW())");
        $db->Execute("DELETE FROM " . TABLE_ABUSEIPDB_CACHE . " WHERE timestamp < DATE_SUB(NOW(), INTERVAL " . (int)ABUSEIPDB_CLEANUP_PERIOD . " DAY)");
        $db->Execute("DELETE FROM " . TABLE_ABUSEIPDB_FLOOD . " WHERE timestamp < DATE_SUB(NOW(), INTERVAL " . (int)ABUSEIPDB_FLOOD_CLEANUP_PERIOD . " DAY)");
    }

    /**
     * Once a day, have the AbuseIPDB list loaded when this page has been sent. It is registered from
     * within the shutdown, so that it comes after whatever else runs there.
     */
    protected function scheduleListUpdate(): void {
        if (ABUSEIPDB_ENABLED !== 'true' || ABUSEIPDB_API_BYPASS === true || !abuseipdb_list_is_due()) {
            return;
        }
        register_shutdown_function(static function (): void {
            register_shutdown_function('abuseipdb_list_update_after_page');
        });
    }

    protected function debug(string $message): void {
        if (ABUSEIPDB_DEBUG === 'true') {
            error_log($message);
        }
    }

    /**
     * With debugging on, log the settings this check runs with. The API key is never written.
     */
    protected function debugSettings(): void {
        if (ABUSEIPDB_DEBUG !== 'true') {
            return;
        }
        $settings = ['API_KEY: ' . (trim(ABUSEIPDB_API_KEY) === '' ? 'not set' : 'set')];
        foreach (['THRESHOLD', 'CACHE_TIME', 'TEST_MODE', 'TEST_IP', 'ENABLE_LOGGING', 'ENABLE_LOGGING_API', 'LOG_FILE_PATH', 'WHITELISTED_IPS', 'BLOCKED_IPS',
            'SPIDER_ALLOW', 'SPIDER_ALLOW_LOG', 'BLACKLIST_ENABLE', 'BLACKLIST_FILE_PATH', 'REDIRECT_OPTION'] as $name) {
            $settings[] = $name . ': ' . constant('ABUSEIPDB_' . $name);
        }
        error_log('AbuseIPDB settings: ' . implode(', ', $settings));
    }

    /**
     * Log a blocked visitor and end the request the way the Redirect URL setting says.
     */
    protected function refuse(string $ip, string $logFileFormat, string $reason): void {
        if (ABUSEIPDB_ENABLE_LOGGING === 'true') {
            abuseipdb_log($logFileFormat, $ip . ' ' . $reason);
        }
        if (ABUSEIPDB_REDIRECT_OPTION === 'page_not_found') {
            zen_redirect(zen_href_link(FILENAME_PAGE_NOT_FOUND, '', 'SSL', false));
        }
        header('HTTP/1.0 403 Forbidden');
        exit();
    }

    /**
     * Whether a companion plugin has this visitor in hand, so that no API call is spent on it.
     */
    protected function isDeferred(string $ip): bool {
        try {
            if (defined('ABUSEIPDB_EXTERNAL_TRIAGE_DEFER')
                && ABUSEIPDB_EXTERNAL_TRIAGE_DEFER === 'true'
                && class_exists('AbuseIpdbDeferralHelper')
                && method_exists('AbuseIpdbDeferralHelper', 'shouldDefer')
                && AbuseIpdbDeferralHelper::shouldDefer($ip) === true) {
                if (ABUSEIPDB_ENABLE_LOGGING_API === 'true') {
                    abuseipdb_log(ABUSEIPDB_LOG_FILE_FORMAT_API, $ip . ' API call deferred — companion plugin handled this request.');
                }
                $this->debug('AbuseIPDB: deferred to external triage for IP: ' . $ip);
                return true;
            }
        } catch (Throwable $e) {
            $this->debug('AbuseIPDB: external triage deferral threw exception: ' . $e->getMessage());
        }

        try {
            $deferral = abuseipdb_check_deferral_sources($ip);
            if ($deferral !== null) {
                if (ABUSEIPDB_ENABLE_LOGGING_API === 'true') {
                    $count = (int)($deferral['defer_count'] ?? 0);
                    abuseipdb_log(ABUSEIPDB_LOG_FILE_FORMAT_API, $ip . ' API call deferred — table-based deferral from ' . $deferral['source']
                        . ' (' . $deferral['decision'] . ',' . ($count > 0 ? ' count=' . $count : '') . ' last ' . $deferral['age_seconds'] . 's ago).');
                }
                $this->debug('AbuseIPDB: table-based deferral from ' . $deferral['source'] . ' for IP: ' . $ip);
                return true;
            }
        } catch (Throwable $e) {
            $this->debug('AbuseIPDB: table-based deferral threw exception: ' . $e->getMessage());
        }

        return false;
    }

    /**
     * Store a visitor's score and country, with the time the score is from. A score of -1 stands for
     * a failed lookup.
     */
    protected function saveVisitor(string $ip, int $score, string $countryCode, string $time = ''): void {
        global $db;
        $time = $time === '' ? 'NOW()' : "'" . zen_db_input($time) . "'";
        $db->Execute(
            "INSERT INTO " . TABLE_ABUSEIPDB_CACHE . " (ip, score, country_code, timestamp, flood_tracked, flood_tracked_reset_2octet, flood_tracked_reset_3octet, flood_tracked_reset_country, flood_tracked_reset_foreign, session_count, session_window_start)
             VALUES ('" . zen_db_input($ip) . "', " . $score . ", '" . zen_db_input($countryCode) . "', " . $time . ", 0, 0, 0, 0, 0, 0, 0)
             ON DUPLICATE KEY UPDATE score = VALUES(score), country_code = VALUES(country_code), timestamp = VALUES(timestamp)"
        );
    }

    /**
     * Whether a cached score can still be used. A failed lookup is stored as -1 and never is.
     */
    protected function isCacheCurrent(array $cached): bool {
        $score = (int)$cached['score'];
        $age = time() - (int)strtotime($cached['timestamp']);
        if (ABUSEIPDB_HIGH_SCORE_CACHE_ENABLED === 'true' && $score >= (int)ABUSEIPDB_HIGH_SCORE_THRESHOLD && $age < (int)ABUSEIPDB_EXTENDED_CACHE_TIME) {
            return true;
        }
        return $score !== -1 && $age < (int)ABUSEIPDB_CACHE_TIME;
    }

    protected function checkAbusiveIP() {
        global $current_page_base, $db, $spider_flag;

        if (ABUSEIPDB_ENABLED !== 'true') {
            return;
        }

        $this->debugSettings();

        $functionsDir = $this->getZcPluginDir() . 'includes/functions/';
        require_once $functionsDir . 'abuseipdb_custom.php';
        require_once $functionsDir . 'abuseipdb_deferral_check.php';
        require_once $functionsDir . 'abuseipdb_htaccess_blocks.php';

        if (abuseipdb_blocks_ready()) {
            abuseipdb_process_block_queue();
            abuseipdb_expire_blocks();
            abuseipdb_htaccess_recheck();
        }

        // Do not execute the check for the 'page_not_found' page
        if (ABUSEIPDB_REDIRECT_OPTION === 'page_not_found' && $current_page_base == 'page_not_found') {
            return;
        }

        $ip = getAbuseIpdbClientIp();
        if ($ip === '' || abuseipdb_ip_in_list($ip, abuseipdb_whitelist())) {
            return;
        }

        if ($this->isDeferred($ip)) {
            return;
        }

        if (abuseipdb_is_blacklisted($ip)) {
            $this->debug('IP ' . $ip . ' blocked by blacklist');
            $this->refuse($ip, ABUSEIPDB_LOG_FILE_FORMAT, 'blocked by blacklist: ');
        }

        // Skip API call for known spiders if enabled
        if (isset($spider_flag) && $spider_flag === true && ABUSEIPDB_SPIDER_ALLOW === 'true') {
            if (ABUSEIPDB_SPIDER_ALLOW_LOG === 'true') {
                abuseipdb_log(ABUSEIPDB_LOG_FILE_FORMAT_SPIDERS, $ip . ' is identified as a Spider. AbuseIPDB API check was bypassed.');
            }
            return;
        }

        // Look for the IP in the database
        $row = $db->Execute("SELECT * FROM " . TABLE_ABUSEIPDB_CACHE . " WHERE ip = '" . zen_db_input($ip) . "'");
        $cached = $row->EOF ? [] : $row->fields;
        $fromCache = !empty($cached) && $this->isCacheCurrent($cached);
        $countryCode = (string)($cached['country_code'] ?? '');
        $newLookup = false;

        // An address on the AbuseIPDB list needs no lookup
        $listed = abuseipdb_list_entry($ip);

        if ($listed !== null) {
            $abuseScore = (int)$listed['score'];
            $countryCode = $countryCode !== '' ? $countryCode : (string)$listed['country_code'];
            $this->debug('Found IP: ' . $ip . ' on the AbuseIPDB list with score: ' . $abuseScore);
            if (empty($cached) || (int)$cached['score'] !== $abuseScore || $cached['timestamp'] < $listed['last_listed']) {
                $this->saveVisitor($ip, $abuseScore, $countryCode, $listed['last_listed']);
            }
        } elseif ($fromCache) {
            $abuseScore = (int)$cached['score'];
            $this->debug('Used cache for IP: ' . $ip . ' with score: ' . $abuseScore);
        } else {
            $abuseScore = -1;
            if (ABUSEIPDB_API_BYPASS !== true && trim(ABUSEIPDB_API_KEY) !== '' && abuseipdb_lookup_allowed()) {
                [$abuseScore, $foundCountry] = getAbuseConfidenceScore($ip, ABUSEIPDB_API_KEY);
                $countryCode = $foundCountry !== '' ? $foundCountry : $countryCode;
                $newLookup = $abuseScore !== -1;
                if (ABUSEIPDB_ENABLE_LOGGING_API === 'true') {
                    abuseipdb_log(ABUSEIPDB_LOG_FILE_FORMAT_API, $ip . ' API call. Score: ' . $abuseScore);
                }
            }
            $this->debug('Looked up IP: ' . $ip . ' with score: ' . $abuseScore);
            $this->saveVisitor($ip, (int)$abuseScore, $countryCode);
        }

        $counters = updateFloodTracking($ip, $countryCode, $cached, $newLookup);

        if (ABUSEIPDB_SESSION_RATE_LIMIT_ENABLED === 'true') {
            checkSessionRateLimit($ip);
        }

        if ($listed !== null && $abuseScore >= (int)ABUSEIPDB_THRESHOLD) {
            abuseipdb_list_mark_blocked($ip);
            $this->debug('IP ' . $ip . ' blocked by the AbuseIPDB list');
            $this->refuse($ip, ABUSEIPDB_LOG_FILE_FORMAT, 'blocked by the AbuseIPDB list with score: ' . $abuseScore);
        }

        $floodFlags = abuseipdb_flood_flags($ip, $countryCode, $abuseScore, $counters);
        if (!empty($floodFlags)) {
            $this->debug('IP ' . $ip . ' blocked by: ' . implode(', ', $floodFlags));
            $this->refuse($ip, ABUSEIPDB_LOG_FILE_FORMAT, 'blocked by Flood/Foreign/Country Protection' . ($abuseScore === -1 ? ' (-1 read-only)' : '') . '.');
        }

        $isTestIp = ABUSEIPDB_TEST_MODE === 'true' && abuseipdb_ip_in_list($ip, abuseipdb_setting_list('ABUSEIPDB_TEST_IP'));
        if ($abuseScore >= (int)ABUSEIPDB_THRESHOLD || $isTestIp) {
            if ($fromCache) {
                $this->refuse($ip, ABUSEIPDB_LOG_FILE_FORMAT_CACHE, 'blocked from database cache with score: ' . $abuseScore);
            }
            $this->refuse($ip, ABUSEIPDB_LOG_FILE_FORMAT, 'blocked by AbuseIPDB from API call with score: ' . $abuseScore);
        }
    }
}
