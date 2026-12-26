<?php
/**
 * End-to-end smoke test against the fake gateway. Run inside wp-env:
 *   npm run smoke
 *
 * @package Adsefid
 */

// phpcs:ignoreFile

if ( ! defined( 'ADSEFID_FAKE_GATEWAY' ) || true !== ADSEFID_FAKE_GATEWAY ) {
	exit( "Refusing to run destructive smoke test: ADSEFID_FAKE_GATEWAY must be defined as true.\n" );
}
if ( defined( 'WP_ENVIRONMENT_TYPE' ) && 'production' === WP_ENVIRONMENT_TYPE ) {
	exit( "Refusing to run smoke test in production.\n" );
}

$failures = 0;
$check    = static function ( string $name, bool $ok, string $detail = '' ) use ( &$failures ): void {
	if ( ! $ok ) {
		++$failures;
	}
	printf( "%s  %s%s\n", $ok ? 'PASS' : 'FAIL', $name, $ok || '' === $detail ? '' : "  ($detail)" );
};
$rest     = static function ( string $method, string $route, array $body = array(), array $query = array() ): array {
	$request = new WP_REST_Request( $method, '/adsefid/v1' . $route );
	$request->set_query_params( $query );
	if ( $body ) {
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( (string) wp_json_encode( $body ) );
	}
	$response = rest_do_request( $request );
	return array( 'status' => $response->get_status(), 'data' => $response->get_data() );
};
$run_queue = static function (): void {
	ActionScheduler::runner()->run();
};

global $wpdb;
$wpdb->query( "TRUNCATE {$wpdb->prefix}adsefid_messages" );
$wpdb->query( "TRUNCATE {$wpdb->prefix}adsefid_otp" );
wp_set_current_user( 1 );

// Account. (Settings were saved by setup.php in a previous process so modules register on boot.)
$account = $rest( 'GET', '/account' );
$check( 'account loads from fake gateway', 200 === $account['status'] && 1000.0 === (float) $account['data']['credit'] );

// API base URL: default collapses to empty, other URLs persist, bad schemes are dropped.
$url = $rest( 'POST', '/settings', array( 'api_base_url' => 'https://api.adsefid.com/' ) );
$check( 'default api url is stored as empty', '' === $url['data']['api_base_url'] );
$url = $rest( 'POST', '/settings', array( 'api_base_url' => 'https://staging.example.com/' ) );
$check( 'custom api url is saved without trailing slash', 'https://staging.example.com' === $url['data']['api_base_url'] );
$url = $rest( 'POST', '/settings', array( 'api_base_url' => 'javascript:alert(1)' ) );
$check( 'non-https api url is rejected', 400 === $url['status'] );
$url = $rest( 'POST', '/settings', array( 'api_base_url' => 'https://staging.example.com?foo=bar' ) );
$check( 'query string api url is rejected', 400 === $url['status'] );
$rest( 'POST', '/settings', array( 'api_base_url' => '' ) );

// Compose: normalises numbers, de-duplicates, queues.
$sent = $rest( 'POST', '/send', array( 'numbers' => '09120000000, +989120000000 ۰۹۱۲۰۰۰۰۰۰۱ nonsense', 'config' => array( 'channel' => 'sms', 'sender' => '983000:2', 'body' => 'hello' ) ) );
$check( 'compose queues 2 unique valid numbers', 2 === ( $sent['data']['queued'] ?? 0 ), wp_json_encode( $sent['data'] ) );
$invalid = $rest( 'POST', '/send', array( 'numbers' => 'abc', 'config' => array( 'sender' => 'x', 'body' => 'y' ) ) );
$check( 'compose rejects no valid numbers', 400 === $invalid['status'] );

$run_queue();
$list = $rest( 'GET', '/messages' )['data'];
$check( 'queued messages were sent', 2 === $list['total'] && 'sent' === $list['items'][0]['status_group'], wp_json_encode( $list['items'][0] ?? null ) );

$filtered = $rest( 'GET', '/messages', array(), array( 'channel' => 'sms', 'module' => 'compose', 'search' => '۰۹۱۲۰۰۰۰۰۰۱' ) )['data'];
$check( 'message filters match one Persian mobile number', 1 === ( $filtered['total'] ?? 0 ) && 1 === count( $filtered['items'] ) );

