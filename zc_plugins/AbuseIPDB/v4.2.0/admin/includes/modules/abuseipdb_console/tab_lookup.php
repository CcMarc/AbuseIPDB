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

$h = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
// Text typed in the admin has already been escaped once by Zen Cart.
$typed = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8', false);
$lookup_ip = abuseipdb_normalize_ip(abuseipdb_console_text($_GET, 'ip'));
$lookup_valid = filter_var($lookup_ip, FILTER_VALIDATE_IP) !== false;
$facts = [];
$cache = null;
$block = null;

if ($lookup_valid) {
    $ip_sql = "'" . zen_db_input($lookup_ip) . "'";
    $row = $db->Execute("SELECT * FROM " . TABLE_ABUSEIPDB_CACHE . " WHERE ip = $ip_sql LIMIT 1");
    $cache = $row->EOF ? null : $row->fields;
    $row = $db->Execute("SELECT * FROM " . TABLE_ABUSEIPDB_HTACCESS_BLOCKS . " WHERE ip = $ip_sql LIMIT 1");
    $block = $row->EOF ? null : $row->fields;

    $in_list = static fn(string $setting): bool => abuseipdb_ip_in_list($lookup_ip, abuseipdb_setting_list($setting));

    $listed = abuseipdb_list_entry($lookup_ip);

    if ($listed !== null) {
        $facts[] = [AIPDB_CON_TH_SCORE, (int)$listed['score'], AIPDB_CON_FACT_FROM_LIST];
    } elseif ($cache === null) {
        $facts[] = [AIPDB_CON_TH_SCORE, AIPDB_CON_FACT_NOT_CACHED, ''];
    } else {
        $facts[] = [AIPDB_CON_TH_SCORE, (int)$cache['score'] < 0 ? AIPDB_CON_FACT_SCORE_NA : (int)$cache['score'], sprintf(AIPDB_CON_FACT_CACHED, $cache['timestamp'])];
    }
    if ($cache !== null) {
        $facts[] = [AIPDB_CON_TH_COUNTRY, $cache['country_code'] ?: AIPDB_CON_FACT_UNKNOWN, ''];
        $facts[] = [AIPDB_CON_FACT_SESSIONS, (int)$cache['session_count'], ''];
    }
    $source_labels = ['session_rate' => AIPDB_CON_SOURCE_SESSION, 'manual' => AIPDB_CON_SOURCE_MANUAL, 'imported' => AIPDB_CON_SOURCE_IMPORTED];
    $facts[] = [AIPDB_CON_FACT_HTACCESS, $block === null ? AIPDB_CON_NO : sprintf(AIPDB_CON_FACT_YES_SOURCE, $source_labels[$block['source']] ?? $block['source']), $block === null ? '' : sprintf(AIPDB_CON_FACT_SINCE_EXPIRES, $block['blocked_at'], $block['expires_at'] ?? AIPDB_CON_NEVER_LOWER) . ($block['notes'] !== '' ? ', ' . $block['notes'] : '')];
    if (abuseipdb_list_enabled()) {
        $facts[] = [AIPDB_CON_TILE_LIST, $listed === null ? AIPDB_CON_NO : AIPDB_CON_YES, $listed === null ? '' : sprintf(AIPDB_CON_FACT_LIST_SEEN, $listed['last_listed']) . ($listed['last_blocked'] === null ? '' : ', ' . sprintf(AIPDB_CON_FACT_LIST_BLOCKED, $listed['last_blocked']))];
    }
    $facts[] = [AIPDB_CON_FACT_WHITELIST, $in_list('ABUSEIPDB_WHITELISTED_IPS') ? AIPDB_CON_YES : AIPDB_CON_NO, ''];
    $facts[] = [AIPDB_CON_FACT_BLACKLIST, $in_list('ABUSEIPDB_BLOCKED_IPS') ? AIPDB_CON_FACT_IN_SETTINGS : (abuseipdb_is_blacklisted($lookup_ip) ? AIPDB_CON_FACT_IN_FILE : AIPDB_CON_NO), ''];

    $lookup_country = (string)($cache['country_code'] ?? '');
    $flood_labels = ['2' => AIPDB_CON_FACT_FLOOD_2, '3' => AIPDB_CON_FACT_FLOOD_3, 'country' => AIPDB_CON_FACT_FLOOD_COUNTRY];
    $counters = abuseipdb_flood_counters($lookup_ip, $lookup_country);
    foreach (abuseipdb_flood_prefixes($lookup_ip, $lookup_country) as $type => $prefix) {
        $counter = $counters[$type] ?? null;
        $running = $counter !== null && $counter['age'] <= abuseipdb_flood_reset_time((string)$type, $lookup_country);
        $detail = $running ? sprintf(AIPDB_CON_FACT_LAST, $prefix, date('Y-m-d H:i:s', time() - $counter['age'])) : $prefix;
        if ($type === 'country' && abuseipdb_is_home_country($prefix)) {
            $detail = sprintf(AIPDB_CON_FACT_HOME, $detail);
        }
        $facts[] = [$flood_labels[$type], $running ? sprintf(AIPDB_CON_FACT_VISITORS, $counter['count']) : AIPDB_CON_FACT_NO_COUNTER, $detail];
    }
}

