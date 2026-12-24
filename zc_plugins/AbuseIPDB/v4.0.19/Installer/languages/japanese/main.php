<?php
/**
 * Module: AbuseIPDB
 *
 * @requires    Zen Cart 2.2.2 or later, PHP 8.5.6+ recommended
 * @author      Marcopolo
 * @copyright   2023-2026
 * @license     GNU General Public License (GPL) - https://www.zen-cart.com/license/2_0.txt
 * @version     4.0.19
 * @updated     12-24-2026
 * @github      https://github.com/CcMarc/AbuseIPDB
 */

if (!defined('IS_ADMIN_FLAG')) {
    die('Illegal Access');
}

define('AIPDB_INSTALL_ZC_VERSION', 'AbuseIPDB には Zen Cart 2.2.2 以降が必要です。');
define('AIPDB_INSTALL_HTACCESS_LEFT', '.htaccess に書き込めない、または書き込みがオフになっているため、AbuseIPDB のブロックが .htaccess に残っています。「# AbuseIPDB Session Blocks Start」から「# AbuseIPDB Session Blocks End」までの行を削除するまで、これらの IP アドレスはブロックされたままです。');
