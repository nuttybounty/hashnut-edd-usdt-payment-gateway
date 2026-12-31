<?php
/**
 * HashNut gateway for Easy Digital Downloads.
 *
 * Checkout: EDD records a pending order → HashNut order for the total in USD → buyer pays on the HashNut page →
 * HashNut webhook (signed) → the order is completed only when the HashNut order is paid and its id, amount and
 * EDD order id match what was stored. The buyer's return also checks HashNut directly (in case the webhook is late).
 *
 * @package HashNut_Crypto_For_EDD
 */

defined( 'ABSPATH' ) || exit;

/**
 * Gateway.
 */
class HNEDD_Gateway {

	const ID = 'hashnut';

	/**
	 * Hooks.
	 */
	public static function init() {
		if ( ! function_exists( 'edd_get_option' ) ) {
			return;
		}
		add_filter( 'edd_payment_gateways', array( __CLASS__, 'register' ) );
		add_action( 'edd_hashnut_cc_form', '__return_false' );
		add_filter( 'edd_settings_sections_gateways', array( __CLASS__, 'settings_section' ) );
		add_filter( 'edd_settings_gateways', array( __CLASS__, 'settings' ) );
		add_filter( 'edd_enabled_payment_gateways', array( __CLASS__, 'maybe_hide' ) );
		add_action( 'edd_gateway_hashnut', array( __CLASS__, 'process' ) );
		add_action( 'template_redirect', array( __CLASS__, 'on_return' ) );
		add_filter( 'edd_payment_confirm_hashnut', array( __CLASS__, 'confirm_content' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'update_option_edd_settings', array( __CLASS__, 'ping' ), 10, 2 );
		add_action( 'admin_init', array( __CLASS__, 'maybe_checkin' ) );
		HashNut_WPC1_Webhook::add_handler(
			'edd',
			static function () {
				return array(
					'sandbox'    => self::opt( 'sandbox_webhook_secret' ),
					'production' => self::opt( 'production_webhook_secret' ),
				);
			},
			array( __CLASS__, 'on_event' ),
			array( __CLASS__, 'log' )
		);
	}

	// ---------------------------------------------------------------- settings

	/**
	 * Option value.
	 *
	 * @param string $key Key without the "hashnut_" prefix.
	 * @return string
	 */
	public static function opt( $key ) {
		return trim( (string) edd_get_option( 'hashnut_' . $key, '' ) );
	}

	/**
	 * Environment: EDD test mode = HashNut Sandbox.
	 *
	 * @return string sandbox|production
	 */
	public static function mode() {
		return edd_is_test_mode() ? 'sandbox' : 'production';
	}

	/**
	 * API base URL.
	 *
	 * @return string
	 */
	public static function api_base() {
		$b = self::opt( 'api_base' );
		return '' !== $b ? $b : 'https://api.hashnut.com/lite';
	}

	/**
	 * API client for an environment, or null without a key.
	 *
	 * @param string $mode sandbox|production.
	 * @return HashNut_WPC1_API|null
	 */
	public static function api( $mode ) {
		$key = self::opt( $mode . '_key' );
		if ( '' === $key ) {
			return null;
		}
		return new HashNut_WPC1_API( self::api_base(), $key, 'HashNut-Crypto-for-EDD/' . HNEDD_VERSION . '; ' . home_url( '/' ), array( __CLASS__, 'log' ) );
	}

	/**
	 * Webhook URL to paste into HashNut.
	 *
	 * @return string
	 */
	public static function webhook_url() {
		return HashNut_WPC1_Webhook::shared_url(); // One address for every HashNut plugin on this site.
	}

	/**
	 * Debug log (only with EDD debug mode on). Keys and secrets are never passed in.
	 *
	 * @param string $message Message.
	 * @param string $level   Level.
	 */
	public static function log( $message, $level = 'info' ) {
		if ( function_exists( 'edd_debug_log' ) ) {
			edd_debug_log( 'HashNut [' . $level . '] ' . $message );
		}
	}

	/**
	 * Register the gateway.
	 *
	 * @param array $gateways Gateways.
	 * @return array
	 */
	public static function register( $gateways ) {
		$gateways[ self::ID ] = array(
			'admin_label'    => __( 'HashNut (USDT / USDC)', 'hashnut-crypto-for-edd' ),
			'checkout_label' => __( 'Crypto (USDT / USDC)', 'hashnut-crypto-for-edd' ),
			'supports'       => array(),
		);
		return $gateways;
	}

	/**
	 * Settings subsection.
	 *
	 * @param array $sections Sections.
	 * @return array
	 */
	public static function settings_section( $sections ) {
		$sections['hashnut'] = __( 'HashNut', 'hashnut-crypto-for-edd' );
		return $sections;
	}

	/**
	 * Settings fields.
	 *
	 * @param array $settings Gateway settings.
	 * @return array
	 */
	public static function settings( $settings ) {
		$settings['hashnut'] = array(
			'hashnut_intro'                      => array(
				'id'   => 'hashnut_intro',
				'name' => __( 'HashNut', 'hashnut-crypto-for-edd' ),
				'type' => 'descriptive_text',
				'desc' => sprintf(
					/* translators: 1: webhook URL. */
					__( 'Buyers pay in USDT or USDC on the HashNut payment page; the money goes to your own wallet. In HashNut → Developers → Webhooks, set the endpoint to %1$s. EDD test mode uses your HashNut Sandbox keys.', 'hashnut-crypto-for-edd' ),
					'<code>' . esc_html( self::webhook_url() ) . '</code>'
				),
			),
			'hashnut_sandbox_key'                => array(
				'id'   => 'hashnut_sandbox_key',
				'name' => __( 'Sandbox secret key', 'hashnut-crypto-for-edd' ),
				'desc' => __( 'HashNut → Developers → API keys (Sandbox).', 'hashnut-crypto-for-edd' ),
				'type' => 'password',
				'size' => 'regular',
			),
			'hashnut_sandbox_webhook_secret'     => array(
				'id'   => 'hashnut_sandbox_webhook_secret',
				'name' => __( 'Sandbox webhook signing secret', 'hashnut-crypto-for-edd' ),
				'desc' => __( 'HashNut → Developers → Webhooks (Sandbox) → Signing secret.', 'hashnut-crypto-for-edd' ),
				'type' => 'password',
				'size' => 'regular',
			),
			'hashnut_production_key'             => array(
				'id'   => 'hashnut_production_key',
				'name' => __( 'Production secret key', 'hashnut-crypto-for-edd' ),
				'desc' => __( 'HashNut → Developers → API keys (Production).', 'hashnut-crypto-for-edd' ),
				'type' => 'password',
				'size' => 'regular',
			),
			'hashnut_production_webhook_secret'  => array(
				'id'   => 'hashnut_production_webhook_secret',
				'name' => __( 'Production webhook signing secret', 'hashnut-crypto-for-edd' ),
				'desc' => __( 'HashNut → Developers → Webhooks (Production) → Signing secret.', 'hashnut-crypto-for-edd' ),
				'type' => 'password',
				'size' => 'regular',
			),
			'hashnut_api_base'                   => array(
				'id'   => 'hashnut_api_base',
				'name' => __( 'API address', 'hashnut-crypto-for-edd' ),
				'desc' => __( 'Leave as is unless HashNut support asks you to change it.', 'hashnut-crypto-for-edd' ),
				'type' => 'text',
				'size' => 'regular',
				'std'  => 'https://api.hashnut.com/lite',
			),
		);
		return $settings;
	}

	/**
	 * Hide the gateway at checkout when this environment has no key or the store currency isn't supported.
	 *
	 * @param array $gateways Enabled gateways.
	 * @return array
	 */
	public static function maybe_hide( $gateways ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return $gateways;
		}
		if ( isset( $gateways[ self::ID ] ) && ( '' === self::opt( self::mode() . '_key' ) || ! HashNut_WPC1_Rates::is_supported( edd_get_currency() ) ) ) {
			unset( $gateways[ self::ID ] );
		}
		return $gateways;
	}

