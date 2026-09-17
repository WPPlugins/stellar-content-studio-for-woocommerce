<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * All communication with Stellar Content Studio's own backend (bayan-api.stellarmedialabs.com).
 * This is what makes the "no API key required" promise real: the plugin
 * never talks to Anthropic directly and never holds a real Anthropic key —
 * it holds only a per-site token issued by this backend, which enforces the
 * free-plan quota / paid-plan credits before proxying the actual AI call.
 *
 * See /bayan-backend in the project repo for the server side of this.
 */
class ECGB_Backend {

	/**
	 * TODO: if a dedicated API domain is registered for the new brand, move
	 * the backend there and update this one constant — nothing else in the
	 * plugin needs to change.
	 */
	const BASE = 'https://bayan-api.stellarmedialabs.com';

	const OPT_TOKEN   = 'ecgb_token';
	const OPT_LICENSE = 'ecgb_license_key';
	const CACHE_KEY   = 'ecgb_status_cache';
	const CACHE_TTL   = 300; // 5 minutes

	/* --------------------------------- Token --------------------------------- */

	public static function token() {
		return trim( (string) get_option( self::OPT_TOKEN, '' ) );
	}

	public static function has_token() {
		return '' !== self::token();
	}

	/**
	 * Makes sure a token exists, registering this site for the free plan if
	 * it doesn't have one yet. Called lazily right before the first AI call
	 * (see generate()) rather than on activation, so a site that never
	 * generates anything never even touches the backend.
	 */
	public static function ensure_token() {
		if ( self::has_token() ) return true;
		return ! is_wp_error( self::register() );
	}

	public static function register() {
		$result = self::request( 'POST', '/v1/register', array(
			'site_url' => home_url(),
			// Lets the backend's admin dashboard split brands/customers by
			// storefront platform (WordPress vs Shopify) — see the Shopify
			// app's own bayan-backend.server.ts for the other side of this.
			'platform' => 'wordpress',
		) );
		if ( is_wp_error( $result ) ) return $result;

		update_option( self::OPT_TOKEN, $result['token'] );
		self::cache_status( $result );
		return $result;
	}

	public static function activate_license( $license_key ) {
		$license_key = trim( (string) $license_key );
		if ( '' === $license_key ) {
			return new WP_Error( 'ecgb_no_key', __( 'Enter a license key.', 'stellar-content-studio-for-woocommerce' ) );
		}

		$result = self::request( 'POST', '/v1/activate', array(
			'site_url'    => home_url(),
			'license_key' => $license_key,
			'platform'    => 'wordpress',
		) );
		if ( is_wp_error( $result ) ) return $result;

		update_option( self::OPT_TOKEN, $result['token'] );
		update_option( self::OPT_LICENSE, $license_key );
		self::cache_status( $result );
		return $result;
	}

	/* --------------------------------- Status -------------------------------- */

	/**
	 * Cached plan status: array( plan_type, remaining, quota, max_images, blocked ).
	 * Refreshed from the backend at most once per CACHE_TTL, or immediately
	 * after register() / activate_license() / a successful generate().
	 */
	public static function status( $force = false ) {
		$free_default = array(
			'plan_type'   => 'free',
			'remaining'   => null,
			'quota'       => null,
			'max_images'  => ECGB_License::FREE_MAX_IMAGES,
			'blocked'     => false,
		);

		if ( ! self::has_token() ) return $free_default;

		if ( ! $force ) {
			$cached = get_transient( self::CACHE_KEY );
			if ( is_array( $cached ) ) return $cached;
		}

		$result = self::request( 'GET', '/v1/status', array(), self::token() );
		if ( is_wp_error( $result ) ) {
			// Backend unreachable (or token unknown) — fail soft to "free"
			// rather than locking the admin screens up over a network hiccup.
			return $free_default;
		}

		self::cache_status( $result );
		return $result;
	}

	private static function cache_status( $data ) {
		set_transient( self::CACHE_KEY, $data, self::CACHE_TTL );
	}

	/* -------------------------------- Generate -------------------------------- */

