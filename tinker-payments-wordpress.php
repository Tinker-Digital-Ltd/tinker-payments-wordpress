<?php
/**
 * Plugin Name: Tinker Payments for WordPress
 * Plugin URI:  https://tinkerpayments.com/
 * Description: Accept payments via Tinker Payments with a shortcode, payment records and webhooks.
 * Version:     0.1.0
 * Author:      Tinker
 * Author URI:  https://tinkerpayments.com/
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: tinker-payments-wordpress
 * Domain Path: /languages
 * Requires PHP: 8.2
 *
 * @package TinkerPaymentsWordPress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'TINKER_WP_VERSION', '0.1.0' );
define( 'TINKER_WP_PLUGIN_PATH', plugin_dir_path( __FILE__ ) );

$tinker_wp_autoload = TINKER_WP_PLUGIN_PATH . 'vendor/autoload.php';
if ( file_exists( $tinker_wp_autoload ) ) {
	require_once $tinker_wp_autoload;
}

require_once TINKER_WP_PLUGIN_PATH . 'includes/class-tinker-wp-logger.php';
require_once TINKER_WP_PLUGIN_PATH . 'includes/class-tinker-wp-client.php';
require_once TINKER_WP_PLUGIN_PATH . 'includes/class-tinker-settings.php';
require_once TINKER_WP_PLUGIN_PATH . 'includes/class-tinker-payment-post-type.php';
require_once TINKER_WP_PLUGIN_PATH . 'includes/class-tinker-wp-webhook-controller.php';
require_once TINKER_WP_PLUGIN_PATH . 'includes/class-tinker-shortcode.php';

/**
 * Admin warning if the SDK is missing.
 */
function tinker_wp_warn_sdk_missing() {
	echo '<div class="notice notice-error"><p>';
	echo esc_html__( 'Tinker Payments SDK is missing. Run composer install in the plugin directory.', 'tinker-payments-wordpress' );
	echo '</p></div>';
}

/**
 * Bootstrap the plugin.
 */
function tinker_wp_bootstrap() {
	if ( is_admin() && ! class_exists( '\\Tinker\\TinkerPayments' ) ) {
		add_action( 'admin_notices', 'tinker_wp_warn_sdk_missing' );
	}

	( new Tinker_Settings() )->init();
	( new Tinker_Payment_Post_Type() )->init();
	( new Tinker_WP_Webhook_Controller() )->init();
	( new Tinker_Shortcode() )->init();
}
add_action( 'plugins_loaded', 'tinker_wp_bootstrap' );