	/**
	 * Check in once after the plugin is activated or updated, so HashNut's Apps page shows this site as connected
	 * (saving the settings checks in too). Only the first admin page load per version; no key = nothing is sent.
	 */
	public static function maybe_checkin() {
		if ( get_option( 'hnedd_checked_in' ) === HNEDD_VERSION ) {
			return;
		}
		update_option( 'hnedd_checked_in', HNEDD_VERSION, false );
		self::ping();
	}

	/**
	 * Check in with HashNut after the settings are saved (so HashNut's Apps page shows this site as connected).
	 * Uses the values just saved: edd_get_option() still returns the cached old settings during this request.
	 *
	 * @param mixed $old   Old settings.
	 * @param mixed $value New settings.
	 */
	public static function ping( $old = null, $value = null ) {
		$s    = is_array( $value ) ? $value : (array) get_option( 'edd_settings', array() );
		$mode = ! empty( $s['test_mode'] ) ? 'sandbox' : 'production';
		$key  = isset( $s[ 'hashnut_' . $mode . '_key' ] ) ? trim( (string) $s[ 'hashnut_' . $mode . '_key' ] ) : '';
		$base = isset( $s['hashnut_api_base'] ) && '' !== trim( (string) $s['hashnut_api_base'] ) ? trim( (string) $s['hashnut_api_base'] ) : self::api_base();
		if ( '' !== $key ) {
			( new HashNut_WPC1_API( $base, $key, 'HashNut-Crypto-for-EDD/' . HNEDD_VERSION . '; ' . home_url( '/' ), array( __CLASS__, 'log' ) ) )->ping();
		}
	}

