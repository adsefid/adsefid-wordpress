<?php
defined( 'WP_CLI' ) || exit;

// Some local DNS proxies resolve WordPress.org to reserved addresses.
// Trust only the official HTTPS endpoints for these WP-CLI downloads.
WP_CLI::add_hook( 'after_wp_load', static function () {
	add_filter( 'http_request_host_is_external', static function ( $external, $host, $url ) {
		return $external || ( str_starts_with( $url, 'https://' )
			&& in_array( $host, array( 'api.wordpress.org', 'downloads.wordpress.org' ), true ) );
	}, 10, 3 );

	// wp-env mounts plugin ZIPs under their filenames. WordPress.org expects the slug.
	add_filter( 'translations_api', static function ( $result, $type, $args ) {
		if ( false === $result && 'plugins' === $type && str_ends_with( $args['slug'], '.latest-stable' ) ) {
			$args['slug'] = basename( $args['slug'], '.latest-stable' );
			return translations_api( $type, $args );
		}
		return $result;
	}, 10, 3 );
} );
