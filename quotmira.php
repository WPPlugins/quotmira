<?php
/**
 * Plugin Name:       Quotmira Quote & Price Calculator
 * Description:       A block-native quote and price calculator with a live total, real arithmetic and RTL support.
 * Version:           0.4.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Haitham Hesham
 * Author URI:        https://profiles.wordpress.org/haitham196/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       quotmira
 * Domain Path:       /languages
 *
 * @package Quotmira
 */

defined( 'ABSPATH' ) || exit;

define( 'QUOTMIRA_QC_VERSION', '0.4.0' );
define( 'QUOTMIRA_QC_FILE', __FILE__ );
define( 'QUOTMIRA_QC_DIR', plugin_dir_path( __FILE__ ) );
define( 'QUOTMIRA_QC_URL', plugin_dir_url( __FILE__ ) );

require_once QUOTMIRA_QC_DIR . 'includes/class-quotmira-qc-formula.php';
require_once QUOTMIRA_QC_DIR . 'includes/class-quotmira-qc-fields.php';
require_once QUOTMIRA_QC_DIR . 'includes/class-quotmira-qc-format.php';
require_once QUOTMIRA_QC_DIR . 'includes/class-quotmira-qc-plugin.php';

Quotmira_QC_Plugin::init();
