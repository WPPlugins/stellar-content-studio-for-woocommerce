<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Free/Pro gate for image usage and quota display.
 *
 * Plan state itself lives on Stellar Content Studio's own backend (see ECGB_Backend) — this
 * class just reads the cached status from there and translates it into the
 * limits the rest of the plugin already expects (max_images(),
 * image_max_dimension(), is_pro()). No local option controls plan status
 * anymore; that would defeat the point of enforcing it server-side.
 */
class ECGB_License {

	const FREE_MAX_IMAGES = 1;
	const FREE_IMAGE_DIM  = 640;  // long edge, px.
	const PRO_MAX_IMAGES  = 6;
	const PRO_IMAGE_DIM   = 1568; // Claude's standard-tier vision cap.

	/** True for any active paid plan (credits or subscription). */
	public static function is_pro() {
		$status = ECGB_Backend::status();
		return 'free' !== self::plan_type_of( $status ) && empty( $status['blocked'] );
	}

	public static function has_license() {
		return 'free' !== self::plan_type();
	}

	public static function plan_type() {
		return self::plan_type_of( ECGB_Backend::status() );
	}

	private static function plan_type_of( $status ) {
		return isset( $status['plan_type'] ) ? $status['plan_type'] : 'free';
	}

	/** Generations left in the current period, or null if unknown. */
	public static function remaining() {
		$status = ECGB_Backend::status();
		return isset( $status['remaining'] ) ? $status['remaining'] : null;
	}

	/** Total per-period quota (subscriptions) or free-plan monthly quota; null for credit packs. */
	public static function quota() {
		$status = ECGB_Backend::status();
		return isset( $status['quota'] ) ? $status['quota'] : null;
	}

	public static function is_blocked() {
		$status = ECGB_Backend::status();
		return ! empty( $status['blocked'] );
	}

	public static function max_images() {
		if ( ! self::is_pro() ) {
			return self::FREE_MAX_IMAGES;
		}
		return max( 1, min( self::PRO_MAX_IMAGES, (int) get_option( 'ecgb_max_images', 3 ) ) );
	}

	public static function image_max_dimension() {
		return self::is_pro() ? self::PRO_IMAGE_DIM : self::FREE_IMAGE_DIM;
	}
}
