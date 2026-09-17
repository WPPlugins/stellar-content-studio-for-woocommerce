<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * WPML-specific half of translation support. Only job: given a source
 * product and a target language, return the ID of its translation —
 * creating it via WPML's own duplication if it doesn't exist yet. Called
 * from ECGB_Translation::apply(), which handles everything else
 * (writing content, Rank Math keywords) the same way regardless of which
 * multilingual plugin is active.
 */
class ECGB_WPML {

	/**
	 * Returns the translated product ID in $lang, creating it via WPML
	 * duplication when it doesn't exist (duplication copies images, price,
	 * terms — WCML then keeps product data in sync). The duplicate is then
	 * detached so our edited content is not overwritten by the original.
	 *
	 * @return int|WP_Error|null
	 */
	public static function get_or_create_translation( $product_id, $lang ) {
		$existing = apply_filters( 'wpml_object_id', $product_id, 'product', false, $lang );
		if ( $existing && (int) $existing !== (int) $product_id ) {
			return (int) $existing;
		}

		// If the source product is already in the target language, nothing to do.
		$details = apply_filters( 'wpml_post_language_details', null, $product_id );
		if ( is_array( $details ) && isset( $details['language_code'] ) && $details['language_code'] === $lang ) {
			/* translators: %s: language code, e.g. "ar" */
			return new WP_Error( 'ecgb_lang', sprintf( __( 'This product is already in the target language (%s). Run the generator from the default-language product.', 'stellar-content-studio-for-woocommerce' ), $lang ) );
		}

		// Create duplicates in all active secondary languages (WPML core API).
		do_action( 'wpml_admin_make_post_duplicates', $product_id );

		$new_id = apply_filters( 'wpml_object_id', $product_id, 'product', false, $lang );
		if ( ! $new_id || (int) $new_id === (int) $product_id ) {
			/* translators: %s: language code, e.g. "ar" */
			return new WP_Error( 'ecgb_wpml', sprintf( __( 'WPML could not create the %s translation. Check that the language is active in WPML → Languages.', 'stellar-content-studio-for-woocommerce' ), $lang ) );
		}

		// Detach from "duplicate of" mode so WPML stops syncing content over our edits.
		delete_post_meta( $new_id, '_icl_lang_duplicate_of' );

		return (int) $new_id;
	}
}
