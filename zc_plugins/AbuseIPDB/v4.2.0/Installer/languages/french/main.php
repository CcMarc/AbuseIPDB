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

define('AIPDB_INSTALL_ZC_VERSION', 'AbuseIPDB nécessite Zen Cart 2.1.0 ou une version ultérieure. La version 2.2.2 ou une version ultérieure est recommandée.');
define('AIPDB_INSTALL_HTACCESS_LEFT', 'Les blocages AbuseIPDB figurent toujours dans le fichier .htaccess, car celui-ci n’est pas accessible en écriture ou l’écriture y est désactivée. Ces adresses IP restent bloquées tant que vous n’avez pas supprimé les lignes allant de « # AbuseIPDB Session Blocks Start » à « # AbuseIPDB Session Blocks End ». Supprimez aussi le bloc &lt;RequireAll&gt; qui les entoure, sauf si vous l’avez ajouté vous-même.');
define('AIPDB_INSTALL_HTACCESS_RULES_OFF', 'Des règles d’accès de votre boutique, par exemple un mot de passe ou la protection du dossier includes, sont désactivées : le bloc &lt;RequireAll&gt; des lignes %s de .htaccess laisse entrer tout le monde. Copiez vos règles dans ce bloc &lt;RequireAll&gt;, ou supprimez-le si vous n’avez pas besoin de son contenu. Vérifiez ensuite dans une fenêtre de navigation privée que vos règles fonctionnent.');
