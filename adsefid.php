<?php
/**
 * Plugin Name:       Adsefid: SMS & Messenger
 * Plugin URI:        https://github.com/adsefid/adsefid-wordpress
 * Description:       Send login codes, WooCommerce order updates and form alerts by SMS or through messengers. Track delivery in WordPress.
 * Version:           0.1.0
 * Requires at least: 6.9
 * Requires PHP:      8.2
 * Author:            Adsefid
 * Author URI:        https://adsefid.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       adsefid
 * Domain Path:       /languages
 *
 * @package Adsefid
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

const ADSEFID_VERSION = '0.1.0';
const ADSEFID_FILE    = __FILE__;
const ADSEFID_DIR     = __DIR__;

if ( version_compare( PHP_VERSION, '8.2', '<' ) || version_compare( $GLOBALS['wp_version'], '6.9', '<' ) ) {
	add_action(
		'admin_notices',
		static function (): void {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html__( 'Adsefid requires PHP 8.2 or later and WordPress 6.9 or later.', 'adsefid' )
			);
		}
	);
	return;
}

require_once __DIR__ . '/vendor/autoload.php';

// Action Scheduler registers itself at plugins_loaded priority 0.
$adsefid_as = __DIR__ . '/vendor/woocommerce/action-scheduler/action-scheduler.php';
if ( is_readable( $adsefid_as ) ) {
	require_once $adsefid_as;
}

register_activation_hook( __FILE__, array( \Adsefid\WP\Core\Database\Schema::class, 'install' ) );
register_deactivation_hook( __FILE__, array( \Adsefid\WP\Plugin::class, 'deactivate' ) );

add_action( 'plugins_loaded', array( \Adsefid\WP\Plugin::class, 'boot' ) );
