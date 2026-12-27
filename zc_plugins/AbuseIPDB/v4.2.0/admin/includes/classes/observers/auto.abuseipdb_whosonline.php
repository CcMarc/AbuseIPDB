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

class zcObserverAbuseIPDBWhosOnline extends base
{
    /**
     * Set of IP addresses already rendered by the observer in this request.
     * The legacy getAbuseIPDBBlockStatus() checks this set and returns an
     * empty <td> for IPs already rendered inline — so admins with custom
     * whos_online.php that still call the legacy function don't see double
     * badges. Once they remove the legacy call, this check becomes a no-op.
     *
     * @var array<string,bool>  keyed by IP address
     */
    public static array $renderedIps = [];

    /**
     * Tracks whether the shield-legend has been emitted in the current
     * request. The legend is injected once, on the first row's render, as
     * a tiny inline <script> that finds #wo-legend (Zen Cart's default
     * page-level legend container) and appends the AbuseIPDB shield
     * reference to it.
     */
    private static bool $legendInjected = false;

    public function __construct()
    {
        if (defined('ABUSEIPDB_ENABLED') && ABUSEIPDB_ENABLED === 'true') {
            $this->attach($this, ['ADMIN_WHOSONLINE_IP_LINKS']);
        }
    }

    /**
     * Notifier handler.
     *
     * Parameters from the notifier call site (admin/whos_online.php):
     *   $eventID                    -- 'ADMIN_WHOSONLINE_IP_LINKS'
     *   $item                       -- whos_online row data (read-only)
     *   $additional_ipaddress_links -- BY REFERENCE; we append to this
     *   $whois_url                  -- the whois URL for the row (read-only)
     */
    public function update(&$class, $eventID, $item, &$additional_ipaddress_links, $whois_url = null)
    {
        if ($eventID !== 'ADMIN_WHOSONLINE_IP_LINKS') {
            return;
        }
        $ip = (string)($item['ip_address'] ?? '');
        if ($ip === '') {
            return;
        }
        try {
            // First-row only: emit the shield legend as an inline <script>
            // that will append to #wo-legend after this row renders. Cheap,
            // self-contained, no separate notifier needed.
            if (!self::$legendInjected) {
                $additional_ipaddress_links .= $this->renderLegendInjector();
                self::$legendInjected = true;
            }
            $additional_ipaddress_links .= $this->renderInline($item);
            self::$renderedIps[$ip] = true;
        } catch (Throwable $e) {
            // Fail soft — Who's Online is diagnostic UI, not security-critical.
            error_log('zcObserverAbuseIPDBWhosOnline: ' . $e->getMessage());
        }
    }