	// ---------------------------------------------------------------- checkout

	/**
	 * Process a purchase.
	 *
	 * @param array $purchase_data Purchase data from EDD.
	 */
	public static function process( $purchase_data ) {
		if ( ! wp_verify_nonce( $purchase_data['gateway_nonce'], 'edd-gateway' ) ) {
			wp_die( esc_html__( 'Nonce verification has failed', 'hashnut-crypto-for-edd' ), esc_html__( 'Error', 'hashnut-crypto-for-edd' ), array( 'response' => 403 ) );
		}
		$back = array( 'payment-mode' => self::ID );
		$mode = self::mode();
		$api  = self::api( $mode );
		if ( ! $api ) {
			edd_set_error( 'hashnut_not_configured', __( 'Crypto payments aren’t set up yet. Please choose another payment method.', 'hashnut-crypto-for-edd' ) );
			edd_send_back_to_checkout( $back );
			return;
		}
		$currency = edd_get_currency();
		$order_id = edd_build_order(
			array(
				'price'        => $purchase_data['price'],
				'user_email'   => $purchase_data['user_email'],
				'purchase_key' => $purchase_data['purchase_key'],
				'downloads'    => $purchase_data['downloads'],
				'user_info'    => $purchase_data['user_info'],
				'cart_details' => $purchase_data['cart_details'],
				'currency'     => $currency,
				'gateway'      => self::ID,
				'status'       => 'pending',
			)
		);
		$order    = $order_id ? edd_get_order( $order_id ) : null;
		if ( ! $order ) {
			edd_record_gateway_error( __( 'Payment Error', 'hashnut-crypto-for-edd' ), __( 'Couldn’t record the order before sending the buyer to HashNut.', 'hashnut-crypto-for-edd' ) );
			edd_set_error( 'hashnut_order', __( 'We couldn’t start the payment. Please try again.', 'hashnut-crypto-for-edd' ) );
			edd_send_back_to_checkout( $back );
			return;
		}
		$return = add_query_arg(
			array(
				'payment-confirmation' => self::ID,
				'payment-id'           => $order_id,
				'order'                => $order->get_receipt_hash(),
				'id'                   => $order_id,
			),
			edd_get_confirmation_page_uri()
		);
		$res    = HashNut_WPC1_Core::start(
			$api,
			array(
				'amount'            => (float) $purchase_data['price'],
				'currency'          => $currency,
				'api_base'          => self::api_base(),
				'ref'               => 'edd:' . $order_id,
				/* translators: %s: order number. */
				'description'       => sprintf( __( 'Order #%s', 'hashnut-crypto-for-edd' ), $order->get_number() ),
				'merchant_order_id' => 'edd-' . $order->get_number(),
				'redirect_url'      => $return,
				'cancel_url'        => edd_get_checkout_uri(),
				'idem'              => sprintf( 'hnedd-%s-%d-%d', HashNut_WPC1_Core::site_tag(), $order_id, (int) round( (float) $purchase_data['price'] * 100 ) ),
				'metadata'          => array( 'edd_order_id' => (string) $order_id ),
			)
		);
		if ( is_wp_error( $res ) ) {
			/* translators: %s: error from HashNut. */
			edd_insert_payment_note( $order_id, sprintf( __( 'HashNut couldn’t start the payment: %s', 'hashnut-crypto-for-edd' ), $res->get_error_message() ) );
			edd_update_payment_status( $order_id, 'failed' );
			edd_set_error( 'hashnut_start', 'hashnut_rate_unavailable' === $res->get_error_code() ? $res->get_error_message() : __( 'We couldn’t start the crypto payment. Please try again, or choose another payment method.', 'hashnut-crypto-for-edd' ) );
			edd_send_back_to_checkout( $back );
			return;
		}
		edd_update_order_meta( $order_id, '_hashnut_order_id', $res['id'] );
		edd_update_order_meta( $order_id, '_hashnut_usd', number_format( $res['usd'], 2, '.', '' ) );
		edd_update_order_meta( $order_id, '_hashnut_mode', $mode );
		edd_update_order_meta( $order_id, '_hashnut_url', $res['url'] );
		edd_insert_payment_note(
			$order_id,
			sprintf(
				/* translators: 1: HashNut order id, 2: amount in USD, 3: rate, 4: environment. */
				__( 'HashNut payment started (%4$s): order %1$s for %2$s (1 USD = %3$s).', 'hashnut-crypto-for-edd' ),
				$res['id'],
				HashNut_WPC1_Core::money( $res['usd'] ),
				number_format( $res['rate'], 2 ) . ' ' . $currency,
				'production' === $mode ? 'Production' : 'Sandbox'
			)
		);
		EDD()->session->set( 'edd_resume_payment', $order_id );
		wp_redirect( $res['url'] ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- The HashNut payment page is offsite by design.
		exit;
	}

	/**
	 * Buyer back from HashNut: check the order with HashNut right away (the webhook may still be on its way).
	 */
	public static function on_return() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only lookup; the result only depends on HashNut's answer.
		if ( ! isset( $_GET['payment-confirmation'], $_GET['payment-id'] ) || self::ID !== sanitize_key( wp_unslash( $_GET['payment-confirmation'] ) ) ) {
			return;
		}
		$order_id = absint( wp_unslash( $_GET['payment-id'] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$order = $order_id ? edd_get_order( $order_id ) : null;
		if ( ! $order || self::ID !== $order->gateway || 'pending' !== $order->status ) {
			return;
		}
		if ( get_transient( 'hnedd_sync_' . $order_id ) ) {
			return;
		}
		set_transient( 'hnedd_sync_' . $order_id, 1, 10 );
		self::sync( $order_id, 'return' );
	}

	/**
	 * Read the HashNut order and apply it.
	 *
	 * @param int    $order_id EDD order id.
	 * @param string $source   For notes / logs.
	 * @return string
	 */
	public static function sync( $order_id, $source ) {
		$hid  = (string) edd_get_order_meta( $order_id, '_hashnut_order_id', true );
		$mode = (string) edd_get_order_meta( $order_id, '_hashnut_mode', true );
		$api  = '' !== $hid ? self::api( '' !== $mode ? $mode : self::mode() ) : null;
		if ( ! $api ) {
			return 'no HashNut order';
		}
		$obj = $api->get_order( $hid );
		if ( is_wp_error( $obj ) ) {
			return 'error: ' . $obj->get_error_message();
		}
		$res = HashNut_WPC1_Core::locked(
			'edd_' . $order_id,
			function () use ( $order_id, $obj, $source ) {
				return self::apply( $order_id, $obj, $source );
			},
			3
		);
		return is_wp_error( $res ) ? 'busy' : $res;
	}

	/**
	 * Text on the confirmation page while the payment is still being confirmed.
	 *
	 * @param string $content Page content.
	 * @return string
	 */
	public static function confirm_content( $content ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$order_id = isset( $_GET['payment-id'] ) ? absint( wp_unslash( $_GET['payment-id'] ) ) : 0;
		$order    = $order_id ? edd_get_order( $order_id ) : null;
		if ( $order && 'pending' === $order->status ) {
			return '<p class="hnedd-waiting">' . esc_html__( 'Thanks! Your payment is being confirmed on the blockchain. Your receipt and downloads appear here as soon as it’s done — you can refresh this page in a minute.', 'hashnut-crypto-for-edd' ) . '</p>';
		}
		return $content;
	}

	// ---------------------------------------------------------------- webhook

	/**
	 * REST route.
	 */
	public static function routes() {
		register_rest_route(
			'hashnut-edd/v1',
			'/webhook',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'webhook' ),
				'permission_callback' => '__return_true', // Authenticated by the HMAC signature.
			)
		);
	}

