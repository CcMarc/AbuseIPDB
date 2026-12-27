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

define('AIPDB_INSTALL_ZC_VERSION', 'AbuseIPDB needs Zen Cart 2.1.0 or later. Version 2.2.2 or later is recommended.');
define('AIPDB_INSTALL_HTACCESS_LEFT', 'The AbuseIPDB blocks are still in .htaccess, because the file is not writable or writing to it is switched off. Those IPs stay blocked until you delete the lines from "# AbuseIPDB Session Blocks Start" to "# AbuseIPDB Session Blocks End". Also delete the &lt;RequireAll&gt; around them, unless you added it yourself.');
define('AIPDB_INSTALL_HTACCESS_RULES_OFF', 'Access rules of your store, such as a password or the protection of the includes folder, are switched off: the &lt;RequireAll&gt; in lines %s of .htaccess lets everyone in. Copy your rules into that &lt;RequireAll&gt;, or delete it if you do not need what is in it. Then check in a private browser window that your rules work.');