    /**
     * Build a one-shot <script> tag that appends the shield legend to
     * #wo-legend (the standard Zen Cart admin Who's Online legend container).
     *
     * Why this approach:
     *   - Stock whos_online.php exposes only one notifier (ADMIN_WHOSONLINE_IP_LINKS).
     *     There is no header/legend notifier, so we cannot append to the
     *     legend area via PHP alone.
     *   - The page already places its own legend (Active cart / Inactive
     *     cart / etc.) inside <div id="wo-legend">. We piggy-back on that
     *     container and add the shield row beneath it.
     *   - Emitting a one-line script that runs once is far less invasive
     *     than adding a separate body-end notifier (which doesn't exist
     *     in stock) or telling admins to edit whos_online.php.
     */
    private function renderLegendInjector(): string
    {
        global $db;
        if (!defined('ABUSEIPDB_ENABLED') || ABUSEIPDB_ENABLED !== 'true') {
            return '';
        }

        $list_enabled = (defined('ABUSEIPDB_LIST_ENABLED')
            && ABUSEIPDB_LIST_ENABLED === 'true');
        $blacklist_enabled = (defined('ABUSEIPDB_BLACKLIST_ENABLE')
            && ABUSEIPDB_BLACKLIST_ENABLE === 'true');
        $has_blocked_countries = (defined('ABUSEIPDB_BLOCKED_COUNTRIES')
            && trim((string)ABUSEIPDB_BLOCKED_COUNTRIES) !== '');
        $country_flood_enabled = (defined('ABUSEIPDB_FLOOD_COUNTRY_ENABLED')
            && ABUSEIPDB_FLOOD_COUNTRY_ENABLED === 'true');
        $foreign_flood_enabled = (defined('ABUSEIPDB_FOREIGN_FLOOD_ENABLED')
            && ABUSEIPDB_FOREIGN_FLOOD_ENABLED === 'true');
        $two_or_three_octet_enabled = (
            (defined('ABUSEIPDB_FLOOD_2OCTET_ENABLED') && ABUSEIPDB_FLOOD_2OCTET_ENABLED === 'true')
            || (defined('ABUSEIPDB_FLOOD_3OCTET_ENABLED') && ABUSEIPDB_FLOOD_3OCTET_ENABLED === 'true')
        );

        $pill = 'color:white;padding:3px 8px;border-radius:5px;margin-left:5px;';

        $parts = [];
        $parts[] = '<span style="' . $pill . 'background:red;" title="' . AIPDB_WHO_TITLE_SB . '"><i class="fas fa-shield-alt"></i></span> ' . AIPDB_WHO_LEGEND_SB;
        if ($list_enabled) {
            $parts[] = '<span style="' . $pill . 'background:black;" title="' . AIPDB_WHO_TITLE_AL . '"><i class="fas fa-shield-alt"></i></span> ' . AIPDB_WHO_LEGEND_AL;
        }
        if ($blacklist_enabled) {
            $parts[] = '<span style="' . $pill . 'background:purple;" title="' . AIPDB_WHO_TITLE_IB . '"><i class="fas fa-shield-alt"></i></span> ' . AIPDB_WHO_LEGEND_IB;
        }
        if ($has_blocked_countries) {
            $parts[] = '<span style="' . $pill . 'background:blue;" title="' . AIPDB_WHO_TITLE_MC . '"><i class="fas fa-shield-alt"></i></span> ' . AIPDB_WHO_LEGEND_MC;
        }
        if ($country_flood_enabled) {
            $parts[] = '<span style="' . $pill . 'background:teal;" title="' . AIPDB_WHO_TITLE_CF . '"><i class="fas fa-shield-alt"></i></span> ' . AIPDB_WHO_LEGEND_CF;
        }
        if ($foreign_flood_enabled) {
            $parts[] = '<span style="' . $pill . 'background:brown;" title="' . AIPDB_WHO_TITLE_FF . '"><i class="fas fa-shield-alt"></i></span> ' . AIPDB_WHO_LEGEND_FF;
        }
        if ($two_or_three_octet_enabled) {
            $parts[] = '<span style="' . $pill . 'background:orange;" title="' . sprintf(AIPDB_WHO_TITLE_FLOOD, '2F,3F') . '"><i class="fas fa-shield-alt"></i></span> ' . AIPDB_WHO_LEGEND_FLOOD;
        }

        // Show the Deferred (DF) entry only when the deferral mechanism is
        // actually wired up: master toggle on AND a companion plugin has
        // registered AbuseIpdbDeferralHelper::getDeferralTableName().
        $deferral_active = (defined('ABUSEIPDB_EXTERNAL_TRIAGE_DEFER')
            && ABUSEIPDB_EXTERNAL_TRIAGE_DEFER === 'true'
            && class_exists('AbuseIpdbDeferralHelper')
            && method_exists('AbuseIpdbDeferralHelper', 'getDeferralTableName'));
        if ($deferral_active) {
            // Legend example shows the icon with a sample superscript so admins
            // recognize the "small number top-right" visual convention shared
            // with 2F/3F flood badges. The count in real badges is the IP's
            // total deferral count from the companion plugin's table.
            $parts[] = '<span style="' . $pill . 'background:#6b7280;" title="' . htmlspecialchars(AIPDB_WHO_TITLE_DEFERRED, ENT_QUOTES, 'UTF-8') . '"><i class="fas fa-handshake"></i><sup>n</sup></span> ' . AIPDB_WHO_LEGEND_DEFERRED;
        }

        // Build the legend HTML
        $legend_html = '<div style="margin-top:6px;font-size:12px;line-height:24px;">'
                     . '<strong>' . AIPDB_WHO_LEGEND . '</strong> '
                     . '<span style="white-space:nowrap;">' . implode('</span> <span style="white-space:nowrap;">', $parts) . '</span>'
                     . '</div>';

        // Inject as JSON-safe string — use json_encode to handle quoting
        $legend_js = json_encode($legend_html);

        // Script:
        //   - runs once, after row insertion
        //   - finds the existing #wo-legend container (present in both stock
        //     ZenCart 2.x and customized whos_online.php files)
        //   - appends the legend; if container missing, no-op
        //   - removes itself from the DOM so it doesn't clutter the inspector
        return "\n"
             . '<script id="abuseipdb-wo-legend-injector">'
             . '(function(){'
             . 'var el = document.getElementById("wo-legend");'
             . 'if (el && !document.getElementById("abuseipdb-legend-row")) {'
             . 'var d = document.createElement("div");'
             . 'd.id = "abuseipdb-legend-row";'
             . 'd.innerHTML = ' . $legend_js . ';'
             . 'el.appendChild(d.firstChild);'
             . '}'
             . 'var s = document.getElementById("abuseipdb-wo-legend-injector");'
             . 'if (s && s.parentNode) s.parentNode.removeChild(s);'
             . '})();'
             . '</script>';
    }

