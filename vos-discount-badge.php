<?php
/**
 * Plugin Name: VOS Discount Badge
 * Description: Shows a discount percentage badge on WooCommerce product images, with temporary ribbons and click analytics.
 * Version: 1.0.0
 * Author: SQR
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * Text Domain: vos-discount-badge
 * Domain Path: /languages
 */

defined( 'ABSPATH' ) || exit;

define( 'VOS_DB_VERSION', '1.0.0' );
define( 'VOS_DB_FILE', __FILE__ );
define( 'VOS_DB_DIR', plugin_dir_path( __FILE__ ) );
define( 'VOS_DB_URL', plugin_dir_url( __FILE__ ) );

require_once VOS_DB_DIR . 'includes/class-calculator.php';
require_once VOS_DB_DIR . 'includes/class-settings.php';
require_once VOS_DB_DIR . 'includes/class-renderer.php';
require_once VOS_DB_DIR . 'includes/class-campaigns.php';
require_once VOS_DB_DIR . 'includes/class-stats.php';
require_once VOS_DB_DIR . 'includes/class-stats-page.php';

// Translations: loaded on init (priority 1), before registering anything that uses translated strings.
add_action(
	'init',
	function () {
		load_plugin_textdomain( 'vos-discount-badge', false, dirname( plugin_basename( VOS_DB_FILE ) ) . '/languages' );
	},
	1
);

/**
 * Asset version based on filemtime(), to avoid stale browser caches.
 */
function vos_db_asset_version( $relative_path ) {
	$file = VOS_DB_DIR . ltrim( $relative_path, '/' );
	return file_exists( $file ) ? (string) filemtime( $file ) : VOS_DB_VERSION;
}

// Declared WooCommerce compatibility: the plugin does not touch orders and works with blocks.
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', VOS_DB_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', VOS_DB_FILE, true );
		}
	}
);

// Analytics table created on activation; the cleanup cron is removed on deactivation.
register_activation_hook( __FILE__, array( 'VOS_DB_Stats', 'install' ) );
register_deactivation_hook(
	__FILE__,
	function () {
		wp_clear_scheduled_hook( VOS_DB_Stats::CRON_HOOK );
	}
);

add_action(
	'plugins_loaded',
	function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				function () {
					echo '<div class="notice notice-error"><p>' . esc_html__( 'VOS Discount Badge requires WooCommerce to be active.', 'vos-discount-badge' ) . '</p></div>';
				}
			);
			return;
		}

		VOS_DB_Settings::init();
		VOS_DB_Renderer::init();
		VOS_DB_Campaigns::init();
		VOS_DB_Stats::init();
		VOS_DB_Stats_Page::init();
	}
);
