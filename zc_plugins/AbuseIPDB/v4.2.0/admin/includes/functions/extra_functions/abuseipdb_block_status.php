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

// Build the colored shields for the rules that block an IP address
function abuseipdb_shields_html(array $block_flags): string {
    $pill = 'color: white; padding: 5px 10px; border-radius: 5px; margin-left: 10px;';
    $shields = [
        'SB' => ['red', AIPDB_WHO_TITLE_SB],
        'AL' => ['black', AIPDB_WHO_TITLE_AL],
        'IB' => ['purple', AIPDB_WHO_TITLE_IB],
        'MC' => ['blue', AIPDB_WHO_TITLE_MC],
        'CF' => ['teal', AIPDB_WHO_TITLE_CF],
        'FF' => ['brown', AIPDB_WHO_TITLE_FF],
    ];

    $html = '';
    foreach ($shields as $flag => [$color, $title]) {
        if (in_array($flag, $block_flags, true)) {
            $html .= '<span style="' . $pill . ' background-color: ' . $color . ';" title="' . $title . '"><i class="fas fa-shield-alt"></i></span>';
        }
    }

    $octet_flags = array_intersect(['2F', '3F'], $block_flags);
    if (!empty($octet_flags)) {
        $numbers = array_map(static fn(string $flag): string => '<sup>' . $flag[0] . '</sup>', $octet_flags);
        $html .= '<span style="' . $pill . ' background-color: orange;" title="' . sprintf(AIPDB_WHO_TITLE_FLOOD, implode(',', $octet_flags)) . '">'
            . '<i class="fas fa-shield-alt"></i>' . implode(',', $numbers) . '</span>';
    }
    return $html;
}

// Build the button that adds an IP address to the blacklist file, or handle its click
function abuseipdb_blacklist_button_html(string $ip_address): string {
    if (!defined('ABUSEIPDB_BLACKLIST_ENABLE') || ABUSEIPDB_BLACKLIST_ENABLE !== 'true') {
        return '';
    }

    $ip_html = htmlspecialchars($ip_address, ENT_QUOTES, 'UTF-8');
    $token = (string)($_SESSION['securityToken'] ?? '');
    $sent_token = $_POST['securityToken'] ?? '';
    if (($_POST['block_ip'] ?? '') === $ip_address && $token !== '' && is_string($sent_token) && hash_equals($token, $sent_token)) {
        $file = DIR_FS_CATALOG . ABUSEIPDB_BLACKLIST_FILE_PATH;
        $current = (string)@file_get_contents($file);
        $line = ($current === '' || substr($current, -1) === "\n" ? '' : PHP_EOL) . $ip_address . PHP_EOL;
        if (@file_put_contents($file, $line, FILE_APPEND | LOCK_EX) !== false) {
            return '<span style="color: green; margin-left: 8px;">' . sprintf(AIPDB_WHO_BLACKLISTED, $ip_html) . '</span>';
        }
    }

    return '<form method="post" style="display:inline; margin-left:8px;">'
        . '<input type="hidden" name="block_ip" value="' . $ip_html . '">'
        . '<input type="hidden" name="securityToken" value="' . htmlspecialchars($token, ENT_QUOTES, 'UTF-8') . '">'
        . '<button type="submit" style="background-color: grey; color: white; border: none; padding: 5px 10px; border-radius: 5px;" title="' . AIPDB_WHO_TITLE_BLACKLIST . '">'
        . '<i class="fas fa-ban"></i></button></form>';
}

// Build the cached score, the shields and the blacklist button of an IP address
function abuseipdb_visitor_html(string $ip_address): string {
    global $db;

    require_once dirname(__DIR__, 4) . '/catalog/includes/functions/abuseipdb_custom.php';

    $ip_score = 0;
    $country_code = '';
    $ip_query = $db->Execute("SELECT score, country_code FROM " . TABLE_ABUSEIPDB_CACHE . " WHERE ip = '" . zen_db_input($ip_address) . "'");
    if (!$ip_query->EOF) {
        $ip_score = (int)$ip_query->fields['score'];
        $country_code = (string)$ip_query->fields['country_code'];
    }
    $listed = abuseipdb_list_entry($ip_address);
    if ($listed !== null) {
        $ip_score = (int)$listed['score'];
        $country_code = $country_code !== '' ? $country_code : (string)$listed['country_code'];
    }

    if ($ip_score > 0) {
        $html = '<a href="https://www.abuseipdb.com/check/' . urlencode($ip_address) . '" target="_blank" style="color: red; font-weight: bold; font-size: larger;">' . $ip_score . '</a>';
    } else {
        $html = '<span style="font-weight: normal;">0</span>';
    }

    $block_flags = abuseipdb_block_flags($ip_address, $country_code, $ip_score);
    $html .= abuseipdb_shields_html($block_flags);
    if (empty($block_flags) && $ip_score > 0) {
        $html .= abuseipdb_blacklist_button_html($ip_address);
    }
    return $html;
}

// Table cell for a customized whos_online.php that calls it. The stock page gets this from the observer
function getAbuseIPDBBlockStatus($ip_address, $whos_online, $db) {
    if (!defined('ABUSEIPDB_ENABLED') || ABUSEIPDB_ENABLED !== 'true'
        || (class_exists('zcObserverAbuseIPDBWhosOnline') && !empty(zcObserverAbuseIPDBWhosOnline::$renderedIps[$ip_address]))) {
        return '<td class="dataTableContentWhois align-top"></td>';
    }
    return '<td class="dataTableContentWhois text-center align-top">' . abuseipdb_visitor_html((string)$ip_address) . '</td>';
}