	/**
	 * Handle a delivery.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function webhook( $request ) {
		return HashNut_WPC1_Webhook::receive(
			$request,
			array(
				'sandbox'    => self::opt( 'sandbox_webhook_secret' ),
				'production' => self::opt( 'production_webhook_secret' ),
			),
			array( __CLASS__, 'on_event' ),
			array( __CLASS__, 'log' )
		);
	}

	/**
	 * An order.* event.
	 *
	 * @param array    $evt  type, id, object.
	 * @param string[] $envs Environments whose secret signed it.
	 * @return array [ status, result ]
	 */
	public static function on_event( array $evt, array $envs ) {
		$obj = $evt['object'];
		$ref = isset( $obj['metadata']['ref'] ) ? (string) $obj['metadata']['ref'] : '';
		if ( ! preg_match( '/^edd:(\d+)$/', $ref, $m ) ) {
			return array( 200, 'unknown order' ); // Not ours (another site on the same HashNut account).
		}
		$order_id = (int) $m[1];
		$order    = edd_get_order( $order_id );
		if ( ! $order || self::ID !== $order->gateway ) {
			return array( 200, 'unknown order' );
		}
		$mode = (string) edd_get_order_meta( $order_id, '_hashnut_mode', true );
		if ( '' !== $mode && ! in_array( $mode, $envs, true ) ) {
			return array( 200, 'wrong environment' );
		}
		$res = HashNut_WPC1_Core::locked(
			'edd_' . $order_id,
			function () use ( $order_id, $obj, $evt ) {
				return self::apply( $order_id, $obj, 'webhook:' . $evt['type'] );
			}
		);
		return is_wp_error( $res ) ? array( 503, 'busy' ) : array( 200, $res );
	}

