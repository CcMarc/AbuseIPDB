<?php
 /**
 * Module: AbuseIPDB
 *
 * @requires    Zen Cart 2.1.0 or later, PHP 7.4+ (recommended: PHP 8.x)
 * @author      Marcopolo
 * @copyright   2023-2025
 * @license     GNU General Public License (GPL) - https://www.zen-cart.com/license/2_0.txt
 * @version     4.0.19
 * @updated     12-24-2026
 * @github      https://github.com/CcMarc/AbuseIPDB
 */

if (!defined('IS_ADMIN_FLAG')) {
    die('Illegal Access');
}

if (!zen_is_superuser() && !check_page(FILENAME_ORDERS, '')) return;

// to disable this module for everyone, uncomment the following "return" statement so the rest of this file is ignored
// return;

?>
<?php if (defined('ABUSEIPDB_ENABLED') && ABUSEIPDB_ENABLED == 'true' && defined('ABUSEIPDB_WIDGET_ENABLED') && ABUSEIPDB_WIDGET_ENABLED == 'true') { ?>
  <div class="card mb-3 shadow-lg" style="background-color: #f5f5f5; border: none;">
    <div class="card-header" style="background-color: #212529;">
      <div class="panel-heading header">
        <i class="fa fa-shield-alt"></i> <?php
          // Session rate limiting being on, or IPs still blocked in .htaccess, decides the layout
          $session_rate_limit_enabled = defined('ABUSEIPDB_SESSION_RATE_LIMIT_ENABLED') && ABUSEIPDB_SESSION_RATE_LIMIT_ENABLED === 'true';
          $blocked_ip_count = (int)$db->Execute("SELECT COUNT(*) AS total FROM " . TABLE_ABUSEIPDB_HTACCESS_BLOCKS)->fields['total'];
          $has_active_blocks = $blocked_ip_count > 0;

          // Use BOX_ABUSEIPDB_HEADER2 if session rate limiting is enabled or IPs are in .htaccess, otherwise BOX_ABUSEIPDB_HEADER
          echo ($session_rate_limit_enabled || $has_active_blocks) ? BOX_ABUSEIPDB_HEADER2 : BOX_ABUSEIPDB_HEADER;
        ?>
      </div>
    </div>
    <div class="card-body clearfix">
      <?php
      // If ABUSEIPDB_USERID is empty and session rate limiting is disabled with no .htaccess blocks, show instructional message
      if (!zen_not_null(ABUSEIPDB_USERID) && !$session_rate_limit_enabled && !$has_active_blocks) {
      ?>
        <div class="row">
          <div class="col-12 text-center">
            <p class="text-muted"><?php echo AIPDB_WIDGET_SETUP; ?></p>
          </div>
        </div>
      <?php
      // If ABUSEIPDB_USERID is not empty and session rate limiting is disabled with no .htaccess blocks, show contributor badge only
      } elseif (zen_not_null(ABUSEIPDB_USERID) && !$session_rate_limit_enabled && !$has_active_blocks) {
      ?>
        <!-- Original layout: Contributor badge only -->
        <div class="panel-body" style="text-align: center;">
          <a href="https://www.abuseipdb.com/user/<?php echo ABUSEIPDB_USERID; ?>" target="_blank" title="<?php echo htmlspecialchars(AIPDB_WIDGET_BADGE_TITLE, ENT_QUOTES, 'UTF-8'); ?>">
            <img src="https://www.abuseipdb.com/contributor/<?php echo ABUSEIPDB_USERID; ?>.svg" alt="<?php echo htmlspecialchars(AIPDB_WIDGET_BADGE_ALT, ENT_QUOTES, 'UTF-8'); ?>" style="width: 401px; max-width: 100%; box-shadow: 2px 2px 1px 1px rgba(0, 0, 0, .2);">
          </a>
        </div>
      <?php
      // Otherwise, show session logic (Blocked IPs and recent blocks), with contributor badge if ABUSEIPDB_USERID is not empty
      } else {
        // The five most recent session blocks, from the module's own log
        require_once dirname(__DIR__, 4) . '/catalog/includes/functions/abuseipdb_htaccess_blocks.php';
        $log_file_path = abuseipdb_log_dir() . 'abuseipdb_session_blocks.log';
        $recent_blocks = [];
        if (is_file($log_file_path)) {
          foreach (array_slice(array_reverse((array)file($log_file_path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES)), 0, 5) as $line) {
            if (preg_match('/^(\S+\s+\S+)\s+-\s+IP\s+(\S+)/', $line, $matches)) {
              $recent_blocks[] = ['timestamp' => $matches[1], 'ip' => $matches[2]];
            }
          }
        }
      ?>
        <!-- Blocked IPs Count -->
        <div class="row">
          <div class="col-12 text-center" style="background: #555;">
            <img src="https://img.shields.io/badge/<?php echo rawurlencode(str_replace(['-', '_'], ['--', '__'], AIPDB_WIDGET_BLOCKED_LABEL)); ?>-<?php echo $blocked_ip_count; ?>-darkred?style=flat-square&color=red&scale=2" alt="<?php echo htmlspecialchars(AIPDB_WIDGET_BLOCKED_LABEL, ENT_QUOTES, 'UTF-8'); ?>" style="height:35px;max-width: 100%;">
          </div>
        </div>

        <!-- Recent Session Blocks -->
        <div class="row">
          <div class="col-12" style="border: 1px solid #ddd;border-radius: 4px;border-collapse: collapse;padding: 0 7px;">
            <h5 class="card-title"><?php echo AIPDB_WIDGET_RECENT; ?></h5>
            <?php if (empty($recent_blocks)) { ?>
              <p class="text-muted"><?php echo AIPDB_WIDGET_RECENT_NONE; ?></p>
            <?php } else { ?>
              <ul class="list-unstyled">
                <?php foreach ($recent_blocks as $block) { ?>
                  <li style="margin-bottom: 8px;"><?php echo htmlspecialchars($block['timestamp']) . ' - ' . htmlspecialchars($block['ip']); ?></li>
                <?php } ?>
              </ul>
            <?php } ?>
          </div>
        </div>

        <?php if (zen_not_null(ABUSEIPDB_USERID)) { ?>
          <!-- Contributor Badge (for new layout) -->
          <div class="text-center" style="border: 1px solid #ddd; border-radius: 4px; box-shadow: 1px 1px 2px rgba(0,0,0,0.1);">
            <a href="https://www.abuseipdb.com/user/<?php echo ABUSEIPDB_USERID; ?>" target="_blank" title="<?php echo htmlspecialchars(AIPDB_WIDGET_BADGE_TITLE, ENT_QUOTES, 'UTF-8'); ?>">
              <img src="https://www.abuseipdb.com/contributor/<?php echo ABUSEIPDB_USERID; ?>.svg" alt="<?php echo htmlspecialchars(AIPDB_WIDGET_BADGE_ALT, ENT_QUOTES, 'UTF-8'); ?>" style="width: 401px; max-width: 100%;">
            </a>
          </div>
        <?php } ?>
      <?php } ?>
    </div>
  </div>
<?php } ?>