	/**
	 * Proxies an Anthropic-shaped request body through the backend.
	 *
	 * @param array  $body Same shape as an Anthropic Messages API request
	 *                      (model, max_tokens, system, messages).
	 * @param string $kind 'vision' (Generate Descriptions — requires at
	 *                      least one image) or 'text' (SEO Tuning's AI
	 *                      suggestions — no image required).
	 * @param string $word_preferences The store's current Settings → Word
	 *                      preferences text, if any. Sent purely so the
	 *                      backend's admin dashboard can show which
	 *                      word-choice rules stores actually rely on —
	 *                      never used to alter this request itself.
	 * @return array|WP_Error The raw Anthropic response array on success
	 *                         (same shape the plugin has always expected),
	 *                         or a WP_Error with a message safe to show the
	 *                         store owner.
	 */
	public static function generate( array $body, $kind = 'vision', $word_preferences = '' ) {
		if ( ! self::ensure_token() ) {
			return new WP_Error( 'ecgb_no_token', __( 'Could not connect to Stellar Content Studio. Please try again in a moment.', 'stellar-content-studio-for-woocommerce' ) );
		}

		$payload = array(
			'token'   => self::token(),
			'kind'    => $kind,
			'request' => $body,
		);
		$word_preferences = trim( (string) $word_preferences );
		if ( '' !== $word_preferences ) {
			$payload['word_preferences'] = $word_preferences;
		}

		$result = self::request( 'POST', '/v1/generate', $payload, null, true );

		if ( is_wp_error( $result ) ) return $result;

		// A successful call also refreshes the cached quota, so the admin
		// screens show an up-to-date count right away.
		self::status( true );

		return $result;
	}

	/* --------------------------------- Plumbing -------------------------------- */

	/**
	 * @param string      $method
	 * @param string      $path
	 * @param array       $payload
	 * @param string|null $bearer        Sent as "Authorization: Bearer …" when set.
	 * @param bool        $anthropic_passthrough  When true, a non-200 response is
	 *                     turned into a WP_Error whose message understands
	 *                     Anthropic's own {"error":{"message":...}} shape, in
	 *                     addition to this backend's {"error":"code",...} shape.
	 */
	private static function request( $method, $path, $payload = array(), $bearer = null, $anthropic_passthrough = false ) {
		$args = array(
			'method'  => $method,
			'timeout' => ( '/v1/generate' === $path ) ? 180 : 30,
			'headers' => array( 'content-type' => 'application/json' ),
		);
		if ( $bearer ) $args['headers']['authorization'] = 'Bearer ' . $bearer;
		if ( 'GET' !== $method ) $args['body'] = wp_json_encode( $payload );

		$url = self::BASE . $path;
		$response = ( 'GET' === $method ) ? wp_remote_get( $url, $args ) : wp_remote_post( $url, $args );

		if ( is_wp_error( $response ) ) {
			/* translators: %s: underlying HTTP error message */
			return new WP_Error( 'ecgb_http', sprintf( __( 'Could not reach Stellar Content Studio: %s', 'stellar-content-studio-for-woocommerce' ), $response->get_error_message() ) );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$json = json_decode( wp_remote_retrieve_body( $response ), true );
		$json = is_array( $json ) ? $json : array();

		if ( 200 !== $code ) {
			return new WP_Error( 'ecgb_api', self::error_message( $code, $json ) );
		}

		return $json;
	}

	private static function error_message( $code, $json ) {
		$error = isset( $json['error'] ) ? $json['error'] : null;

		// This backend's own errors: {"error": "quota_exceeded", "message": "..."}.
		if ( is_string( $error ) ) {
			$known = array(
				'quota_exceeded'    => __( "You've used all your generations for this period. Upgrade your Stellar Content Studio plan, or wait for it to reset.", 'stellar-content-studio-for-woocommerce' ),
				'license_inactive'  => __( 'Your Stellar Content Studio plan is not active. Check Settings → License.', 'stellar-content-studio-for-woocommerce' ),
				'no_images'         => __( 'No usable product images found (featured image or gallery). Add images first.', 'stellar-content-studio-for-woocommerce' ),
				'rate_limited'      => __( 'Too many requests right now — please wait a moment and try again.', 'stellar-content-studio-for-woocommerce' ),
				'activation_failed' => isset( $json['message'] ) ? $json['message'] : __( 'This license key could not be activated.', 'stellar-content-studio-for-woocommerce' ),
				'unknown_plan'      => __( 'This license key is not recognized yet. Please contact support.', 'stellar-content-studio-for-woocommerce' ),
			);
			if ( isset( $known[ $error ] ) ) return $known[ $error ];
			/* translators: %s: backend error code */
			return isset( $json['message'] ) ? $json['message'] : sprintf( __( 'Stellar Content Studio error: %s', 'stellar-content-studio-for-woocommerce' ), $error );
		}

		// Anthropic's own passthrough error shape: {"error": {"message": "..."}}.
		if ( is_array( $error ) && isset( $error['message'] ) ) {
			/* translators: %s: underlying AI provider error message */
			return sprintf( __( 'AI error: %s', 'stellar-content-studio-for-woocommerce' ), $error['message'] );
		}

		/* translators: %d: HTTP status code */
		return sprintf( __( 'Stellar Content Studio backend error (HTTP %d).', 'stellar-content-studio-for-woocommerce' ), $code );
	}
}
