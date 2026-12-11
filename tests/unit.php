<?php
/** Dependency-free checks of the input rules and the rate limit: php tests/unit.php */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

define( 'ABSPATH', __DIR__ );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'DAY_IN_SECONDS', 86400 );

// Minimal WordPress stand-ins.
function add_action() {}
function add_filter() {}
function add_shortcode() {}
function get_option( $key, $default = false ) { return $default; }
function register_deactivation_hook() {}
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function sanitize_email( $value ) { return trim( (string) $value ); }
function is_email( $value ) { return (bool) filter_var( $value, FILTER_VALIDATE_EMAIL ); }
$transients = array();
function get_transient( $key ) { global $transients; return $transients[ $key ] ?? false; }
function set_transient( $key, $value ) { global $transients; $transients[ $key ] = $value; }

require dirname( __DIR__ ) . '/event-registration.php';

$failed = 0;
function check( $label, $ok ) {
	global $failed;
	$failed += $ok ? 0 : 1;
	echo ( $ok ? 'OK   ' : 'FAIL ' ) . $label . PHP_EOL;
}
function errors( array $change ) {
	$valid = array( 'ser_name' => 'Ana María O\'Neil', 'ser_email' => 'ana@example.com', 'ser_phone' => '+57 300 000 0000' );
	return array_keys( ser_validate( array_merge( $valid, $change ) )[1] );
}

check( 'valid input', array() === errors( array() ) );
check( 'link in the name', array( 'name' ) === errors( array( 'ser_name' => 'Win at evil.com' ) ) );
check( 'digits and symbols in the name', array( 'name' ) === errors( array( 'ser_name' => '=SUM(1)' ) ) );
check( 'array instead of text', in_array( 'name', errors( array( 'ser_name' => '' ) ), true ) );
check( 'bad email', array( 'email' ) === errors( array( 'ser_email' => 'nope' ) ) );
check( 'bad phone', array( 'phone' ) === errors( array( 'ser_phone' => 'call me' ) ) );
check( 'spreadsheet formula is neutralized', "'=1+1" === ser_csv_cell( '=1+1' ) );
check( 'plain cell is untouched', 'Ana' === ser_csv_cell( 'Ana' ) );
check( 'limit allows two', ser_within_limit( 'k', 2 ) && ser_within_limit( 'k', 2 ) );
check( 'limit blocks the third', ! ser_within_limit( 'k', 2 ) );

exit( $failed ? 1 : 0 );
