<?php
/**
 * Saves the settings the smoke test needs. Runs in its own process so modules register on boot.
 *
 * @package Adsefid
 */

// phpcs:ignoreFile

if ( ! defined( 'ADSEFID_FAKE_GATEWAY' ) || true !== ADSEFID_FAKE_GATEWAY ) {
	exit( "Refusing to modify settings: ADSEFID_FAKE_GATEWAY must be defined as true.\n" );
}
if ( defined( 'WP_ENVIRONMENT_TYPE' ) && 'production' === WP_ENVIRONMENT_TYPE ) {
	exit( "Refusing to run smoke setup in production.\n" );
}

wp_set_current_user( 1 );
$request = new WP_REST_Request( 'POST', '/adsefid/v1/settings' );
$request->set_header( 'content-type', 'application/json' );
$request->set_body( (string) wp_json_encode( array(
	'default_sms_sender' => '983000:2',
	'modules'            => array( 'otp' => true, 'woocommerce' => true, 'forms' => true ),
	'otp'                => array( 'login' => true, 'config' => array( 'enabled' => true, 'channel' => 'sms', 'sender' => '983000:2', 'body' => 'Your code {code}' ) ),
	'woocommerce'        => array( 'customer' => array( 'processing' => array( 'enabled' => true, 'channel' => 'sms', 'sender' => '983000:2', 'body' => 'Order {order_number} is {order_status}' ) ) ),
) ) );
$status = rest_do_request( $request )->get_status();
echo 200 === $status ? "Settings ready.\n" : "Could not save settings ({$status}).\n";
