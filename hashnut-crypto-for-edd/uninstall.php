<?php
/**
 * Uninstall: remove this plugin's own settings. Orders, donations and their notes are kept.
 *
 * @package HashNut_Crypto_For_EDD
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// Settings live in the platform's own settings array: remove only this plugin's keys (hashnut_*).
$hashnut_s = get_option( 'edd_settings' );
if ( is_array( $hashnut_s ) ) {
	foreach ( array_keys( $hashnut_s ) as $hashnut_k ) {
		if ( 0 === strpos( (string) $hashnut_k, 'hashnut_' ) ) {
			unset( $hashnut_s[ $hashnut_k ] );
		}
	}
	update_option( 'edd_settings', $hashnut_s );
}
delete_transient( 'hashnut_wpc1_rate_ngn' );
delete_option( 'hnedd_checked_in' );
