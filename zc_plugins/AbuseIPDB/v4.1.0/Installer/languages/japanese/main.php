<?php
/**
 * Module: AbuseIPDB
 *
 * @requires    Zen Cart 2.2.2 or later, PHP 8.5.6+ recommended
 * @author      Marcopolo
 * @copyright   2023-2026
 * @license     GNU General Public License (GPL) - https://www.zen-cart.com/license/2_0.txt
 * @version     4.1.0
 * @updated     12-24-2026
 * @github      https://github.com/CcMarc/AbuseIPDB
 */

if (!defined('IS_ADMIN_FLAG')) {
    die('Illegal Access');
}

define('AIPDB_INSTALL_ZC_VERSION', 'AbuseIPDB には Zen Cart 2.1.0 以降が必要です。2.2.2 以降を推奨します。');
define('AIPDB_INSTALL_HTACCESS_LEFT', '.htaccess に書き込めない、または書き込みがオフになっているため、AbuseIPDB のブロックが .htaccess に残っています。「# AbuseIPDB Session Blocks Start」から「# AbuseIPDB Session Blocks End」までの行を削除するまで、これらの IP アドレスはブロックされたままです。ご自身で追加したものでなければ、その行を囲む &lt;RequireAll&gt; も削除してください。');
define('AIPDB_INSTALL_HTACCESS_RULES_OFF', '.htaccess には、パスワードなど、ストア独自のアクセス規則がありますが、同じファイルの AbuseIPDB セクションがそれを無効にしています。ファイルに書き込めない、または書き込みがオフになっているため、アップグレードではこのセクションを削除できませんでした。「# AbuseIPDB Session Blocks Start」を含む &lt;RequireAll&gt; を削除してください。');
