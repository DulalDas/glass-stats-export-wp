<?php
/**
 * Plugin Name:       Glass Stats Export
 * Plugin URI:        https://www.facebook.com/share/1CJkZsQtna/
 * Description:       Small, privacy-first visitor stats with no cookies and no IP storage. Export any range as CSV or JSON, and share a read-only report link. Created by Dulal Das.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Dulal Das
 * Author URI:        https://www.facebook.com/share/1CJkZsQtna/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       glass-stats-export
 *
 * @package GlassStatsExport
 */

defined( 'ABSPATH' ) || exit;

define( 'GSE_VERSION', '1.0.0' );
define( 'GSE_FILE', __FILE__ );
define( 'GSE_DIR', plugin_dir_path( __FILE__ ) );
define( 'GSE_URL', plugin_dir_url( __FILE__ ) );

require_once GSE_DIR . 'includes/class-gse-data.php';
require_once GSE_DIR . 'includes/class-gse-collect.php';
require_once GSE_DIR . 'includes/class-gse-admin.php';

register_activation_hook( __FILE__, array( 'GSE_Data', 'install' ) );
add_action( 'plugins_loaded', array( 'GSE_Data', 'maybe_upgrade' ) );
add_action( 'plugins_loaded', array( 'GSE_Collect', 'init' ) );
add_action( 'plugins_loaded', array( 'GSE_Admin', 'init' ) );
