<?php
/**
 * Plugin Name:       Axolotl AI Act Image Labeling
 * Description:        Label AI-generated images for EU AI Act (Art. 50) transparency – as an on-screen overlay or burned into a copy of the file. Images are flagged with a checkbox in the Media Library (opt-in).
 * Plugin URI:        https://medienvirus.de/axolotl-ki-kennzeichnung-pro/
 * Version:           1.8.2
 * Requires at least: 5.8
 * Requires PHP:      7.2
 * Author:            medienvirus
 * Author URI:        https://medienvirus.de/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       axolotl-ai-act-image-labeling
 * Domain Path:       /languages
 *
 * Note: This plugin is a technical tool and does not constitute legal advice.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Direktaufruf verhindern.
}

define( 'MVAIK_VERSION', '1.8.2' );
define( 'MVAIK_FILE', __FILE__ );
define( 'MVAIK_DIR', plugin_dir_path( __FILE__ ) );
define( 'MVAIK_URL', plugin_dir_url( __FILE__ ) );
define( 'MVAIK_OPTION', 'mvaik_settings' );
define( 'MVAIK_GROUP', 'mvaik_group' );

require_once MVAIK_DIR . 'includes/helpers.php';
require_once MVAIK_DIR . 'includes/class-mvaik-renderer.php';
require_once MVAIK_DIR . 'includes/class-mvaik-media.php';
require_once MVAIK_DIR . 'includes/class-mvaik-display.php';
require_once MVAIK_DIR . 'includes/class-mvaik-elementor.php';
require_once MVAIK_DIR . 'includes/class-mvaik-settings.php';

// One menu entry "Axolotl" for all plugins of the suite.
require_once MVAIK_DIR . 'includes/class-mvaik-suite-menu.php';
MVAIK_Suite_Menu::add( 'mvaik-settings' );

/**
 * Übersetzungen anmelden.
 *
 * Seit WordPress 6.7 lädt load_plugin_textdomain() die Datei nicht mehr selbst,
 * sondern meldet nur den Pfad an; geladen wird beim ersten übersetzten Text.
 * Deshalb muss das früh geschehen – und der Kopf dieser Datei braucht
 * „Domain Path", sonst sucht WordPress im Wurzelordner des Plugins.
 */
function mvaik_load_textdomain() {
	load_plugin_textdomain(
		'axolotl-ai-act-image-labeling',
		false,
		dirname( plugin_basename( MVAIK_FILE ) ) . '/languages'
	);
}
add_action( 'init', 'mvaik_load_textdomain', 1 );

/**
 * Bootstrap.
 */
function mvaik_init() {
	MVAIK_Settings::instance();
	MVAIK_Media::instance();
	MVAIK_Display::instance();
	MVAIK_Elementor::instance();
}
add_action( 'plugins_loaded', 'mvaik_init' );

/**
 * Standard-Einstellungen bei Aktivierung anlegen.
 */
function mvaik_activate() {
	if ( false === get_option( MVAIK_OPTION ) ) {
		add_option( MVAIK_OPTION, mvaik_default_settings() );
	}
}
register_activation_hook( __FILE__, 'mvaik_activate' );

/**
 * Einstellungs-Link in der Plugin-Liste.
 */
function mvaik_action_links( $links ) {
	$url = admin_url( 'admin.php?page=mvaik-settings' );
	array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'axolotl-ai-act-image-labeling' ) . '</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'mvaik_action_links' );
