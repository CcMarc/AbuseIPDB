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

define('AIPDB_INSTALL_ZC_VERSION', 'AbuseIPDB needs Zen Cart 2.2.2 or later.');
define('AIPDB_INSTALL_HTACCESS_LEFT', 'The AbuseIPDB blocks are still in .htaccess, because the file is not writable or writing to it is switched off. Those IPs stay blocked until you delete the lines from "# AbuseIPDB Session Blocks Start" to "# AbuseIPDB Session Blocks End".');
