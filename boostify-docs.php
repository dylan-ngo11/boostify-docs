<?php
/**
 * Plugin Name:       Boostify Docs
 * Plugin URI:        https://boostifythemes.com/documentation/
 * Description:       Documentation / knowledge base plugin for BoostifyThemes. Drop-in replacement for weDocs: same post type, same URLs, same front-end look, with a one-click migration tool.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            BoostifyThemes
 * Author URI:        https://boostifythemes.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       boostify-docs
 * Domain Path:       /languages
 */

defined( 'ABSPATH' ) || exit;

define( 'BDOCS_VERSION', '1.0.0' );
define( 'BDOCS_FILE', __FILE__ );
define( 'BDOCS_PATH', plugin_dir_path( __FILE__ ) );
define( 'BDOCS_URL', plugin_dir_url( __FILE__ ) );

/*
 * Data model (kept identical to weDocs so no content has to be copied):
 *  - post type  : docs      (hierarchical: Doc > Section > Article)
 *  - taxonomy   : doc_tag
 *  - ordering   : menu_order
 */
define( 'BDOCS_POST_TYPE', 'docs' );
define( 'BDOCS_TAXONOMY', 'doc_tag' );

require_once BDOCS_PATH . 'includes/functions.php';
require_once BDOCS_PATH . 'includes/class-post-types.php';
require_once BDOCS_PATH . 'includes/class-frontend.php';
require_once BDOCS_PATH . 'includes/class-ajax.php';
require_once BDOCS_PATH . 'includes/class-migrator.php';
require_once BDOCS_PATH . 'includes/class-templates.php';

if ( is_admin() ) {
	require_once BDOCS_PATH . 'includes/class-admin.php';
}

/**
 * Main plugin bootstrap.
 */
final class Boostify_Docs {

	/** @var Boostify_Docs */
	private static $instance;

	public static function instance() {
		if ( ! self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'plugins_loaded', array( $this, 'init' ) );
	}

	public function init() {
		load_plugin_textdomain( 'boostify-docs', false, dirname( plugin_basename( BDOCS_FILE ) ) . '/languages' );

		// Shortcodes and the migration tool work in every mode.
		new BDocs_Ajax();
		new BDocs_Migrator();
		new BDocs_Templates(); // Doc templates work with or without weDocs.

		if ( is_admin() ) {
			new BDocs_Admin();
		}

		/*
		 * While weDocs is still active it owns the "docs" post type, its templates
		 * and its [wedocs] shortcode. Boostify Docs stays in "standby" so the two
		 * plugins never fight; only the admin screens and [boostify_docs] load.
		 */
		if ( bdocs_legacy_active() ) {
			add_action( 'admin_notices', array( $this, 'standby_notice' ) );
			new BDocs_Frontend( true );
			return;
		}

		new BDocs_Post_Types();
		new BDocs_Frontend( false );
	}

	public function standby_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$url = admin_url( 'admin.php?page=bdocs-migrate' );
		printf(
			'<div class="notice notice-warning"><p><strong>Boostify Docs</strong>: %s <a href="%s">%s</a></p></div>',
			esc_html__( 'weDocs is still active, so Boostify Docs is running in standby mode. Run the migration, then deactivate weDocs to switch over.', 'boostify-docs' ),
			esc_url( $url ),
			esc_html__( 'Open migration tool', 'boostify-docs' )
		);
	}
}

/**
 * Activation: register the post type so the rewrite rules exist, then flush.
 */
function bdocs_activate() {
	require_once BDOCS_PATH . 'includes/functions.php';
	require_once BDOCS_PATH . 'includes/class-post-types.php';

	if ( ! bdocs_legacy_active() ) {
		BDocs_Post_Types::register();
	}

	if ( false === get_option( 'bdocs_settings', false ) ) {
		add_option( 'bdocs_settings', bdocs_default_settings() );
	}

	update_option( 'bdocs_version', BDOCS_VERSION );
	flush_rewrite_rules();
}
register_activation_hook( __FILE__, 'bdocs_activate' );

function bdocs_deactivate() {
	flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'bdocs_deactivate' );

/*
 * When weDocs gets deactivated after Boostify Docs is already running, the
 * rewrite rules must be rebuilt by us on the next request.
 */
add_action(
	'deactivated_plugin',
	function ( $plugin ) {
		if ( false !== strpos( $plugin, 'wedocs' ) ) {
			update_option( 'bdocs_flush_rewrite', 1 );
		}
	}
);

Boostify_Docs::instance();