    /**
     * Render the "deferred" badge when a companion plugin has already
     * handled this IP. AbuseIPDB skips its cache/score display in this
     * case — the companion's badge tells WHO challenged it; this badge
     * tells "AbuseIPDB stood down, no API quota burned."
     *
     * Visual:
     *   - Gray pill (neutral — not threat, not safe)
     *   - fa-handshake icon (cooperation between plugins)
     *   - Tooltip: "Deferred to <source> (<decision>, <reason>)"
     *
     * @param array $deferral  output of abuseipdb_check_deferral_sources()
     */
    private function renderDeferredBadge(array $deferral): string
    {
        $source = (string)($deferral['source'] ?? 'unknown');
        $decision = (string)($deferral['decision'] ?? '');
        $reason = $deferral['reason'] ?? null;
        $age = (int)($deferral['age_seconds'] ?? 0);
        $count = (int)($deferral['defer_count'] ?? 0);

        // Format age nicely for the tooltip
        if ($age < 60) {
            $age_str = sprintf(AIPDB_WHO_AGE_SECONDS, $age);
        } elseif ($age < 3600) {
            $age_str = sprintf(AIPDB_WHO_AGE_MINUTES, (int)round($age / 60));
        } elseif ($age < 86400) {
            $age_str = sprintf(AIPDB_WHO_AGE_HOURS, (int)round($age / 3600));
        } else {
            $age_str = sprintf(AIPDB_WHO_AGE_DAYS, (int)round($age / 86400));
        }

        $tip_parts = [sprintf(AIPDB_WHO_TIP_DEFERRED_TO, $source)];
        if ($decision !== '') {
            $tip_parts[] = 'decision=' . $decision;
        }
        if ($reason !== null && $reason !== '') {
            $tip_parts[] = 'trigger=' . $reason;
        }
        if ($count > 0) {
            $tip_parts[] = 'count=' . $count;
        }
        $tip_parts[] = sprintf(AIPDB_WHO_TIP_LAST, $age_str);
        $tip_parts[] = AIPDB_WHO_TIP_NO_CALL;
        $tip = htmlspecialchars(implode(' | ', $tip_parts), ENT_QUOTES, 'UTF-8');

        $pill = 'color: white; padding: 5px 10px; border-radius: 5px; '
              . 'margin-left: 10px; background-color: #6b7280;';  // gray-500

        // Render as icon + corner-number superscript, matching the visual
        // language of the 2F/3F flood badges (e.g. shield with a small "2"
        // top-right corner). When count is zero (older companion schemas
        // without defer_count), show just the icon — no superscript.
        $superscript = ($count > 0) ? '<sup>' . $count . '</sup>' : '';

        return '<span style="' . $pill . '" title="' . $tip . '">'
             . '<i class="fas fa-handshake"></i>' . $superscript . '</span>';
    }

    /**
     * The score, the shields and the blacklist button shown after the IP
     * address, or the deferred badge when a companion plugin has this
     * visitor in hand and the cached score may be stale.
     */
    private function renderInline(array $item): string
    {
        $ip_address = (string)($item['ip_address'] ?? '');
        if ($ip_address === '') {
            return '';
        }

        require_once dirname(__DIR__, 4) . '/catalog/includes/functions/abuseipdb_deferral_check.php';
        $deferral = abuseipdb_check_deferral_sources($ip_address);
        if ($deferral !== null) {
            return $this->renderDeferredBadge($deferral);
        }

        return '<span style="margin-left: 10px;">' . abuseipdb_visitor_html($ip_address) . '</span>';
    }
}