// Polling marks delivered.
do_action( 'adsefid_poll' );
$list = $rest( 'GET', '/messages', array() )['data'];
$check( 'poll marks messages delivered', 'delivered' === $list['items'][0]['status_group'], wp_json_encode( $list['items'][0] ?? null ) );
$stats = $rest( 'GET', '/stats', array(), array( 'days' => 7 ) )['data'];
$check( 'stats count deliveries', 2 === ( $stats['totals']['delivered'] ?? 0 ) && 100.0 === (float) $stats['totals']['delivery_rate'] );

// OTP.
$capturedOtp = '';
add_action(
	'adsefid_otp_issued',
	static function ( string $phone, string $code ) use ( &$capturedOtp ): void {
		$capturedOtp = $code;
	},
	10,
	2
);
$issue = $rest( 'POST', '/otp/request', array( 'phone' => '09125550000', 'purpose' => 'login' ) );
$check( 'otp request returns a token', 200 === $issue['status'] && ! empty( $issue['data']['token'] ), wp_json_encode( $issue['data'] ) );
$again = $rest( 'POST', '/otp/request', array( 'phone' => '09125550000', 'purpose' => 'login' ) );
$check( 'otp resend is rate limited', 429 === $again['status'] );
$otpLog = $wpdb->get_row( "SELECT preview, payload FROM {$wpdb->prefix}adsefid_messages WHERE module = 'otp' ORDER BY id DESC LIMIT 1" );
if ( $otpLog && '' !== $capturedOtp ) {
	$check( 'otp code is redacted from message log', ! str_contains( (string) $otpLog->preview, $capturedOtp ) && ! str_contains( (string) $otpLog->payload, $capturedOtp ) );
}
$wrong = $rest( 'POST', '/otp/verify', array( 'token' => $issue['data']['token'], 'code' => '000000', 'purpose' => 'login' ) );
$check( 'wrong code is rejected', 400 === $wrong['status'] );

// A verified user can log in with the code (no existing account: still rejected, no enumeration).
if ( '' !== $capturedOtp ) {
	$noUser = $rest( 'POST', '/otp/verify', array( 'token' => $issue['data']['token'], 'code' => $capturedOtp, 'purpose' => 'login' ) );
	$check( 'unknown number cannot log in', 400 === $noUser['status'] );
}

update_user_meta( 1, 'adsefid_mobile', '989125550001' );
update_user_meta( 1, 'adsefid_mobile_verified_at', time() );
$wpdb->query( "TRUNCATE {$wpdb->prefix}adsefid_otp" );
$capturedOtp = '';
$issue2      = $rest( 'POST', '/otp/request', array( 'phone' => '09125550001', 'purpose' => 'login' ) );
$login       = $rest( 'POST', '/otp/verify', array( 'token' => $issue2['data']['token'], 'code' => $capturedOtp, 'purpose' => 'login' ) );
$check( 'verified user logs in with the code', 200 === $login['status'] && ! empty( $login['data']['redirect'] ), wp_json_encode( $login['data'] ) );
$replay = $rest( 'POST', '/otp/verify', array( 'token' => $issue2['data']['token'], 'code' => $capturedOtp, 'purpose' => 'login' ) );
$check( 'a code cannot be used twice', 400 === $replay['status'] );
wp_set_current_user( 1 );

// WooCommerce status message.
if ( class_exists( 'WC_Order' ) ) {
	$order = wc_create_order();
	$order->set_billing_phone( '09126660000' );
	$order->set_billing_first_name( 'Sara' );
	$order->save();
	$order->update_status( 'processing' );
	$run_queue();
	$row = $wpdb->get_row( "SELECT * FROM {$wpdb->prefix}adsefid_messages WHERE module = 'woocommerce' ORDER BY id DESC LIMIT 1" );
	$check( 'order status change sends a message', null !== $row && (int) $row->context_id === $order->get_id() && 'sent' === $row->status_group && str_contains( (string) $row->preview, wc_get_order_status_name( 'processing' ) ), wp_json_encode( $row ) );
	$expected_note = sprintf( _n( 'Adsefid: %d message queued.', 'Adsefid: %d messages queued.', 1, 'adsefid' ), 1 );
	$check( 'order note records it', (bool) array_filter( wc_get_order_notes( array( 'order_id' => $order->get_id() ) ), static fn ( $n ) => $n->content === $expected_note ) );
	$order->delete( true );
}

// Webhook rejects unsigned calls.
$webhook = $rest( 'POST', '/webhook', array( 'x' => 1 ) );
$check( 'unsigned webhook is rejected', 401 === $webhook['status'] );

echo $failures ? "\n{$failures} check(s) failed.\n" : "\nAll checks passed.\n";
exit( $failures ? 1 : 0 );
