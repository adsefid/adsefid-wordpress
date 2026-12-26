<?php
declare(strict_types=1);

namespace Adsefid\WP\Core\Admin;

/**
 * Admin menu and the single React bundle that renders every screen.
 */
final class Admin {

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
	}

	public function menu(): void {
		$labels = array(
			'adsefid'           => __( 'Dashboard', 'adsefid' ),
			'adsefid-messages'  => __( 'Messages', 'adsefid' ),
			'adsefid-send'      => __( 'Send', 'adsefid' ),
			'adsefid-inbox'     => __( 'Inbox', 'adsefid' ),
			'adsefid-templates' => __( 'Templates', 'adsefid' ),
			'adsefid-settings'  => __( 'Settings', 'adsefid' ),
		);

		add_menu_page( __( 'Adsefid', 'adsefid' ), __( 'Adsefid', 'adsefid' ), 'manage_options', 'adsefid', array( $this, 'render' ), 'dashicons-email-alt', 58 );
		foreach ( $labels as $slug => $label ) {
			add_submenu_page( 'adsefid', $label, $label, 'manage_options', $slug, array( $this, 'render' ) );
		}
	}

	public function render(): void {
		echo '<div class="wrap"><div id="adsefid-root"></div></div>';
	}

	public function assets( string $hook ): void {
		if ( ! str_contains( $hook, 'adsefid' ) ) {
			return;
		}
		$asset_file = ADSEFID_DIR . '/build/index.asset.php';
		if ( ! is_readable( $asset_file ) ) {
			return;
		}
		$asset   = require $asset_file;
		$deps    = is_array( $asset['dependencies'] ?? null ) ? $asset['dependencies'] : array();
		$missing = array_values( array_filter( $deps, static fn ( string $handle ): bool => ! wp_script_is( $handle, 'registered' ) ) );

		if ( array() !== $missing ) {
			add_action(
				'admin_notices',
				static function () use ( $missing ): void {
					printf(
						'<div class="notice notice-error"><p>%s</p></div>',
						esc_html(
							sprintf(
								/* translators: %s: comma-separated script handles */
								__( 'The Adsefid admin page couldn’t load. These WordPress scripts are missing: %s', 'adsefid' ),
								implode( ', ', $missing )
							)
						)
					);
				}
			);
			return;
		}

		wp_enqueue_script( 'adsefid-admin', plugins_url( 'build/index.js', ADSEFID_FILE ), $deps, $asset['version'], true );
		wp_enqueue_style( 'adsefid-admin', plugins_url( 'build/style-index.css', ADSEFID_FILE ), array( 'wp-components' ), $asset['version'] );
		wp_style_add_data( 'adsefid-admin', 'rtl', 'replace' );
		wp_set_script_translations( 'adsefid-admin', 'adsefid', ADSEFID_DIR . '/languages' );
	}
}