$lookup_action = static function (string $action, string $label, string $class = '', string $confirm = '') use ($lookup_ip): string {
    return zen_draw_form('aipdb_' . $action, FILENAME_ABUSEIPDB_CONSOLE, 'tab=lookup', 'post', $confirm === '' ? '' : 'onsubmit="return confirm(' . htmlspecialchars((string)json_encode($confirm), ENT_QUOTES, 'UTF-8') . ');"')
        . zen_draw_hidden_field('abuseipdb_action', $action)
        . zen_draw_hidden_field('ip', $lookup_ip)
        . '<button type="submit" class="aipdb-btn ' . $class . '">' . $label . '</button></form>';
};
?>
<div class="aipdb-panel">
    <form method="get" action="<?= $h(zen_href_link(FILENAME_ABUSEIPDB_CONSOLE)) ?>" class="aipdb-row">
        <?= zen_draw_hidden_field('cmd', FILENAME_ABUSEIPDB_CONSOLE) ?>
        <?= zen_draw_hidden_field('tab', 'lookup') ?>
        <div><label for="aipdb-lookup-ip"><?= AIPDB_CON_LABEL_IP ?></label><input type="text" id="aipdb-lookup-ip" name="ip" class="aipdb-mono" value="<?= $h($lookup_ip) ?>" size="30" required></div>
        <button type="submit" class="aipdb-btn aipdb-btn-primary"><?= AIPDB_CON_BUTTON_LOOKUP ?></button>
        <span class="aipdb-muted"><?= AIPDB_CON_LOOKUP_NOTE ?></span>
    </form>
</div>

<?php if ($lookup_ip !== '' && !$lookup_valid): ?>
    <p class="aipdb-bad"><?= AIPDB_CON_LOOKUP_INVALID ?></p>
<?php elseif ($lookup_valid): ?>
    <div class="aipdb-panel">
        <div class="aipdb-head"><strong class="aipdb-mono"><?= $h($lookup_ip) ?></strong></div>
        <table class="aipdb-table">
            <?php foreach ($facts as $fact): ?>
                <tr><th style="width:190px"><?= $h($fact[0]) ?></th><td><?= $h($fact[1]) ?></td><td class="aipdb-muted"><?= $typed($fact[2]) ?></td></tr>
            <?php endforeach; ?>
        </table>
        <div class="aipdb-row aipdb-foot">
            <?php if ($block === null): ?>
                <?= $lookup_action('block_ip', AIPDB_CON_BUTTON_BLOCK_HTACCESS, 'aipdb-btn-danger', sprintf(AIPDB_CON_CONFIRM_BLOCK, $lookup_ip)) ?>
            <?php else: ?>
                <?= $lookup_action('unblock_ip', AIPDB_CON_BUTTON_UNBLOCK, '', sprintf(AIPDB_CON_CONFIRM_UNBLOCK, $lookup_ip)) ?>
            <?php endif; ?>
            <?php if ($cache !== null): ?>
                <?= $lookup_action('clear_cache', AIPDB_CON_BUTTON_CLEAR_CACHE) ?>
            <?php endif; ?>
            <?= $lookup_action('whitelist_add', AIPDB_CON_BUTTON_WHITELIST) ?>
            <?= $lookup_action('blacklist_add', AIPDB_CON_BUTTON_BLACKLIST) ?>
        </div>
    </div>
<?php endif; ?>
