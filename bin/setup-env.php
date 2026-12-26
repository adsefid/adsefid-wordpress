<?php
// Run through wp eval-file on the development site only.
if ( ! defined( 'WP_CLI' ) || 'local' !== wp_get_environment_type() ) {
	exit( 1 );
}

$options = array(
	'timezone_string'                       => 'Asia/Tehran',
	'date_format'                           => 'j F Y',
	'time_format'                           => 'H:i',
	'start_of_week'                         => 6,
	'blog_public'                           => 0,
	'woocommerce_default_country'           => 'IR',
	'woocommerce_currency'                  => 'IRR',
	'woocommerce_currency_pos'              => 'right_space',
	'woocommerce_price_thousand_sep'        => ',',
	'woocommerce_price_decimal_sep'         => '.',
	'woocommerce_price_num_decimals'        => 0,
	'woocommerce_weight_unit'               => 'kg',
	'woocommerce_dimension_unit'            => 'cm',
);

foreach ( $options as $name => $value ) {
	update_option( $name, $value );
}

// Keep unrelated Parsi Date preferences, including existing admin customizations.
$calendar = get_option( WP_PARSI_KEY, array() );
$calendar['persian_date']     = true;
$calendar['months_name_type'] = 'persian';
$calendar['conv_dates']       = true;
update_option( WP_PARSI_KEY, $calendar );