	/**
	 * Apply a HashNut order object to the EDD order (caller holds the lock).
	 *
	 * @param int    $order_id EDD order id.
	 * @param array  $obj      HashNut order.
	 * @param string $source   For logs.
	 * @return string What happened.
	 */
	public static function apply( $order_id, array $obj, $source ) {
		$order = edd_get_order( $order_id ); // Fresh read inside the lock.
		$hid   = (string) edd_get_order_meta( $order_id, '_hashnut_order_id', true );
		if ( ! $order || '' === $hid ) {
			return 'unknown order';
		}
		if ( isset( $obj['id'] ) && (string) $obj['id'] !== $hid ) {
			return 'not the current HashNut order';
		}
		if ( 'complete' === $order->status ) {
			return 'already paid';
		}
		$status = isset( $obj['status'] ) ? sanitize_key( $obj['status'] ) : '';
		$why    = HashNut_WPC1_Core::check_paid(
			$obj,
			array(
				'id'  => $hid,
				'usd' => (float) edd_get_order_meta( $order_id, '_hashnut_usd', true ),
				'ref' => 'edd:' . $order_id,
			)
		);
		if ( '' === $why ) {
			$tx = HashNut_WPC1_Core::tx_hashes( $obj );
			if ( $tx ) {
				edd_set_payment_transaction_id( $order_id, $tx[0] );
			}
			$late = in_array( $order->status, array( 'abandoned', 'failed' ), true );
			edd_insert_payment_note(
				$order_id,
				sprintf(
					/* translators: 1: amount and asset, 2: network, 3: HashNut order id, 4: transaction hashes. */
					__( 'Paid with HashNut: %1$s on %2$s (order %3$s, transaction %4$s).', 'hashnut-crypto-for-edd' ),
					HashNut_WPC1_Core::money( isset( $obj['amount_received'] ) ? $obj['amount_received'] : 0, isset( $obj['asset'] ) ? strtoupper( sanitize_text_field( (string) $obj['asset'] ) ) : 'USD' ),
					isset( $obj['network'] ) ? sanitize_text_field( (string) $obj['network'] ) : '—',
					$hid,
					$tx ? implode( ', ', $tx ) : '—'
				) . ( $late ? ' ' . __( 'The payment arrived after the order had expired; it was completed anyway.', 'hashnut-crypto-for-edd' ) : '' )
			);
			edd_update_payment_status( $order_id, 'complete' );
			self::log( sprintf( 'Order %d paid (%s)', $order_id, $source ) );
			return 'paid';
		}
		if ( 'paid' === $status ) {
			// Signed and "paid", but not for this order / amount: never complete; leave a note for the merchant.
			if ( ! edd_get_order_meta( $order_id, '_hashnut_rejected', true ) ) {
				edd_update_order_meta( $order_id, '_hashnut_rejected', $why );
				/* translators: %s: reason. */
				edd_insert_payment_note( $order_id, sprintf( __( 'HashNut reported a payment that doesn’t match this order (%s). The order was not completed — check HashNut.', 'hashnut-crypto-for-edd' ), $why ) );
			}
			return 'rejected: ' . $why;
		}
		if ( HashNut_WPC1_Core::is_dead( $obj ) && 'pending' === $order->status ) {
			/* translators: %s: HashNut status. */
			edd_insert_payment_note( $order_id, sprintf( __( 'The HashNut payment %s without a payment.', 'hashnut-crypto-for-edd' ), 'expired' === $status ? __( 'expired', 'hashnut-crypto-for-edd' ) : __( 'was canceled', 'hashnut-crypto-for-edd' ) ) );
			edd_update_payment_status( $order_id, 'abandoned' );
			return 'expired';
		}
		$got = isset( $obj['amount_received'] ) ? (float) $obj['amount_received'] : 0.0;
		$due = isset( $obj['amount'] ) ? (float) $obj['amount'] : 0.0;
		if ( $got > 0 && $got < $due && (string) edd_get_order_meta( $order_id, '_hashnut_partial', true ) !== (string) $got ) {
			edd_update_order_meta( $order_id, '_hashnut_partial', (string) $got );
			edd_insert_payment_note(
				$order_id,
				sprintf(
					/* translators: 1: received, 2: total, 3: still due. */
					__( 'HashNut: received %1$s of %2$s so far; waiting for the remaining %3$s.', 'hashnut-crypto-for-edd' ),
					HashNut_WPC1_Core::money( $got ),
					HashNut_WPC1_Core::money( $due ),
					HashNut_WPC1_Core::money( $due - $got )
				)
			);
			return 'partially paid';
		}
		return 'waiting (' . $status . ')';
	}
}
