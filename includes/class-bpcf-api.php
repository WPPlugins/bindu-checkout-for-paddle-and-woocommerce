<?php
defined( 'ABSPATH' ) || exit;

/**
 * Thin wrapper around the Paddle Billing REST API.
 */
class BPCF_API {

	const OPTION = 'woocommerce_bindu_paddle_settings';

	public static function settings() {
		$s = get_option( self::OPTION, array() );
		return is_array( $s ) ? $s : array();
	}

	public static function get( $key, $default = '' ) {
		$s = self::settings();
		return ( isset( $s[ $key ] ) && '' !== $s[ $key ] ) ? $s[ $key ] : $default;
	}

	public static function mode() {
		return 'yes' === self::get( 'sandbox_enabled', 'no' ) ? 'sandbox' : 'live';
	}

	/** True when both the API key and client-side token are saved for the mode (active mode by default). */
	public static function has_keys( $mode = null ) {
		$mode = $mode ? $mode : self::mode();
		return '' !== self::api_key( $mode ) && '' !== self::client_token( $mode );
	}

	public static function api_key( $mode = null ) {
		$mode = $mode ? $mode : self::mode();
		return trim( (string) self::get( $mode . '_api_key' ) );
	}

	public static function client_token( $mode = null ) {
		$mode = $mode ? $mode : self::mode();
		return trim( (string) self::get( $mode . '_client_token' ) );
	}

	public static function base_url( $mode = null ) {
		$mode = $mode ? $mode : self::mode();
		return 'sandbox' === $mode ? 'https://sandbox-api.paddle.com' : 'https://api.paddle.com';
	}

	public static function dashboard_url( $mode = null ) {
		$mode = $mode ? $mode : self::mode();
		return 'sandbox' === $mode ? 'https://sandbox-vendors.paddle.com' : 'https://vendors.paddle.com';
	}

	public static function webhook_ids() {
		$ids = get_option( 'bpc_webhook_ids', array() );
		return is_array( $ids ) ? $ids : array();
	}

	/**
	 * Perform a request. Returns the "data" member, or WP_Error.
	 */
	public static function request( $method, $endpoint, $body = null, $mode = null, $raw = false ) {
		$key = self::api_key( $mode );
		if ( '' === $key ) {
			return new WP_Error( 'bpcf_no_key', __( 'Paddle API key is missing. Add it in WooCommerce → Settings → Payments → Paddle [Bindu].', 'bindu-checkout-for-paddle-and-woocommerce' ) );
		}

		$args = array(
			'method'  => strtoupper( $method ),
			'timeout' => 30,
			'headers' => array(
				'Authorization' => 'Bearer ' . $key,
				'Content-Type'  => 'application/json',
				'Accept'        => 'application/json',
			),
		);
		if ( null !== $body && 'GET' !== $args['method'] ) {
			$args['body'] = wp_json_encode( $body );
		}

		$res = wp_remote_request( self::base_url( $mode ) . $endpoint, $args );
		if ( is_wp_error( $res ) ) {
			BPCF_Logger::log( 'critical', 'api-call', '=== Request failed === ' . $args['method'] . ' ' . $endpoint, array( 'error' => $res->get_error_message() ) );
			return $res;
		}

		$code = (int) wp_remote_retrieve_response_code( $res );
		$json = json_decode( wp_remote_retrieve_body( $res ), true );

		if ( $code >= 400 ) {
			$msg = __( 'Paddle API error.', 'bindu-checkout-for-paddle-and-woocommerce' );
			$log = 409 !== $code; // 409 = "already exists", an expected answer when reusing customers.
			if ( is_array( $json ) && ! empty( $json['error'] ) ) {
				$msg = $json['error']['detail'] ?? $msg;
				if ( ! empty( $json['error']['errors'] ) && is_array( $json['error']['errors'] ) ) {
					$parts = array();
					foreach ( $json['error']['errors'] as $e ) {
						$parts[] = ( $e['field'] ?? '' ) . ': ' . ( $e['message'] ?? '' );
					}
					$msg .= ' (' . implode( '; ', $parts ) . ')';
				}
			}
			if ( $log ) {
				BPCF_Logger::log(
					'critical',
					'api-call',
					'=== Request failed === ' . $args['method'] . ' ' . self::base_url( $mode ) . $endpoint,
					array( 'http_status' => $code, 'request_body' => $body, 'response' => $json )
				);
			}
			return new WP_Error( 'bpcf_api_error', $msg, array( 'status' => $code, 'body' => $json ) );
		}

		if ( 204 === $code ) {
			return array();
		}
		if ( $raw ) {
			return is_array( $json ) ? $json : array();
		}
		return is_array( $json ) && isset( $json['data'] ) ? $json['data'] : array();
	}

	/** Fetch every page of a list endpoint. */
	public static function list_all( $endpoint, $mode = null, $max_pages = 10 ) {
		$out   = array();
		$after = '';
		for ( $i = 0; $i < $max_pages; $i++ ) {
			$url = $endpoint . ( false === strpos( $endpoint, '?' ) ? '?' : '&' ) . 'per_page=200' . ( $after ? '&after=' . rawurlencode( $after ) : '' );
			$res = self::request( 'GET', $url, null, $mode, true );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			$page = $res['data'] ?? array();
			$out  = array_merge( $out, $page );
			if ( empty( $page ) || empty( $res['meta']['pagination']['has_more'] ) ) {
				break;
			}
			$last  = end( $page );
			$after = $last['id'] ?? '';
			if ( ! $after ) {
				break;
			}
		}
		return $out;
	}

	public static function create_product( array $payload ) {
		return self::request( 'POST', '/products', $payload );
	}

	public static function update_product( $id, array $payload ) {
		return self::request( 'PATCH', '/products/' . rawurlencode( $id ), $payload );
	}

	public static function get_product( $id ) {
		return self::request( 'GET', '/products/' . rawurlencode( $id ) );
	}

	public static function create_price( array $payload ) {
		return self::request( 'POST', '/prices', $payload );
	}

	public static function update_price( $id, array $payload ) {
		return self::request( 'PATCH', '/prices/' . rawurlencode( $id ), $payload );
	}

	public static function get_price( $id ) {
		return self::request( 'GET', '/prices/' . rawurlencode( $id ) );
	}

	public static function create_transaction( array $payload ) {
		return self::request( 'POST', '/transactions', $payload );
	}

	/* Paddle amounts are strings in the currency's lowest denomination. */

	public static function decimals( $currency ) {
		return in_array( strtoupper( $currency ), array( 'JPY', 'KRW' ), true ) ? 0 : 2;
	}

	public static function to_minor( $amount, $currency ) {
		return (string) (int) round( (float) $amount * pow( 10, self::decimals( $currency ) ) );
	}

	public static function from_minor( $amount, $currency ) {
		$d = self::decimals( $currency );
		return number_format( (float) $amount / pow( 10, $d ), $d, '.', '' );
	}
}