// Display the AbuseIPDB shield color legend
function getAbuseIPDBShieldLegend() {
    if (!defined('ABUSEIPDB_ENABLED') || ABUSEIPDB_ENABLED !== 'true') {
        return '';
    }

    global $db;

    // Initialize legend HTML
    $html = '<br>' . AIPDB_WHO_SHIELD_LEGEND . ' ';

    // Score Block (SB) - Always show if ABUSEIPDB_ENABLED is true
    $html .= '<span style="background-color: red; color: white; padding: 5px 10px; border-radius: 5px; margin-left: 5px;" title="' . AIPDB_WHO_TITLE_SB . '"><i class="fas fa-shield-alt"></i></span> ' . AIPDB_WHO_SHIELD_SB . ' ';

    // AbuseIPDB list (AL) - Show if ABUSEIPDB_LIST_ENABLED is true
    $list_setting = $db->Execute("SELECT configuration_value FROM " . TABLE_CONFIGURATION . " WHERE configuration_key = 'ABUSEIPDB_LIST_ENABLED'");
    if (!$list_setting->EOF && $list_setting->fields['configuration_value'] == 'true') {
        $html .= '<span style="background-color: black; color: white; padding: 5px 10px; border-radius: 5px; margin-left: 5px;" title="' . AIPDB_WHO_TITLE_AL . '"><i class="fas fa-shield-alt"></i></span> ' . AIPDB_WHO_SHIELD_AL . ' ';
    }

    // IP Blacklist (IB) - Show if ABUSEIPDB_BLACKLIST_ENABLE is true
    $blacklist_setting = $db->Execute("SELECT configuration_value FROM " . TABLE_CONFIGURATION . " WHERE configuration_key = 'ABUSEIPDB_BLACKLIST_ENABLE'");
    if (!$blacklist_setting->EOF && $blacklist_setting->fields['configuration_value'] == 'true') {
        $html .= '<span style="background-color: purple; color: white; padding: 5px 10px; border-radius: 5px; margin-left: 5px;" title="' . AIPDB_WHO_TITLE_IB . '"><i class="fas fa-shield-alt"></i></span> ' . AIPDB_WHO_SHIELD_IB . ' ';
    }

    // Country Block (MC) - Show if ABUSEIPDB_BLOCKED_COUNTRIES is not empty
    $blocked_countries = $db->Execute("SELECT configuration_value FROM " . TABLE_CONFIGURATION . " WHERE configuration_key = 'ABUSEIPDB_BLOCKED_COUNTRIES'");
    if (!$blocked_countries->EOF && !empty(trim($blocked_countries->fields['configuration_value']))) {
        $html .= '<span style="background-color: blue; color: white; padding: 5px 10px; border-radius: 5px; margin-left: 5px;" title="' . AIPDB_WHO_TITLE_MC . '"><i class="fas fa-shield-alt"></i></span> ' . AIPDB_WHO_SHIELD_MC . ' ';
    }

    // Country Flood (CF) - Show if ABUSEIPDB_FLOOD_COUNTRY_ENABLED is true
    $country_flood_setting = $db->Execute("SELECT configuration_value FROM " . TABLE_CONFIGURATION . " WHERE configuration_key = 'ABUSEIPDB_FLOOD_COUNTRY_ENABLED'");
    if (!$country_flood_setting->EOF && $country_flood_setting->fields['configuration_value'] == 'true') {
        $html .= '<span style="background-color: teal; color: white; padding: 5px 10px; border-radius: 5px; margin-left: 5px;" title="' . AIPDB_WHO_TITLE_CF . '"><i class="fas fa-shield-alt"></i></span> ' . AIPDB_WHO_LEGEND_CF . ' ';
    }

    // Foreign Flood (FF) - Show if ABUSEIPDB_FOREIGN_FLOOD_ENABLED is true
    $foreign_flood_setting = $db->Execute("SELECT configuration_value FROM " . TABLE_CONFIGURATION . " WHERE configuration_key = 'ABUSEIPDB_FOREIGN_FLOOD_ENABLED'");
    if (!$foreign_flood_setting->EOF && $foreign_flood_setting->fields['configuration_value'] == 'true') {
        $html .= '<span style="background-color: brown; color: white; padding: 5px 10px; border-radius: 5px; margin-left: 5px;" title="' . AIPDB_WHO_TITLE_FF . '"><i class="fas fa-shield-alt"></i></span> ' . AIPDB_WHO_LEGEND_FF . ' ';
    }

    // Flood Block (2F, 3F) - Show if either ABUSEIPDB_FLOOD_2OCTET_ENABLED or ABUSEIPDB_FLOOD_3OCTET_ENABLED is true
    $flood_2octet_setting = $db->Execute("SELECT configuration_value FROM " . TABLE_CONFIGURATION . " WHERE configuration_key = 'ABUSEIPDB_FLOOD_2OCTET_ENABLED'");
    $flood_3octet_setting = $db->Execute("SELECT configuration_value FROM " . TABLE_CONFIGURATION . " WHERE configuration_key = 'ABUSEIPDB_FLOOD_3OCTET_ENABLED'");
    if (
        (!$flood_2octet_setting->EOF && $flood_2octet_setting->fields['configuration_value'] == 'true') ||
        (!$flood_3octet_setting->EOF && $flood_3octet_setting->fields['configuration_value'] == 'true')
    ) {
        $html .= '<span style="background-color: orange; color: white; padding: 5px 10px; border-radius: 5px; margin-left: 5px;" title="' . sprintf(AIPDB_WHO_TITLE_FLOOD, '2F,3F') . '"><i class="fas fa-shield-alt"></i></span> ' . AIPDB_WHO_SHIELD_FLOOD;
    }

    return $html;
}
